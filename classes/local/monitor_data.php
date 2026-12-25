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
 * Builds the data the dashboard draws.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class monitor_data {
    /** @var int Most sessions sent in one poll. */
    private const MAXSESSIONS = 500;

    /**
     * Everything the dashboard needs for one refresh.
     *
     * @param \stdClass $quiz Quiz record.
     * @param \cm_info|\stdClass $cm Course module.
     * @param int[]|null $allowed Learners the viewer may see, null for all.
     * @param int $since Highest event id the dashboard already has.
     * @param int $now Current time.
     * @return array
     */
    public static function poll(\stdClass $quiz, $cm, ?array $allowed, int $since, int $now): array {
        global $DB;
        $quizid = (int) $quiz->id;
        config_manager::touch_poll($quizid, $now);
        $cfg = config_manager::get($quizid);
        rules::evaluate_quiz($quizid, $now);
        [$restrict, $rparams] = access::restrict_sql($allowed, 's.userid');

        $rows = $DB->get_records_sql(
            "SELECT s.*, a.state AS attemptstate, a.timecheckstate AS acheck, a.attempt AS attemptno
               FROM {local_examheartbeat_session} s
               JOIN {quiz_attempts} a ON a.id = s.attemptid
              WHERE s.quizid = :quizid AND (s.status <> :finished OR s.timefinished > :recent) $restrict
           ORDER BY s.timestart DESC",
            ['quizid' => $quizid, 'finished' => logic::STATUS_FINISHED, 'recent' => $now - HOURSECS] + $rparams,
            0,
            self::MAXSESSIONS
        );
        // One tile per learner: the newest attempt stands for the learner, earlier attempts are counted.
        $attempts = [];
        $latest = [];
        foreach ($rows as $row) {
            $uid = (int) $row->userid;
            $attempts[$uid] = ($attempts[$uid] ?? 0) + 1;
            if (!isset($latest[$uid])) {
                $latest[$uid] = $row;
            }
        }
        $rows = $latest;
        $limits = overrides::limits($quiz);
        $names = access::names(array_column($rows, 'userid'));
        $alertrows = self::alert_rows($quizid, $allowed);
        // Alerts count for the learner, whichever of their attempts raised them.
        $byuser = [];
        foreach ($alertrows as $alert) {
            $byuser[(int) $alert['userid']][] = $alert;
        }
        $locks = commands::lock_states($quizid, array_map('intval', array_column($rows, 'userid')));
        $sessions = [];
        $kpi = [
            'total' => 0, 'active' => 0, 'idle' => 0, 'away' => 0, 'lost' => 0, 'finished' => 0,
            'answered' => 0, 'questions' => 0,
        ];
        foreach ($rows as $row) {
            $override = $limits[(int) $row->userid] ?? null;
            $deadline = $row->status === logic::STATUS_FINISHED ? null : logic::deadline(
                $row->acheck !== null ? (int) $row->acheck : null,
                (int) $row->timestart,
                $override['timelimit'] ?? (int) $quiz->timelimit,
                $override['timeclose'] ?? (int) $quiz->timeclose
            );
            $mine = $byuser[(int) $row->userid] ?? [];
            $maxsev = $mine ? max(array_column($mine, 'severity')) : 0;
            $kpi['total']++;
            $kpi[$row->status] = ($kpi[$row->status] ?? 0) + 1;
            if ($row->status !== logic::STATUS_FINISHED) {
                $kpi['answered'] += (int) $row->answered;
                $kpi['questions'] += (int) $row->totalq;
            }
            $lock = $locks[(int) $row->userid];
            $sessions[] = [
                'id' => (int) $row->id,
                'userid' => (int) $row->userid,
                'name' => $names[(int) $row->userid] ?? '?',
                'initials' => logic::initials(...array_pad(explode(' ', $names[(int) $row->userid] ?? '?', 2), 2, '')),
                'attemptid' => (int) $row->attemptid,
                'attemptno' => (int) $row->attemptno,
                'attempts' => $attempts[(int) $row->userid],
                'status' => $row->status,
                'lastbeat' => (int) $row->lastbeat,
                'started' => (int) $row->timestart,
                'idle' => (int) $row->idlesecs,
                'page' => (int) $row->page,
                'answered' => (int) $row->answered,
                'total' => (int) $row->totalq,
                'progress' => logic::progress_percent((int) $row->answered, (int) $row->totalq),
                'timeleft' => logic::time_left($deadline, $now),
                'deadline' => $deadline,
                'visible' => (bool) $row->visible,
                'focused' => (bool) $row->focused,
                'fullscreen' => (bool) $row->fullscreen,
                'ip' => $row->lastip,
                'risk' => (int) $row->risk,
                'alerts' => count($mine),
                'maxsev' => (int) $maxsev,
                'screen' => (int) $row->screenstate,
                'locked' => $lock['locked'],
                'blocked' => $lock['blocked'],
                'override' => $override !== null,
                'tabswitches' => (int) $row->tabswitches,
                'focuslosses' => (int) $row->focuslosses,
                'copies' => (int) $row->copies,
                'pastes' => (int) $row->pastes,
                'ipchanges' => (int) $row->ipchanges,
                'reloads' => (int) $row->reloads,
                'ua' => logic::ua_label((string) $row->useragent),
                'seb' => (bool) $row->seb,
                'sebver' => $row->sebver,
                'platform' => $row->platform,
                'form' => $row->formfactor,
                'byod' => (int) $row->byod,
                'battery' => (int) $row->battery,
                'charging' => (int) $row->charging,
                'nettype' => $row->nettype,
                'latency' => (int) $row->latency,
                'lag' => (int) $row->maxlag,
                'cam' => (int) $row->camstate,
                'restarts' => (int) $row->restarts,
            ];
        }
        $events = self::event_rows($quizid, $allowed, $since, $names);
        $lastevent = $since;
        foreach ($events as $event) {
            $lastevent = max($lastevent, $event['id']);
        }
        $live = $kpi['active'] + $kpi['idle'] + $kpi['away'] + $kpi['lost'];
        return [
            'now' => $now,
            'quiz' => [
                'id' => $quizid,
                'cmid' => (int) $cm->id,
                'name' => format_string($quiz->name, true, ['escape' => false]),
                'timelimit' => (int) $quiz->timelimit,
                'timeopen' => (int) $quiz->timeopen,
                'timeclose' => (int) $quiz->timeclose,
            ],
            'config' => $cfg,
            'sebrequired' => seb::required($quizid),
            'sessions' => $sessions,
            'alerts' => $alertrows,
            'events' => $events,
            'kpis' => $kpi + [
                'live' => $live,
                'avgprogress' => logic::progress_percent($kpi['answered'], $kpi['questions']),
                'alertcounts' => alerts::open_counts($quizid, $allowed),
            ],
            // The counts per minute cover the whole quiz, so whoever sees only their groups gets the pulse of those.
            'series' => $allowed === null ? stats::series($quizid, $now, 30) : [self::pulse($rows, $cfg, $now)],
            'lastevent' => $lastevent,
        ];
    }

    /**
     * The pulse of the last minute, worked out from the sessions somebody may see.
     *
     * @param \stdClass[] $rows Newest session per learner.
     * @param array $cfg Settings of the quiz.
     * @param int $now Current time.
     * @return array t, beats and active, as in stats::series().
     */
    private static function pulse(array $rows, array $cfg, int $now): array {
        $heard = 0;
        $active = 0;
        foreach ($rows as $row) {
            if ($row->status === logic::STATUS_FINISHED) {
                continue;
            }
            $heard += (int) $row->lastbeat > $now - MINSECS ? 1 : 0;
            $active += in_array($row->status, [logic::STATUS_ACTIVE, logic::STATUS_AWAY], true) ? 1 : 0;
        }
        return ['t' => logic::minute($now), 'beats' => (int) round($heard * MINSECS / $cfg['interval']), 'active' => $active];
    }

    /**
     * Open alerts of a quiz.
     *
     * @param int $quizid Quiz id.
     * @param int[]|null $allowed Visible learners.
     * @return array[]
     */
    private static function alert_rows(int $quizid, ?array $allowed): array {
        global $DB;
        [$restrict, $params] = access::restrict_sql($allowed, 'userid');
        $rows = $DB->get_records_select(
            'local_examheartbeat_alert',
            'quizid = :quizid AND status < :resolved' . $restrict,
            ['quizid' => $quizid, 'resolved' => alerts::RESOLVED] + $params,
            'severity DESC, timemodified DESC',
            '*',
            0,
            300
        );
        $names = access::names(array_column($rows, 'userid'));
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row->id,
                'session' => (int) $row->sessionid,
                'userid' => (int) $row->userid,
                'name' => $names[(int) $row->userid] ?? '?',
                'type' => $row->type,
                'severity' => (int) $row->severity,
                'status' => (int) $row->status,
                'count' => (int) $row->cnt,
                'data' => json_decode((string) $row->data, true) ?: new \stdClass(),
                'note' => (string) $row->note,
                'created' => (int) $row->timecreated,
                'modified' => (int) $row->timemodified,
            ];
        }
        return $out;
    }

    /**
     * Timeline events newer than a given id.
     *
     * @param int $quizid Quiz id.
     * @param int[]|null $allowed Visible learners.
     * @param int $since Highest id already known.
     * @param string[] $names Known names keyed by user id.
     * @return array[] Oldest first.
     */
    private static function event_rows(int $quizid, ?array $allowed, int $since, array $names): array {
        global $DB;
        [$restrict, $params] = access::restrict_sql($allowed, 'userid');
        $rows = $DB->get_records_select(
            'local_examheartbeat_event',
            'quizid = :quizid AND id > :since' . $restrict,
            ['quizid' => $quizid, 'since' => $since] + $params,
            'id DESC',
            '*',
            0,
            $since ? 150 : 80
        );
        $missing = array_diff(
            array_unique(array_merge(array_column($rows, 'userid'), array_column($rows, 'actorid'))),
            array_keys($names)
        );
        $names = $names + access::names($missing);
        $out = [];
        foreach (array_reverse($rows, true) as $row) {
            $out[] = self::event_row($row, $names);
        }
        return $out;
    }

    /**
     * One event as the dashboard wants it.
     *
     * @param \stdClass $row Event record.
     * @param string[] $names Names keyed by user id.
     * @return array
     */
    public static function event_row(\stdClass $row, array $names): array {
        return [
            'id' => (int) $row->id,
            'session' => (int) $row->sessionid,
            'userid' => (int) $row->userid,
            'name' => $names[(int) $row->userid] ?? '?',
            'type' => $row->type,
            'severity' => (int) $row->severity,
            'detail' => $row->detail,
            'actor' => (int) $row->actorid ? ($names[(int) $row->actorid] ?? '') : '',
            'time' => (int) $row->timecreated,
        ];
    }

    /**
     * Everything about one learner for the detail drawer.
     *
     * @param \stdClass $quiz Quiz record.
     * @param \stdClass $session The learner's session.
     * @param \context_module $context Quiz context.
     * @param int $now Current time.
     * @return array
     */
    public static function detail(\stdClass $quiz, \stdClass $session, \context_module $context, int $now): array {
        global $DB;
        $quizid = (int) $quiz->id;
        $rows = $DB->get_records(
            'local_examheartbeat_event',
            ['sessionid' => $session->id],
            'id DESC',
            '*',
            0,
            300
        );
        $names = access::names(array_merge([$session->userid], array_column($rows, 'actorid')));
        $events = [];
        foreach (array_reverse($rows, true) as $row) {
            $events[] = self::event_row($row, $names);
        }
        // Every open alert of the learner, from this attempt or an earlier one, as on the tile.
        $alertlist = self::alert_rows($quizid, [(int) $session->userid]);
        $canscreens = has_capability('local/examheartbeat:viewscreens', $context);
        $roles = [];
        foreach (overrides::grantable_roles($context) as $id => $name) {
            $roles[] = [
                'id' => (int) $id,
                'name' => $name,
                'has' => user_has_role_assignment((int) $session->userid, (int) $id, $context->id),
            ];
        }
        return [
            'now' => $now,
            'userid' => (int) $session->userid,
            'name' => $names[(int) $session->userid] ?? '?',
            'session' => (int) $session->id,
            'events' => $events,
            'alerts' => $alertlist,
            // Every screenshot of the attempt, oldest first, for the timeline (the newest 1500 at most).
            'screens' => $canscreens ? array_slice(screenshots::for_session($session), -1500) : [],
            'canscreens' => $canscreens,
            'override' => overrides::current($quizid, (int) $session->userid),
            'roles' => $roles,
            'lock' => commands::lock_state($quizid, (int) $session->userid),
            'risk' => (int) $session->risk,
            'firstip' => $session->firstip,
            'lastip' => $session->lastip,
            'useragent' => (string) $session->useragent,
            'hiddensecs' => (int) $session->hiddensecs,
            'beats' => (int) $session->beats,
        ];
    }
}
