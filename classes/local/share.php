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
 * Getting the report to people outside the exam room: email and read only links.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class share {
    /** @var int Most addresses per email action. */
    public const MAXRECIPIENTS = 10;

    /**
     * Creates a read only link that works without logging in.
     *
     * @param int $quizid Quiz id.
     * @param int $by Who creates it.
     * @param bool $anonymise Whether learners are shown as pseudonyms.
     * @param int $days Days the link works, 0 for no expiry.
     * @param int|null $now Current time.
     * @return \stdClass The share record.
     */
    public static function create_link(int $quizid, int $by, bool $anonymise, int $days, ?int $now = null): \stdClass {
        global $DB;
        $now = $now ?? time();
        $days = logic::clamp($days, 0, 365);
        $id = $DB->insert_record('local_examheartbeat_share', (object) [
            'quizid' => $quizid,
            'token' => bin2hex(random_bytes(24)),
            'anonymise' => $anonymise ? 1 : 0,
            'createdby' => $by,
            'expires' => $days ? $now + $days * DAYSECS : 0,
            'revoked' => 0,
            'views' => 0,
            'timecreated' => $now,
        ]);
        return $DB->get_record('local_examheartbeat_share', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * The address of a share link.
     *
     * @param string $token Link token.
     * @return string
     */
    public static function url(string $token): string {
        return (new \moodle_url('/local/examheartbeat/share.php', ['t' => $token]))->out(false);
    }

    /**
     * Switches a link off.
     *
     * @param int $shareid Share id.
     * @param int $quizid Quiz id.
     */
    public static function revoke(int $shareid, int $quizid): void {
        global $DB;
        $DB->set_field('local_examheartbeat_share', 'revoked', 1, ['id' => $shareid, 'quizid' => $quizid]);
    }

    /**
     * Links of a quiz.
     *
     * @param int $quizid Quiz id.
     * @return array[]
     */
    public static function list_links(int $quizid): array {
        global $DB;
        $rows = $DB->get_records('local_examheartbeat_share', ['quizid' => $quizid], 'id DESC');
        $names = access::names(array_column($rows, 'createdby'));
        $out = [];
        $now = time();
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row->id,
                'url' => self::url($row->token),
                'anonymise' => (bool) $row->anonymise,
                'by' => $names[(int) $row->createdby] ?? '',
                'created' => (int) $row->timecreated,
                'expires' => (int) $row->expires,
                'active' => !$row->revoked && (!$row->expires || $row->expires > $now),
                'views' => (int) $row->views,
            ];
        }
        return $out;
    }

    /**
     * Finds a link that may still be used, and counts the view.
     *
     * @param string $token Link token.
     * @param int $now Current time.
     * @return \stdClass|null
     */
    public static function resolve(string $token, int $now): ?\stdClass {
        global $DB;
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }
        $row = $DB->get_record('local_examheartbeat_share', ['token' => $token]);
        if (!$row || $row->revoked || ($row->expires && $row->expires < $now)) {
            return null;
        }
        $DB->set_field('local_examheartbeat_share', 'views', (int) $row->views + 1, ['id' => $row->id]);
        return $row;
    }

    /**
     * Emails the report.
     *
     * @param \stdClass $quiz Quiz record.
     * @param array $report The report, already anonymised when that was asked for.
     * @param string[] $addresses Recipients.
     * @param string $message Note from the sender.
     * @param \stdClass $from The sender.
     * @return array sent and failed address lists.
     */
    public static function email(\stdClass $quiz, array $report, array $addresses, string $message, \stdClass $from): array {
        $addresses = array_values(array_unique(array_map('trim', $addresses)));
        if (!$addresses || count($addresses) > self::MAXRECIPIENTS) {
            throw new \moodle_exception('badrecipients', 'local_examheartbeat', '', self::MAXRECIPIENTS);
        }
        $blocks = report_format::blocks($report);
        $note = trim(clean_param($message, PARAM_TEXT));
        $html = ($note !== '' ? '<p>' . s($note) . '</p><hr>' : '') . report_format::html($blocks, true);
        $text = ($note !== '' ? $note . "\n\n----\n\n" : '') . report_format::text($blocks);
        $subject = get_string('email_subject', 'local_examheartbeat', format_string($quiz->name));
        $sent = [];
        $failed = [];
        foreach ($addresses as $address) {
            if (!validate_email($address)) {
                $failed[] = $address;
                continue;
            }
            $to = \core_user::get_noreply_user();
            $to->id = -99;
            $to->email = $address;
            $to->firstname = $address;
            $to->lastname = '';
            $to->mailformat = 1;
            $to->emailstop = 0;
            $ok = email_to_user(
                $to,
                \core_user::get_noreply_user(),
                $subject,
                $text,
                $html,
                '',
                '',
                true,
                $from->email,
                fullname($from)
            );
            if ($ok) {
                $sent[] = $address;
            } else {
                $failed[] = $address;
            }
        }
        if ($sent) {
            events::log((int) $quiz->id, 0, 0, 'report_shared', logic::SEV_INFO, implode(', ', $sent), '', (int) $from->id, time());
        }
        return ['sent' => $sent, 'failed' => $failed];
    }
}
