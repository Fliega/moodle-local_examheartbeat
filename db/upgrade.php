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

/**
 * Message providers for the Exam Heartbeat plugin.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrades the plugin.
 *
 * @param int $oldversion The version being upgraded from.
 * @return bool
 */
function xmldb_local_examheartbeat_upgrade(int $oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026121002) {
        $table = new xmldb_table('local_examheartbeat_config');
        $field = new xmldb_field('endednotified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'lastpoll');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026121002, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121003) {
        // Message providers use MESSAGE_DEFAULT_ENABLED, and the char columns lost their empty string defaults.
        upgrade_plugin_savepoint(true, 2026121003, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121004) {
        // The dashboard and the learner script now read their settings from data attributes.
        upgrade_plugin_savepoint(true, 2026121004, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121005) {
        // New appearance window: themes and accent colours are stored in the browser, nothing to migrate.
        upgrade_plugin_savepoint(true, 2026121005, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121006) {
        // Wider learner drawer, tabs wrap instead of scrolling.
        upgrade_plugin_savepoint(true, 2026121006, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121007) {
        // Screenshots were kept for 7 days by default, too short for appeals. Sites still on that default move to 90.
        if ((string) get_config('local_examheartbeat', 'shotretention') === '7') {
            set_config('shotretention', 90, 'local_examheartbeat');
        }
        upgrade_plugin_savepoint(true, 2026121007, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121008) {
        // Site settings are added only once to the admin tree. Nothing to migrate.
        upgrade_plugin_savepoint(true, 2026121008, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121009) {
        // Screenshot intervals under five seconds become five; the server never kept more than one every five seconds.
        foreach ($DB->get_records_select('local_examheartbeat_config', 'config IS NOT NULL', null, '', 'id, config') as $row) {
            $cfg = json_decode((string) $row->config, true);
            if (is_array($cfg) && !empty($cfg['shotinterval']) && (int) $cfg['shotinterval'] < 5) {
                $cfg['shotinterval'] = 5;
                $DB->set_field('local_examheartbeat_config', 'config', json_encode($cfg), ['id' => $row->id]);
            }
        }
        $def = get_config('local_examheartbeat', 'def_shotinterval');
        if ($def !== false && $def !== '' && (int) $def > 0 && (int) $def < 5) {
            set_config('def_shotinterval', 5, 'local_examheartbeat');
        }
        upgrade_plugin_savepoint(true, 2026121009, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121010) {
        // Live view: when a proctor last asked for a learner's live screen.
        $table = new xmldb_table('local_examheartbeat_session');
        $field = new xmldb_field('livewatch', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'risk');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026121010, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121011) {
        // The learner drawer is sized to the window. Styles only, nothing to migrate.
        upgrade_plugin_savepoint(true, 2026121011, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121012) {
        // Learner messages in the Day colours and code style updates. Nothing to migrate.
        upgrade_plugin_savepoint(true, 2026121012, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121013) {
        // One tile per learner on the dashboard. Nothing to migrate.
        upgrade_plugin_savepoint(true, 2026121013, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121014) {
        // Proctors can ask one learner to share their screen.
        $table = new xmldb_table('local_examheartbeat_session');
        $field = new xmldb_field('screenrequest', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'livewatch');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026121014, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121015) {
        // Live video of a shared screen: connection details per watched attempt.
        $table = new xmldb_table('local_examheartbeat_rtc');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('sessionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('viewerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('gen', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('offer', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('answer', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('session', XMLDB_KEY_FOREIGN_UNIQUE, ['sessionid'], 'local_examheartbeat_session', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026121015, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026121016) {
        // Quizzes kept a full copy of every setting, so later site defaults never reached them. Keep only the teacher's
        // settings per quiz; frequencies and thresholds come from the site again.
        $teacher = ['enabled', 'screenmode', 'screenshots', 'liveview', 'cameramode', 'ipmode', 'sebcheck', 'notifyteachers'];
        $rows = $DB->get_recordset_select('local_examheartbeat_config', 'config IS NOT NULL', null, '', 'id, config');
        foreach ($rows as $row) {
            $cfg = json_decode((string) $row->config, true);
            if (is_array($cfg)) {
                $DB->set_field(
                    'local_examheartbeat_config',
                    'config',
                    json_encode(array_intersect_key($cfg, array_flip($teacher))),
                    ['id' => $row->id]
                );
            }
        }
        $rows->close();
        upgrade_plugin_savepoint(true, 2026121016, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026122300) {
        // Share links: only a hash of the token is stored, and every link has an end. Links already sent keep working.
        $links = $DB->get_recordset('local_examheartbeat_share', null, '', 'id, token, expires');
        $latest = time() + 90 * DAYSECS;
        foreach ($links as $link) {
            if (preg_match('/^[a-f0-9]{48}$/', $link->token)) {
                $link->token = hash('sha256', $link->token);
            }
            if (!$link->expires || $link->expires > $latest) {
                $link->expires = $latest;
            }
            $DB->update_record('local_examheartbeat_share', $link);
        }
        $links->close();

        // Releasing a block has its own command now. Until here an unlock did it, so all of them count as one.
        $DB->set_field('local_examheartbeat_command', 'type', 'unblock', ['type' => 'unlock']);

        // What was left behind by quizzes deleted earlier.
        foreach (['config', 'session', 'event', 'alert', 'command', 'shot', 'stat', 'note', 'share'] as $name) {
            $DB->delete_records_select('local_examheartbeat_' . $name, 'quizid NOT IN (SELECT id FROM {quiz})');
        }
        foreach (['receipt' => 'command', 'notelog' => 'note', 'rtc' => 'session'] as $name => $parent) {
            $DB->delete_records_select(
                'local_examheartbeat_' . $name,
                "{$parent}id NOT IN (SELECT id FROM {local_examheartbeat_$parent})"
            );
        }
        upgrade_plugin_savepoint(true, 2026122300, 'local', 'examheartbeat');
    }

    if ($oldversion < 2026122500) {
        // The incident log gets a period of its own. A site that chose another period than the default keeps its choice.
        $days = get_config('local_examheartbeat', 'dataretention');
        if ($days !== false && (int) $days !== 365 && get_config('local_examheartbeat', 'noteretention') === false) {
            set_config('noteretention', (int) $days, 'local_examheartbeat');
        }
        upgrade_plugin_savepoint(true, 2026122500, 'local', 'examheartbeat');
    }

    return true;
}
