<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

defined('MOODLE_INTERNAL') || die();

/**
 * Upgrade hook for quizaccess_smuthexam.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_quizaccess_smuthexam_upgrade(int $oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026112501) {
        $table = new xmldb_table('quizaccess_smuthexam_log');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('eventtype', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
        $table->add_field('duration', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('platform', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('attempt_idx', XMLDB_INDEX_NOTUNIQUE, ['attemptid']);
        $table->add_index('quiz_user_idx', XMLDB_INDEX_NOTUNIQUE, ['quizid', 'userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $statetable = new xmldb_table('quizaccess_smuthexam_state');
        $statetable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $statetable->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $statetable->add_field('violationcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $statetable->add_field('locked', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $statetable->add_field('suspicious', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $statetable->add_field('lastheartbeat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $statetable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $statetable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $statetable->add_key('attemptid', XMLDB_KEY_UNIQUE, ['attemptid']);
        if (!$dbman->table_exists($statetable)) {
            $dbman->create_table($statetable);
        }

        upgrade_plugin_savepoint(true, 2026112501, 'quizaccess', 'smuthexam');
    }

    if ($oldversion < 2026112502) {
        $statetable = new xmldb_table('quizaccess_smuthexam_state');
        $fields = [
            new xmldb_field('deviceid', XMLDB_TYPE_CHAR, '128', null, null, null, null, 'suspicious'),
            new xmldb_field('platform', XMLDB_TYPE_CHAR, '16', null, null, null, null, 'deviceid'),
            new xmldb_field('appversion', XMLDB_TYPE_CHAR, '32', null, null, null, null, 'platform'),
            new xmldb_field('resetcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'appversion'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($statetable, $field)) {
                $dbman->add_field($statetable, $field);
            }
        }

        $devtable = new xmldb_table('quizaccess_smuthexam_devicelog');
        $devtable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $devtable->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $devtable->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $devtable->add_field('action', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
        $devtable->add_field('deviceid', XMLDB_TYPE_CHAR, '128', null, null, null, null);
        $devtable->add_field('platform', XMLDB_TYPE_CHAR, '16', null, null, null, null);
        $devtable->add_field('appversion', XMLDB_TYPE_CHAR, '32', null, null, null, null);
        $devtable->add_field('reason', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $devtable->add_field('actorid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $devtable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $devtable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $devtable->add_index('attempt_idx', XMLDB_INDEX_NOTUNIQUE, ['attemptid']);
        if (!$dbman->table_exists($devtable)) {
            $dbman->create_table($devtable);
        }

        upgrade_plugin_savepoint(true, 2026112502, 'quizaccess', 'smuthexam');
    }

    if ($oldversion < 2026112503) {
        $table = new xmldb_table('quizaccess_smuthexam');
        $quizkey = new xmldb_field('quizkey', XMLDB_TYPE_CHAR, '64', null, null, null, null, 'violationaction');
        if (!$dbman->field_exists($table, $quizkey)) {
            $dbman->add_field($table, $quizkey);
        }
        $exitpin = new xmldb_field('exitpinhash', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'quizkey');
        if (!$dbman->field_exists($table, $exitpin)) {
            $dbman->add_field($table, $exitpin);
        }

        $btable = new xmldb_table('quizaccess_smuthexam_broadcast');
        $btable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $btable->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $btable->add_field('message', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $btable->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $btable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $btable->add_field('timeexpire', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $btable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $btable->add_index('quiz_expire_idx', XMLDB_INDEX_NOTUNIQUE, ['quizid', 'timeexpire']);
        if (!$dbman->table_exists($btable)) {
            $dbman->create_table($btable);
        }

        upgrade_plugin_savepoint(true, 2026112503, 'quizaccess', 'smuthexam');
    }

    if ($oldversion < 2026112504) {
        $table = new xmldb_table('quizaccess_smuthexam');
        $allowedips = new xmldb_field('allowedips', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'exitpinhash');
        if (!$dbman->field_exists($table, $allowedips)) {
            $dbman->add_field($table, $allowedips);
        }
        upgrade_plugin_savepoint(true, 2026112504, 'quizaccess', 'smuthexam');
    }

    if ($oldversion < 2026120901) {
        $table = new xmldb_table('quizaccess_smuthexam');
        $mintime = new xmldb_field('mintime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'allowedips');
        if (!$dbman->field_exists($table, $mintime)) {
            $dbman->add_field($table, $mintime);
        }

        // Migrate any existing settings from standalone quizaccess_smuthmintime if installed.
        $oldtable = new xmldb_table('quizaccess_smuthmintime');
        if ($dbman->table_exists($oldtable)) {
            $oldrecs = $DB->get_records('quizaccess_smuthmintime');
            foreach ($oldrecs as $old) {
                if ((int)$old->mintime <= 0) {
                    continue;
                }
                $existing = $DB->get_record('quizaccess_smuthexam', ['quizid' => $old->quizid]);
                if ($existing) {
                    if (empty($existing->mintime)) {
                        $existing->mintime = (int)$old->mintime;
                        $DB->update_record('quizaccess_smuthexam', $existing);
                    }
                } else {
                    $DB->insert_record('quizaccess_smuthexam', (object)[
                        'quizid'          => $old->quizid,
                        'requireapp'      => 0,
                        'maxviolations'   => 0,
                        'violationaction' => 'warn',
                        'mintime'         => (int)$old->mintime,
                    ]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026120901, 'quizaccess', 'smuthexam');
    }

    return true;
}
