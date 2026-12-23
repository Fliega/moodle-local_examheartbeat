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
 * Removes what was recorded about quizzes that no longer exist.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_data {
    /** @var string[] Tables with a quiz id. */
    private const TABLES = ['config', 'session', 'event', 'alert', 'command', 'shot', 'stat', 'note', 'share'];

    /** @var string[][] Tables that belong to a row of another table: the column and the other table. */
    private const DETAILS = [
        'receipt' => ['commandid', 'command'],
        'notelog' => ['noteid', 'note'],
        'rtc' => ['sessionid', 'session'],
    ];

    /**
     * Deletes everything about one quiz. Its files go with the context of the course module.
     *
     * @param int $quizid Quiz id.
     */
    public static function purge(int $quizid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        foreach (self::DETAILS as $table => [$column, $parent]) {
            $DB->delete_records_select(
                'local_examheartbeat_' . $table,
                "$column IN (SELECT id FROM {local_examheartbeat_$parent} WHERE quizid = :quizid)",
                ['quizid' => $quizid]
            );
        }
        foreach (self::TABLES as $table) {
            $DB->delete_records('local_examheartbeat_' . $table, ['quizid' => $quizid]);
        }
        $transaction->allow_commit();
    }

    /**
     * Deletes rows whose quiz is gone, for example with its whole course, and details without their parent row.
     */
    public static function purge_orphans(): void {
        global $DB;
        foreach (self::TABLES as $table) {
            $DB->delete_records_select('local_examheartbeat_' . $table, 'quizid NOT IN (SELECT id FROM {quiz})');
        }
        foreach (self::DETAILS as $table => [$column, $parent]) {
            $DB->delete_records_select(
                'local_examheartbeat_' . $table,
                "$column NOT IN (SELECT id FROM {local_examheartbeat_$parent})"
            );
        }
    }
}
