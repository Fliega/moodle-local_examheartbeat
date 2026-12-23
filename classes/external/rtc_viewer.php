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
 * A proctor starts a live video of a learner's shared screen, picks up the learner's offer, answers it, or stops.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rtc_viewer extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'userid' => new external_value(PARAM_INT, 'Learner id'),
            'step' => new external_value(PARAM_ALPHA, 'start, poll, answer or stop'),
            'answer' => new external_value(PARAM_RAW, 'Session description for the answer step', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Runs one step of the connection.
     *
     * @param int $cmid Course module id.
     * @param int $userid Learner id.
     * @param string $step Step.
     * @param string $answer Session description.
     * @return array
     */
    public static function execute(int $cmid, int $userid, string $step, string $answer): array {
        global $DB, $USER;
        $p = self::validate_parameters(self::execute_parameters(), compact('cmid', 'userid', 'step', 'answer'));
        [, $cm, $quiz, $context] = access::load($p['cmid'], 'local/examheartbeat:viewscreens');
        $session = access::require_session((int) $quiz->id, $p['userid'], access::allowed_userids($cm, $context));
        $cfg = config_manager::get((int) $quiz->id);
        $now = time();
        $none = ['state' => 'off', 'gen' => 0, 'offer' => '', 'ice' => ''];
        if ($p['step'] === 'stop') {
            live::rtc_stop($session);
            return ['state' => 'stopped'] + $none;
        }
        if (empty($cfg['liveview']) || !live::screen_allowed($session, $cfg) || $session->status === logic::STATUS_FINISHED) {
            return $none;
        }
        // Watching keeps the learner's browser sending, for the video and for the picture fallback.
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
        $ice = json_encode(live::ice_servers());
        if ($p['step'] === 'start') {
            $gen = live::rtc_start($session, (int) $USER->id, $now);
            return ['state' => 'started', 'gen' => $gen, 'offer' => '', 'ice' => $ice];
        }
        $rtc = live::rtc($session);
        if (!$rtc) {
            return ['state' => 'gone', 'gen' => 0, 'offer' => '', 'ice' => $ice];
        }
        if ($p['step'] === 'answer' && $p['answer'] !== '' && strlen($p['answer']) <= 65536) {
            $rtc->answer = $p['answer'];
            $rtc->timemodified = $now;
            $DB->update_record('local_examheartbeat_rtc', $rtc);
            return ['state' => 'answered', 'gen' => (int) $rtc->gen, 'offer' => '', 'ice' => $ice];
        }
        $rtc->timemodified = $now;
        $DB->set_field('local_examheartbeat_rtc', 'timemodified', $now, ['id' => $rtc->id]);
        return [
            'state' => $rtc->offer ? 'offered' : 'waiting',
            'gen' => (int) $rtc->gen,
            'offer' => (string) $rtc->offer,
            'ice' => $ice,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'state' => new external_value(PARAM_ALPHA, 'started, waiting, offered, answered, stopped, gone or off'),
            'gen' => new external_value(PARAM_INT, 'Connection number'),
            'offer' => new external_value(PARAM_RAW, 'Session description from the learner, when there is one'),
            'ice' => new external_value(PARAM_RAW, 'JSON list of ICE servers'),
        ]);
    }
}
