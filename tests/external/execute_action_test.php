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

/**
 * Tests for the actions of a proctor.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\external\execute_action
 * @covers \local_examheartbeat\local\overrides
 */
final class execute_action_test extends \advanced_testcase {
    /**
     * Extra time writes a quiz override, and more extra time changes it.
     */
    public function test_extend_time(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat');
        $exam = $generator->create_exam(NOGROUPS, ['timelimit' => 3600]);
        $userid = (int) $generator->create_session($exam)->userid;
        $this->setUser($this->getDataGenerator()->create_and_enrol($exam->course, 'editingteacher'));

        foreach ([3900, 4200] as $expected) {
            $result = execute_action::execute((int) $exam->cm->id, 'extend_time', [$userid], json_encode(['seconds' => 300]));
            $this->assertSame(1, $result['affected']);
            $override = $DB->get_record('quiz_overrides', ['quiz' => $exam->quiz->id, 'userid' => $userid], '*', MUST_EXIST);
            $this->assertEquals($expected, $override->timelimit);
        }
    }
}
