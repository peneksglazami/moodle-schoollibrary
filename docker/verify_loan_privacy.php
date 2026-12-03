<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Verify School Library data requests on an isolated Moodle Compose project.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\session\manager as session_manager;
use core_privacy\local\metadata\types\database_table;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist_collection;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist_collection;
use core_privacy\manager as privacy_manager;

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/mod/schoollibrary/locallib.php');

$check = static function (bool $passed, string $scenario): void {
    if (!$passed) {
        throw new RuntimeException($scenario);
    }
};
$moodle = getenv('SCHOOLLIBRARY_EXPECTED_MOODLE') ?: '4.4.1';
$php = getenv('SCHOOLLIBRARY_EXPECTED_PHP') ?: '8.1';
$check(
    str_starts_with($CFG->release, "$moodle ") && (PHP_VERSION === $php || str_starts_with(PHP_VERSION, "$php.")) && $CFG->noemailever,
    "Use an isolated Moodle $moodle installation with PHP $php and outgoing email disabled."
);

$component = 'mod_schoollibrary';
$privacy = new class extends privacy_manager {
    /** @return progress_trace Suppress the per-component progress messages in this verifier. */
    protected static function get_log_tracer(): progress_trace {
        return new null_progress_trace();
    }
};
$check($privacy->component_is_compliant($component), 'The module must provide the Moodle Privacy API interfaces.');
$metadata = $privacy->get_metadata_for_components()[$component]->get_collection();
$loantable = null;
foreach ($metadata as $item) {
    if ($item instanceof database_table && $item->get_name() === 'schoollibrary_loan') {
        $loantable = $item;
    }
}
$check($loantable !== null, 'The Moodle privacy registry must list the loan table.');
$fields = $loantable->get_privacy_fields();
$expectedfields = [
    'studentid', 'issuedby', 'returnedby', 'groupid', 'booktitle', 'issuedate', 'duedate', 'returndate',
    'status', 'comment', 'remindersent', 'overduesent',
];
foreach ($expectedfields as $field) {
    $check(isset($fields[$field]), "The privacy metadata must describe $field.");
}
$rolekeys = [
    'student' => 'privacy:export:role:student',
    'issuer' => 'privacy:export:role:issuer',
    'receiver' => 'privacy:export:role:receiver',
];
foreach ([$loantable->get_summary(), ...array_values($fields), 'privacy:export:loans', ...array_values($rolekeys)] as $key) {
    $english = get_string_manager()->get_string($key, $component, null, 'en');
    $russian = get_string_manager()->get_string($key, $component, null, 'ru');
    $check($english !== '[[' . $key . ']]' && $russian !== $english, "Expected English and Russian privacy strings for $key.");
}
echo "PASS: Moodle privacy registry exposes the loan table and localized field metadata.\n";

$admin = get_admin();
session_manager::set_user($admin);
$prefix = 'privacy_' . bin2hex(random_bytes(4));
$course = create_course((object) [
    'category' => core_course_category::get_default()->id,
    'shortname' => $prefix,
    'fullname' => 'School Library privacy verification',
    'format' => 'topics',
    'visible' => 1,
    'enablecompletion' => 1,
]);
$moduleid = $DB->get_field('modules', 'id', ['name' => 'schoollibrary'], MUST_EXIST);
$addactivity = static function (string $name) use ($moduleid, $course): stdClass {
    return add_moduleinfo((object) [
        'modulename' => 'schoollibrary',
        'module' => $moduleid,
        'name' => $name,
        'intro' => '',
        'introformat' => FORMAT_HTML,
        'section' => 0,
        'visible' => 1,
        'completion' => COMPLETION_TRACKING_MANUAL,
    ], $course);
};
$activity = $addactivity('Privacy verification register');
$control = $addactivity('Privacy verification control');
$context = context_module::instance($activity->coursemodule);
$controlcontext = context_module::instance($control->coursemodule);
$coursecontext = context_course::instance($course->id);

