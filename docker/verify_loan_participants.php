<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Regression check for the shared loan validator against Docker demo data.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require_once(getcwd() . '/config.php');
require_once($CFG->dirroot . '/mod/schoollibrary/locallib.php');

$cmid = (int)get_config('mod_schoollibrary', 'democmid');
$courseid = $DB->get_field('course_modules', 'course', ['id' => $cmid], MUST_EXIST);
$groupa = groups_get_group_by_idnumber($courseid, 'schoollibrary-a')->id;
$groupb = groups_get_group_by_idnumber($courseid, 'schoollibrary-b')->id;
$groupc = groups_get_group_by_idnumber($courseid, 'schoollibrary-c')->id;
$studenta = $DB->get_field('user', 'id', ['username' => 'demo_student_a'], MUST_EXIST);
$studentb = $DB->get_field('user', 'id', ['username' => 'demo_student_b'], MUST_EXIST);
$studentc = $DB->get_field('user', 'id', ['username' => 'demo_student_suspended'], MUST_EXIST);
\core\session\manager::set_user(get_complete_user_data('username', 'demo_librarian'));

$expectrejection = static function (int $groupid, int $studentid, string $errorcode) use ($cmid): void {
    try {
        schoollibrary_require_loan_participants($cmid, $groupid, $studentid);
    } catch (moodle_exception $exception) {
        if ($exception->errorcode === $errorcode) {
            return;
        }
        throw $exception;
    }
    throw new RuntimeException("Expected $errorcode for group $groupid and user $studentid.");
};

schoollibrary_require_loan_participants($cmid, $groupa, $studenta);
schoollibrary_require_loan_participants($cmid, $groupb, $studentb);
$expectrejection($groupb, $studenta, 'invalidloanstudent');
$expectrejection($groupa, $studentb, 'invalidloanstudent');
$expectrejection($groupc, $studentc, 'invalidloanstudent');
$expectrejection(0, $studenta, 'invalidloangroup');

// Retain the student's enrolment and group membership to test a stale reference.
$transaction = $DB->start_delegated_transaction();
$rollback = new RuntimeException('Discard the temporary deleted-user fixture.');
try {
    $DB->set_field('user', 'deleted', 1, ['id' => $studenta]);
    $expectrejection($groupa, $studenta, 'invalidloanstudent');
} finally {
    try {
        $transaction->rollback($rollback);
    } catch (RuntimeException $exception) {
        if ($exception !== $rollback) {
            throw $exception;
        }
    }
}
schoollibrary_require_loan_participants($cmid, $groupa, $studenta);
echo "Loan participant validation passed.\n";
