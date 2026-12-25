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

namespace local_examheartbeat;

use local_examheartbeat\local\config_manager;
use local_examheartbeat\local\events;
use local_examheartbeat\local\logic;
use local_examheartbeat\local\overrides;
use local_examheartbeat\local\quiz_data;
use local_examheartbeat\local\rules;
use local_examheartbeat\local\sessions;

/**
 * Reacts to quiz events so the dashboard knows when attempts start and end.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * A quiz was deleted: nothing recorded about it is kept.
     *
     * @param \core\event\course_module_deleted $event The event.
     */
    public static function module_deleted(\core\event\course_module_deleted $event): void {
        if ($event->other['modulename'] === 'quiz') {
            quiz_data::purge((int) $event->other['instanceid']);
        }
    }

    /**
     * An attempt began.
     *
     * @param \mod_quiz\event\attempt_started $event The event.
     */
    public static function attempt_started(\mod_quiz\event\attempt_started $event): void {
        global $DB;
        $attempt = $DB->get_record('quiz_attempts', ['id' => $event->objectid]);
        if ($attempt && config_manager::get((int) $attempt->quiz)['enabled']) {
            sessions::ensure($attempt, time());
        }
    }

    /**
     * An attempt ended, was abandoned or was deleted.
     *
     * @param \core\event\base $event The event.
     */
    public static function attempt_ended(\core\event\base $event): void {
        global $DB;
        $now = time();
        $name = $event->eventname;
        $type = 'submitted';
        if (strpos($name, 'abandoned') !== false) {
            $type = 'abandoned';
        } else if (strpos($name, 'deleted') !== false) {
            $type = 'deleted';
        }
        $session = sessions::finish((int) $event->objectid, $type, $now);
        if ($session && $type === 'submitted') {
            $attempt = $DB->get_record('quiz_attempts', ['id' => $event->objectid]);
            $quiz = $DB->get_record('quiz', ['id' => $session->quizid]);
            if ($attempt && $quiz) {
                $limit = overrides::limits($quiz)[(int) $session->userid]['timelimit'] ?? (int) $quiz->timelimit;
                rules::on_finished($session, $attempt, $limit, $now);
            }
        }
    }

    /**
     * An attempt passed its time limit.
     *
     * @param \mod_quiz\event\attempt_becameoverdue $event The event.
     */
    public static function attempt_overdue(\mod_quiz\event\attempt_becameoverdue $event): void {
        $session = sessions::get((int) $event->objectid);
        if ($session) {
            events::log(
                (int) $session->quizid,
                (int) $session->id,
                (int) $session->userid,
                'overdue',
                logic::SEV_WARNING,
                '',
                '',
                0,
                time()
            );
        }
    }

    /**
     * A quiz override changed, perhaps from the core page.
     *
     * @param \core\event\base $event The event.
     */
    public static function override_changed(\core\event\base $event): void {
        global $DB;
        $other = $event->other;
        $userid = (int) ($event->relateduserid ?? ($other['userid'] ?? 0));
        $quizid = (int) ($other['quizid'] ?? 0);
        if (!$userid || !$quizid) {
            return;
        }
        $session = sessions::latest_for_user($quizid, $userid);
        if ($session && $session->status !== logic::STATUS_FINISHED) {
            events::log(
                $quizid,
                (int) $session->id,
                $userid,
                'override_changed',
                logic::SEV_INFO,
                '',
                '',
                (int) $event->userid,
                time()
            );
        }
    }
}
