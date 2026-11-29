<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Record a book return or mark it as lost.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

$id = required_param('id', PARAM_INT);
[$course, $cm, , $instance] = schoollibrary_require_loan_access($id);
$loanid = required_param('loanid', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$returned = match ($action) {
    'return' => true,
    'lost' => false,
    default => throw new moodle_exception('invalidloanstatusaction', 'mod_schoollibrary'),
};

$url = new moodle_url('/mod/schoollibrary/loan_status.php', ['id' => $cm->id, 'loanid' => $loanid, 'action' => $action]);
$registerurl = new moodle_url('/mod/schoollibrary/view.php', ['id' => $cm->id]);
$title = get_string($returned ? 'returnloan' : 'markloanlost', 'mod_schoollibrary');
$PAGE->set_url($url);
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname));

$returndate = '';
$formerror = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $submission = data_submitted();
    $submittedkey = $submission->sesskey ?? null;
    if (!is_string($submittedkey) || $submittedkey === '' || !confirm_sesskey($submittedkey)) {
        throw new moodle_exception('invalidsesskey');
    }

    $submitteddate = $submission->returndate ?? '';
    try {
        if ($returned && !is_string($submitteddate)) {
            throw new moodle_exception('invalidreturndate', 'mod_schoollibrary');
        }
        $returndate = $returned ? $submitteddate : '';
        schoollibrary_close_loan($cm->id, $loanid, $returned, $returndate);
    } catch (moodle_exception $exception) {
        if ($exception->module !== 'mod_schoollibrary' ||
                !in_array($exception->errorcode, ['invalidreturndate', 'returndatebeforeissue'], true)) {
            throw $exception;
        }
        $formerror = $exception->getMessage();
    }
    if ($formerror === '') {
        redirect($registerurl);
    }
}

$loan = schoollibrary_require_active_loan($instance->id, $loanid);
echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo html_writer::tag('p', s($loan->booktitle));
if ($formerror !== '') {
    echo $OUTPUT->notification(s($formerror), 'error');
}
echo $OUTPUT->render_from_template('mod_schoollibrary/loan_status_form', [
    'action' => $url->out(false),
    'sesskey' => sesskey(),
    'returned' => $returned,
    'returndate' => $returndate,
    'returndatetype' => $returndate !== '' && !schoollibrary_parse_loan_date($returndate) ? 'text' : 'date',
    'registerurl' => $registerurl->out(false),
]);
echo $OUTPUT->footer();
