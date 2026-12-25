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
 * The exam dashboard: one place for watching, messaging, overriding, annotating and reporting.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$open = optional_param('open', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('local/examheartbeat:view', $context);
$quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);

$url = new moodle_url('/local/examheartbeat/monitor.php', ['cmid' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('embedded');
$PAGE->set_title(get_string('monitortitle', 'local_examheartbeat', format_string($quiz->name)));
$PAGE->add_body_class('ehb-page');
if (method_exists($PAGE, 'set_show_navigation_footer')) {
    // The course navigation of Moodle 5.3 would lie over the wall and the alerts.
    $PAGE->set_show_navigation_footer(false);
}

$caps = [];
foreach (['view', 'message', 'override', 'viewscreens', 'configure', 'annotate', 'report', 'share'] as $name) {
    $caps[$name] = has_capability('local/examheartbeat:' . $name, $context);
}
$roles = [];
foreach (\local_examheartbeat\local\overrides::grantable_roles($context) as $id => $name) {
    $roles[] = ['id' => (int) $id, 'name' => $name];
}
$caps['siteconfig'] = has_capability('moodle/site:config', context_system::instance());
$cfg = \local_examheartbeat\local\config_manager::get((int) $quiz->id);

$config = [
    'cmid' => (int) $cm->id,
    'quizid' => (int) $quiz->id,
    'name' => format_string($quiz->name, true, ['escape' => false]),
    'course' => format_string($course->shortname, true, ['escape' => false]),
    'interval' => 5,
    'caps' => $caps,
    'roles' => $roles,
    'config' => $cfg,
    'categories' => \local_examheartbeat\local\notes::CATEGORIES,
    'alerttypes' => \local_examheartbeat\local\alerts::TYPES,
    'urls' => [
        'course' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
        'quiz' => (new moodle_url('/mod/quiz/view.php', ['id' => $cm->id]))->out(false),
        'overrides' => (new moodle_url('/mod/quiz/overrides.php', ['cmid' => $cm->id, 'mode' => 'user']))->out(false),
        'results' => (new moodle_url('/mod/quiz/report.php', ['id' => $cm->id, 'mode' => 'overview']))->out(false),
        'ops' => (new moodle_url('/local/examheartbeat/index.php'))->out(false),
        'export' => (new moodle_url('/local/examheartbeat/export.php', ['cmid' => $cm->id]))->out(false),
        'gallery' => $caps['viewscreens']
            ? (new moodle_url('/local/examheartbeat/screenshots.php', ['cmid' => $cm->id]))->out(false)
            : '',
    ],
    'open' => $open,
    'userid' => (int) $USER->id,
    'strings' => \local_examheartbeat\local\strings::monitor(),
];
// The settings are large, so they travel in a data attribute and only the id goes through js_call_amd.
$PAGE->requires->js_call_amd('local_examheartbeat/monitor', 'init', [['cmid' => (int) $cm->id]]);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_examheartbeat/monitor', [
    'name' => format_string($quiz->name, true, ['escape' => false]),
    'course' => format_string($course->fullname, true, ['escape' => false]),
    'courseurl' => $config['urls']['course'],
    'opsurl' => $config['urls']['ops'],
    'canconfigure' => $caps['configure'],
    'canreport' => $caps['report'],
    'canannotate' => $caps['annotate'],
    'canmessage' => $caps['message'],
    'learnersurl' => ($caps['report'] || $caps['viewscreens'])
        ? (new moodle_url('/local/examheartbeat/learners.php', ['cmid' => $cm->id]))->out(false)
        : '',
    'configjson' => json_encode($config),
]);
echo $OUTPUT->footer();
