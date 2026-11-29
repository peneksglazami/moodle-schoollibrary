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

$PAGE->set_url('/mod/schoollibrary/view.php', ['id' => $cm->id]);
$PAGE->set_title(get_string('loanregister', 'mod_schoollibrary'));
$PAGE->set_heading(format_string($course->fullname));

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

$loans = schoollibrary_get_loans($instance->id);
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
        $actions = '';
        if ($loan->status === 'active') {
            $actionurl = new moodle_url('/mod/schoollibrary/loan_status.php', ['id' => $cm->id, 'loanid' => $loan->id]);
            $actionurl->param('action', 'return');
            $returnlink = html_writer::link($actionurl, get_string('returnloan', 'mod_schoollibrary'), ['class' => 'mr-3']);
            $actionurl->param('action', 'lost');
            $actions = $returnlink . html_writer::link($actionurl, get_string('markloanlost', 'mod_schoollibrary'));
        }
        $table->data[] = [
            s(fullname($loan)),
            format_string($loan->groupname ?? '', true, ['context' => $context]),
            s($loan->booktitle),
            userdate($loan->issuedate, $dateformat, $timezone),
            userdate($loan->duedate, $dateformat, $timezone),
            $loan->returndate === null ? '' : userdate($loan->returndate, $dateformat, $timezone),
            $status,
            $actions,
        ];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('noloans', 'mod_schoollibrary'), 'info');
}

echo $OUTPUT->footer();
