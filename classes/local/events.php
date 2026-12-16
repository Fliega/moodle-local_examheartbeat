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
 * Writes the timeline of an attempt.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class events {
    /**
     * Records one event.
     *
     * @param int $quizid Quiz id.
     * @param int $sessionid Monitored session id.
     * @param int $userid Learner id.
     * @param string $type Event type.
     * @param int $severity One of the logic::SEV_ constants.
     * @param string $detail Short detail text.
     * @param string $ip Address the event came from.
     * @param int $actorid Proctor behind the event, 0 for the learner or the system.
     * @param int|null $time When it happened, now when omitted.
     * @return int The new event id.
     */
    public static function log(
        int $quizid,
        int $sessionid,
        int $userid,
        string $type,
        int $severity = logic::SEV_INFO,
        string $detail = '',
        string $ip = '',
        int $actorid = 0,
        ?int $time = null
    ): int {
        global $DB;
        $id = $DB->insert_record('local_examheartbeat_event', (object) [
            'quizid' => $quizid,
            'sessionid' => $sessionid,
            'userid' => $userid,
            'actorid' => $actorid,
            'type' => $type,
            'severity' => $severity,
            'detail' => \core_text::substr($detail, 0, 255),
            'ip' => $ip,
            'timecreated' => $time ?? time(),
        ]);
        $weight = logic::risk_weight($type);
        if ($weight > 0 && $sessionid > 0) {
            $DB->execute(
                'UPDATE {local_examheartbeat_session} SET risk = risk + :weight WHERE id = :id',
                ['weight' => $weight, 'id' => $sessionid]
            );
        }
        return $id;
    }

    /**
     * Whether an event of a type happened since a time.
     *
     * @param int $sessionid Session id.
     * @param string $type Event type.
     * @param int $since Earliest time to look at.
     * @return bool
     */
    public static function recent(int $sessionid, string $type, int $since): bool {
        global $DB;
        return $DB->record_exists_select(
            'local_examheartbeat_event',
            'sessionid = :sessionid AND type = :type AND timecreated >= :since',
            ['sessionid' => $sessionid, 'type' => $type, 'since' => $since]
        );
    }
}
