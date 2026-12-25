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

/**
 * Proctor actions that change a learner's quiz conditions: extra time, forced submission and roles.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overrides {
    /**
     * Loads the attempt behind a session and makes sure it is still running.
     *
     * @param \stdClass $session Session.
     * @return \stdClass quiz_attempts row.
     */
    private static function open_attempt(\stdClass $session): \stdClass {
        global $DB;
        $attempt = $DB->get_record('quiz_attempts', ['id' => $session->attemptid], '*', MUST_EXIST);
        if ($attempt->state !== 'inprogress') {
            throw new \moodle_exception('attemptnotrunning', 'local_examheartbeat');
        }
        return $attempt;
    }

    /**
     * The limits of every learner who has an override of their own or through a group, as the quiz applies them.
     *
     * @param \stdClass $quiz Quiz record.
     * @return int[][] timelimit and timeclose, keyed by user id. Learners without an override are left out.
     */
    public static function limits(\stdClass $quiz): array {
        global $DB;
        $own = [];
        $groups = [];
        foreach ($DB->get_records('quiz_overrides', ['quiz' => $quiz->id]) as $override) {
            if ($override->userid) {
                $own[(int) $override->userid] = $override;
            } else if ($override->groupid) {
                $groups[(int) $override->groupid] = $override;
            }
        }
        $values = [];
        if ($groups) {
            $members = $DB->get_records_list('groups_members', 'groupid', array_keys($groups), '', 'id, groupid, userid');
            foreach ($members as $member) {
                foreach (['timelimit', 'timeclose'] as $field) {
                    $values[(int) $member->userid][$field][] = $groups[(int) $member->groupid]->$field;
                }
            }
        }
        $limits = [];
        foreach (array_unique(array_merge(array_keys($own), array_keys($values))) as $userid) {
            foreach (['timelimit', 'timeclose'] as $field) {
                $value = $own[$userid]->$field ?? null;
                if ($value === null) {
                    // Of several groups the most generous value counts, and 0 means no limit.
                    $candidates = array_filter($values[$userid][$field] ?? [], static fn($v) => $v !== null);
                    if ($candidates) {
                        $value = in_array(0, array_map('intval', $candidates), true) ? 0 : max($candidates);
                    }
                }
                $limits[$userid][$field] = (int) ($value ?? $quiz->$field);
            }
        }
        return $limits;
    }

    /**
     * Gives a learner more time by overriding the quiz limits for them.
     *
     * @param \stdClass $quiz Quiz record.
     * @param \cm_info|\stdClass $cm Course module.
     * @param \stdClass $session The learner's session.
     * @param int $seconds Extra seconds, at most one day.
     * @param int $by The proctor.
     * @param int|null $now Current time.
     */
    public static function extend_time(
        \stdClass $quiz,
        $cm,
        \stdClass $session,
        int $seconds,
        int $by,
        ?int $now = null
    ): void {
        global $DB;
        $now = $now ?? time();
        $seconds = logic::clamp($seconds, 60, 86400);
        self::open_attempt($session);
        $existing = $DB->get_record('quiz_overrides', ['quiz' => $quiz->id, 'userid' => $session->userid]);
        // The override of the learner replaces those of their groups, so the extra time counts from what they have now.
        $limits = self::limits($quiz)[(int) $session->userid] ?? null;
        $timelimit = $limits['timelimit'] ?? (int) $quiz->timelimit;
        $timeclose = $limits['timeclose'] ?? (int) $quiz->timeclose;
        $data = ['userid' => (int) $session->userid];
        if ($timelimit > 0) {
            $data['timelimit'] = $timelimit + $seconds;
        }
        if ($timeclose > 0) {
            $data['timeclose'] = $timeclose + $seconds;
        }
        if (count($data) === 1) {
            throw new \moodle_exception('nolimittoextend', 'local_examheartbeat');
        }
        self::save_override($quiz, $cm, $existing ? (int) $existing->id : 0, $data);
        events::log(
            (int) $quiz->id,
            (int) $session->id,
            (int) $session->userid,
            'timer_extended',
            logic::SEV_INFO,
            (string) $seconds,
            '',
            $by,
            $now
        );
    }

    /**
     * Writes a user override, through the quiz override manager when this Moodle has one.
     *
     * @param \stdClass $quiz Quiz record.
     * @param \cm_info|\stdClass $cm Course module.
     * @param int $existingid Id of the override to update, 0 to create.
     * @param array $data Override values including userid.
     */
    private static function save_override(\stdClass $quiz, $cm, int $existingid, array $data): void {
        global $DB;
        $context = \context_module::instance($cm->id);
        if (class_exists('\mod_quiz\local\override_manager')) {
            // The manager compares the quiz with its context.
            $quiz = clone $quiz;
            $quiz->cmid = (int) $cm->id;
            $manager = new \mod_quiz\local\override_manager($quiz, $context);
            if ($existingid) {
                $data['id'] = $existingid;
            }
            $manager->save_override($data);
            return;
        }
        $data['quiz'] = $quiz->id;
        if ($existingid) {
            $data['id'] = $existingid;
            $DB->update_record('quiz_overrides', (object) $data);
        } else {
            $DB->insert_record('quiz_overrides', (object) $data);
        }
        if (function_exists('quiz_update_events')) {
            quiz_update_events($quiz, (object) ['userid' => $data['userid']]);
        }
        if (function_exists('quiz_update_open_attempts')) {
            quiz_update_open_attempts(['quizid' => $quiz->id]);
        }
    }

    /**
     * Finishes a learner's attempt for them.
     *
     * @param \stdClass $session The learner's session.
     * @param int $by The proctor.
     * @param int|null $now Current time.
     */
    public static function force_submit(\stdClass $session, int $by, ?int $now = null): void {
        $now = $now ?? time();
        self::open_attempt($session);
        $attemptobj = \mod_quiz\quiz_attempt::create((int) $session->attemptid);
        if (method_exists($attemptobj, 'process_submit')) {
            $attemptobj->process_submit($now, false);
            $attemptobj->process_grade_submission($now);
        } else {
            // Moodle 4.5 submits and grades in one step.
            $attemptobj->process_finish($now, false);
        }
        events::log(
            (int) $session->quizid,
            (int) $session->id,
            (int) $session->userid,
            'forcesubmit',
            logic::SEV_WARNING,
            '',
            '',
            $by,
            $now
        );
        sessions::finish((int) $session->attemptid, 'submitted', $now, $by);
    }

    /**
     * Roles that proctors are allowed to hand out from the dashboard.
     *
     * @param \context_module $context Quiz context.
     * @return string[] Role name keyed by role id.
     */
    public static function grantable_roles(\context_module $context): array {
        $allowed = array_filter(array_map('intval', explode(',', (string) get_config('local_examheartbeat', 'overrideroles'))));
        if (!$allowed) {
            return [];
        }
        $assignable = get_assignable_roles($context, ROLENAME_BOTH);
        return array_intersect_key($assignable, array_flip($allowed));
    }

    /**
     * Gives or takes back a role for one learner in the quiz.
     *
     * @param \context_module $context Quiz context.
     * @param \stdClass $session The learner's session.
     * @param int $roleid Role id from grantable_roles().
     * @param bool $grant True to give the role, false to take it back.
     * @param int $by The proctor.
     * @param int|null $now Current time.
     */
    public static function set_role(
        \context_module $context,
        \stdClass $session,
        int $roleid,
        bool $grant,
        int $by,
        ?int $now = null
    ): void {
        $roles = self::grantable_roles($context);
        if (!isset($roles[$roleid])) {
            throw new \moodle_exception('rolenotallowed', 'local_examheartbeat');
        }
        if ($grant) {
            role_assign($roleid, $session->userid, $context->id, 'local_examheartbeat');
        } else {
            role_unassign($roleid, $session->userid, $context->id, 'local_examheartbeat');
        }
        events::log(
            (int) $session->quizid,
            (int) $session->id,
            (int) $session->userid,
            $grant ? 'role_granted' : 'role_revoked',
            logic::SEV_INFO,
            (string) $roles[$roleid],
            '',
            $by,
            $now ?? time()
        );
    }

    /**
     * The override a learner currently has, for display.
     *
     * @param int $quizid Quiz id.
     * @param int $userid Learner id.
     * @return array|null Timelimit and timeclose, null without an override.
     */
    public static function current(int $quizid, int $userid): ?array {
        global $DB;
        $row = $DB->get_record('quiz_overrides', ['quiz' => $quizid, 'userid' => $userid]);
        if (!$row) {
            return null;
        }
        return [
            'timelimit' => $row->timelimit === null ? null : (int) $row->timelimit,
            'timeclose' => $row->timeclose === null ? null : (int) $row->timeclose,
        ];
    }
}
