<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Display the loan form and create loans.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

$id = required_param('id', PARAM_INT);
[$course, $cm, $context] = schoollibrary_require_loan_access($id);
$ispost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$url = new moodle_url('/mod/schoollibrary/loan.php', ['id' => $cm->id]);
$registerurl = new moodle_url('/mod/schoollibrary/view.php', ['id' => $cm->id]);
$groupid = optional_param('groupid', 0, PARAM_INT);
$PAGE->set_url($url, $groupid ? ['groupid' => $groupid] : []);
$PAGE->set_title(get_string('addloan', 'mod_schoollibrary'));
$PAGE->set_heading(format_string($course->fullname));

$studentid = 0;
$booktitle = '';
$issuedate = (new DateTimeImmutable('today', core_date::get_server_timezone_object()))->format('Y-m-d');
$duedate = '';
$comment = '';
$formerror = '';
if ($ispost) {
    $submission = data_submitted();
    if (empty($submission->sesskey) || !confirm_sesskey($submission->sesskey)) {
        throw new moodle_exception('invalidsesskey');
    }

    $studentid = optional_param('studentid', 0, PARAM_INT);
    $booktitle = optional_param('booktitle', '', PARAM_RAW);
    $issuedate = optional_param('issuedate', '', PARAM_RAW);
    $duedate = optional_param('duedate', '', PARAM_RAW);
    $comment = optional_param('comment', '', PARAM_RAW);
    try {
        schoollibrary_create_loan($id, $groupid, $studentid, $booktitle, $issuedate, $duedate, $comment);
    } catch (moodle_exception $exception) {
        if ($exception->module !== 'mod_schoollibrary') {
            throw $exception;
        }
        $formerror = $exception->getMessage();
    }
    if ($formerror === '') {
        redirect($registerurl);
    }
}

$groups = groups_list_to_menu(groups_get_course_data($course->id)->groups);
$students = [];
if ($groupid && (!$ispost || isset($groups[$groupid]))) {
    $students = schoollibrary_get_loan_students($context->get_course_context(), $groupid);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('addloan', 'mod_schoollibrary'));
if (!$groups) {
    echo $OUTPUT->notification(get_string('noloangroups', 'mod_schoollibrary'), 'info');
} else {
    echo $OUTPUT->single_select($url, 'groupid', $groups, $groupid, ['' => get_string('choosedots')], null, [
        'label' => get_string('group', 'group'),
    ]);
    if (isset($groups[$groupid]) && !$students) {
        echo $OUTPUT->notification(get_string('noloanstudents', 'mod_schoollibrary'), 'info');
    }
}

if ($formerror !== '') {
    echo $OUTPUT->notification(s($formerror), 'error');
}
if ($students || $ispost) {
    $names = array_map(static fn($student) => fullname($student), $students);
    $namecounts = array_count_values($names);
    $options = [];
    foreach ($names as $userid => $name) {
        $label = $namecounts[$name] > 1
            ? get_string('studentwithid', 'mod_schoollibrary', ['name' => $name, 'id' => $userid])
            : $name;
        $options[] = ['id' => $userid, 'name' => $label, 'selected' => $userid === $studentid];
    }

    $issue = schoollibrary_parse_loan_date($issuedate);
    $defaultdue = $issue ? schoollibrary_default_due_date($issue) : null;
    echo $OUTPUT->render_from_template('mod_schoollibrary/loan_form', [
        'action' => $url->out(false),
        'sesskey' => sesskey(),
        'groupid' => $groupid,
        'students' => $options,
        'booktitle' => $booktitle,
        'issuedate' => $issuedate,
        'issuedatetype' => $issuedate !== '' && !$issue ? 'text' : 'date',
        'duedate' => $duedate,
        'duedatetype' => $duedate !== '' && !schoollibrary_parse_loan_date($duedate) ? 'text' : 'date',
        'comment' => $comment,
        'defaultdays' => SCHOOLLIBRARY_DEFAULT_LOAN_DAYS,
        'defaultdue' => $defaultdue ? $defaultdue->format('Y-m-d') : '',
        'defaultduelabel' => $defaultdue ? userdate(
            $defaultdue->getTimestamp(),
            get_string('strftimedate', 'langconfig'),
            $defaultdue->getTimezone()
        ) : '',
    ]);
}
echo html_writer::div(html_writer::link($registerurl, get_string('loanregister', 'mod_schoollibrary')), 'mt-3');
echo $OUTPUT->footer();
