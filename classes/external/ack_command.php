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

/**
 * The learner confirms a message.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ack_command extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'commandid' => new external_value(PARAM_INT, 'Command id'),
        ]);
    }

    /**
     * Confirms a message.
     *
     * @param int $commandid Command id.
     * @return array
     */
    public static function execute(int $commandid): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['commandid' => $commandid]);
        $command = $DB->get_record('local_examheartbeat_command', ['id' => $params['commandid']], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $command->quizid, 0, false, MUST_EXIST);
        self::validate_context(\context_module::instance($cm->id));
        commands::acknowledge((int) $command->id, (int) $USER->id, time());
        return ['ok' => true];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['ok' => new external_value(PARAM_BOOL, 'Done')]);
    }
}
