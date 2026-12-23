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
use local_examheartbeat\local\report;
use local_examheartbeat\local\share;

/**
 * Emails the report, or manages read only links to it.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class share_report extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'action' => new external_value(PARAM_ALPHANUMEXT, 'email, create_link, revoke or list'),
            'params' => new external_value(PARAM_RAW, 'JSON arguments', VALUE_DEFAULT, '{}'),
        ]);
    }

    /**
     * Shares the report.
     *
     * @param int $cmid Course module id.
     * @param string $action What to do.
     * @param string $params JSON arguments.
     * @return array
     */
    public static function execute(int $cmid, string $action, string $params): array {
        global $USER;
        $p = self::validate_parameters(self::execute_parameters(), compact('cmid', 'action', 'params'));
        [, $cm, $quiz, $context] = access::load($p['cmid'], 'local/examheartbeat:share');
        require_capability('local/examheartbeat:report', $context);
        $args = json_decode($p['params'], true);
        $args = is_array($args) ? $args : [];
        $quizid = (int) $quiz->id;
        // Someone limited to their own groups manages only their own links.
        $owner = access::is_restricted($cm, $context) ? (int) $USER->id : 0;
        switch ($p['action']) {
            case 'email':
                $addresses = preg_split('/[\s,;]+/', (string) ($args['to'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
                $data = report::build($quiz, $cm, access::allowed_userids($cm, $context), time());
                if (!isset($args['anonymise']) || !empty($args['anonymise'])) {
                    $data = report::anonymise($data);
                }
                $result = share::email($quiz, $data, $addresses, (string) ($args['message'] ?? ''), $USER);
                break;
            case 'create_link':
                [, $token] = share::create_link($quizid, (int) $USER->id, !isset($args['anonymise'])
                        || !empty($args['anonymise']), (int) ($args['days'] ?? 14));
                $result = ['url' => share::url($token)];
                break;
            case 'revoke':
                share::revoke((int) ($args['id'] ?? 0), $quizid, (int) $USER->id, $owner);
                $result = ['ok' => true];
                break;
            case 'list':
                $result = share::list_links($quizid, $owner);
                break;
            default:
                throw new \moodle_exception('unknownaction', 'local_examheartbeat', '', $p['action']);
        }
        return ['data' => json_encode($result)];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['data' => new external_value(PARAM_RAW, 'JSON')]);
    }
}
