<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Site settings for the School Library activity.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    require_once(__DIR__ . '/locallib.php');

    $settings->add(new class (
        'mod_schoollibrary/defaultloandays',
        get_string('defaultloandays', 'mod_schoollibrary'),
        get_string('defaultloandays_desc', 'mod_schoollibrary', SCHOOLLIBRARY_MAX_LOAN_DAYS),
        SCHOOLLIBRARY_DEFAULT_LOAN_DAYS,
        PARAM_INT
    ) extends admin_setting_configtext {
        public function validate($data) {
            return schoollibrary_parse_loan_days($data) === false ? get_string('validateerror', 'admin') : true;
        }
    });
}
