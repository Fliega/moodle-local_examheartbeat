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

namespace local_examheartbeat\external;

use local_examheartbeat\local\access;
use local_examheartbeat\local\alerts;
use local_examheartbeat\local\commands;
use local_examheartbeat\local\logic;
use local_examheartbeat\local\notes;
use local_examheartbeat\local\ops_center;
use local_examheartbeat\local\report;
use local_examheartbeat\local\stats;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/examheartbeat/lib.php');

/**
 * Tests that teachers limited to their own groups cannot reach other learners through the services.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\external\execute_action
 * @covers \local_examheartbeat\external\list_messages
 * @covers \local_examheartbeat\external\list_notes
 * @covers \local_examheartbeat\external\poll
 * @covers \local_examheartbeat\external\save_note
 * @covers \local_examheartbeat\local\monitor_data
 * @covers \local_examheartbeat\local\ops_center
 * @covers \local_examheartbeat\local\report
 * @covers ::local_examheartbeat_pluginfile
 */
final class groups_test extends \advanced_testcase {
    /** @var \stdClass The exam with the two learners. */
    private \stdClass $exam;

    /**
     * Signs in the teacher of the first group.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->exam = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat')->create_grouped_exam();
        $this->setUser($this->exam->teacher);
    }

    /**
     * Runs a call that must be refused because of the learner it is about.
     *
     * @param callable $call The call.
     */
    private function assert_refused(callable $call): void {
        try {
            $call();
            $this->fail('The call was not refused.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('nosuchsession', $exception->errorcode);
        }
    }

    /**
     * Creates an open alert.
     *
     * @param \stdClass $session Session of the learner.
     * @return int Alert id.
     */
    private function create_alert(\stdClass $session): int {
        global $DB;
        return $DB->insert_record('local_examheartbeat_alert', (object) [
            'quizid' => $session->quizid,
            'sessionid' => $session->id,
            'userid' => $session->userid,
            'type' => 'tabswitch',
            'severity' => logic::SEV_WARNING,
            'status' => alerts::OPEN,
            'note' => '',
            'timecreated' => time(),
        ]);
    }

    /**
     * Incidents: neither the history nor a change is possible for a learner of another group.
     */
    public function test_notes(): void {
        global $DB;
        $cmid = (int) $this->exam->cm->id;
        $quizid = (int) $this->exam->quiz->id;
        $mine = notes::save($quizid, ['summary' => 'Mine', 'userid' => (int) $this->exam->mine->userid], 2);
        $other = notes::save($quizid, ['summary' => 'Other', 'userid' => (int) $this->exam->other->userid], 2);

        $this->assertNotEmpty(json_decode(list_notes::execute($cmid, 0, $mine)['data'], true));
        $this->assert_refused(static fn() => list_notes::execute($cmid, 0, $other));

        save_note::execute($cmid, json_encode(['id' => $mine, 'summary' => 'Changed']));
        $this->assertSame('Changed', $DB->get_field('local_examheartbeat_note', 'summary', ['id' => $mine]));
        $this->assert_refused(static fn() => save_note::execute($cmid, json_encode(['id' => $other, 'summary' => 'Changed'])));
        $this->assertSame('Other', $DB->get_field('local_examheartbeat_note', 'summary', ['id' => $other]));
    }

    /**
     * Alerts of other groups cannot be handled, neither directly nor through an incident, and are not counted.
     */
    public function test_alerts(): void {
        global $DB;
        $cmid = (int) $this->exam->cm->id;
        $mine = $this->create_alert($this->exam->mine);
        $other = $this->create_alert($this->exam->other);
        $allowed = [(int) $this->exam->mine->userid];
        $this->assertSame(1, array_sum(alerts::open_counts((int) $this->exam->quiz->id, $allowed)));

        foreach (['ack_alert', 'resolve_alert'] as $action) {
            $this->assert_refused(
                static fn() => execute_action::execute($cmid, $action, [], json_encode(['alertid' => $other]))
            );
        }
        $this->assert_refused(
            static fn() => save_note::execute($cmid, json_encode(['summary' => 'Handled', 'alertid' => $other]))
        );
        $this->assertEquals(alerts::OPEN, $DB->get_field('local_examheartbeat_alert', 'status', ['id' => $other]));

        execute_action::execute($cmid, 'resolve_alert', [], json_encode(['alertid' => $mine]));
        $this->assertEquals(alerts::RESOLVED, $DB->get_field('local_examheartbeat_alert', 'status', ['id' => $mine]));
    }

    /**
     * Numbers and the pulse cover only the learners somebody may see, not the whole quiz.
     */
    public function test_counts(): void {
        $quizid = (int) $this->exam->quiz->id;
        $this->create_alert($this->exam->mine);
        $this->create_alert($this->exam->other);
        $now = time();
        foreach ([1, 2, 3] as $beat) {
            stats::beat($quizid, $now);
        }
        commands::send_message($quizid, [], ['subject' => 'Everyone', 'body' => 'All'], 2);
        $quiz = $this->exam->quiz;
        $userid = (int) $this->exam->teacher->id;
        $allowed = access::allowed_userids($this->exam->cm, $this->exam->context);

        $live = ops_center::build($userid, $now)['live'];
        $this->assertCount(1, $live);
        $this->assertSame([1, 1], [$live[0]['live'], $live[0]['warning']]);
        $data = json_decode(poll::execute((int) $this->exam->cm->id, 0)['data'], true);
        $this->assertCount(1, $data['series']);
        $this->assertSame(1, $data['series'][0]['active']);
        $this->assertSame(1, commands::list_messages($quizid, $allowed)[0]['expected']);
        $availability = report::build($quiz, $this->exam->cm, $allowed, $now)['availability'];
        $this->assertSame([1, 0], [$availability['peaklive'], $availability['beats']]);

        // Somebody without a group sees nobody.
        $nogroup = $this->getDataGenerator()->create_and_enrol($this->exam->course, 'teacher');
        $this->assertSame([], ops_center::build((int) $nogroup->id, $now)['live']);

        // Whoever may access all groups sees the whole quiz.
        $editor = $this->getDataGenerator()->create_and_enrol($this->exam->course, 'editingteacher');
        $this->assertSame(2, ops_center::build((int) $editor->id, $now)['live'][0]['live']);
        $this->assertSame(2, commands::list_messages($quizid)[0]['expected']);
        $this->assertSame(3, report::build($quiz, $this->exam->cm, null, $now)['availability']['beats']);
    }

    /**
     * Messages to learners of other groups are not listed. Messages to everyone are.
     */
    public function test_messages(): void {
        $quizid = (int) $this->exam->quiz->id;
        commands::send_message($quizid, [(int) $this->exam->mine->userid], ['subject' => 'First', 'body' => 'One'], 2);
        commands::send_message($quizid, [(int) $this->exam->other->userid], ['subject' => 'Second', 'body' => 'Two'], 2);
        commands::send_message($quizid, [], ['subject' => 'Third', 'body' => 'Three'], 2);

        $data = list_messages::execute((int) $this->exam->cm->id)['data'];
        $this->assertCount(2, json_decode($data, true));
        $this->assertStringContainsString('First', $data);
        $this->assertStringNotContainsString('Second', $data);
        $this->assertStringContainsString('Third', $data);
    }

    /**
     * A lock without a named learner stays within the teacher's groups, and a teacher without a group cannot send one.
     */
    public function test_lock_for_everyone(): void {
        global $DB;
        $cmid = (int) $this->exam->cm->id;
        $quizid = (int) $this->exam->quiz->id;
        execute_action::execute($cmid, 'lock', [], '{}');
        $this->assertTrue(commands::lock_state($quizid, (int) $this->exam->mine->userid)['locked']);
        $this->assertFalse(commands::lock_state($quizid, (int) $this->exam->other->userid)['locked']);

        $this->setUser($this->getDataGenerator()->create_and_enrol($this->exam->course, 'teacher'));
        $this->assert_refused(static fn() => execute_action::execute($cmid, 'unlock', [], '{}'));
        $this->assertSame(0, $DB->count_records('local_examheartbeat_command', ['quizid' => $quizid, 'type' => 'unlock']));
    }

    /**
     * A screenshot of a learner of another group is not served.
     */
    public function test_screenshot_file(): void {
        global $DB;
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        assign_capability('local/examheartbeat:viewscreens', CAP_ALLOW, $roleid, $this->exam->context->id, true);
        $session = $this->exam->other;
        $id = $DB->insert_record('local_examheartbeat_shot', (object) [
            'quizid' => $session->quizid,
            'cmid' => $session->cmid,
            'sessionid' => $session->id,
            'userid' => $session->userid,
            'timecreated' => time(),
        ]);
        get_file_storage()->create_file_from_string([
            'contextid' => $this->exam->context->id,
            'component' => 'local_examheartbeat',
            'filearea' => 'screenshot',
            'itemid' => $id,
            'filepath' => '/',
            'filename' => $id . '.jpg',
        ], 'image');
        $cm = get_coursemodule_from_id('quiz', $this->exam->cm->id, 0, false, MUST_EXIST);
        $args = [(string) $id, $id . '.jpg'];
        $this->assertFalse(
            local_examheartbeat_pluginfile($this->exam->course, $cm, $this->exam->context, 'screenshot', $args, false)
        );
    }
}
