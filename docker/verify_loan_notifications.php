<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Verify the four loan notifications on a fresh, isolated School Library Compose project.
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
require_once($CFG->libdir . '/adminlib.php');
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

$strings = get_string_manager();
$checktranslation = static function (string $key) use ($component, $strings, $check): void {
    $english = $strings->get_string($key, $component, null, 'en');
    $russian = $strings->get_string($key, $component, null, 'ru');
    $check($english !== '' && $russian !== '' && $english !== '[[' . $key . ']]' && $russian !== $english,
        'Expected English and Russian translations for ' . $key);
};
foreach (['loancreated', 'loanreminder', 'loanoverdue', 'loanreturned'] as $provider) {
    $check($DB->record_exists('message_providers', ['component' => $component, 'name' => $provider]),
        'Expected installed message provider ' . $provider);
    $checktranslation('messageprovider:' . $provider);
}
$checktranslation('tasksendloanreminders');

session_manager::set_user(get_admin());
$section = core_plugin_manager::instance()->get_plugin_info($component)->get_settings_section_name();
$page = admin_get_root()->locate($section);
$check($page instanceof admin_settingpage, 'The School Library site settings page must exist.');
$settings = array_column((array) $page->settings, null, 'name');
foreach (['enablenotifications' => 0, 'reminderdays' => 3] as $name => $default) {
    $setting = $settings[$name] ?? null;
    $check($setting instanceof admin_setting && (string) $setting->get_defaultsetting() === (string) $default
        && (string) $setting->get_setting() === (string) $default, 'Expected initial setting ' . $name . ' = ' . $default);
    $checktranslation($name);
    $checktranslation($name . '_desc');
}
$check($settings['reminderdays']->write_setting('1') === '' && (string) get_config($component, 'reminderdays') === '1',
    'The settings page must save a changed reminder lead time.');
// Loading the admin tree initializes the theme in the site context. Start a new page for course actions.
$PAGE = new moodle_page();

