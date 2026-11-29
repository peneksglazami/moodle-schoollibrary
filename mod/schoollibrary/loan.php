<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Display group and student selection for a loan.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

$id = required_param('id', PARAM_INT);
[$course, $cm, $context] = schoollibrary_require_loan_access($id);
$groupid = optional_param('groupid', 0, PARAM_INT);
$groups = groups_list_to_menu(groups_get_course_data($course->id)->groups);
$students = $groupid ? schoollibrary_get_loan_students($context->get_course_context(), $groupid) : [];

$url = new moodle_url('/mod/schoollibrary/loan.php', ['id' => $cm->id]);
$PAGE->set_url($url, $groupid ? ['groupid' => $groupid] : []);
$PAGE->set_title(get_string('addloan', 'mod_schoollibrary'));
$PAGE->set_heading(format_string($course->fullname));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('addloan', 'mod_schoollibrary'));
if (!$groups) {
    echo $OUTPUT->notification(get_string('noloangroups', 'mod_schoollibrary'), 'info');
} else {
    echo $OUTPUT->single_select($url, 'groupid', $groups, $groupid, ['' => get_string('choosedots')], null, [
        'label' => get_string('group', 'group'),
    ]);
    if ($groupid && !$students) {
        echo $OUTPUT->notification(get_string('noloanstudents', 'mod_schoollibrary'), 'info');
    } else if ($students) {
        $names = array_map(static fn($student) => fullname($student), $students);
        $namecounts = array_count_values($names);
        $options = [];
        foreach ($names as $studentid => $name) {
            $label = $namecounts[$name] > 1
                ? get_string('studentwithid', 'mod_schoollibrary', ['name' => $name, 'id' => $studentid])
                : $name;
            $options[$studentid] = s($label);
        }
        echo html_writer::div(
            html_writer::label(get_string('student', 'mod_schoollibrary'), 'menuStudentid', false) .
            html_writer::select($options, 'studentid', '', ['' => get_string('choosedots')], ['id' => 'menuStudentid']),
            'mt-3'
        );
    }
}
echo html_writer::div(html_writer::link(
    new moodle_url('/mod/schoollibrary/view.php', ['id' => $cm->id]),
    get_string('loanregister', 'mod_schoollibrary')
), 'mt-3');
echo $OUTPUT->footer();
