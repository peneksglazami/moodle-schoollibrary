<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Import loans from a CSV file into the current register.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_schoollibrary\form\loan_import_form;
use mod_schoollibrary\local\loan_import;

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

$id = required_param('id', PARAM_INT);
[$course, $cm, $context, $instance] = schoollibrary_require_loan_access($id);
$url = new moodle_url('/mod/schoollibrary/import.php', ['id' => $cm->id]);
$registerurl = new moodle_url('/mod/schoollibrary/view.php', ['id' => $cm->id]);
$title = get_string('importloans', 'mod_schoollibrary');
$PAGE->set_url($url);
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname));

$form = new loan_import_form($url);
$fileerror = '';
$rowerrors = [];
if ($form->get_data()) {
    // Moodle forms validate the session key before returning submitted data.
    $file = $form->get_csv_file();
    if (!$file) {
        $fileerror = get_string('csvreaderror', 'mod_schoollibrary');
    } else {
        $import = new loan_import($context->get_course_context(), $instance->id);
        try {
            [$loans, $rowerrors] = $import->prepare($file);
            if (!$rowerrors) {
                schoollibrary_insert_csv_loans($context, $loans);
                redirect($registerurl, get_string('csvimported', 'mod_schoollibrary', count($loans)), null,
                    \core\output\notification::NOTIFY_SUCCESS);
            }
        } catch (dml_exception $exception) {
            $fileerror = get_string('csvsaveerror', 'mod_schoollibrary');
        } catch (moodle_exception $exception) {
            if ($exception->module !== 'mod_schoollibrary') {
                throw $exception;
            }
            $fileerror = $exception->getMessage();
        }
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
if ($fileerror !== '') {
    echo $OUTPUT->notification(s($fileerror), \core\output\notification::NOTIFY_ERROR);
}
if ($rowerrors) {
    $messages = array_map(
        static fn(stdClass $error): string => s(get_string('csvrowerror', 'mod_schoollibrary', $error)),
        $rowerrors,
    );
    echo html_writer::div(
        s(get_string('csvfixerrors', 'mod_schoollibrary')) . html_writer::alist($messages, [], 'ol'),
        'alert alert-danger',
        ['role' => 'alert'],
    );
}
echo html_writer::tag('p', get_string('csvfiledescription', 'mod_schoollibrary'));
$form->display();
echo html_writer::div(html_writer::link($registerurl, get_string('loanregister', 'mod_schoollibrary')), 'mt-3');
echo $OUTPUT->footer();
