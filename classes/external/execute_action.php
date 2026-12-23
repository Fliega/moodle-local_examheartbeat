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
use local_examheartbeat\local\access;
use local_examheartbeat\local\alerts;
use local_examheartbeat\local\commands;
use local_examheartbeat\local\overrides;

/**
 * One entry point for everything a proctor can do.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class execute_action extends external_api {
    /** @var string[] Action to the capability it needs. */
    private const CAPS = [
        'message' => 'local/examheartbeat:message',
        'lock' => 'local/examheartbeat:message',
        'unlock' => 'local/examheartbeat:message',
        'snapshot' => 'local/examheartbeat:viewscreens',
        'askscreen' => 'local/examheartbeat:viewscreens',
        'block' => 'local/examheartbeat:override',
        'unblock' => 'local/examheartbeat:override',
        'extend_time' => 'local/examheartbeat:override',
        'force_submit' => 'local/examheartbeat:override',
        'grant_role' => 'local/examheartbeat:override',
        'revoke_role' => 'local/examheartbeat:override',
        'ack_alert' => 'local/examheartbeat:view',
        'resolve_alert' => 'local/examheartbeat:view',
        'resolve_user' => 'local/examheartbeat:view',
    ];

    /** @var string[] Actions that reach everyone the proctor may see when no learner is named. */
    private const BROADCAST = ['message', 'lock', 'unlock', 'snapshot', 'askscreen', 'unblock'];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'action' => new external_value(PARAM_ALPHANUMEXT, 'Action'),
            'userids' => new external_multiple_structure(new external_value(PARAM_INT, 'Learner id'), 'Targets', VALUE_DEFAULT, []),
            'params' => new external_value(PARAM_RAW, 'JSON arguments', VALUE_DEFAULT, '{}'),
        ]);
    }

    /**
     * Performs an action.
     *
     * @param int $cmid Course module id.
     * @param string $action Action name.
     * @param int[] $userids Targets.
     * @param string $params JSON arguments.
     * @return array
     */
    public static function execute(int $cmid, string $action, array $userids, string $params): array {
        global $USER;
        $p = self::validate_parameters(self::execute_parameters(), compact('cmid', 'action', 'userids', 'params'));
        if (!isset(self::CAPS[$p['action']])) {
            throw new \moodle_exception('unknownaction', 'local_examheartbeat', '', $p['action']);
        }
        [, $cm, $quiz, $context] = access::load($p['cmid'], self::CAPS[$p['action']]);
        $args = json_decode($p['params'], true);
        $args = is_array($args) ? $args : [];
        $allowed = access::allowed_userids($cm, $context);
        $quizid = (int) $quiz->id;
        $by = (int) $USER->id;
        $now = time();
        $targets = array_values(array_unique(array_map('intval', $p['userids'])));
        foreach ($targets as $userid) {
            access::require_session($quizid, $userid, $allowed);
        }
        if (!$targets && $allowed !== null && in_array($p['action'], self::BROADCAST, true)) {
            // A target of 0 means everyone, so a proctor who may see nobody cannot send anything.
            $targets = array_values(array_filter($allowed));
            if (!$targets) {
                throw new \moodle_exception('nosuchsession', 'local_examheartbeat');
            }
        }
        $affected = 0;
        switch ($p['action']) {
            case 'message':
                $affected = commands::send_message($quizid, $targets, $args, $by, $now);
                break;
            case 'lock':
            case 'unlock':
                $affected = commands::set_lock(
                    $quizid,
                    $targets,
                    $p['action'] === 'lock',
                    (string) ($args['message'] ?? ''),
                    $by,
                    $now
                );
                break;
            case 'snapshot':
                $affected = commands::request_snapshot($quizid, $targets, $by, $now);
                break;
            case 'askscreen':
                $affected = commands::request_screen($quizid, $targets, $by, $now);
                break;
            case 'block':
                $affected = commands::block($quizid, $targets, (string) ($args['reason'] ?? ''), $by, $now);
                if (!empty($args['end'])) {
                    foreach ($targets as $userid) {
                        try {
                            overrides::force_submit(access::require_session($quizid, $userid, $allowed), $by, $now);
                        } catch (\moodle_exception $exception) {
                            // The attempt had already ended, so there is nothing left to end.
                            unset($exception);
                        }
                    }
                }
                break;
            case 'unblock':
                $affected = commands::unblock($quizid, $targets, $by, $now);
                break;
            case 'ack_alert':
                access::require_visible(alerts::learner((int) ($args['alertid'] ?? 0), $quizid), $allowed);
                alerts::acknowledge((int) ($args['alertid'] ?? 0), $quizid, $by, (string) ($args['note'] ?? ''));
                $affected = 1;
                break;
            case 'resolve_alert':
                access::require_visible(alerts::learner((int) ($args['alertid'] ?? 0), $quizid), $allowed);
                alerts::resolve((int) ($args['alertid'] ?? 0), $quizid, $by, (string) ($args['note'] ?? ''));
                $affected = 1;
                break;
            default:
                $affected = self::per_user($p['action'], $quiz, $cm, $context, $targets, $args, $allowed, $by, $now);
        }
        return ['ok' => true, 'affected' => $affected];
    }

    /**
     * Actions that apply to each learner on their own.
     *
     * @param string $action Action name.
     * @param \stdClass $quiz Quiz.
     * @param \cm_info|\stdClass $cm Course module.
     * @param \context_module $context Context.
     * @param int[] $targets Learners.
     * @param array $args Arguments.
     * @param int[]|null $allowed Visible learners.
     * @param int $by The proctor.
     * @param int $now Current time.
     * @return int Learners affected.
     */
    private static function per_user(
        string $action,
        \stdClass $quiz,
        $cm,
        \context_module $context,
        array $targets,
        array $args,
        ?array $allowed,
        int $by,
        int $now
    ): int {
        $done = 0;
        foreach ($targets as $userid) {
            $session = access::require_session((int) $quiz->id, $userid, $allowed);
            switch ($action) {
                case 'extend_time':
                    overrides::extend_time($quiz, $cm, $session, (int) ($args['seconds'] ?? 0), $by, $now);
                    break;
                case 'force_submit':
                    overrides::force_submit($session, $by, $now);
                    break;
                case 'grant_role':
                case 'revoke_role':
                    overrides::set_role($context, $session, (int) ($args['roleid'] ?? 0), $action === 'grant_role', $by, $now);
                    break;
                case 'resolve_user':
                    alerts::resolve_all_for_user((int) $quiz->id, $userid, $by);
                    break;
            }
            $done++;
        }
        return $done;
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Done'),
            'affected' => new external_value(PARAM_INT, 'Learners affected'),
        ]);
    }
}
