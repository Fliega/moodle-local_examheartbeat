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
 * The landing page: every exam the user can watch, grouped by what is happening.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ops_center {
    /** @var int Most quizzes looked at. */
    private const MAXQUIZZES = 300;

    /**
     * Exams the user may monitor.
     *
     * @param int $userid The user.
     * @param int $now Current time.
     * @return array live, upcoming and recent lists.
     */
    public static function build(int $userid, int $now): array {
        global $DB;
        $courseids = array_keys(enrol_get_users_courses($userid, true, 'id'));
        if (is_siteadmin($userid)) {
            $courseids = $DB->get_fieldset_select('course', 'id', 'id <> :site', ['site' => SITEID]);
        }
        if (!$courseids) {
            return ['live' => [], 'upcoming' => [], 'recent' => [], 'total' => 0];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $quizzes = $DB->get_records_sql(
            "SELECT cm.id AS cmid, q.id, q.name, q.timeopen, q.timeclose, q.timelimit, c.id AS courseid, c.shortname, c.fullname
               FROM {quiz} q
               JOIN {course_modules} cm ON cm.instance = q.id AND cm.module = (SELECT id FROM {modules} WHERE name = 'quiz')
               JOIN {course} c ON c.id = q.course
              WHERE q.course $insql AND cm.deletioninprogress = 0
           ORDER BY q.timeopen DESC",
            $params,
            0,
            self::MAXQUIZZES
        );
        $live = self::live_counts(array_column($quizzes, 'id'));
        $alerts = self::alert_counts(array_column($quizzes, 'id'));
        $finished = self::recent_activity(array_column($quizzes, 'id'), $now - 7 * DAYSECS);
        $out = ['live' => [], 'upcoming' => [], 'recent' => [], 'total' => 0];
        foreach ($quizzes as $quiz) {
            $context = \context_module::instance((int) $quiz->cmid, IGNORE_MISSING);
            if (!$context || !has_capability('local/examheartbeat:view', $context, $userid)) {
                continue;
            }
            $quizid = (int) $quiz->id;
            if (isset($live[$quizid]) || isset($alerts[$quizid])) {
                $cm = get_fast_modinfo((int) $quiz->courseid, $userid)->get_cm((int) $quiz->cmid);
                $allowed = access::allowed_userids($cm, $context, $userid);
                if ($allowed !== null) {
                    $live[$quizid] = self::live_counts([$quizid], $allowed)[$quizid] ?? [];
                    $alerts[$quizid] = self::alert_counts([$quizid], $allowed)[$quizid] ?? [];
                }
            }
            $counts = $live[$quizid] ?? [];
            $liveusers = array_sum($counts);
            $item = [
                'cmid' => (int) $quiz->cmid,
                'name' => format_string($quiz->name, true, ['escape' => false]),
                'course' => format_string($quiz->shortname, true, ['escape' => false]),
                'timeopen' => (int) $quiz->timeopen,
                'timeclose' => (int) $quiz->timeclose,
                'live' => $liveusers,
                'lost' => (int) ($counts[logic::STATUS_LOST] ?? 0),
                'idle' => (int) ($counts[logic::STATUS_IDLE] ?? 0),
                'critical' => (int) ($alerts[$quizid][logic::SEV_CRITICAL] ?? 0),
                'warning' => (int) ($alerts[$quizid][logic::SEV_WARNING] ?? 0),
                'lastactive' => (int) ($finished[$quizid] ?? 0),
                'canreport' => has_capability('local/examheartbeat:report', $context, $userid),
            ];
            $out['total']++;
            if ($liveusers > 0) {
                $out['live'][] = $item;
            } else if ($quiz->timeopen > 0 && $quiz->timeopen > $now && $quiz->timeopen < $now + DAYSECS) {
                $out['upcoming'][] = $item;
            } else if (!empty($finished[$quizid])) {
                $out['recent'][] = $item;
            }
        }
        usort($out['live'], static fn($a, $b) => [$b['critical'], $b['live']] <=> [$a['critical'], $a['live']]);
        usort($out['recent'], static fn($a, $b) => $b['lastactive'] <=> $a['lastactive']);
        return $out;
    }

    /**
     * Learners still taking each quiz, per status.
     *
     * @param int[] $quizids Quiz ids.
     * @param int[]|null $allowed Visible learners, null for all.
     * @return array[] Counts keyed by quiz id then status.
     */
    private static function live_counts(array $quizids, ?array $allowed = null): array {
        global $DB;
        if (!$quizids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED);
        [$restrict, $rparams] = access::restrict_sql($allowed, 'userid');
        $rows = $DB->get_records_sql(
            "SELECT CONCAT(quizid, '-', status) AS k, quizid, status, COUNT(1) AS total
               FROM {local_examheartbeat_session}
              WHERE quizid $insql AND status <> :finished $restrict
           GROUP BY quizid, status",
            $params + $rparams + ['finished' => logic::STATUS_FINISHED]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->quizid][$row->status] = (int) $row->total;
        }
        return $out;
    }

    /**
     * Open alerts per quiz and severity.
     *
     * @param int[] $quizids Quiz ids.
     * @param int[]|null $allowed Visible learners, null for all.
     * @return array[]
     */
    private static function alert_counts(array $quizids, ?array $allowed = null): array {
        global $DB;
        if (!$quizids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED);
        [$restrict, $rparams] = access::restrict_sql($allowed, 'userid');
        $rows = $DB->get_records_sql(
            "SELECT CONCAT(quizid, '-', severity) AS k, quizid, severity, COUNT(1) AS total
               FROM {local_examheartbeat_alert}
              WHERE quizid $insql AND status = :open $restrict
           GROUP BY quizid, severity",
            $params + $rparams + ['open' => alerts::OPEN]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->quizid][(int) $row->severity] = (int) $row->total;
        }
        return $out;
    }

    /**
     * When each quiz last saw monitored activity.
     *
     * @param int[] $quizids Quiz ids.
     * @param int $since Earliest time that counts.
     * @return int[] Time keyed by quiz id.
     */
    private static function recent_activity(array $quizids, int $since): array {
        global $DB;
        if (!$quizids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql(
            "SELECT quizid, MAX(timemodified) AS last
               FROM {local_examheartbeat_session}
              WHERE quizid $insql AND timemodified >= :since
           GROUP BY quizid",
            $params + ['since' => $since]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->quizid] = (int) $row->last;
        }
        return $out;
    }
}
