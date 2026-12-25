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
 * Judgement calls of the exam report that need no database: outage detection and the closing verdict.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_logic {
    /** @var string Everything went to plan. */
    public const SMOOTH = 'smooth';

    /** @var string Small issues, all handled. */
    public const MINOR = 'minor';

    /** @var string Noticeable disruption. */
    public const DISRUPTED = 'disrupted';

    /** @var string The sitting may need a review. */
    public const COMPROMISED = 'compromised';

    /**
     * Finds stretches where the exam was not being watched or many learners were cut off.
     *
     * - gap: no minute row at all, so the server, the cron or the network was down.
     * - flatline: learners were in the quiz but no heartbeat arrived.
     * - massloss: at least half of five or more learners were lost at the same time.
     *
     * Gaps and flatlines shorter than two minutes are ignored, because cron timing jitters.
     *
     * @param array[] $rows Per minute rows with t, beats, active, idle and lost, oldest first.
     * @return array[] Windows with type, start, end (exclusive) and minutes.
     */
    public static function windows(array $rows): array {
        if (count($rows) < 2) {
            return [];
        }
        $byminute = [];
        foreach ($rows as $row) {
            $byminute[(int) $row['t']] = $row;
        }
        $first = min(array_keys($byminute));
        $last = max(array_keys($byminute));
        $found = [];
        $current = null;
        $previouslive = 0;
        for ($t = $first; $t <= $last; $t += 60) {
            $row = $byminute[$t] ?? null;
            $type = null;
            if ($row === null) {
                $type = $previouslive > 0 ? 'gap' : null;
            } else {
                $live = (int) $row['active'] + (int) $row['idle'] + (int) $row['lost'];
                $previouslive = $live;
                if ($live >= 5 && (int) $row['lost'] * 2 >= $live) {
                    $type = 'massloss';
                } else if ($live > 0 && (int) $row['beats'] === 0) {
                    $type = 'flatline';
                }
            }
            if ($current && $current['type'] === $type) {
                $current['end'] = $t + 60;
            } else {
                if ($current) {
                    $found[] = $current;
                }
                $current = $type ? ['type' => $type, 'start' => $t, 'end' => $t + 60] : null;
            }
        }
        if ($current) {
            $found[] = $current;
        }
        $out = [];
        foreach ($found as $window) {
            $window['minutes'] = (int) (($window['end'] - $window['start']) / 60);
            if ($window['type'] !== 'massloss' && $window['minutes'] < 2) {
                continue;
            }
            $out[] = $window;
        }
        return $out;
    }

    /**
     * The largest number of attempts that ran at the same time.
     *
     * @param \stdClass[] $rows Sessions with timestart and timefinished (0 while running).
     * @param int $now Current time.
     * @return int[] Number of attempts, and when that number was reached.
     */
    public static function peak(array $rows, int $now): array {
        $changes = [];
        foreach ($rows as $row) {
            $end = (int) $row->timefinished ?: $now + 1;
            $changes[(int) $row->timestart] = ($changes[(int) $row->timestart] ?? 0) + 1;
            $changes[$end] = ($changes[$end] ?? 0) - 1;
        }
        ksort($changes);
        $live = 0;
        $peak = [0, 0];
        foreach ($changes as $time => $change) {
            $live += $change;
            if ($live > $peak[0]) {
                $peak = [$live, $time];
            }
        }
        return $peak;
    }

    /**
     * Rates how the sitting went.
     *
     * @param array $m Measures: outageminutes, massloss, showstoppers, unresolved, escalated, incidents, lostpct,
     *                 overshootpct, criticalalerts and attempts.
     * @return array level, and reasons as [code, value] pairs ordered by weight.
     */
    public static function verdict(array $m): array {
        $m += [
            'outageminutes' => 0, 'massloss' => 0, 'showstoppers' => 0, 'unresolved' => 0, 'escalated' => 0,
            'incidents' => 0, 'lostpct' => 0.0, 'overshootpct' => 0.0, 'criticalalerts' => 0, 'attempts' => 0, 'devicepct' => 0.0,
        ];
        $reasons = [];
        $level = self::SMOOTH;
        $raise = static function (string $to) use (&$level): void {
            $order = [self::SMOOTH => 0, self::MINOR => 1, self::DISRUPTED => 2, self::COMPROMISED => 3];
            if ($order[$to] > $order[$level]) {
                $level = $to;
            }
        };
        if ($m['showstoppers'] > 0) {
            $raise(self::COMPROMISED);
            $reasons[] = ['showstoppers', $m['showstoppers']];
        }
        if ($m['outageminutes'] >= 10) {
            $raise(self::COMPROMISED);
            $reasons[] = ['outage', $m['outageminutes']];
        } else if ($m['outageminutes'] >= 2) {
            $raise(self::DISRUPTED);
            $reasons[] = ['outage', $m['outageminutes']];
        }
        if ($m['unresolved'] > 0) {
            $raise($m['unresolved'] >= 3 ? self::COMPROMISED : self::DISRUPTED);
            $reasons[] = ['unresolved', $m['unresolved']];
        }
        if ($m['massloss'] > 0) {
            $raise(self::DISRUPTED);
            $reasons[] = ['massloss', $m['massloss']];
        }
        if ($m['lostpct'] >= 10) {
            $raise(self::DISRUPTED);
            $reasons[] = ['lostlearners', round($m['lostpct'])];
        } else if ($m['lostpct'] > 0) {
            $raise(self::MINOR);
            $reasons[] = ['lostlearners', round($m['lostpct'])];
        }
        if ($m['devicepct'] >= 10) {
            $raise(self::DISRUPTED);
            $reasons[] = ['devices', round($m['devicepct'])];
        } else if ($m['devicepct'] > 0) {
            $raise(self::MINOR);
            $reasons[] = ['devices', round($m['devicepct'])];
        }
        if ($m['overshootpct'] >= 5) {
            $raise(self::DISRUPTED);
            $reasons[] = ['overshoots', round($m['overshootpct'])];
        } else if ($m['overshootpct'] > 0) {
            $raise(self::MINOR);
            $reasons[] = ['overshoots', round($m['overshootpct'])];
        }
        if ($m['escalated'] >= 3) {
            $raise(self::DISRUPTED);
            $reasons[] = ['escalated', $m['escalated']];
        } else if ($m['incidents'] > 0 || $m['criticalalerts'] > 0) {
            $raise(self::MINOR);
            $reasons[] = ['incidents', $m['incidents']];
        }
        if ($m['attempts'] === 0) {
            $level = self::SMOOTH;
            $reasons = [['noattempts', 0]];
        }
        return ['level' => $level, 'reasons' => $reasons];
    }
}
