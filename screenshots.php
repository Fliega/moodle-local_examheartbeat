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
 * All screenshots of one learner's attempt, and ZIP downloads for one learner or the whole quiz.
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
use local_examheartbeat\local\screenshots;

$cmid = required_param('cmid', PARAM_INT);
$sessionid = optional_param('session', 0, PARAM_INT);
$userid = optional_param('user', 0, PARAM_INT);
$zip = optional_param('zip', 0, PARAM_BOOL);
$page = optional_param('page', 0, PARAM_INT);
$perpage = 48;

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('local/examheartbeat:viewscreens', $context);
$quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
$allowed = access::allowed_userids($cm, $context);
$now = time();
if (!$sessionid && $userid) {
    // From the dashboard: the learner's newest attempt.
    $sessionid = (int) access::require_session((int) $quiz->id, $userid, $allowed)->id;
}

if ($zip) {
    require_sesskey();
    core_php_time_limit::raise(900);
    raise_memory_limit(MEMORY_EXTRA);
    $sessions = $sessionid
        ? [learner_report::require_session((int) $quiz->id, $sessionid, $allowed)]
        : learner_report::sessions((int) $quiz->id, $allowed);
    $names = access::names(array_column($sessions, 'userid'));
    $dir = make_request_directory();
    $path = $dir . '/screenshots.zip';
    $count = screenshots::zip($sessions, $names, $path);
    foreach ($sessions as $s) {
        events::log(
            (int) $quiz->id,
            (int) $s->id,
            (int) $s->userid,
            'screens_downloaded',
            logic::SEV_INFO,
            $sessionid ? 'learner' : 'whole quiz',
            '',
            (int) $USER->id,
            $now
        );
    }
    $label = $sessionid ? ($names[(int) reset($sessions)->userid] ?? 'learner') : get_string('sg_all', 'local_examheartbeat');
    $filename = clean_filename(format_string($quiz->name, true, ['escape' => false]) . ' - ' . $label . ' - screenshots') . '.zip';
    if (!$count) {
        redirect(
            new moodle_url('/local/examheartbeat/learners.php', ['cmid' => $cm->id]),
            get_string('js_noshots', 'local_examheartbeat'),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }
    send_temp_file($path, $filename);
}

if (!$sessionid) {
    redirect(new moodle_url('/local/examheartbeat/learners.php', ['cmid' => $cm->id]));
}

$session = learner_report::require_session((int) $quiz->id, $sessionid, $allowed);
$total = $DB->count_records('local_examheartbeat_shot', ['sessionid' => $session->id]);
$shots = screenshots::for_session($session, $page * $perpage, $perpage);
$name = access::names([(int) $session->userid])[(int) $session->userid] ?? '?';

$url = new moodle_url('/local/examheartbeat/screenshots.php', ['cmid' => $cm->id, 'session' => $session->id]);
$PAGE->set_url($url, ['page' => $page]);
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$title = get_string('sg_title', 'local_examheartbeat', (object) ['name' => $name, 'quiz' => format_string($quiz->name)]);
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname));

echo $OUTPUT->header();
echo $OUTPUT->heading($title);

$buttons = html_writer::link(
    new moodle_url('/local/examheartbeat/learners.php', ['cmid' => $cm->id]),
    get_string('lr_back', 'local_examheartbeat'),
    ['class' => 'btn btn-secondary me-2 mb-2']
);
if (has_capability('local/examheartbeat:report', $context)) {
    $buttons .= html_writer::link(
        new moodle_url('/local/examheartbeat/learner.php', ['cmid' => $cm->id, 'session' => $session->id]),
        get_string('lr_open', 'local_examheartbeat'),
        ['class' => 'btn btn-secondary me-2 mb-2']
    );
}
if ($total) {
    $buttons .= html_writer::link(
        new moodle_url($url, ['zip' => 1, 'sesskey' => sesskey()]),
        get_string('sg_zip', 'local_examheartbeat', $total),
        ['class' => 'btn btn-primary me-2 mb-2']
    );
}
echo html_writer::div($buttons, 'mb-3');
echo fmt::expiry_notice((int) $quiz->id, $now);

if (!$total) {
    echo $OUTPUT->notification(get_string('js_noshots', 'local_examheartbeat'), \core\output\notification::NOTIFY_INFO, false);
    echo $OUTPUT->footer();
    die();
}

echo html_writer::tag('p', s(get_string('sg_intro', 'local_examheartbeat', (object) [
    'total' => $total,
    'from' => fmt::when((int) reset($shots)['time']),
    'attempt' => (int) $session->attemptno,
])), ['class' => 'text-muted']);
// The whole attempt as a timeline, then every screenshot as a grid, page by page.
echo html_writer::tag('h3', get_string('js_shottimeline', 'local_examheartbeat'), ['class' => 'h5']);
echo fmt::timeline(screenshots::for_session($session));
echo $OUTPUT->paging_bar($total, $page, $perpage, $url);

$cards = '';
foreach ($shots as $shot) {
    $caption = userdate($shot['time'], get_string('strftimedatetimeaccurate', 'core_langconfig'))
        . ' · ' . fmt::str('js_shot_' . $shot['reason']);
    $img = html_writer::empty_tag('img', [
        'src' => $shot['url'],
        'alt' => $caption,
        'loading' => 'lazy',
        'class' => 'img-fluid border rounded',
    ]);
    $cards .= html_writer::tag(
        'figure',
        html_writer::link($shot['url'], $img, ['target' => '_blank', 'rel' => 'noopener'])
            . html_writer::tag('figcaption', s($caption), ['class' => 'small text-muted mt-1']),
        ['class' => 'col-12 col-sm-6 col-lg-4 col-xl-3 mb-3']
    );
}
echo html_writer::div($cards, 'row gx-3 ehb-gallery');
echo $OUTPUT->paging_bar($total, $page, $perpage, $url);
echo $OUTPUT->footer();
