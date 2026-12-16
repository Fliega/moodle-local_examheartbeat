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
use local_examheartbeat\local\config_manager;
use local_examheartbeat\local\live;
use local_examheartbeat\local\sessions;

/**
 * The learner's browser sends the newest frame of the shared screen while a proctor watches live.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_live_frame extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Attempt id'),
            'image' => new external_value(PARAM_RAW, 'JPEG as base64'),
            'width' => new external_value(PARAM_INT, 'Width', VALUE_DEFAULT, 0),
            'height' => new external_value(PARAM_INT, 'Height', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Stores the frame if someone is still watching, and says whether to go on.
     *
     * @param int $attemptid Attempt id.
     * @param string $image JPEG as base64.
     * @param int $width Width.
     * @param int $height Height.
     * @return array
     */
    public static function execute(int $attemptid, string $image, int $width, int $height): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('attemptid', 'image', 'width', 'height'));
        $attempt = $DB->get_record(
            'quiz_attempts',
            ['id' => $params['attemptid'], 'userid' => $USER->id, 'state' => 'inprogress'],
            '*',
            MUST_EXIST
        );
        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
        self::validate_context(\context_module::instance($cm->id));
        $now = time();
        $cfg = config_manager::get((int) $attempt->quiz);
        $session = sessions::ensure($attempt, $now);
        if (!live::watched($session, $cfg, $now)) {
            live::clear($session);
            return ['live' => false];
        }
        live::store($session, $params['image'], $now);
        return ['live' => true];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['live' => new external_value(PARAM_BOOL, 'Keep sending frames')]);
    }
}
