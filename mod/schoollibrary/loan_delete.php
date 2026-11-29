<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// any later version.

/**
 * Confirm deletion of a School Library loan.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

$id = required_param('id', PARAM_INT);
[$course, $cm, , $instance] = schoollibrary_require_loan_access($id);
$loanid = required_param('loanid', PARAM_INT);
$url = new moodle_url('/mod/schoollibrary/loan_delete.php', ['id' => $cm->id, 'loanid' => $loanid]);
$registerurl = new moodle_url('/mod/schoollibrary/view.php', ['id' => $cm->id]);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $submission = data_submitted();
    $submittedkey = $submission->sesskey ?? null;
    if (!is_string($submittedkey) || $submittedkey === '' || !confirm_sesskey($submittedkey)) {
        throw new moodle_exception('invalidsesskey');
    }
    schoollibrary_delete_loan($cm->id, $loanid);
    redirect($registerurl);
}

$loan = schoollibrary_require_loan($instance->id, $loanid);
$title = get_string('deleteloan', 'mod_schoollibrary');
$booktitle = htmlspecialchars($loan->booktitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true);
$PAGE->set_url($url);
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname));

echo $OUTPUT->header();
echo $OUTPUT->confirm(get_string('confirmdeleteloan', 'mod_schoollibrary', $booktitle), $url, $registerurl, [
    'confirmtitle' => $title,
    'continuestr' => $title,
]);
echo $OUTPUT->footer();
