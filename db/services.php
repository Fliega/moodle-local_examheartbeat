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
 * Web service functions for the Exam Heartbeat plugin.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_examheartbeat_beat' => [
        'classname' => \local_examheartbeat\external\beat::class,
        'description' => 'Heartbeat from a learner attempting a quiz; returns pending messages and commands.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'local_examheartbeat_ack_command' => [
        'classname' => \local_examheartbeat\external\ack_command::class,
        'description' => 'A learner acknowledges a message from the proctor.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'local_examheartbeat_upload_screenshot' => [
        'classname' => \local_examheartbeat\external\upload_screenshot::class,
        'description' => 'Stores a screenshot the learner agreed to share.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'local_examheartbeat_upload_live_frame' => [
        'classname' => \local_examheartbeat\external\upload_live_frame::class,
        'description' => 'Replaces the live screen frame while a proctor is watching. Frames are not kept.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'local_examheartbeat_get_live_frame' => [
        'classname' => \local_examheartbeat\external\get_live_frame::class,
        'description' => 'The newest live screen frame of a learner, for the proctor dashboard.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'local/examheartbeat:viewscreens',
    ],
    'local_examheartbeat_screen_beat' => [
        'classname' => \local_examheartbeat\external\screen_beat::class,
        'description' => 'The separate screen sharing window reports its state and picks up requests.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'local_examheartbeat_rtc_learner' => [
        'classname' => \local_examheartbeat\external\rtc_learner::class,
        'description' => 'The learner\'s browser offers a live video of the shared screen and picks up the answer.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'local_examheartbeat_rtc_viewer' => [
        'classname' => \local_examheartbeat\external\rtc_viewer::class,
        'description' => 'A proctor starts, answers or stops a live video of a learner\'s shared screen.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'local/examheartbeat:viewscreens',
    ],
    'local_examheartbeat_poll' => [
        'classname' => \local_examheartbeat\external\poll::class,
        'description' => 'Live snapshot of a quiz for the proctor dashboard.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'local/examheartbeat:view',
    ],
    'local_examheartbeat_get_session' => [
        'classname' => \local_examheartbeat\external\get_session::class,
        'description' => 'Everything about one monitored attempt: timeline, screens, overrides and roles.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'local/examheartbeat:view',
    ],
    'local_examheartbeat_execute_action' => [
        'classname' => \local_examheartbeat\external\execute_action::class,
        'description' => 'Runs a proctor action: message, lock, extra time, override, role, alert handling.',
        'type' => 'write',
        'ajax' => true,
    ],
    'local_examheartbeat_save_config' => [
        'classname' => \local_examheartbeat\external\save_config::class,
        'description' => 'Saves the monitoring thresholds of a quiz.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/examheartbeat:configure',
    ],
    'local_examheartbeat_list_messages' => [
        'classname' => \local_examheartbeat\external\list_messages::class,
        'description' => 'Messages sent to learners, with delivery and acknowledgement counts.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'local/examheartbeat:message',
    ],
    'local_examheartbeat_save_note' => [
        'classname' => \local_examheartbeat\external\save_note::class,
        'description' => 'Creates or updates an incident note about a learner or the whole exam.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/examheartbeat:annotate',
    ],
    'local_examheartbeat_list_notes' => [
        'classname' => \local_examheartbeat\external\list_notes::class,
        'description' => 'Lists the incident notes of a quiz, or the history of one note.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'local/examheartbeat:view',
    ],
    'local_examheartbeat_get_report' => [
        'classname' => \local_examheartbeat\external\get_report::class,
        'description' => 'Builds the exam report: availability, exceptions, outcomes and statistics.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'local/examheartbeat:report',
    ],
    'local_examheartbeat_share_report' => [
        'classname' => \local_examheartbeat\external\share_report::class,
        'description' => 'Emails the exam report or creates and revokes a read only share link.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/examheartbeat:share',
    ],
];
