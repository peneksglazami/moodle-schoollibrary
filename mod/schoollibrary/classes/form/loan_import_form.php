<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace mod_schoollibrary\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * File upload form for the loan register.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class loan_import_form extends \moodleform {
    /**
     * Get the CSV selected in the submitted form without reading its contents.
     *
     * @return \stored_file|false Selected draft file, if available.
     */
    public function get_csv_file(): \stored_file|false {
        $files = $this->get_draft_files('csvfile');
        return $files ? reset($files) : false;
    }

    /** Define the upload form. */
    protected function definition(): void {
        global $CFG, $COURSE;

        $this->_form->addElement('filepicker', 'csvfile', get_string('csvfile', 'mod_schoollibrary'), null, [
            'accepted_types' => ['.csv'],
            'maxbytes' => get_max_upload_file_size($CFG->maxbytes, $COURSE->maxbytes),
        ]);
        $this->_form->addRule('csvfile', null, 'required');
        $this->add_action_buttons(false, get_string('importloans', 'mod_schoollibrary'));
    }
}
