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

/** Default number of calendar days before the due date to remind students. */
const SCHOOLLIBRARY_DEFAULT_REMINDER_DAYS = 3;

/** @var int Calendar days between 0001-01-01 and 9999-12-31, the limits of the loan date fields. */
const SCHOOLLIBRARY_MAX_LOAN_DAYS = 3652058;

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
 * Read and validate the register's GET filters for the authorized course.
 *
 * @param int $courseid Course ID.
 * @return array Query arguments, group menu and available status filters.
 */
function schoollibrary_read_loan_filters(int $courseid): array {
    $search = $_GET['search'] ?? '';
    if (!is_string($search)) {
        throw new moodle_exception('invalidloansearch', 'mod_schoollibrary');
    }
    $group = $_GET['groupid'] ?? '';
    $status = $_GET['status'] ?? '';
    $groups = groups_list_to_menu(groups_get_course_data($courseid)->groups);
    $statuses = ['active', 'overdue', 'returned', 'lost'];
    if ($group !== '' && (!is_string($group) || !isset($groups[$group]))) {
        throw new moodle_exception('invalidloangroup', 'mod_schoollibrary');
    }
    if ($status !== '' && !in_array($status, $statuses, true)) {
        throw new moodle_exception('invalidloanstatusfilter', 'mod_schoollibrary');
    }

    return [['groupid' => (int)$group, 'status' => $status, 'search' => clean_param($search, PARAM_RAW)], $groups, $statuses];
}

/**
 * Get the displayed dates for a loan in the site timezone.
 *
 * @param stdClass $loan Loan record.
 * @return array Issue date, due date and actual return date in the current language.
 */
function schoollibrary_loan_display_dates(stdClass $loan): array {
    $dateformat = get_string('strftimedate', 'langconfig');
    $timezone = core_date::get_server_timezone();
    return [
        userdate($loan->issuedate, $dateformat, $timezone),
        userdate($loan->duedate, $dateformat, $timezone),
        $loan->returndate === null ? '' : userdate($loan->returndate, $dateformat, $timezone),
    ];
}

/**
 * Get the display label for an effective loan status.
 *
 * @param string $status Effective loan status.
 * @return string The localized label or the stored value if no label exists.
 */
function schoollibrary_loan_status_label(string $status): string {
    $key = 'status' . $status;
    return get_string_manager()->string_exists($key, 'mod_schoollibrary') ? get_string($key, 'mod_schoollibrary') : $status;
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
 * Validate a duration from the site setting.
 *
 * @param mixed $value Configured duration.
 * @return int|false Calendar days or false for an invalid value.
 */
function schoollibrary_parse_loan_days($value): int|false {
    return filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => SCHOOLLIBRARY_MAX_LOAN_DAYS],
    ]);
}

/**
 * Get the site's default loan duration in calendar days.
 *
 * @return int Default loan duration.
 */
function schoollibrary_get_loan_days(): int {
    return schoollibrary_parse_loan_days(get_config('mod_schoollibrary', 'defaultloandays')) ?: SCHOOLLIBRARY_DEFAULT_LOAN_DAYS;
}

/**
 * Calculate the default due date by adding calendar days in the site timezone.
 *
 * @param DateTimeImmutable $issuedate Issue date in the site timezone.
 * @return DateTimeImmutable Default due date.
 */
function schoollibrary_default_due_date(DateTimeImmutable $issuedate): DateTimeImmutable {
    return $issuedate->add(new DateInterval('P' . schoollibrary_get_loan_days() . 'D'))->setTime(0, 0);
}

/**
 * Format a stored timestamp as a calendar date in the site timezone.
 * @param int $timestamp Stored loan date.
 * @return string Calendar date in YYYY-MM-DD format.
 */
function schoollibrary_loan_calendar_day(int $timestamp): string {
    return (new DateTimeImmutable('@' . $timestamp))->setTimezone(core_date::get_server_timezone_object())->format('Y-m-d');
}

