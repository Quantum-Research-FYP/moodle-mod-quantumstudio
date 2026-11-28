<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_quantumstudio_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026112401) {
        $table = new xmldb_table('quantumstudio');
        $fields = [
            new xmldb_field('mode', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'studio', 'height'),
            new xmldb_field('teacheranswer', XMLDB_TYPE_TEXT, null, null, null, null, null, 'mode'),
            new xmldb_field('duedate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'teacheranswer'),
            new xmldb_field('grade', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '100', 'duedate'),
            new xmldb_field('gradingmethod', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'exact', 'grade'),
            new xmldb_field('shots', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '4096', 'gradingmethod'),
            new xmldb_field('tolerance', XMLDB_TYPE_NUMBER, '5,2', null, XMLDB_NOTNULL, null, '0.95', 'shots'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        $table = new xmldb_table('quantumstudio_submissions');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('quantumstudioid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('circuitjson', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'submitted');
            $table->add_field('attempt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('rawgrade', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null);
            $table->add_field('feedback', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('quantumstudioid', XMLDB_KEY_FOREIGN, ['quantumstudioid'], 'quantumstudio', ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            $table->add_index('activity_user', XMLDB_INDEX_UNIQUE, ['quantumstudioid', 'userid']);
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2026112401, 'quantumstudio');
    }

    if ($oldversion < 2026112402) {
        $table = new xmldb_table('quantumstudio');
        $fields = [
            new xmldb_field('gradingmethod', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'exact'),
            new xmldb_field('shots', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '4096'),
            new xmldb_field('tolerance', XMLDB_TYPE_NUMBER, '5,2', null, XMLDB_NOTNULL, null, '0.95'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_mod_savepoint(true, 2026112402, 'quantumstudio');
    }

    if ($oldversion < 2026112411) {
        $DB->set_field('quantumstudio', 'gradingmethod', 'exact', [
            'mode' => 'assignment',
            'gradingmethod' => 'probability',
        ]);
        upgrade_mod_savepoint(true, 2026112411, 'quantumstudio');
    }

    if ($oldversion < 2026112801) {
        $table = new xmldb_table('quantumstudio');
        $field = new xmldb_field('timelimit', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'duedate');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $subtable = new xmldb_table('quantumstudio_submissions');
        $subfields = [
            new xmldb_field('timestart', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'attempt'),
            new xmldb_field('timefinish', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timestart'),
        ];
        foreach ($subfields as $subfield) {
            if (!$dbman->field_exists($subtable, $subfield)) {
                $dbman->add_field($subtable, $subfield);
            }
        }

        upgrade_mod_savepoint(true, 2026112801, 'quantumstudio');
    }

    if ($oldversion < 2026112802) {
        $table = new xmldb_table('quantumstudio');
        $fields = [
            new xmldb_field('checklimit', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timelimit'),
            new xmldb_field('checkpenalty', XMLDB_TYPE_NUMBER, '5,2', null, XMLDB_NOTNULL, null, '0.00', 'checklimit'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        $subtable = new xmldb_table('quantumstudio_submissions');
        $subfield = new xmldb_field('checkcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timefinish');
        if (!$dbman->field_exists($subtable, $subfield)) {
            $dbman->add_field($subtable, $subfield);
        }

        upgrade_mod_savepoint(true, 2026112802, 'quantumstudio');
    }
    return true;
}
