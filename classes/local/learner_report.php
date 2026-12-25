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

namespace local_examheartbeat\local;

/**
 * Everything about one learner's monitored attempt, and the list of all of them, available at any time after the exam.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learner_report {
    /**
     * Grade of an attempt on the quiz's own scale.
     *
     * @param \stdClass $quiz Quiz record.
     * @param mixed $sumgrades Attempt marks, null when not graded.
     * @return string Empty when there is no grade.
     */
    public static function grade(\stdClass $quiz, $sumgrades): string {
        if ($sumgrades === null || $sumgrades === '' || (float) $quiz->sumgrades <= 0) {
            return '';
        }
        $decimals = max(0, (int) ($quiz->decimalpoints ?? 2));
        $grade = (float) $sumgrades / (float) $quiz->sumgrades * (float) $quiz->grade;
        return format_float($grade, $decimals) . ' / ' . format_float((float) $quiz->grade, $decimals);
    }

    /**
     * Sessions of a quiz with their attempt, as loaded for the pages.
     *
     * @param int $quizid Quiz id.
     * @param int[]|null $allowed Visible learners, null for all.
     * @param int $sessionid One session only, 0 for all.
     * @return \stdClass[] Keyed by session id.
     */
    public static function sessions(int $quizid, ?array $allowed, int $sessionid = 0): array {
        global $DB;
        [$restrict, $params] = access::restrict_sql($allowed, 's.userid');
        $params['quizid'] = $quizid;
        $one = '';
        if ($sessionid) {
            $one = ' AND s.id = :sessionid';
            $params['sessionid'] = $sessionid;
        }
        return $DB->get_records_sql(
            "SELECT s.*, a.state AS astate, a.attempt AS attemptno, a.timefinish, a.sumgrades
               FROM {local_examheartbeat_session} s
               JOIN {quiz_attempts} a ON a.id = s.attemptid
              WHERE s.quizid = :quizid AND a.preview = 0 $restrict $one
           ORDER BY s.timestart ASC",
            $params
        );
    }

    /**
     * One session the viewer may see, or an exception.
     *
     * @param int $quizid Quiz id.
     * @param int $sessionid Session id.
     * @param int[]|null $allowed Visible learners.
     * @return \stdClass
     */
    public static function require_session(int $quizid, int $sessionid, ?array $allowed): \stdClass {
        $rows = self::sessions($quizid, $allowed, $sessionid);
        if (!$rows) {
            throw new \moodle_exception('nosuchsession', 'local_examheartbeat');
        }
        return reset($rows);
    }

    /**
     * One row per monitored attempt, for the learner list.
     *
     * @param \stdClass $quiz Quiz record.
     * @param int[]|null $allowed Visible learners.
     * @return array[] Sorted by learner name.
     */
    public static function roster(\stdClass $quiz, ?array $allowed): array {
        global $DB;
        $quizid = (int) $quiz->id;
        $rows = self::sessions($quizid, $allowed);
        $names = access::names(array_column($rows, 'userid'));
        $shots = screenshots::counts($quizid);
        $alerts = $DB->get_records_sql(
            'SELECT sessionid, COUNT(1) AS n, MAX(severity) AS maxsev
               FROM {local_examheartbeat_alert}
              WHERE quizid = :quizid
           GROUP BY sessionid',
            ['quizid' => $quizid]
        );
        $notes = $DB->get_records_sql(
            'SELECT userid, COUNT(1) AS n
               FROM {local_examheartbeat_note}
              WHERE quizid = :quizid AND userid > 0
           GROUP BY userid',
            ['quizid' => $quizid]
        );
        $out = [];
        foreach ($rows as $row) {
            $sid = (int) $row->id;
            $end = (int) $row->timefinish ?: (int) $row->lastbeat;
            $out[] = [
                'session' => $sid,
                'userid' => (int) $row->userid,
                'name' => $names[(int) $row->userid] ?? '?',
                'attemptno' => (int) $row->attemptno,
                'state' => (string) $row->astate,
                'started' => (int) $row->timestart,
                'finished' => (int) $row->timefinish,
                'used' => $end > (int) $row->timestart ? $end - (int) $row->timestart : 0,
                'grade' => self::grade($quiz, $row->sumgrades),
                'risk' => (int) $row->risk,
                'alerts' => isset($alerts[$sid]) ? (int) $alerts[$sid]->n : 0,
                'maxsev' => isset($alerts[$sid]) ? (int) $alerts[$sid]->maxsev : 0,
                'incidents' => isset($notes[(int) $row->userid]) ? (int) $notes[(int) $row->userid]->n : 0,
                'shots' => $shots[$sid]['count'] ?? 0,
                'seb' => (bool) $row->seb,
                'device' => logic::ua_label((string) $row->useragent),
            ];
        }
        usort($out, static fn($a, $b) => [\core_text::strtolower($a['name']), $a['attemptno']]
            <=> [\core_text::strtolower($b['name']), $b['attemptno']]);
        return $out;
    }

    /**
     * The full record of one monitored attempt.
     *
     * @param \stdClass $quiz Quiz record.
     * @param \stdClass $session Session joined with its attempt (from sessions()).
     * @param bool $withshots Include the screenshot list.
     * @param int $now Current time.
     * @return array
     */
    public static function build(\stdClass $quiz, \stdClass $session, bool $withshots, int $now): array {
        global $DB;
        $quizid = (int) $quiz->id;
        $eventrows = $DB->get_records('local_examheartbeat_event', ['sessionid' => $session->id], 'timecreated ASC, id ASC');
        $alertrows = $DB->get_records('local_examheartbeat_alert', ['sessionid' => $session->id], 'timecreated ASC, id ASC');
        $names = access::names(array_merge(
            [(int) $session->userid],
            array_column($eventrows, 'actorid'),
            array_column($alertrows, 'ackby')
        ));
        $events = [];
        $interventions = [];
        foreach ($eventrows as $row) {
            $event = monitor_data::event_row($row, $names);
            $events[] = $event;
            if ((int) $row->actorid && !in_array($row->type, ['screens_downloaded', 'learner_report_downloaded'], true)) {
                $interventions[] = $event;
            }
        }
        $alerts = [];
        foreach ($alertrows as $row) {
            $alerts[] = [
                'type' => $row->type,
                'severity' => (int) $row->severity,
                'status' => (int) $row->status,
                'count' => (int) $row->cnt,
                'note' => (string) $row->note,
                'by' => (int) $row->ackby ? ($names[(int) $row->ackby] ?? '') : '',
                'created' => (int) $row->timecreated,
            ];
        }
        $end = (int) $session->timefinish ?: (int) $session->lastbeat;
        $shots = $withshots ? screenshots::for_session($session) : [];
        return [
            'generated' => $now,
            'quiz' => [
                'id' => $quizid,
                'name' => format_string($quiz->name, true, ['escape' => false]),
                'timelimit' => (int) $quiz->timelimit,
            ],
            'learner' => [
                'userid' => (int) $session->userid,
                'name' => $names[(int) $session->userid] ?? '?',
            ],
            'attempt' => [
                'id' => (int) $session->attemptid,
                'number' => (int) $session->attemptno,
                'state' => (string) $session->astate,
                'started' => (int) $session->timestart,
                'finished' => (int) $session->timefinish,
                'used' => $end > (int) $session->timestart ? $end - (int) $session->timestart : 0,
                'grade' => self::grade($quiz, $session->sumgrades),
                'answered' => (int) $session->answered,
                'total' => (int) $session->totalq,
                'lastbeat' => (int) $session->lastbeat,
                'beats' => (int) $session->beats,
            ],
            'integrity' => [
                'risk' => (int) $session->risk,
                'tabswitches' => (int) $session->tabswitches,
                'focuslosses' => (int) $session->focuslosses,
                'hiddensecs' => (int) $session->hiddensecs,
                'copies' => (int) $session->copies,
                'pastes' => (int) $session->pastes,
                'fsexits' => (int) $session->fsexits,
                'reloads' => (int) $session->reloads,
                'offlines' => (int) $session->offlines,
                'ipchanges' => (int) $session->ipchanges,
                'helpcount' => (int) $session->helpcount,
            ],
            'device' => [
                'browser' => logic::ua_label((string) $session->useragent),
                'useragent' => (string) $session->useragent,
                'platform' => (string) $session->platform,
                'form' => (string) $session->formfactor,
                'seb' => (bool) $session->seb,
                'sebver' => (string) $session->sebver,
                'byod' => (int) $session->byod,
                'firstip' => (string) $session->firstip,
                'lastip' => (string) $session->lastip,
                'battery' => (int) $session->battery,
                'minbattery' => (int) $session->minbattery,
                'nettype' => (string) $session->nettype,
                'latency' => (int) $session->latency,
                'peaklatency' => (int) $session->peaklatency,
                'stalls' => (int) $session->stalls,
                'restarts' => (int) $session->restarts,
                'screen' => (int) $session->screenstate,
                'camera' => (int) $session->camstate,
            ],
            'alerts' => $alerts,
            'incidents' => notes::all($quizid, null, (int) $session->userid),
            'interventions' => $interventions,
            'events' => $events,
            'shots' => $shots,
            'shotcount' => $withshots ? count($shots) : (int) $DB->count_records(
                'local_examheartbeat_shot',
                ['sessionid' => $session->id]
            ),
        ];
    }
}
