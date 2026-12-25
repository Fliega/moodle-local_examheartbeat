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
 * Adds the heartbeat to quiz attempt pages.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Starts the browser beacon on pages where a learner is answering a quiz.
     *
     * @param \core\hook\output\before_footer_html_generation $hook The hook.
     */
    public static function before_footer(\core\hook\output\before_footer_html_generation $hook): void {
        global $PAGE, $DB, $USER;
        if (!isloggedin() || isguestuser() || \core\session\manager::is_loggedinas()) {
            return;
        }
        if ($PAGE->pagetype === 'mod-quiz-view') {
            self::staff_link($hook);
            self::learner_notice($hook);
            return;
        }
        if (!in_array($PAGE->pagetype, ['mod-quiz-attempt', 'mod-quiz-summary'], true)) {
            return;
        }
        $attemptid = optional_param('attempt', 0, PARAM_INT);
        if (!$attemptid || optional_param('preview', 0, PARAM_INT)) {
            return;
        }
        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid, 'userid' => $USER->id, 'state' => 'inprogress']);
        if (!$attempt || $attempt->preview) {
            return;
        }
        $cfg = config_manager::get((int) $attempt->quiz);
        if (!$cfg['enabled']) {
            return;
        }
        $strings = strings::student();
        // The consent card states the real screenshot interval and how long screenshots are kept.
        $strings['stu_consent'] = notice::consent($cfg, screenshots::retention_days());
        $hook->add_html(\html_writer::div('', '', [
            'id' => 'ehb-beacon-config',
            'hidden' => 'hidden',
            'data-config' => json_encode([
                'interval' => $cfg['interval'],
                'screenmode' => $cfg['screenmode'],
                'shotinterval' => $cfg['shotinterval'],
                'screenshots' => $cfg['screenshots'],
                'liveview' => $cfg['liveview'],
                'ice' => live::ice_servers(),
                'captureurl' => (new \moodle_url('/local/examheartbeat/capture.php', ['attempt' => $attempt->id]))->out(false),
                'cameramode' => $cfg['cameramode'],
                'strings' => $strings,
            ]),
        ]));
        $PAGE->requires->js_call_amd('local_examheartbeat/beacon', 'init', [['attemptid' => (int) $attempt->id]]);
    }

    /**
     * Shows staff a link to the live dashboard while an exam runs and to the report afterwards.
     *
     * @param \core\hook\output\before_footer_html_generation $hook The hook.
     */
    private static function staff_link(\core\hook\output\before_footer_html_generation $hook): void {
        global $PAGE, $DB;
        if (!$PAGE->cm || $PAGE->cm->modname !== 'quiz' || !has_capability('local/examheartbeat:view', $PAGE->context)) {
            return;
        }
        $cfg = config_manager::get((int) $PAGE->cm->instance);
        if (!$cfg['enabled']) {
            return;
        }
        $now = time();
        [$restrict, $params] = access::restrict_sql(access::allowed_userids($PAGE->cm, $PAGE->context), 'userid');
        $live = $DB->count_records_select(
            'local_examheartbeat_session',
            'quizid = :quizid AND status <> :finished AND lastbeat > :recent' . $restrict,
            ['quizid' => $PAGE->cm->instance, 'finished' => logic::STATUS_FINISHED, 'recent' => $now - 300] + $params
        );
        $any = $live || $DB->record_exists('local_examheartbeat_session', ['quizid' => $PAGE->cm->instance]);
        $monitor = new \moodle_url('/local/examheartbeat/monitor.php', ['cmid' => $PAGE->cm->id]);
        $links = '';
        if ($live) {
            $links .= \html_writer::link(
                $monitor,
                \html_writer::span('', 'ehb-dot ehb-dot-live') . ' ' . get_string('qlink_live', 'local_examheartbeat', $live),
                ['class' => 'ehb-qlink-main is-live']
            );
        } else {
            $links .= \html_writer::link($monitor, get_string('openmonitor', 'local_examheartbeat'), ['class' => 'ehb-qlink-main']);
        }
        if ($any && has_capability('local/examheartbeat:report', $PAGE->context)) {
            $links .= \html_writer::link(
                new \moodle_url($monitor, ['open' => 'report']),
                get_string('openreport', 'local_examheartbeat'),
                ['class' => 'ehb-qlink-sub']
            );
        }
        if (
            $any && (has_capability('local/examheartbeat:report', $PAGE->context)
                || has_capability('local/examheartbeat:viewscreens', $PAGE->context))
        ) {
            $links .= \html_writer::link(
                new \moodle_url('/local/examheartbeat/learners.php', ['cmid' => $PAGE->cm->id]),
                get_string('lr_listlink', 'local_examheartbeat'),
                ['class' => 'ehb-qlink-sub']
            );
        }
        $hook->add_html(\html_writer::div($links, 'ehb ehb-qlink', ['data-theme' => 'light']));
    }

    /**
     * Tells a learner on the quiz start page what is monitored, before they start the attempt.
     *
     * @param \core\hook\output\before_footer_html_generation $hook The hook.
     */
    private static function learner_notice(\core\hook\output\before_footer_html_generation $hook): void {
        global $PAGE;
        if (
            !$PAGE->cm || $PAGE->cm->modname !== 'quiz' || has_capability('local/examheartbeat:view', $PAGE->context)
                || !has_capability('mod/quiz:attempt', $PAGE->context)
        ) {
            return;
        }
        $cfg = config_manager::get((int) $PAGE->cm->instance);
        if (!$cfg['enabled']) {
            return;
        }
        $hook->add_html(notice::html($cfg, screenshots::retention_days()));
        $PAGE->requires->js_amd_inline(notice::placement_js());
    }
}
