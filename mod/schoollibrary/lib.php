<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Activity lifecycle callbacks for School Library.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Report the activity's Moodle features.
 *
 * @param string $feature Moodle feature constant.
 * @return mixed Support status, purpose, or null for unrecognised features.
 */
function schoollibrary_supports($feature) {
    switch ($feature) {
        case FEATURE_BACKUP_MOODLE2:
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
            return true;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_ADMINISTRATION;
        default:
            return null;
    }
}

/**
 * Create a School Library activity instance.
 *
 * @param stdClass $data Activity form data.
 * @param mod_schoollibrary_mod_form|null $mform Activity form.
 * @return int New instance ID.
 */
function schoollibrary_add_instance($data, $mform = null) {
    global $DB;

    $data->timecreated = time();
    $data->timemodified = $data->timecreated;
    return $DB->insert_record('schoollibrary', $data);
}

/**
 * Update a School Library activity instance.
 *
 * @param stdClass $data Activity form data.
 * @param mod_schoollibrary_mod_form|null $mform Activity form.
 * @return bool Whether the instance was updated.
 */
function schoollibrary_update_instance($data, $mform = null) {
    global $DB;

    $data->id = $data->instance;
    $data->timemodified = time();
    return $DB->update_record('schoollibrary', $data);
}

/**
 * Delete a School Library activity instance and its loans.
 *
 * @param int $id Activity instance ID.
 * @return bool Whether the instance existed and was deleted.
 */
function schoollibrary_delete_instance($id) {
    global $DB;

    if (!$DB->record_exists('schoollibrary', ['id' => $id])) {
        return false;
    }

    $transaction = $DB->start_delegated_transaction();
    $DB->delete_records('schoollibrary_loan', ['schoollibraryid' => $id]);
    $DB->delete_records('schoollibrary', ['id' => $id]);
    $transaction->allow_commit();
    return true;
}
