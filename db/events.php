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

/**
 * Event observers for the Exam Heartbeat plugin.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\core\event\course_module_deleted',
        'callback' => '\local_examheartbeat\observer::module_deleted',
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_started',
        'callback' => '\local_examheartbeat\observer::attempt_started',
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_submitted',
        'callback' => '\local_examheartbeat\observer::attempt_ended',
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_abandoned',
        'callback' => '\local_examheartbeat\observer::attempt_ended',
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_deleted',
        'callback' => '\local_examheartbeat\observer::attempt_ended',
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_becameoverdue',
        'callback' => '\local_examheartbeat\observer::attempt_overdue',
    ],
    [
        'eventname' => '\mod_quiz\event\user_override_created',
        'callback' => '\local_examheartbeat\observer::override_changed',
    ],
    [
        'eventname' => '\mod_quiz\event\user_override_updated',
        'callback' => '\local_examheartbeat\observer::override_changed',
    ],
    [
        'eventname' => '\mod_quiz\event\user_override_deleted',
        'callback' => '\local_examheartbeat\observer::override_changed',
    ],
];
