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
 * The learner's browser offers a live video of the shared screen, then picks up the proctor's answer.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rtc_learner extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Attempt id'),
            'gen' => new external_value(PARAM_INT, 'Connection number from the heartbeat'),
            'offer' => new external_value(PARAM_RAW, 'Session description, empty to ask for the answer', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Stores the offer, or returns the answer once the proctor's browser has given one.
     *
     * @param int $attemptid Attempt id.
     * @param int $gen Connection number.
     * @param string $offer Session description.
     * @return array
     */
    public static function execute(int $attemptid, int $gen, string $offer): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('attemptid', 'gen', 'offer'));
        $attempt = $DB->get_record(
            'quiz_attempts',
            ['id' => $params['attemptid'], 'userid' => $USER->id, 'state' => 'inprogress'],
            '*',
            MUST_EXIST
        );
        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
        self::validate_context(\context_module::instance($cm->id));
        $now = time();
        $session = sessions::ensure($attempt, $now);
        $rtc = live::rtc($session);
        $cfg = config_manager::get((int) $attempt->quiz);
        if (!$rtc || (int) $rtc->gen !== $params['gen'] || !live::watched($session, $cfg, $now)) {
            return ['state' => 'gone', 'answer' => ''];
        }
        if ($params['offer'] !== '') {
            if (strlen($params['offer']) > 65536) {
                throw new \moodle_exception('invalidconfig', 'local_examheartbeat');
            }
            $rtc->offer = $params['offer'];
            $rtc->answer = null;
            $rtc->timemodified = $now;
            $DB->update_record('local_examheartbeat_rtc', $rtc);
            return ['state' => 'offered', 'answer' => ''];
        }
        return ['state' => $rtc->answer ? 'answered' : 'waiting', 'answer' => (string) $rtc->answer];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'state' => new external_value(PARAM_ALPHA, 'offered, waiting, answered or gone'),
            'answer' => new external_value(PARAM_RAW, 'Session description from the proctor, when there is one'),
        ]);
    }
}
