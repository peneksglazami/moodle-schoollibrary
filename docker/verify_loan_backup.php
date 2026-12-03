<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Verify School Library course backups on an isolated demo Compose project.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\clock;
use core\di;
use core\session\manager as session_manager;
use core\task\manager as task_manager;
use mod_schoollibrary\task\send_loan_reminders;

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->dirroot . '/user/lib.php');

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
$check($CFG->noemailever && get_config($component, 'democmid') && getenv('SCHOOLLIBRARY_BACKUP_TEST') === '1',
    'Set SCHOOLLIBRARY_BACKUP_TEST=1 on an isolated demo installation.');
session_manager::set_user(get_admin());
$CFG->timezone = 'UTC';
force_current_language('en');
$suffix = bin2hex(random_bytes(4));
$categoryid = core_course_category::get_default()->id;
$startdate = strtotime('2020-01-01T00:00:00Z');
$source = create_course((object) [
    'category' => $categoryid, 'fullname' => 'Loan backup ' . $suffix, 'shortname' => 'loan-backup-' . $suffix,
    'startdate' => $startdate, 'format' => 'topics',
]);
$moduleid = $DB->get_field('modules', 'id', ['name' => 'schoollibrary'], MUST_EXIST);
$info = add_moduleinfo((object) [
    'modulename' => 'schoollibrary', 'module' => $moduleid, 'name' => 'Library backup checks',
    'intro' => '<a href="@@PLUGINFILE@@/notice.txt">Synthetic library description</a>',
    'introformat' => FORMAT_HTML, 'section' => 0, 'visible' => 1,
], $source);
$instanceid = (int) $info->instance;
$fileinfo = ['component' => $component, 'filearea' => 'intro', 'itemid' => 0, 'filepath' => '/', 'filename' => 'notice.txt'];
$storage = get_file_storage();
$storage->create_file_from_string($fileinfo + ['contextid' => context_module::instance($info->coursemodule)->id], 'Synthetic notice');
$viewurl = $CFG->wwwroot . '/mod/schoollibrary/view.php?id=';
$intro = $info->intro . '<br><a href="' . $viewurl . $info->coursemodule . '">Open the journal</a>';
$DB->set_field('schoollibrary', 'intro', $intro, ['id' => $instanceid]);
$conditions = ['schoollibraryid' => $instanceid];
$allloans = static fn (int $id): array => $DB->get_records('schoollibrary_loan', ['schoollibraryid' => $id], 'id');
$titles = static fn (int $id): array => array_column($allloans($id), null, 'booktitle');
$notifications = static fn (): array => $DB->get_records('notifications', ['component' => $component], 'id');
$groupids = [];
foreach (['A', 'B'] as $name) {
    $groupids[$name] = groups_create_group((object) ['courseid' => $source->id, 'name' => 'Backup group ' . $name]);
}
$manual = enrol_get_plugin('manual');
$enrolment = $DB->get_record('enrol', ['courseid' => $source->id, 'enrol' => 'manual'], '*', MUST_EXIST);
$studentb = user_create_user((object) [
    'username' => 'backup_student_' . $suffix, 'firstname' => 'Backup', 'lastname' => 'Synthetic student B',
    'email' => 'backup_student_' . $suffix . '@example.test', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id,
], false);
$users = [];
foreach (['student_a' => 'student', 'student_b' => 'student', 'librarian' => 'schoollibrary_librarian',
        'manager' => 'manager'] as $account => $role) {
    $userid = $account === 'student_b' ? $studentb : $DB->get_field('user', 'id', ['username' => 'demo_' . $account], MUST_EXIST);
    $roleid = $DB->get_field('role', 'id', ['shortname' => $role], MUST_EXIST);
    $manual->enrol_user($enrolment, $userid, $roleid);
    $users[$account] = $userid;
}
groups_add_member($groupids['A'], $users['student_a']);
groups_add_member($groupids['B'], $users['student_b']);

$add = static function (string $title, array $fields = []) use ($DB, $conditions, $groupids, $users): int {
    return $DB->insert_record('schoollibrary_loan', (object) ($fields + $conditions + [
        'groupid' => $groupids['A'], 'studentid' => $users['student_a'], 'booktitle' => $title,
        'issuedate' => strtotime('2020-01-01T00:00:00Z'), 'duedate' => strtotime('2020-01-15T00:00:00Z'),
        'status' => 'active', 'issuedby' => $users['librarian'], 'comment' => 'Синтетический комментарий <&>',
    ]));
};
$add('Reminder already sent');
$add('Overdue already sent', ['duedate' => strtotime('2020-01-12T00:00:00Z')]);
$returned = ['status' => 'returned', 'returndate' => strtotime('2020-01-13T00:00:00Z')];
$add('Returned with authors', $returned + [
    'groupid' => $groupids['B'], 'studentid' => $users['student_b'], 'returnedby' => $users['manager'],
]);
$add('Returned with erased authors', $returned + ['issuedby' => null, 'returnedby' => null, 'comment' => null]);
$add('Returned with unmapped receiver', $returned + ['returnedby' => $users['manager'], 'comment' => '$@NULL@$']);
$add('Lost book ' . $viewurl . $info->coursemodule,
    ['status' => 'lost', 'comment' => "first line\r\nsecond line\rfinal line"]);

