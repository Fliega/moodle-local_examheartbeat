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
 * Alerts for proctors: deduplicated per learner and type, with an acknowledge and resolve workflow.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class alerts {
    /** @var int Alert has not been looked at. */
    public const OPEN = 0;

    /** @var int A proctor has seen it. */
    public const ACKNOWLEDGED = 1;

    /** @var int Handled, or gone away by itself. */
    public const RESOLVED = 2;

    /** @var string[] Alert types that clear themselves once the learner is back to normal. */
    public const SELF_CLEARING = ['lost', 'inactive', 'stuck', 'offline', 'batterylow', 'slownet', 'stalled', 'camera'];

    /** @var string[] Every alert type. Each needs the strings alert_<type> and alerthelp_<type>. */
    public const TYPES = [
        'lost', 'inactive', 'stuck', 'ipchanged', 'uachanged', 'concurrent', 'tabswitch', 'focuslost', 'copypaste',
        'fullscreen', 'offline', 'screenstopped', 'screendeclined', 'screenpartial', 'helprequested', 'timelow',
        'behind', 'fastfinish', 'reloads', 'printscreen', 'batterylow', 'slownet', 'stalled', 'camera', 'sebmissing', 'restarts',
    ];

    /**
     * Raises an alert, or updates the one that is already open for the same learner and type.
     *
     * @param \stdClass $session The monitored session.
     * @param string $type Alert type.
     * @param int $severity One of the logic::SEV_ constants.
     * @param array $data Context shown to the proctor.
     * @param int|null $now Current time.
     * @param bool $bump Whether this call counts as another occurrence.
     * @return array id, isnew and escalated.
     */
    public static function raise(
        \stdClass $session,
        string $type,
        int $severity,
        array $data = [],
        ?int $now = null,
        bool $bump = true
    ): array {
        global $DB;
        $now = $now ?? time();
        $existing = $DB->get_record_select(
            'local_examheartbeat_alert',
            'sessionid = :sessionid AND type = :type AND status < :resolved',
            ['sessionid' => $session->id, 'type' => $type, 'resolved' => self::RESOLVED],
            '*',
            IGNORE_MULTIPLE
        );
        if ($existing) {
            $escalated = $severity > (int) $existing->severity;
            if ($bump) {
                $existing->cnt = (int) $existing->cnt + 1;
            }
            $existing->data = json_encode($data);
            $existing->timemodified = $now;
            if ($escalated) {
                $existing->severity = $severity;
                $existing->status = self::OPEN;
                $existing->notified = 0;
            }
            $DB->update_record('local_examheartbeat_alert', $existing);
            return ['id' => (int) $existing->id, 'isnew' => false, 'escalated' => $escalated];
        }
        $id = $DB->insert_record('local_examheartbeat_alert', (object) [
            'quizid' => $session->quizid,
            'sessionid' => $session->id,
            'userid' => $session->userid,
            'type' => $type,
            'severity' => $severity,
            'status' => self::OPEN,
            'cnt' => 1,
            'data' => json_encode($data),
            'note' => '',
            'notified' => 0,
            'ackby' => 0,
            'acktime' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        return ['id' => (int) $id, 'isnew' => true, 'escalated' => false];
    }

    /**
     * Loads an alert of a quiz.
     *
     * @param int $alertid Alert id.
     * @param int $quizid Quiz id.
     * @return \stdClass
     */
    public static function get(int $alertid, int $quizid): \stdClass {
        global $DB;
        $alert = $DB->get_record('local_examheartbeat_alert', ['id' => $alertid, 'quizid' => $quizid]);
        if (!$alert) {
            throw new \moodle_exception('nosuchalert', 'local_examheartbeat');
        }
        return $alert;
    }

    /**
     * The learner an alert is about.
     *
     * @param int $alertid Alert id.
     * @param int $quizid Quiz id.
     * @return int Learner id, 0 when the alert no longer exists.
     */
    public static function learner(int $alertid, int $quizid): int {
        global $DB;
        return (int) $DB->get_field('local_examheartbeat_alert', 'userid', ['id' => $alertid, 'quizid' => $quizid]);
    }

    /**
     * A proctor takes an alert on.
     *
     * @param int $alertid Alert id.
     * @param int $quizid Quiz id.
     * @param int $userid The proctor.
     * @param string $note Optional note.
     */
    public static function acknowledge(int $alertid, int $quizid, int $userid, string $note = ''): void {
        global $DB;
        $alert = self::get($alertid, $quizid);
        if ((int) $alert->status === self::OPEN) {
            $alert->status = self::ACKNOWLEDGED;
            $alert->ackby = $userid;
            $alert->acktime = time();
        }
        if ($note !== '') {
            $alert->note = \core_text::substr(clean_param($note, PARAM_TEXT), 0, 255);
        }
        $alert->timemodified = time();
        $DB->update_record('local_examheartbeat_alert', $alert);
    }

    /**
     * A proctor closes an alert.
     *
     * @param int $alertid Alert id.
     * @param int $quizid Quiz id.
     * @param int $userid The proctor.
     * @param string $note Optional note.
     */
    public static function resolve(int $alertid, int $quizid, int $userid, string $note = ''): void {
        global $DB;
        $alert = self::get($alertid, $quizid);
        if ((int) $alert->status === self::RESOLVED) {
            return;
        }
        $alert->status = self::RESOLVED;
        $alert->ackby = $userid;
        $alert->acktime = time();
        if ($note !== '') {
            $alert->note = \core_text::substr(clean_param($note, PARAM_TEXT), 0, 255);
        }
        $alert->timemodified = time();
        $DB->update_record('local_examheartbeat_alert', $alert);
        events::log(
            (int) $alert->quizid,
            (int) $alert->sessionid,
            (int) $alert->userid,
            'alert_resolved',
            logic::SEV_INFO,
            $alert->type,
            '',
            $userid
        );
    }

    /**
     * Closes open alerts of some types for a session, because the learner is fine again.
     *
     * @param int $sessionid Session id.
     * @param string[] $types Alert types.
     */
    public static function resolve_types(int $sessionid, array $types): void {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($types, SQL_PARAMS_NAMED);
        $params['sessionid'] = $sessionid;
        $params['resolved'] = self::RESOLVED;
        $params['now'] = time();
        $DB->execute(
            "UPDATE {local_examheartbeat_alert}
                SET status = :resolved, timemodified = :now
              WHERE sessionid = :sessionid AND status < :resolved2 AND type $insql",
            $params + ['resolved2' => self::RESOLVED]
        );
    }

    /**
     * Closes every open alert of a learner in a quiz.
     *
     * @param int $quizid Quiz id.
     * @param int $userid Learner id.
     * @param int $by The proctor.
     * @return int Number of alerts closed.
     */
    public static function resolve_all_for_user(int $quizid, int $userid, int $by): int {
        global $DB;
        $open = $DB->get_records_select(
            'local_examheartbeat_alert',
            'quizid = :quizid AND userid = :userid AND status < :resolved',
            ['quizid' => $quizid, 'userid' => $userid, 'resolved' => self::RESOLVED]
        );
        foreach ($open as $alert) {
            self::resolve((int) $alert->id, $quizid, $by);
        }
        return count($open);
    }

    /**
     * Open alerts of a quiz per severity.
     *
     * @param int $quizid Quiz id.
     * @param int[]|null $allowed Learners the viewer may see, null for all.
     * @return int[] Count per severity.
     */
    public static function open_counts(int $quizid, ?array $allowed = null): array {
        global $DB;
        [$restrict, $params] = access::restrict_sql($allowed, 'userid');
        $rows = $DB->get_records_sql(
            "SELECT severity, COUNT(1) AS total FROM {local_examheartbeat_alert}
              WHERE quizid = :quizid AND status = :open $restrict GROUP BY severity",
            ['quizid' => $quizid, 'open' => self::OPEN] + $params
        );
        $counts = [1 => 0, 2 => 0, 3 => 0];
        foreach ($rows as $row) {
            $counts[(int) $row->severity] = (int) $row->total;
        }
        return $counts;
    }
}
