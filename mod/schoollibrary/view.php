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

[$filters, $groups, $statuses] = schoollibrary_read_loan_filters($course->id);
$filterparams = array_filter($filters, static fn($value) => $value !== '' && $value !== 0);

$url = new moodle_url('/mod/schoollibrary/view.php');
$reseturl = new moodle_url($url, ['id' => $cm->id]);
$PAGE->set_url($reseturl, $filterparams);
$PAGE->set_title(get_string('loanregister', 'mod_schoollibrary'));
$PAGE->set_heading(format_string($course->fullname));

$groupoptions = [];
foreach ($groups as $groupid => $name) {
    $groupoptions[] = [
        'value' => $groupid,
        'name' => html_entity_decode(strip_tags($name), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'selected' => $groupid === $filters['groupid'],
    ];
}
$statusoptions = [];
foreach ($statuses as $value) {
    $statusoptions[] = [
        'value' => $value,
        'name' => schoollibrary_loan_status_label($value),
        'selected' => $value === $filters['status'],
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
$exporturl = new moodle_url('/mod/schoollibrary/export.php', ['id' => $cm->id] + $filterparams);
echo html_writer::link($exporturl, get_string('exportloans', 'mod_schoollibrary'), ['class' => 'btn btn-secondary']);
echo $OUTPUT->render_from_template('mod_schoollibrary/loan_filters', [
    'action' => $url->out(false),
    'id' => $cm->id,
    'reseturl' => $reseturl->out(false),
    'searchhtml' => htmlspecialchars($filters['search'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true),
    'groups' => $groupoptions,
    'statuses' => $statusoptions,
]);

$loans = schoollibrary_get_loans($instance->id, ...$filters);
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
    foreach ($loans as $loan) {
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
            ...schoollibrary_loan_display_dates($loan),
            s(schoollibrary_loan_status_label($loan->status)),
            $actions,
        ];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string($filterparams ? 'noloanmatches' : 'noloans', 'mod_schoollibrary'), 'info');
}

echo $OUTPUT->footer();