$clock = new class implements clock {
    /** @var int Frozen time for the scheduled task. */
    public int $timestamp;

    public function time(): int {
        return $this->timestamp;
    }

    public function now(): DateTimeImmutable {
        return new DateTimeImmutable('@' . $this->time());
    }
};
di::set(clock::class, $clock);
$clock->timestamp = strtotime('2020-01-13T00:00:00Z');
$task = task_manager::get_scheduled_task(send_loan_reminders::class);
$check($task instanceof send_loan_reminders && !$task->get_disabled(), 'Scheduled notification task must be enabled.');
$previousenabled = get_config($component, 'enablenotifications');
$previousdays = get_config($component, 'reminderdays');
set_config('enablenotifications', 1, $component);
set_config('reminderdays', 3, $component);

try {
    $before = $notifications();
    $task->execute();
    $sent = $notifications();
    $providers = array_column(array_diff_key($sent, $before), 'eventtype');
    sort($providers);
    $check($providers === ['loanoverdue', 'loanreminder'], 'The task must first send a reminder and an overdue notification.');
    $sourcebytitle = $titles($instanceid);
    $check((int) $sourcebytitle['Reminder already sent']->remindersent === $clock->timestamp
        && (int) $sourcebytitle['Overdue already sent']->overduesent === $clock->timestamp,
        'Original rows must contain actual send timestamps.');
    $original = $allloans($instanceid);

    // These entities exist on the same site but were never part of the source course or archive.
    $democourseid = get_config($component, 'democourseid');
    $unmappedgroup = groups_get_group_by_idnumber($democourseid, 'schoollibrary-a')->id;
    $unmappeduser = user_create_user((object) [
        'username' => 'backup_unmapped_' . $suffix, 'firstname' => 'Unmapped', 'lastname' => 'Synthetic user',
        'email' => 'backup_unmapped_' . $suffix . '@example.test', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id,
    ], false);

    $restoredloans = [];
    foreach (['with-users', 'without-users', 'missing-mappings', 'deleted-student'] as $scenario) {
        $userinfo = $scenario !== 'without-users';
        $backup = new backup_controller(backup::TYPE_1COURSE, $source->id, backup::FORMAT_MOODLE,
            backup::INTERACTIVE_YES, backup::MODE_GENERAL, $USER->id);
        $backup->get_plan()->get_setting('users')->set_value($userinfo);
        $backup->finish_ui();
        $backup->execute_plan();
        $archive = $backup->get_results()['backup_destination'];
        $backupdir = restore_controller::get_tempdir_name(SITEID, $USER->id);
        $path = make_backup_temp_directory($backupdir);
        $packer = get_file_packer('application/vnd.moodle.backup');
        $check((bool) $archive->extract_to_pathname($packer, $path), 'The Moodle archive must unpack successfully.');
        $archive->delete();
        $backup->destroy();

        $xmlpath = $path . '/activities/schoollibrary_' . $info->coursemodule . '/schoollibrary.xml';
        $xml = simplexml_load_file($xmlpath);
        $check($xml !== false && count($xml->xpath('//loan')) === ($userinfo ? count($original) : 0),
            'The archive must include loan rows only with user data.');
        if ($scenario === 'missing-mappings') {
            // Alter only the extracted fixture, leaving its user/group mapping inputs and source rows untouched.
            $xmlrows = [];
            foreach ($xml->xpath('//loan') as $xmlrow) {
                $xmlrows[(int) $xmlrow['id']] = $xmlrow;
            }
            $xmlrows[$sourcebytitle['Reminder already sent']->id]->groupid = $unmappedgroup;
            $xmlrows[$sourcebytitle['Overdue already sent']->id]->studentid = $unmappeduser;
            $xmlrows[$sourcebytitle['Returned with authors']->id]->issuedby = $unmappeduser;
            $xmlrows[$sourcebytitle['Returned with unmapped receiver']->id]->returnedby = $unmappeduser;
            $check($xml->asXML($xmlpath), 'Write the missing-mapping restore fixture.');
        }
        if ($scenario === 'deleted-student') {
            // A same-site archive can map a student to an account deleted after the backup was taken.
            $check(delete_user($DB->get_record('user', ['id' => $studentb], '*', MUST_EXIST)), 'Delete the synthetic student.');
        }

        $courseid = restore_dbops::create_new_course('Restored ' . $scenario, "$suffix-$scenario", $categoryid);
        $restore = new restore_controller($backupdir, $courseid, backup::INTERACTIVE_NO,
            backup::MODE_GENERAL, $USER->id, backup::TARGET_NEW_COURSE);
        $restore->get_plan()->get_setting('course_startdate')->set_value($startdate + 31 * DAYSECS);
        $check($restore->execute_precheck(), 'Restore precheck failed for ' . $scenario . ': '
            . json_encode($restore->get_precheck_results()));
        $restore->execute_plan();
        if (in_array($scenario, ['missing-mappings', 'deleted-student'], true)) {
            $warnings = $DB->get_records_menu('backup_logs', [
                'backupid' => $restore->get_restoreid(), 'loglevel' => backup::LOG_WARNING,
            ], '', 'id, message');
            $log = implode("\n", $warnings);
            $studentloan = $scenario === 'missing-mappings' ? 'Overdue already sent' : 'Returned with authors';
            $check(str_contains($log, 'loan ' . $sourcebytitle[$studentloan]->id
                . ' skipped because its student could not be mapped'), 'An unavailable student must be logged.');
            if ($scenario === 'missing-mappings') {
                $check(str_contains($log, 'loan ' . $sourcebytitle['Reminder already sent']->id
                    . ' skipped because its group could not be mapped'), 'An unavailable group must be logged.');
            }
        }
        $restore->destroy();

        $instance = $DB->get_record('schoollibrary', ['course' => $courseid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('schoollibrary', $instance->id, $courseid, false, MUST_EXIST);
        $expectedintro = str_replace($viewurl . $info->coursemodule, $viewurl . $cm->id, $intro);
        $check($instance->id != $instanceid && $cm->id != $info->coursemodule && $instance->name === $info->name
            && $instance->intro === $expectedintro, 'Restore the activity description with the newly mapped activity link.');
        $file = $storage->get_file(context_module::instance($cm->id)->id,
            $fileinfo['component'], $fileinfo['filearea'], $fileinfo['itemid'], $fileinfo['filepath'], $fileinfo['filename']);
        $check($file && $file->get_content() === 'Synthetic notice', 'Restore the description attachment in the new context.');
        $check((int) get_course($courseid)->startdate === $startdate + 31 * DAYSECS, 'The target course date must differ.');
        $expected = $userinfo ? $sourcebytitle : [];
        if ($scenario === 'missing-mappings') {
            unset($expected['Reminder already sent'], $expected['Overdue already sent']);
        }
        if ($scenario === 'deleted-student') {
            unset($expected['Returned with authors']);
        }
        $actual = $titles($instance->id);
        $check(array_keys($actual) === array_keys($expected), 'Unexpected restored rows in ' . $scenario);
        foreach ($expected as $title => $sourcevalue) {
            $row = $actual[$title];
            $group = groups_get_group($row->groupid);
            $check($group && $group->courseid == $courseid && $group->id != $sourcevalue->groupid
                && $group->name === groups_get_group($sourcevalue->groupid)->name
                && groups_is_member($group->id, $row->studentid), 'Mapped group and student membership for ' . $title);
            $check($row->id != $sourcevalue->id && $row->schoollibraryid == $instance->id,
                'New loan belongs to the new activity: ' . $title);
            $expectedrow = clone $sourcevalue;
            $expectedrow->id = $row->id;
            $expectedrow->schoollibraryid = $row->schoollibraryid;
            $expectedrow->groupid = $row->groupid;
            if ($scenario === 'missing-mappings' && $title === 'Returned with authors') {
                $expectedrow->issuedby = null;
            }
            if ($scenario === 'missing-mappings' && $title === 'Returned with unmapped receiver') {
                $expectedrow->returnedby = null;
            }
            $check((array) $row === (array) $expectedrow, 'Loan fields or Moodle user mappings differ: ' . $title);
        }
        $check($allloans($instanceid) == $original && $notifications() == $sent,
            'Restoration must preserve original rows and send no notifications.');
        $restoredloans[$instance->id] = $allloans($instance->id);
        mtrace("PASS $scenario: course=$courseid cmid=$cm->id instance=$instance->id loans=" . count($actual));
    }

    // A positive control proves the scheduled task sends on this same run when a marker is absent.
    $control = $add('New reminder control');
    $task->execute();
    $new = array_values(array_diff_key($notifications(), $sent));
    $check(count($new) === 1 && $new[0]->eventtype === 'loanreminder' && str_contains($new[0]->fullmessage, 'New reminder control')
        && (int) $DB->get_field('schoollibrary_loan', 'remindersent', ['id' => $control], MUST_EXIST) === $clock->timestamp,
        'The task must send only the new reminder, without repeating either restored notification.');
    $DB->delete_records('schoollibrary_loan', ['id' => $control]);
    $check($allloans($instanceid) == $original, 'The scheduled task must preserve previously notified source rows.');
    foreach ($restoredloans as $id => $rows) {
        $check($allloans($id) == $rows, 'The scheduled task must preserve the restored rows and send markers.');
    }
    mtrace("PASS {$CFG->release}, PHP " . PHP_VERSION . ": original course=$source->id rows preserved; no repeated notifications");
} finally {
    set_config('enablenotifications', $previousenabled === false ? null : $previousenabled, $component);
    set_config('reminderdays', $previousdays === false ? null : $previousdays, $component);
}
