<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Local helpers shared by School Library operations.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/** @var int Default loan duration in calendar days. */
const SCHOOLLIBRARY_DEFAULT_LOAN_DAYS = 14;

/**
 * Resolve an activity and enforce access to its loan register.
 *
 * @param int $cmid Course module ID.
 * @return array Course, course module, module context and library instance.
 */
function schoollibrary_require_loan_access(int $cmid): array {
    global $DB;

    [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'schoollibrary');
    require_login($course, false, $cm);

    $context = context_module::instance($cm->id);
    require_capability('mod/schoollibrary:manageloans', $context);

    $instance = $DB->get_record('schoollibrary', ['id' => $cm->instance, 'course' => $course->id], '*', MUST_EXIST);
    return [$course, $cm, $context, $instance];
}

/**
 * Get eligible students in a group of an already authorised library course.
 *
 * @param context_course $context Course context obtained from the library activity.
 * @param int $groupid Selected group ID.
 * @return array Eligible users indexed by user ID.
 */
function schoollibrary_get_loan_students(context_course $context, int $groupid): array {
    $group = groups_get_group($groupid, 'id, courseid');
    if (!$group || (int)$group->courseid !== (int)$context->instanceid) {
        throw new moodle_exception('invalidloangroup', 'mod_schoollibrary');
    }

    [$enrolledsql, $params] = get_enrolled_sql($context, '', 0, true);
    $names = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
    $students = [];
    foreach (get_archetype_roles('student') as $role) {
        // Library access covers all groups, even when their membership is hidden elsewhere in Moodle.
        $students += get_role_users(
            $role->id, $context, true, "u.id, $names", 'u.lastname, u.firstname, u.id',
            true, $groupid, '', '', "u.suspended = 0 AND u.id IN ($enrolledsql)", $params
        );
    }
    return $students;
}

/**
 * Require permission and a valid group and student for a loan operation.
 *
 * @param int $cmid Course module ID.
 * @param int $groupid Selected group ID.
 * @param int $studentid Selected user ID.
 * @return array Authorised course, course module, module context and library instance.
 */
function schoollibrary_require_loan_participants(int $cmid, int $groupid, int $studentid): array {
    $activity = schoollibrary_require_loan_access($cmid);
    $students = schoollibrary_get_loan_students($activity[2]->get_course_context(), $groupid);
    if (!isset($students[$studentid])) {
        throw new moodle_exception('invalidloanstudent', 'mod_schoollibrary');
    }
    return $activity;
}

/**
 * Parse a YYYY-MM-DD calendar date in the site timezone.
 *
 * @param string $value Calendar date from the form or import.
 * @return DateTimeImmutable|null Local start of day, or null for an invalid date.
 */
