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
 * The incident log: what happened, to whom, when and where, and how it ended.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notes {
    /** @var int Reported, nobody on it yet. */
    public const OPEN = 0;

    /** @var int Passed on to someone else. */
    public const ESCALATED = 1;

    /** @var int A fix or answer was given. */
    public const ADDRESSED = 2;

    /** @var int Closed. */
    public const CLOSED = 3;

    /** @var string[] Kinds of incident. Each needs the string cat_<name>. */
    public const CATEGORIES = [
        'technical', 'connectivity', 'power', 'seb', 'camera', 'device', 'identity', 'behaviour', 'accessibility', 'content',
        'environment', 'other',
    ];

    /**
     * Cleans and validates the fields of a note.
     *
     * @param array $d Raw fields.
     * @return array Clean fields.
     */
    public static function clean(array $d): array {
        $summary = \core_text::substr(trim(clean_param((string) ($d['summary'] ?? ''), PARAM_TEXT)), 0, 255);
        if ($summary === '') {
            throw new \moodle_exception('emptynote', 'local_examheartbeat');
        }
        $category = (string) ($d['category'] ?? 'other');
        $status = logic::clamp($d['status'] ?? self::OPEN, self::OPEN, self::CLOSED);
        return [
            'userid' => max(0, (int) ($d['userid'] ?? 0)),
            'alertid' => max(0, (int) ($d['alertid'] ?? 0)),
            'category' => in_array($category, self::CATEGORIES, true) ? $category : 'other',
            'severity' => logic::clamp($d['severity'] ?? 1, 1, 3),
            'status' => $status,
            'showstopper' => empty($d['showstopper']) ? 0 : 1,
            'escalatedto' => \core_text::substr(trim(clean_param((string) ($d['escalatedto'] ?? ''), PARAM_TEXT)), 0, 100),
            'location' => \core_text::substr(trim(clean_param((string) ($d['location'] ?? ''), PARAM_TEXT)), 0, 255),
            'summary' => $summary,
            'detail' => trim(clean_param((string) ($d['detail'] ?? ''), PARAM_TEXT)),
            'resolution' => trim(clean_param((string) ($d['resolution'] ?? ''), PARAM_TEXT)),
            'occurred' => max(0, (int) ($d['occurred'] ?? 0)),
        ];
    }

    /**
     * Describes what changed between two versions of a note, for the audit trail.
     *
     * @param array $old Previous values.
     * @param array $new New values.
     * @return string[] Action to detail.
     */
    public static function diff(array $old, array $new): array {
        $changes = [];
        if ((int) $old['status'] !== (int) $new['status']) {
            $changes['status'] = $old['status'] . '>' . $new['status'];
        }
        if ((int) $old['showstopper'] !== (int) $new['showstopper']) {
            $changes['showstopper'] = (string) $new['showstopper'];
        }
        if ((string) $old['escalatedto'] !== (string) $new['escalatedto']) {
            $changes['escalated'] = (string) $new['escalatedto'];
        }
        if ((string) $old['resolution'] !== (string) $new['resolution']) {
            $changes['resolution'] = \core_text::substr((string) $new['resolution'], 0, 200);
        }
        foreach (['category', 'severity', 'location', 'summary', 'detail', 'occurred'] as $field) {
            if ((string) $old[$field] !== (string) $new[$field]) {
                $changes['edited'] = $field;
                break;
            }
        }
        return $changes;
    }

    /**
     * Creates or updates a note.
     *
     * Moving a note to escalated needs someone to escalate to, and the first time it is addressed or closed
     * the resolution time is stamped. Reopening clears it.
     *
     * @param int $quizid Quiz id.
     * @param array $data Raw fields, with an id to update.
     * @param int $by The author or editor.
     * @param int|null $now Current time.
     * @return int Note id.
     */
    public static function save(int $quizid, array $data, int $by, ?int $now = null): int {
        global $DB;
        $now = $now ?? time();
        $clean = self::clean($data);
        if ($clean['status'] === self::ESCALATED && $clean['escalatedto'] === '') {
            throw new \moodle_exception('needescalatedto', 'local_examheartbeat');
        }
        $session = $clean['userid'] ? sessions::latest_for_user($quizid, $clean['userid']) : null;
        $id = (int) ($data['id'] ?? 0);
        if ($id) {
            $note = $DB->get_record('local_examheartbeat_note', ['id' => $id, 'quizid' => $quizid], '*', MUST_EXIST);
            $changes = self::diff((array) $note, $clean);
            foreach ($clean as $field => $value) {
                if ($field !== 'userid') {
                    $note->$field = $value;
                }
            }
            $resolved = $clean['status'] >= self::ADDRESSED;
            $note->timeresolved = $resolved ? ((int) $note->timeresolved ?: $now) : 0;
            $note->timemodified = $now;
            $DB->update_record('local_examheartbeat_note', $note);
            foreach ($changes as $action => $detail) {
                self::audit($id, $by, $action, $detail, $now);
            }
            return $id;
        }
        $id = $DB->insert_record('local_examheartbeat_note', (object) ($clean + [
            'quizid' => $quizid,
            'sessionid' => $session ? (int) $session->id : 0,
            'authorid' => $by,
            'occurred' => $clean['occurred'] ?: $now,
            'timeresolved' => $clean['status'] >= self::ADDRESSED ? $now : 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]));
        self::audit($id, $by, 'created', $clean['summary'], $now);
        if ($session) {
            events::log(
                $quizid,
                (int) $session->id,
                (int) $session->userid,
                'note_added',
                $clean['severity'],
                $clean['summary'],
                '',
                $by,
                $now
            );
        }
        if ($clean['alertid']) {
            try {
                alerts::acknowledge($clean['alertid'], $quizid, $by, $clean['summary']);
            } catch (\moodle_exception $exception) {
                unset($exception);
            }
        }
        return (int) $id;
    }

    /**
     * Appends to the audit trail.
     *
     * @param int $noteid Note id.
     * @param int $by Who did it.
     * @param string $action What happened.
     * @param string $detail Short detail.
     * @param int $now Current time.
     */
    private static function audit(int $noteid, int $by, string $action, string $detail, int $now): void {
        global $DB;
        $DB->insert_record('local_examheartbeat_notelog', (object) [
            'noteid' => $noteid,
            'actorid' => $by,
            'action' => $action,
            'detail' => \core_text::substr($detail, 0, 255),
            'timecreated' => $now,
        ]);
    }

    /**
     * Notes of a quiz.
     *
     * @param int $quizid Quiz id.
     * @param int[]|null $allowed Learners the viewer may see, null for all. Exam wide notes are always shown.
     * @param int $userid Only notes about this learner, 0 for all.
     * @return array[] Newest incident first.
     */
    public static function all(int $quizid, ?array $allowed = null, int $userid = 0): array {
        global $DB;
        $select = 'quizid = :quizid';
        $params = ['quizid' => $quizid];
        if ($userid) {
            $select .= ' AND userid = :userid';
            $params['userid'] = $userid;
        }
        if ($allowed !== null) {
            [$insql, $inparams] = $DB->get_in_or_equal($allowed, SQL_PARAMS_NAMED, 'alw');
            $select .= " AND (userid = 0 OR userid $insql)";
            $params += $inparams;
        }
        $rows = $DB->get_records_select('local_examheartbeat_note', $select, $params, 'occurred DESC, id DESC');
        $names = access::names(array_merge(array_column($rows, 'userid'), array_column($rows, 'authorid')));
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row->id,
                'userid' => (int) $row->userid,
                'name' => (int) $row->userid ? ($names[(int) $row->userid] ?? '?') : '',
                'author' => $names[(int) $row->authorid] ?? '',
                'alertid' => (int) $row->alertid,
                'category' => $row->category,
                'severity' => (int) $row->severity,
                'status' => (int) $row->status,
                'showstopper' => (bool) $row->showstopper,
                'escalatedto' => $row->escalatedto,
                'location' => $row->location,
                'summary' => $row->summary,
                'detail' => (string) $row->detail,
                'resolution' => (string) $row->resolution,
                'occurred' => (int) $row->occurred,
                'resolved' => (int) $row->timeresolved,
                'created' => (int) $row->timecreated,
                'modified' => (int) $row->timemodified,
            ];
        }
        return $out;
    }

    /**
     * The learner a note is about.
     *
     * @param int $noteid Note id.
     * @param int $quizid Quiz id.
     * @return int Learner id, 0 for an exam wide note.
     */
    public static function learner(int $noteid, int $quizid): int {
        global $DB;
        return (int) $DB->get_field('local_examheartbeat_note', 'userid', ['id' => $noteid, 'quizid' => $quizid], MUST_EXIST);
    }

    /**
     * The audit trail of one note.
     *
     * @param int $noteid Note id.
     * @param int $quizid Quiz id.
     * @return array[] Oldest first.
     */
    public static function history(int $noteid, int $quizid): array {
        global $DB;
        $DB->get_record('local_examheartbeat_note', ['id' => $noteid, 'quizid' => $quizid], 'id', MUST_EXIST);
        $rows = $DB->get_records('local_examheartbeat_notelog', ['noteid' => $noteid], 'id ASC');
        $names = access::names(array_column($rows, 'actorid'));
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'action' => $row->action,
                'detail' => $row->detail,
                'actor' => $names[(int) $row->actorid] ?? '',
                'time' => (int) $row->timecreated,
            ];
        }
        return $out;
    }
}
