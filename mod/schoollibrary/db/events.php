<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Event observers for the School Library activity.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => \mod_schoollibrary\event\loan_created::class,
        'callback' => '\mod_schoollibrary\observer::notify_student',
        'internal' => false,
    ],
    [
        'eventname' => \mod_schoollibrary\event\loan_returned::class,
        'callback' => '\mod_schoollibrary\observer::notify_student',
        'internal' => false,
    ],
];
