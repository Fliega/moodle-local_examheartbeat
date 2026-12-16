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

namespace local_examheartbeat\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_examheartbeat\local\screenshots;

/**
 * Privacy API: what the plugin stores about people and how it is exported and erased.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\core_userlist_provider {
    /** @var string[][] Tables with a quiz id, and the columns that hold a user id. */
    private const SOURCES = [
        'local_examheartbeat_session' => ['userid'],
        'local_examheartbeat_event' => ['userid', 'actorid'],
        'local_examheartbeat_alert' => ['userid', 'ackby'],
        'local_examheartbeat_command' => ['userid', 'issuedby'],
        'local_examheartbeat_shot' => ['userid'],
        'local_examheartbeat_note' => ['userid', 'authorid'],
    ];

    /**
     * Describes the stored data.
     *
     * @param collection $items The collection.
     * @return collection
     */
    public static function get_metadata(collection $items): collection {
        $items->add_database_table('local_examheartbeat_session', [
            'userid' => 'privacy:metadata:session:userid',
            'lastip' => 'privacy:metadata:session:ip',
            'firstip' => 'privacy:metadata:session:ip',
            'useragent' => 'privacy:metadata:session:useragent',
            'battery' => 'privacy:metadata:session:device',
            'latency' => 'privacy:metadata:session:device',
            'tabswitches' => 'privacy:metadata:session:behaviour',
            'copies' => 'privacy:metadata:session:behaviour',
            'risk' => 'privacy:metadata:session:behaviour',
            'timestart' => 'privacy:metadata:session:time',
        ], 'privacy:metadata:session');
        $items->add_database_table('local_examheartbeat_event', [
            'userid' => 'privacy:metadata:event:userid',
            'actorid' => 'privacy:metadata:event:actorid',
            'type' => 'privacy:metadata:event:type',
            'ip' => 'privacy:metadata:session:ip',
            'timecreated' => 'privacy:metadata:session:time',
        ], 'privacy:metadata:event');
        $items->add_database_table('local_examheartbeat_rtc', [
            'sessionid' => 'privacy:metadata:rtc:sessionid',
            'viewerid' => 'privacy:metadata:rtc:viewerid',
            'offer' => 'privacy:metadata:rtc:offer',
            'answer' => 'privacy:metadata:rtc:offer',
        ], 'privacy:metadata:rtc');
        $items->add_database_table('local_examheartbeat_alert', [
            'userid' => 'privacy:metadata:alert:userid',
            'type' => 'privacy:metadata:alert:type',
            'ackby' => 'privacy:metadata:alert:ackby',
            'note' => 'privacy:metadata:alert:note',
        ], 'privacy:metadata:alert');
        $items->add_database_table('local_examheartbeat_command', [
            'userid' => 'privacy:metadata:command:userid',
            'issuedby' => 'privacy:metadata:command:issuedby',
            'payload' => 'privacy:metadata:command:payload',
        ], 'privacy:metadata:command');
        $items->add_database_table('local_examheartbeat_receipt', [
            'userid' => 'privacy:metadata:receipt:userid',
            'timedelivered' => 'privacy:metadata:receipt:time',
            'timeack' => 'privacy:metadata:receipt:time',
        ], 'privacy:metadata:receipt');
        $items->add_database_table('local_examheartbeat_shot', [
            'userid' => 'privacy:metadata:shot:userid',
            'reason' => 'privacy:metadata:shot:reason',
            'timecreated' => 'privacy:metadata:session:time',
        ], 'privacy:metadata:shot');
        $items->add_database_table('local_examheartbeat_note', [
            'userid' => 'privacy:metadata:note:userid',
            'authorid' => 'privacy:metadata:note:authorid',
            'summary' => 'privacy:metadata:note:text',
            'detail' => 'privacy:metadata:note:text',
            'resolution' => 'privacy:metadata:note:text',
            'location' => 'privacy:metadata:note:location',
        ], 'privacy:metadata:note');
        $items->add_database_table('local_examheartbeat_notelog', [
            'actorid' => 'privacy:metadata:notelog:actorid',
            'detail' => 'privacy:metadata:note:text',
        ], 'privacy:metadata:notelog');
        $items->add_database_table('local_examheartbeat_share', [
            'createdby' => 'privacy:metadata:share:createdby',
            'token' => 'privacy:metadata:share:token',
        ], 'privacy:metadata:share');
        $items->add_subsystem_link('core_files', [], 'privacy:metadata:files');
        $items->add_subsystem_link('core_message', [], 'privacy:metadata:messages');
        return $items;
    }

    /**
     * SQL that selects module contexts holding data about a user.
     *
     * @param string $where Condition on the source alias t.
     * @return string
     */
    private static function context_sql(string $where): string {
        $parts = [];
        foreach (self::SOURCES as $table => $columns) {
            foreach ($columns as $column) {
                $parts[] = "SELECT ctx.id
                              FROM {context} ctx
                              JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :cl
                              JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                              JOIN {{$table}} t ON t.quizid = cm.instance
                             WHERE t.{$column} = :{$where}";
            }
        }
        return implode(' UNION ', $parts);
    }

    /**
     * Contexts that hold data about a user.
     *
     * @param int $userid The user.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $sql = self::context_sql('userid');
        $list->add_from_sql($sql, ['cl' => CONTEXT_MODULE, 'userid' => $userid]);
        return $list;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist The list to fill.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        foreach (self::SOURCES as $table => $columns) {
            foreach ($columns as $column) {
                $userlist->add_from_sql(
                    $column,
                    "SELECT t.{$column} FROM {{$table}} t
                       JOIN {course_modules} cm ON cm.instance = t.quizid AND cm.id = :cmid
                       JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                      WHERE t.{$column} > 0",
                    ['cmid' => $context->instanceid]
                );
            }
        }
    }

    /**
     * Exports what the plugin knows about a user.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }
            $cm = get_coursemodule_from_id('quiz', $context->instanceid);
            if (!$cm) {
                continue;
            }
            $quizid = (int) $cm->instance;
            $data = [
                'sessions' => array_values($DB->get_records(
                    'local_examheartbeat_session',
                    ['quizid' => $quizid, 'userid' => $userid]
                )),
                'events' => array_values($DB->get_records('local_examheartbeat_event', ['quizid' => $quizid, 'userid' => $userid])),
                'alerts' => array_values($DB->get_records('local_examheartbeat_alert', ['quizid' => $quizid, 'userid' => $userid])),
                'notes' => array_values($DB->get_records('local_examheartbeat_note', ['quizid' => $quizid, 'userid' => $userid])),
                'notes_authored' => array_values($DB->get_records(
                    'local_examheartbeat_note',
                    ['quizid' => $quizid, 'authorid' => $userid]
                )),
                'screenshots' => array_values($DB->get_records(
                    'local_examheartbeat_shot',
                    ['quizid' => $quizid, 'userid' => $userid],
                    '',
                    'id, reason, filesize, width, height, timecreated'
                )),
            ];
            writer::with_context($context)->export_data([get_string('pluginname', 'local_examheartbeat')], (object) $data);
            writer::with_context($context)->export_area_files(
                [get_string('pluginname', 'local_examheartbeat')],
                'local_examheartbeat',
                screenshots::AREA,
                0
            );
        }
    }

    /**
     * Erases everything in a context.
     *
     * @param \context $context The context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if (!$context instanceof \context_module) {
            return;
        }
        $cm = get_coursemodule_from_id('quiz', $context->instanceid);
        if (!$cm) {
            return;
        }
        self::erase((int) $cm->instance, null);
    }

    /**
     * Erases a user's data in some contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_module && ($cm = get_coursemodule_from_id('quiz', $context->instanceid))) {
                self::erase((int) $cm->instance, [$userid]);
            }
        }
    }

    /**
     * Erases several users' data in a context.
     *
     * @param approved_userlist $userlist Approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_module && ($cm = get_coursemodule_from_id('quiz', $context->instanceid))) {
            self::erase((int) $cm->instance, $userlist->get_userids());
        }
    }

    /**
     * Removes data about learners, or about everyone, from a quiz.
     *
     * Records that staff wrote about a learner are deleted with the learner. What staff authored about others
     * is kept as the institution's own record of the sitting, with the learner link removed on erasure.
     *
     * @param int $quizid Quiz id.
     * @param int[]|null $userids Learners, null for everyone.
     */
    private static function erase(int $quizid, ?array $userids): void {
        global $DB;
        $where = 'quizid = :quizid';
        $params = ['quizid' => $quizid];
        if ($userids !== null) {
            if (!$userids) {
                return;
            }
            [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $learner = "$where AND userid $insql";
            $learnerparams = $params + $inparams;
        } else {
            $learner = $where;
            $learnerparams = $params;
        }
        $shots = $DB->get_records_select('local_examheartbeat_shot', $learner, $learnerparams, '', 'id, cmid');
        $fs = get_file_storage();
        foreach ($shots as $shot) {
            $context = \context_module::instance((int) $shot->cmid, IGNORE_MISSING);
            if ($context) {
                $fs->delete_area_files($context->id, 'local_examheartbeat', screenshots::AREA, $shot->id);
            }
        }
        // Live view frames, if any are left.
        foreach ($DB->get_records_select('local_examheartbeat_session', $learner, $learnerparams, '', 'id, cmid') as $session) {
            \local_examheartbeat\local\live::clear($session);
            \local_examheartbeat\local\live::rtc_stop($session);
        }
        $commands = $DB->get_fieldset_select('local_examheartbeat_command', 'id', $learner, $learnerparams);
        if ($commands) {
            [$cin, $cparams] = $DB->get_in_or_equal($commands, SQL_PARAMS_NAMED);
            $DB->delete_records_select('local_examheartbeat_receipt', "commandid $cin", $cparams);
        }
        if ($userids !== null) {
            [$uin, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $DB->delete_records_select('local_examheartbeat_receipt', "userid $uin", $uparams);
        }
        $noteids = $DB->get_fieldset_select('local_examheartbeat_note', 'id', $learner, $learnerparams);
        if ($noteids) {
            [$nin, $nparams] = $DB->get_in_or_equal($noteids, SQL_PARAMS_NAMED);
            $DB->delete_records_select('local_examheartbeat_notelog', "noteid $nin", $nparams);
        }
        foreach (['shot', 'command', 'note', 'alert', 'event', 'session'] as $table) {
            $DB->delete_records_select('local_examheartbeat_' . $table, $learner, $learnerparams);
        }
    }
}
