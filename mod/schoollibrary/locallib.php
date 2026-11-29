<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Local helpers shared by School Library operations.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Resolve an activity and enforce access to its loan register.
 *
 * @param int $cmid Course module ID.
 * @return array Course, course module and module context.
 */
function schoollibrary_require_loan_access(int $cmid): array {
    [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'schoollibrary');
    require_login($course, false, $cm);

    $context = context_module::instance($cm->id);
    require_capability('mod/schoollibrary:manageloans', $context);

    return [$course, $cm, $context];
}

/**
 * Read loans belonging to a single activity instance.
 *
 * @param int $instanceid School Library instance ID.
 * @return array Loan records with student's name and group.
 */
function schoollibrary_get_loans(int $instanceid): array {
    global $DB;

    $namefields = \core_user\fields::for_name()->get_sql('u')->selects;
    $sql = "SELECT l.*, g.name AS groupname $namefields
              FROM {schoollibrary_loan} l
         LEFT JOIN {groups} g ON g.id = l.groupid
         LEFT JOIN {user} u ON u.id = l.studentid
             WHERE l.schoollibraryid = :instanceid
          ORDER BY l.id";

    return $DB->get_records_sql($sql, ['instanceid' => $instanceid]);
}
