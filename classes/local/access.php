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
     * Learners the current user may see, when the quiz uses separate groups.
     *
     * @param \cm_info $cm The quiz.
     * @param \context_module $context Its context.
     * @return int[]|null Null when there is no restriction.
     */
    public static function allowed_userids(\cm_info $cm, \context_module $context): ?array {
        global $USER;
        if ((int) groups_get_activity_groupmode($cm) !== SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $context)) {
            return null;
        }
        $groups = groups_get_all_groups($cm->course, $USER->id, $cm->groupingid, 'g.id');
        if (!$groups) {
            return [0];
        }
        $members = groups_get_groups_members(array_keys($groups), 'u.id');
        return $members ? array_map('intval', array_keys($members)) : [0];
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
