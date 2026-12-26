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

namespace local_examheartbeat;

use local_examheartbeat\local\config_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Tests for the settings of a quiz in backups.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \backup_local_examheartbeat_plugin
 * @covers \restore_local_examheartbeat_plugin
 */
final class backup_test extends \advanced_testcase {
    /**
     * Copies an activity, which is a backup and a restore.
     *
     * @param \stdClass $course The course.
     * @param int $cmid Course module id.
     * @return \stdClass|\cm_info The copy.
     */
    private function duplicate(\stdClass $course, int $cmid): object {
        // Moodle 5.2 replaced the function by a method.
        $actions = \core_courseformat\formatactions::cm($course);
        if (method_exists($actions, 'duplicate')) {
            return $actions->duplicate($cmid);
        }
        return duplicate_module($course, get_fast_modinfo($course)->get_cm($cmid));
    }

    /**
     * A copy of a quiz has the settings of the original, and nothing that was recorded.
     */
    public function test_duplicate(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat');
        $exam = $generator->create_exam();
        $generator->create_session($exam);
        config_manager::save((int) $exam->quiz->id, ['screenmode' => 2, 'interval' => 30], true);

        $copy = $this->duplicate($exam->course, (int) $exam->cm->id);

        $this->assertNotEquals($exam->quiz->id, $copy->instance);
        $this->assertEquals(['screenmode' => 2, 'interval' => 30], config_manager::stored((int) $copy->instance));
        $this->assertFalse($DB->record_exists('local_examheartbeat_session', ['quizid' => $copy->instance]));
    }

    /**
     * A teacher gets the settings of teachers only, and values outside of the range are corrected.
     */
    public function test_duplicate_as_teacher(): void {
        global $DB;
        $this->resetAfterTest();
        $exam = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat')->create_exam();
        config_manager::save((int) $exam->quiz->id, ['screenmode' => 2, 'interval' => 30], true);
        $DB->set_field(
            'local_examheartbeat_config',
            'config',
            '{"screenmode":99,"interval":30,"cameramode":[1],"other":5}',
            ['quizid' => $exam->quiz->id]
        );
        $this->setUser($this->getDataGenerator()->create_and_enrol($exam->course, 'editingteacher'));

        $copy = $this->duplicate($exam->course, (int) $exam->cm->id);

        $this->assertSame(['screenmode' => 3], config_manager::stored((int) $copy->instance));
    }

    /**
     * Whoever may copy a quiz but not change its monitoring gets the defaults of the site.
     */
    public function test_duplicate_without_right(): void {
        $this->resetAfterTest();
        $exam = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat')->create_exam();
        config_manager::save((int) $exam->quiz->id, ['enabled' => 0], true);
        $teacher = $this->getDataGenerator()->create_and_enrol($exam->course, 'editingteacher');
        $this->setUser($teacher);
        $roles = get_user_roles(\context_course::instance($exam->course->id), $teacher->id);
        assign_capability('local/examheartbeat:configure', CAP_PROHIBIT, current($roles)->roleid, SYSCONTEXTID, true);

        $copy = $this->duplicate($exam->course, (int) $exam->cm->id);

        $this->assertSame([], config_manager::stored((int) $copy->instance));
    }

    /**
     * Another activity with the id of a quiz has nothing to do with its settings, and a quiz without settings gets none.
     */
    public function test_nothing_to_copy(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $exam = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat')->create_exam();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $exam->course->id]);
        config_manager::save((int) $page->id, ['screenmode' => 2]);
        $DB->delete_records('local_examheartbeat_config', ['quizid' => $exam->quiz->id]);
        $count = $DB->count_records('local_examheartbeat_config');

        $this->duplicate($exam->course, (int) $page->cmid);
        $this->duplicate($exam->course, (int) $exam->cm->id);

        $this->assertSame($DB->count_records('local_examheartbeat_config'), $count);
    }
}
