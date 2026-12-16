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

use local_examheartbeat\local\config_manager;
use local_examheartbeat\local\logic;
use local_examheartbeat\local\rules;

/**
 * Finds learners who stopped sending heartbeats and raises time based alerts.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class evaluate_task extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_evaluate', 'local_examheartbeat');
    }

    /**
     * Evaluates every quiz that has a live session.
     */
    public function execute(): void {
        global $DB;
        $now = time();
        $quizids = $DB->get_fieldset_sql(
            'SELECT DISTINCT quizid FROM {local_examheartbeat_session} WHERE status <> :finished',
            ['finished' => logic::STATUS_FINISHED]
        );
        foreach ($quizids as $quizid) {
            config_manager::reset();
            rules::evaluate_quiz((int) $quizid, $now);
            rules::notify_teachers((int) $quizid, $now);
        }
        rules::notify_ended($now);
        // Live frames nobody watches any more.
        \local_examheartbeat\local\live::purge($now);
    }
}
