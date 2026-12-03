<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/restore_schoollibrary_stepslib.php');

/**
 * Restore a School Library activity.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_schoollibrary_activity_task extends restore_activity_task {
    /** Use the standard activity restore settings. */
    protected function define_my_settings(): void {
    }

    /** Add the activity structure step. */
    protected function define_my_steps(): void {
        $this->add_step(new restore_schoollibrary_activity_structure_step('schoollibrary_structure', 'schoollibrary.xml'));
    }

    /** @return restore_decode_content[] Fields containing encoded links. */
    public static function define_decode_contents(): array {
        return [new restore_decode_content('schoollibrary', ['intro'], 'schoollibrary')];
    }

    /** @return restore_decode_rule[] Rules for links to the restored activity. */
    public static function define_decode_rules(): array {
        return [new restore_decode_rule('SCHOOLLIBRARYVIEWBYID', '/mod/schoollibrary/view.php?id=$1', 'course_module')];
    }
}
