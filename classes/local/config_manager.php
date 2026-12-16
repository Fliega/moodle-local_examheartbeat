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
 * Monitoring thresholds: site defaults overlaid with per quiz settings.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config_manager {
    /** @var int[] Built in defaults, used until an administrator changes them. */
    public const DEFAULTS = [
        'enabled' => 1,
        'interval' => 15,
        'idlesecs' => 120,
        'lostsecs' => 60,
        'stucksecs' => 300,
        'tabswitchlimit' => 3,
        'focuslimit' => 6,
        'pastelimit' => 3,
        'ipmode' => 1,
        'screenmode' => 0,
        'screenshots' => 1,
        'shotinterval' => 10,
        'liveview' => 1,
        'timelowsecs' => 300,
        'fastpercent' => 15,
        'notifyteachers' => 0,
        'batterylow' => 20,
        'latencyms' => 2000,
        'lagms' => 8000,
        'cameramode' => 0,
        'sebcheck' => 1,
    ];

    /** @var array[] Allowed range per setting. */
    private const RANGES = [
        'enabled' => [0, 1],
        'interval' => [5, 120],
        'idlesecs' => [30, 3600],
        'lostsecs' => [20, 900],
        'stucksecs' => [60, 3600],
        'tabswitchlimit' => [1, 50],
        'focuslimit' => [1, 100],
        'pastelimit' => [1, 100],
        'ipmode' => [0, 2],
        'screenmode' => [0, 3],
        'screenshots' => [0, 1],
        'shotinterval' => [0, 600],
        'liveview' => [0, 1],
        'timelowsecs' => [60, 1800],
        'fastpercent' => [0, 90],
        'notifyteachers' => [0, 1],
        'batterylow' => [5, 50],
        'latencyms' => [500, 10000],
        'lagms' => [1000, 60000],
        'cameramode' => [0, 2],
        'sebcheck' => [0, 1],
    ];

    /**
     * @var string[] Settings a teacher chooses per quiz, in the quiz settings or the dashboard. Everything else (how often
     * browsers report, thresholds, screenshot interval) is the administrator's, because it costs server time.
     */
    public const TEACHER = [
        'enabled', 'screenmode', 'screenshots', 'liveview', 'cameramode', 'ipmode', 'sebcheck', 'notifyteachers',
    ];

    /** @var array Settings per quiz, kept for the length of a request. */
    private static array $cache = [];

    /**
     * Forgets everything cached in this request.
     */
    public static function reset(): void {
        self::$cache = [];
    }

    /**
     * Validates settings and fills the gaps from the given fallback.
     *
     * The lost threshold is always at least two heartbeat intervals so a single slow request is never a loss.
     *
     * @param array $values Settings, possibly partial or out of range.
     * @param array $fallback Values to use for anything missing.
     * @return array Complete, valid settings.
     */
    public static function clean(array $values, array $fallback = self::DEFAULTS): array {
        $out = [];
        foreach (self::RANGES as $key => [$min, $max]) {
            $value = $values[$key] ?? $fallback[$key] ?? self::DEFAULTS[$key];
            $out[$key] = logic::clamp($value, $min, $max);
        }
        $out['lostsecs'] = max($out['lostsecs'], $out['interval'] * 2 + 5);
        // The server keeps at most one scheduled screenshot every five seconds, so a shorter interval means five.
        if ($out['shotinterval'] > 0) {
            $out['shotinterval'] = max(5, $out['shotinterval']);
        }
        return $out;
    }

    /**
     * Site wide defaults chosen by the administrator.
     *
     * @return array
     */
    public static function site_defaults(): array {
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            $stored = get_config('local_examheartbeat', 'def_' . $key);
            $values[$key] = ($stored === false || $stored === null || $stored === '') ? $default : (int) $stored;
        }
        return self::clean($values);
    }

    /**
     * Settings stored for one quiz: the teacher's choices, and anything an administrator set for this quiz only.
     *
     * @param int $quizid Quiz id.
     * @return array Only the keys that were stored.
     */
    public static function stored(int $quizid): array {
        global $DB;
        $json = $DB->get_field('local_examheartbeat_config', 'config', ['quizid' => $quizid]);
        $stored = $json ? json_decode($json, true) : null;
        return is_array($stored) ? array_intersect_key($stored, self::RANGES) : [];
    }

    /**
     * Effective settings of a quiz: the site defaults, overlaid with what is stored for the quiz.
     *
     * @param int $quizid Quiz id.
     * @return array
     */
    public static function get(int $quizid): array {
        if (isset(self::$cache[$quizid])) {
            return self::$cache[$quizid];
        }
        self::$cache[$quizid] = self::clean(self::stored($quizid) + self::site_defaults());
        return self::$cache[$quizid];
    }

    /**
     * Saves settings of a quiz. Teachers change only their own settings; the rest stays with the site defaults.
     *
     * @param int $quizid Quiz id.
     * @param array $values New settings, partial updates are fine.
     * @param bool $all Also store the administrator's settings for this quiz (site administrators only).
     * @return array The settings now in effect.
     */
    public static function save(int $quizid, array $values, bool $all = false): array {
        global $DB;
        $stored = self::stored($quizid);
        foreach ($values as $key => $value) {
            if (isset(self::RANGES[$key]) && ($all || in_array($key, self::TEACHER, true))) {
                $stored[$key] = (int) $value;
            }
        }
        $stored = array_intersect_key(self::clean($stored + self::site_defaults()), $stored);
        $row = $DB->get_record('local_examheartbeat_config', ['quizid' => $quizid]);
        $json = json_encode($stored);
        if ($row) {
            $row->config = $json;
            $row->timemodified = time();
            $DB->update_record('local_examheartbeat_config', $row);
        } else {
            $DB->insert_record('local_examheartbeat_config', (object) [
                'quizid' => $quizid,
                'config' => $json,
                'lastevaluated' => 0,
                'lastpoll' => 0,
                'timemodified' => time(),
            ]);
        }
        unset(self::$cache[$quizid]);
        return self::get($quizid);
    }

    /**
     * Makes sure a bookkeeping row exists for a quiz.
     *
     * @param int $quizid Quiz id.
     * @return \stdClass
     */
    public static function row(int $quizid): \stdClass {
        global $DB;
        $row = $DB->get_record('local_examheartbeat_config', ['quizid' => $quizid]);
        if (!$row) {
            $id = $DB->insert_record('local_examheartbeat_config', (object) [
                'quizid' => $quizid,
                'config' => null,
                'lastevaluated' => 0,
                'lastpoll' => 0,
                'timemodified' => time(),
            ]);
            $row = $DB->get_record('local_examheartbeat_config', ['id' => $id], '*', MUST_EXIST);
        }
        return $row;
    }

    /**
     * Records that a proctor dashboard is watching.
     *
     * @param int $quizid Quiz id.
     * @param int $now Current time.
     */
    public static function touch_poll(int $quizid, int $now): void {
        global $DB;
        $row = self::row($quizid);
        $row->lastpoll = $now;
        $DB->update_record('local_examheartbeat_config', $row);
    }
}
