<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Upgrade steps for the School Library activity.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Upgrade the database schema of the School Library activity.
 * @param int $oldversion Previously installed plugin version.
 * @return bool Whether the upgrade succeeded.
 */
function xmldb_schoollibrary_upgrade($oldversion): bool {
    global $DB;

    if ($oldversion < 2026120303) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('schoollibrary_loan');
        $field = new xmldb_field('remindersent', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'returnedby');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026120303, 'schoollibrary');
    }

    if ($oldversion < 2026120304) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('schoollibrary_loan');
        $field = new xmldb_field('overduesent', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'remindersent');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026120304, 'schoollibrary');
    }

    if ($oldversion < 2026120305) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('schoollibrary_loan');
        $field = new xmldb_field('issuedby', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'comment');
        $key = new xmldb_key('issuer', XMLDB_KEY_FOREIGN, ['issuedby'], 'user', ['id']);
        // XMLDB requires removal of the key's backing index before changing the field.
        if ($DB->get_columns('schoollibrary_loan')['issuedby']->not_null) {
            $dbman->drop_key($table, $key);
            $dbman->change_field_notnull($table, $field);
        }
        $dbman->add_key($table, $key);
        upgrade_mod_savepoint(true, 2026120305, 'schoollibrary');
    }

    return true;
}
