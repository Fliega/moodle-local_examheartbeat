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
 * Report on one learner's monitored attempt: attempt, integrity, device, alerts, incidents, interventions,
 * screenshots and the full timeline. Downloadable as one self contained HTML file.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_examheartbeat\local\access;
use local_examheartbeat\local\events;
use local_examheartbeat\local\learner_report;
use local_examheartbeat\local\learner_report_format as fmt;
use local_examheartbeat\local\logic;

$cmid = required_param('cmid', PARAM_INT);
$sessionid = required_param('session', PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('local/examheartbeat:report', $context);
$quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
$canscreens = has_capability('local/examheartbeat:viewscreens', $context);

$allowed = access::allowed_userids($cm, $context);
$session = learner_report::require_session((int) $quiz->id, $sessionid, $allowed);
$now = time();

if ($download === 'html') {
    require_sesskey();
    $withimages = $canscreens && optional_param('images', 1, PARAM_BOOL);
    core_php_time_limit::raise(300);
    raise_memory_limit(MEMORY_EXTRA);
    $data = learner_report::build($quiz, $session, $withimages, $now);
    $body = fmt::html($data, ['embed' => true, 'cmid' => (int) $cm->id, 'canscreens' => $withimages]);
    events::log(
        (int) $quiz->id,
        (int) $session->id,
        (int) $session->userid,
        'learner_report_downloaded',
        logic::SEV_INFO,
        $withimages ? 'with screenshots' : 'without screenshots',
        '',
        (int) $USER->id,
        $now
    );
    $name = clean_filename(
        format_string($quiz->name) . ' - ' . $data['learner']['name'] . ' - attempt ' . $data['attempt']['number']
    );
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '.html"');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . s($name) . '</title><style>'
        . 'body{font-family:system-ui,sans-serif;margin:24px;color:#1d2125}'
        . 'table{border-collapse:collapse;width:100%;margin-bottom:12px}'
        . 'th,td{border:1px solid #dee2e6;padding:4px 8px;text-align:left;vertical-align:top;font-size:14px}'
        . '.text-muted{color:#6a737b}.small{font-size:12px}'
        . '</style></head><body>' . $body . '</body></html>';
    exit;
}

$url = new moodle_url('/local/examheartbeat/learner.php', ['cmid' => $cm->id, 'session' => $session->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_heading(format_string($course->fullname));

// The page shows the newest screenshots as thumbnails, the gallery has them all.
$data = learner_report::build($quiz, $session, $canscreens, $now);
$PAGE->set_title(get_string('lr_title', 'local_examheartbeat', (object) [
    'name' => $data['learner']['name'],
    'quiz' => format_string($quiz->name),
]));
$preview = $data;
$preview['shots'] = array_slice($data['shots'], -24);

echo $OUTPUT->header();
$buttons = html_writer::link(
    new moodle_url('/local/examheartbeat/learners.php', ['cmid' => $cm->id]),
    get_string('lr_back', 'local_examheartbeat'),
    ['class' => 'btn btn-secondary me-2 mb-2']
);
$buttons .= html_writer::link(
    new moodle_url($url, ['download' => 'html', 'sesskey' => sesskey()]),
    get_string($canscreens && $data['shotcount'] ? 'lr_download_images' : 'lr_download', 'local_examheartbeat'),
    ['class' => 'btn btn-primary me-2 mb-2']
);
if ($canscreens && $data['shotcount']) {
    $buttons .= html_writer::link(
        new moodle_url($url, ['download' => 'html', 'images' => 0, 'sesskey' => sesskey()]),
        get_string('lr_download', 'local_examheartbeat'),
        ['class' => 'btn btn-secondary me-2 mb-2']
    );
    $buttons .= html_writer::link(
        new moodle_url('/local/examheartbeat/screenshots.php', ['cmid' => $cm->id, 'session' => $session->id, 'zip' => 1,
            'sesskey' => sesskey()]),
        get_string('sg_zip', 'local_examheartbeat', $data['shotcount']),
        ['class' => 'btn btn-secondary me-2 mb-2']
    );
}
$buttons .= html_writer::link(
    new moodle_url('/mod/quiz/review.php', ['attempt' => $session->attemptid]),
    get_string('lr_review', 'local_examheartbeat'),
    ['class' => 'btn btn-secondary me-2 mb-2']
);
echo html_writer::div($buttons, 'mb-3 d-print-none');
if ($canscreens) {
    echo fmt::expiry_notice((int) $quiz->id, $now);
}
if ($canscreens && $data['shots']) {
    echo html_writer::tag('h3', get_string('js_shottimeline', 'local_examheartbeat'), ['class' => 'h5']);
    echo fmt::timeline($data['shots']);
}
echo fmt::html($preview, [
    'canscreens' => $canscreens,
    'galleryurl' => $data['shotcount']
        ? new moodle_url('/local/examheartbeat/screenshots.php', ['cmid' => $cm->id, 'session' => $session->id])
        : null,
]);
echo $OUTPUT->footer();
