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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_examheartbeat\local\commands;
use local_examheartbeat\local\config_manager;
use local_examheartbeat\local\live;
use local_examheartbeat\local\sessions;

/**
 * The separate screen sharing window reports in. It keeps sharing while the learner moves between quiz pages.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class screen_beat extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Attempt id'),
            'screenstate' => new external_value(PARAM_INT, 'Screen share state'),
            'events' => new external_multiple_structure(
                new external_single_structure([
                    'type' => new external_value(PARAM_ALPHANUMEXT, 'Event type'),
                    'detail' => new external_value(PARAM_TEXT, 'Detail', VALUE_DEFAULT, ''),
                    'offset' => new external_value(PARAM_INT, 'Seconds ago', VALUE_DEFAULT, 0),
                ]),
                'Screen events since the last report',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Records the sharing state and says whether a proctor watches or wants a screenshot.
     *
     * @param int $attemptid Attempt id.
     * @param int $screenstate Sharing state.
     * @param array $events Screen events.
     * @return array
     */
    public static function execute(int $attemptid, int $screenstate, array $events): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('attemptid', 'screenstate', 'events'));
        $attempt = $DB->get_record('quiz_attempts', ['id' => $params['attemptid'], 'userid' => $USER->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
        self::validate_context(\context_module::instance($cm->id));
        $now = time();
        $cfg = config_manager::get((int) $attempt->quiz);
        if (!$cfg['enabled'] || $attempt->state !== 'inprogress') {
            return ['ok' => false, 'live' => false, 'rtcgen' => 0, 'commands' => '[]'];
        }
        $session = sessions::ensure($attempt, $now);
        $session = sessions::apply_screen($session, $params['screenstate'], $params['events'], $now);
        $watched = live::watched($session, $cfg, $now);
        $rtc = $watched ? live::rtc($session) : null;
        return [
            'ok' => true,
            'live' => $watched,
            'rtcgen' => $rtc ? (int) $rtc->gen : 0,
            'commands' => json_encode(commands::pull($session, $now, ['snapshot'])),
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'The attempt is still running and monitored'),
            'live' => new external_value(PARAM_BOOL, 'A proctor is watching live'),
            'rtcgen' => new external_value(PARAM_INT, 'Live video connection number, 0 for none'),
            'commands' => new external_value(PARAM_RAW, 'JSON list of screenshot requests'),
        ]);
    }
}
