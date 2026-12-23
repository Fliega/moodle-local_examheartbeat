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

namespace local_examheartbeat\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_examheartbeat\local\access;
use local_examheartbeat\local\config_manager;
use local_examheartbeat\local\events;
use local_examheartbeat\local\live;
use local_examheartbeat\local\logic;

/**
 * A proctor watches a learner's shared screen live: keeps the live view running and returns the newest frame.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_live_frame extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'userid' => new external_value(PARAM_INT, 'Learner id'),
        ]);
    }

    /**
     * Returns the newest frame and keeps the learner's browser sending.
     *
     * @param int $cmid Course module id.
     * @param int $userid Learner id.
     * @return array
     */
    public static function execute(int $cmid, int $userid): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'userid'));
        [, $cm, $quiz, $context] = access::load($params['cmid'], 'local/examheartbeat:viewscreens');
        $session = access::require_session((int) $quiz->id, $params['userid'], access::allowed_userids($cm, $context));
        $cfg = config_manager::get((int) $quiz->id);
        $now = time();
        if (empty($cfg['liveview']) || !live::screen_allowed($session, $cfg)) {
            return ['state' => 'off', 'image' => '', 'time' => 0, 'interval' => live::FRAMESECS];
        }
        if ($session->status === logic::STATUS_FINISHED) {
            live::clear($session);
            return ['state' => 'finished', 'image' => '', 'time' => 0, 'interval' => live::FRAMESECS];
        }
        // A new watch, after a pause of a minute or more, goes into the learner's timeline.
        if ($now - (int) $session->livewatch > 60) {
            events::log(
                (int) $quiz->id,
                (int) $session->id,
                (int) $session->userid,
                'live_view_started',
                logic::SEV_INFO,
                '',
                '',
                (int) $USER->id,
                $now
            );
        }
        $DB->set_field('local_examheartbeat_session', 'livewatch', $now, ['id' => $session->id]);
        if ((int) $session->screenstate !== 2) {
            return ['state' => 'notsharing', 'image' => '', 'time' => 0, 'interval' => live::FRAMESECS];
        }
        $file = live::frame($session);
        if (!$file || $now - (int) $file->get_timemodified() > live::WATCHSECS) {
            return ['state' => 'waiting', 'image' => '', 'time' => 0, 'interval' => live::FRAMESECS];
        }
        return [
            'state' => 'live',
            'image' => base64_encode($file->get_content()),
            'time' => (int) $file->get_timemodified(),
            'interval' => live::FRAMESECS,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'state' => new external_value(PARAM_ALPHA, 'live, waiting, notsharing, finished or off'),
            'image' => new external_value(PARAM_RAW, 'Newest frame as base64 JPEG, empty when there is none'),
            'time' => new external_value(PARAM_INT, 'When the frame was taken'),
            'interval' => new external_value(PARAM_INT, 'Seconds to wait before asking again'),
        ]);
    }
}
