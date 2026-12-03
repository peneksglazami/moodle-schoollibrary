<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace mod_schoollibrary\privacy;

use context;
use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\provider as metadata_provider;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\helper;
use core_privacy\local\request\plugin\provider as plugin_provider;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use stdClass;
use Throwable;

/**
 * Privacy API provider for the School Library activity.
 *
 * @package    mod_schoollibrary
 * @category   privacy
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements metadata_provider, plugin_provider, core_userlist_provider {
    /** @var array<string, string> Loan fields that identify participants and their export role string keys. */
    private const PARTICIPANT_ROLES = [
        'studentid' => 'privacy:export:role:student',
        'issuedby' => 'privacy:export:role:issuer',
        'returnedby' => 'privacy:export:role:receiver',
    ];

    /** @var string SQL condition for the three roles a user may have in a loan. */
    private const USER_LOAN_SELECT = '(studentid = :studentid OR issuedby = :issuedby OR returnedby = :returnedby)';

    /**
     * Describe the loan data and Moodle notifications.
     *
     * @param collection $collection Metadata for this component.
     * @return collection Updated metadata.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('schoollibrary_loan', [
            'schoollibraryid' => 'privacy:metadata:schoollibrary_loan:schoollibraryid',
            'groupid' => 'privacy:metadata:schoollibrary_loan:groupid',
            'studentid' => 'privacy:metadata:schoollibrary_loan:studentid',
            'booktitle' => 'privacy:metadata:schoollibrary_loan:booktitle',
            'issuedate' => 'privacy:metadata:schoollibrary_loan:issuedate',
            'duedate' => 'privacy:metadata:schoollibrary_loan:duedate',
            'returndate' => 'privacy:metadata:schoollibrary_loan:returndate',
            'status' => 'privacy:metadata:schoollibrary_loan:status',
            'comment' => 'privacy:metadata:schoollibrary_loan:comment',
            'issuedby' => 'privacy:metadata:schoollibrary_loan:issuedby',
            'returnedby' => 'privacy:metadata:schoollibrary_loan:returnedby',
            'remindersent' => 'privacy:metadata:schoollibrary_loan:remindersent',
            'overduesent' => 'privacy:metadata:schoollibrary_loan:overduesent',
        ], 'privacy:metadata:schoollibrary_loan');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');

        return $collection;
    }

    /**
     * Find activity contexts where a user participated in a loan.
     *
     * @param int $userid ID of the user to find.
     * @return contextlist Contexts containing the user's loan data.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $select = self::USER_LOAN_SELECT;
        $sql = "SELECT DISTINCT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid
                  JOIN {modules} m ON m.id = cm.module
                  JOIN {schoollibrary_loan} l ON l.schoollibraryid = cm.instance
                 WHERE ctx.contextlevel = :contextlevel
                   AND m.name = :modname
                   AND {$select}";
        $params = ['contextlevel' => CONTEXT_MODULE, 'modname' => 'schoollibrary']
            + array_fill_keys(array_keys(self::PARTICIPANT_ROLES), $userid);

        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, $params);
        return $contextlist;
    }

    /**
     * Identify the students and staff with loan data in an activity.
     *
     * @param userlist $userlist Users in the requested context.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $instanceid = self::get_instance_id($userlist->get_context());
        if ($instanceid === null) {
            return;
        }

        $sql = "SELECT studentid AS userid FROM {schoollibrary_loan} WHERE schoollibraryid = :studentinstance
                 UNION ALL
                SELECT issuedby FROM {schoollibrary_loan} WHERE schoollibraryid = :issuerinstance
                 UNION ALL
                SELECT returnedby FROM {schoollibrary_loan} WHERE schoollibraryid = :receiverinstance";
        $userlist->add_from_sql('userid', $sql, [
            'studentinstance' => $instanceid,
            'issuerinstance' => $instanceid,
            'receiverinstance' => $instanceid,
        ]);
    }

    /**
     * Export loans involving the requesting user in the approved activities.
     *
     * @param approved_contextlist $contextlist Approved contexts and the export subject.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/mod/schoollibrary/locallib.php');

        $user = $contextlist->get_user();
        $userid = (int)$user->id;
        $subcontext = [get_string('privacy:export:loans', 'mod_schoollibrary')];
        $select = 'schoollibraryid = :instanceid AND ' . self::USER_LOAN_SELECT;
        $userparams = array_fill_keys(array_keys(self::PARTICIPANT_ROLES), $userid);

        foreach ($contextlist->get_contexts() as $context) {
            $instanceid = self::get_instance_id($context);
            if ($instanceid === null) {
                continue;
            }

            $contextdata = helper::get_context_data($context, $user);
            writer::with_context($context)->export_data([], $contextdata);
            helper::export_context_files($context, $user);

            $loans = [];
            $params = ['instanceid' => $instanceid] + $userparams;
            $recordset = $DB->get_recordset_select('schoollibrary_loan', $select, $params, 'id');
            try {
                foreach ($recordset as $loan) {
                    $loans[] = self::get_export_data($loan, $userid);
                }
            } finally {
                $recordset->close();
            }

            if ($loans) {
                writer::with_context($context)->export_data($subcontext, (object)['loans' => $loans]);
            }
        }
    }

    /**
     * Remove every loan in the specified activity.
     *
     * @param context $context Context selected for deletion.
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;

        $instanceid = self::get_instance_id($context);
        if ($instanceid !== null) {
            $DB->delete_records('schoollibrary_loan', ['schoollibraryid' => $instanceid]);
        }
    }

    /**
     * Remove a user's loan data from the approved activities.
     *
     * @param approved_contextlist $contextlist Approved contexts and the deletion subject.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_user_data_in_context($context, [$userid]);
        }
    }

    /**
     * Remove the approved users' loan data from one activity.
     *
     * @param approved_userlist $userlist Approved users and their context.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::delete_user_data_in_context($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Find the library instance for a module context belonging to this plugin.
     *
     * @param context $context Context supplied by the Privacy API.
     * @return int|null School Library instance ID, if applicable.
     */
    private static function get_instance_id(context $context): ?int {
        if (!$context instanceof context_module) {
            return null;
        }

        $cm = get_coursemodule_from_id('schoollibrary', $context->instanceid);
        return $cm ? (int)$cm->instance : null;
    }

    /**
     * Prepare a loan export with just the requesting user's roles.
     *
     * @param stdClass $loan Loan record.
     * @param int $userid ID of the export subject.
     * @return array Exported fields for the loan.
     */
    private static function get_export_data(stdClass $loan, int $userid): array {
        $roles = [];
        foreach (self::PARTICIPANT_ROLES as $field => $rolekey) {
            if ($loan->{$field} !== null && (int)$loan->{$field} === $userid) {
                $roles[] = get_string($rolekey, 'mod_schoollibrary');
            }
        }

        // The Moodle archive viewer inserts these text values into HTML.
        $data = [
            'id' => (int)$loan->id,
            'booktitle' => htmlspecialchars($loan->booktitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'issuedate' => schoollibrary_loan_calendar_day($loan->issuedate),
            'duedate' => schoollibrary_loan_calendar_day($loan->duedate),
            'returndate' => $loan->returndate === null ? null : schoollibrary_loan_calendar_day($loan->returndate),
            'status' => schoollibrary_loan_status_label($loan->status),
            'roles' => $roles,
        ];

        if ((int)$loan->studentid === $userid) {
            $data['groupid'] = (int)$loan->groupid;
            $data['comment'] = $loan->comment === null
                ? null
                : htmlspecialchars($loan->comment, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $data['remindersent'] = $loan->remindersent === null ? null : transform::datetime($loan->remindersent);
            $data['overduesent'] = $loan->overduesent === null ? null : transform::datetime($loan->overduesent);
        }

        return $data;
    }

    /**
     * Delete selected students' loans and remove selected staff members' attribution.
     *
     * @param context $context Context selected for deletion.
     * @param int[] $userids IDs of the deletion subjects.
     */
    private static function delete_user_data_in_context(context $context, array $userids): void {
        global $DB;

        $instanceid = self::get_instance_id($context);
        if ($instanceid === null || !$userids) {
            return;
        }

        [$insql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'userid');
        $params = ['instanceid' => $instanceid] + $userparams;
        $select = 'schoollibraryid = :instanceid';

        $transaction = $DB->start_delegated_transaction();
        try {
            $DB->delete_records_select('schoollibrary_loan', "{$select} AND studentid {$insql}", $params);
            $DB->set_field_select('schoollibrary_loan', 'issuedby', null, "{$select} AND issuedby {$insql}", $params);
            $DB->set_field_select('schoollibrary_loan', 'returnedby', null, "{$select} AND returnedby {$insql}", $params);
        } catch (Throwable $exception) {
            $transaction->rollback($exception);
        }
        $transaction->allow_commit();
    }
}
