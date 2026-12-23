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
 * Live view of a shared screen: while a proctor watches, the learner's browser replaces one frame every few seconds.
 *
 * Only the newest frame of a session exists. It is deleted as soon as nobody watches, and it never joins the screenshots.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class live {
    /** @var string File area of the newest frame, item id = session id. */
    public const AREA = 'liveframe';

    /** @var int Seconds a proctor's request keeps the live view running. */
    public const WATCHSECS = 20;

    /** @var int Largest accepted frame in bytes. */
    public const MAXBYTES = 307200;

    /** @var int Seconds the learner's browser waits between frames. */
    public const FRAMESECS = 2;

    /**
     * Whether this learner may share their screen: the quiz asks everyone, or a proctor asked them.
     *
     * @param \stdClass $session Session.
     * @param array $cfg Effective quiz settings.
     * @return bool
     */
    public static function screen_allowed(\stdClass $session, array $cfg): bool {
        return (int) $cfg['screenmode'] >= 1 || (int) ($session->screenrequest ?? 0) > 0;
    }

    /**
     * Whether someone is watching this session live right now.
     *
     * @param \stdClass $session Session.
     * @param array $cfg Effective quiz settings.
     * @param int $now Current time.
     * @return bool
     */
    public static function watched(\stdClass $session, array $cfg, int $now): bool {
        return !empty($cfg['liveview']) && self::screen_allowed($session, $cfg)
            && (int) ($session->livewatch ?? 0) > 0 && $now - (int) $session->livewatch <= self::WATCHSECS;
    }

    /**
     * Stores the newest frame, replacing the previous one.
     *
     * @param \stdClass $session Session.
     * @param string $base64 JPEG as base64.
     * @param int $now Current time.
     */
    public static function store(\stdClass $session, string $base64, int $now): void {
        $binary = base64_decode(preg_replace('#^data:image/jpeg;base64,#', '', $base64), true);
        if (
            $binary === false
                || strlen($binary) < 100
                || strlen($binary) > self::MAXBYTES
                || substr($binary, 0, 3) !== "\xFF\xD8\xFF"
        ) {
            throw new \moodle_exception('badscreenshot', 'local_examheartbeat');
        }
        $context = \context_module::instance((int) $session->cmid);
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'local_examheartbeat', self::AREA, (int) $session->id);
        $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'local_examheartbeat',
            'filearea' => self::AREA,
            'itemid' => (int) $session->id,
            'filepath' => '/',
            'filename' => 'live.jpg',
            'mimetype' => 'image/jpeg',
            'userid' => (int) $session->userid,
            'timecreated' => $now,
            'timemodified' => $now,
        ], $binary);
    }

    /**
     * The newest frame of a session.
     *
     * @param \stdClass $session Session.
     * @return \stored_file|null
     */
    public static function frame(\stdClass $session): ?\stored_file {
        $context = \context_module::instance((int) $session->cmid);
        $file = get_file_storage()->get_file($context->id, 'local_examheartbeat', self::AREA, (int) $session->id, '/', 'live.jpg');
        return $file ?: null;
    }

    /**
     * Deletes the frame of a session.
     *
     * @param \stdClass $session Session.
     */
    public static function clear(\stdClass $session): void {
        $context = \context_module::instance((int) $session->cmid, IGNORE_MISSING);
        if ($context) {
            get_file_storage()->delete_area_files($context->id, 'local_examheartbeat', self::AREA, (int) $session->id);
        }
    }

    /**
     * The video connection row of a session, if any.
     *
     * @param \stdClass $session Session.
     * @return \stdClass|null
     */
    public static function rtc(\stdClass $session): ?\stdClass {
        global $DB;
        return $DB->get_record('local_examheartbeat_rtc', ['sessionid' => $session->id]) ?: null;
    }

    /**
     * A proctor asks for a new video connection: earlier offers and answers are dropped.
     *
     * @param \stdClass $session Session.
     * @param int $viewerid The proctor.
     * @param int $now Current time.
     * @return int The connection number the learner's offer must carry.
     */
    public static function rtc_start(\stdClass $session, int $viewerid, int $now): int {
        global $DB;
        $row = self::rtc($session);
        if ($row) {
            $row->gen++;
            $row->viewerid = $viewerid;
            $row->offer = null;
            $row->answer = null;
            $row->timemodified = $now;
            $DB->update_record('local_examheartbeat_rtc', $row);
            return (int) $row->gen;
        }
        $DB->insert_record('local_examheartbeat_rtc', (object) [
            'sessionid' => $session->id, 'viewerid' => $viewerid, 'gen' => 1, 'timemodified' => $now,
        ]);
        return 1;
    }

    /**
     * Drops the video connection of a session.
     *
     * @param \stdClass $session Session.
     */
    public static function rtc_stop(\stdClass $session): void {
        global $DB;
        $DB->delete_records('local_examheartbeat_rtc', ['sessionid' => $session->id]);
    }

    /**
     * Servers that help two browsers find each other, from the site settings, as RTCPeerConnection wants them.
     *
     * One per line: stun:host:port, or turn:host:port|username|password.
     *
     * @return array[]
     */
    public static function ice_servers(): array {
        $raw = get_config('local_examheartbeat', 'iceservers');
        if ($raw === false || $raw === null) {
            $raw = 'stun:stun.l.google.com:19302';
        }
        $out = [];
        foreach (preg_split('/\R/', (string) $raw) as $line) {
            $parts = array_map('trim', explode('|', trim($line)));
            if ($parts[0] === '' || !preg_match('#^(stun|stuns|turn|turns):#', $parts[0])) {
                continue;
            }
            $server = ['urls' => $parts[0]];
            if (count($parts) >= 3) {
                $server['username'] = $parts[1];
                $server['credential'] = $parts[2];
            }
            $out[] = $server;
        }
        return $out;
    }

    /**
     * Deletes every frame nobody has asked for lately. Run by the cleanup task.
     *
     * @param int $now Current time.
     * @return int Frames deleted.
     */
    public static function purge(int $now): int {
        global $DB;
        $files = $DB->get_records_select(
            'files',
            "component = 'local_examheartbeat' AND filearea = :area AND filename = 'live.jpg' AND timemodified < :before",
            ['area' => self::AREA, 'before' => $now - 300],
            '',
            'id, contextid, itemid'
        );
        $fs = get_file_storage();
        foreach ($files as $f) {
            $fs->delete_area_files((int) $f->contextid, 'local_examheartbeat', self::AREA, (int) $f->itemid);
        }
        $DB->delete_records_select('local_examheartbeat_rtc', 'timemodified < :before', ['before' => $now - 300]);
        return count($files);
    }
}
