<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

defined('MOODLE_INTERNAL') || die();

/**
 * Store the activity and its loan register in the course backup.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_schoollibrary_activity_structure_step extends backup_activity_structure_step {
    /** @return backup_nested_element Activity data and its relationships. */
    protected function define_structure(): backup_nested_element {
        $schoollibrary = new backup_nested_element('schoollibrary', ['id'], [
            'name', 'intro', 'introformat', 'timecreated', 'timemodified',
        ]);
        $schoollibrary->set_source_table('schoollibrary', ['id' => backup::VAR_ACTIVITYID]);
        $schoollibrary->annotate_files('mod_schoollibrary', 'intro', null);

        if ($this->get_setting_value('userinfo')) {
            $loans = new backup_nested_element('loans');
            $loan = new backup_nested_element('loan', ['id'], [
                'groupid', 'studentid', 'issuedate', 'duedate', 'returndate', 'status',
                'issuedby', 'returnedby', 'remindersent', 'overduesent',
                new schoollibrary_loan_text_backup_element('booktitle'),
                new schoollibrary_loan_text_backup_element('comment'),
            ]);
            $schoollibrary->add_child($loans);
            $loans->add_child($loan);

            $loan->set_source_table('schoollibrary_loan', ['schoollibraryid' => backup::VAR_PARENTID], 'id');
            $loan->annotate_ids('group', 'groupid');
            $loan->annotate_ids('user', 'studentid');
            $loan->annotate_ids('user', 'issuedby');
            $loan->annotate_ids('user', 'returnedby');
        }

        return $this->prepare_activity_structure($schoollibrary);
    }
}

/**
 * Preserve nullable loan text verbatim through Moodle's XML and content transformations.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schoollibrary_loan_text_backup_element extends backup_final_element {
    /**
     * Encode the text as base64 so XML line endings and Moodle link tokens are preserved.
     *
     * @param string|null $value Original field value.
     */
    public function set_value($value): void {
        parent::set_value($value === null ? null : base64_encode($value));
    }
}
