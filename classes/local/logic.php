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
 * Pure rules of the heartbeat monitor: statuses, deadlines, risk and network checks.
 *
 * Nothing in here touches the database, which keeps every rule easy to unit test.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class logic {
    /** @var string Learner is working. */
    public const STATUS_ACTIVE = 'active';

    /** @var string Learner is connected but has not touched anything for a while. */
    public const STATUS_IDLE = 'idle';

    /** @var string Learner is connected but the quiz tab is hidden or the window is not focused. */
    public const STATUS_AWAY = 'away';

    /** @var string No heartbeat for longer than the lost threshold. */
    public const STATUS_LOST = 'lost';

    /** @var string The attempt is over. */
    public const STATUS_FINISHED = 'finished';

    /** @var int Informational severity. */
    public const SEV_INFO = 1;

    /** @var int Warning severity. */
    public const SEV_WARNING = 2;

    /** @var int Critical severity. */
    public const SEV_CRITICAL = 3;

    /** @var string[] Event types a browser may report. Everything else is dropped. */
    public const CLIENT_EVENTS = [
        'tabhidden', 'tabvisible', 'blur', 'focus', 'copy', 'cut', 'paste', 'contextmenu', 'printscreen',
        'fullscreenenter', 'fullscreenexit', 'offline', 'online', 'reload', 'helprequest',
        'screenshare_started', 'screenshare_stopped', 'screenshare_declined', 'screenshare_partial',
        'camera_lost', 'camera_denied', 'camera_ok',
    ];

    /** @var int[] Risk points added by an event type. */
    public const RISK_WEIGHTS = [
        'tabhidden' => 3, 'blur' => 1, 'copy' => 3, 'cut' => 3, 'paste' => 4, 'contextmenu' => 1,
        'printscreen' => 4, 'fullscreenexit' => 3, 'offline' => 2, 'reload' => 1, 'ipchanged' => 12,
        'uachanged' => 10, 'concurrent' => 15, 'screenshare_stopped' => 10, 'screenshare_declined' => 4,
        'screenshare_partial' => 5, 'camera_lost' => 6, 'camera_denied' => 5, 'clientrestart' => 8, 'sebmissing' => 15,
    ];

    /** @var int[] Severity of an event type when it is not informational. */
    public const EVENT_SEVERITY = [
        'tabhidden' => 2, 'copy' => 2, 'cut' => 2, 'paste' => 2, 'printscreen' => 2, 'fullscreenexit' => 2,
        'offline' => 2, 'ipchanged' => 3, 'uachanged' => 2, 'concurrent' => 3, 'lost' => 3, 'idle' => 2,
        'stuck' => 2, 'screenshare_stopped' => 3, 'screenshare_declined' => 2, 'screenshare_partial' => 2,
        'helprequest' => 3, 'forcesubmit' => 2, 'locked' => 2, 'timer_extended' => 2, 'override_changed' => 2,
        'blocked' => 3, 'unblocked' => 2, 'camera_lost' => 2, 'camera_denied' => 2, 'clientrestart' => 3, 'sebmissing' => 3,
        'batterylow' => 2,
        'slownet' => 2, 'stalled' => 2,
    ];

    /**
     * Status of a session at a point in time.
     *
     * @param array $s Session values: lastbeat, idlesecs, visible, focused and finished.
     * @param array $cfg Quiz configuration: lostsecs and idlesecs.
     * @param int $now Current time.
     * @return string One of the STATUS_ constants.
     */
    public static function derive_status(array $s, array $cfg, int $now): string {
        if (!empty($s['finished'])) {
            return self::STATUS_FINISHED;
        }
        $gap = max(0, $now - (int) $s['lastbeat']);
        if ($gap > (int) $cfg['lostsecs']) {
            return self::STATUS_LOST;
        }
        if (empty($s['visible']) || empty($s['focused'])) {
            return self::STATUS_AWAY;
        }
        if ((int) $s['idlesecs'] + $gap >= (int) $cfg['idlesecs']) {
            return self::STATUS_IDLE;
        }
        return self::STATUS_ACTIVE;
    }

    /**
     * When an attempt runs out of time.
     *
     * Moodle stores the exact moment in timecheckstate; the formula is the fallback.
     *
     * @param int|null $timecheckstate The attempt's timecheckstate.
     * @param int $timestart When the attempt started.
     * @param int $timelimit Effective time limit in seconds, 0 for none.
     * @param int $timeclose Effective close time, 0 for none.
     * @return int|null Timestamp, null when the attempt has no deadline.
     */
    public static function deadline(?int $timecheckstate, int $timestart, int $timelimit, int $timeclose): ?int {
        if ($timecheckstate !== null && $timecheckstate > 0) {
            return $timecheckstate;
        }
        $candidates = [];
        if ($timelimit > 0) {
            $candidates[] = $timestart + $timelimit;
        }
        if ($timeclose > 0) {
            $candidates[] = $timeclose;
        }
        return $candidates ? min($candidates) : null;
    }

    /**
     * Seconds left until a deadline.
     *
     * @param int|null $deadline Deadline timestamp.
     * @param int $now Current time.
     * @return int|null Null when there is no deadline.
     */
    public static function time_left(?int $deadline, int $now): ?int {
        return $deadline === null ? null : max(0, $deadline - $now);
    }

    /**
     * Whether a learner who is still typing and clicking has made no progress for too long.
     *
     * @param array $s Session values: idlesecs, lastbeat, pagesince, answeredsince and finished.
     * @param array $cfg Quiz configuration: idlesecs and stucksecs.
     * @param int $now Current time.
     * @return bool
     */
    public static function is_stuck(array $s, array $cfg, int $now): bool {
        if (!empty($s['finished']) || (int) $s['pagesince'] <= 0) {
            return false;
        }
        $gap = max(0, $now - (int) $s['lastbeat']);
        if ($gap > (int) $cfg['lostsecs'] || (int) $s['idlesecs'] + $gap >= (int) $cfg['idlesecs']) {
            return false;
        }
        $lastprogress = max((int) $s['pagesince'], (int) $s['answeredsince']);
        return $now - $lastprogress >= (int) $cfg['stucksecs'];
    }

    /**
     * Whether a learner is far behind: most of the time is gone and few questions are answered.
     *
     * @param int $now Current time.
     * @param int $timestart When the attempt started.
     * @param int|null $deadline Deadline timestamp.
     * @param int $answered Questions answered.
     * @param int $total Questions in the attempt.
     * @return bool
     */
    public static function is_behind(int $now, int $timestart, ?int $deadline, int $answered, int $total): bool {
        if ($deadline === null || $total <= 0 || $deadline <= $timestart) {
            return false;
        }
        $elapsed = ($now - $timestart) / ($deadline - $timestart);
        return $elapsed >= 0.75 && ($answered / $total) < 0.25;
    }

    /**
     * Risk points for an event type.
     *
     * @param string $type Event type.
     * @return int
     */
    public static function risk_weight(string $type): int {
        return self::RISK_WEIGHTS[$type] ?? 0;
    }

    /**
     * Severity of an event type.
     *
     * @param string $type Event type.
     * @return int One of the SEV_ constants.
     */
    public static function event_severity(string $type): int {
        return self::EVENT_SEVERITY[$type] ?? self::SEV_INFO;
    }

    /**
     * Whether the network address changed in a way the quiz setting cares about.
     *
     * @param string $old Previous address.
     * @param string $new Current address.
     * @param int $mode 0 never, 1 any change, 2 only when the network (/24 for IPv4, /64 for IPv6) changes.
     * @return bool
     */
    public static function ip_changed(string $old, string $new, int $mode): bool {
        if ($mode === 0 || $old === '' || $new === '' || $old === $new) {
            return false;
        }
        if ($mode === 1) {
            return true;
        }
        $a = @inet_pton($old);
        $b = @inet_pton($new);
        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return true;
        }
        $bytes = strlen($a) === 4 ? 3 : 8;
        return substr($a, 0, $bytes) !== substr($b, 0, $bytes);
    }

    /**
     * Short browser and system label from a user agent string.
     *
     * @param string $ua User agent.
     * @return string For example "Chrome on Windows".
     */
    public static function ua_label(string $ua): string {
        if ($ua === '') {
            return '';
        }
        $browser = 'Browser';
        foreach (
            [
            'Edg' => 'Edge',
            'OPR' => 'Opera',
            'Firefox' => 'Firefox',
            'Chrome' => 'Chrome',
            'Safari' => 'Safari',
            ] as $needle => $name
        ) {
            if (stripos($ua, $needle) !== false) {
                $browser = $name;
                break;
            }
        }
        $system = '';
        foreach (
            ['Android' => 'Android', 'iPhone' => 'iOS', 'iPad' => 'iPadOS', 'Windows' => 'Windows',
                'Mac OS' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'] as $needle => $name
        ) {
            if (stripos($ua, $needle) !== false) {
                $system = $name;
                break;
            }
        }
        return $system === '' ? $browser : $browser . ' / ' . $system;
    }

    /**
     * Operating system and form factor from a user agent.
     *
     * @param string $ua User agent.
     * @return string[] Platform name and form factor (desktop, tablet or phone), both empty when unknown.
     */
    public static function platform(string $ua): array {
        if ($ua === '') {
            return ['', ''];
        }
        $platform = '';
        foreach (
            ['Android' => 'Android', 'iPhone' => 'iOS', 'iPad' => 'iPadOS', 'Windows' => 'Windows',
                'Mac OS' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'] as $needle => $name
        ) {
            if (stripos($ua, $needle) !== false) {
                $platform = $name;
                break;
            }
        }
        $form = 'desktop';
        if ($platform === 'iOS' || ($platform === 'Android' && stripos($ua, 'Mobile') !== false)) {
            $form = 'phone';
        } else if ($platform === 'iPadOS' || $platform === 'Android') {
            $form = 'tablet';
        }
        return [$platform, $form];
    }

    /**
     * Whether the browser says it is Safe Exam Browser.
     *
     * This is a convenience signal from the user agent, which anyone can fake. Real enforcement is the job
     * of Moodle's own Safe Exam Browser access rule, which checks the request hash or config key.
     *
     * @param string $ua User agent.
     * @return bool
     */
    public static function is_seb(string $ua): bool {
        return self::seb_version($ua) !== null;
    }

    /**
     * Safe Exam Browser version from a user agent.
     *
     * @param string $ua User agent.
     * @return string|null
     */
    public static function seb_version(string $ua): ?string {
        if (preg_match('~(?:\bSEB(?:_iOS)?|SafeExamBrowser)/(\d+(?:\.\d+){0,3})~i', $ua, $m)) {
            return $m[1];
        }
        return null;
    }

    /**
     * How worrying a battery level is.
     *
     * @param int $level Percent, negative when the browser does not tell.
     * @param int $charging 1 when plugged in, 0 when not, negative when unknown.
     * @param int $limit Percent at or below which the battery is low.
     * @return string unknown, ok, low or critical.
     */
    public static function battery_state(int $level, int $charging, int $limit): string {
        if ($level < 0) {
            return 'unknown';
        }
        if ($charging === 1) {
            return 'ok';
        }
        if ($level <= max(3, intdiv($limit, 2))) {
            return 'critical';
        }
        return $level <= $limit ? 'low' : 'ok';
    }

    /**
     * How good the connection is.
     *
     * @param int $latency Smoothed heartbeat round trip in ms, 0 when unknown.
     * @param string $nettype Effective connection type from the browser: slow-2g, 2g, 3g or 4g.
     * @param int $limit Round trip in ms above which the connection is slow.
     * @return string ok, slow or bad.
     */
    public static function net_state(int $latency, string $nettype, int $limit): string {
        if (($latency > 0 && $latency >= 2 * $limit) || in_array($nettype, ['slow-2g', '2g'], true)) {
            return 'bad';
        }
        if (($latency > 0 && $latency >= $limit) || $nettype === '3g') {
            return 'slow';
        }
        return 'ok';
    }

    /**
     * Whether the browser froze for long enough to matter.
     *
     * @param int $lag Longest timer delay since the last heartbeat in ms.
     * @param int $limit Delay in ms that counts as a freeze.
     * @return bool
     */
    public static function stalled(int $lag, int $limit): bool {
        return $lag >= $limit;
    }

    /**
     * Smooths a measurement, so one slow request does not look like a bad connection.
     *
     * @param int $old Previous smoothed value, 0 for none.
     * @param int $new New measurement.
     * @param float $alpha Weight of the new measurement.
     * @return int
     */
    public static function ema(int $old, int $new, float $alpha = 0.3): int {
        return $old <= 0 ? $new : (int) round($alpha * $new + (1 - $alpha) * $old);
    }

    /**
     * Percentage of questions answered.
     *
     * @param int $answered Questions answered.
     * @param int $total Questions in the attempt.
     * @return int 0 to 100.
     */
    public static function progress_percent(int $answered, int $total): int {
        if ($total <= 0) {
            return 0;
        }
        return max(0, min(100, (int) floor($answered * 100 / $total)));
    }

    /**
     * Initials for an avatar.
     *
     * @param string $first First name.
     * @param string $last Last name.
     * @return string Up to two upper case letters.
     */
    public static function initials(string $first, string $last): string {
        $a = \core_text::substr(trim($first), 0, 1);
        $b = \core_text::substr(trim($last), 0, 1);
        return \core_text::strtoupper($a . $b);
    }

    /**
     * Start of the minute a time falls in.
     *
     * @param int $time Timestamp.
     * @return int
     */
    public static function minute(int $time): int {
        return $time - ($time % 60);
    }

    /**
     * Keeps an integer inside a range.
     *
     * @param mixed $value Value to clamp.
     * @param int $min Lowest allowed value.
     * @param int $max Highest allowed value.
     * @return int
     */
    public static function clamp($value, int $min, int $max): int {
        return max($min, min($max, (int) $value));
    }
}
