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
 * Tests that nothing is left of a deleted quiz, and for the upgrade of older data.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\local\quiz_data
 * @covers \local_examheartbeat\observer
 * @covers \local_examheartbeat\task\cleanup_task
 */
final class quiz_data_test extends \advanced_testcase {
    /** @var string[] Every table of the plugin. */
    private const TABLES = [
        'config', 'session', 'event', 'alert', 'command', 'receipt', 'shot', 'rtc', 'stat', 'note', 'notelog', 'share',
    ];

    /**
     * Creates an exam with a row in every table.
     *
     * @return \stdClass The exam.
     */
    private function create_full_exam(): \stdClass {
        global $DB;
        $generator = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat');
        $exam = $generator->create_exam();
        $session = $generator->create_session($exam);
        $quizid = (int) $exam->quiz->id;
        $userid = (int) $session->userid;
        config_manager::row($quizid);
        commands::send_message($quizid, [$userid], ['subject' => 'Hello', 'body' => 'Text'], 2);
        commands::pull($session, time());
        notes::save($quizid, ['summary' => 'Incident', 'userid' => $userid], 2);
        share::create_link($quizid, 2, true, 14);
        live::rtc_start($session, 2, time());
        stats::beat($quizid, time());
        $common = ['quizid' => $quizid, 'sessionid' => $session->id, 'userid' => $userid, 'timecreated' => time()];
        $DB->insert_record('local_examheartbeat_shot', (object) ($common + ['cmid' => $exam->cm->id]));
        $DB->insert_record('local_examheartbeat_alert', (object) ($common + [
            'type' => 'tabswitch',
            'severity' => 2,
            'note' => '',
        ]));
        return $exam;
    }

    /**
     * Rows per table.
     *
     * @return int[]
     */
    private function counts(): array {
        global $DB;
        $counts = [];
        foreach (self::TABLES as $table) {
            $counts[$table] = $DB->count_records('local_examheartbeat_' . $table);
        }
        return $counts;
    }

    /**
     * Deleting a quiz deletes what was recorded about it, and nothing about other quizzes.
     */
    public function test_quiz_deleted(): void {
        $this->resetAfterTest();
        set_config('coursebinenable', 0, 'tool_recyclebin');
        $this->create_full_exam();
        $before = $this->counts();
        $this->assertNotContains(0, $before);
        $exam = $this->create_full_exam();
        $this->assertNotEquals($before, $this->counts());

        $actions = \core_courseformat\formatactions::cm((int) $exam->cm->course);
        if (method_exists($actions, 'delete')) {
            $actions->delete((int) $exam->cm->id);
        } else {
            // Moodle before 5.2.
            course_delete_module($exam->cm->id);
        }
        $this->assertSame($before, $this->counts());
    }

    /**
     * The cleanup task removes what a deleted course left behind.
     */
    public function test_cleanup_task(): void {
        $this->resetAfterTest();
        set_config('coursebinenable', 0, 'tool_recyclebin');
        $this->create_full_exam();
        $before = $this->counts();
        $exam = $this->create_full_exam();
        delete_course($exam->course, false);
        (new \local_examheartbeat\task\cleanup_task())->execute();
        $this->assertSame($before, $this->counts());
    }

    /**
     * Makes everything recorded about an exam look older.
     *
     * @param \stdClass $exam The exam.
     * @param int $days Age in days.
     */
    private function age(\stdClass $exam, int $days): void {
        global $DB;
        $time = time() - $days * DAYSECS;
        $columns = [
            'session' => ['timemodified'], 'event' => ['timecreated'], 'alert' => ['timecreated', 'timemodified'],
            'command' => ['timecreated'], 'shot' => ['timecreated'], 'note' => ['timecreated', 'timemodified'],
            'share' => ['expires'],
        ];
        foreach ($columns as $table => $fields) {
            foreach ($fields as $field) {
                $DB->set_field('local_examheartbeat_' . $table, $field, $time, ['quizid' => $exam->quiz->id]);
            }
        }
    }

