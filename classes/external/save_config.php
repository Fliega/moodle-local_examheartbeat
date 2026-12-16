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
use local_examheartbeat\local\config_manager;

/**
 * Saves the settings of a quiz.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_config extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'config' => new external_value(PARAM_RAW, 'JSON settings'),
        ]);
    }

    /**
     * Saves settings.
     *
     * @param int $cmid Course module id.
     * @param string $config JSON settings.
     * @return array
     */
    public static function execute(int $cmid, string $config): array {
        $p = self::validate_parameters(self::execute_parameters(), compact('cmid', 'config'));
        [, , $quiz] = access::load($p['cmid'], 'local/examheartbeat:configure');
        $values = json_decode($p['config'], true);
        if (!is_array($values)) {
            throw new \moodle_exception('invalidconfig', 'local_examheartbeat');
        }
        // Teachers set their own options; how often browsers report and the thresholds stay with the site administrator.
        $saved = config_manager::save((int) $quiz->id, $values, has_capability('moodle/site:config', \context_system::instance()));
        return ['config' => json_encode($saved)];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['config' => new external_value(PARAM_RAW, 'JSON settings in effect')]);
    }
}
