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

use local_examheartbeat\external\share_report;

/**
 * Tests for share links and report emails.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\local\share
 * @covers \local_examheartbeat\external\share_report
 */
final class share_test extends \advanced_testcase {
    /**
     * The address is given once, the database holds a hash, and creating and switching off are logged.
     */
    public function test_link(): void {
        global $DB;
        $this->resetAfterTest();
        $exam = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat')->create_exam();
        $cmid = (int) $exam->cm->id;
        $this->setUser($this->getDataGenerator()->create_and_enrol($exam->course, 'editingteacher'));

        $link = json_decode(share_report::execute($cmid, 'create_link', json_encode(['days' => 0]))['data'], true);
        $token = (new \moodle_url($link['url']))->get_param('t');
        $row = $DB->get_record('local_examheartbeat_share', ['quizid' => $exam->quiz->id], '*', MUST_EXIST);
        $this->assertNotSame($token, $row->token);
        $this->assertGreaterThan(time(), (int) $row->expires);
        $this->assertLessThanOrEqual(time() + share::MAXDAYS * DAYSECS, (int) $row->expires);
        $this->assertNotNull(share::resolve($token, time()));
        $this->assertNull(share::resolve($row->token, time()));
        $this->assertNull(share::resolve($token, (int) $row->expires + 1));

        $list = share_report::execute($cmid, 'list', '{}')['data'];
        $this->assertCount(1, json_decode($list, true));
        $this->assertStringNotContainsString($token, $list);
        $this->assertStringNotContainsString($row->token, $list);

        share_report::execute($cmid, 'revoke', json_encode(['id' => $row->id]));
        $this->assertNull(share::resolve($token, time()));
        foreach (['link_created', 'link_revoked'] as $type) {
            $this->assertTrue($DB->record_exists('local_examheartbeat_event', ['quizid' => $exam->quiz->id, 'type' => $type]));
        }
    }

    /**
     * A link ends with the permission or the account of the person who created it.
     */
    public function test_link_depends_on_creator(): void {
        global $DB;
        $this->resetAfterTest();
        $exam = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat')->create_exam();
        $first = $this->getDataGenerator()->create_and_enrol($exam->course, 'editingteacher');
        $second = $this->getDataGenerator()->create_and_enrol($exam->course, 'editingteacher');
        [, $firsttoken] = share::create_link((int) $exam->quiz->id, (int) $first->id, true, 14);
        [, $secondtoken] = share::create_link((int) $exam->quiz->id, (int) $second->id, true, 14);
        $this->setUser(0);
        $this->assertNotNull(share::resolve($firsttoken, time()));
        $this->assertNotNull(share::resolve($secondtoken, time()));

        role_unassign_all(['userid' => $first->id]);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertNull(share::resolve($firsttoken, time()));
        $DB->set_field('user', 'suspended', 1, ['id' => $second->id]);
        $this->assertNull(share::resolve($secondtoken, time()));
    }

    /**
     * Someone limited to their groups shares only those learners, and sees and ends only their own links.
     */
    public function test_groups(): void {
        global $DB;
        $this->resetAfterTest();
        $exam = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat')->create_grouped_exam();
        $cmid = (int) $exam->cm->id;
        $quizid = (int) $exam->quiz->id;
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        assign_capability('local/examheartbeat:share', CAP_ALLOW, $roleid, $exam->context->id, true);
        $colleague = $this->getDataGenerator()->create_and_enrol($exam->course, 'editingteacher');
        [$foreign] = share::create_link($quizid, (int) $colleague->id, true, 14);
        [$own] = share::create_link($quizid, (int) $exam->teacher->id, true, 14);

        $this->setUser($exam->teacher);
        $list = json_decode(share_report::execute($cmid, 'list', '{}')['data'], true);
        $this->assertSame([(int) $own->id], array_column($list, 'id'));
        share_report::execute($cmid, 'revoke', json_encode(['id' => $foreign->id]));
        $this->assertEquals(0, $DB->get_field('local_examheartbeat_share', 'revoked', ['id' => $foreign->id]));

        $this->setUser(0);
        $quiz = $DB->get_record('quiz', ['id' => $quizid], '*', MUST_EXIST);
        $this->assertSame(1, share::report($own, $quiz, time())['participation']['attempts']);
        $this->assertSame(2, share::report($foreign, $quiz, time())['participation']['attempts']);
    }

    /**
     * The number of report emails per hour is limited.
     */
    public function test_email_limit(): void {
        $this->resetAfterTest();
        $exam = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat')->create_exam();
        $teacher = $this->getDataGenerator()->create_and_enrol($exam->course, 'editingteacher');
        $this->setUser($teacher);
        $sink = $this->redirectEmails();
        $params = json_encode(['to' => 'dean@example.com']);
        $result = json_decode(share_report::execute((int) $exam->cm->id, 'email', $params)['data'], true);
        $this->assertSame(['dean@example.com'], $result['sent']);
        for ($i = 1; $i < share::MAXEMAILS; $i++) {
            events::log((int) $exam->quiz->id, 0, 0, 'report_shared', logic::SEV_INFO, '', '', (int) $teacher->id);
        }
        try {
            share_report::execute((int) $exam->cm->id, 'email', $params);
            $this->fail('The email was sent.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('emaillimit', $exception->errorcode);
        }
        $this->assertSame(1, $sink->count());
    }
}
