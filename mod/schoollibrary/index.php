<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * List the School Library activities the current user can manage in a course.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

$course = get_course(required_param('id', PARAM_INT));
$PAGE->set_url('/mod/schoollibrary/index.php', ['id' => $course->id]);
require_login($course, false);

$title = get_string('modulenameplural', 'mod_schoollibrary');
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add($title);

$links = [];
foreach (get_fast_modinfo($course)->get_instances_of('schoollibrary') as $cm) {
    if (!$cm->uservisible || !has_capability('mod/schoollibrary:manageloans', $cm->context)) {
        continue;
    }

    $url = new moodle_url('/mod/schoollibrary/view.php', ['id' => $cm->id]);
    $links[] = html_writer::link($url, $cm->get_formatted_name());
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
if ($links) {
    echo html_writer::alist($links);
} else {
    echo $OUTPUT->notification(get_string('noavailableloanregisters', 'mod_schoollibrary'), 'info');
}
echo $OUTPUT->footer();
