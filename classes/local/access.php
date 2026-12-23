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

namespace local_examheartbeat\local;

use core_external\external_api;

/**
 * Loading a quiz and checking what the current user may do with it.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /**
     * Loads a quiz by course module id and checks a capability.
     *
     * @param int $cmid Course module id.
     * @param string $capability Capability required in the quiz context.
     * @return array course, cm, quiz and context.
     */
    public static function load(int $cmid, string $capability): array {
        global $DB;
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
        $context = \context_module::instance($cm->id);
        external_api::validate_context($context);
        require_capability($capability, $context);
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
        return [$course, $cm, $quiz, $context];
    }

    /**
     * Whether separate groups limit which learners a user may see.
     *
     * @param \cm_info|\stdClass $cm The quiz.
     * @param \context_module $context Its context.
     * @param int|null $userid The user, null for the current one.
     * @return bool
     */
    public static function is_restricted($cm, \context_module $context, ?int $userid = null): bool {
        return (int) groups_get_activity_groupmode($cm) === SEPARATEGROUPS
            && !has_capability('moodle/site:accessallgroups', $context, $userid);
    }

    /**
     * Learners a user may see, when the quiz uses separate groups.
     *
     * @param \cm_info|\stdClass $cm The quiz.
     * @param \context_module $context Its context.
     * @param int|null $userid The user, null for the current one.
     * @return int[]|null Null when there is no restriction. A list with only 0 when the user may see nobody.
     */
    public static function allowed_userids($cm, \context_module $context, ?int $userid = null): ?array {
        global $DB, $USER;
        if (!self::is_restricted($cm, $context, $userid)) {
            return null;
        }
        // The group functions of Moodle apply the visibility of groups for the current user, who may be somebody else here.
        $params = ['courseid' => $cm->course, 'userid' => $userid ?? $USER->id];
        $grouping = '';
        if ($cm->groupingid) {
            $grouping = 'JOIN {groupings_groups} gg ON gg.groupid = g.id AND gg.groupingid = :groupingid';
            $params['groupingid'] = $cm->groupingid;
        }
        $visible = '';
        if (!has_capability('moodle/course:viewhiddengroups', \context_course::instance($cm->course), $userid)) {
            $visible = 'AND g.visibility <= :visibility';
            $params['visibility'] = GROUPS_VISIBILITY_MEMBERS;
        }
        $members = $DB->get_fieldset_sql(
            "SELECT DISTINCT gm.userid
               FROM {groups} g
               JOIN {groups_members} mine ON mine.groupid = g.id AND mine.userid = :userid
               JOIN {groups_members} gm ON gm.groupid = g.id
               $grouping
              WHERE g.courseid = :courseid $visible",
            $params
        );
        return $members ? array_map('intval', $members) : [0];
    }

    /**
     * Checks that a record about a learner may be seen or changed.
     *
     * @param int $userid The learner the record is about, 0 for the whole exam.
     * @param int[]|null $allowed Result of allowed_userids().
     */
    public static function require_visible(int $userid, ?array $allowed): void {
        if ($userid && $allowed !== null && !in_array($userid, $allowed, true)) {
            throw new \moodle_exception('nosuchsession', 'local_examheartbeat');
        }
    }

    /**
     * Checks that the current user may open the list of learners, which shows grades, risk and screenshot counts.
     *
     * @param \context_module $context The quiz context.
     */
    public static function require_learner_list(\context_module $context): void {
        require_capability('local/examheartbeat:view', $context);
        if (!has_capability('local/examheartbeat:viewscreens', $context)) {
            require_capability('local/examheartbeat:report', $context);
        }
    }

    /**
     * SQL fragment limiting a user id column to the allowed learners.
     *
     * @param int[]|null $allowed Result of allowed_userids().
     * @param string $column Column holding the user id.
     * @return array SQL fragment and its parameters.
     */
    public static function restrict_sql(?array $allowed, string $column): array {
        global $DB;
        if ($allowed === null) {
            return ['', []];
        }
        [$insql, $params] = $DB->get_in_or_equal($allowed, SQL_PARAMS_NAMED, 'alw');
        return [" AND $column $insql", $params];
    }

    /**
     * Checks that a learner has a monitored attempt in a quiz and may be targeted.
     *
     * @param int $quizid Quiz id.
     * @param int $userid Learner id.
     * @param int[]|null $allowed Result of allowed_userids().
     * @return \stdClass The learner's latest session.
     */
    public static function require_session(int $quizid, int $userid, ?array $allowed): \stdClass {
        $session = sessions::latest_for_user($quizid, $userid);
        if (!$session || ($allowed !== null && !in_array($userid, $allowed, true))) {
            throw new \moodle_exception('nosuchsession', 'local_examheartbeat');
        }
        return $session;
    }

    /**
     * Display names for a set of users.
     *
     * @param int[] $ids User ids.
     * @return string[] Full name keyed by user id.
     */
    public static function names(array $ids): array {
        global $DB;
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $users = $DB->get_records_list(
            'user',
            'id',
            $ids,
            '',
            'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename'
        );
        $names = [];
        foreach ($users as $user) {
            $names[(int) $user->id] = fullname($user);
        }
        return $names;
    }
}
