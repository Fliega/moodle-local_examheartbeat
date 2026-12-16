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
 * Operations center: every exam the user can watch, in one place.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

require_login(null, false);

$context = context_system::instance();
$PAGE->set_url(new moodle_url('/local/examheartbeat/index.php'));
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('opscenter', 'local_examheartbeat'));
$PAGE->set_heading(get_string('opscenter', 'local_examheartbeat'));
$PAGE->add_body_class('ehb-page');

$now = time();
$data = \local_examheartbeat\local\ops_center::build((int) $USER->id, $now);
$prepare = static function (array $items) use ($now): array {
    foreach ($items as &$item) {
        $item['url'] = (new moodle_url('/local/examheartbeat/monitor.php', ['cmid' => $item['cmid']]))->out(false);
        $item['reporturl'] = (new moodle_url(
            '/local/examheartbeat/monitor.php',
            ['cmid' => $item['cmid'], 'open' => 'report']
        ))->out(false);
        $item['opentext'] = $item['timeopen'] ? userdate($item['timeopen'], get_string('strftimedatetimeshort')) : '';
        $item['closetext'] = $item['timeclose'] ? userdate($item['timeclose'], get_string('strftimedatetimeshort')) : '';
        $item['lasttext'] = $item['lastactive'] ? userdate($item['lastactive'], get_string('strftimedatetimeshort')) : '';
        $item['hascritical'] = $item['critical'] > 0;
        $item['haswarning'] = $item['warning'] > 0;
    }
    return $items;
};
$context = [
    'live' => $prepare($data['live']),
    'upcoming' => $prepare($data['upcoming']),
    'recent' => $prepare($data['recent']),
];
$context['haslive'] = !empty($context['live']);
$context['hasupcoming'] = !empty($context['upcoming']);
$context['hasrecent'] = !empty($context['recent']);
$context['hasany'] = $context['haslive'] || $context['hasupcoming'] || $context['hasrecent'];
$context['livecount'] = count($context['live']);
$context['now'] = userdate($now, get_string('strftimedatetimeshort'));

$PAGE->requires->js_call_amd('local_examheartbeat/ops', 'init', [['interval' => 20]]);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_examheartbeat/ops_center', $context);
echo $OUTPUT->footer();
