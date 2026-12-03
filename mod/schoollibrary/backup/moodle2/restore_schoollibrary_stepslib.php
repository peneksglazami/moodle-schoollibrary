<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

defined('MOODLE_INTERNAL') || die();

/**
 * Restore the activity and map the relationships of its historical loans.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_schoollibrary_activity_structure_step extends restore_activity_structure_step {
    /** @return restore_path_element[] Activity paths to restore. */
    protected function define_structure(): array {
        $paths = [new restore_path_element('schoollibrary', '/activity/schoollibrary')];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('schoollibrary_loan', '/activity/schoollibrary/loans/loan');
        }

        return $this->prepare_activity_structure($paths);
    }

    /**
     * Create the activity in the target course.
     *
     * @param array $data Activity data from the backup.
     */
    protected function process_schoollibrary(array $data): void {
        global $DB;

        $data['course'] = $this->get_courseid();
        $this->apply_activity_instance($DB->insert_record('schoollibrary', $data));
    }

    /**
     * Restore a loan using the group and user mappings created by Moodle.
     *
     * @param array $data Loan data from the backup.
     */
    protected function process_schoollibrary_loan(array $data): void {
        global $DB;

        $groupid = $this->get_mappingid('group', $data['groupid']);
        if (!$groupid) {
            $this->log(get_string('restoreloangroupmissing', 'mod_schoollibrary', $data['id']), backup::LOG_WARNING);
            return;
        }

        $studentid = $this->map_user($data['studentid'] ?? null);
        if ($studentid === null) {
            $this->log(get_string('restoreloanstudentmissing', 'mod_schoollibrary', $data['id']), backup::LOG_WARNING);
            return;
        }

        $data['schoollibraryid'] = $this->get_new_parentid('schoollibrary');
        $data['groupid'] = $groupid;
        $data['studentid'] = $studentid;
        $data['issuedby'] = $this->map_user($data['issuedby'] ?? null);
        $data['returnedby'] = $this->map_user($data['returnedby'] ?? null);
        $data['booktitle'] = base64_decode($data['booktitle']);
        $data['comment'] = isset($data['comment']) ? base64_decode($data['comment']) : null;

        // Insert recorded dates, status and notification markers without triggering loan events.
        $DB->insert_record('schoollibrary_loan', $data);
    }

    /**
     * Find the mapped account if it has not been deleted.
     *
     * @param int|null $olduserid Source user ID, if any.
     * @return int|null Target user ID, if available.
     */
    private function map_user(?int $olduserid): ?int {
        global $DB;

        $userid = $olduserid ? $this->get_mappingid('user', $olduserid) : false;
        return $userid && $DB->record_exists('user', ['id' => $userid, 'deleted' => 0]) ? (int)$userid : null;
    }

    /** Restore files attached to the activity description. */
    protected function after_execute(): void {
        $this->add_related_files('mod_schoollibrary', 'intro', null);
    }
}
