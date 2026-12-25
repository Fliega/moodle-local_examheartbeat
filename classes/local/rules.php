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
 * The alert rules: what counts as suspicious, lost or stuck.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rules {
    /**
     * Runs the rules that depend on what the browser just reported.
     *
     * @param \stdClass $s The refreshed session.
     * @param array $cfg Quiz configuration.
     * @param array[] $new Events created by this heartbeat, each with type and detail.
     * @param int $now Current time.
     */
    public static function after_beat(\stdClass $s, array $cfg, array $new, int $now): void {
        $types = array_column($new, 'type');
        foreach ($new as $event) {
            $detail = $event['detail'] ?? '';
            switch ($event['type']) {
                case 'ipchanged':
                    alerts::raise(
                        $s,
                        'ipchanged',
                        logic::SEV_CRITICAL,
                        ['detail' => $detail, 'changes' => (int) $s->ipchanges],
                        $now
                    );
                    break;
                case 'uachanged':
                    alerts::raise($s, 'uachanged', logic::SEV_WARNING, ['detail' => $detail], $now);
                    break;
                case 'concurrent':
                    alerts::raise($s, 'concurrent', logic::SEV_CRITICAL, ['ip' => $detail], $now);
                    break;
                case 'helprequest':
                    alerts::raise($s, 'helprequested', logic::SEV_CRITICAL, ['text' => $detail], $now);
                    break;
                case 'screenshare_stopped':
                    $severity = $cfg['screenmode'] >= 2 ? logic::SEV_CRITICAL : logic::SEV_WARNING;
                    alerts::raise($s, 'screenstopped', $severity, [], $now);
                    break;
                case 'screenshare_declined':
                    $severity = $cfg['screenmode'] >= 2 ? logic::SEV_WARNING : logic::SEV_INFO;
                    alerts::raise($s, 'screendeclined', $severity, [], $now);
                    break;
                case 'screenshare_partial':
                    alerts::raise($s, 'screenpartial', logic::SEV_WARNING, ['detail' => $detail], $now);
                    break;
                case 'screenshare_started':
                    alerts::resolve_types((int) $s->id, ['screendeclined']);
                    break;
                case 'printscreen':
                    alerts::raise($s, 'printscreen', logic::SEV_WARNING, [], $now);
                    break;
            }
        }
        if (in_array('tabhidden', $types, true) && $s->tabswitches >= $cfg['tabswitchlimit']) {
            $severity = $s->tabswitches >= 2 * $cfg['tabswitchlimit'] ? logic::SEV_CRITICAL : logic::SEV_WARNING;
            alerts::raise($s, 'tabswitch', $severity, ['count' => (int) $s->tabswitches, 'secs' => (int) $s->hiddensecs], $now);
        }
        if (in_array('blur', $types, true) && $s->focuslosses >= $cfg['focuslimit']) {
            alerts::raise($s, 'focuslost', logic::SEV_WARNING, ['count' => (int) $s->focuslosses], $now);
        }
        if (array_intersect(['copy', 'cut', 'paste'], $types) && $s->copies + $s->pastes >= $cfg['pastelimit']) {
            alerts::raise($s, 'copypaste', logic::SEV_WARNING, ['copies' => (int) $s->copies, 'pastes' => (int) $s->pastes], $now);
        }
        if (in_array('fullscreenexit', $types, true)) {
            alerts::raise($s, 'fullscreen', logic::SEV_WARNING, ['count' => (int) $s->fsexits], $now);
        }
        if (in_array('offline', $types, true) && $s->offlines >= 2) {
            alerts::raise($s, 'offline', logic::SEV_WARNING, ['count' => (int) $s->offlines], $now);
        }
        if (in_array('reload', $types, true) && $s->reloads >= 5) {
            alerts::raise($s, 'reloads', logic::SEV_WARNING, ['count' => (int) $s->reloads], $now);
        }
        if (in_array('clientrestart', $types, true) && $s->restarts >= 2) {
            $severity = $s->restarts >= 4 ? logic::SEV_CRITICAL : logic::SEV_WARNING;
            alerts::raise($s, 'restarts', $severity, ['count' => (int) $s->restarts], $now);
        }
        self::device_rules($s, $cfg, $now);
        self::apply_state($s, $cfg, $now);
    }

    /**
     * Rules about the learner's device: battery, connection, freezes, camera and Safe Exam Browser.
     *
     * These are states, not events, so each alert is raised once and cleared when the device recovers.
     *
     * @param \stdClass $s The refreshed session.
     * @param array $cfg Quiz configuration.
     * @param int $now Current time.
     */
    public static function device_rules(\stdClass $s, array $cfg, int $now): void {
        $battery = logic::battery_state((int) $s->battery, (int) $s->charging, $cfg['batterylow']);
        if ($battery === 'low' || $battery === 'critical') {
            $severity = $battery === 'critical' ? logic::SEV_CRITICAL : logic::SEV_WARNING;
            $result = alerts::raise($s, 'batterylow', $severity, ['level' => (int) $s->battery], $now, false);
            if ($result['isnew']) {
                events::log(
                    (int) $s->quizid,
                    (int) $s->id,
                    (int) $s->userid,
                    'batterylow',
                    $severity,
                    (string) $s->battery,
                    '',
                    0,
                    $now
                );
            }
        } else if ($battery === 'ok') {
            alerts::resolve_types((int) $s->id, ['batterylow']);
        }

        $net = logic::net_state((int) $s->latency, (string) $s->nettype, $cfg['latencyms']);
        if ($net !== 'ok') {
            $severity = $net === 'bad' ? logic::SEV_CRITICAL : logic::SEV_WARNING;
            $result = alerts::raise(
                $s,
                'slownet',
                $severity,
                ['latency' => (int) $s->latency, 'net' => (string) $s->nettype],
                $now,
                false
            );
            if ($result['isnew']) {
                events::log(
                    (int) $s->quizid,
                    (int) $s->id,
                    (int) $s->userid,
                    'slownet',
                    $severity,
                    (string) $s->latency,
                    '',
                    0,
                    $now
                );
            }
        } else {
            alerts::resolve_types((int) $s->id, ['slownet']);
        }

        if (logic::stalled((int) $s->maxlag, $cfg['lagms'])) {
            $result = alerts::raise(
                $s,
                'stalled',
                logic::SEV_WARNING,
                ['lag' => (int) $s->maxlag, 'count' => (int) $s->stalls],
                $now
            );
            if ($result['isnew']) {
                events::log(
                    (int) $s->quizid,
                    (int) $s->id,
                    (int) $s->userid,
                    'stalled',
                    logic::SEV_WARNING,
                    (string) $s->maxlag,
                    '',
                    0,
                    $now
                );
            }
        } else {
            alerts::resolve_types((int) $s->id, ['stalled']);
        }

        if ($cfg['cameramode'] >= 1 && in_array((int) $s->camstate, [2, 3, 4], true)) {
            $severity = $cfg['cameramode'] >= 2 ? logic::SEV_CRITICAL : logic::SEV_WARNING;
            $result = alerts::raise($s, 'camera', $severity, ['state' => (int) $s->camstate], $now, false);
            if ($result['isnew']) {
                events::log(
                    (int) $s->quizid,
                    (int) $s->id,
                    (int) $s->userid,
                    'camera_lost',
                    $severity,
                    (string) $s->camstate,
                    '',
                    0,
                    $now
                );
            }
        } else if ((int) $s->camstate === 1) {
            alerts::resolve_types((int) $s->id, ['camera']);
        }

        if ($cfg['sebcheck'] && !$s->seb && seb::required((int) $s->quizid)) {
            $result = alerts::raise(
                $s,
                'sebmissing',
                logic::SEV_CRITICAL,
                ['ua' => logic::ua_label((string) $s->useragent)],
                $now,
                false
            );
            if ($result['isnew']) {
                events::log((int) $s->quizid, (int) $s->id, (int) $s->userid, 'sebmissing', logic::SEV_CRITICAL, '', '', 0, $now);
            }
        }
    }

    /**
     * Works out the status of a session, records changes and raises or clears the matching alerts.
     *
     * @param \stdClass $s The session. Its status property is updated.
     * @param array $cfg Quiz configuration.
     * @param int $now Current time.
     * @return string The status.
     */
    public static function apply_state(\stdClass $s, array $cfg, int $now): string {
        global $DB;
        $values = (array) $s;
        $values['finished'] = $s->status === logic::STATUS_FINISHED;
        $status = logic::derive_status($values, $cfg, $now);
        $previous = $s->status;

        if ($status !== $previous) {
            $DB->set_field('local_examheartbeat_session', 'status', $status, ['id' => $s->id]);
            $s->status = $status;
            if ($status === logic::STATUS_LOST) {
                $gap = $now - (int) $s->lastbeat;
                events::log(
                    (int) $s->quizid,
                    (int) $s->id,
                    (int) $s->userid,
                    'lost',
                    logic::SEV_CRITICAL,
                    (string) $gap,
                    '',
                    0,
                    $now
                );
                alerts::raise($s, 'lost', logic::SEV_CRITICAL, ['secs' => $gap], $now);
            } else if ($status === logic::STATUS_IDLE) {
                events::log(
                    (int) $s->quizid,
                    (int) $s->id,
                    (int) $s->userid,
                    'idle',
                    logic::SEV_WARNING,
                    (string) $s->idlesecs,
                    '',
                    0,
                    $now
                );
                alerts::raise($s, 'inactive', logic::SEV_WARNING, ['secs' => (int) $s->idlesecs], $now);
            }
            if ($previous === logic::STATUS_LOST && $status !== logic::STATUS_LOST) {
                alerts::resolve_types((int) $s->id, ['lost', 'offline']);
            }
            if ($previous === logic::STATUS_IDLE && $status !== logic::STATUS_IDLE) {
                alerts::resolve_types((int) $s->id, ['inactive']);
            }
        } else if ($status === logic::STATUS_LOST) {
            alerts::raise($s, 'lost', logic::SEV_CRITICAL, ['secs' => $now - (int) $s->lastbeat], $now, false);
        }

        if (logic::is_stuck($values, $cfg, $now)) {
            $since = max((int) $s->pagesince, (int) $s->answeredsince);
            $result = alerts::raise($s, 'stuck', logic::SEV_WARNING, ['secs' => $now - $since], $now, false);
            if ($result['isnew']) {
                events::log(
                    (int) $s->quizid,
                    (int) $s->id,
                    (int) $s->userid,
                    'stuck',
                    logic::SEV_WARNING,
                    (string) ($now - $since),
                    '',
                    0,
                    $now
                );
            }
        } else {
            alerts::resolve_types((int) $s->id, ['stuck']);
        }
        return $status;
    }

    /**
     * Runs the time based rules for every live attempt of a quiz, unless another request is doing so right now.
     *
     * The task and every open dashboard call this. One after the other finds the alerts that already exist, while two at
     * the same moment would raise each of them twice.
     *
     * @param int $quizid Quiz id.
     * @param int|null $now Current time.
     * @return int[] Number of attempts per status, all 0 when another request was faster.
     */
    public static function evaluate_quiz(int $quizid, ?int $now = null): array {
        $lock = \core\lock\lock_config::get_lock_factory('local_examheartbeat')->get_lock('evaluate_' . $quizid, 0);
        if (!$lock) {
            return array_fill_keys([
                logic::STATUS_ACTIVE, logic::STATUS_IDLE, logic::STATUS_AWAY, logic::STATUS_LOST, logic::STATUS_FINISHED,
            ], 0);
        }
        try {
            return self::evaluate_sessions($quizid, $now ?? time());
        } finally {
            $lock->release();
        }
    }

    /**
     * Runs the time based rules for every live attempt of a quiz.
     *
     * Learners who stop sending heartbeats cannot report anything, so this is how losses are found.
     *
     * @param int $quizid Quiz id.
     * @param int $now Current time.
     * @return int[] Number of learners per status.
     */
    private static function evaluate_sessions(int $quizid, int $now): array {
        global $DB;
        $cfg = config_manager::get($quizid);
        $counts = [
            logic::STATUS_ACTIVE => 0, logic::STATUS_IDLE => 0, logic::STATUS_AWAY => 0,
            logic::STATUS_LOST => 0, logic::STATUS_FINISHED => 0,
        ];
        $rows = $DB->get_records_sql(
            "SELECT s.*, a.state AS attemptstate, a.timecheckstate AS acheck
               FROM {local_examheartbeat_session} s
               JOIN {quiz_attempts} a ON a.id = s.attemptid
              WHERE s.quizid = :quizid AND s.status <> :finished",
            ['quizid' => $quizid, 'finished' => logic::STATUS_FINISHED]
        );
        foreach ($rows as $row) {
            if (in_array($row->attemptstate, ['finished', 'abandoned'], true)) {
                sessions::finish((int) $row->attemptid, $row->attemptstate === 'abandoned' ? 'abandoned' : 'submitted', $now);
                $counts[logic::STATUS_FINISHED]++;
                continue;
            }
            $status = self::apply_state($row, $cfg, $now);
            $counts[$status]++;

            $deadline = $row->attemptstate === 'overdue' ? $now : logic::deadline(
                $row->acheck !== null ? (int) $row->acheck : null,
                (int) $row->timestart,
                0,
                0
            );
            if ($deadline !== null && $deadline > $now && $deadline - $now <= $cfg['timelowsecs']) {
                alerts::raise($row, 'timelow', logic::SEV_INFO, ['left' => $deadline - $now], $now, false);
            }
            if (logic::is_behind($now, (int) $row->timestart, $deadline, (int) $row->answered, (int) $row->totalq)) {
                alerts::raise($row, 'behind', logic::SEV_WARNING, [
                    'answered' => (int) $row->answered,
                    'total' => (int) $row->totalq,
                ], $now, false);
            }
        }
        $DB->set_field('local_examheartbeat_config', 'lastevaluated', $now, ['quizid' => $quizid]);
        stats::snapshot($quizid, [
            'active' => $counts[logic::STATUS_ACTIVE] + $counts[logic::STATUS_AWAY],
            'idle' => $counts[logic::STATUS_IDLE],
            'lost' => $counts[logic::STATUS_LOST],
        ], $now);
        return $counts;
    }

    /**
     * Raises an alert when an attempt was finished suspiciously fast.
     *
     * @param \stdClass $session The finished session.
     * @param \stdClass $attempt The quiz attempt row.
     * @param int $timelimit Effective time limit in seconds, 0 for none.
     * @param int $now Current time.
     */
    public static function on_finished(\stdClass $session, \stdClass $attempt, int $timelimit, int $now): void {
        $cfg = config_manager::get((int) $session->quizid);
        if ($timelimit <= 0 || $cfg['fastpercent'] <= 0 || empty($attempt->timefinish)) {
            return;
        }
        $used = (int) $attempt->timefinish - (int) $attempt->timestart;
        if ($used > 0 && $used * 100 < $timelimit * $cfg['fastpercent']) {
            alerts::raise($session, 'fastfinish', logic::SEV_INFO, ['used' => $used, 'limit' => $timelimit], $now);
        }
    }

    /**
     * Tells proctors when an exam has ended and its report is ready.
     *
     * An exam has ended when every monitored attempt is finished and either the quiz has closed or nobody has
     * been heard from for 15 minutes. Each quiz is announced once.
     *
     * @param int $now Current time.
     * @return int Number of exams announced.
     */
    public static function notify_ended(int $now): int {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT s.quizid, MAX(s.lastbeat) AS lastbeat, SUM(CASE WHEN s.status <> :finished THEN 1 ELSE 0 END) AS live,
                    MAX(q.timeclose) AS timeclose
               FROM {local_examheartbeat_session} s
               JOIN {quiz} q ON q.id = s.quizid
              WHERE s.lastbeat > :since
           GROUP BY s.quizid",
            ['finished' => logic::STATUS_FINISHED, 'since' => $now - 2 * DAYSECS]
        );
        $announced = 0;
        foreach ($rows as $row) {
            if ((int) $row->live > 0) {
                continue;
            }
            $closed = (int) $row->timeclose > 0 && (int) $row->timeclose < $now;
            if (!$closed && $now - (int) $row->lastbeat < 900) {
                continue;
            }
            $config = config_manager::row((int) $row->quizid);
            if ((int) $config->endednotified > 0) {
                continue;
            }
            $DB->set_field('local_examheartbeat_config', 'endednotified', $now, ['id' => $config->id]);
            $cm = get_coursemodule_from_instance('quiz', (int) $row->quizid, 0, false, IGNORE_MISSING);
            if (!$cm) {
                continue;
            }
            $url = new \moodle_url('/local/examheartbeat/monitor.php', ['cmid' => $cm->id, 'open' => 'report']);
            $recipients = get_users_by_capability(
                \context_module::instance($cm->id),
                'local/examheartbeat:report',
                'u.*',
                '',
                0,
                20
            );
            $name = format_string($cm->name, true, ['escape' => false]);
            foreach ($recipients as $user) {
                $message = new \core\message\message();
                $message->component = 'local_examheartbeat';
                $message->name = 'examended';
                $message->userfrom = \core_user::get_noreply_user();
                $message->userto = $user;
                $message->subject = get_string('ended_subject', 'local_examheartbeat', $name);
                $message->fullmessage = get_string('ended_body', 'local_examheartbeat', $name) . "\n" . $url->out(false);
                $message->fullmessageformat = FORMAT_PLAIN;
                $message->fullmessagehtml = '';
                $message->smallmessage = get_string('ended_small', 'local_examheartbeat', $name);
                $message->notification = 1;
                $message->contexturl = $url->out(false);
                $message->contexturlname = get_string('openreport', 'local_examheartbeat');
                $message->courseid = $cm->course;
                message_send($message);
            }
            $announced++;
        }
        return $announced;
    }

    /**
     * Messages teachers about critical alerts when nobody is watching the dashboard.
     *
     * @param int $quizid Quiz id.
     * @param int $now Current time.
     * @return int Number of alerts reported.
     */
    public static function notify_teachers(int $quizid, int $now): int {
        global $DB;
        $cfg = config_manager::get($quizid);
        if (!$cfg['notifyteachers'] || $now - (int) config_manager::row($quizid)->lastpoll < 120) {
            return 0;
        }
        $alerts = $DB->get_records_select(
            'local_examheartbeat_alert',
            'quizid = :quizid AND severity = :sev AND status = :open AND notified = 0',
            ['quizid' => $quizid, 'sev' => logic::SEV_CRITICAL, 'open' => alerts::OPEN],
            'id ASC',
            '*',
            0,
            50
        );
        if (!$alerts) {
            return 0;
        }
        $cm = get_coursemodule_from_instance('quiz', $quizid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return 0;
        }
        $context = \context_module::instance($cm->id);
        $names = access::names(array_column($alerts, 'userid'));
        $url = new \moodle_url('/local/examheartbeat/monitor.php', ['cmid' => $cm->id]);
        $recipients = get_users_by_capability($context, 'local/examheartbeat:view', 'u.*', '', 0, 20);
        $name = format_string($cm->name, true, ['escape' => false]);
        foreach ($recipients as $user) {
            $allowed = access::allowed_userids($cm, $context, (int) $user->id);
            $lines = [];
            foreach ($alerts as $alert) {
                if ($allowed === null || in_array((int) $alert->userid, $allowed, true)) {
                    $lines[] = ($names[(int) $alert->userid] ?? '?') . ': ' .
                        get_string('alert_' . $alert->type, 'local_examheartbeat');
                }
            }
            if (!$lines) {
                continue;
            }
            $message = new \core\message\message();
            $message->component = 'local_examheartbeat';
            $message->name = 'criticalalert';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $user;
            $message->subject = get_string('notify_subject', 'local_examheartbeat', $name);
            $message->fullmessage = implode("\n", $lines);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '';
            $message->smallmessage = get_string('notify_small', 'local_examheartbeat', count($lines));
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = get_string('openmonitor', 'local_examheartbeat');
            $message->courseid = $cm->course;
            message_send($message);
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($alerts), SQL_PARAMS_NAMED);
        $DB->set_field_select('local_examheartbeat_alert', 'notified', 1, "id $insql", $params);
        return count($alerts);
    }
}
