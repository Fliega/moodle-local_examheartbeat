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
 * Tests for who may see which learners.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\local\access
 */
final class access_test extends \advanced_testcase {
    /**
     * With separate groups a teacher sees the members of their own groups, also when asked on behalf of that teacher.
     */
    public function test_separate_groups(): void {
        $this->resetAfterTest();
        $exam = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat')->create_grouped_exam();
        $expected = [(int) $exam->teacher->id, (int) $exam->mine->userid];

        $this->setUser($exam->teacher);
        $this->assertEqualsCanonicalizing($expected, access::allowed_userids($exam->cm, $exam->context));

        $this->setUser(0);
        $this->assertEqualsCanonicalizing(
            $expected,
            access::allowed_userids($exam->cm, $exam->context, (int) $exam->teacher->id)
        );
    }

    /**
     * A teacher without a group sees nobody, and one who may access all groups sees everybody.
     */
    public function test_no_group_and_all_groups(): void {
        $this->resetAfterTest();
        $exam = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat')->create_grouped_exam();

        $this->setUser($this->getDataGenerator()->create_and_enrol($exam->course, 'teacher'));
        $this->assertSame([0], access::allowed_userids($exam->cm, $exam->context));

        $this->setUser($this->getDataGenerator()->create_and_enrol($exam->course, 'editingteacher'));
        $this->assertNull(access::allowed_userids($exam->cm, $exam->context));
    }

    /**
     * The list of learners needs more than the permission to watch the dashboard.
     */
    public function test_learner_list(): void {
        global $DB;
        $this->resetAfterTest();
        $exam = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat')->create_exam();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        $this->setUser($this->getDataGenerator()->create_and_enrol($exam->course, 'teacher'));
        access::require_learner_list($exam->context);

        assign_capability('local/examheartbeat:report', CAP_PROHIBIT, $roleid, $exam->context->id, true);
        $this->assertTrue(has_capability('local/examheartbeat:view', $exam->context));
        $this->expectException(\required_capability_exception::class);
        access::require_learner_list($exam->context);
    }
}
