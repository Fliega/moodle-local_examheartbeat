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
use local_examheartbeat\local\alerts;
use local_examheartbeat\local\notes;

/**
 * Creates or updates an incident note.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_note extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'note' => new external_value(PARAM_RAW, 'JSON note fields, with id to update'),
        ]);
    }

    /**
     * Saves a note.
     *
     * @param int $cmid Course module id.
     * @param string $note JSON fields.
     * @return array
     */
    public static function execute(int $cmid, string $note): array {
        global $USER;
        $p = self::validate_parameters(self::execute_parameters(), compact('cmid', 'note'));
        [, $cm, $quiz, $context] = access::load($p['cmid'], 'local/examheartbeat:annotate');
        $data = json_decode($p['note'], true);
        if (!is_array($data)) {
            throw new \moodle_exception('invalidconfig', 'local_examheartbeat');
        }
        $allowed = access::allowed_userids($cm, $context);
        access::require_visible((int) ($data['userid'] ?? 0), $allowed);
        if (!empty($data['id'])) {
            access::require_visible(notes::learner((int) $data['id'], (int) $quiz->id), $allowed);
        }
        if (!empty($data['alertid'])) {
            access::require_visible(alerts::learner((int) $data['alertid'], (int) $quiz->id), $allowed);
        }
        return ['id' => notes::save((int) $quiz->id, $data, (int) $USER->id)];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['id' => new external_value(PARAM_INT, 'Note id')]);
    }
}
