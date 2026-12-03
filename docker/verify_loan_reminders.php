<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Verify due date reminders on a fresh, isolated School Library Compose project.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\clock;
use core\di;
use core\session\manager as session_manager;
use core\task\manager as task_manager;
use mod_schoollibrary\local\loan_import;
use mod_schoollibrary\task\send_loan_reminders;

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/mod/schoollibrary/locallib.php');

$check = static function (bool $passed, string $scenario): void {
    if (!$passed) {
        throw new RuntimeException($scenario);
    }
};
$component = 'mod_schoollibrary';
$moodle = getenv('SCHOOLLIBRARY_EXPECTED_MOODLE') ?: '4.4.1';
$php = getenv('SCHOOLLIBRARY_EXPECTED_PHP') ?: '8.1';
$check(str_starts_with($CFG->release, "$moodle ") && (PHP_VERSION === $php || str_starts_with(PHP_VERSION, "$php.")),
    "The acceptance environment must use Moodle $moodle and PHP $php.");
$check($CFG->noemailever && $DB->count_records('schoollibrary_loan') === 4
    && !$DB->record_exists('notifications', ['component' => $component]),
    'Start with a fresh isolated Compose project containing just the four seeded loans.');

$task = task_manager::get_scheduled_task(send_loan_reminders::class);
$hour = strtotime('2010-03-06T23:00:00Z');
$check($task instanceof send_loan_reminders && !$task->get_disabled() && $task->get_minute() === '0'
    && $task->get_hour() === '*' && $task->get_day() === '*' && $task->get_month() === '*' && $task->get_day_of_week() === '*'
    && $task->get_next_scheduled_time($hour) === $hour + HOURSECS,
    'Moodle must schedule the task at the beginning of every hour.');
$check($DB->record_exists('message_providers', ['component' => $component, 'name' => 'loanreminder']),
    'The reminder provider must be installed.');

$clock = new class implements clock {
    /** @var int Frozen Unix timestamp. */
    public int $timestamp;

    /** @return int Frozen Unix timestamp. */
    public function time(): int {
        return $this->timestamp;
    }

    /** @return DateTimeImmutable Frozen instant. */
    public function now(): DateTimeImmutable {
        return new DateTimeImmutable('@' . $this->time());
    }
};
di::set(clock::class, $clock);
$run = static function (string $instant) use ($clock, $task): void {
    $clock->timestamp = (new DateTimeImmutable($instant))->getTimestamp();
    $task->execute();
};
$expected = [];
$checkreminders = static function (string $scenario) use ($DB, $component, &$expected, $check): void {
    $notifications = $DB->get_records('notifications', ['component' => $component, 'eventtype' => 'loanreminder'], 'id');
    $actual = [];
    foreach ($notifications as $notification) {
        $actual[] = [(int) $notification->useridto, $notification->subject, $notification->fullmessage];
    }
    $check($expected === $actual, $scenario . ' (found ' . count($actual) . ' reminders)');
};

$cmid = (int) get_config($component, 'democmid');
$cm = get_coursemodule_from_id('schoollibrary', $cmid, 0, false, MUST_EXIST);
$context = context_module::instance($cmid);
$groupa = groups_get_group_by_idnumber($cm->course, 'schoollibrary-a');
$groupb = groups_get_group_by_idnumber($cm->course, 'schoollibrary-b');
$studenta = $DB->get_record('user', ['username' => 'demo_student_a'], '*', MUST_EXIST);
$studentb = $DB->get_record('user', ['username' => 'demo_student_b'], '*', MUST_EXIST);
$DB->set_field('user', 'lang', 'ru', ['id' => $studenta->id]);
$DB->set_field('user', 'lang', 'en', ['id' => $studentb->id]);
session_manager::set_user($DB->get_record('user', ['username' => 'demo_librarian'], '*', MUST_EXIST));

$CFG->timezone = 'UTC';
set_config('enablenotifications', 0, $component);
set_config('reminderdays', 3, $component);
$title = 'Manual test book {$a->duedate}';
$loanid = schoollibrary_create_loan($cmid, $groupa->id, $studenta->id, $title, '2010-03-01', '2010-03-10');
$returned = schoollibrary_create_loan($cmid, $groupa->id, $studenta->id, 'Returned', '2010-03-01', '2010-03-10');
schoollibrary_close_loan($cmid, $returned, true, '2010-03-05');
$lost = schoollibrary_create_loan($cmid, $groupa->id, $studenta->id, 'Lost', '2010-03-01', '2010-03-10');
schoollibrary_close_loan($cmid, $lost, false);
$overdue = schoollibrary_create_loan($cmid, $groupa->id, $studenta->id, 'Overdue', '2010-03-01', '2010-03-05');

set_config('enablenotifications', 1, $component);
$run('2010-03-06T23:59:59Z');
$checkreminders('No reminder before the first calendar day of the window');
set_config('enablenotifications', 0, $component);
$run('2010-03-07T00:00:00Z');
$checkreminders('No reminder when the global setting is off');
set_config('enablenotifications', 1, $component);
$run('2010-03-07T01:00:00Z');
$expected[] = [(int) $studenta->id, 'Напоминание о возврате книги',
    'Пожалуйста, верните книгу «' . $title . '» до конца дня 2010-03-10.'];
