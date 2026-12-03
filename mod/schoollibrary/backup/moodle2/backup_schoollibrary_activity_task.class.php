<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/backup_schoollibrary_stepslib.php');

/**
 * Back up a School Library activity.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_schoollibrary_activity_task extends backup_activity_task {
    /** Use the standard activity backup settings. */
    protected function define_my_settings(): void {
    }

    /** Add the activity structure step. */
    protected function define_my_steps(): void {
        $this->add_step(new backup_schoollibrary_activity_structure_step('schoollibrary_structure', 'schoollibrary.xml'));
    }

    /**
     * Encode links to a School Library activity for decoding on restore.
     *
     * @param string $content Content that may contain links.
     * @return string Content with local activity links encoded.
     */
    public static function encode_content_links($content): string {
        global $CFG;

        $base = preg_quote($CFG->wwwroot, '~');
        return preg_replace('~' . $base . '/mod/schoollibrary/view\.php\?id=([0-9]+)~', '$@SCHOOLLIBRARYVIEWBYID*$1@$', $content);
    }
}
