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
 * Everything pushed from a proctor to learners: messages, screen locks and screenshot requests.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class commands {
    /** @var string[] Allowed message levels. */
    public const LEVELS = ['info', 'warning', 'critical'];

    /** @var string[] Allowed ways to show a message. */
    public const STYLES = ['toast', 'drawer', 'modal'];

    /**
     * Cleans a message payload.
     *
     * @param array $payload Raw values: subject, body, level, style and requireack.
     * @return array Clean values.
     */
    public static function clean_message(array $payload): array {
        $subject = \core_text::substr(trim(clean_param((string) ($payload['subject'] ?? ''), PARAM_TEXT)), 0, 120);
        $body = \core_text::substr(trim(clean_param((string) ($payload['body'] ?? ''), PARAM_TEXT)), 0, 2000);
        if ($subject === '' && $body === '') {
            throw new \moodle_exception('emptymessage', 'local_examheartbeat');
        }
        $level = (string) ($payload['level'] ?? 'info');
        $style = (string) ($payload['style'] ?? 'drawer');
        return [
            'subject' => $subject,
            'body' => $body,
            'level' => in_array($level, self::LEVELS, true) ? $level : 'info',
            'style' => in_array($style, self::STYLES, true) ? $style : 'drawer',
            'requireack' => !empty($payload['requireack']),
        ];
    }

    /**
     * Sessions that should hear about something addressed to some learners.
     *
     * @param int $quizid Quiz id.
     * @param int[] $userids Learners, empty for everyone still taking the quiz.
     * @return \stdClass[]
     */
    private static function live_sessions(int $quizid, array $userids): array {
        global $DB;
        $select = 'quizid = :quizid AND status <> :finished';
        $params = ['quizid' => $quizid, 'finished' => logic::STATUS_FINISHED];
        if ($userids) {
            [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $select .= " AND userid $insql";
            $params += $inparams;
        }
        return $DB->get_records_select('local_examheartbeat_session', $select, $params);
    }

    /**
     * Creates the command rows, one per learner or a single broadcast.
     *
     * @param int $quizid Quiz id.
     * @param array $userids Learners, empty for a broadcast.
     * @param string $type Command type.
     * @param array $payload Command payload.
     * @param int $by The proctor.
     * @param int $now Current time.
     * @param int $expires When the command stops being delivered, 0 for never.
     * @return int[] Ids of the commands.
     */
    private static function create(
        int $quizid,
        array $userids,
        string $type,
        array $payload,
        int $by,
        int $now,
        int $expires
    ): array {
        global $DB;
        $targets = $userids ?: [0];
        $ids = [];
        foreach ($targets as $userid) {
            $ids[] = $DB->insert_record('local_examheartbeat_command', (object) [
                'quizid' => $quizid,
                'userid' => (int) $userid,
                'type' => $type,
                'payload' => json_encode($payload),
                'issuedby' => $by,
                'expires' => $expires,
                'timecreated' => $now,
            ]);
        }
        return $ids;
    }

    /**
     * Pushes a message.
     *
     * @param int $quizid Quiz id.
     * @param int[] $userids Learners, empty for everyone.
     * @param array $payload Raw message values.
     * @param int $by The proctor.
     * @param int|null $now Current time.
     * @return int Number of learners currently taking the quiz who will receive it.
     */
    public static function send_message(int $quizid, array $userids, array $payload, int $by, ?int $now = null): int {
        $now = $now ?? time();
        $clean = self::clean_message($payload);
        self::create($quizid, $userids, 'message', $clean, $by, $now, 0);
        $sessions = self::live_sessions($quizid, $userids);
        foreach ($sessions as $session) {
            events::log(
                (int) $quizid,
                (int) $session->id,
                (int) $session->userid,
                'message_sent',
                logic::SEV_INFO,
                $clean['subject'],
                '',
                $by,
                $now
            );
        }
        return count($sessions);
    }

    /**
     * Locks or unlocks learners' screens. Blocked learners are left out: only unblock() releases them.
     *
     * @param int $quizid Quiz id.
     * @param int[] $userids Learners, empty for everyone.
     * @param bool $lock True to lock, false to unlock.
     * @param string $message Text shown on the lock screen.
     * @param int $by The proctor.
     * @param int|null $now Current time.
     * @return int Number of learners affected right now.
     */
    public static function set_lock(int $quizid, array $userids, bool $lock, string $message, int $by, ?int $now = null): int {
        $now = $now ?? time();
        $payload = ['message' => \core_text::substr(trim(clean_param($message, PARAM_TEXT)), 0, 500)];
        if ($userids) {
            $states = self::lock_states($quizid, $userids);
            $userids = array_values(array_filter($userids, static fn($userid) => !$states[(int) $userid]['blocked']));
            if (!$userids) {
                // An empty list would address everyone.
                return 0;
            }
        }
        $sessions = self::live_sessions($quizid, $userids);
        $states = self::lock_states($quizid, array_column($sessions, 'userid'));
        $sessions = array_filter($sessions, static fn($session) => !$states[(int) $session->userid]['blocked']);
        self::create($quizid, $userids, $lock ? 'lock' : 'unlock', $payload, $by, $now, 0);
        foreach ($sessions as $session) {
            events::log(
                (int) $quizid,
                (int) $session->id,
                (int) $session->userid,
                $lock ? 'locked' : 'unlocked',
                $lock ? logic::SEV_WARNING : logic::SEV_INFO,
                $payload['message'],
                '',
                $by,
                $now
            );
        }
        return count($sessions);
    }

    /**
     * Asks learners to share their screen, even when the quiz does not ask everyone.
     *
     * The learner still decides: their browser shows the request and they can say no.
     *
     * @param int $quizid Quiz id.
     * @param int[] $userids Learners, empty for everyone.
     * @param int $by The proctor.
     * @param int|null $now Current time.
     * @return int Number of learners asked.
     */
    public static function request_screen(int $quizid, array $userids, int $by, ?int $now = null): int {
        global $DB;
        $now = $now ?? time();
        self::create($quizid, $userids, 'askscreen', ['by' => $by], $by, $now, $now + 600);
        $sessions = self::live_sessions($quizid, $userids);
        foreach ($sessions as $session) {
            $DB->set_field('local_examheartbeat_session', 'screenrequest', $now, ['id' => $session->id]);
            events::log(
                (int) $quizid,
                (int) $session->id,
                (int) $session->userid,
                'screenshare_requested',
                logic::SEV_INFO,
                '',
                '',
                $by,
                $now
            );
        }
        return count($sessions);
    }

    /**
     * Asks learners' browsers for a fresh screenshot.
     *
     * @param int $quizid Quiz id.
     * @param int[] $userids Learners, empty for everyone.
     * @param int $by The proctor.
     * @param int|null $now Current time.
     * @return int Number of learners asked.
     */
    public static function request_snapshot(int $quizid, array $userids, int $by, ?int $now = null): int {
        $now = $now ?? time();
        self::create($quizid, $userids, 'snapshot', ['by' => $by], $by, $now, $now + 120);
        $sessions = self::live_sessions($quizid, $userids);
        foreach ($sessions as $session) {
            events::log(
                (int) $quizid,
                (int) $session->id,
                (int) $session->userid,
                'snapshot_requested',
                logic::SEV_INFO,
                '',
                '',
                $by,
                $now
            );
        }
        return count($sessions);
    }

    /**
     * Whether a learner's screen is locked or the learner is blocked, and what it says.
     *
     * The most recent command that applies to the learner wins, whether it was aimed at them or at everyone. A block is
     * the exception: it stays until an unblock, whatever is locked or unlocked in between.
     *
     * @param int $quizid Quiz id.
     * @param int $userid Learner id.
     * @return array locked, blocked and message.
     */
    public static function lock_state(int $quizid, int $userid): array {
        return self::lock_states($quizid, [$userid])[$userid];
    }

    /**
     * Lock state of many learners with one query.
     *
     * @param int $quizid Quiz id.
     * @param int[] $userids Learner ids.
     * @return array[] locked, blocked and message, keyed by learner id.
     */
    public static function lock_states(int $quizid, array $userids): array {
        global $DB;
        $none = ['locked' => false, 'blocked' => false, 'message' => ''];
        $states = [];
        foreach ($userids as $userid) {
            $states[(int) $userid] = $none;
        }
        $rows = $DB->get_records_select(
            'local_examheartbeat_command',
            "quizid = :quizid AND type IN ('lock', 'unlock', 'block', 'unblock')",
            ['quizid' => $quizid],
            'id ASC',
            'id, userid, type, payload'
        );
        foreach ($rows as $row) {
            $payload = json_decode((string) $row->payload, true);
            $state = in_array($row->type, ['unlock', 'unblock'], true) ? $none : [
                'locked' => true,
                'blocked' => $row->type === 'block',
                'message' => (string) ($payload['message'] ?? ''),
            ];
            foreach ((int) $row->userid === 0 ? array_keys($states) : [(int) $row->userid] as $userid) {
                if (!isset($states[$userid]) || ($states[$userid]['blocked'] && in_array($row->type, ['lock', 'unlock'], true))) {
                    continue;
                }
                $states[$userid] = $state;
            }
        }
        return $states;
    }

    /**
     * Stops learners from continuing the exam and tells them why.
     *
     * The learner's browser shows a screen that cannot be dismissed. That is enforced by the page, so it
     * stops a learner who is following the rules, not one who tampers with their browser. Ending the attempt
     * as well, which the caller can do, is what makes it final on the server.
     *
     * @param int $quizid Quiz id.
     * @param int[] $userids Learners.
     * @param string $reason Text the learner sees.
     * @param int $by The proctor.
     * @param int|null $now Current time.
     * @return int Number of learners blocked right now.
     */
    public static function block(int $quizid, array $userids, string $reason, int $by, ?int $now = null): int {
        $now = $now ?? time();
        if (!$userids) {
            throw new \moodle_exception('blocktarget', 'local_examheartbeat');
        }
        $payload = ['message' => \core_text::substr(trim(clean_param($reason, PARAM_TEXT)), 0, 500)];
        self::create($quizid, $userids, 'block', $payload, $by, $now, 0);
        $sessions = self::live_sessions($quizid, $userids);
        foreach ($sessions as $session) {
            events::log(
                $quizid,
                (int) $session->id,
                (int) $session->userid,
                'blocked',
                logic::SEV_CRITICAL,
                $payload['message'],
                '',
                $by,
                $now
            );
            notes::save($quizid, [
                'userid' => (int) $session->userid,
                'category' => 'behaviour',
                'severity' => 3,
                'status' => notes::ADDRESSED,
                'summary' => get_string('blocknote', 'local_examheartbeat'),
                'detail' => $payload['message'],
                'resolution' => get_string('blocknote_resolution', 'local_examheartbeat'),
            ], $by, $now);
        }
        return count($sessions);
    }

    /**
     * Lets blocked or locked learners continue.
     *
     * @param int $quizid Quiz id.
     * @param int[] $userids Learners.
     * @param int $by The proctor.
     * @param int|null $now Current time.
     * @return int Number of learners released.
     */
    public static function unblock(int $quizid, array $userids, int $by, ?int $now = null): int {
        $now = $now ?? time();
        self::create($quizid, $userids, 'unblock', ['message' => ''], $by, $now, 0);
        $sessions = self::live_sessions($quizid, $userids);
        foreach ($sessions as $session) {
            events::log($quizid, (int) $session->id, (int) $session->userid, 'unblocked', logic::SEV_INFO, '', '', $by, $now);
        }
        return count($sessions);
    }

    /**
     * Hands a learner the commands they have not seen yet.
     *
     * @param \stdClass $session The learner's session.
     * @param int $now Current time.
     * @param string[] $types Command types this browser handles.
     * @return array[] Each with id, type and payload (JSON).
     */
    public static function pull(\stdClass $session, int $now, array $types = ['message', 'snapshot', 'askscreen']): array {
        global $DB;
        [$typesql, $typeparams] = $DB->get_in_or_equal($types ?: ['none'], SQL_PARAMS_NAMED, 'ct');
        $rows = $DB->get_records_sql(
            "SELECT c.*
               FROM {local_examheartbeat_command} c
              WHERE c.quizid = :quizid AND (c.userid = 0 OR c.userid = :userid)
                    AND c.type $typesql AND c.timecreated >= :since
                    AND (c.expires = 0 OR c.expires > :now)
                    AND NOT EXISTS (SELECT 1 FROM {local_examheartbeat_receipt} r
                                     WHERE r.commandid = c.id AND r.userid = :userid2)
           ORDER BY c.id ASC",
            [
                'quizid' => $session->quizid,
                'userid' => $session->userid,
                'userid2' => $session->userid,
                'since' => max(0, (int) $session->timestart - 300),
                'now' => $now,
            ] + $typeparams,
            0,
            10
        );
        $out = [];
        foreach ($rows as $row) {
            try {
                $DB->insert_record('local_examheartbeat_receipt', (object) [
                    'commandid' => $row->id,
                    'userid' => $session->userid,
                    'timedelivered' => $now,
                    'timeack' => 0,
                ]);
            } catch (\dml_write_exception $exception) {
                // Another request delivered it first.
                unset($exception);
                continue;
            }
            if ($row->type === 'message') {
                $payload = json_decode((string) $row->payload, true);
                events::log(
                    (int) $session->quizid,
                    (int) $session->id,
                    (int) $session->userid,
                    'message_delivered',
                    logic::SEV_INFO,
                    (string) ($payload['subject'] ?? ''),
                    '',
                    0,
                    $now
                );
            }
            $out[] = ['id' => (int) $row->id, 'type' => $row->type, 'payload' => (string) $row->payload];
        }
        return $out;
    }

    /**
     * Uses up a screenshot request that was delivered to a learner, so that it allows one upload only.
     *
     * @param \stdClass $session The learner's session.
     * @param int $now Current time.
     * @return bool Whether there was a request.
     */
    public static function take_snapshot_request(\stdClass $session, int $now): bool {
        global $DB;
        $receipts = $DB->get_records_sql(
            "SELECT r.id
               FROM {local_examheartbeat_receipt} r
               JOIN {local_examheartbeat_command} c ON c.id = r.commandid
              WHERE c.quizid = :quizid AND c.type = 'snapshot' AND r.userid = :userid
                    AND r.timeack = 0 AND r.timedelivered >= :since
           ORDER BY r.id ASC",
            ['quizid' => $session->quizid, 'userid' => $session->userid, 'since' => $now - 5 * MINSECS],
            0,
            1
        );
        if (!$receipts) {
            return false;
        }
        $DB->set_field('local_examheartbeat_receipt', 'timeack', $now, ['id' => reset($receipts)->id]);
        return true;
    }

    /**
     * A learner confirms they read a message.
     *
     * @param int $commandid Command id.
     * @param int $userid Learner id.
     * @param int $now Current time.
     */
    public static function acknowledge(int $commandid, int $userid, int $now): void {
        global $DB;
        $receipt = $DB->get_record('local_examheartbeat_receipt', ['commandid' => $commandid, 'userid' => $userid]);
        if (!$receipt || (int) $receipt->timeack > 0) {
            return;
        }
        $receipt->timeack = $now;
        $DB->update_record('local_examheartbeat_receipt', $receipt);
        $command = $DB->get_record('local_examheartbeat_command', ['id' => $commandid]);
        $session = $command ? sessions::latest_for_user((int) $command->quizid, $userid) : null;
        if ($session) {
            $payload = json_decode((string) $command->payload, true);
            events::log(
                (int) $session->quizid,
                (int) $session->id,
                $userid,
                'message_ack',
                logic::SEV_INFO,
                (string) ($payload['subject'] ?? ''),
                '',
                0,
                $now
            );
        }
    }

    /**
     * Messages sent for a quiz, with how many learners got and confirmed each.
     *
     * @param int $quizid Quiz id.
     * @param int[]|null $allowed Learners the viewer may see, null for all. Messages to everyone are always shown.
     * @param int $limit Maximum number of messages.
     * @return array[]
     */
    public static function list_messages(int $quizid, ?array $allowed = null, int $limit = 50): array {
        global $DB;
        // The list may hold a 0 for "nobody", which here also stands for messages to everyone.
        [$restrict, $params] = access::restrict_sql($allowed === null ? null : array_merge([0], $allowed), 'c.userid');
        [$delivered, $dparams] = access::restrict_sql($allowed, 'r.userid');
        [$acked, $aparams] = access::restrict_sql($allowed, 'r2.userid');
        [$running, $lparams] = access::restrict_sql($allowed, 'userid');
        $rows = $DB->get_records_sql(
            "SELECT c.id, c.userid, c.payload, c.issuedby, c.timecreated,
                    (SELECT COUNT(1) FROM {local_examheartbeat_receipt} r WHERE r.commandid = c.id$delivered) AS delivered,
                    (SELECT COUNT(1) FROM {local_examheartbeat_receipt} r2
                      WHERE r2.commandid = c.id AND r2.timeack > 0$acked) AS acked
               FROM {local_examheartbeat_command} c
              WHERE c.quizid = :quizid AND c.type = 'message' $restrict
           ORDER BY c.id DESC",
            ['quizid' => $quizid] + $params + $dparams + $aparams,
            0,
            $limit
        );
        $live = $DB->count_records_select(
            'local_examheartbeat_session',
            'quizid = :quizid AND status <> :finished' . $running,
            ['quizid' => $quizid, 'finished' => logic::STATUS_FINISHED] + $lparams
        );
        $names = access::names(array_merge(array_column($rows, 'issuedby'), array_column($rows, 'userid')));
        $out = [];
        foreach ($rows as $row) {
            $payload = json_decode((string) $row->payload, true) ?: [];
            $out[] = [
                'id' => (int) $row->id,
                'time' => (int) $row->timecreated,
                'subject' => (string) ($payload['subject'] ?? ''),
                'body' => (string) ($payload['body'] ?? ''),
                'level' => (string) ($payload['level'] ?? 'info'),
                'style' => (string) ($payload['style'] ?? 'drawer'),
                'requireack' => !empty($payload['requireack']),
                'userid' => (int) $row->userid,
                'target' => (int) $row->userid === 0 ? '' : ($names[(int) $row->userid] ?? ''),
                'by' => $names[(int) $row->issuedby] ?? '',
                'delivered' => (int) $row->delivered,
                'acked' => (int) $row->acked,
                'expected' => (int) $row->userid === 0 ? $live : 1,
            ];
        }
        return $out;
    }
}
