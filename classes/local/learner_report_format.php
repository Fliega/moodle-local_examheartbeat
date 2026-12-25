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

use html_writer;

/**
 * Renders the learner report as HTML, for the page and for a self contained download.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learner_report_format {
    /** @var int Most screenshots embedded in a downloaded report. */
    public const MAXEMBED = 400;

    /**
     * A plugin string, or the key itself when it does not exist.
     *
     * @param string $key String key.
     * @param mixed $a Placeholder value.
     * @return string
     */
    public static function str(string $key, $a = null): string {
        if (get_string_manager()->string_exists($key, 'local_examheartbeat')) {
            return get_string($key, 'local_examheartbeat', $a);
        }
        return $key;
    }

    /**
     * A time stamp, or a dash.
     *
     * @param int $time Unix time.
     * @return string
     */
    public static function when(int $time): string {
        return $time ? userdate($time, get_string('strftimedatetimeaccurate', 'core_langconfig')) : '–';
    }

    /**
     * The quiz attempt state in Moodle's words.
     *
     * @param string $state Attempt state.
     * @return string
     */
    public static function state(string $state): string {
        return get_string_manager()->string_exists('state' . $state, 'quiz') ? get_string('state' . $state, 'quiz') : $state;
    }

    /**
     * A two column table of label and value pairs.
     *
     * @param array $pairs Label to value, values already escaped or plain.
     * @return string
     */
    private static function pairs(array $pairs): string {
        $rows = '';
        foreach ($pairs as $label => $value) {
            $rows .= html_writer::tag('tr', html_writer::tag('th', s($label), ['scope' => 'row', 'class' => 'w-50'])
                . html_writer::tag('td', s((string) $value)));
        }
        return html_writer::tag('table', html_writer::tag('tbody', $rows), ['class' => 'table table-sm ehb-lr-pairs']);
    }

    /**
     * A table with a header row.
     *
     * @param string[] $head Column titles.
     * @param array[] $rows Cells, plain text.
     * @param string $empty Text when there are no rows.
     * @return string
     */
    private static function table(array $head, array $rows, string $empty): string {
        if (!$rows) {
            return html_writer::tag('p', s($empty), ['class' => 'text-muted']);
        }
        $th = '';
        foreach ($head as $h) {
            $th .= html_writer::tag('th', s($h), ['scope' => 'col']);
        }
        $body = '';
        foreach ($rows as $row) {
            $tds = '';
            foreach ($row as $cell) {
                $tds .= html_writer::tag('td', s((string) $cell));
            }
            $body .= html_writer::tag('tr', $tds);
        }
        return html_writer::div(html_writer::tag(
            'table',
            html_writer::tag('thead', html_writer::tag('tr', $th)) . html_writer::tag('tbody', $body),
            ['class' => 'table table-sm table-striped ehb-lr-table']
        ), 'table-responsive');
    }

    /**
     * Severity label.
     *
     * @param int $severity 1 to 3.
     * @return string
     */
    private static function sev(int $severity): string {
        $names = [1 => 'sev_info', 2 => 'sev_warning', 3 => 'sev_critical'];
        return self::str($names[$severity] ?? 'sev_info');
    }

    /**
     * The report body.
     *
     * @param array $d Result of learner_report::build().
     * @param array $opts embed (bool, inline the images), galleryurl (string), canscreens (bool).
     * @return string HTML.
     */
    public static function html(array $d, array $opts = []): string {
        $a = $d['attempt'];
        $i = $d['integrity'];
        $v = $d['device'];
        $out = '';

        $out .= html_writer::tag('h2', s(self::str('lr_title', (object) [
            'name' => $d['learner']['name'],
            'quiz' => $d['quiz']['name'],
        ])), ['class' => 'h3']);
        $out .= html_writer::tag(
            'p',
            s(self::str('rep_generated') . ': ' . self::when($d['generated'])),
            ['class' => 'text-muted']
        );

        $out .= html_writer::tag('h3', s(self::str('lr_s_attempt')), ['class' => 'h5 mt-4']);
        $out .= self::pairs([
            self::str('lr_attempt') => $a['number'],
            self::str('js_status') => self::state($a['state']),
            self::str('js_started') => self::when($a['started']),
            self::str('lr_finished') => self::when($a['finished']),
            self::str('lr_used') => $a['used'] ? format_time($a['used']) : '–',
            self::str('lr_timelimit') => $d['quiz']['timelimit'] ? format_time($d['quiz']['timelimit']) : '–',
            self::str('lr_grade') => $a['grade'] !== '' ? $a['grade'] : '–',
            self::str('lr_answered') => $a['total'] ? $a['answered'] . ' / ' . $a['total'] : '–',
            self::str('js_lastbeat') => self::when($a['lastbeat']),
            self::str('rep_beats') => $a['beats'],
        ]);

        $out .= html_writer::tag('h3', s(self::str('rep_s_integrity')), ['class' => 'h5 mt-4']);
        $out .= self::pairs([
            self::str('js_risk') => $i['risk'],
            self::str('js_tabswitches') => $i['tabswitches'],
            self::str('js_focuslosses') => $i['focuslosses'],
            self::str('lr_hidden') => $i['hiddensecs'] ? format_time($i['hiddensecs']) : '0',
            self::str('event_copy') => $i['copies'],
            self::str('event_paste') => $i['pastes'],
            self::str('event_fullscreenexit') => $i['fsexits'],
            self::str('js_reloads') => $i['reloads'],
            self::str('event_offline') => $i['offlines'],
            self::str('event_ipchanged') => $i['ipchanges'],
            self::str('event_helprequest') => $i['helpcount'],
        ]);

        $byod = [-1 => self::str('js_unknown'), 0 => self::str('js_lab'), 1 => self::str('js_byod')];
        $out .= html_writer::tag('h3', s(self::str('rep_s_devices')), ['class' => 'h5 mt-4']);
        $out .= self::pairs([
            self::str('js_browser') => $v['browser'],
            self::str('js_platform') => trim($v['platform'] . ' ' . $v['form']) ?: '–',
            self::str('js_seb_title') => $v['seb'] ? self::str('js_seb_yes') . ($v['sebver'] ? ' ' . $v['sebver'] : '')
                : self::str('js_seb_no'),
            self::str('js_env_title') => $byod[$v['byod']] ?? $byod[-1],
            self::str('js_firstip') => $v['firstip'] ?: '–',
            self::str('js_ip') => $v['lastip'] ?: '–',
            self::str('js_battery') => $v['battery'] >= 0 ? $v['battery'] . '% (min ' . max(0, $v['minbattery']) . '%)' : '–',
            self::str('js_net') => $v['nettype'] ?: '–',
            self::str('lr_latency') => $v['latency'] . ' ms (max ' . $v['peaklatency'] . ' ms)',
            self::str('rep_stalls') => $v['stalls'],
            self::str('js_restarts') => $v['restarts'],
            self::str('js_screenshare') => self::str('lr_screen_' . max(0, min(4, $v['screen']))),
            self::str('js_camera') => self::str('lr_cam_' . max(0, min(4, $v['camera']))),
            self::str('lr_useragent') => $v['useragent'] ?: '–',
        ]);

        $out .= html_writer::tag('h3', s(self::str('js_alerts')) . ' (' . count($d['alerts']) . ')', ['class' => 'h5 mt-4']);
        $rows = [];
        foreach ($d['alerts'] as $al) {
            $rows[] = [
                self::when($al['created']), self::str('alert_' . $al['type']), self::sev($al['severity']),
                self::str('lr_alertstatus_' . max(0, min(2, $al['status']))), $al['count'], trim($al['note'] . ' ' . $al['by']),
            ];
        }
        $out .= self::table(
            [
                self::str('rep_when'),
                self::str('rep_alert'),
                self::str('js_level'),
                self::str('js_status'),
                '#',
                self::str('rep_resolution'),
            ],
            $rows,
            self::str('js_noalerts')
        );

        $out .= html_writer::tag('h3', s(self::str('js_incidents')) . ' (' . count($d['incidents']) . ')', ['class' => 'h5 mt-4']);
        $rows = [];
        foreach ($d['incidents'] as $n) {
            $rows[] = [
                self::when($n['occurred']), self::str('cat_' . $n['category']), self::sev($n['severity']),
                self::str('notestatus_' . $n['status']) . ($n['showstopper'] ? ' · ' . self::str('js_showstopper') : ''),
                $n['summary'] . ($n['detail'] !== '' ? ' — ' . $n['detail'] : ''), $n['resolution'], $n['author'],
            ];
        }
        $out .= self::table(
            [self::str('rep_when'), self::str('rep_category'), self::str('js_level'), self::str('js_status'), self::str('rep_what'),
                self::str('rep_resolution'), self::str('rep_who')],
            $rows,
            self::str('js_noincidents')
        );

        $out .= html_writer::tag(
            'h3',
            s(self::str('rep_s_exceptions')) . ' (' . count($d['interventions']) . ')',
            ['class' => 'h5 mt-4']
        );
        $rows = [];
        foreach ($d['interventions'] as $e) {
            $rows[] = [self::when($e['time']), self::str('event_' . $e['type']), $e['detail'], $e['actor']];
        }
        $out .= self::table(
            [self::str('rep_when'), self::str('rep_what'), self::str('js_detail'), self::str('rep_who')],
            $rows,
            self::str('lr_nointerventions')
        );

        $out .= html_writer::tag('h3', s(self::str('lr_screenshots', $d['shotcount'])), ['class' => 'h5 mt-4']);
        if (!empty($opts['canscreens'])) {
            if (!empty($opts['galleryurl'])) {
                $out .= html_writer::tag('p', html_writer::link($opts['galleryurl'], self::str('lr_opengallery')));
            }
            if ($d['shots']) {
                $out .= self::shots($d, $opts);
            } else if (!$d['shotcount']) {
                $out .= html_writer::tag('p', s(self::str('js_noshots')), ['class' => 'text-muted']);
            }
        } else {
            $out .= html_writer::tag('p', s(self::str('lr_noscreencap')), ['class' => 'text-muted']);
        }

        $out .= html_writer::tag('h3', s(self::str('lr_s_timeline')) . ' (' . count($d['events']) . ')', ['class' => 'h5 mt-4']);
        $rows = [];
        foreach ($d['events'] as $e) {
            $rows[] = [
                self::when($e['time']),
                self::str('event_' . $e['type']),
                self::sev($e['severity']),
                $e['detail'],
                $e['actor'],
            ];
        }
        $out .= self::table(
            [self::str('rep_when'), self::str('rep_what'), self::str('js_level'), self::str('js_detail'), self::str('rep_who')],
            $rows,
            self::str('js_noevents')
        );
        return html_writer::div($out, 'ehb-lr');
    }

    /**
     * A screenshot timeline: one large picture, a slider over every screenshot, step and play buttons.
     *
     * @param array[] $shots Screenshots, oldest first, as screenshots::for_session() gives them.
     * @return string HTML, with its script inline so it also works in a downloaded report.
     */
    public static function timeline(array $shots): string {
        if (!$shots) {
            return '';
        }
        $items = [];
        foreach ($shots as $shot) {
            $items[] = [
                'u' => $shot['url'],
                't' => userdate($shot['time'], get_string('strftimedatetimeaccurate', 'core_langconfig')) . ' · '
                    . self::str('js_shot_' . $shot['reason']),
            ];
        }
        $last = count($items) - 1;
        $id = 'ehb-tl-' . random_string(6);
        $html = html_writer::div(
            html_writer::link($items[$last]['u'], html_writer::empty_tag('img', [
                'src' => $items[$last]['u'],
                'alt' => self::str('js_shottimeline'),
                'style' => 'width:100%;max-height:70vh;object-fit:contain;background:#0b0f14;border-radius:8px',
            ]), ['target' => '_blank', 'rel' => 'noopener', 'data-tl' => 'link'])
            . html_writer::div(
                html_writer::tag('button', '◀', ['type' => 'button', 'class' => 'btn btn-secondary btn-sm', 'data-tl' => 'prev',
                    'aria-label' => self::str('js_prev')])
                . html_writer::tag('button', '▶', ['type' => 'button', 'class' => 'btn btn-primary btn-sm', 'data-tl' => 'play',
                    'aria-label' => self::str('js_play')])
                . html_writer::tag('button', '▶|', ['type' => 'button', 'class' => 'btn btn-secondary btn-sm', 'data-tl' => 'next',
                    'aria-label' => self::str('js_next')])
                . html_writer::empty_tag('input', ['type' => 'range', 'class' => 'form-range', 'min' => 0, 'max' => $last,
                    'value' => $last, 'data-tl' => 'range', 'style' => 'flex:1 1 8rem',
                    'aria-label' => self::str('js_shottimeline')])
                . html_writer::span(
                    s($items[$last]['t']) . ' · ' . ($last + 1) . ' / ' . ($last + 1),
                    'small text-muted',
                    ['data-tl' => 'label', 'style' => 'white-space:nowrap']
                ),
                'd-flex flex-wrap align-items-center gap-2 mt-2'
            ),
            'ehb-timeline-viewer mb-4',
            ['id' => $id]
        );
        $script = '<script>(function(){var r=document.getElementById(' . json_encode($id) . ');if(!r){return;}'
            . 'var s=' . json_encode($items) . ',i=s.length-1,p=null,'
            . 'img=r.querySelector("img"),a=r.querySelector("[data-tl=link]"),'
            . 'g=r.querySelector("[data-tl=range]"),l=r.querySelector("[data-tl=label]"),b=r.querySelector("[data-tl=play]");'
            . 'function show(n){i=Math.max(0,Math.min(s.length-1,n));img.src=s[i].u;a.href=s[i].u;g.value=i;'
            . 'l.textContent=s[i].t+" · "+(i+1)+" / "+s.length;}'
            . 'function stop(){clearInterval(p);p=null;b.textContent="▶";}'
            . 'g.addEventListener("input",function(){stop();show(parseInt(g.value,10));});'
            . 'r.querySelector("[data-tl=prev]").addEventListener("click",function(){stop();show(i-1);});'
            . 'r.querySelector("[data-tl=next]").addEventListener("click",function(){stop();show(i+1);});'
            . 'b.addEventListener("click",function(){if(p){stop();return;}if(i>=s.length-1){show(0);}b.textContent="❚❚";'
            . 'p=setInterval(function(){if(i>=s.length-1){stop();}else{show(i+1);}},700);});})();</script>';
        return $html . $script;
    }

    /**
     * Tells staff how long the screenshots of a quiz are kept, and warns when deletion is close.
     *
     * @param int $quizid Quiz id.
     * @param int $now Current time.
     * @return string HTML, empty when the quiz has no screenshots.
     */
    public static function expiry_notice(int $quizid, int $now): string {
        global $OUTPUT;
        $x = screenshots::expiry($quizid);
        if (!$x['oldest']) {
            return '';
        }
        if (!$x['deleteat']) {
            return $OUTPUT->notification(self::str('lr_keptforever'), \core\output\notification::NOTIFY_INFO, false);
        }
        $a = (object) ['days' => $x['days'], 'date' => userdate($x['deleteat'], get_string('strftimedate', 'core_langconfig'))];
        $soon = $x['deleteat'] - $now < 14 * DAYSECS;
        return $OUTPUT->notification(
            self::str($soon ? 'lr_expiresoon' : 'lr_expires', $a),
            $soon ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_INFO,
            false
        );
    }

    /**
     * Thumbnails of the screenshots, as links or inlined images.
     *
     * @param array $d Report data.
     * @param array $opts Options, see html().
     * @return string
     */
    public static function shots(array $d, array $opts): string {
        $out = '';
        $embedded = 0;
        foreach ($d['shots'] as $shot) {
            $src = $shot['url'];
            if (!empty($opts['embed'])) {
                if ($embedded >= self::MAXEMBED) {
                    break;
                }
                $file = screenshots::file((int) ($opts['cmid'] ?? 0), $shot['id']);
                if (!$file) {
                    continue;
                }
                $src = 'data:image/jpeg;base64,' . base64_encode($file->get_content());
                $embedded++;
            }
            $caption = userdate($shot['time'], '%H:%M:%S') . ' · ' . self::str('js_shot_' . $shot['reason']);
            $img = html_writer::empty_tag('img', [
                'src' => $src,
                'alt' => $caption,
                'loading' => 'lazy',
                'width' => 320,
                'style' => 'width:100%;height:auto;border:1px solid #ccc;border-radius:4px',
            ]);
            $link = empty($opts['embed'])
                ? html_writer::link($shot['url'], $img, ['target' => '_blank', 'rel' => 'noopener'])
                : $img;
            $out .= html_writer::tag('figure', $link . html_writer::tag(
                'figcaption',
                s($caption),
                ['class' => empty($opts['embed']) ? 'text-muted px-1' : 'small text-muted']
            ), empty($opts['embed']) ? ['class' => 'ehb-shot m-0'] : [
                'class' => 'ehb-shot',
                // The downloaded file has no style sheet of the plugin.
                'style' => 'display:inline-block;width:240px;margin:0 8px 12px 0;vertical-align:top',
            ]);
        }
        if (!empty($opts['embed']) && count($d['shots']) > $embedded) {
            $out .= html_writer::tag('p', s(self::str('lr_embedlimit', self::MAXEMBED)), ['class' => 'text-muted']);
        }
        return html_writer::div($out, 'ehb-shots');
    }
}
