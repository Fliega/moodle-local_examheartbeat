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
 * Builds the exam report: how the sitting went, what was granted, and how the results behave.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report {
    /** @var int Seconds an attempt may run past its deadline before it counts as an overshoot. */
    public const GRACE = 60;

    /** @var int Most learners whose question level marks are analysed. */
    private const MAXMATRIX = 5000;

    /**
     * Builds the report.
     *
     * @param \stdClass $quiz Quiz record.
     * @param \stdClass $cm Course module.
     * @param int[]|null $allowed Learners the viewer may see, null for all.
     * @param int $now Current time.
     * @return array
     */
    public static function build(\stdClass $quiz, $cm, ?array $allowed, int $now): array {
        global $DB;
        $quizid = (int) $quiz->id;
        [$restrict, $rparams] = access::restrict_sql($allowed, 's.userid');
        $rows = $DB->get_records_sql(
            "SELECT s.*, a.state AS astate, a.timefinish, a.sumgrades, a.uniqueid
               FROM {local_examheartbeat_session} s
               JOIN {quiz_attempts} a ON a.id = s.attemptid
              WHERE s.quizid = :quizid AND a.preview = 0 $restrict
           ORDER BY s.timestart ASC",
            ['quizid' => $quizid] + $rparams
        );
        $limits = overrides::limits($quiz);
        $participation = self::participation($rows);
        $availability = self::availability($quizid, $rows, $now, $allowed !== null);
        $integrity = self::integrity($quizid, $rows, $allowed);
        $timing = self::timing($quiz, $rows, $limits);
        $unanswered = self::unanswered($rows);
        $exceptions = self::exceptions($quiz, $rows, $limits, $allowed);
        $incidents = self::incidents($quizid, $allowed);
        $devices = self::devices($quizid, $rows, $allowed);
        $academics = self::academics($quiz, $rows, $timing['used']);
        unset($timing['used']);

        $finished = max(1, $participation['finished']);
        $verdict = report_logic::verdict([
            'attempts' => $participation['attempts'],
            'outageminutes' => $availability['outageminutes'],
            'massloss' => $availability['massloss'],
            'showstoppers' => $incidents['showstoppers'],
            'unresolved' => $incidents['unresolved'],
            'escalated' => $incidents['escalated'],
            'incidents' => $incidents['total'],
            'lostpct' => $integrity['lostpct'],
            'overshootpct' => $timing['overshots'] * 100 / $finished,
            'criticalalerts' => $integrity['critical'],
            'devicepct' => $devices['problempct'],
        ]);
        $first = $rows ? (int) reset($rows)->timestart : 0;
        $lastrow = $rows ? end($rows) : null;
        $last = $lastrow ? max((int) $lastrow->timefinish, (int) $lastrow->lastbeat) : 0;
        return [
            'generated' => $now,
            'quiz' => [
                'id' => $quizid,
                'cmid' => (int) $cm->id,
                'name' => format_string($quiz->name, true, ['escape' => false]),
                'timelimit' => (int) $quiz->timelimit,
                'timeopen' => (int) $quiz->timeopen,
                'timeclose' => (int) $quiz->timeclose,
            ],
            'window' => ['first' => $first, 'last' => $last, 'seconds' => max(0, $last - $first)],
            'verdict' => $verdict,
            'participation' => $participation,
            'availability' => $availability,
            'integrity' => $integrity,
            'devices' => $devices,
            'timing' => $timing,
            'unanswered' => $unanswered,
            'exceptions' => $exceptions,
            'incidents' => $incidents,
            'academics' => $academics,
        ];
    }

    /**
     * Who took part and how it ended.
     *
     * @param \stdClass[] $rows Sessions with their attempt state.
     * @return array
     */
    private static function participation(array $rows): array {
        $count = ['finished' => 0, 'abandoned' => 0, 'overdue' => 0, 'inprogress' => 0];
        foreach ($rows as $row) {
            $key = $row->astate;
            if (isset($count[$key])) {
                $count[$key]++;
            }
        }
        $attempts = count($rows);
        $learners = count(array_unique(array_column($rows, 'userid')));
        return $count + [
            'attempts' => $attempts,
            'learners' => $learners,
            'completionrate' => $attempts ? round($count['finished'] * 100 / $attempts, 1) : null,
        ];
    }

    /**
     * Heartbeat availability, outages and the busiest moment.
     *
     * @param int $quizid Quiz id.
     * @param \stdClass[] $rows Sessions.
     * @param int $now Current time.
     * @param bool $restricted Whether the sessions are only those of some groups.
     * @return array
     */
    private static function availability(int $quizid, array $rows, int $now, bool $restricted): array {
        global $DB;
        $empty = [
            'windows' => [], 'outageminutes' => 0, 'massloss' => 0, 'peaklive' => 0, 'peaktime' => 0,
            'beats' => 0, 'minutes' => 0, 'uptimepct' => null,
        ];
        if (!$rows) {
            return $empty;
        }
        $from = logic::minute((int) reset($rows)->timestart);
        $stats = $DB->get_records_select(
            'local_examheartbeat_stat',
            'quizid = :quizid AND timeminute >= :from AND timeminute <= :to',
            ['quizid' => $quizid, 'from' => $from, 'to' => $now],
            'timeminute ASC'
        );
        $series = [];
        $peak = 0;
        $peaktime = 0;
        $beats = 0;
        foreach ($stats as $stat) {
            $series[] = [
                't' => (int) $stat->timeminute, 'beats' => (int) $stat->beats, 'active' => (int) $stat->active,
                'idle' => (int) $stat->idle, 'lost' => (int) $stat->lost,
            ];
            $live = (int) $stat->active + (int) $stat->idle + (int) $stat->lost;
            if ($live > $peak) {
                $peak = $live;
                $peaktime = (int) $stat->timeminute;
            }
            $beats += (int) $stat->beats;
        }
        $windows = report_logic::windows($series);
        if ($restricted) {
            // The counts per minute cover the whole quiz, so these two come from the visible sessions.
            [$peak, $peaktime] = report_logic::peak($rows, $now);
            $beats = array_sum(array_column($rows, 'beats'));
        }
        $outage = 0;
        $massloss = 0;
        foreach ($windows as $window) {
            if ($window['type'] === 'massloss') {
                $massloss++;
            } else {
                $outage += $window['minutes'];
            }
        }
        $monitored = 0;
        foreach ($series as $row) {
            if ($row['active'] + $row['idle'] + $row['lost'] > 0) {
                $monitored++;
            }
        }
        return [
            'windows' => $windows, 'outageminutes' => $outage, 'massloss' => $massloss, 'peaklive' => $peak,
            'peaktime' => $peaktime, 'beats' => $beats, 'minutes' => $monitored,
            'uptimepct' => $monitored ? round(max(0, $monitored - $outage) * 100 / $monitored, 1) : null,
        ];
    }

    /**
     * Alerts raised, by type, and how many learners were affected.
     *
     * @param int $quizid Quiz id.
     * @param \stdClass[] $rows Sessions.
     * @param int[]|null $allowed Visible learners.
     * @return array
     */
    private static function integrity(int $quizid, array $rows, ?array $allowed): array {
        global $DB;
        [$restrict, $params] = access::restrict_sql($allowed, 'userid');
        $alerts = $DB->get_records_sql(
            "SELECT type, COUNT(1) AS total, COUNT(DISTINCT userid) AS learners,
                    SUM(CASE WHEN severity = :critical THEN 1 ELSE 0 END) AS critical
               FROM {local_examheartbeat_alert}
              WHERE quizid = :quizid $restrict
           GROUP BY type",
            ['quizid' => $quizid, 'critical' => logic::SEV_CRITICAL] + $params
        );
        $bytype = [];
        $critical = 0;
        foreach ($alerts as $alert) {
            $bytype[$alert->type] = ['alerts' => (int) $alert->total, 'learners' => (int) $alert->learners];
            $critical += (int) $alert->critical;
        }
        $lostlearners = $bytype['lost']['learners'] ?? 0;
        arsort($bytype);
        $risky = 0;
        foreach ($rows as $row) {
            if ((int) $row->risk >= 20) {
                $risky++;
            }
        }
        $learners = max(1, count(array_unique(array_column($rows, 'userid'))));
        return [
            'bytype' => $bytype,
            'critical' => $critical,
            'lostlearners' => $lostlearners,
            'lostpct' => round($lostlearners * 100 / $learners, 1),
            'highrisk' => $risky,
            'screenshots' => $DB->count_records_select(
                'local_examheartbeat_shot',
                'quizid = :quizid' . $restrict,
                ['quizid' => $quizid] + $params
            ),
        ];
    }

    /**
     * Devices, Safe Exam Browser and own device use.
     *
     * @param int $quizid Quiz id.
     * @param \stdClass[] $rows Sessions.
     * @param int[]|null $allowed Visible learners.
     * @return array
     */
    private static function devices(int $quizid, array $rows, ?array $allowed): array {
        global $DB;
        $n = count($rows);
        $seb = 0;
        $byod = 0;
        $lab = 0;
        $platforms = [];
        $forms = [];
        $peaks = [];
        $stalls = 0;
        $restarts = 0;
        $lowest = null;
        foreach ($rows as $row) {
            $seb += $row->seb ? 1 : 0;
            $byod += (int) $row->byod === 1 ? 1 : 0;
            $lab += (int) $row->byod === 0 ? 1 : 0;
            if ($row->platform !== '') {
                $platforms[$row->platform] = ($platforms[$row->platform] ?? 0) + 1;
            }
            if ($row->formfactor !== '') {
                $forms[$row->formfactor] = ($forms[$row->formfactor] ?? 0) + 1;
            }
            if ((int) $row->peaklatency > 0) {
                $peaks[] = (float) $row->peaklatency;
            }
            $stalls += (int) $row->stalls;
            $restarts += (int) $row->restarts;
            if ((int) $row->minbattery >= 0) {
                $lowest = $lowest === null ? (int) $row->minbattery : min($lowest, (int) $row->minbattery);
            }
        }
        arsort($platforms);
        arsort($forms);
        [$restrict, $params] = access::restrict_sql($allowed, 'userid');
        $types = ['batterylow', 'slownet', 'stalled', 'camera', 'sebmissing', 'restarts'];
        [$insql, $tparams] = $DB->get_in_or_equal($types, SQL_PARAMS_NAMED, 'dt');
        $per = $DB->get_records_sql(
            "SELECT type, COUNT(DISTINCT userid) AS learners FROM {local_examheartbeat_alert}
              WHERE quizid = :quizid AND type $insql $restrict GROUP BY type",
            ['quizid' => $quizid] + $tparams + $params
        );
        $problem = (int) $DB->get_field_sql(
            "SELECT COUNT(DISTINCT userid) FROM {local_examheartbeat_alert}
              WHERE quizid = :quizid AND type $insql $restrict",
            ['quizid' => $quizid] + $tparams + $params
        );
        $learners = [];
        foreach ($types as $type) {
            $learners[$type] = isset($per[$type]) ? (int) $per[$type]->learners : 0;
        }
        $people = max(1, count(array_unique(array_column($rows, 'userid'))));
        return [
            'sessions' => $n,
            'seb' => $seb,
            'sebpct' => $n ? round($seb * 100 / $n, 1) : null,
            'sebrequired' => seb::required($quizid),
            'byod' => $byod,
            'lab' => $lab,
            'byodpct' => ($byod + $lab) ? round($byod * 100 / ($byod + $lab), 1) : null,
            'platforms' => $platforms,
            'forms' => $forms,
            'latencyp95' => $peaks ? psychometrics::percentile($peaks, 95) : null,
            'latencymedian' => $peaks ? psychometrics::median($peaks) : null,
            'stalls' => $stalls,
            'restarts' => $restarts,
            'lowestbattery' => $lowest,
            'learners' => $learners,
            'problemlearners' => $problem,
            'problempct' => round($problem * 100 / $people, 1),
        ];
    }

    /**
     * Time used and overshoots.
     *
     * @param \stdClass $quiz Quiz record.
     * @param \stdClass[] $rows Sessions.
     * @param int[][] $limits Limits of the learners with an override, from overrides::limits().
     * @return array Includes the list of seconds used under the key used for later statistics.
     */
    private static function timing(\stdClass $quiz, array $rows, array $limits): array {
        $used = [];
        $overshots = 0;
        $worst = 0;
        $nearlimit = 0;
        $limited = 0;
        foreach ($rows as $row) {
            if ($row->astate !== 'finished' || empty($row->timefinish)) {
                continue;
            }
            $seconds = max(0, (int) $row->timefinish - (int) $row->timestart);
            $used[] = (float) $seconds;
            $limit = $limits[(int) $row->userid]['timelimit'] ?? (int) $quiz->timelimit;
            $close = $limits[(int) $row->userid]['timeclose'] ?? (int) $quiz->timeclose;
            $deadline = logic::deadline(null, (int) $row->timestart, $limit, $close);
            if ($limit > 0) {
                $limited++;
                if ($seconds >= 0.9 * $limit) {
                    $nearlimit++;
                }
            }
            if ($deadline !== null && (int) $row->timefinish > $deadline + self::GRACE) {
                $overshots++;
                $worst = max($worst, (int) $row->timefinish - $deadline);
            }
        }
        return [
            'overshots' => $overshots,
            'worstovershoot' => $worst,
            'avgused' => psychometrics::mean($used),
            'medianused' => psychometrics::median($used),
            'nearlimit' => $nearlimit,
            'nearlimitpct' => $limited ? round($nearlimit * 100 / $limited, 1) : null,
            'used' => $used,
        ];
    }

    /**
     * Questions left unanswered at the last heartbeat of finished attempts.
     *
     * @param \stdClass[] $rows Sessions.
     * @return array
     */
    private static function unanswered(array $rows): array {
        $shares = [];
        $some = 0;
        $none = 0;
        foreach ($rows as $row) {
            if ($row->astate !== 'finished' || (int) $row->totalq <= 0) {
                continue;
            }
            $left = max(0, (int) $row->totalq - max(0, (int) $row->answered));
            $shares[] = $left * 100 / (int) $row->totalq;
            $some += $left > 0 ? 1 : 0;
            $none += (int) $row->answered <= 0 ? 1 : 0;
        }
        return [
            'measured' => count($shares),
            'withunanswered' => $some,
            'untouched' => $none,
            'avgunansweredpct' => $shares ? round(psychometrics::mean($shares), 1) : null,
        ];
    }

    /**
     * Everything that was granted or done on top of the plain rules.
     *
     * @param \stdClass $quiz Quiz record.
     * @param \stdClass[] $rows Sessions.
     * @param int[][] $limits Limits of the learners with an override, from overrides::limits().
     * @param int[]|null $allowed Visible learners.
     * @return array
     */
    private static function exceptions(\stdClass $quiz, array $rows, array $limits, ?array $allowed): array {
        global $DB;
        [$restrict, $params] = access::restrict_sql($allowed, 'userid');
        $events = $DB->get_records_sql(
            "SELECT type, COUNT(1) AS total, COUNT(DISTINCT userid) AS learners
               FROM {local_examheartbeat_event}
              WHERE quizid = :quizid AND type IN ('timer_extended', 'forcesubmit', 'role_granted', 'role_revoked',
                    'locked', 'unlocked', 'blocked', 'message_sent', 'message_ack', 'snapshot_requested')$restrict
           GROUP BY type",
            ['quizid' => $quiz->id] + $params
        );
        $by = [];
        foreach ($events as $event) {
            $by[$event->type] = ['total' => (int) $event->total, 'learners' => (int) $event->learners];
        }
        $limits = array_intersect_key($limits, array_column($rows, 'userid', 'userid'));
        $extra = count(array_filter($limits, static fn($limit) => $limit['timelimit'] !== (int) $quiz->timelimit));
        return [
            'overrides' => count($limits),
            'extensions' => $by['timer_extended']['total'] ?? 0,
            'extendedlearners' => $by['timer_extended']['learners'] ?? 0,
            'forcesubmits' => $by['forcesubmit']['total'] ?? 0,
            'roles' => ($by['role_granted']['total'] ?? 0) + ($by['role_revoked']['total'] ?? 0),
            'locks' => $by['locked']['total'] ?? 0,
            'blocks' => $by['blocked']['total'] ?? 0,
            'messages' => $by['message_sent']['total'] ?? 0,
            'messagesacked' => $by['message_ack']['total'] ?? 0,
            'snapshots' => $by['snapshot_requested']['total'] ?? 0,
            'timelimitoverrides' => $extra,
        ];
    }

    /**
     * The incident log in numbers.
     *
     * @param int $quizid Quiz id.
     * @param int[]|null $allowed Visible learners.
     * @return array
     */
    private static function incidents(int $quizid, ?array $allowed): array {
        $items = notes::all($quizid, $allowed);
        $bystatus = [0 => 0, 1 => 0, 2 => 0, 3 => 0];
        $bycat = [];
        $stoppers = 0;
        $escalated = 0;
        $unresolved = 0;
        $minutes = [];
        foreach ($items as $item) {
            $bystatus[$item['status']]++;
            $bycat[$item['category']] = ($bycat[$item['category']] ?? 0) + 1;
            $stoppers += $item['showstopper'] ? 1 : 0;
            $escalated += ($item['status'] === notes::ESCALATED || $item['escalatedto'] !== '') ? 1 : 0;
            $unresolved += $item['status'] < notes::ADDRESSED ? 1 : 0;
            if ($item['resolved'] > 0 && $item['occurred'] > 0) {
                $minutes[] = max(0, ($item['resolved'] - $item['occurred']) / 60);
            }
        }
        arsort($bycat);
        return [
            'total' => count($items),
            'bystatus' => $bystatus,
            'bycategory' => $bycat,
            'showstoppers' => $stoppers,
            'escalated' => $escalated,
            'unresolved' => $unresolved,
            'medianminutes' => $minutes ? round((float) psychometrics::median($minutes), 1) : null,
            'items' => $items,
        ];
    }

    /**
     * Outcome statistics that academics use to judge the paper and the sitting.
     *
     * @param \stdClass $quiz Quiz record.
     * @param \stdClass[] $rows Sessions with their attempt data.
     * @param float[] $used Seconds used by each finished attempt.
     * @return array
     */
    private static function academics(\stdClass $quiz, array $rows, array $used): array {
        global $DB;
        $max = (float) $quiz->sumgrades;
        $grades = [];
        $usages = [];
        foreach ($rows as $row) {
            if ($row->astate === 'finished' && $row->sumgrades !== null && $max > 0) {
                $grades[] = (float) $row->sumgrades * 100 / $max;
                $usages[] = (int) $row->uniqueid;
            }
        }
        $n = count($grades);
        $out = [
            'n' => $n, 'mean' => null, 'median' => null, 'sd' => null, 'min' => null, 'max' => null,
            'q1' => null, 'q3' => null, 'skew' => null, 'kurtosis' => null, 'cihalf' => null,
            'passrate' => null, 'passcount' => 0, 'passgrade' => null, 'histogram' => [], 'alpha' => null,
            'sem' => null, 'items' => [], 'problemitems' => [], 'mintime' => null, 'maxtime' => null,
            'timegradecorr' => null,
        ];
        if (!$n) {
            return $out;
        }
        $out['mean'] = psychometrics::mean($grades);
        $out['median'] = psychometrics::median($grades);
        $out['sd'] = psychometrics::sd($grades);
        $out['min'] = min($grades);
        $out['max'] = max($grades);
        $out['q1'] = psychometrics::percentile($grades, 25);
        $out['q3'] = psychometrics::percentile($grades, 75);
        $out['skew'] = psychometrics::skewness($grades);
        $out['kurtosis'] = psychometrics::kurtosis($grades);
        $out['cihalf'] = psychometrics::ci95_halfwidth($grades);
        $out['histogram'] = psychometrics::histogram($grades, 10, 0.0, 100.0);
        // The grade to pass belongs to the gradebook, not to the quiz.
        $gradepass = (float) $DB->get_field(
            'grade_items',
            'gradepass',
            ['itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => $quiz->id, 'itemnumber' => 0]
        );
        if ((float) $quiz->grade > 0 && $gradepass > 0) {
            $passpercent = $gradepass * 100 / (float) $quiz->grade;
            $pass = count(array_filter($grades, static fn($g) => $g >= $passpercent - 1e-9));
            $out['passgrade'] = round($passpercent, 1);
            $out['passcount'] = $pass;
            $out['passrate'] = round($pass * 100 / $n, 1);
        }
        if ($used) {
            $out['mintime'] = min($used);
            $out['maxtime'] = max($used);
        }
        if (count($used) === $n) {
            $out['timegradecorr'] = psychometrics::pearson($used, $grades);
        }
        if ($n <= self::MAXMATRIX) {
            $matrix = self::item_matrix($usages);
            if ($matrix) {
                $out['alpha'] = psychometrics::cronbach_alpha($matrix['scores']);
                $out['sem'] = psychometrics::sem($out['sd'], $out['alpha']);
                $analysis = psychometrics::item_analysis($matrix['scores']);
                foreach ($analysis as $index => $item) {
                    $row = [
                        'slot' => $matrix['slots'][$index],
                        'facility' => $item['facility'],
                        'discrimination' => $item['discrimination'],
                    ];
                    $out['items'][] = $row;
                    $flag = self::flag_item($row);
                    if ($flag !== '') {
                        $out['problemitems'][] = $row + ['flag' => $flag];
                    }
                }
            }
        }
        return $out;
    }

    /**
     * Why a question deserves a second look.
     *
     * @param array $item slot, facility and discrimination.
     * @return string Empty when it looks fine, otherwise too_hard, too_easy, weak or negative.
     */
    public static function flag_item(array $item): string {
        if ($item['discrimination'] !== null && $item['discrimination'] < 0) {
            return 'negative';
        }
        if ($item['facility'] !== null && $item['facility'] < 0.2) {
            return 'too_hard';
        }
        if ($item['facility'] !== null && $item['facility'] > 0.95) {
            return 'too_easy';
        }
        if ($item['discrimination'] !== null && $item['discrimination'] < 0.1) {
            return 'weak';
        }
        return '';
    }

    /**
     * Question level marks of finished attempts, as a share of each question's mark.
     *
     * @param int[] $usageids Question usage ids of the attempts.
     * @return array|null scores (one row per attempt) and slots, null without usable data.
     */
    private static function item_matrix(array $usageids): ?array {
        global $DB;
        $marks = [];
        $slots = [];
        foreach (array_chunk($usageids, 400) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $records = $DB->get_recordset_sql(
                "SELECT qa.id, qa.questionusageid, qa.slot, qa.maxmark, s.fraction
                   FROM {question_attempts} qa
                   JOIN {question_attempt_steps} s ON s.questionattemptid = qa.id
                  WHERE qa.questionusageid $insql AND s.sequencenumber = (
                        SELECT MAX(s2.sequencenumber) FROM {question_attempt_steps} s2 WHERE s2.questionattemptid = qa.id)",
                $params
            );
            foreach ($records as $record) {
                $marks[(int) $record->questionusageid][(int) $record->slot] = $record->fraction === null
                    ? 0.0
                    : (float) $record->fraction;
                $slots[(int) $record->slot] = true;
            }
            $records->close();
        }
        ksort($slots);
        $slots = array_keys($slots);
        if (count($marks) < 2 || !$slots) {
            return null;
        }
        $scores = [];
        foreach ($usageids as $usageid) {
            if (!isset($marks[$usageid])) {
                continue;
            }
            $row = [];
            foreach ($slots as $slot) {
                $row[] = $marks[$usageid][$slot] ?? 0.0;
            }
            $scores[] = $row;
        }
        return count($scores) >= 2 ? ['scores' => $scores, 'slots' => $slots] : null;
    }

    /**
     * Replaces names with stable pseudonyms and removes identifiers, for people outside the course team.
     *
     * @param array $report A report from build().
     * @return array The report without personal data.
     */
    public static function anonymise(array $report): array {
        $salt = (string) get_site_identifier();
        foreach ($report['incidents']['items'] as &$item) {
            if ($item['userid']) {
                $item['name'] = get_string(
                    'learnerlabel',
                    'local_examheartbeat',
                    strtoupper(substr(sha1($salt . $item['userid']), 0, 5))
                );
            }
            unset($item['userid'], $item['alertid']);
        }
        unset($item);
        return $report;
    }
}
