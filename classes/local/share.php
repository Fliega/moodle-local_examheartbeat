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

    /** @var int Most report emails one person may send in an hour. */
    public const MAXEMAILS = 20;

    /** @var int Longest time a link may work, in days. */
    public const MAXDAYS = 90;

    /**
     * Creates a read only link that works without logging in.
     *
     * Only a hash of the token is stored, so the address can be shown once, right here.
     *
     * @param int $quizid Quiz id.
     * @param int $by Who creates it.
     * @param bool $anonymise Whether learners are shown as pseudonyms.
     * @param int $days Days the link works, 1 to 90.
     * @param int|null $now Current time.
     * @return array The share record and the token of the link.
     */
    public static function create_link(int $quizid, int $by, bool $anonymise, int $days, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $days = logic::clamp($days, 1, self::MAXDAYS);
        $token = bin2hex(random_bytes(24));
        $id = $DB->insert_record('local_examheartbeat_share', (object) [
            'quizid' => $quizid,
            'token' => self::hash($token),
            'anonymise' => $anonymise ? 1 : 0,
            'createdby' => $by,
            'expires' => $now + $days * DAYSECS,
            'revoked' => 0,
            'views' => 0,
            'timecreated' => $now,
        ]);
        events::log($quizid, 0, 0, 'link_created', logic::SEV_INFO, '#' . $id, '', $by, $now);
        return [$DB->get_record('local_examheartbeat_share', ['id' => $id], '*', MUST_EXIST), $token];
    }

    /**
     * What is stored of a token.
     *
     * @param string $token Link token.
     * @return string
     */
    private static function hash(string $token): string {
        return hash('sha256', $token);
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
     * @param int $by Who switches it off.
     * @param int $owner Only when this person created it, 0 for any link.
     */
    public static function revoke(int $shareid, int $quizid, int $by, int $owner = 0): void {
        global $DB;
        $conditions = ['id' => $shareid, 'quizid' => $quizid, 'revoked' => 0] + ($owner ? ['createdby' => $owner] : []);
        if (!$DB->record_exists('local_examheartbeat_share', $conditions)) {
            return;
        }
        $DB->set_field('local_examheartbeat_share', 'revoked', 1, $conditions);
        events::log($quizid, 0, 0, 'link_revoked', logic::SEV_INFO, '#' . $shareid, '', $by, time());
    }

    /**
     * Links of a quiz.
     *
     * @param int $quizid Quiz id.
     * @param int $owner Only links this person created, 0 for all.
     * @return array[]
     */
    public static function list_links(int $quizid, int $owner = 0): array {
        global $DB;
        $conditions = ['quizid' => $quizid] + ($owner ? ['createdby' => $owner] : []);
        $rows = $DB->get_records('local_examheartbeat_share', $conditions, 'id DESC');
        $names = access::names(array_column($rows, 'createdby'));
        $out = [];
        $now = time();
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row->id,
                'anonymise' => (bool) $row->anonymise,
                'by' => $names[(int) $row->createdby] ?? '',
                'created' => (int) $row->timecreated,
                'expires' => (int) $row->expires,
                'active' => !$row->revoked && $row->expires > $now,
                'views' => (int) $row->views,
            ];
        }
        return $out;
    }

    /**
     * Finds a link that may still be used, and counts the view.
     *
     * A link works only as long as the person who created it may share the report of this quiz.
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
        $row = $DB->get_record('local_examheartbeat_share', ['token' => self::hash($token)]);
        if (!$row || $row->revoked || $row->expires < $now) {
            return null;
        }
        $cm = get_coursemodule_from_instance('quiz', (int) $row->quizid, 0, false, IGNORE_MISSING);
        $creator = $DB->record_exists('user', ['id' => $row->createdby, 'deleted' => 0, 'suspended' => 0]);
        if (!$cm || !$creator) {
            return null;
        }
        $capabilities = ['local/examheartbeat:share', 'local/examheartbeat:report'];
        if (!has_all_capabilities($capabilities, \context_module::instance($cm->id), (int) $row->createdby)) {
            return null;
        }
        $DB->set_field('local_examheartbeat_share', 'views', (int) $row->views + 1, ['id' => $row->id]);
        return $row;
    }

    /**
     * The report a link shows: the learners its creator may see, without names when the link hides them.
     *
     * @param \stdClass $link The share record.
     * @param \stdClass $quiz Quiz record.
     * @param int $now Current time.
     * @return array
     */
    public static function report(\stdClass $link, \stdClass $quiz, int $now): array {
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, 0, false, MUST_EXIST);
        $allowed = access::allowed_userids($cm, \context_module::instance($cm->id), (int) $link->createdby);
        $data = report::build($quiz, $cm, $allowed, $now);
        return $link->anonymise ? report::anonymise($data) : $data;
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
        global $DB;
        $addresses = array_values(array_unique(array_map('trim', $addresses)));
        if (!$addresses || count($addresses) > self::MAXRECIPIENTS) {
            throw new \moodle_exception('badrecipients', 'local_examheartbeat', '', self::MAXRECIPIENTS);
        }
        $recent = $DB->count_records_select(
            'local_examheartbeat_event',
            "actorid = :actorid AND type = 'report_shared' AND timecreated > :since",
            ['actorid' => $from->id, 'since' => time() - HOURSECS]
        );
        if ($recent >= self::MAXEMAILS) {
            throw new \moodle_exception('emaillimit', 'local_examheartbeat', '', self::MAXEMAILS);
        }
        $blocks = report_format::blocks($report);
        $note = trim(clean_param($message, PARAM_TEXT));
        $html = ($note !== '' ? '<p>' . s($note) . '</p><hr>' : '') . report_format::html($blocks, true);
        $text = ($note !== '' ? $note . "\n\n----\n\n" : '') . report_format::text($blocks);
        $subject = get_string('email_subject', 'local_examheartbeat', format_string($quiz->name, true, ['escape' => false]));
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
