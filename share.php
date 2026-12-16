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
 * Read only exam report for people without an account, reached with a secret link.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

require_once(__DIR__ . '/../../config.php');

$token = optional_param('t', '', PARAM_ALNUM);
$now = time();

header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
header('Content-Type: text/html; charset=utf-8');

$link = \local_examheartbeat\local\share::resolve($token, $now);
if (!$link) {
    http_response_code(404);
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>' .
        s(get_string(
            'sharegone',
            'local_examheartbeat'
        )) . '</title></head><body style="font:16px system-ui;margin:3rem auto;max-width:34rem">' .
        '<h1>' . s(get_string('sharegone', 'local_examheartbeat')) . '</h1><p>' .
        s(get_string('sharegone_desc', 'local_examheartbeat')) . '</p></body></html>';
    exit;
}

$quiz = $DB->get_record('quiz', ['id' => $link->quizid], '*', MUST_EXIST);
$cm = get_coursemodule_from_instance('quiz', $quiz->id, 0, false, MUST_EXIST);
$data = \local_examheartbeat\local\report::build($quiz, $cm, null, $now);
if ($link->anonymise) {
    $data = \local_examheartbeat\local\report::anonymise($data);
}
$blocks = \local_examheartbeat\local\report_format::blocks($data);
echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta ' .
    'name="viewport" content="width=device-width,initial-scale=1">' .
    '<meta name="robots" content="noindex,nofollow"><title>' . s(get_string(
        'rep_title',
        'local_examheartbeat',
        format_string($quiz->name)
    )) .
    '</title></head><body style="margin:0;padding:24px;background:#f7f9fb">' .
    \local_examheartbeat\local\report_format::html($blocks, true) .
    '<p style="text-align:center;color:#64748b;font:12px system-ui;margin-top:32px">' .
    s(get_string('sharefooter', 'local_examheartbeat')) . '</p></body></html>';