$manual = enrol_get_plugin('manual');
$enrolment = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual']);
if (!$enrolment) {
    $enrolmentid = $manual->add_instance($course);
    $enrolment = $DB->get_record('enrol', ['id' => $enrolmentid], '*', MUST_EXIST);
}
$groupid = groups_create_group((object) ['courseid' => $course->id, 'name' => 'Privacy verification students']);
$adduser = static function (string $name, string $role) use ($DB, $CFG, $prefix, $manual, $enrolment, $groupid): stdClass {
    $userid = user_create_user((object) [
        'username' => $prefix . '_' . $name,
        'auth' => 'manual',
        'firstname' => 'Privacy',
        'lastname' => $name,
        'email' => $prefix . '_' . $name . '@example.test',
        'confirmed' => 1,
        'mnethostid' => $CFG->mnet_localhost_id,
        'lang' => 'en',
    ], false);
    $roleid = $DB->get_field('role', 'id', ['shortname' => $role], MUST_EXIST);
    $manual->enrol_user($enrolment, $userid, $roleid);
    if ($role === 'student') {
        groups_add_member($groupid, $userid);
    }
    return $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
};
$studenta = $adduser('student_a', 'student');
$studentb = $adduser('student_b', 'student');
$studentc = $adduser('student_c', 'student');
$issuera = $adduser('issuer_a', 'manager');
$returnera = $adduser('returner_a', 'manager');
$issuerb = $adduser('issuer_b', 'manager');
$returnerb = $adduser('returner_b', 'manager');
$unrelated = $adduser('unrelated', 'student');

$getloan = static fn(int $id): stdClass => $DB->get_record('schoollibrary_loan', ['id' => $id], '*', MUST_EXIST);
$unchanged = static fn(stdClass $expected): bool => (array) $getloan($expected->id) === (array) $expected;
$addloan = static function (
    stdClass $instance,
    stdClass $student,
    stdClass $issuer,
    stdClass $returner,
    string $title,
    string $comment = 'Synthetic student note',
) use ($groupid, $admin, $getloan): stdClass {
    session_manager::set_user($issuer);
    $id = schoollibrary_create_loan(
        $instance->coursemodule, $groupid, $student->id, $title, '2024-06-01', '2024-06-15', $comment
    );
    session_manager::set_user($returner);
    schoollibrary_close_loan($instance->coursemodule, $id, true, '2024-06-16');
    session_manager::set_user($admin);
    return $getloan($id);
};
$target = $addloan(
    $activity,
    $studenta,
    $issuera,
    $returnera,
    'Privacy <book> & literal &#169;',
    'Student <note> & literal &#9733;',
);
$target->remindersent = strtotime('2024-06-12T09:00:00Z');
$target->overduesent = strtotime('2024-06-16T09:00:00Z');
$DB->update_record('schoollibrary_loan', [
    'id' => $target->id,
    'remindersent' => $target->remindersent,
    'overduesent' => $target->overduesent,
]);
$target = $getloan($target->id);
$other = $addloan($activity, $studentb, $issuerb, $returnerb, 'Privacy unrelated');
$bulkother = $addloan($activity, $studentc, $issuerb, $returnerb, 'Privacy bulk attribution');
$controla = $addloan($control, $studenta, $issuera, $returnera, 'Privacy control A');
$controlb = $addloan($control, $studentb, $issuerb, $returnerb, 'Privacy control B');

$ids = static function (array $values): array {
    $values = array_map('intval', $values);
    sort($values);
    return $values;
};
$contextids = static function (stdClass $user) use ($privacy, $component, $ids): array {
    $list = $privacy->get_contexts_for_userid($user->id)->get_contextlist_for_component($component);
    return $ids($list ? $list->get_contextids() : []);
};
$userids = static function (context $context) use ($privacy, $component, $ids): array {
    $list = $privacy->get_users_in_context($context)->get_userlist_for_component($component);
    return $ids($list ? $list->get_userids() : []);
};
$bothcontexts = $ids([$context->id, $controlcontext->id]);
$sharedusers = [$studenta, $issuera, $returnera, $studentb, $issuerb, $returnerb];
foreach ($sharedusers as $user) {
    $check($contextids($user) === $bothcontexts, "Expected both contexts for {$user->lastname}.");
}
$check($contextids($studentc) === [(int) $context->id], 'Expected only the related activity context.');
$check($contextids($unrelated) === [], 'A student without loans must have no module contexts.');
$check(
    $userids($context) === $ids(array_column([...$sharedusers, $studentc], 'id'))
        && $userids($controlcontext) === $ids(array_column($sharedusers, 'id'))
        && $userids($coursecontext) === [],
    'Module user lists must include each of the three roles exactly once and stay within the activity.'
);
echo "PASS: all participant roles discovered in their module contexts.\n";