$checkreminders('Only the open manual loan receives a reminder in Russian');
$sent = $DB->get_field('schoollibrary_loan', 'remindersent', ['id' => $loanid], MUST_EXIST);
$check((int) $sent === $clock->time(), 'Sending a reminder must record its time.');
foreach ([$returned, $lost, $overdue] as $ineligible) {
    $check($DB->get_field('schoollibrary_loan', 'remindersent', ['id' => $ineligible], MUST_EXIST) === null,
        'Returned, lost and overdue loans must stay unmarked.');
}
$run('2010-03-07T02:00:00Z');
$checkreminders('Repeating a run inside the window does not duplicate the reminder');
schoollibrary_update_loan($cmid, $loanid, $groupa->id, $studenta->id, $title, '2010-03-01', '2010-03-11', '');
$run('2010-03-08T00:00:00Z');
$checkreminders('Moving the due date does not create another reminder');
$check($DB->get_field('schoollibrary_loan', 'remindersent', ['id' => $loanid], MUST_EXIST) === $sent,
    'Editing the due date must preserve the original send marker.');

$file = get_file_storage()->create_file_from_string([
    'contextid' => $context->id, 'component' => $component, 'filearea' => 'reminderverification',
    'itemid' => 0, 'filepath' => '/', 'filename' => 'reminder-verification.csv',
], "group;student_email;book;issued_on;due_on\n{$groupb->name};{$studentb->email};CSV test book;2010-03-01;2010-04-03\n");
$import = new loan_import(context_course::instance($cm->course), $cm->instance);
[$loans, $errors] = $import->prepare($file);
$check(!$errors && count($loans) === 1, 'The CSV fixture must pass the real importer.');
schoollibrary_insert_csv_loans($context, $loans);
$file->delete();
$check(!$DB->record_exists('notifications', ['component' => $component, 'eventtype' => 'loancreated']),
    'CSV imports must stay silent until the reminder window.');
set_config('reminderdays', 2, $component);
$run('2010-03-31T23:59:59Z');
$checkreminders('The shorter setting excludes the previous opening day for the CSV loan');
$run('2010-04-03T23:00:00Z');
$expected[] = [(int) $studentb->id, 'Book return reminder', 'Please return “CSV test book” by 2010-04-03.'];
$checkreminders('A missed opening window is caught on the due date for an English-language CSV recipient');

set_config('reminderdays', 0, $component);
schoollibrary_create_loan($cmid, $groupb->id, $studentb->id, 'Due day only', '2010-04-01', '2010-04-10');
$run('2010-04-09T23:59:59Z');
$checkreminders('A setting of zero excludes the previous day');
$run('2010-04-10T00:00:00Z');
$expected[] = [(int) $studentb->id, 'Book return reminder', 'Please return “Due day only” by 2010-04-10.'];
$checkreminders('A setting of zero includes the due day');

$CFG->timezone = 'America/St_Johns';
$fallback = schoollibrary_create_loan($cmid, $groupb->id, $studentb->id, 'Repeated date', '2009-10-30', '2009-10-31');
$DB->set_field('schoollibrary_loan', 'duedate', strtotime('2009-11-01T03:15:00Z'), ['id' => $fallback]);
$run('2009-11-01T02:30:00Z');
$checkreminders('At the first midnight a due timestamp in the upcoming repeated day is already overdue');
$run('2009-11-01T02:31:01Z');
$checkreminders('Winding the clock back across midnight does not reopen the window');

$CFG->timezone = 'Europe/Berlin';
set_config('reminderdays', 1, $component);
schoollibrary_create_loan($cmid, $groupb->id, $studentb->id, 'Short calendar day', '2010-03-26', '2010-03-29');
$run('2010-03-27T22:59:59Z');
$checkreminders('The shortened day does not start the window on the previous calendar day');
$run('2010-03-27T23:00:00Z');
$expected[] = [(int) $studentb->id, 'Book return reminder', 'Please return “Short calendar day” by 2010-03-29.'];
$checkreminders('The window opens at the start of the shortened calendar day');

$CFG->timezone = 'UTC';
set_config('reminderdays', PHP_INT_MAX, $component);
schoollibrary_create_loan($cmid, $groupb->id, $studentb->id, 'Largest window', '2010-03-01', '9999-12-31');
$run('9999-12-30T00:00:00Z');
$expected[] = [(int) $studentb->id, 'Book return reminder', 'Please return “Largest window” by 9999-12-31.'];
$checkreminders('The maximum setting must not overflow');

$CFG->timezone = 'Pacific/Pago_Pago';
schoollibrary_create_loan($cmid, $groupb->id, $studentb->id, 'Expanded year', '2010-03-01', '9999-12-31');
$CFG->timezone = 'Pacific/Kiritimati';
set_config('reminderdays', 1, $component);
$run('9999-12-30T10:00:00Z');
$expected[] = [(int) $studentb->id, 'Book return reminder', 'Please return “Expanded year” by 10000-01-01.'];
$checkreminders('A timezone change can move a stored due date into year 10000');

echo "Loan reminder checks passed on Moodle {$CFG->release} with PHP " . PHP_VERSION . ".\n";
