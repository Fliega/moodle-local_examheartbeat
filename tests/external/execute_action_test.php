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

use local_examheartbeat\local\overrides;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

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

    /**
     * Extra time counts from the limit a group already gives, so nobody loses time by it.
     */
    public function test_extend_time_with_group_override(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat');
        $exam = $generator->create_exam(NOGROUPS, ['timelimit' => 3600, 'timeclose' => time() + DAYSECS]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $exam->course->id]);
        $userid = (int) $generator->create_session($exam, $group)->userid;
        $DB->insert_record('quiz_overrides', (object) ['quiz' => $exam->quiz->id, 'groupid' => $group->id, 'timelimit' => 5400]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($exam->course, 'editingteacher'));

        execute_action::execute((int) $exam->cm->id, 'extend_time', [$userid], json_encode(['seconds' => 900]));
        $override = $DB->get_record('quiz_overrides', ['quiz' => $exam->quiz->id, 'userid' => $userid], '*', MUST_EXIST);
        $this->assertEquals(6300, $override->timelimit);
        $this->assertEquals($exam->quiz->timeclose + 900, $override->timeclose);
        $limits = overrides::limits($DB->get_record('quiz', ['id' => $exam->quiz->id]));
        $this->assertSame([$userid], array_keys($limits));
        $this->assertSame(6300, $limits[$userid]['timelimit']);
    }

    /**
     * Ending an attempt for a learner submits and grades it.
     */
    public function test_force_submit(): void {
        global $DB;
        $this->resetAfterTest();
        $exam = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat')->create_exam();
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questions->create_question_category();
        quiz_add_quiz_question($questions->create_question('truefalse', null, ['category' => $category->id])->id, $exam->quiz);
        \mod_quiz\quiz_settings::create((int) $exam->quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        $learner = $this->getDataGenerator()->create_and_enrol($exam->course, 'student');
        $this->setUser($learner);
        $quizobj = \mod_quiz\quiz_settings::create((int) $exam->quiz->id, (int) $learner->id);
        $attempt = quiz_prepare_and_start_new_attempt($quizobj, 1, null);
        $this->setUser($this->getDataGenerator()->create_and_enrol($exam->course, 'editingteacher'));

        execute_action::execute((int) $exam->cm->id, 'force_submit', [(int) $learner->id], '{}');
        $this->assertSame('finished', $DB->get_field('quiz_attempts', 'state', ['id' => $attempt->id]));
        $this->assertSame('finished', $DB->get_field('local_examheartbeat_session', 'status', ['attemptid' => $attempt->id]));
    }
}