$approvedcontexts = static function (stdClass $user, array $contextids) use ($component): contextlist_collection {
    $approved = new contextlist_collection($user->id);
    $approved->add_contextlist(new approved_contextlist($user, $component, $contextids));
    return $approved;
};
$export = static function (stdClass $user, array $contextids) use ($privacy, $check, $approvedcontexts, $component): array {
    $archive = new ZipArchive();
    $file = $privacy->export_user_data($approvedcontexts($user, $contextids));
    $check($archive->open($file) === true, "Expected a readable Moodle export for {$user->lastname}.");
    $loans = [];
    try {
        $suffix = '/' . get_string('privacy:export:loans', $component) . '/data.json';
        for ($index = 0; $index < $archive->numFiles; $index++) {
            $entry = $archive->getNameIndex($index);
            if (str_ends_with($entry, $suffix)) {
                $data = json_decode($archive->getFromIndex($index), true, 512, JSON_THROW_ON_ERROR);
                foreach ($data['loans'] as $loan) {
                    $check(!isset($loans[(int) $loan['id']]), 'Each loan must appear exactly once in the export.');
                    $loans[(int) $loan['id']] = $loan;
                }
            }
        }
    } finally {
        $archive->close();
        unlink($file);
    }
    ksort($loans);
    return $loans;
};
foreach (['student' => $studenta, 'issuer' => $issuera, 'receiver' => $returnera] as $role => $user) {
    $loans = $export($user, [$context->id]);
    $check(array_keys($loans) === [(int) $target->id], "The export for $role must be limited to the approved and related loan.");
    $loan = $loans[$target->id];
    $check(
        $loan['booktitle'] === 'Privacy &lt;book&gt; &amp; literal &amp;#169;'
            && html_entity_decode($loan['booktitle'], ENT_QUOTES, 'UTF-8') === $target->booktitle,
        "The exported book title for $role must be safe for the archive viewer and preserve the original text."
    );
    $check(
        $loan['roles'] === [get_string($rolekeys[$role], $component)]
            && $loan['status'] === get_string('statusreturned', $component)
            && $loan['issuedate'] === '2024-06-01'
            && $loan['duedate'] === '2024-06-15'
            && $loan['returndate'] === '2024-06-16',
        "Expected the correct details of the exported loan for $role."
    );
    foreach (['studentid', 'issuedby', 'returnedby'] as $privatefield) {
        $check(!array_key_exists($privatefield, $loan), "The export must not include the participant ID $privatefield.");
    }
    if ($role === 'student') {
        $check(
            $loan['comment'] === 'Student &lt;note&gt; &amp; literal &amp;#9733;'
                && html_entity_decode($loan['comment'], ENT_QUOTES, 'UTF-8') === $target->comment,
            'The exported student note must be safe for the archive viewer and preserve the original text.'
        );
        $check($loan['groupid'] === (int) $groupid
            && $loan['remindersent'] === transform::datetime($target->remindersent)
            && $loan['overduesent'] === transform::datetime($target->overduesent),
            'A student export must contain the student note, group and both notification times.');
    } else {
        foreach (['comment', 'groupid', 'remindersent', 'overduesent'] as $privatefield) {
            $check(!array_key_exists($privatefield, $loan), "A staff export must not disclose $privatefield.");
        }
    }
    $check(array_keys($export($user, $bothcontexts)) === $ids([$target->id, $controla->id]),
        "Both related loans should be exported when both contexts are approved for $role.");
}
echo "PASS: Moodle export contains each role's related loans in approved contexts.\n";

