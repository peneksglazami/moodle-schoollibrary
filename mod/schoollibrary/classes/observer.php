<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace mod_schoollibrary;

use mod_schoollibrary\event\loan_created;
use mod_schoollibrary\event\loan_returned;
use mod_schoollibrary\local\loan_notification;

/**
 * Send notifications for committed School Library events.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Notify the student of a manual loan or a return.
     *
     * @param loan_created|loan_returned $event Committed loan event.
     */
    public static function notify_student(loan_created|loan_returned $event): void {
        if (!get_config('mod_schoollibrary', 'enablenotifications')) {
            return;
        }

        $created = $event instanceof loan_created;
        if ($created && ($event->other['source'] ?? null) === 'csv') {
            return;
        }

        $loan = $event->get_record_snapshot('schoollibrary_loan', $event->objectid);
        if (!$loan || (int) $loan->studentid !== (int) $event->relateduserid) {
            return;
        }

        $provider = $created ? 'loancreated' : 'loanreturned';
        loan_notification::send($provider, $event->relateduserid, $loan->booktitle);
    }
}
