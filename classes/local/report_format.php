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
 * Turns a report into blocks, and the blocks into Markdown, HTML or plain text.
 *
 * Markdown pastes into Teams, Slack, Jira, GitHub and wikis. HTML suits email and the printable page.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_format {
    /**
     * Shorthand for this plugin's strings.
     *
     * @param string $key String key.
     * @param mixed $a Placeholder value.
     * @return string
     */
    private static function s(string $key, $a = null): string {
        return get_string($key, 'local_examheartbeat', $a);
    }

    /**
     * Formats a number, or a dash when there is none.
     *
     * @param float|int|null $value The number.
     * @param int $decimals Decimal places.
     * @param string $suffix Unit.
     * @return string
     */
    public static function num($value, int $decimals = 1, string $suffix = ''): string {
        if ($value === null) {
            return '–';
        }
        return number_format((float) $value, $decimals, '.', '') . $suffix;
    }

    /**
     * Formats a duration.
     *
     * @param float|int|null $seconds Seconds.
     * @return string
     */
    private static function dur($seconds): string {
        return $seconds === null ? '–' : format_time((int) round($seconds));
    }

    /**
     * Describes how reliable a test is from its alpha.
     *
     * @param float|null $alpha Cronbach's alpha.
     * @return string Band name, or an empty string.
     */
    public static function alpha_band(?float $alpha): string {
        if ($alpha === null) {
            return '';
        }
        if ($alpha >= 0.9) {
            return 'excellent';
        }
        if ($alpha >= 0.8) {
            return 'good';
        }
        return $alpha >= 0.7 ? 'acceptable' : 'low';
    }

    /**
     * The report as a list of blocks.
     *
     * @param array $r A report from report::build().
     * @return array[] Blocks with t (type) and their content.
     */
    public static function blocks(array $r): array {
        $b = [];
        $q = $r['quiz'];
        $p = $r['participation'];
        $av = $r['availability'];
        $ig = $r['integrity'];
        $tm = $r['timing'];
        $ua = $r['unanswered'];
        $ex = $r['exceptions'];
        $in = $r['incidents'];
        $ac = $r['academics'];

        $b[] = ['t' => 'h1', 'x' => self::s('rep_title', $q['name'])];
        $b[] = ['t' => 'kv', 'rows' => [
            [self::s('rep_generated'), userdate($r['generated'])],
            [
                self::s('rep_window'),
                $r['window']['first'] ? userdate($r['window']['first']) . ' – ' . userdate($r['window']['last']) : '–',
            ],
            [self::s('rep_duration'), self::dur($r['window']['seconds'])],
        ]];

        $b[] = ['t' => 'h2', 'x' => self::s('rep_s_participation')];
        $b[] = ['t' => 'kv', 'rows' => [
            [self::s('rep_attempts'), (string) $p['attempts']],
            [self::s('rep_learners'), (string) $p['learners']],
            [self::s('rep_finished'), $p['finished'] . ' (' . self::num($p['completionrate'], 1, '%') . ')'],
            [self::s('rep_abandoned'), (string) $p['abandoned']],
            [self::s('rep_overdue'), (string) $p['overdue']],
            [self::s('rep_inprogress'), (string) $p['inprogress']],
        ]];

        $b[] = ['t' => 'h2', 'x' => self::s('rep_s_availability')];
        $b[] = ['t' => 'kv', 'rows' => [
            [self::s('rep_uptime'), self::num($av['uptimepct'], 1, '%')],
            [self::s('rep_outage'), self::s('rep_minutes', $av['outageminutes'])],
            [self::s('rep_massloss'), (string) $av['massloss']],
            [
                self::s('rep_peak'),
                $av['peaklive'] . ($av['peaktime'] ? ' (' . userdate($av['peaktime'], get_string('strftimetime')) . ')' : ''),
            ],
            [self::s('rep_beats'), (string) $av['beats']],
        ]];
        if ($av['windows']) {
            $rows = [];
            foreach ($av['windows'] as $window) {
                $rows[] = [
                    self::s('rep_win_' . $window['type']),
                    userdate($window['start'], get_string('strftimetime')),
                    userdate($window['end'], get_string('strftimetime')),
                    self::s('rep_minutes', $window['minutes']),
                ];
            }
            $b[] = [
                't' => 'table',
                'head' => [self::s('rep_kind'), self::s('rep_from'), self::s('rep_to'), self::s('rep_length')],
                'rows' => $rows,
            ];
        } else {
            $b[] = ['t' => 'p', 'x' => self::s('rep_nooutage')];
        }

        $b[] = ['t' => 'h2', 'x' => self::s('rep_s_integrity')];
        $b[] = ['t' => 'kv', 'rows' => [
            [self::s('rep_critical'), (string) $ig['critical']],
            [self::s('rep_lostlearners'), $ig['lostlearners'] . ' (' . self::num($ig['lostpct'], 1, '%') . ')'],
            [self::s('rep_highrisk'), (string) $ig['highrisk']],
            [self::s('rep_screenshots'), (string) $ig['screenshots']],
        ]];
        if ($ig['bytype']) {
            $rows = [];
            foreach ($ig['bytype'] as $type => $counts) {
                $rows[] = [self::s('alert_' . $type), (string) $counts['alerts'], (string) $counts['learners']];
            }
            $b[] = [
                't' => 'table',
                'head' => [self::s('rep_alert'), self::s('rep_alerts'), self::s('rep_learners')],
                'rows' => $rows,
            ];
        }

        $dv = $r['devices'];
        $b[] = ['t' => 'h2', 'x' => self::s('rep_s_devices')];
        $mix = static function (array $counts): string {
            $parts = [];
            foreach (array_slice($counts, 0, 5, true) as $name => $count) {
                $parts[] = $name . ' ' . $count;
            }
            return $parts ? implode(', ', $parts) : '–';
        };
        $b[] = ['t' => 'kv', 'rows' => [
            [self::s('rep_seb'), $dv['seb'] . ' / ' . $dv['sessions'] . ' (' . self::num($dv['sebpct'], 1, '%') . ')' .
                ($dv['sebrequired'] ? ' – ' . self::s('rep_sebrequired') : '')],
            [
                self::s('rep_byod'),
                $dv['byodpct'] === null ? self::s('rep_nolabnet') : $dv['byod'] . ' (' . self::num($dv['byodpct'], 1, '%') . ')',
            ],
            [self::s('rep_platforms'), $mix($dv['platforms'])],
            [self::s('rep_forms'), $mix($dv['forms'])],
            [
                self::s('rep_latency'),
                $dv['latencymedian'] === null
                    ? '–'
                    : self::num($dv['latencymedian'], 0, ' ms') . ' / ' . self::num($dv['latencyp95'], 0, ' ms'),
            ],
            [self::s('rep_stalls'), $dv['stalls'] . ' (' . $dv['learners']['stalled'] . ')'],
            [self::s('rep_restarts'), $dv['restarts'] . ' (' . $dv['learners']['restarts'] . ')'],
            [
                self::s('rep_lowbattery'),
                $dv['learners']['batterylow']
                    . ($dv['lowestbattery'] !== null ? ' – ' . self::s('rep_lowest', $dv['lowestbattery']) : ''),
            ],
            [self::s('rep_slownet'), (string) $dv['learners']['slownet']],
            [self::s('rep_cameraissues'), (string) $dv['learners']['camera']],
            [self::s('rep_sebmissing'), (string) $dv['learners']['sebmissing']],
            [self::s('rep_deviceproblems'), $dv['problemlearners'] . ' (' . self::num($dv['problempct'], 1, '%') . ')'],
        ]];

        $b[] = ['t' => 'h2', 'x' => self::s('rep_s_timing')];
        $b[] = ['t' => 'kv', 'rows' => [
            [self::s('rep_overshoots'), (string) $tm['overshots']],
            [self::s('rep_worstovershoot'), self::dur($tm['worstovershoot'])],
            [self::s('rep_avgused'), self::dur($tm['avgused'])],
            [self::s('rep_medianused'), self::dur($tm['medianused'])],
            [self::s('rep_nearlimit'), $tm['nearlimit'] . ' (' . self::num($tm['nearlimitpct'], 1, '%') . ')'],
        ]];

        $b[] = ['t' => 'h2', 'x' => self::s('rep_s_unanswered')];
        $b[] = ['t' => 'kv', 'rows' => [
            [self::s('rep_withunanswered'), $ua['withunanswered'] . ' / ' . $ua['measured']],
            [self::s('rep_untouched'), (string) $ua['untouched']],
            [self::s('rep_avgunanswered'), self::num($ua['avgunansweredpct'], 1, '%')],
        ]];

        $b[] = ['t' => 'h2', 'x' => self::s('rep_s_exceptions')];
        $b[] = ['t' => 'kv', 'rows' => [
            [self::s('rep_overrides'), (string) $ex['overrides']],
            [self::s('rep_extensions'), $ex['extensions'] . ' (' . $ex['extendedlearners'] . ')'],
            [self::s('rep_forcesubmits'), (string) $ex['forcesubmits']],
            [self::s('rep_roles'), (string) $ex['roles']],
            [self::s('rep_locks'), (string) $ex['locks']],
            [self::s('rep_blocks'), (string) $ex['blocks']],
            [self::s('rep_messages'), $ex['messages'] . ' / ' . $ex['messagesacked']],
        ]];

        $b[] = ['t' => 'h2', 'x' => self::s('rep_s_incidents')];
        $b[] = ['t' => 'kv', 'rows' => [
            [self::s('rep_incidents'), (string) $in['total']],
            [self::s('rep_showstoppers'), (string) $in['showstoppers']],
            [self::s('rep_escalated'), (string) $in['escalated']],
            [self::s('rep_unresolved'), (string) $in['unresolved']],
            [self::s('rep_mediantime'), $in['medianminutes'] === null ? '–' : self::s('rep_minutes', $in['medianminutes'])],
        ]];
        if ($in['items']) {
            $rows = [];
            foreach ($in['items'] as $item) {
                $rows[] = [
                    userdate($item['occurred'], get_string('strftimedatetimeshort')),
                    $item['name'] !== '' ? $item['name'] : self::s('rep_examwide'),
                    self::s('cat_' . $item['category']),
                    $item['summary'] . ($item['showstopper'] ? ' ⛔' : ''),
                    $item['location'],
                    self::s('notestatus_' . $item['status']) . ($item['escalatedto'] !== '' ? ' → ' . $item['escalatedto'] : ''),
                    $item['resolution'],
                ];
            }
            $b[] = ['t' => 'table', 'head' => [
                self::s('rep_when'), self::s('rep_who'), self::s('rep_category'), self::s('rep_what'),
                self::s('rep_where'), self::s('rep_outcome'), self::s('rep_resolution'),
            ], 'rows' => $rows];
        }

        $b[] = ['t' => 'h2', 'x' => self::s('rep_s_academics')];
        if (!$ac['n']) {
            $b[] = ['t' => 'p', 'x' => self::s('rep_noresults')];
        } else {
            $rows = [
                [self::s('rep_n'), (string) $ac['n']],
                [
                    self::s('rep_mean'),
                    self::num($ac['mean'], 1, '%') . ($ac['cihalf'] !== null ? ' (± ' . self::num($ac['cihalf'], 1) . ')' : ''),
                ],
                [
                    self::s('rep_median'),
                    self::num($ac['median'], 1, '%') . ' (' . self::num($ac['q1'], 1) . ' – ' . self::num($ac['q3'], 1) . ')',
                ],
                [self::s('rep_sd'), self::num($ac['sd'], 2)],
                [self::s('rep_range'), self::num($ac['min'], 1, '%') . ' – ' . self::num($ac['max'], 1, '%')],
                [
                    self::s('rep_passrate'),
                    $ac['passrate'] === null
                        ? self::s('rep_nopass')
                        : $ac['passcount'] . ' (' . self::num($ac['passrate'], 1, '%') . ')',
                ],
                [self::s('rep_skew'), self::num($ac['skew'], 2)],
                [self::s('rep_kurtosis'), self::num($ac['kurtosis'], 2)],
                [
                    self::s('rep_alpha'),
                    self::num($ac['alpha'], 2)
                        . ($ac['alpha'] !== null ? ' – ' . self::s('rep_alpha_' . self::alpha_band($ac['alpha'])) : ''),
                ],
                [self::s('rep_sem'), self::num($ac['sem'], 2)],
                [self::s('rep_timegrade'), self::num($ac['timegradecorr'], 2)],
            ];
            $b[] = ['t' => 'kv', 'rows' => $rows];
            $bars = [];
            foreach ($ac['histogram'] as $i => $count) {
                $bars[] = [($i * 10) . '–' . (($i + 1) * 10) . '%', $count];
            }
            $b[] = ['t' => 'bars', 'title' => self::s('rep_distribution'), 'rows' => $bars];
            if ($ac['problemitems']) {
                $rows = [];
                foreach ($ac['problemitems'] as $item) {
                    $rows[] = [
                        (string) $item['slot'], self::num($item['facility'], 2), self::num($item['discrimination'], 2),
                        self::s('rep_flag_' . $item['flag']),
                    ];
                }
                $b[] = ['t' => 'p', 'x' => self::s('rep_problemitems')];
                $b[] = [
                    't' => 'table',
                    'head' => [self::s('rep_slot'), self::s('rep_facility'), self::s('rep_discrimination'), self::s('rep_flag')],
                    'rows' => $rows,
                ];
            }
        }

        $verdict = $r['verdict'];
        $reasons = [];
        foreach ($verdict['reasons'] as [$code, $value]) {
            $reasons[] = self::s('rep_reason_' . $code, $value);
        }
        $b[] = ['t' => 'h2', 'x' => self::s('rep_s_overall')];
        $b[] = [
            't' => 'verdict',
            'level' => $verdict['level'],
            'x' => self::s('rep_verdict_' . $verdict['level']),
            'reasons' => $reasons,
        ];
        return $b;
    }

    /**
     * Markdown.
     *
     * @param array[] $blocks Blocks.
     * @return string
     */
    public static function markdown(array $blocks): string {
        $out = [];
        foreach ($blocks as $block) {
            switch ($block['t']) {
                case 'h1':
                    $out[] = '# ' . $block['x'];
                    break;
                case 'h2':
                    $out[] = '## ' . $block['x'];
                    break;
                case 'p':
                    $out[] = $block['x'];
                    break;
                case 'kv':
                    $out[] = implode("\n", array_map(static fn($r) => '- **' . $r[0] . ':** ' . $r[1], $block['rows']));
                    break;
                case 'table':
                    $esc = static fn($c) => str_replace(['|', "\n"], ['\\|', ' '], (string) $c);
                    $lines = ['| ' . implode(' | ', array_map($esc, $block['head'])) . ' |'];
                    $lines[] = '|' . str_repeat(' --- |', count($block['head']));
                    foreach ($block['rows'] as $row) {
                        $lines[] = '| ' . implode(' | ', array_map($esc, $row)) . ' |';
                    }
                    $out[] = implode("\n", $lines);
                    break;
                case 'bars':
                    $top = max(1, max(array_column($block['rows'], 1)));
                    $lines = ['**' . $block['title'] . '**', self::fence()];
                    foreach ($block['rows'] as $row) {
                        $lines[] = str_pad($row[0], 8) . ' ' . str_repeat('█', (int) round($row[1] * 24 / $top)) . ' ' . $row[1];
                    }
                    $lines[] = self::fence();
                    $out[] = implode("\n", $lines);
                    break;
                case 'verdict':
                    $text = '> **' . $block['x'] . '**';
                    foreach ($block['reasons'] as $reason) {
                        $text .= "\n> - " . $reason;
                    }
                    $out[] = $text;
                    break;
            }
        }
        return implode("\n\n", $out) . "\n";
    }

    /**
     * Marks the start and the end of a block with fixed character width in Markdown.
     *
     * @return string
     */
    private static function fence(): string {
        return str_repeat(chr(96), 3);
    }

    /**
     * Plain text, for the text part of an email.
     *
     * @param array[] $blocks Blocks.
     * @return string
     */
    public static function text(array $blocks): string {
        $md = self::markdown($blocks);
        $md = preg_replace('/^#+ /m', '', $md);
        $md = str_replace(['**', self::fence()], '', $md);
        return preg_replace('/^\| --- .*$\n?/m', '', $md);
    }

    /**
     * HTML.
     *
     * @param array[] $blocks Blocks.
     * @param bool $standalone Adds the inline styles needed outside Moodle, such as in an email or on the share page.
     * @return string
     */
    public static function html(array $blocks, bool $standalone = false): string {
        $e = static fn($v) => s((string) $v);
        $out = [];
        foreach ($blocks as $block) {
            switch ($block['t']) {
                case 'h1':
                    $out[] = '<h1>' . $e($block['x']) . '</h1>';
                    break;
                case 'h2':
                    $out[] = '<h2>' . $e($block['x']) . '</h2>';
                    break;
                case 'p':
                    $out[] = '<p>' . $e($block['x']) . '</p>';
                    break;
                case 'kv':
                    $rows = '';
                    foreach ($block['rows'] as $row) {
                        $rows .= '<tr><th scope="row">' . $e($row[0]) . '</th><td>' . $e($row[1]) . '</td></tr>';
                    }
                    $out[] = '<table class="ehb-rep-kv"><tbody>' . $rows . '</tbody></table>';
                    break;
                case 'table':
                    $head = '<tr>' . implode('', array_map(static fn($c) => '<th>' . $e($c) . '</th>', $block['head'])) . '</tr>';
                    $rows = '';
                    foreach ($block['rows'] as $row) {
                        $rows .= '<tr>' . implode('', array_map(static fn($c) => '<td>' . $e($c) . '</td>', $row)) . '</tr>';
                    }
                    $out[] = '<table class="ehb-rep-table"><thead>' . $head . '</thead><tbody>' . $rows . '</tbody></table>';
                    break;
                case 'bars':
                    $top = max(1, max(array_column($block['rows'], 1)));
                    $rows = '';
                    foreach ($block['rows'] as $row) {
                        $width = (int) round($row[1] * 100 / $top);
                        $rows .= '<tr><th scope="row">' . $e($row[0]) . '</th><td><span class="ehb-rep-bar" style="width:' .
                            $width . '%"></span></td><td>' . (int) $row[1] . '</td></tr>';
                    }
                    $out[] = '<p><strong>' . $e($block['title']) . '</strong></p><table class="ehb-rep-bars"><tbody>' . $rows
                        . '</tbody></table>';
                    break;
                case 'verdict':
                    $items = '';
                    foreach ($block['reasons'] as $reason) {
                        $items .= '<li>' . $e($reason) . '</li>';
                    }
                    $out[] = '<div class="ehb-rep-verdict ehb-rep-' . $e($block['level']) . '"><strong>' . $e($block['x']) .
                        '</strong>' . ($items ? '<ul>' . $items . '</ul>' : '') . '</div>';
                    break;
            }
        }
        $html = '<div class="ehb-rep">' . implode("\n", $out) . '</div>';
        return $standalone ? '<style>' . self::css() . '</style>' . $html : $html;
    }

    /**
     * Styles for the standalone report.
     *
     * @return string
     */
    public static function css(): string {
        return '.ehb-rep{font:15px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;' .
            'color:#1b2430;max-width:900px;margin:0 auto}' .
            '.ehb-rep h1{font-size:26px;margin:0 0 12px}' .
            '.ehb-rep h2{font-size:18px;margin:28px 0 8px;padding-bottom:4px;border-bottom:2px solid #e8edf3}' .
            '.ehb-rep table{border-collapse:collapse;width:100%;margin:8px 0}' .
            '.ehb-rep th,.ehb-rep td{padding:6px 10px;text-align:left;' .
            'border-bottom:1px solid #e8edf3;vertical-align:top}.ehb-rep thead th{background:#f2f5f9;font-size:13px}' .
            '.ehb-rep-kv th{width:42%;font-weight:600;color:#475569}.ehb-rep-bar{display:block;height:12px;border-radius:6px;' .
            'background:#ff5a5f;min-width:2px}' .
            '.ehb-rep-bars th{width:80px;font-weight:500}.ehb-rep-bars td:nth-child(2){width:70%}' .
            '.ehb-rep-verdict{padding:14px 18px;border-radius:10px;border-left:6px solid #94a3b8;background:#f2f5f9}' .
            '.ehb-rep-smooth{border-color:#22a06b;background:#e9f7f0}.ehb-rep-minor{border-color:#d6a100;background:#fff7dd}' .
            '.ehb-rep-disrupted{border-color:#e8590c;background:#ffeddf}' .
            '.ehb-rep-compromised{border-color:#d92d20;background:#fde8e6}' .
            '@media print{.ehb-rep{max-width:none}}';
    }
}
