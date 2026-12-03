<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace mod_schoollibrary;

use core\message\message;
use core_user;
use html_writer;
use mod_schoollibrary\event\loan_created;
use mod_schoollibrary\event\loan_returned;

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
        global $CFG;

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

        $student = core_user::get_user($event->relateduserid);
        if (!$student || $student->deleted || $student->suspended) {
            return;
        }

        $provider = $created ? 'loancreated' : 'loanreturned';
        $lang = $student->lang ?: $CFG->lang;
        $strings = get_string_manager();
        $subject = $strings->get_string($provider . 'subject', 'mod_schoollibrary', null, $lang);
        $body = $strings->get_string($provider . 'body', 'mod_schoollibrary', $loan->booktitle, $lang);
        $htmlbody = nl2br(htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);

        $message = new message();
        $message->component = 'mod_schoollibrary';
        $message->name = $provider;
        $message->userfrom = core_user::get_noreply_user();
        $message->userto = $student;
        $message->subject = $subject;
        $message->fullmessage = $body;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = html_writer::tag('p', $htmlbody);
        $message->smallmessage = $body;
        $message->notification = 1;
        message_send($message);
    }
}
