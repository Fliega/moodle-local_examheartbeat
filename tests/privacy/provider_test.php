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

namespace local_examheartbeat\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\types\external_location;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_examheartbeat\local\commands;
use local_examheartbeat\local\live;
use local_examheartbeat\local\notes;
use local_examheartbeat\local\screenshots;
use local_examheartbeat\local\share;

/**
 * Tests for the privacy provider.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\privacy\provider
 */
final class provider_test extends \advanced_testcase {
    /**
     * Every table that holds personal data is declared.
     */
    public function test_metadata_declares_the_tables(): void {
        $items = provider::get_metadata(new collection('local_examheartbeat'))->get_collection();
        $names = array_map(static fn($item) => $item->get_name(), $items);
        foreach (['session', 'event', 'alert', 'command', 'receipt', 'shot', 'note', 'notelog', 'share'] as $table) {
            $this->assertContains('local_examheartbeat_' . $table, $names, $table);
        }
        // Live video: the default STUN server sees the addresses of both browsers.
        $external = array_filter($items, static fn($item) => $item instanceof external_location);
        $this->assertCount(1, $external);
        $this->assertArrayHasKey('ipaddress', reset($external)->get_privacy_fields());
    }

    /**
     * Creates an exam in which one teacher did everything a teacher can do to one learner, and a second untouched exam.
     *
     * @return \stdClass The exam, with teacher, session and second, the session of the other exam.
     */
    private function create_data(): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat');
        $exam = $generator->create_exam();
        $exam->session = $generator->create_session($exam);
        $exam->teacher = $this->getDataGenerator()->create_and_enrol($exam->course, 'editingteacher');
        $quizid = (int) $exam->quiz->id;
        $by = (int) $exam->teacher->id;
        commands::send_message($quizid, [], ['subject' => 'Everyone', 'body' => 'Text'], $by);
        commands::pull($exam->session, time());
        notes::save($quizid, ['summary' => 'Whole exam'], $by);
        share::create_link($quizid, $by, true, 14);
        live::rtc_start($exam->session, $by, time());
        $image = base64_encode("\xFF\xD8\xFF" . str_repeat('x', 200));
        screenshots::store($exam->session, $image, 'periodic', 100, 100, time());

        $other = $generator->create_exam();
        $exam->second = $generator->create_session($other);
        commands::send_message((int) $other->quiz->id, [], ['subject' => 'Everyone', 'body' => 'Text'], $by);
        commands::pull($exam->second, time());
        return $exam;
    }

    /**
     * Learners and staff are found, also those who appear only in the detail tables.
     */
    public function test_contexts_and_users(): void {
        global $DB;
        $this->resetAfterTest();
        $exam = $this->create_data();
        $this->assertContainsEquals(
            $exam->context->id,
            provider::get_contexts_for_userid((int) $exam->session->userid)->get_contextids()
        );
        $editor = $this->getDataGenerator()->create_user();
        $viewer = $this->getDataGenerator()->create_user();
        $sharer = $this->getDataGenerator()->create_user();
        $noteid = $DB->get_field('local_examheartbeat_note', 'id', ['quizid' => $exam->quiz->id], MUST_EXIST);
        $DB->set_field('local_examheartbeat_notelog', 'actorid', $editor->id, ['noteid' => $noteid]);
        $DB->set_field('local_examheartbeat_rtc', 'viewerid', $viewer->id, ['sessionid' => $exam->session->id]);
        share::create_link((int) $exam->quiz->id, (int) $sharer->id, true, 14);

        $userlist = new userlist($exam->context, 'local_examheartbeat');
        provider::get_users_in_context($userlist);
        foreach ([$editor, $viewer, $sharer, $exam->teacher] as $user) {
            $contextids = provider::get_contexts_for_userid((int) $user->id)->get_contextids();
            $this->assertContainsEquals($exam->context->id, $contextids);
            $this->assertContainsEquals($user->id, $userlist->get_userids());
        }
    }

    /**
     * The export has the messages a learner received and the files of the screenshots.
     */
    public function test_export(): void {
        $this->resetAfterTest();
        $exam = $this->create_data();
        $user = \core_user::get_user($exam->session->userid);
        provider::export_user_data(new approved_contextlist($user, 'local_examheartbeat', [$exam->context->id]));
        $writer = writer::with_context($exam->context);
        $path = [get_string('pluginname', 'local_examheartbeat')];
        $data = $writer->get_data($path);
        $this->assertCount(1, $data->messages);
        $this->assertStringContainsString('Everyone', reset($data->messages)->payload);
        $this->assertCount(1, $data->screenshots);
        $this->assertCount(1, $writer->get_files($path));
    }

    /**
     * Erasing a learner stays within the quiz.
     */
    public function test_delete_learner(): void {
        global $DB;
        $this->resetAfterTest();
        $exam = $this->create_data();
        $userid = (int) $exam->session->userid;
        // The same learner also got the message of the other quiz.
        $DB->set_field('local_examheartbeat_receipt', 'userid', $userid, ['userid' => $exam->second->userid]);
        $user = \core_user::get_user($userid);
        provider::delete_data_for_user(new approved_contextlist($user, 'local_examheartbeat', [$exam->context->id]));

        foreach (['session', 'event', 'shot'] as $table) {
            $this->assertFalse($DB->record_exists('local_examheartbeat_' . $table, ['userid' => $userid]), $table);
        }
        $this->assertSame(0, $DB->count_records('local_examheartbeat_rtc'));
        $this->assertSame(1, $DB->count_records('local_examheartbeat_receipt', ['userid' => $userid]));
        $this->assertTrue(
            get_file_storage()->is_area_empty($exam->context->id, 'local_examheartbeat', screenshots::AREA, false)
        );
        $this->assertTrue($DB->record_exists('local_examheartbeat_note', ['quizid' => $exam->quiz->id]));
    }

    /**
     * Erasing a teacher keeps the record of the exam without their id.
     */
    public function test_delete_staff(): void {
        global $DB;
        $this->resetAfterTest();
        $exam = $this->create_data();
        $quizid = (int) $exam->quiz->id;
        $userlist = new approved_userlist($exam->context, 'local_examheartbeat', [(int) $exam->teacher->id]);
        provider::delete_data_for_users($userlist);

        $remaining = new userlist($exam->context, 'local_examheartbeat');
        provider::get_users_in_context($remaining);
        $this->assertNotContainsEquals($exam->teacher->id, $remaining->get_userids());
        $this->assertContainsEquals($exam->session->userid, $remaining->get_userids());
        $this->assertTrue($DB->record_exists('local_examheartbeat_note', ['quizid' => $quizid, 'authorid' => 0]));
        $this->assertTrue($DB->record_exists('local_examheartbeat_command', ['quizid' => $quizid, 'issuedby' => 0]));
        $this->assertTrue($DB->record_exists('local_examheartbeat_command', ['issuedby' => $exam->teacher->id]));
    }

    /**
     * Erasing a whole quiz leaves no person in it.
     */
    public function test_delete_all(): void {
        $this->resetAfterTest();
        $exam = $this->create_data();
        provider::delete_data_for_all_users_in_context($exam->context);
        $remaining = new userlist($exam->context, 'local_examheartbeat');
        provider::get_users_in_context($remaining);
        $this->assertCount(0, $remaining);
    }
}
