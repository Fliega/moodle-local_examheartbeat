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
 * Tells learners before they start what is monitored, how often screenshots are taken and who sees them.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notice {
    /**
     * The lines of the notice, in reading order.
     *
     * @param array $cfg Effective quiz settings.
     * @param int $retentiondays Screenshot retention in days, 0 to keep them.
     * @return string[] Plain text lines.
     */
    public static function lines(array $cfg, int $retentiondays): array {
        $lines = [get_string('pre_heartbeat', 'local_examheartbeat')];
        $screen = (int) $cfg['screenmode'];
        $shots = !empty($cfg['screenshots']);
        $live = !empty($cfg['liveview']);
        if ($screen >= 1) {
            $lines[] = get_string('pre_screen_' . min(3, $screen), 'local_examheartbeat');
        } else if ($shots || $live) {
            // Nobody is asked up front, but a proctor may ask one learner.
            $lines[] = get_string('pre_screen_0', 'local_examheartbeat');
        }
        if ($screen >= 1 || $shots || $live) {
            if ($shots) {
                $interval = (int) $cfg['shotinterval'];
                $lines[] = $interval > 0
                    ? get_string('pre_shots_every', 'local_examheartbeat', $interval)
                    : get_string('pre_shots_ondemand', 'local_examheartbeat');
            }
            if ($live) {
                $lines[] = get_string('pre_live', 'local_examheartbeat');
            }
            if ($shots) {
                $lines[] = get_string('pre_shots_who', 'local_examheartbeat');
                $lines[] = $retentiondays > 0
                    ? get_string('pre_shots_kept', 'local_examheartbeat', $retentiondays)
                    : get_string('pre_shots_keptforever', 'local_examheartbeat');
            }
            $lines[] = get_string('pre_screen_browser', 'local_examheartbeat');
        }
        $camera = (int) $cfg['cameramode'];
        if ($camera >= 1) {
            $lines[] = get_string('pre_camera_' . min(2, $camera), 'local_examheartbeat');
        }
        return $lines;
    }

    /**
     * The longer consent text shown on the attempt page, with the real interval and retention.
     *
     * @param array $cfg Effective quiz settings.
     * @param int $retentiondays Screenshot retention in days.
     * @return string
     */
    public static function consent(array $cfg, int $retentiondays): string {
        $a = (object) [
            'interval' => (int) $cfg['shotinterval'],
            'days' => $retentiondays,
        ];
        $text = get_string('stu_consent', 'local_examheartbeat');
        if (!empty($cfg['screenshots']) && (int) $cfg['shotinterval'] > 0) {
            $text .= ' ' . get_string('consent_every', 'local_examheartbeat', $a);
        }
        if (!empty($cfg['liveview'])) {
            $text .= ' ' . get_string('consent_live', 'local_examheartbeat');
        }
        if (!empty($cfg['screenshots']) && $retentiondays > 0) {
            $text .= ' ' . get_string('consent_kept', 'local_examheartbeat', $a);
        }
        return $text;
    }

    /**
     * The notice as HTML, hidden until a small script moves it above the start button.
     *
     * @param array $cfg Effective quiz settings.
     * @param int $retentiondays Screenshot retention in days.
     * @return string
     */
    public static function html(array $cfg, int $retentiondays): string {
        $items = '';
        foreach (self::lines($cfg, $retentiondays) as $line) {
            $items .= \html_writer::tag('li', s($line));
        }
        $title = (int) $cfg['screenmode'] >= 1 && !empty($cfg['screenshots'])
            ? get_string('pre_title_screen', 'local_examheartbeat')
            : get_string('pre_title', 'local_examheartbeat');
        $body = \html_writer::tag('h3', s($title), ['class' => 'h5 mb-2'])
            . \html_writer::tag('ul', $items, ['class' => 'mb-0']);
        return \html_writer::div($body, 'alert alert-info ehb-prenotice', [
            'id' => 'ehb-prenotice',
            'role' => 'note',
            'hidden' => 'hidden',
            'style' => 'display:block;width:100%;flex:0 0 100%;clear:both;margin:0 0 1rem 0;text-align:start',
        ]);
    }

    /**
     * Script that places the notice right above the quiz start button, or at the top of the page.
     *
     * @return string JavaScript for js_amd_inline.
     */
    public static function placement_js(): string {
        return "(function() {
            var n = document.getElementById('ehb-prenotice');
            if (!n) { return; }
            var t = document.querySelector('.quizstartbuttondiv, .quizattempt, [data-region=\"quiz-start\"]');
            // The start button often sits in a row with other buttons. Climb out of any flex or grid row so the
            // notice gets a line of its own and the button comes below it.
            while (t && t.parentNode && t.parentNode !== document.body
                    && /flex|grid/.test(window.getComputedStyle(t.parentNode).display)) {
                t = t.parentNode;
            }
            if (t && t.parentNode) {
                t.parentNode.insertBefore(n, t);
            } else {
                var m = document.querySelector('[role=\"main\"]');
                if (m) { m.insertBefore(n, m.firstChild); }
            }
            n.hidden = false;
        })();";
    }
}