/**
 * Validate the title and dates shared by loan creation and editing.
 * @param string $booktitle Title entered by the librarian.
 * @param string $issuedate Issue date in YYYY-MM-DD format.
 * @param string $duedate Manual due date in YYYY-MM-DD format, or empty for the default.
 * @return array Issue and due dates in the site timezone.
 */
function schoollibrary_validate_loan_fields(string $booktitle, string $issuedate, string $duedate): array {
    [$issue, $due, $errors] = schoollibrary_check_loan_fields($booktitle, $issuedate, $duedate);
    if ($errors) {
        throw new moodle_exception(reset($errors), 'mod_schoollibrary');
    }
    return [$issue, $due];
}

/**
 * Check loan fields and collect errors by field.
 *
 * @param string $booktitle Title entered by the librarian.
 * @param string $issuedate Issue date in YYYY-MM-DD format.
 * @param string $duedate Manual due date in YYYY-MM-DD format, or empty for the default.
 * @return array Issue and due dates, followed by field names mapped to error string identifiers.
 */
function schoollibrary_check_loan_fields(string $booktitle, string $issuedate, string $duedate): array {
    $errors = [];
    if (preg_match('/(*UCP)^\s*$/uD', $booktitle)) {
        $errors['book'] = 'missingbooktitle';
    }
    $issue = schoollibrary_parse_loan_date($issuedate);
    if (!$issue) {
        $errors['issued_on'] = 'invalidissuedate';
    }
    $due = $duedate === '' ? ($issue ? schoollibrary_default_due_date($issue) : null) : schoollibrary_parse_loan_date($duedate);
    if (($issue || $duedate !== '') && (!$due || (int)$due->format('Y') > 9999)) {
        $errors['due_on'] = 'invalidduedate';
    } else if ($due && $issue && $due < $issue) {
        $errors['due_on'] = 'duedatebeforeissue';
    }
    return [$issue, $due, $errors];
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
    global $DB;

    [, , $context, $instance] = schoollibrary_require_loan_participants($cmid, $groupid, $studentid);
    [$issue, $due] = schoollibrary_validate_loan_fields($booktitle, $issuedate, $duedate);
    $loan = schoollibrary_prepare_loan($instance->id, $groupid, $studentid, $booktitle, $issue, $due, $comment);

    $transaction = $DB->start_delegated_transaction();
    try {
        $event = schoollibrary_insert_loan($context, $loan);
        $loan->id = $event->objectid;
        $loan->returndate = null;
        $loan->returnedby = null;
        $event->add_record_snapshot('schoollibrary_loan', $loan);
        $event->trigger();
    } catch (Throwable $exception) {
        $transaction->rollback($exception);
    }
    $transaction->allow_commit();

    return $event->objectid;
}

/**
 * Prepare a new active loan from validated participants and fields.
 *
 * @param int $instanceid Authorised School Library instance ID.
 * @param int $groupid Selected group ID.
 * @param int $studentid Selected user ID.
 * @param string $booktitle Book title.
 * @param DateTimeImmutable $issue Loan date.
 * @param DateTimeImmutable $due Due date.
 * @param string $comment Optional plain-text comment.
 * @return stdClass Loan record.
 */
function schoollibrary_prepare_loan(
    int $instanceid,
    int $groupid,
    int $studentid,
    string $booktitle,
    DateTimeImmutable $issue,
    DateTimeImmutable $due,
    string $comment,
): stdClass {
    global $USER;

    return (object) [
        'schoollibraryid' => $instanceid,
        'groupid' => $groupid,
        'studentid' => $studentid,
        'booktitle' => $booktitle,
        'issuedate' => $issue->getTimestamp(),
        'duedate' => $due->getTimestamp(),
        'status' => 'active',
        'comment' => $comment === '' ? null : $comment,
        'issuedby' => $USER->id,
    ];
}

