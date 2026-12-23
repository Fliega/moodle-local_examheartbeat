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
use local_examheartbeat\local\notes;

/**
 * Lists incident notes, or the history of one.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_notes extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'userid' => new external_value(PARAM_INT, 'Only this learner', VALUE_DEFAULT, 0),
            'noteid' => new external_value(PARAM_INT, 'Return the history of this note', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Lists notes.
     *
     * @param int $cmid Course module id.
     * @param int $userid Only this learner.
     * @param int $noteid Return the history of this note.
     * @return array
     */
    public static function execute(int $cmid, int $userid, int $noteid): array {
        $p = self::validate_parameters(self::execute_parameters(), compact('cmid', 'userid', 'noteid'));
        [, $cm, $quiz, $context] = access::load($p['cmid'], 'local/examheartbeat:view');
        $allowed = access::allowed_userids($cm, $context);
        if ($p['noteid']) {
            access::require_visible(notes::learner($p['noteid'], (int) $quiz->id), $allowed);
            return ['data' => json_encode(notes::history($p['noteid'], (int) $quiz->id))];
        }
        return ['data' => json_encode(notes::all((int) $quiz->id, $allowed, $p['userid']))];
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
