<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace mod_schoollibrary\local;

use core\message\message;
use core_user;
use html_writer;
use stdClass;

/**
 * Send a School Library notification in the student's language.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class loan_notification {
    /**
     * Store and dispatch a Moodle notification for the student.
     *
     * @param string $provider School Library message provider.
     * @param int $studentid Recipient of the notification.
     * @param string|stdClass $data Substitutions in the message body.
     * @return bool Whether Moodle stored a notification.
     */
    public static function send(string $provider, int $studentid, string|stdClass $data): bool {
        global $CFG;

        $student = core_user::get_user($studentid);
        if (!$student || $student->deleted || $student->suspended) {
            return false;
        }

        $lang = $student->lang ?: $CFG->lang;
        $strings = get_string_manager();
        $subject = $strings->get_string($provider . 'subject', 'mod_schoollibrary', null, $lang);
        $body = $strings->get_string($provider . 'body', 'mod_schoollibrary', $data, $lang);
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

        $id = message_send($message);
        // A processor can fail after Moodle has already stored the notification.
        return $id !== false || $message->savedmessageid !== null;
    }
}
