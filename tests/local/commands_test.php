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
 * Tests for locks, blocks and screenshot requests.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\local\commands
 */
final class commands_test extends \advanced_testcase {
    /**
     * Only the release of a block ends it, whatever is locked or unlocked in between, for one learner or for everyone.
     */
    public function test_block_outlasts_unlock(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat');
        $exam = $generator->create_exam();
        $quizid = (int) $exam->quiz->id;
        $blocked = (int) $generator->create_session($exam)->userid;
        $free = (int) $generator->create_session($exam)->userid;

        commands::block($quizid, [$blocked], 'Wait', 2);
        $this->assertSame(0, commands::set_lock($quizid, [$blocked], false, '', 2));
        $this->assertSame(0, $DB->count_records('local_examheartbeat_command', ['quizid' => $quizid, 'type' => 'unlock']));
        $this->assertSame(1, commands::set_lock($quizid, [$blocked, $free], true, 'Pause', 2));
        $this->assertTrue(commands::lock_state($quizid, $free)['locked']);
        $this->assertSame(1, commands::set_lock($quizid, [], true, 'Pause', 2));
        $this->assertSame(1, commands::set_lock($quizid, [], false, '', 2));

        $state = commands::lock_state($quizid, $blocked);
        $this->assertTrue($state['blocked']);
        $this->assertSame('Wait', $state['message']);
        $this->assertFalse(commands::lock_state($quizid, $free)['locked']);

        commands::unblock($quizid, [$blocked], 2);
        $this->assertFalse(commands::lock_state($quizid, $blocked)['blocked']);
        $this->assertFalse(commands::lock_state($quizid, $blocked)['locked']);
    }

    /**
     * A lock still ends with an unlock.
     */
    public function test_lock_and_unlock(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat');
        $exam = $generator->create_exam();
        $userid = (int) $generator->create_session($exam)->userid;
        commands::set_lock((int) $exam->quiz->id, [$userid], true, 'Pause', 2);
        $this->assertTrue(commands::lock_state((int) $exam->quiz->id, $userid)['locked']);
        commands::set_lock((int) $exam->quiz->id, [$userid], false, '', 2);
        $this->assertFalse(commands::lock_state((int) $exam->quiz->id, $userid)['locked']);
    }
}
