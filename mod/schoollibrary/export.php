<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Download the current School Library loan selection as CSV.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');
require_once(__DIR__ . '/locallib.php');

$id = required_param('id', PARAM_INT);
[$course, $cm, $context, $instance] = schoollibrary_require_loan_access($id);
[$filters] = schoollibrary_read_loan_filters($course->id);
$loans = schoollibrary_get_loans($instance->id, ...$filters);

$filename = 'schoollibrary-loans.csv';
$path = make_request_directory() . '/' . $filename;
$file = fopen($path, 'wb');
$record = fopen('php://memory', 'w+b');
if (!$file || !$record) {
    throw new moodle_exception('csvwriteerror', 'mod_schoollibrary');
}

// Serialize first so a short write to disk can be detected before serving the attachment.
$writecsv = static function (array $fields) use ($file, $record): void {
    rewind($record);
    $length = fputcsv($record, $fields, ';', '"', '', "\r\n");
    if ($length === false || !rewind($record) || stream_copy_to_stream($record, $file, $length) !== $length) {
        throw new moodle_exception('csvwriteerror', 'mod_schoollibrary');
    }
};

// A CSV enclosure alone does not prevent spreadsheets from interpreting a cell as a formula.
$astext = static fn(string $value): string =>
    preg_match('/^(?:[\p{Z}\p{Cc}\p{Cf}]*[=+\-@＝＋－＠]|[\t\r\n])/u', $value) ? "'" . $value : $value;

try {
    $headers = [
        get_string('group', 'group'),
        get_string('student', 'mod_schoollibrary'),
        get_string('booktitle', 'mod_schoollibrary'),
        get_string('issuedate', 'mod_schoollibrary'),
        get_string('duedate', 'mod_schoollibrary'),
        get_string('returndate', 'mod_schoollibrary'),
        get_string('status', 'mod_schoollibrary'),
        get_string('csvcomment', 'mod_schoollibrary'),
    ];
    $writecsv($headers);

    foreach ($loans as $loan) {
        $group = format_string($loan->groupname ?? '', true, ['context' => $context]);
        $row = [
            $astext(html_entity_decode(strip_tags($group), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            $astext(fullname($loan)),
            $astext($loan->booktitle),
            ...schoollibrary_loan_display_dates($loan),
            $astext(schoollibrary_loan_status_label($loan->status)),
            $astext($loan->comment ?? ''),
        ];
        $writecsv($row);
    }
    if (!fflush($file)) {
        throw new moodle_exception('csvwriteerror', 'mod_schoollibrary');
    }
} finally {
    fclose($record);
    $closed = fclose($file);
}
if (!$closed) {
    throw new moodle_exception('csvwriteerror', 'mod_schoollibrary');
}

\core\session\manager::write_close();
header('Cache-Control: no-store');
header_remove('Last-Modified');
header_remove('ETag');
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
readfile_allow_large($path);
