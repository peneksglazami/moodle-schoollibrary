<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Display the loan form and create or edit loans.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

// The form action identifies the activity and loan independently of the submitted fields.
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    throw new moodle_exception('missingparam', '', '', 'id');
}
[$course, $cm, $context, $instance] = schoollibrary_require_loan_access($id);
$loanid = filter_input(INPUT_GET, 'loanid', FILTER_VALIDATE_INT);
if ($loanid === false) {
    throw new moodle_exception('loanmissing', 'mod_schoollibrary');
}
$ispost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($ispost) {
    $submission = data_submitted();
    $submittedkey = $submission->sesskey ?? null;
    if (!is_string($submittedkey) || $submittedkey === '' || !confirm_sesskey($submittedkey)) {
        throw new moodle_exception('invalidsesskey');
    }
}

$loan = $loanid === null ? null : schoollibrary_require_loan($instance->id, $loanid);
$url = new moodle_url('/mod/schoollibrary/loan.php', ['id' => $cm->id]);
if ($loan) {
    $url->param('loanid', $loan->id);
}
$registerurl = new moodle_url('/mod/schoollibrary/view.php', ['id' => $cm->id]);
$groupid = optional_param('groupid', $ispost ? 0 : (int)($loan->groupid ?? 0), PARAM_INT);
$title = get_string($loan ? 'editloan' : 'addloan', 'mod_schoollibrary');
$PAGE->set_url($url, $groupid ? ['groupid' => $groupid] : []);
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname));

$studentid = (int)($loan->studentid ?? 0);
$booktitle = $loan->booktitle ?? '';
$issuedate = $loan ? schoollibrary_loan_calendar_day($loan->issuedate)
    : (new DateTimeImmutable('today', core_date::get_server_timezone_object()))->format('Y-m-d');
$duedate = $loan ? schoollibrary_loan_calendar_day($loan->duedate) : '';
$comment = $loan->comment ?? '';
$formerror = '';
if ($ispost) {
    $studentid = optional_param('studentid', 0, PARAM_INT);
    $booktitle = optional_param('booktitle', '', PARAM_RAW);
    if ($loan && str_replace(["\r\n", "\r"], "\n", $booktitle) === str_replace(["\r\n", "\r"], "\n", $loan->booktitle)) {
        // An unchanged title may use different line endings after a textarea submission.
        $booktitle = $loan->booktitle;
    }
    $issuedate = optional_param('issuedate', '', PARAM_RAW);
    $duedate = optional_param('duedate', '', PARAM_RAW);
    $comment = optional_param('comment', '', PARAM_RAW);
    try {
        if ($loan) {
            schoollibrary_update_loan($cm->id, $loan->id, $groupid, $studentid, $booktitle, $issuedate, $duedate, $comment);
        } else {
            schoollibrary_create_loan($cm->id, $groupid, $studentid, $booktitle, $issuedate, $duedate, $comment);
        }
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
if (isset($groups[$groupid])) {
    $students = schoollibrary_get_loan_students($context->get_course_context(), $groupid);
} else if (!$ispost && $groupid && $groupid !== (int)($loan->groupid ?? 0)) {
    throw new moodle_exception('invalidloangroup', 'mod_schoollibrary');
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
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
if ($loan && $groupid === (int)$loan->groupid && !isset($students[$loan->studentid])) {
    $namefields = implode(', ', \core_user\fields::get_name_fields());
    $savedstudent = \core_user::get_user($loan->studentid, 'id, deleted, ' . $namefields);
    $savedname = $savedstudent && !$savedstudent->deleted ? fullname($savedstudent) : get_string('unknownuser');
    $studentlabel = get_string('studentwithid', 'mod_schoollibrary', ['name' => $savedname, 'id' => $loan->studentid]);
    $hint = get_string('savedstudentunavailable', 'mod_schoollibrary', $studentlabel);
    echo $OUTPUT->notification(htmlspecialchars($hint, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true), 'info');
}

if ($formerror !== '') {
    echo $OUTPUT->notification(s($formerror), 'error');
}
if ($students || $ispost || $loan) {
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
    if ($defaultdue && (int)$defaultdue->format('Y') > 9999) {
        $defaultdue = null;
    }
    echo $OUTPUT->render_from_template('mod_schoollibrary/loan_form', [
        'action' => $url->out(false),
        'sesskey' => sesskey(),
        'groupid' => $groupid,
        'students' => $options,
        'booktitlehtml' => htmlspecialchars($booktitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true),
        'booktitlemultiline' => strpbrk($booktitle, "\r\n") !== false,
        'issuedate' => $issuedate,
        'issuedatetype' => $issuedate !== '' && !$issue ? 'text' : 'date',
        'duedate' => $duedate,
        'duedatetype' => $duedate !== '' && !schoollibrary_parse_loan_date($duedate) ? 'text' : 'date',
        'commenthtml' => htmlspecialchars($comment, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true),
        'defaultdays' => schoollibrary_get_loan_days(),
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
