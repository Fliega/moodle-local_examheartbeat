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

/**
 * Data generator for the Exam Heartbeat plugin.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_examheartbeat_generator extends component_generator_base {
    /**
     * Creates a course with a quiz.
     *
     * @param int $groupmode Group mode of the quiz.
     * @param array $settings More quiz settings.
     * @return stdClass course, quiz, cm and context.
     */
    public function create_exam(int $groupmode = NOGROUPS, array $settings = []): stdClass {
        // Settings are cached per quiz id, and ids repeat from test to test.
        \local_examheartbeat\local\config_manager::reset();
        $course = $this->datagenerator->create_course();
        $quiz = $this->datagenerator->create_module('quiz', ['course' => $course->id, 'groupmode' => $groupmode] + $settings);
        return (object) [
            'course' => $course,
            'quiz' => $quiz,
            'cm' => get_fast_modinfo($course)->get_cm($quiz->cmid),
            'context' => context_module::instance($quiz->cmid),
        ];
    }

    /**
     * Creates a learner with a running, monitored attempt.
     *
     * @param stdClass $exam From create_exam().
     * @param stdClass|null $group Group the learner joins.
     * @return stdClass The learner's session.
     */
    public function create_session(stdClass $exam, ?stdClass $group = null): stdClass {
        global $DB;
        $user = $this->datagenerator->create_and_enrol($exam->course, 'student');
        if ($group) {
            $this->datagenerator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        }
        $id = $DB->insert_record('quiz_attempts', (object) [
            'quiz' => $exam->quiz->id,
            'userid' => $user->id,
            'attempt' => 1,
            'uniqueid' => 1 + (int) $DB->get_field_sql('SELECT MAX(uniqueid) FROM {quiz_attempts}'),
            'layout' => '1,0',
            'state' => 'inprogress',
            'timestart' => time(),
            'timemodified' => time(),
        ]);
        $attempt = $DB->get_record('quiz_attempts', ['id' => $id], '*', MUST_EXIST);
        return \local_examheartbeat\local\sessions::ensure($attempt, time());
    }

    /**
     * Creates a quiz with separate groups: a learner in each of two groups, and a teacher in the first group.
     *
     * @return stdClass As create_exam(), with teacher, mine (session in the teacher's group) and other.
     */
    public function create_grouped_exam(): stdClass {
        $exam = $this->create_exam(SEPARATEGROUPS);
        $first = $this->datagenerator->create_group(['courseid' => $exam->course->id]);
        $second = $this->datagenerator->create_group(['courseid' => $exam->course->id]);
        $exam->teacher = $this->datagenerator->create_and_enrol($exam->course, 'teacher');
        $this->datagenerator->create_group_member(['groupid' => $first->id, 'userid' => $exam->teacher->id]);
        $exam->mine = $this->create_session($exam, $first);
        $exam->other = $this->create_session($exam, $second);
        return $exam;
    }
}
