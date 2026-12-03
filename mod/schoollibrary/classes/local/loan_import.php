<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace mod_schoollibrary\local;

/**
 * Validate a CSV file and prepare its loans for an atomic insert.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class loan_import {
    /** @var string[] Required CSV columns. */
    private const REQUIRED_COLUMNS = ['group', 'student_email', 'book', 'issued_on'];

    /** @var string[] Optional CSV columns. */
    private const OPTIONAL_COLUMNS = ['due_on', 'comment'];

    /** @var int Headroom for Moodle to finish the response or roll back a transaction. */
    private const MEMORY_HEADROOM = 8 * 1024 * 1024;

    /** @var int Estimated memory for one queued event, including its maps and log data. */
    private const EVENT_MEMORY = 4096;

    /** @var int Estimated memory to format and render one row error. */
    private const ERROR_MEMORY = 2048;

    /** @var array Group names mapped to matching group IDs. */
    private array $groupsbyname = [];

    /** @var array Eligible students cached by group ID. */
    private array $studentsbygroup = [];

    /** @var array Moodle user IDs cached by email. */
    private array $usersbyemail = [];

    /** @var string SQL selecting all enrolments in this course, regardless of status. */
    private string $enrolledsql;

    /** @var array Parameters for the enrolment selection. */
    private array $enrolledparams;

    /**
     * @param \context_course $coursecontext Course context of the authorised activity.
     * @param int $instanceid Authorised School Library instance ID.
     */
    public function __construct(
        private readonly \context_course $coursecontext,
        private readonly int $instanceid,
    ) {
        [$this->enrolledsql, $this->enrolledparams] = get_enrolled_sql($coursecontext);
        if ((int)$coursecontext->instanceid === SITEID) {
            // On the site home Moodle treats all users as enrolled. Limit diagnostics to explicit enrolments.
            $this->enrolledsql = 'SELECT ue.userid FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                   WHERE e.courseid = :csvsiteid';
            $this->enrolledparams = ['csvsiteid' => SITEID];
        }
        foreach (groups_get_course_data($coursecontext->instanceid)->groups as $group) {
            $this->groupsbyname[$group->name][] = (int)$group->id;
        }
    }

    /**
     * Validate one file and prepare its records without writing to the database.
     *
     * @param \stored_file $file Uploaded file.
     * @return array Loan records and errors with a line, column and localised reason.
     * @throws \moodle_exception When the file structure is invalid.
     */
    public function prepare(\stored_file $file): array {
        // Check the stored size before PHP allocates the file contents.
        self::require_memory($file->get_filesize());
        $csv = $file->get_content();
        if ($csv === false) {
            throw new \moodle_exception('csvreaderror', 'mod_schoollibrary');
        }
        $loans = [];
        $errors = [];
        $headers = [];
        $largestloanbytes = 0;
        foreach (self::read_records($csv) as $line => $fields) {
            if ($line === 1) {
                $headers = $fields;
                if (array_diff(self::REQUIRED_COLUMNS, $headers)
                        || array_diff($headers, [...self::REQUIRED_COLUMNS, ...self::OPTIONAL_COLUMNS])
                        || count(array_unique($headers)) !== count($headers)) {
                    throw new \moodle_exception('csvinvalidheader', 'mod_schoollibrary');
                }
                continue;
            }
            if (count($fields) !== count($headers)) {
                throw new \moodle_exception('csvinvalidrecord', 'mod_schoollibrary', '', $line);
            }
            $values = array_combine($headers, $fields);
            [$groupid, $studentid, $participanterrors] = $this->check_participants($values['group'], $values['student_email']);
            [$issue, $due, $fielderrors] = schoollibrary_check_loan_fields(
                $values['book'],
                self::normalise_date($values['issued_on']),
                self::normalise_date($values['due_on'] ?? ''),
            );
            $rowerrors = $participanterrors + $fielderrors;
            if ($rowerrors) {
                foreach ($rowerrors as $column => $reason) {
                    $errors[] = (object)[
                        'line' => $line,
                        'field' => $column,
                        'reason' => get_string($reason, 'mod_schoollibrary'),
                    ];
                }
            } else {
                $largestloanbytes = max($largestloanbytes, strlen($values['book']) + strlen($values['comment'] ?? ''));
                $loans[] = schoollibrary_prepare_loan(
                    $this->instanceid, $groupid, $studentid, $values['book'], $issue, $due, $values['comment'] ?? '',
                );
            }
            // Budget separately for rendering errors or for buffering events and encoding the largest DB write.
            self::require_memory($errors
                ? count($errors) * self::ERROR_MEMORY
                : count($loans) * self::EVENT_MEMORY + $largestloanbytes * 4
            );
        }
        if (!$headers) {
            throw new \moodle_exception('csvinvalidheader', 'mod_schoollibrary');
        }
        return [$loans, $errors];
    }

    /**
     * Reserve memory for upcoming allocations under the current PHP memory limit.
     *
     * @param int $bytes Estimated allocation.
     * @throws \moodle_exception If the request needs more memory.
     */
    public static function require_memory(int $bytes): void {
        $limit = get_real_size(ini_get('memory_limit'));
        if ($limit > 0 && $bytes > $limit - memory_get_usage(true) - self::MEMORY_HEADROOM) {
            throw new \moodle_exception('csvmemorylimit', 'mod_schoollibrary');
        }
    }

    /**
     * Resolve an exact group name and a unique active student within it.
     *
     * @param string $groupname CSV group name.
     * @param string $email CSV email address.
     * @return array Group ID, student ID and validation errors by column.
     */
    private function check_participants(string $groupname, string $email): array {
        global $DB;

        $groups = $this->groupsbyname[$groupname] ?? [];
        $errors = [];
        if (count($groups) !== 1) {
            $errors['group'] = $groups ? 'csvambiguousgroup' : 'csvunknowngroup';
        }
        if ($email === '') {
            $errors['student_email'] = 'csvmissingemail';
        }
        if ($errors) {
            return [0, 0, $errors];
        }

        $groupid = reset($groups);
        // Match within the course before applying the register's active student and group rules.
        self::require_memory(4 * strlen($email));
        $this->usersbyemail[$email] ??= $DB->get_fieldset_sql(
            'SELECT u.id FROM {user} u WHERE u.deleted = 0 AND u.id IN (' . $this->enrolledsql . ') AND '
                . $DB->sql_equal('u.email', ':csvemail', false),
            $this->enrolledparams + ['csvemail' => $email],
        );
        $userids = $this->usersbyemail[$email];
        if (!$userids) {
            return [$groupid, 0, ['student_email' => 'csvunknownemail']];
        }

        $this->studentsbygroup[$groupid] ??= schoollibrary_get_loan_students($this->coursecontext, $groupid);
        $matches = array_intersect_key($this->studentsbygroup[$groupid], array_fill_keys($userids, true));
        if (count($matches) !== 1) {
            return [$groupid, 0, ['student_email' => $matches ? 'csvambiguousemail' : 'invalidloanstudent']];
        }
        return [$groupid, array_key_first($matches), []];
    }

    /**
     * Convert DD.MM.YYYY into the calendar format used by the register.
     *
     * @param string $value CSV date field.
     * @return string Date field for the register validator.
     */
    private static function normalise_date(string $value): string {
        return preg_replace('/\A([0-9]{2})\.([0-9]{2})\.([0-9]{4})\z/', '$3-$2-$1', $value);
    }

    /**
     * Read semicolon-delimited records and retain their starting physical line numbers.
     *
     * @param string $csv Uploaded file content.
     * @return \Generator Fields indexed by the line where each record starts.
     */
    private static function read_records(string $csv): \Generator {
        if (!mb_check_encoding($csv, 'UTF-8') || str_contains($csv, "\0")) {
            throw new \moodle_exception('csvinvalidencoding', 'mod_schoollibrary');
        }
        if (str_starts_with($csv, "\xEF\xBB\xBF")) {
            self::require_memory(strlen($csv));
            $csv = substr($csv, 3);
        }
        $offset = 0;
        $line = 1;
        $startline = 1;
        $fields = [];
        $length = strlen($csv);
        // The anchored alternatives accept escaped double quotes only inside a fully quoted field.
        $pattern = '/\G(?:"((?:[^"]++|"")*+)"|([^";\r\n]*+))(;|\r\n|\n|\r|\z)/';
        while ($offset < $length) {
            // A field match can copy the record text, a captured field and its unescaped value.
            self::require_memory(3 * ($length - $offset));
            if (!preg_match($pattern, $csv, $matches, PREG_UNMATCHED_AS_NULL, $offset)) {
                throw new \moodle_exception('csvinvalidrecord', 'mod_schoollibrary', '', $startline);
            }
            [, $quoted, $unquoted, $delimiter] = $matches;
            $fields[] = $quoted === null ? $unquoted : str_replace('""', '"', $quoted);
            if ($quoted !== null) {
                $line += substr_count($quoted, "\r") + substr_count($quoted, "\n") - substr_count($quoted, "\r\n");
            }
            $offset += strlen($matches[0]);
            if ($delimiter !== ';') {
                yield $startline => $fields;
                $fields = [];
                $startline = ++$line;
            } else if (count($fields) === count(self::REQUIRED_COLUMNS) + count(self::OPTIONAL_COLUMNS)) {
                throw new \moodle_exception('csvinvalidrecord', 'mod_schoollibrary', '', $startline);
            }
        }
        if ($fields) {
            // A final separator at EOF introduces an empty field.
            $fields[] = '';
            yield $startline => $fields;
        }
    }
}
