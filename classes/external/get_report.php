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
use local_examheartbeat\local\report_format;

/**
 * Builds the exam report.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_report extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'anonymise' => new external_value(PARAM_BOOL, 'Hide learner names', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Builds the report in every format.
     *
     * @param int $cmid Course module id.
     * @param bool $anonymise Hide learner names.
     * @return array
     */
    public static function execute(int $cmid, bool $anonymise): array {
        $p = self::validate_parameters(self::execute_parameters(), compact('cmid', 'anonymise'));
        [, $cm, $quiz, $context] = access::load($p['cmid'], 'local/examheartbeat:report');
        $allowed = access::allowed_userids($cm, $context);
        $data = report::build($quiz, $cm, $allowed, time());
        if ($p['anonymise']) {
            $data = report::anonymise($data);
        }
        $blocks = report_format::blocks($data);
        return [
            'verdict' => $data['verdict']['level'],
            'html' => report_format::html($blocks),
            'markdown' => report_format::markdown($blocks),
            'data' => json_encode($data),
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'verdict' => new external_value(PARAM_ALPHA, 'smooth, minor, disrupted or compromised'),
            'html' => new external_value(PARAM_RAW, 'Report as an HTML fragment'),
            'markdown' => new external_value(PARAM_RAW, 'Report as Markdown'),
            'data' => new external_value(PARAM_RAW, 'Report as JSON'),
        ]);
    }
}
