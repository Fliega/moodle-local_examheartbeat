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

namespace local_examheartbeat\task;

use local_examheartbeat\local\quiz_data;
use local_examheartbeat\local\screenshots;

/**
 * Removes old screenshots and timeline data.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_task extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_cleanup', 'local_examheartbeat');
    }

    /**
     * Deletes data older than the retention settings.
     */
    public function execute(): void {
        global $DB;
        $now = time();
        $shotdays = (int) get_config('local_examheartbeat', 'shotretention');
        if ($shotdays > 0) {
            screenshots::purge($now - $shotdays * DAYSECS);
        }
        $days = (int) get_config('local_examheartbeat', 'dataretention');
        if ($days > 0) {
            $cutoff = $now - $days * DAYSECS;
            $DB->delete_records_select('local_examheartbeat_event', 'timecreated < :c', ['c' => $cutoff]);
            $DB->delete_records_select(
                'local_examheartbeat_alert',
                'timecreated < :c AND timemodified < :m',
                ['c' => $cutoff, 'm' => $cutoff]
            );
            $DB->delete_records_select('local_examheartbeat_stat', 'timeminute < :c', ['c' => $cutoff]);
            // Also attempts that were never submitted: they hold the same network address and device details.
            $DB->delete_records_select('local_examheartbeat_session', 'timemodified < :c', ['c' => $cutoff]);
            $DB->delete_records_select('local_examheartbeat_command', 'timecreated < :c', ['c' => $cutoff]);
            $DB->delete_records_select('local_examheartbeat_share', 'expires < :c', ['c' => $cutoff]);
        }
        $notedays = (int) get_config('local_examheartbeat', 'noteretention');
        if ($notedays > 0) {
            // The history of a deleted incident goes with the orphans below.
            $DB->delete_records_select('local_examheartbeat_note', 'timemodified < :c', ['c' => $now - $notedays * DAYSECS]);
        }
        $DB->delete_records_select('local_examheartbeat_stat', 'timeminute < :c', ['c' => $now - 2 * DAYSECS]);
        quiz_data::purge_orphans();
    }
}
