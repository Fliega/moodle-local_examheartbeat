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
 * Screenshots shared by learners, stored with the file API.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class screenshots {
    /** @var int Largest accepted image in bytes. */
    public const MAXBYTES = 614400;

    /** @var int Most scheduled screenshots kept per attempt: about seven hours at the shortest interval of five seconds. */
    public const MAXPERATTEMPT = 5000;

    /** @var string File area name. */
    public const AREA = 'screenshot';

    /**
     * Checks and stores a screenshot.
     *
     * @param \stdClass $session The learner's session.
     * @param string $base64 Image data, with or without a data URL prefix.
     * @param string $reason Why it was taken: periodic or requested.
     * @param int $width Image width.
     * @param int $height Image height.
     * @param int $now Current time.
     * @return int Screenshot id.
     */
    public static function store(\stdClass $session, string $base64, string $reason, int $width, int $height, int $now): int {
        global $DB;
        $base64 = preg_replace('#^data:image/jpeg;base64,#', '', $base64);
        $binary = base64_decode($base64, true);
        if (
            $binary === false
                || strlen($binary) < 100
                || strlen($binary) > self::MAXBYTES
                || substr($binary, 0, 3) !== "\xFF\xD8\xFF"
        ) {
            throw new \moodle_exception('badscreenshot', 'local_examheartbeat');
        }
        $cfg = config_manager::get((int) $session->quizid);
        $last = $DB->get_field_sql(
            'SELECT MAX(timecreated) FROM {local_examheartbeat_shot} WHERE sessionid = :sessionid',
            ['sessionid' => $session->id]
        );
        // The browser names the reason. It counts as requested only while a proctor's request is open, once per request.
        $reason = $reason === 'requested' && commands::take_snapshot_request($session, $now) ? 'requested' : 'periodic';
        if ($reason === 'periodic') {
            if ($last && $now - (int) $last < max(4, (int) ($cfg['shotinterval'] / 2))) {
                throw new \moodle_exception('screenshottoofast', 'local_examheartbeat');
            }
            if ($DB->count_records('local_examheartbeat_shot', ['sessionid' => $session->id]) >= self::MAXPERATTEMPT) {
                throw new \moodle_exception('screenshotlimit', 'local_examheartbeat');
            }
        }
        $id = $DB->insert_record('local_examheartbeat_shot', (object) [
            'quizid' => $session->quizid,
            'cmid' => $session->cmid,
            'sessionid' => $session->id,
            'userid' => $session->userid,
            'reason' => $reason,
            'filesize' => strlen($binary),
            'width' => logic::clamp($width, 0, 10000),
            'height' => logic::clamp($height, 0, 10000),
            'timecreated' => $now,
        ]);
        $context = \context_module::instance((int) $session->cmid);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'local_examheartbeat',
            'filearea' => self::AREA,
            'itemid' => $id,
            'filepath' => '/',
            'filename' => $id . '.jpg',
            'mimetype' => 'image/jpeg',
            'userid' => $session->userid,
        ], $binary);
        events::log(
            (int) $session->quizid,
            (int) $session->id,
            (int) $session->userid,
            'snapshot_taken',
            logic::SEV_INFO,
            $reason,
            '',
            0,
            $now
        );
        return (int) $id;
    }

    /**
     * Recent screenshots of a learner, newest first.
     *
     * @param int $quizid Quiz id.
     * @param int $userid Learner id.
     * @param int $limit Maximum number.
     * @return array[]
     */
    public static function recent(int $quizid, int $userid, int $limit = 12): array {
        global $DB;
        $rows = $DB->get_records(
            'local_examheartbeat_shot',
            ['quizid' => $quizid, 'userid' => $userid],
            'id DESC',
            '*',
            0,
            $limit
        );
        $out = [];
        foreach ($rows as $row) {
            $url = \moodle_url::make_pluginfile_url(
                \context_module::instance((int) $row->cmid)->id,
                'local_examheartbeat',
                self::AREA,
                $row->id,
                '/',
                $row->id . '.jpg'
            );
            $out[] = [
                'id' => (int) $row->id,
                'time' => (int) $row->timecreated,
                'reason' => $row->reason,
                'url' => $url->out(false),
                'width' => (int) $row->width,
                'height' => (int) $row->height,
            ];
        }
        return $out;
    }

    /**
     * How many days screenshots are kept, 0 for until the quiz is deleted.
     *
     * @return int
     */
    public static function retention_days(): int {
        $days = get_config('local_examheartbeat', 'shotretention');
        return ($days === false || $days === '' || $days === null) ? 90 : max(0, (int) $days);
    }

    /**
     * When the oldest screenshot of a quiz will be deleted by the cleanup task.
     *
     * @param int $quizid Quiz id.
     * @return array days (retention), oldest (time taken, 0 if none), deleteat (0 when kept forever or none).
     */
    public static function expiry(int $quizid): array {
        global $DB;
        $days = self::retention_days();
        $oldest = (int) $DB->get_field_sql(
            'SELECT MIN(timecreated) FROM {local_examheartbeat_shot} WHERE quizid = :quizid',
            ['quizid' => $quizid]
        );
        return [
            'days' => $days,
            'oldest' => $oldest,
            'deleteat' => ($days > 0 && $oldest) ? $oldest + $days * DAYSECS : 0,
        ];
    }

    /**
     * Screenshot counts per monitored session of a quiz.
     *
     * @param int $quizid Quiz id.
     * @return array[] count, first and last time, keyed by session id.
     */
    public static function counts(int $quizid): array {
        global $DB;
        $rows = $DB->get_records_sql(
            'SELECT sessionid, COUNT(1) AS n, MIN(timecreated) AS firstshot, MAX(timecreated) AS lastshot
               FROM {local_examheartbeat_shot}
              WHERE quizid = :quizid
           GROUP BY sessionid',
            ['quizid' => $quizid]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->sessionid] = [
                'count' => (int) $row->n,
                'first' => (int) $row->firstshot,
                'last' => (int) $row->lastshot,
            ];
        }
        return $out;
    }

    /**
     * Screenshots of one monitored attempt, oldest first.
     *
     * @param \stdClass $session The session.
     * @param int $offset First row.
     * @param int $limit Most rows, 0 for all.
     * @return array[]
     */
    public static function for_session(\stdClass $session, int $offset = 0, int $limit = 0): array {
        global $DB;
        $rows = $DB->get_records(
            'local_examheartbeat_shot',
            ['sessionid' => $session->id],
            'timecreated ASC, id ASC',
            '*',
            $offset,
            $limit
        );
        $contextid = \context_module::instance((int) $session->cmid)->id;
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row->id,
                'time' => (int) $row->timecreated,
                'reason' => $row->reason,
                'width' => (int) $row->width,
                'height' => (int) $row->height,
                'filesize' => (int) $row->filesize,
                'url' => \moodle_url::make_pluginfile_url(
                    $contextid,
                    'local_examheartbeat',
                    self::AREA,
                    $row->id,
                    '/',
                    $row->id . '.jpg'
                )->out(false),
            ];
        }
        return $out;
    }

    /**
     * The stored image of a screenshot.
     *
     * @param int $cmid Course module id.
     * @param int $shotid Screenshot id.
     * @return \stored_file|null
     */
    public static function file(int $cmid, int $shotid): ?\stored_file {
        $context = \context_module::instance($cmid);
        $file = get_file_storage()->get_file($context->id, 'local_examheartbeat', self::AREA, $shotid, '/', $shotid . '.jpg');
        return $file ?: null;
    }

    /**
     * Builds a ZIP of the screenshots of some sessions, one folder per learner and attempt, with an index.
     *
     * @param \stdClass[] $sessions Sessions with attemptno set.
     * @param string[] $names Learner names keyed by user id.
     * @param string $path Where to write the archive.
     * @return int Number of images added.
     */
    public static function zip(array $sessions, array $names, string $path): int {
        $files = [];
        $index = [['learner', 'attempt', 'time', 'reason', 'width', 'height', 'file']];
        $added = 0;
        foreach ($sessions as $session) {
            $name = $names[(int) $session->userid] ?? (string) $session->userid;
            $folder = clean_filename($name . ' - attempt ' . (int) $session->attemptno . ' - ' . (int) $session->userid);
            foreach (self::for_session($session) as $shot) {
                $file = self::file((int) $session->cmid, $shot['id']);
                if (!$file) {
                    continue;
                }
                $entry = $folder . '/' . userdate(
                    $shot['time'],
                    '%Y-%m-%d_%H-%M-%S',
                    99,
                    false
                ) . '_' . $shot['reason'] . '_' . $shot['id'] . '.jpg';
                $files[$entry] = $file;
                $index[] = [
                    $name, (int) $session->attemptno, userdate($shot['time'], '%Y-%m-%d %H:%M:%S'), $shot['reason'],
                    $shot['width'], $shot['height'], $entry,
                ];
                $added++;
            }
        }
        $csv = '';
        foreach ($index as $line) {
            $csv .= implode(',', array_map(static function ($v) {
                $v = (string) $v;
                if ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) {
                    $v = "'" . $v;
                }
                return '"' . str_replace('"', '""', $v) . '"';
            }, $line)) . "\r\n";
        }
        $files['index.csv'] = [$csv];
        get_file_packer('application/zip')->archive_to_pathname($files, $path);
        return $added;
    }

    /**
     * Deletes screenshots older than the retention period, or all screenshots of a quiz.
     *
     * @param int $before Delete shots created before this time.
     * @param int $quizid Quiz id, 0 for every quiz.
     * @return int Number deleted.
     */
    public static function purge(int $before, int $quizid = 0): int {
        global $DB;
        $select = 'timecreated < :before';
        $params = ['before' => $before];
        if ($quizid) {
            $select .= ' AND quizid = :quizid';
            $params['quizid'] = $quizid;
        }
        $rows = $DB->get_records_select('local_examheartbeat_shot', $select, $params, '', 'id, cmid');
        $fs = get_file_storage();
        foreach ($rows as $row) {
            $context = \context_module::instance((int) $row->cmid, IGNORE_MISSING);
            if ($context) {
                $fs->delete_area_files($context->id, 'local_examheartbeat', self::AREA, $row->id);
            }
        }
        if ($rows) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_keys($rows), SQL_PARAMS_NAMED);
            $DB->delete_records_select('local_examheartbeat_shot', "id $insql", $inparams);
        }
        return count($rows);
    }
}
