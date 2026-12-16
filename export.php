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
 * Downloads: sessions, events, alerts and incidents as CSV, and the report as Markdown or HTML.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/csvlib.class.php');

$cmid = required_param('cmid', PARAM_INT);
$type = optional_param('type', 'sessions', PARAM_ALPHA);
$format = optional_param('format', 'md', PARAM_ALPHA);
$anon = optional_param('anon', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
$quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);

use local_examheartbeat\local\access;
use local_examheartbeat\local\logic;

/**
 * Stops spreadsheets from running a cell as a formula.
 *
 * @param mixed $value Cell value.
 * @return mixed
 */
$safe = static function ($value) {
    if (is_string($value) && $value !== '' && strpos("=+-@\t\r", $value[0]) !== false) {
        return "'" . $value;
    }
    return $value;
};
$stamp = static fn($t) => $t ? userdate((int) $t, '%Y-%m-%d %H:%M:%S') : '';
$base = clean_filename(format_string($quiz->name) . '-' . $type);
$allowed = null;

if ($type === 'report') {
    require_capability('local/examheartbeat:report', $context);
    $allowed = access::allowed_userids($cm, $context);
    $data = \local_examheartbeat\local\report::build($quiz, $cm, $allowed, time());
    if ($anon) {
        $data = \local_examheartbeat\local\report::anonymise($data);
    }
    $blocks = \local_examheartbeat\local\report_format::blocks($data);
    if ($format === 'html') {
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $base . '.html"');
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . s(format_string($quiz->name)) . '</title></head><body>';
        echo \local_examheartbeat\local\report_format::html($blocks, true) . '</body></html>';
    } else {
        header('Content-Type: text/markdown; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $base . '.md"');
        echo \local_examheartbeat\local\report_format::markdown($blocks);
    }
    exit;
}

require_capability('local/examheartbeat:view', $context);
$allowed = access::allowed_userids($cm, $context);
[$restrict, $rparams] = access::restrict_sql($allowed, 'userid');
$writer = new csv_export_writer();
$writer->set_filename($base);
$quizid = (int) $quiz->id;

switch ($type) {
    case 'events':
        $writer->add_data(['time', 'learner', 'type', 'severity', 'detail', 'by', 'ip']);
        $rows = $DB->get_recordset_select(
            'local_examheartbeat_event',
            'quizid = :q' . $restrict,
            ['q' => $quizid] + $rparams,
            'id ASC'
        );
        $names = [];
        foreach ($rows as $row) {
            $names[(int) $row->userid] = $names[(int) $row->userid]
                ?? (access::names([(int) $row->userid])[(int) $row->userid] ?? '');
            $writer->add_data([
                $stamp($row->timecreated), $anon ? $row->userid : $safe($names[(int) $row->userid]), $row->type, $row->severity,
                $safe($row->detail), $row->actorid ?: '', $anon ? '' : $row->ip,
            ]);
        }
        $rows->close();
        break;
    case 'alerts':
        require_capability('local/examheartbeat:view', $context);
        $writer->add_data(['created', 'learner', 'type', 'severity', 'status', 'count', 'note']);
        $rows = $DB->get_records_select(
            'local_examheartbeat_alert',
            'quizid = :q' . $restrict,
            ['q' => $quizid] + $rparams,
            'id ASC'
        );
        $names = access::names(array_column($rows, 'userid'));
        foreach ($rows as $row) {
            $writer->add_data([
                $stamp($row->timecreated), $anon
                    ? $row->userid
                    : $safe($names[(int) $row->userid] ?? ''), $row->type, $row->severity,
                $row->status, $row->cnt, $safe($row->note),
            ]);
        }
        break;
    case 'incidents':
        require_capability('local/examheartbeat:view', $context);
        $writer->add_data([
            'occurred', 'learner', 'category', 'severity', 'status', 'showstopper', 'escalated to', 'where', 'summary',
            'detail', 'resolution', 'resolved', 'author',
        ]);
        foreach (\local_examheartbeat\local\notes::all($quizid, $allowed) as $n) {
            $writer->add_data([
                $stamp($n['occurred']), $anon ? $n['userid'] : $safe($n['name']), $n['category'], $n['severity'], $n['status'],
                $n['showstopper'] ? 1 : 0, $safe($n['escalatedto']), $safe($n['location']), $safe($n['summary']),
                $safe($n['detail']), $safe($n['resolution']), $stamp($n['resolved']), $safe($n['author']),
            ]);
        }
        break;
    default:
        $writer->add_data([
            'learner', 'attempt', 'status', 'started', 'last heartbeat', 'answered', 'questions', 'risk', 'ip', 'device', 'seb',
            'seb version', 'own device', 'battery', 'latency ms', 'tab switches', 'focus losses', 'copies', 'pastes', 'ip changes',
            'reloads', 'restarts', 'stalls',
        ]);
        $rows = $DB->get_records_select(
            'local_examheartbeat_session',
            'quizid = :q' . $restrict,
            ['q' => $quizid] + $rparams,
            'timestart ASC'
        );
        $names = access::names(array_column($rows, 'userid'));
        foreach ($rows as $row) {
            $writer->add_data([
                $anon
                    ? $row->userid
                    : $safe($names[(int) $row->userid] ?? ''), $row->attemptid, $row->status, $stamp($row->timestart),
                $stamp($row->lastbeat), $row->answered, $row->totalq, $row->risk, $anon ? '' : $row->lastip,
                logic::ua_label((string) $row->useragent), $row->seb, $row->sebver, $row->byod, $row->battery, $row->latency,
                $row->tabswitches, $row->focuslosses, $row->copies, $row->pastes, $row->ipchanges, $row->reloads,
                $row->restarts, $row->stalls,
            ]);
        }
}
$writer->download_file();
