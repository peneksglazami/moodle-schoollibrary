<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace mod_schoollibrary\event;

/**
 * A librarian or manager has created a book loan.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class loan_created extends \core\event\base {
    /** Initialise the event. */
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'schoollibrary_loan';
    }

    /**
     * Get the localised event name.
     *
     * @return string Event name.
     */
    public static function get_name(): string {
        return get_string('eventloancreated', 'mod_schoollibrary');
    }

    /**
     * Get the event description for the log.
     *
     * @return string Event description.
     */
    public function get_description(): string {
        return "The user with id '$this->userid' created the book loan with id '$this->objectid' " .
            "for the student with id '$this->relateduserid' in the activity with course module id '$this->contextinstanceid'.";
    }

    /**
     * Get the loan register URL.
     *
     * @return \moodle_url Activity URL.
     */
    public function get_url(): \moodle_url {
        return new \moodle_url('/mod/schoollibrary/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Map the loan table for event logs.
     *
     * @return array Object ID mapping.
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'schoollibrary_loan', 'restore' => self::NOT_MAPPED];
    }
}
