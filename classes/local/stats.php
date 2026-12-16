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
 * The pulse of a quiz: heartbeats received per minute.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stats {
    /**
     * Counts one heartbeat.
     *
     * @param int $quizid Quiz id.
     * @param int $now Current time.
     */
    public static function beat(int $quizid, int $now): void {
        global $DB;
        $key = ['quizid' => $quizid, 'timeminute' => logic::minute($now)];
        if (!$DB->record_exists('local_examheartbeat_stat', $key)) {
            try {
                $DB->insert_record('local_examheartbeat_stat', (object) ($key + ['beats' => 1]));
                return;
            } catch (\dml_write_exception $exception) {
                // Another request created the row first, so count on top of it.
                unset($exception);
            }
        }
        $DB->execute(
            'UPDATE {local_examheartbeat_stat} SET beats = beats + 1 WHERE quizid = :quizid AND timeminute = :timeminute',
            $key
        );
    }

    /**
     * Stores how many learners were in each state this minute.
     *
     * @param int $quizid Quiz id.
     * @param array $counts active, idle and lost counts.
     * @param int $now Current time.
     */
    public static function snapshot(int $quizid, array $counts, int $now): void {
        global $DB;
        $key = ['quizid' => $quizid, 'timeminute' => logic::minute($now)];
        $row = $DB->get_record('local_examheartbeat_stat', $key);
        $values = [
            'active' => (int) ($counts['active'] ?? 0),
            'idle' => (int) ($counts['idle'] ?? 0),
            'lost' => (int) ($counts['lost'] ?? 0),
        ];
        if ($row) {
            foreach ($values as $field => $value) {
                $row->$field = $value;
            }
            $DB->update_record('local_examheartbeat_stat', $row);
            return;
        }
        try {
            $DB->insert_record('local_examheartbeat_stat', (object) ($key + $values + ['beats' => 0]));
        } catch (\dml_write_exception $exception) {
            unset($exception);
        }
    }

    /**
     * The last minutes of the pulse, with gaps filled in.
     *
     * @param int $quizid Quiz id.
     * @param int $now Current time.
     * @param int $minutes How many minutes to return.
     * @return array[] One entry per minute: t, beats and active.
     */
    public static function series(int $quizid, int $now, int $minutes = 30): array {
        global $DB;
        $end = logic::minute($now);
        $start = $end - ($minutes - 1) * 60;
        $rows = $DB->get_records_select(
            'local_examheartbeat_stat',
            'quizid = :quizid AND timeminute >= :start',
            ['quizid' => $quizid, 'start' => $start],
            'timeminute ASC',
            'timeminute, beats, active'
        );
        $byminute = [];
        foreach ($rows as $row) {
            $byminute[(int) $row->timeminute] = $row;
        }
        $series = [];
        for ($t = $start; $t <= $end; $t += 60) {
            $series[] = [
                't' => $t,
                'beats' => isset($byminute[$t]) ? (int) $byminute[$t]->beats : 0,
                'active' => isset($byminute[$t]) ? (int) $byminute[$t]->active : 0,
            ];
        }
        return $series;
    }
}
