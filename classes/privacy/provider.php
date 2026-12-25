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
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[][] Tables with a quiz id, and the columns that hold a user id. */
    private const SOURCES = [
        'local_examheartbeat_session' => ['userid'],
        'local_examheartbeat_event' => ['userid', 'actorid'],
        'local_examheartbeat_alert' => ['userid', 'ackby'],
        'local_examheartbeat_command' => ['userid', 'issuedby'],
        'local_examheartbeat_shot' => ['userid'],
        'local_examheartbeat_note' => ['userid', 'authorid'],
        'local_examheartbeat_share' => ['createdby'],
    ];

    /** @var string[][] Tables that belong to a row of a table with a quiz id: their user column, the link and that table. */
    private const DETAILS = [
        'local_examheartbeat_receipt' => ['userid', 'commandid', 'local_examheartbeat_command'],
        'local_examheartbeat_notelog' => ['actorid', 'noteid', 'local_examheartbeat_note'],
        'local_examheartbeat_rtc' => ['viewerid', 'sessionid', 'local_examheartbeat_session'],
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
        $items->add_external_location_link('iceservers', [
            'ipaddress' => 'privacy:metadata:iceservers:ipaddress',
            'video' => 'privacy:metadata:iceservers:video',
        ], 'privacy:metadata:iceservers');
        $items->add_subsystem_link('core_files', [], 'privacy:metadata:files');
        $items->add_subsystem_link('core_message', [], 'privacy:metadata:messages');
        return $items;
    }

    /**
     * Every place that holds a user id: the column with its table joined to the quiz id.
     *
     * @return array[] User column and FROM clause; the alias t has the user column, q the quiz id.
     */
    private static function sources(): array {
        $sources = [];
        foreach (self::SOURCES as $table => $columns) {
            foreach ($columns as $column) {
                $sources[] = [$column, "{{$table}} t JOIN {{$table}} q ON q.id = t.id"];
            }
        }
        foreach (self::DETAILS as $table => [$column, $link, $parent]) {
            $sources[] = [$column, "{{$table}} t JOIN {{$parent}} q ON q.id = t.$link"];
        }
        return $sources;
    }

    /**
     * Contexts that hold data about a user.
     *
     * @param int $userid The user.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (self::sources() as [$column, $from]) {
            $list->add_from_sql(
                "SELECT ctx.id
                   FROM $from
                   JOIN {course_modules} cm ON cm.instance = q.quizid
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                   JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :level
                  WHERE t.$column = :userid",
                ['level' => CONTEXT_MODULE, 'userid' => $userid]
            );
        }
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
        foreach (self::sources() as [$column, $from]) {
            $userlist->add_from_sql(
                $column,
                "SELECT t.$column
                   FROM $from
                   JOIN {course_modules} cm ON cm.instance = q.quizid AND cm.id = :cmid
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                  WHERE t.$column > 0",
                ['cmid' => $context->instanceid]
            );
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
                'messages' => array_values($DB->get_records_sql(
                    "SELECT c.id, c.type, c.payload, c.timecreated, r.timedelivered, r.timeack
                       FROM {local_examheartbeat_command} c
                  LEFT JOIN {local_examheartbeat_receipt} r ON r.commandid = c.id AND r.userid = :receiver
                      WHERE c.quizid = :quizid AND (c.userid = :userid OR r.id IS NOT NULL)
                   ORDER BY c.id",
                    ['receiver' => $userid, 'quizid' => $quizid, 'userid' => $userid]
                )),
                'messages_sent' => array_values($DB->get_records(
                    'local_examheartbeat_command',
                    ['quizid' => $quizid, 'issuedby' => $userid],
                    'id',
                    'id, type, payload, timecreated'
                )),
                'actions' => array_values($DB->get_records(
                    'local_examheartbeat_event',
                    ['quizid' => $quizid, 'actorid' => $userid],
                    'id',
                    'id, type, detail, timecreated'
                )),
                'alerts_handled' => array_values($DB->get_records(
                    'local_examheartbeat_alert',
                    ['quizid' => $quizid, 'ackby' => $userid],
                    'id',
                    'id, type, note, timecreated'
                )),
                'note_changes' => array_values($DB->get_records_sql(
                    "SELECT l.id, l.action, l.detail, l.timecreated
                       FROM {local_examheartbeat_notelog} l
                       JOIN {local_examheartbeat_note} n ON n.id = l.noteid
                      WHERE n.quizid = :quizid AND l.actorid = :userid
                   ORDER BY l.id",
                    ['quizid' => $quizid, 'userid' => $userid]
                )),
                'share_links' => array_values($DB->get_records(
                    'local_examheartbeat_share',
                    ['quizid' => $quizid, 'createdby' => $userid],
                    'id',
                    'id, anonymise, expires, revoked, views, timecreated'
                )),
            ];
            writer::with_context($context)->export_data([get_string('pluginname', 'local_examheartbeat')], (object) $data);
            foreach ($data['screenshots'] as $shot) {
                writer::with_context($context)->export_area_files(
                    [get_string('pluginname', 'local_examheartbeat')],
                    'local_examheartbeat',
                    screenshots::AREA,
                    $shot->id
                );
            }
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
     * Records that staff wrote about a learner are deleted with the learner. What staff did or wrote about others
     * is kept as the institution's own record of the sitting, without the staff member's id. Their share links stop working.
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
        foreach (self::DETAILS as $table => [, $link, $parent]) {
            $DB->delete_records_select($table, "$link IN (SELECT id FROM {{$parent}} WHERE $learner)", $learnerparams);
        }
        foreach (['shot', 'command', 'note', 'alert', 'event', 'session'] as $table) {
            $DB->delete_records_select('local_examheartbeat_' . $table, $learner, $learnerparams);
        }
        if ($userids === null) {
            $DB->delete_records('local_examheartbeat_share', $params);
            return;
        }
        // Receipts of messages to everyone.
        $DB->delete_records_select(
            'local_examheartbeat_receipt',
            "userid $insql AND commandid IN (SELECT id FROM {local_examheartbeat_command} WHERE $where)",
            $learnerparams
        );
        // What these people did as staff.
        foreach (self::SOURCES as $table => $columns) {
            foreach (array_diff($columns, ['userid']) as $column) {
                $DB->set_field_select($table, $column, 0, "$where AND $column $insql", $learnerparams);
            }
        }
        foreach (['notelog', 'rtc'] as $name) {
            [$column, $link, $parent] = self::DETAILS['local_examheartbeat_' . $name];
            $DB->set_field_select(
                'local_examheartbeat_' . $name,
                $column,
                0,
                "$column $insql AND $link IN (SELECT id FROM {{$parent}} WHERE $where)",
                $learnerparams
            );
        }
    }
}
