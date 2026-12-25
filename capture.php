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
 * The separate screen sharing window. It holds the shared screen for the whole attempt, so moving between quiz pages
 * does not end the sharing. It takes the screenshots and serves the live view.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_examheartbeat\local\config_manager;
use local_examheartbeat\local\live;
use local_examheartbeat\local\notice;
use local_examheartbeat\local\screenshots;
use local_examheartbeat\local\strings;

$attemptid = required_param('attempt', PARAM_INT);
$attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid, 'userid' => $USER->id], '*', MUST_EXIST);
[$course, $cm] = get_course_and_cm_from_instance($attempt->quiz, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/quiz:attempt', $context);
$cfg = config_manager::get((int) $attempt->quiz);

$PAGE->set_url(new moodle_url('/local/examheartbeat/capture.php', ['attempt' => $attempt->id]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('popup');
$PAGE->set_title(get_string('stu_capture_title', 'local_examheartbeat'));
$PAGE->add_body_class('ehb-capture-page');

$strings = strings::student();
$strings['stu_consent'] = notice::consent($cfg, screenshots::retention_days());

echo $OUTPUT->header();
if ($attempt->state !== 'inprogress' || !$cfg['enabled']) {
    echo $OUTPUT->notification(
        get_string('stu_capture_done', 'local_examheartbeat'),
        \core\output\notification::NOTIFY_INFO,
        false
    );
    echo $OUTPUT->footer();
    die();
}
echo html_writer::div('', '', [
    'id' => 'ehb-beacon-config',
    'hidden' => 'hidden',
    'data-config' => json_encode([
        'role' => 'capture',
        'interval' => $cfg['interval'],
        'screenmode' => $cfg['screenmode'],
        'shotinterval' => $cfg['shotinterval'],
        'screenshots' => $cfg['screenshots'],
        'liveview' => $cfg['liveview'],
        'cameramode' => 0,
        'ice' => live::ice_servers(),
        'quiz' => format_string($cm->name, true, ['escape' => false]),
        'strings' => $strings,
    ]),
]);
$PAGE->requires->js_call_amd('local_examheartbeat/beacon', 'init', [['attemptid' => (int) $attempt->id]]);
echo $OUTPUT->footer();