/**
 * Insert a prepared loan and create its event for the caller to trigger.
 *
 * @param context_module $context Authorised activity context.
 * @param stdClass $loan Prepared loan.
 * @param array $other Additional event data.
 * @return \mod_schoollibrary\event\loan_created Creation event.
 */
function schoollibrary_insert_loan(context_module $context, stdClass $loan, array $other = []): \mod_schoollibrary\event\loan_created {
    global $DB;

    return \mod_schoollibrary\event\loan_created::create([
        'context' => $context,
        'objectid' => $DB->insert_record('schoollibrary_loan', $loan),
        'relateduserid' => $loan->studentid,
        'other' => $other ?: null,
    ]);
}

/**
 * Save all prepared CSV loans together and dispatch their events after commit.
 *
 * @param context_module $context Authorised activity context.
 * @param stdClass[] $loans Prepared loan records.
 */
function schoollibrary_insert_csv_loans(context_module $context, array $loans): void {
    global $DB;

    // The transaction must commit here before observers can receive any events.
    $DB->transactions_forbidden();
    $transaction = $DB->start_delegated_transaction();
    $events = [];
    try {
        foreach ($loans as $loan) {
            // Roll back if actual memory use grows beyond the estimate made before starting the transaction.
            \mod_schoollibrary\local\loan_import::require_memory(4 * (strlen($loan->booktitle) + strlen($loan->comment ?? '')));
            $events[] = schoollibrary_insert_loan($context, $loan, ['source' => 'csv']);
        }
    } catch (Throwable $exception) {
        $transaction->rollback($exception);
    }
    $transaction->allow_commit();

    foreach ($events as $event) {
        $event->trigger();
    }
}

/**
 * Read a loan belonging to the given activity instance.
 *
 * @param int $instanceid Authorised School Library instance ID.
 * @param int $loanid Loan ID.
 * @return stdClass Loan record.
 */
function schoollibrary_require_loan(int $instanceid, int $loanid): stdClass {
    global $DB;

    $loan = $DB->get_record('schoollibrary_loan', ['id' => $loanid, 'schoollibraryid' => $instanceid]);
    if (!$loan) {
        throw new moodle_exception('loanmissing', 'mod_schoollibrary');
    }
    return $loan;
}

/**
 * Read an active loan belonging to the given activity instance.
 * @param int $instanceid Authorised School Library instance ID.
 * @param int $loanid Loan ID.
 * @return stdClass Active loan record.
 */
function schoollibrary_require_active_loan(int $instanceid, int $loanid): stdClass {
    $loan = schoollibrary_require_loan($instanceid, $loanid);
    if ($loan->status !== 'active') {
        throw new moodle_exception('loanalreadyclosed', 'mod_schoollibrary');
    }
    return $loan;
}

/**
 * Acquire the lock shared by operations that change a loan.
 * @param int $loanid Loan ID.
 * @return \core\lock\lock Loan lock to release after the operation.
 */
function schoollibrary_acquire_loan_lock(int $loanid): \core\lock\lock {
    $lockfactory = \core\lock\lock_config::get_lock_factory('mod_schoollibrary');
    $lock = $lockfactory->get_lock('loan_' . $loanid, 10);
    if (!$lock) {
        throw new moodle_exception('loanlocktimeout', 'mod_schoollibrary');
    }
    return $lock;
}

/**
 * Delete a loan from the authorised activity.
 *
 * @param int $cmid Course module ID.
 * @param int $loanid Loan ID.
 */
function schoollibrary_delete_loan(int $cmid, int $loanid): void {
    global $DB;

    [, , , $instance] = schoollibrary_require_loan_access($cmid);
    $lock = schoollibrary_acquire_loan_lock($loanid);
    try {
        $loan = schoollibrary_require_loan($instance->id, $loanid);
        $DB->delete_records('schoollibrary_loan', ['id' => $loan->id, 'schoollibraryid' => $instance->id]);
    } finally {
        $lock->release();
    }
}