    /**
     * After the retention period nothing personal is left, also of an attempt that was never submitted and of an open incident.
     */
    public function test_retention(): void {
        global $DB;
        $this->resetAfterTest();
        $old = $this->create_full_exam();
        $recent = $this->create_full_exam();
        $this->age($old, 366);
        $this->age($recent, 364);
        set_config('shotretention', 365, 'local_examheartbeat');
        $this->assertTrue($DB->record_exists('local_examheartbeat_session', ['quizid' => $old->quiz->id, 'status' => 'active']));

        (new \local_examheartbeat\task\cleanup_task())->execute();
        foreach (['session', 'event', 'alert', 'command', 'shot', 'note', 'share'] as $table) {
            $table = 'local_examheartbeat_' . $table;
            $this->assertSame(0, $DB->count_records($table, ['quizid' => $old->quiz->id]), $table);
            $this->assertGreaterThan(0, $DB->count_records($table, ['quizid' => $recent->quiz->id]), $table);
        }
        // Details of deleted rows are gone as well.
        $this->assertSame(1, $DB->count_records('local_examheartbeat_receipt'));
        $this->assertSame(1, $DB->count_records('local_examheartbeat_notelog'));
    }

    /**
     * The incident log has its own period, and zero keeps the data.
     */
    public function test_retention_settings(): void {
        global $DB;
        $this->resetAfterTest();
        $this->age($this->create_full_exam(), 1000);
        $task = new \local_examheartbeat\task\cleanup_task();
        set_config('dataretention', 0, 'local_examheartbeat');
        set_config('noteretention', 0, 'local_examheartbeat');
        $task->execute();
        $this->assertSame(1, $DB->count_records('local_examheartbeat_session'));
        $this->assertSame(1, $DB->count_records('local_examheartbeat_note'));

        set_config('dataretention', 365, 'local_examheartbeat');
        $task->execute();
        $this->assertSame(0, $DB->count_records('local_examheartbeat_session'));
        $this->assertSame(1, $DB->count_records('local_examheartbeat_note'));

        set_config('noteretention', 1001, 'local_examheartbeat');
        $task->execute();
        $this->assertSame(1, $DB->count_records('local_examheartbeat_note'));
        set_config('noteretention', 999, 'local_examheartbeat');
        $task->execute();
        $this->assertSame(0, $DB->count_records('local_examheartbeat_note'));
    }

    /**
     * The upgrade takes over a changed period for the incident log and leaves the default to Moodle.
     */
    public function test_upgrade_retention(): void {
        global $CFG;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/examheartbeat/db/upgrade.php');
        $this->resetAfterTest();
        foreach ([[365, false], [0, '0'], [730, '730']] as [$days, $expected]) {
            set_config('dataretention', $days, 'local_examheartbeat');
            unset_config('noteretention', 'local_examheartbeat');
            set_config('version', 2026122301, 'local_examheartbeat');
            $this->assertTrue(xmldb_local_examheartbeat_upgrade(2026122301));
            $this->assertSame($expected, get_config('local_examheartbeat', 'noteretention'));
        }
    }

    /**
     * Existing links keep working but are stored as a hash and get an end, and released blocks stay released.
     */
    public function test_upgrade(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/examheartbeat/db/upgrade.php');
        $this->resetAfterTest();
        $exam = $this->create_full_exam();
        $quizid = (int) $exam->quiz->id;
        $teacher = $this->getDataGenerator()->create_and_enrol($exam->course, 'editingteacher');
        [$link] = share::create_link($quizid, (int) $teacher->id, true, 14);
        $token = str_repeat('ab', 24);
        $DB->update_record('local_examheartbeat_share', (object) ['id' => $link->id, 'token' => $token, 'expires' => 0]);
        $userid = (int) $DB->get_field('local_examheartbeat_session', 'userid', ['quizid' => $quizid], MUST_EXIST);
        commands::block($quizid, [$userid], 'Wait', 2);
        commands::unblock($quizid, [$userid], 2);
        $DB->set_field('local_examheartbeat_command', 'type', 'unlock', ['type' => 'unblock']);
        $DB->insert_record('local_examheartbeat_command', (object) ['quizid' => $quizid + 1000, 'type' => 'message']);

        set_config('version', 2026121016, 'local_examheartbeat');
        $this->assertTrue(xmldb_local_examheartbeat_upgrade(2026121016));

        $this->assertNotNull(share::resolve($token, time()));
        $this->assertFalse($DB->record_exists('local_examheartbeat_share', ['token' => $token]));
        $this->assertFalse($DB->record_exists('local_examheartbeat_share', ['expires' => 0]));
        $this->assertFalse(commands::lock_state($quizid, $userid)['blocked']);
        $this->assertFalse($DB->record_exists('local_examheartbeat_command', ['quizid' => $quizid + 1000]));
    }
}