function schoollibrary_parse_loan_date(string $value): ?DateTimeImmutable {
    if (!preg_match('/^(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value)) {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, core_date::get_server_timezone_object());
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}

/**
 * Calculate the default due date by adding calendar days in the site timezone.
 *
 * @param DateTimeImmutable $issuedate Issue date in the site timezone.
 * @return DateTimeImmutable Default due date.
 */
function schoollibrary_default_due_date(DateTimeImmutable $issuedate): DateTimeImmutable {
    return $issuedate->add(new DateInterval('P' . SCHOOLLIBRARY_DEFAULT_LOAN_DAYS . 'D'))->setTime(0, 0);
}

/**
 * Create an active loan on behalf of the current user and publish its creation event.
 *
 * @param int $cmid Course module ID.
 * @param int $groupid Selected group ID.
 * @param int $studentid Selected user ID.
 * @param string $booktitle Title entered by the librarian.
 * @param string $issuedate Issue date in YYYY-MM-DD format.
 * @param string $duedate Manual due date in YYYY-MM-DD format, or empty for the default.
 * @param string $comment Optional plain-text comment.
 * @return int ID of the created loan.
 */
function schoollibrary_create_loan(
    int $cmid,
    int $groupid,
    int $studentid,
    string $booktitle,
    string $issuedate,
    string $duedate = '',
    string $comment = '',
): int {
    global $DB, $USER;

    [, , $context, $instance] = schoollibrary_require_loan_participants($cmid, $groupid, $studentid);
    if (preg_match('/(*UCP)^\s*$/uD', $booktitle)) {
        throw new moodle_exception('missingbooktitle', 'mod_schoollibrary');
    }
    $issue = schoollibrary_parse_loan_date($issuedate);
    if (!$issue) {
        throw new moodle_exception('invalidissuedate', 'mod_schoollibrary');
    }
    $due = $duedate === '' ? schoollibrary_default_due_date($issue) : schoollibrary_parse_loan_date($duedate);
    if (!$due) {
        throw new moodle_exception('invalidduedate', 'mod_schoollibrary');
    }
    if ($due < $issue) {
        throw new moodle_exception('duedatebeforeissue', 'mod_schoollibrary');
    }

    $loan = (object) [
        'schoollibraryid' => $instance->id,
        'groupid' => $groupid,
        'studentid' => $studentid,
        'booktitle' => $booktitle,
        'issuedate' => $issue->getTimestamp(),
        'duedate' => $due->getTimestamp(),
        'status' => 'active',
        'comment' => $comment === '' ? null : $comment,
        'issuedby' => $USER->id,
    ];

    $transaction = $DB->start_delegated_transaction();
    try {
        $loanid = $DB->insert_record('schoollibrary_loan', $loan);
        \mod_schoollibrary\event\loan_created::create([
            'context' => $context,
            'objectid' => $loanid,
            'relateduserid' => $studentid,
        ])->trigger();
    } catch (Throwable $exception) {
        $transaction->rollback($exception);
    }
    $transaction->allow_commit();

    return $loanid;
}

/**
 * Read an active loan belonging to the given activity instance.
 *
 * @param int $instanceid Authorised School Library instance ID.
 * @param int $loanid Loan ID.
 * @return stdClass Active loan record.
 */
function schoollibrary_require_active_loan(int $instanceid, int $loanid): stdClass {
    global $DB;

    $loan = $DB->get_record('schoollibrary_loan', ['id' => $loanid, 'schoollibraryid' => $instanceid]);
    if (!$loan) {
        throw new moodle_exception('loanmissing', 'mod_schoollibrary');
    }
    if ($loan->status !== 'active') {
        throw new moodle_exception('loanalreadyclosed', 'mod_schoollibrary');
    }
    return $loan;
}

/**
 * Close an active loan for the current user.
 *
 * @param int $cmid Course module ID.
 * @param int $loanid Loan ID.
 * @param bool $returned Whether the book was returned or lost.
 * @param string $returndate Return date in YYYY-MM-DD format, or empty for the current site date.
 */
function schoollibrary_close_loan(int $cmid, int $loanid, bool $returned, string $returndate = ''): void {
    global $DB, $USER;

    [, , $context, $instance] = schoollibrary_require_loan_access($cmid);
    $lockfactory = \core\lock\lock_config::get_lock_factory('mod_schoollibrary');
    $lock = $lockfactory->get_lock('loan_' . $loanid, 10);
    if (!$lock) {
        throw new moodle_exception('loanlocktimeout', 'mod_schoollibrary');
    }

    try {
        $transaction = $DB->start_delegated_transaction();
        try {
            $loan = schoollibrary_require_active_loan($instance->id, $loanid);
            $update = (object) [
                'id' => $loan->id,
                'status' => $returned ? 'returned' : 'lost',
                'returndate' => null,
                'returnedby' => null,
            ];
            if ($returned) {
                $return = $returndate === ''
                    ? new DateTimeImmutable('today', core_date::get_server_timezone_object())
                    : schoollibrary_parse_loan_date($returndate);
                if (!$return) {
                    throw new moodle_exception('invalidreturndate', 'mod_schoollibrary');
                }
                $issue = (new DateTimeImmutable('@' . $loan->issuedate))->setTimezone($return->getTimezone());
                if ($return->format('Y-m-d') < $issue->format('Y-m-d')) {
                    throw new moodle_exception('returndatebeforeissue', 'mod_schoollibrary');
                }
                $update->returndate = $return->getTimestamp();
                $update->returnedby = $USER->id;
            }

            $DB->update_record('schoollibrary_loan', $update);
            // The activity may have been deleted before the update reached the loan.
            if (!$DB->record_exists('schoollibrary_loan', [
                'id' => $loan->id,
                'schoollibraryid' => $instance->id,
                'status' => $update->status,
            ])) {
                throw new moodle_exception('loanmissing', 'mod_schoollibrary');
            }
            if ($returned) {
                \mod_schoollibrary\event\loan_returned::create([
                    'context' => $context,
                    'objectid' => $loan->id,
                    'relateduserid' => $loan->studentid,
                ])->trigger();
            }
        } catch (Throwable $exception) {
            $transaction->rollback($exception);
        }
        $transaction->allow_commit();
    } finally {
        $lock->release();
    }
}

/**
 * Read loans belonging to a single activity instance.
 *
 * @param int $instanceid School Library instance ID.
 * @param int $groupid Group to include, or 0 for all groups.
 * @param string $status Status to include, or empty for all statuses.
 * @param string $search Literal fragment of the displayed student name or book title.
 * @return array Loan records with student's name and group, indexed and ordered by loan ID.
 */
function schoollibrary_get_loans(int $instanceid, int $groupid = 0, string $status = '', string $search = ''): array {
    global $DB;

    $namefields = \core_user\fields::for_name()->get_sql('u')->selects;
    $conditions = ['l.schoollibraryid = :instanceid'];
    $params = ['instanceid' => $instanceid];
    if ($groupid !== 0) {
        $conditions[] = 'l.groupid = :groupid';
        $params['groupid'] = $groupid;
    }
    if ($status !== '') {
        $conditions[] = 'l.status = :status';
        $params['status'] = $status;
    }
    $where = implode(' AND ', $conditions);
    $sql = "SELECT l.*, g.name AS groupname $namefields
              FROM {schoollibrary_loan} l
         LEFT JOIN {groups} g ON g.id = l.groupid
         LEFT JOIN {user} u ON u.id = l.studentid
             WHERE $where
          ORDER BY l.id";

    $loans = $DB->get_records_sql($sql, $params);
    if ($search === '') {
        return $loans;
    }

    $needle = mb_convert_case($search, MB_CASE_FOLD, 'UTF-8');
    return array_filter($loans, static fn($loan) =>
        str_contains(mb_convert_case(fullname($loan), MB_CASE_FOLD, 'UTF-8'), $needle)
        || str_contains(mb_convert_case($loan->booktitle, MB_CASE_FOLD, 'UTF-8'), $needle)
    );
}
