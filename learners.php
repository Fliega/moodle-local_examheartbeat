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
 * Every monitored attempt of a quiz, with links to the learner report and the screenshots. Works at any time after the exam.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_examheartbeat\local\access;
use local_examheartbeat\local\learner_report;
use local_examheartbeat\local\learner_report_format as fmt;

$cmid = required_param('cmid', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('local/examheartbeat:view', $context);
$quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
$canreport = has_capability('local/examheartbeat:report', $context);
$canscreens = has_capability('local/examheartbeat:viewscreens', $context);

$url = new moodle_url('/local/examheartbeat/learners.php', ['cmid' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('lr_listtitle', 'local_examheartbeat', format_string($quiz->name)));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->add_body_class('ehb-page-learners');

$allowed = access::allowed_userids($cm, $context);
$roster = learner_report::roster($quiz, $allowed);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('lr_listtitle', 'local_examheartbeat', format_string($quiz->name)));

$buttons = html_writer::link(
    new moodle_url('/local/examheartbeat/monitor.php', ['cmid' => $cm->id]),
    get_string('openmonitor', 'local_examheartbeat'),
    ['class' => 'btn btn-secondary me-2 mb-2']
);
if ($canreport) {
    $buttons .= html_writer::link(
        new moodle_url('/local/examheartbeat/monitor.php', ['cmid' => $cm->id, 'open' => 'report']),
        get_string('openreport', 'local_examheartbeat'),
        ['class' => 'btn btn-secondary me-2 mb-2']
    );
}
$totalshots = array_sum(array_column($roster, 'shots'));
if ($canscreens && $totalshots) {
    $buttons .= html_writer::link(
        new moodle_url('/local/examheartbeat/screenshots.php', ['cmid' => $cm->id, 'zip' => 1, 'sesskey' => sesskey()]),
        get_string('sg_zipall', 'local_examheartbeat', $totalshots),
        ['class' => 'btn btn-primary me-2 mb-2']
    );
}
echo html_writer::div($buttons, 'mb-3');

if ($canscreens) {
    echo fmt::expiry_notice((int) $quiz->id, time());
}
echo html_writer::tag('p', s(get_string('lr_listintro', 'local_examheartbeat')), ['class' => 'text-muted']);

if (!$roster) {
    echo $OUTPUT->notification(get_string('lr_none', 'local_examheartbeat'), \core\output\notification::NOTIFY_INFO, false);
    echo $OUTPUT->footer();
    die();
}

echo html_writer::empty_tag('input', [
    'type' => 'search',
    'class' => 'form-control mb-3',
    'id' => 'ehb-lr-filter',
    'placeholder' => get_string('js_search', 'local_examheartbeat'),
    'aria-label' => get_string('js_search', 'local_examheartbeat'),
    'style' => 'max-width:320px',
]);

$table = new html_table();
$table->attributes['class'] = 'generaltable table-sm ehb-lr-roster';
$table->id = 'ehb-lr-roster';
$table->head = [
    get_string('js_learner', 'local_examheartbeat'),
    get_string('lr_attempt', 'local_examheartbeat'),
    get_string('js_status', 'local_examheartbeat'),
    get_string('js_started', 'local_examheartbeat'),
    get_string('lr_used', 'local_examheartbeat'),
    get_string('lr_grade', 'local_examheartbeat'),
    get_string('js_risk', 'local_examheartbeat'),
    get_string('js_alerts', 'local_examheartbeat'),
    get_string('js_incidents', 'local_examheartbeat'),
    get_string('js_screens', 'local_examheartbeat'),
    get_string('js_device', 'local_examheartbeat'),
    '',
];
foreach ($roster as $r) {
    $links = [];
    if ($canreport) {
        $links[] = html_writer::link(
            new moodle_url('/local/examheartbeat/learner.php', ['cmid' => $cm->id, 'session' => $r['session']]),
            get_string('lr_open', 'local_examheartbeat')
        );
    }
    $shots = (string) $r['shots'];
    if ($canscreens && $r['shots']) {
        $shots = html_writer::link(
            new moodle_url('/local/examheartbeat/screenshots.php', ['cmid' => $cm->id, 'session' => $r['session']]),
            $r['shots']
        );
    }
    $alerts = (string) $r['alerts'];
    if ($r['maxsev'] >= 3) {
        $alerts = html_writer::span($r['alerts'], 'badge bg-danger');
    } else if ($r['maxsev'] == 2) {
        $alerts = html_writer::span($r['alerts'], 'badge bg-warning text-dark');
    }
    $table->data[] = [
        s($r['name']),
        $r['attemptno'],
        s(fmt::state($r['state'])),
        s(fmt::when($r['started'])),
        $r['used'] ? s(format_time($r['used'])) : '–',
        s($r['grade'] !== '' ? $r['grade'] : '–'),
        $r['risk'],
        $alerts,
        $r['incidents'],
        $shots,
        s($r['device'] . ($r['seb'] ? ' · SEB' : '')),
        implode(' ', $links),
    ];
}
echo html_writer::table($table);

$PAGE->requires->js_amd_inline("(function() {
    var input = document.getElementById('ehb-lr-filter');
    var table = document.getElementById('ehb-lr-roster');
    if (!input || !table) { return; }
    input.addEventListener('input', function() {
        var q = input.value.toLowerCase();
        table.querySelectorAll('tbody tr').forEach(function(tr) {
            tr.hidden = q !== '' && tr.textContent.toLowerCase().indexOf(q) === -1;
        });
    });
})();");

echo $OUTPUT->footer();
