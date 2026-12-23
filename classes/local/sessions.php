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
 * Monitored attempts: creating them, applying heartbeats and closing them.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sessions {
    /** @var string[] Client event type to the session counter it increments. */
    private const COUNTERS = [
        'tabhidden' => 'tabswitches',
        'blur' => 'focuslosses',
        'copy' => 'copies',
        'cut' => 'copies',
        'paste' => 'pastes',
        'fullscreenexit' => 'fsexits',
        'offline' => 'offlines',
        'reload' => 'reloads',
        'helprequest' => 'helpcount',
    ];

    /**
     * @var int Most timeline events stored per attempt. Beyond it, what the browser reports still counts for the counters and
     * alerts, but is no longer written to the timeline.
     */
    public const MAXEVENTS = 20000;

    /**
     * Leaves out reported events once the timeline of an attempt is full.
     *
     * @param int $sessionid Session id.
     * @param array[] $pending Events to store, each with a type.
     * @return array[]
     */
    private static function storable(int $sessionid, array $pending): array {
        global $DB;
        if (!$pending || $DB->count_records('local_examheartbeat_event', ['sessionid' => $sessionid]) < self::MAXEVENTS) {
            return $pending;
        }
        $reported = array_merge(['page'], logic::CLIENT_EVENTS);
        return array_filter($pending, static fn($item) => !in_array($item['type'], $reported, true));
    }

    /**
     * The session of an attempt.
     *
     * @param int $attemptid Attempt id.
     * @return \stdClass|null
     */
    public static function get(int $attemptid): ?\stdClass {
        global $DB;
        $session = $DB->get_record('local_examheartbeat_session', ['attemptid' => $attemptid]);
        return $session ?: null;
    }

    /**
     * The most recent session of a learner in a quiz.
     *
     * @param int $quizid Quiz id.
     * @param int $userid Learner id.
     * @return \stdClass|null
     */
    public static function latest_for_user(int $quizid, int $userid): ?\stdClass {
        global $DB;
        $rows = $DB->get_records('local_examheartbeat_session', ['quizid' => $quizid, 'userid' => $userid], 'id DESC', '*', 0, 1);
        return $rows ? reset($rows) : null;
    }

    /**
     * Gets the session of an attempt, creating it when the attempt started before monitoring did.
     *
     * @param \stdClass $attempt A quiz_attempts row.
     * @param int $now Current time.
     * @return \stdClass
     */
    public static function ensure(\stdClass $attempt, int $now): \stdClass {
        global $DB;
        $session = self::get((int) $attempt->id);
        if ($session) {
            return $session;
        }
        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
        $ip = getremoteaddr('');
        $id = 0;
        try {
            $id = $DB->insert_record('local_examheartbeat_session', (object) [
                'quizid' => $attempt->quiz,
                'courseid' => $cm->course,
                'cmid' => $cm->id,
                'attemptid' => $attempt->id,
                'userid' => $attempt->userid,
                'status' => logic::STATUS_ACTIVE,
                'timestart' => $attempt->timestart,
                'lastbeat' => $now,
                'firstip' => $ip,
                'lastip' => $ip,
                'timemodified' => $now,
            ]);
        } catch (\dml_write_exception $exception) {
            // A parallel request created it first.
            unset($exception);
        }
        $session = self::get((int) $attempt->id);
        if ($id && $session) {
            events::log(
                (int) $attempt->quiz,
                (int) $session->id,
                (int) $attempt->userid,
                'started',
                logic::SEV_INFO,
                '',
                $ip,
                0,
                $now
            );
        }
        return $session;
    }

    /**
     * Records what the separate screen sharing window reports: the sharing state and its screen events only.
     *
     * The quiz pages report everything else, so this never touches pages, answers, focus or the device.
     *
     * @param \stdClass $s Session.
     * @param int $screenstate 0 none, 1 declined, 2 sharing, 3 stopped, 4 partial.
     * @param array $reported Events from the sharing window.
     * @param int $now Current time.
     * @return \stdClass The updated session.
     */
    public static function apply_screen(\stdClass $s, int $screenstate, array $reported, int $now): \stdClass {
        global $DB;
        $cfg = config_manager::get((int) $s->quizid);
        $pending = [];
        foreach (array_slice($reported, 0, 25) as $event) {
            $type = (string) $event['type'];
            if (strpos($type, 'screenshare_') !== 0 || !in_array($type, logic::CLIENT_EVENTS, true)) {
                continue;
            }
            $pending[] = [
                'type' => $type,
                'detail' => \core_text::substr(clean_param((string) ($event['detail'] ?? ''), PARAM_TEXT), 0, 200),
                'time' => $now - logic::clamp($event['offset'] ?? 0, 0, 3600),
            ];
        }
        $screenstate = logic::clamp($screenstate, 0, 4);
        if ($screenstate !== (int) $s->screenstate) {
            $DB->set_field('local_examheartbeat_session', 'screenstate', $screenstate, ['id' => $s->id]);
        }
        foreach (self::storable((int) $s->id, $pending) as $item) {
            events::log(
                (int) $s->quizid,
                (int) $s->id,
                (int) $s->userid,
                $item['type'],
                logic::event_severity($item['type']),
                $item['detail'],
                getremoteaddr(''),
                0,
                $item['time']
            );
        }
        $fresh = $DB->get_record('local_examheartbeat_session', ['id' => $s->id], '*', MUST_EXIST);
        if ($pending) {
            rules::after_beat($fresh, $cfg, $pending, $now);
        }
        return $fresh;
    }

    /**
     * Applies one heartbeat: refreshes the session, records the reported events and runs the rules.
     *
     * @param \stdClass $s The session before the heartbeat.
     * @param array $m Metrics: page, answered, total, visible, focused, idle, fullscreen and screenstate.
     * @param array[] $reported Events from the browser, each with type, detail and offset in seconds.
     * @param string $clientid Browser identifier.
     * @param int $now Current time.
     * @return \stdClass The refreshed session.
     */
    public static function apply_beat(\stdClass $s, array $m, array $reported, string $clientid, int $now): \stdClass {
        global $DB;
        $cfg = config_manager::get((int) $s->quizid);
        $ip = getremoteaddr('');
        $ua = \core_text::substr((string) \core_useragent::get_user_agent_string(), 0, 255);
        $m += [
            'page' => -1, 'answered' => -1, 'total' => 0, 'visible' => 1, 'focused' => 1, 'idle' => 0,
            'fullscreen' => 0, 'screenstate' => 0,
            'battery' => -1, 'charging' => -1, 'net' => '', 'latency' => 0, 'lag' => 0, 'camera' => 0,
        ];
        $gap = $s->beats > 0 ? $now - (int) $s->lastbeat : 0;
        $dt = max(0, min($gap, $cfg['interval'] * 3));
        $pending = [];

        $upd = (object) [
            'id' => $s->id,
            'clientid' => $clientid !== '' ? $clientid : $s->clientid,
            'lastbeat' => $now,
            'timemodified' => $now,
            'idlesecs' => max(0, (int) $m['idle']),
            'visible' => empty($m['visible']) ? 0 : 1,
            'focused' => empty($m['focused']) ? 0 : 1,
            'fullscreen' => empty($m['fullscreen']) ? 0 : 1,
            'lastip' => $ip,
            'useragent' => $ua,
            'beats' => (int) $s->beats + 1,
        ];
        if ((int) $s->firstbeat === 0) {
            $upd->firstbeat = $now;
        }
        if ($s->firstip === '') {
            $upd->firstip = $ip;
        }
        if (!$upd->visible) {
            $upd->hiddensecs = (int) $s->hiddensecs + $dt;
        }

        $page = (int) $m['page'];
        if ($page >= 0 && $page !== (int) $s->page) {
            $upd->page = $page;
            $upd->pagesince = $now;
            if ((int) $s->page >= 0) {
                $pending[] = ['type' => 'page', 'detail' => $s->page . '>' . $page];
            }
        } else if ((int) $s->pagesince === 0) {
            $upd->pagesince = $now;
        }
        if ((int) $m['answered'] >= 0) {
            if ((int) $m['answered'] !== (int) $s->answered || (int) $s->answeredsince === 0) {
                $upd->answeredsince = $now;
            }
            $upd->answered = (int) $m['answered'];
        }
        if ((int) $m['total'] > 0) {
            $upd->totalq = (int) $m['total'];
        }
        if ((int) $m['screenstate'] !== (int) $s->screenstate) {
            $upd->screenstate = logic::clamp($m['screenstate'], 0, 4);
        }

        [$platform, $form] = logic::platform($ua);
        $upd->seb = logic::is_seb($ua) ? 1 : 0;
        $upd->sebver = (string) logic::seb_version($ua);
        $upd->platform = $platform;
        $upd->formfactor = $form;
        $labnets = trim((string) get_config('local_examheartbeat', 'labnetworks'));
        $upd->byod = $labnets === '' ? -1 : (address_in_subnet($ip, $labnets) ? 0 : 1);
        if ((int) $m['battery'] >= 0) {
            $upd->battery = logic::clamp($m['battery'], 0, 100);
            $upd->charging = (int) $m['charging'] === 1 ? 1 : ((int) $m['charging'] === 0 ? 0 : -1);
            $upd->minbattery = (int) $s->minbattery < 0 ? $upd->battery : min((int) $s->minbattery, $upd->battery);
        }
        $upd->nettype = \core_text::substr(clean_param((string) $m['net'], PARAM_ALPHANUMEXT), 0, 12);
        if ((int) $m['latency'] > 0) {
            $upd->latency = logic::ema((int) $s->latency, logic::clamp($m['latency'], 1, 600000));
            $upd->peaklatency = max((int) $s->peaklatency, logic::clamp($m['latency'], 1, 600000));
        }
        $upd->maxlag = logic::clamp($m['lag'], 0, 600000);
        if (logic::stalled($upd->maxlag, $cfg['lagms'])) {
            $upd->stalls = (int) $s->stalls + 1;
        }
        $upd->camstate = logic::clamp($m['camera'], 0, 4);

        if ($gap > $cfg['lostsecs']) {
            $pending[] = ['type' => 'reconnected', 'detail' => (string) $gap];
        }
        if (logic::ip_changed((string) $s->lastip, $ip, $cfg['ipmode'])) {
            $upd->ipchanges = (int) $s->ipchanges + 1;
            $pending[] = ['type' => 'ipchanged', 'detail' => $s->lastip . ' > ' . $ip];
        }
        $oldlabel = logic::ua_label((string) $s->useragent);
        $newlabel = logic::ua_label($ua);
        if ($oldlabel !== '' && $newlabel !== '' && $oldlabel !== $newlabel) {
            $pending[] = ['type' => 'uachanged', 'detail' => $oldlabel . ' > ' . $newlabel];
        }
        if (
            $clientid !== '' && $s->clientid !== '' && $clientid !== $s->clientid && $gap < $cfg['interval'] * 2 + 5
                && !events::recent((int) $s->id, 'concurrent', $now - 60)
        ) {
            $pending[] = ['type' => 'concurrent', 'detail' => $ip];
        }

        if ($clientid !== '' && $s->clientid !== '' && $clientid !== $s->clientid && $gap >= $cfg['interval'] * 2 + 5) {
            $upd->restarts = (int) $s->restarts + 1;
            $pending[] = ['type' => 'clientrestart', 'detail' => (string) $gap];
        }

        foreach (array_slice($reported, 0, 25) as $event) {
            $type = (string) $event['type'];
            if (!in_array($type, logic::CLIENT_EVENTS, true)) {
                continue;
            }
            $offset = logic::clamp($event['offset'] ?? 0, 0, 3600);
            $pending[] = [
                'type' => $type,
                'detail' => \core_text::substr(clean_param((string) ($event['detail'] ?? ''), PARAM_TEXT), 0, 200),
                'time' => $now - $offset,
            ];
            if (isset(self::COUNTERS[$type])) {
                $field = self::COUNTERS[$type];
                $upd->$field = ($upd->$field ?? (int) $s->$field) + 1;
            }
        }

        $DB->update_record('local_examheartbeat_session', $upd);
        foreach (self::storable((int) $s->id, $pending) as $item) {
            events::log(
                (int) $s->quizid,
                (int) $s->id,
                (int) $s->userid,
                $item['type'],
                logic::event_severity($item['type']),
                $item['detail'],
                $ip,
                0,
                $item['time'] ?? $now
            );
        }
        stats::beat((int) $s->quizid, $now);

        $fresh = $DB->get_record('local_examheartbeat_session', ['id' => $s->id], '*', MUST_EXIST);
        rules::after_beat($fresh, $cfg, $pending, $now);
        return $fresh;
    }

    /**
     * Closes the session of an attempt that ended.
     *
     * @param int $attemptid Attempt id.
     * @param string $type Event to record: submitted, abandoned or deleted.
     * @param int $now Current time.
     * @param int $actorid The proctor who ended it, 0 when the learner or the system did.
     * @return \stdClass|null The session, null when the attempt was never monitored.
     */
    public static function finish(int $attemptid, string $type, int $now, int $actorid = 0): ?\stdClass {
        global $DB;
        $session = self::get($attemptid);
        if (!$session) {
            return null;
        }
        if ($session->status === logic::STATUS_FINISHED) {
            return $session;
        }
        $DB->update_record('local_examheartbeat_session', (object) [
            'id' => $session->id,
            'status' => logic::STATUS_FINISHED,
            'idlesecs' => 0,
            'timefinished' => $now,
            'timemodified' => $now,
        ]);
        events::log(
            (int) $session->quizid,
            (int) $session->id,
            (int) $session->userid,
            $type,
            logic::SEV_INFO,
            '',
            '',
            $actorid,
            $now
        );
        alerts::resolve_types((int) $session->id, alerts::SELF_CLEARING);
        return self::get($attemptid);
    }
}