$clock = new class implements clock {
    /** @var int Frozen Unix timestamp. */
    public int $timestamp = 0;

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
$expect = static function (stdClass $student, string $provider, string $book, string $due = '') use (&$expected): void {
    [$subject, $body] = match ([$student->lang, $provider]) {
        ['ru', 'loancreated'] => ['Книга выдана', "Вам выдали книгу «{$book}»."],
        ['ru', 'loanreminder'] => ['Напоминание о возврате книги', "Пожалуйста, верните книгу «{$book}» до конца дня $due."],
        ['ru', 'loanoverdue'] => [
            'Просрочен возврат книги',
            "Срок возврата книги «{$book}» истёк $due. Пожалуйста, верните книгу.",
        ],
        ['ru', 'loanreturned'] => ['Книга возвращена', "Вы вернули книгу «{$book}»."],
        ['en', 'loancreated'] => ['Book borrowed', "You borrowed “{$book}”."],
        ['en', 'loanreminder'] => ['Book return reminder', "Please return “{$book}” by $due."],
        ['en', 'loanoverdue'] => ['Book return overdue', "The return date for “{$book}” was $due. Please return the book."],
        ['en', 'loanreturned'] => ['Book returned', "You returned “{$book}”."],
    };
    $expected[] = [$provider, (int) $student->id, $subject, $body];
};
$checknotifications = static function (string $scenario) use ($DB, $component, &$expected, $check): void {
    $notifications = $DB->get_records('notifications', ['component' => $component], 'id');
    $actual = [];
    foreach ($notifications as $notification) {
        $actual[] = [$notification->eventtype, (int) $notification->useridto, $notification->subject, $notification->fullmessage];
    }
    $check($expected === $actual, $scenario . ' (expected ' . count($expected) . ', found ' . count($actual) . ' notifications)');
};
$markers = static function (int $loanid) use ($DB): array {
    $loan = $DB->get_record('schoollibrary_loan', ['id' => $loanid], 'id, remindersent, overduesent', MUST_EXIST);
    return [$loan->remindersent === null ? null : (int) $loan->remindersent,
        $loan->overduesent === null ? null : (int) $loan->overduesent];
};

$cmid = (int) get_config($component, 'democmid');
$cm = get_coursemodule_from_id('schoollibrary', $cmid, 0, false, MUST_EXIST);
$context = context_module::instance($cmid);
$groupa = groups_get_group_by_idnumber($cm->course, 'schoollibrary-a');
$groupb = groups_get_group_by_idnumber($cm->course, 'schoollibrary-b');
$studenta = $DB->get_record('user', ['username' => 'demo_student_a'], '*', MUST_EXIST);
$studentb = $DB->get_record('user', ['username' => 'demo_student_b'], '*', MUST_EXIST);
$studenta->lang = 'ru';
$studentb->lang = 'en';
$DB->update_record('user', ['id' => $studenta->id, 'lang' => $studenta->lang, 'timezone' => 'Asia/Tokyo']);
$DB->update_record('user', ['id' => $studentb->id, 'lang' => $studentb->lang, 'timezone' => 'America/New_York']);
session_manager::set_user($DB->get_record('user', ['username' => 'demo_librarian'], '*', MUST_EXIST));
$CFG->timezone = 'Europe/Moscow';

$disabled = schoollibrary_create_loan($cmid, $groupa->id, $studenta->id, 'Disabled notifications', '2010-03-01', '2010-03-05');
$returned = schoollibrary_create_loan($cmid, $groupa->id, $studenta->id, 'Returned early', '2010-03-01', '2010-03-10');
schoollibrary_close_loan($cmid, $returned, true, '2010-03-02');
$lost = schoollibrary_create_loan($cmid, $groupa->id, $studenta->id, 'Lost early', '2010-03-01', '2010-03-10');
schoollibrary_close_loan($cmid, $lost, false);
$run('2010-03-04T00:00:00+03:00');
$run('2010-03-06T00:00:00+03:00');
$checknotifications('The default switch suppresses creation, reminder, overdue and return notifications');
$check($markers($disabled) === [null, null], 'A disabled run must leave both markers empty.');
schoollibrary_close_loan($cmid, $disabled, false);
$check($settings['enablenotifications']->write_setting(1) === '' && (bool) get_config($component, 'enablenotifications'),
    'The site setting must enable notifications.');

$title = 'End of due day';
$beforemidnight = schoollibrary_create_loan($cmid, $groupa->id, $studenta->id, $title, '2010-03-01', '2010-03-10');
$expect($studenta, 'loancreated', $title);
$run('2010-03-08T23:59:59+03:00');
$checknotifications('The one-day lead time excludes a day within the default three-day window');
$run('2010-03-09T00:00:00+03:00');
$expect($studenta, 'loanreminder', $title, '2010-03-10');
$checknotifications('The one-day reminder window starts at local midnight');
$run('2010-03-10T23:59:59+03:00');
$checknotifications('The last second of the due day produces no overdue notification');
$check($markers($beforemidnight)[1] === null, 'The last second of the due day must leave the overdue marker empty.');
schoollibrary_close_loan($cmid, $beforemidnight, true, '2010-03-10');
$expect($studenta, 'loanreturned', $title);

$title = 'First second <book> {$a->duedate}';
$midnight = schoollibrary_create_loan($cmid, $groupa->id, $studenta->id, $title, '2010-03-01', '2010-03-12');
$expect($studenta, 'loancreated', $title);
$run('2010-03-11T00:00:00+03:00');
$expect($studenta, 'loanreminder', $title, '2010-03-12');
$remindersent = $clock->time();
$run('2010-03-13T00:00:00+03:00');
$expect($studenta, 'loanoverdue', $title, '2010-03-12');
$overduesent = $clock->time();
$checknotifications('Exactly one overdue notification is sent at 00:00:00 in the site timezone');
$check($markers($midnight) === [$remindersent, $overduesent], 'Each notification keeps its own send timestamp.');
$run('2010-03-13T01:00:00+03:00');
schoollibrary_update_loan($cmid, $midnight, $groupa->id, $studenta->id, $title, '2010-03-01', '2010-03-15', '');
$run('2010-03-14T00:00:00+03:00');
$run('2010-03-16T00:00:00+03:00');
$checknotifications('Repeating the run and postponing the due date preserve the original notification count');
$check($markers($midnight) === [$remindersent, $overduesent], 'Updating the due date must preserve both markers.');
$check($markers($returned) === [null, null] && $markers($lost) === [null, null],
    'Early return and loss must leave both scheduled notifications unmarked.');
schoollibrary_close_loan($cmid, $midnight, true, '2010-03-16');
$expect($studenta, 'loanreturned', $title);

$title = 'Second second';
$aftermidnight = schoollibrary_create_loan($cmid, $groupb->id, $studentb->id, $title, '2010-03-01', '2010-03-21');
$expect($studentb, 'loancreated', $title);
$run('2010-03-20T00:00:00+03:00');
$expect($studentb, 'loanreminder', $title, '2010-03-21');
$run('2010-03-22T00:00:01+03:00');
$expect($studentb, 'loanoverdue', $title, '2010-03-21');
$check($markers($aftermidnight)[1] === $clock->time(), 'The overdue marker must be written at 00:00:01.');
schoollibrary_close_loan($cmid, $aftermidnight, true, '2010-03-22');
$expect($studentb, 'loanreturned', $title);
$checknotifications('Both language profiles receive creation, reminder, overdue and return notifications with localized text');

$file = get_file_storage()->create_file_from_string([
    'contextid' => $context->id, 'component' => $component, 'filearea' => 'notificationverification',
    'itemid' => 0, 'filepath' => '/', 'filename' => 'notification-verification.csv',
], "group;student_email;book;issued_on;due_on\n"
    . "{$groupa->name};{$studenta->email};Missed CSV window;2010-03-01;2010-03-28\n"
    . "{$groupb->name};{$studentb->email};Open CSV window;2010-03-01;2010-04-03\n");
$import = new loan_import(context_course::instance($cm->course), $cm->instance);
[$loans, $errors] = $import->prepare($file);
$check(!$errors && count($loans) === 2, 'Both CSV fixtures must pass the real importer.');
schoollibrary_insert_csv_loans($context, $loans);
$file->delete();
$checknotifications('CSV imports suppress creation notifications while notifications are enabled');
$missed = (int) $DB->get_field('schoollibrary_loan', 'id', ['booktitle' => 'Missed CSV window'], MUST_EXIST);
$inwindow = (int) $DB->get_field('schoollibrary_loan', 'id', ['booktitle' => 'Open CSV window'], MUST_EXIST);

// Explicit offsets keep these instants aligned with Moscow midnight after the 2010 clock change.
$run('2010-03-29T00:00:00+04:00');
$expect($studenta, 'loanoverdue', 'Missed CSV window', '2010-03-28');
$checknotifications('A missed CSV window produces only the overdue notification');
$check($markers($missed) === [null, $clock->time()], 'A missed reminder stays unmarked.');
$run('2010-04-02T00:00:00+04:00');
$expect($studentb, 'loanreminder', 'Open CSV window', '2010-04-03');
$checknotifications('An open imported loan receives a reminder in its window');
$run('2010-04-04T00:00:00+04:00');
$expect($studentb, 'loanoverdue', 'Open CSV window', '2010-04-03');
$run('2010-04-04T01:00:00+04:00');
$checknotifications('The imported loan receives exactly one reminder and one overdue notification across runs');
schoollibrary_close_loan($cmid, $missed, true, '2010-04-04');
$expect($studenta, 'loanreturned', 'Missed CSV window');
schoollibrary_close_loan($cmid, $inwindow, true, '2010-04-04');
$expect($studentb, 'loanreturned', 'Open CSV window');
$checknotifications('Returning each imported loan produces its localized return notification');

echo "Loan notification checks passed on Moodle {$CFG->release} with PHP " . PHP_VERSION . ".\n";