/**
 * Update the editable fields of a loan in the authorised activity.
 * @param int $cmid Course module ID.
 * @param int $loanid Loan ID.
 * @param int $groupid Selected group ID.
 * @param int $studentid Selected user ID.
 * @param string $booktitle Title entered by the librarian.
 * @param string $issuedate Issue date in YYYY-MM-DD format.
 * @param string $duedate Manual due date in YYYY-MM-DD format, or empty for the default.
 * @param string $comment Optional plain-text comment.
 */
function schoollibrary_update_loan(
    int $cmid,
    int $loanid,
    int $groupid,
    int $studentid,
    string $booktitle,
    string $issuedate,
    string $duedate,
    string $comment,
): void {
    global $DB;

    [, , , $instance] = schoollibrary_require_loan_access($cmid);
    $lock = schoollibrary_acquire_loan_lock($loanid);

    try {
        $transaction = $DB->start_delegated_transaction();
        try {
            $loan = schoollibrary_require_loan($instance->id, $loanid);
            schoollibrary_require_loan_participants($cmid, $groupid, $studentid);
            [$issue, $due] = schoollibrary_validate_loan_fields($booktitle, $issuedate, $duedate);
            if ($loan->returndate !== null && $issuedate > schoollibrary_loan_calendar_day($loan->returndate)) {
                throw new moodle_exception('issuedateafterreturn', 'mod_schoollibrary');
            }

            $update = (object) [
                'id' => $loan->id,
                'groupid' => $groupid,
                'studentid' => $studentid,
                'booktitle' => $booktitle,
                'comment' => $comment === '' ? null : $comment,
            ];
            // Keep the original timestamp when the submitted calendar day is unchanged.
            if ($issuedate !== schoollibrary_loan_calendar_day($loan->issuedate)) {
                $update->issuedate = $issue->getTimestamp();
            }
            if ($due->format('Y-m-d') !== schoollibrary_loan_calendar_day($loan->duedate)) {
                $update->duedate = $due->getTimestamp();
            }
            $DB->update_record('schoollibrary_loan', $update);
            schoollibrary_require_loan($instance->id, $loanid);
        } catch (Throwable $exception) {
            $transaction->rollback($exception);
        }
        $transaction->allow_commit();
    } finally {
        $lock->release();
    }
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
    $lock = schoollibrary_acquire_loan_lock($loanid);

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
                if ($return->format('Y-m-d') < schoollibrary_loan_calendar_day($loan->issuedate)) {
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
                $event = \mod_schoollibrary\event\loan_returned::create([
                    'context' => $context,
                    'objectid' => $loan->id,
                    'relateduserid' => $loan->studentid,
                ]);
                $event->add_record_snapshot('schoollibrary_loan', (object) array_replace((array) $loan, (array) $update));
                $event->trigger();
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
 * Get the boundary for comparing stored due dates in the site timezone.
 *
 * A stored due date before this boundary is overdue, regardless of its time of day.
 * When a clock change crosses the date boundary backwards, timestamps for the
 * two dates can interleave and must be compared as calendar dates instead.
 *
 * @param int $timestamp Current instant from the Moodle clock.
 * @return array A timestamp boundary and null, or null and a calendar date.
 */
function schoollibrary_loan_due_boundary(int $timestamp): array {
    $timezone = core_date::get_server_timezone_object();
    $now = (new DateTimeImmutable('@' . $timestamp))->setTimezone($timezone);
    $date = $now->format('Y-m-d');
    $wallclock = new DateTimeImmutable('@' . ($timestamp + $now->getOffset()));
    $wallmidnight = $wallclock->setTime(0, 0)->getTimestamp();
    $transitions = $timezone->getTransitions($wallmidnight - DAYSECS, $wallmidnight + 2 * DAYSECS) ?: [];

    foreach (array_slice($transitions, 1) as $index => $transition) {
        $before = gmdate('Y-m-d', $transition['ts'] - 1 + $transitions[$index]['offset']);
        $after = gmdate('Y-m-d', $transition['ts'] + $transition['offset']);
        if ($after < $before && $after <= $date && $date <= $before) {
            // An overdue loan stays overdue even while the clock revisits the previous date.
            return [null, $transition['ts'] <= $timestamp ? $before : $date];
        }
    }

    // Midnight can occur twice or be skipped. Find the first instant of this date
    // across the offset intervals around midnight, independently of the offset now.
    foreach ($transitions as $index => $transition) {
        $candidate = max($transition['ts'], $wallmidnight - $transition['offset']);
        $nexttransition = $transitions[$index + 1]['ts'] ?? PHP_INT_MAX;
        if ($candidate < $nexttransition && $candidate + $transition['offset'] < $wallmidnight + DAYSECS) {
            return [$candidate, null];
        }
    }
    return [$now->setTime(0, 0)->getTimestamp(), null];
}

/**
 * Compare a stored due date with the current overdue boundary.
 * @param int $duedate Stored due date.
 * @param array $boundary Result of schoollibrary_loan_due_boundary().
 * @return bool Whether the due date has passed.
 */
function schoollibrary_loan_is_overdue(int $duedate, array $boundary): bool {
    [$daystart, $calendardate] = $boundary;
    return $calendardate === null ? $duedate < $daystart : schoollibrary_loan_calendar_day($duedate) < $calendardate;
}

/**
 * Read loans belonging to a single activity instance, including their effective status.
 *
 * Overdue is derived from the stored due date; open loans remain active in storage so
 * return and loss operations continue to use the same open-loan checks.
 *
 * @param int $instanceid School Library instance ID.
 * @param int $groupid Group to include, or 0 for all groups.
 * @param string $status Status to include, or empty for all statuses.
 * @param string $search Literal fragment of the displayed student name or book title.
 * @return array Loan records with student's name and group, indexed and ordered by loan ID.
 */
function schoollibrary_get_loans(int $instanceid, int $groupid = 0, string $status = '', string $search = ''): array {
    global $DB;

    $boundary = schoollibrary_loan_due_boundary(\core\di::get(\core\clock::class)->time());
    [$daystart, $calendardate] = $boundary;
    $namefields = \core_user\fields::for_name()->get_sql('u')->selects;
    $conditions = ['l.schoollibraryid = :instanceid'];
    $params = ['instanceid' => $instanceid];
    if ($groupid !== 0) {
        $conditions[] = 'l.groupid = :groupid';
        $params['groupid'] = $groupid;
    }
    if ($status !== '') {
        $conditions[] = 'l.status = :status';
        $params['status'] = $status === 'overdue' ? 'active' : $status;
        if ($daystart !== null && ($status === 'active' || $status === 'overdue')) {
            $conditions[] = $status === 'overdue' ? 'l.duedate < :daystart' : 'l.duedate >= :daystart';
            $params['daystart'] = $daystart;
        }
    }
    $where = implode(' AND ', $conditions);
    $sql = "SELECT l.*, g.name AS groupname $namefields
              FROM {schoollibrary_loan} l
         LEFT JOIN {groups} g ON g.id = l.groupid
         LEFT JOIN {user} u ON u.id = l.studentid
             WHERE $where
          ORDER BY l.id";

    $loans = $DB->get_records_sql($sql, $params);
    foreach ($loans as $id => $loan) {
        if ($loan->status === 'active' && schoollibrary_loan_is_overdue($loan->duedate, $boundary)) {
            $loan->status = 'overdue';
        }
        if ($calendardate !== null && $status !== '' && $loan->status !== $status) {
            unset($loans[$id]);
        }
    }
    if ($search === '') {
        return $loans;
    }

    $needle = mb_convert_case($search, MB_CASE_FOLD, 'UTF-8');
    return array_filter($loans, static fn($loan) =>
        str_contains(mb_convert_case(fullname($loan), MB_CASE_FOLD, 'UTF-8'), $needle)
        || str_contains(mb_convert_case($loan->booktitle, MB_CASE_FOLD, 'UTF-8'), $needle)
    );
}
