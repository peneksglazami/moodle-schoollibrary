<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Display the School Library loan register.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

$id = required_param('id', PARAM_INT);
[$course, $cm, $context, $instance] = schoollibrary_require_loan_access($id);

$search = $_GET['search'] ?? '';
if (!is_string($search)) {
    throw new moodle_exception('invalidloansearch', 'mod_schoollibrary');
}
$search = clean_param($search, PARAM_RAW);
$group = $_GET['groupid'] ?? '';
$status = $_GET['status'] ?? '';
$groups = groups_list_to_menu(groups_get_course_data($course->id)->groups);
$statuses = ['active', 'overdue', 'returned', 'lost'];
if ($group !== '' && (!is_string($group) || !isset($groups[$group]))) {
    throw new moodle_exception('invalidloangroup', 'mod_schoollibrary');
}
if ($status !== '' && !in_array($status, $statuses, true)) {
    throw new moodle_exception('invalidloanstatusfilter', 'mod_schoollibrary');
}

$url = new moodle_url('/mod/schoollibrary/view.php');
$reseturl = new moodle_url($url, ['id' => $cm->id]);
$filters = array_filter(['search' => $search, 'groupid' => $group, 'status' => $status], static fn($value) => $value !== '');
$PAGE->set_url($reseturl, $filters);
$PAGE->set_title(get_string('loanregister', 'mod_schoollibrary'));
$PAGE->set_heading(format_string($course->fullname));

$groupoptions = [];
foreach ($groups as $groupid => $name) {
    $groupoptions[] = [
        'value' => $groupid,
        'name' => html_entity_decode(strip_tags($name), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'selected' => (string)$groupid === $group,
    ];
}
$statusoptions = [];
foreach ($statuses as $value) {
    $statusoptions[] = [
        'value' => $value,
        'name' => get_string('status' . $value, 'mod_schoollibrary'),
        'selected' => $value === $status,
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('loanregister', 'mod_schoollibrary'));
if (trim($instance->intro ?? '') !== '') {
    echo $OUTPUT->box(format_module_intro('schoollibrary', $instance, $cm->id), 'generalbox');
}
echo $OUTPUT->single_button(
    new moodle_url('/mod/schoollibrary/loan.php', ['id' => $cm->id]),
    get_string('addloan', 'mod_schoollibrary'),
    'get'
);
echo $OUTPUT->single_button(
    new moodle_url('/mod/schoollibrary/import.php', ['id' => $cm->id]),
    get_string('importloans', 'mod_schoollibrary'),
    'get'
);
echo $OUTPUT->render_from_template('mod_schoollibrary/loan_filters', [
    'action' => $url->out(false),
    'id' => $cm->id,
    'reseturl' => $reseturl->out(false),
    'searchhtml' => htmlspecialchars($search, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true),
    'groups' => $groupoptions,
    'statuses' => $statusoptions,
]);

$loans = schoollibrary_get_loans($instance->id, (int)$group, $status, $search);
if ($loans) {
    $table = new html_table();
    $table->head = [
        get_string('student', 'mod_schoollibrary'),
        get_string('group', 'group'),
        get_string('booktitle', 'mod_schoollibrary'),
        get_string('issuedate', 'mod_schoollibrary'),
        get_string('duedate', 'mod_schoollibrary'),
        get_string('returndate', 'mod_schoollibrary'),
        get_string('status', 'mod_schoollibrary'),
        get_string('actions'),
    ];
    $dateformat = get_string('strftimedate', 'langconfig');
    $timezone = core_date::get_server_timezone();
    foreach ($loans as $loan) {
        $status = get_string_manager()->string_exists('status' . $loan->status, 'mod_schoollibrary')
            ? get_string('status' . $loan->status, 'mod_schoollibrary')
            : s($loan->status);
        $editurl = new moodle_url('/mod/schoollibrary/loan.php', ['id' => $cm->id, 'loanid' => $loan->id]);
        $actions = html_writer::link($editurl, get_string('editloan', 'mod_schoollibrary'));
        if (in_array($loan->status, ['active', 'overdue'], true)) {
            $actionurl = new moodle_url('/mod/schoollibrary/loan_status.php', ['id' => $cm->id, 'loanid' => $loan->id]);
            $actionurl->param('action', 'return');
            $actions .= html_writer::link($actionurl, get_string('returnloan', 'mod_schoollibrary'), ['class' => 'ml-3']);
            $actionurl->param('action', 'lost');
            $actions .= html_writer::link($actionurl, get_string('markloanlost', 'mod_schoollibrary'), ['class' => 'ml-3']);
        }
        $deleteurl = new moodle_url('/mod/schoollibrary/loan_delete.php', ['id' => $cm->id, 'loanid' => $loan->id]);
        $actions .= html_writer::link($deleteurl, get_string('deleteloan', 'mod_schoollibrary'), ['class' => 'ml-3']);
        $table->data[] = [
            s(fullname($loan)),
            format_string($loan->groupname ?? '', true, ['context' => $context]),
            htmlspecialchars($loan->booktitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true),
            userdate($loan->issuedate, $dateformat, $timezone),
            userdate($loan->duedate, $dateformat, $timezone),
            $loan->returndate === null ? '' : userdate($loan->returndate, $dateformat, $timezone),
            $status,
            $actions,
        ];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string($filters ? 'noloanmatches' : 'noloans', 'mod_schoollibrary'), 'info');
}

echo $OUTPUT->footer();