$completion = new completion_info($course);
$cm = get_fast_modinfo($course)->get_cm($activity->coursemodule);
$completion->update_state($cm, COMPLETION_COMPLETE, $unrelated->id);
$check($contextids($unrelated) === [(int) $context->id], 'The manager must discover the context from completion alone.');
$file = $privacy->export_user_data($approvedcontexts($unrelated, [$context->id]));
$archive = new ZipArchive();
$check($archive->open($file) === true, 'Expected a readable export for the student with completion only.');
try {
    $activitydata = null;
    $loansuffix = '/' . get_string('privacy:export:loans', $component) . '/data.json';
    for ($index = 0; $index < $archive->numFiles; $index++) {
        $entry = $archive->getNameIndex($index);
        $check(!str_ends_with($entry, $loansuffix), 'Completion alone must not produce a loan export.');
        if (str_ends_with($entry, ' _.' . $context->id . '/data.json')) {
            $activitydata = json_decode($archive->getFromIndex($index), true, 512, JSON_THROW_ON_ERROR);
        }
    }
    $check((int) ($activitydata['completion']['state'] ?? -1) === COMPLETION_COMPLETE,
        'The activity context data must include manual completion for the student without loans.');
} finally {
    $archive->close();
    unlink($file);
}
echo "PASS: shared activity completion is discovered and exported without any loan.\n";

$delete = static function (stdClass $user) use ($privacy, $approvedcontexts, $context): void {
    $privacy->delete_data_for_user($approvedcontexts($user, [$context->id]));
};
foreach (['issuedby' => $issuera, 'returnedby' => $returnera] as $field => $user) {
    $delete($user);
    $target->{$field} = null;
    $check($unchanged($target), "Single-user deletion for $field must clear only that link.");
    $check($unchanged($controla), 'The unapproved context must preserve staff attribution.');
    $check($contextids($user) === [(int) $controlcontext->id] && $export($user, [$context->id]) === [],
        "The removed $field link must be absent from discovery and export.");
}
echo "PASS: independent issuer and returner deletion preserves the student loan and other context.\n";

$delete($studenta);
$check(!$DB->record_exists('schoollibrary_loan', ['id' => $target->id]), 'The approved student loan must be erased.');
$check($contextids($studenta) === [(int) $controlcontext->id]
    && array_keys($export($studenta, $bothcontexts)) === [(int) $controla->id],
    'A repeated export for the student must contain only the surviving control loan.');
$check($unchanged($other) && $unchanged($bulkother) && $unchanged($controla) && $unchanged($controlb),
    'Unrelated loans and the other instance must stay intact after individual deletion.');
echo "PASS: student deletion erases the approved loan and the next export contains only the control loan.\n";

$bulk = new userlist_collection($context);
$bulk->add_userlist(new approved_userlist($context, $component, [$studentb->id, $returnerb->id]));
$privacy->delete_data_for_users_in_context($bulk);
$bulkother->returnedby = null;
$check(!$DB->record_exists('schoollibrary_loan', ['id' => $other->id])
    && $unchanged($bulkother) && $unchanged($controla) && $unchanged($controlb),
    'Approved user-list deletion must remove student loans and detach staff from surviving loans within that context.');
echo "PASS: approved user-list deletion removes the student loan and clears a surviving staff link.\n";

$privacy->delete_data_for_all_users_in_context($context);
$check($userids($context) === [] && !$DB->record_exists('schoollibrary_loan', ['schoollibraryid' => $activity->instance])
    && $contextids($studentc) === [],
    'Context-wide deletion must clear all loans and prevent further discovery in this activity.');
$check($unchanged($controla) && $unchanged($controlb),
    'Context-wide deletion must preserve all loans in the control activity.');
$check($DB->record_exists('schoollibrary', ['id' => $activity->instance]), 'Context-wide deletion must preserve the activity.');
echo "PASS: selected context emptied and the control context preserved.\n";
echo "Loan Privacy API checks passed on Moodle {$CFG->release} with PHP " . PHP_VERSION . ".\n";
