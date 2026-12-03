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
use stdClass;
use Throwable;

/**
 * Notify students about approaching and missed due dates for open loans.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_loan_reminders extends scheduled_task {
    /** @return string The task name in the current language. */
    public function get_name(): string {
        return get_string('tasksendloanreminders', 'mod_schoollibrary');
    }

    /** Find open loans that are due for a notification. */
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
        $select = 'status = :status';
        $params = ['status' => 'active'];
        if ($boundary[0] !== null) {
            $select .= ' AND ((overduesent IS NULL AND duedate < :overduestart)
                          OR (remindersent IS NULL AND duedate >= :reminderstart))';
            $params['overduestart'] = $boundary[0];
            $params['reminderstart'] = $boundary[0];
        } else {
            $select .= ' AND (overduesent IS NULL OR remindersent IS NULL)';
        }

        $loans = $DB->get_recordset_select('schoollibrary_loan', $select, $params, 'id', 'id, duedate, remindersent, overduesent');
        try {
            foreach ($loans as $loan) {
                if (self::get_notification($loan, $now, $boundary, $days) !== null) {
                    self::send_notification($loan->id, $clock);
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
     * Choose a notification that is due and has not already been sent for the loan.
     * @param stdClass $loan Loan with its due date and send markers.
     * @param int $now Current instant from the Moodle clock.
     * @param array $boundary Result of schoollibrary_loan_due_boundary().
     * @param int $days Configured number of calendar days before the due date.
     * @return array|null Message provider and send marker field, or null when nothing is due.
     */
    private static function get_notification(stdClass $loan, int $now, array $boundary, int $days): ?array {
        if (schoollibrary_loan_is_overdue($loan->duedate, $boundary)) {
            return $loan->overduesent === null ? ['loanoverdue', 'overduesent'] : null;
        }
        if ($loan->remindersent !== null) {
            return null;
        }

        // Compare the date labels in UTC. Their distance is independent of clock changes
        // and can be compared even when the configured lead time is very large.
        $today = self::utc_midnight($boundary[1] ?? schoollibrary_loan_calendar_day($now));
        $due = self::utc_midnight(schoollibrary_loan_calendar_day($loan->duedate));
        return $today->diff($due)->days <= $days ? ['loanreminder', 'remindersent'] : null;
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
    private static function send_notification(int $loanid, clock $clock): void {
        global $DB;

        try {
            $lock = schoollibrary_acquire_loan_lock($loanid);
        } catch (\moodle_exception $exception) {
            if ($exception->errorcode !== 'loanlocktimeout' || $exception->module !== 'mod_schoollibrary') {
                throw $exception;
            }
            mtrace("Skipping School Library loan {$loanid} after a lock timeout.");
            return;
        }

        try {
            $loan = $DB->get_record('schoollibrary_loan', ['id' => $loanid, 'status' => 'active']);
            if (!$loan || !get_config('mod_schoollibrary', 'enablenotifications')) {
                return;
            }

            $now = $clock->time();
            $notification = self::get_notification($loan, $now, schoollibrary_loan_due_boundary($now), self::get_reminder_days());
            if ($notification === null) {
                return;
            }
            [$provider, $field] = $notification;

            $transaction = $DB->start_delegated_transaction();
            try {
                // Substitute the free-text title last so its contents are preserved.
                $data = (object) [
                    'duedate' => schoollibrary_loan_calendar_day($loan->duedate),
                    'booktitle' => $loan->booktitle,
                ];
                if (loan_notification::send($provider, $loan->studentid, $data)) {
                    $DB->set_field('schoollibrary_loan', $field, $now, ['id' => $loanid]);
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
