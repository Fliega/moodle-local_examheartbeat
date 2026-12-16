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
 * The learner's browser reports in.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class beat extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Attempt id'),
            'clientid' => new external_value(PARAM_ALPHANUMEXT, 'Browser id', VALUE_DEFAULT, ''),
            'metrics' => new external_single_structure([
                'page' => new external_value(PARAM_INT, 'Current page', VALUE_DEFAULT, -1),
                'answered' => new external_value(PARAM_INT, 'Answered questions', VALUE_DEFAULT, -1),
                'total' => new external_value(PARAM_INT, 'Questions', VALUE_DEFAULT, 0),
                'visible' => new external_value(PARAM_INT, 'Tab visible', VALUE_DEFAULT, 1),
                'focused' => new external_value(PARAM_INT, 'Window focused', VALUE_DEFAULT, 1),
                'idle' => new external_value(PARAM_INT, 'Seconds without input', VALUE_DEFAULT, 0),
                'fullscreen' => new external_value(PARAM_INT, 'Fullscreen', VALUE_DEFAULT, 0),
                'screenstate' => new external_value(PARAM_INT, 'Screen share state', VALUE_DEFAULT, 0),
                'remote' => new external_value(
                    PARAM_INT,
                    'The screen is shared from the separate sharing window',
                    VALUE_DEFAULT,
                    0
                ),
                'battery' => new external_value(PARAM_INT, 'Battery percent, -1 unknown', VALUE_DEFAULT, -1),
                'charging' => new external_value(PARAM_INT, 'Plugged in, -1 unknown', VALUE_DEFAULT, -1),
                'net' => new external_value(PARAM_ALPHANUMEXT, 'Effective connection type', VALUE_DEFAULT, ''),
                'latency' => new external_value(PARAM_INT, 'Last heartbeat round trip in ms', VALUE_DEFAULT, 0),
                'lag' => new external_value(PARAM_INT, 'Longest browser freeze in ms', VALUE_DEFAULT, 0),
                'camera' => new external_value(PARAM_INT, 'Camera state', VALUE_DEFAULT, 0),
            ]),
            'events' => new external_multiple_structure(
                new external_single_structure([
                    'type' => new external_value(PARAM_ALPHANUMEXT, 'Event type'),
                    'detail' => new external_value(PARAM_TEXT, 'Detail', VALUE_DEFAULT, ''),
                    'offset' => new external_value(PARAM_INT, 'Seconds ago', VALUE_DEFAULT, 0),
                ]),
                'Events since the last beat',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Records a heartbeat and returns anything waiting for the learner.
     *
     * @param int $attemptid Attempt id.
     * @param string $clientid Browser id.
     * @param array $metrics Metrics.
     * @param array $events Events.
     * @return array
     */
    public static function execute(int $attemptid, string $clientid, array $metrics, array $events): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('attemptid', 'clientid', 'metrics', 'events'));
        $attempt = $DB->get_record('quiz_attempts', ['id' => $params['attemptid'], 'userid' => $USER->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
        self::validate_context(\context_module::instance($cm->id));
        $now = time();
        $cfg = config_manager::get((int) $attempt->quiz);
        if (!$cfg['enabled'] || $attempt->state !== 'inprogress') {
            return ['ok' => false, 'now' => $now, 'locked' => false, 'blocked' => false, 'lockmessage' => '', 'commands' => '[]',
                'live' => false, 'screenrequest' => false, 'rtcgen' => 0];
        }
        $session = sessions::ensure($attempt, $now);
        $session = sessions::apply_beat($session, $params['metrics'], $params['events'], $params['clientid'], $now);
        $lock = commands::lock_state((int) $attempt->quiz, (int) $USER->id);
        $rtc = live::watched($session, $cfg, $now) ? live::rtc($session) : null;
        return [
            'ok' => true,
            'now' => $now,
            'locked' => $lock['locked'],
            'blocked' => $lock['blocked'],
            'lockmessage' => $lock['message'],
            // Screenshots are taken by whichever window shares the screen.
            'commands' => json_encode(commands::pull($session, $now, empty($params['metrics']['remote'])
                ? ['message', 'snapshot', 'askscreen'] : ['message', 'askscreen'])),
            'live' => live::watched($session, $cfg, $now),
            'screenrequest' => (int) ($session->screenrequest ?? 0) > 0,
            'rtcgen' => $rtc ? (int) $rtc->gen : 0,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Monitoring is on for this attempt'),
            'now' => new external_value(PARAM_INT, 'Server time'),
            'locked' => new external_value(PARAM_BOOL, 'Screen is locked'),
            'blocked' => new external_value(PARAM_BOOL, 'Learner may not continue'),
            'lockmessage' => new external_value(PARAM_TEXT, 'Lock screen text'),
            'commands' => new external_value(PARAM_RAW, 'JSON list of commands'),
            'live' => new external_value(PARAM_BOOL, 'A proctor is watching the screen live', VALUE_DEFAULT, false),
            'screenrequest' => new external_value(
                PARAM_BOOL,
                'A proctor asked this learner to share their screen',
                VALUE_DEFAULT,
                false
            ),
            'rtcgen' => new external_value(
                PARAM_INT,
                'Number of the live video connection a proctor asked for, 0 for none',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }
}
