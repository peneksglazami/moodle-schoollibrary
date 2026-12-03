<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace mod_schoollibrary\task;

use core\clock;
use core\di;
use core\task\scheduled_task;
use DateTimeImmutable;
use DateTimeZone;
use mod_schoollibrary\local\loan_notification;
use Throwable;

/**
 * Notify students once per open loan as its due date approaches.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_loan_reminders extends scheduled_task {
    /** @return string The task name in the current language. */
    public function get_name(): string {
        return get_string('tasksendloanreminders', 'mod_schoollibrary');
    }

    /** Find due reminders and process every eligible loan. */
    public function execute(): void {
        global $CFG, $DB;

        if (!get_config('mod_schoollibrary', 'enablenotifications')) {
            return;
        }
        require_once($CFG->dirroot . '/mod/schoollibrary/locallib.php');

        // Commit each notification and its marker before releasing the loan lock.
        $DB->transactions_forbidden();
        $clock = di::get(clock::class);
        $now = $clock->time();
        $boundary = schoollibrary_loan_due_boundary($now);
        $days = self::get_reminder_days();
        $select = 'status = :status AND remindersent IS NULL';
        $params = ['status' => 'active'];
        if ($boundary[0] !== null) {
            $select .= ' AND duedate >= :daystart';
            $params['daystart'] = $boundary[0];
        }

        $loans = $DB->get_recordset_select('schoollibrary_loan', $select, $params, 'id', 'id, duedate');
        try {
            foreach ($loans as $loan) {
                if (self::is_in_window($loan->duedate, $now, $boundary, $days)) {
                    self::send_reminder($loan->id, $clock);
                }
            }
        } finally {
            $loans->close();
        }
    }

    /** @return int The current site setting for the reminder window. */
    private static function get_reminder_days(): int {
        $days = get_config('mod_schoollibrary', 'reminderdays');
        return $days === false ? SCHOOLLIBRARY_DEFAULT_REMINDER_DAYS : (int) $days;
    }

    /**
     * Check the calendar window for a stored due date.
     * @param int $duedate Stored due date.
     * @param int $now Current instant from the Moodle clock.
     * @param array $boundary Result of schoollibrary_loan_due_boundary().
     * @param int $days Configured number of calendar days before the due date.
     * @return bool Whether the reminder can be sent now.
     */
    private static function is_in_window(int $duedate, int $now, array $boundary, int $days): bool {
        if (schoollibrary_loan_is_overdue($duedate, $boundary)) {
            return false;
        }

        // Compare the date labels in UTC. Their distance is independent of clock changes
        // and can be compared even when the configured lead time is very large.
        $today = self::utc_midnight($boundary[1] ?? schoollibrary_loan_calendar_day($now));
        $due = self::utc_midnight(schoollibrary_loan_calendar_day($duedate));
        return $today->diff($due)->days <= $days;
    }

    /**
     * Convert a calendar date to midnight in UTC for comparing day counts.
     * @param string $date Site calendar date.
     * @return DateTimeImmutable The same date in UTC.
     */
    private static function utc_midnight(string $date): DateTimeImmutable {
        // An explicit year sign lets PHP parse dates beyond year 9999.
        return new DateTimeImmutable($date[0] === '-' ? $date : '+' . $date, new DateTimeZone('UTC'));
    }

    /**
     * Recheck a candidate under the same lock used to update or close it.
     * @param int $loanid Identifier of the candidate loan.
     * @param clock $clock Moodle clock for the current instant.
     */
    private static function send_reminder(int $loanid, clock $clock): void {
        global $DB;

        $lock = schoollibrary_acquire_loan_lock($loanid);
        try {
            $loan = $DB->get_record('schoollibrary_loan', ['id' => $loanid, 'status' => 'active']);
            $now = $clock->time();
            if (!$loan || $loan->remindersent !== null || !get_config('mod_schoollibrary', 'enablenotifications')
                    || !self::is_in_window($loan->duedate, $now, schoollibrary_loan_due_boundary($now), self::get_reminder_days())) {
                return;
            }

            $transaction = $DB->start_delegated_transaction();
            try {
                // Substitute the free-text title last so its contents are preserved.
                $data = (object) [
                    'duedate' => schoollibrary_loan_calendar_day($loan->duedate),
                    'booktitle' => $loan->booktitle,
                ];
                if (loan_notification::send('loanreminder', $loan->studentid, $data)) {
                    $DB->set_field('schoollibrary_loan', 'remindersent', $now, ['id' => $loanid]);
                    // Removing the whole activity can delete the loan without taking this lock.
                    if (!$DB->record_exists('schoollibrary_loan', ['id' => $loanid])) {
                        throw new \moodle_exception('loanmissing', 'mod_schoollibrary');
                    }
                }
            } catch (Throwable $exception) {
                $transaction->rollback($exception);
            }
            try {
                $transaction->allow_commit();
            } catch (Throwable $exception) {
                // Moodle clears the transaction before calling the notification processors.
                if ($DB->is_transaction_started()) {
                    throw $exception;
                }
                mtrace_exception($exception);
            }
        } finally {
            $lock->release();
        }
    }
}
