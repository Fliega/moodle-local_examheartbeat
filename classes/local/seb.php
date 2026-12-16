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

namespace local_examheartbeat\local;

/**
 * Knows whether a quiz is meant to be taken in Safe Exam Browser.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class seb {
    /** @var bool[] Answers per quiz, kept for the length of a request. */
    private static array $cache = [];

    /**
     * Whether Moodle's Safe Exam Browser access rule is switched on for a quiz.
     *
     * @param int $quizid Quiz id.
     * @return bool False as well when the access rule is not installed.
     */
    public static function required(int $quizid): bool {
        global $DB;
        if (isset(self::$cache[$quizid])) {
            return self::$cache[$quizid];
        }
        $required = false;
        if ($DB->get_manager()->table_exists('quizaccess_seb_quizsettings')) {
            $required = (int) $DB->get_field('quizaccess_seb_quizsettings', 'requiresafeexambrowser', ['quizid' => $quizid]) > 0;
        }
        self::$cache[$quizid] = $required;
        return $required;
    }
}
