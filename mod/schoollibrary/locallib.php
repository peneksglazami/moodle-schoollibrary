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
 * @return array Course, course module, module context and library instance.
 */
function schoollibrary_require_loan_access(int $cmid): array {
    global $DB;

    [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'schoollibrary');
    require_login($course, false, $cm);

    $context = context_module::instance($cm->id);
    require_capability('mod/schoollibrary:manageloans', $context);

    $instance = $DB->get_record('schoollibrary', ['id' => $cm->instance, 'course' => $course->id], '*', MUST_EXIST);
    return [$course, $cm, $context, $instance];
}

/**
 * Get eligible students in a group of an already authorised library course.
 *
 * @param context_course $context Course context obtained from the library activity.
 * @param int $groupid Selected group ID.
 * @return array Eligible users indexed by user ID.
 */
function schoollibrary_get_loan_students(context_course $context, int $groupid): array {
    $group = groups_get_group($groupid, 'id, courseid');
    if (!$group || (int)$group->courseid !== (int)$context->instanceid) {
        throw new moodle_exception('invalidloangroup', 'mod_schoollibrary');
    }

    [$enrolledsql, $params] = get_enrolled_sql($context, '', 0, true);
    $names = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
    $students = [];
    foreach (get_archetype_roles('student') as $role) {
        // Library access covers all groups, even when their membership is hidden elsewhere in Moodle.
        $students += get_role_users(
            $role->id, $context, true, "u.id, $names", 'u.lastname, u.firstname, u.id',
            true, $groupid, '', '', "u.suspended = 0 AND u.id IN ($enrolledsql)", $params
        );
    }
    return $students;
}

/**
 * Require permission and a valid group and student for a loan operation.
 *
 * @param int $cmid Course module ID.
 * @param int $groupid Selected group ID.
 * @param int $studentid Selected user ID.
 * @return array Authorised course, course module, module context and library instance.
 */
function schoollibrary_require_loan_participants(int $cmid, int $groupid, int $studentid): array {
    $activity = schoollibrary_require_loan_access($cmid);
    $students = schoollibrary_get_loan_students($activity[2]->get_course_context(), $groupid);
    if (!isset($students[$studentid])) {
        throw new moodle_exception('invalidloanstudent', 'mod_schoollibrary');
    }
    return $activity;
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
