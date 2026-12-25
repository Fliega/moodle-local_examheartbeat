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
 * Tests for the numbers of the exam report.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\local\ops_center
 * @covers \local_examheartbeat\local\report
 * @covers \local_examheartbeat\local\report_format
 * @covers \local_examheartbeat\local\report_logic
 */
final class report_test extends \advanced_testcase {
    /**
     * Alerts of one type count together, whatever their severity.
     */
    public function test_alerts_of_mixed_severity(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat');
        $exam = $generator->create_exam();
        alerts::raise($generator->create_session($exam), 'batterylow', logic::SEV_WARNING);
        alerts::raise($generator->create_session($exam), 'batterylow', logic::SEV_CRITICAL);

        $integrity = report::build($exam->quiz, $exam->cm, null, time())['integrity'];
        $this->assertSame(['batterylow' => ['alerts' => 2, 'learners' => 2]], $integrity['bytype']);
        $this->assertSame(1, $integrity['critical']);
    }

    /**
     * The pass rate uses the grade to pass of the gradebook, and the limits of a group count as limits of its members.
     */
    public function test_pass_rate_and_group_limits(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat');
        $exam = $generator->create_exam(NOGROUPS, ['timelimit' => 3600, 'grade' => 100]);
        $DB->set_field('grade_items', 'gradepass', 50, ['itemmodule' => 'quiz', 'iteminstance' => $exam->quiz->id]);
        $DB->set_field('quiz', 'sumgrades', 10, ['id' => $exam->quiz->id]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $exam->course->id]);
        $DB->insert_record('quiz_overrides', (object) ['quiz' => $exam->quiz->id, 'groupid' => $group->id, 'timelimit' => 7200]);
        $now = time();
        foreach ([8, 4] as $sumgrades) {
            $session = $generator->create_session($exam, $group);
            $DB->update_record('quiz_attempts', (object) [
                'id' => $session->attemptid, 'state' => 'finished', 'sumgrades' => $sumgrades,
                'timestart' => $now - 6000, 'timefinish' => $now,
            ]);
            $DB->set_field('local_examheartbeat_session', 'timestart', $now - 6000, ['id' => $session->id]);
        }

        $quiz = $DB->get_record('quiz', ['id' => $exam->quiz->id], '*', MUST_EXIST);
        $report = report::build($quiz, $exam->cm, null, $now);
        $this->assertEquals(50, $report['academics']['passgrade']);
        $this->assertEquals(50, $report['academics']['passrate']);
        $this->assertSame(0, $report['timing']['overshots']);
        $this->assertSame(2, $report['exceptions']['timelimitoverrides']);
    }

    /**
     * Names are passed on as plain text, because pages, exports and messages escape them themselves.
     */
    public function test_names_are_escaped_once(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat');
        $exam = $generator->create_exam(NOGROUPS, ['name' => 'Cells & <i>tissue</i>']);
        $generator->create_session($exam);
        $this->setAdminUser();

        $report = report::build($exam->quiz, $exam->cm, null, time());
        $this->assertSame('Cells & tissue', $report['quiz']['name']);
        $this->assertStringContainsString('Cells &amp; tissue', report_format::html(report_format::blocks($report)));
        $this->assertSame('Cells & tissue', ops_center::build((int) get_admin()->id, time())['live'][0]['name']);
    }

    /**
     * The busiest moment is found from the start and end of the attempts.
     */
    public function test_peak(): void {
        $rows = [
            (object) ['timestart' => 100, 'timefinished' => 200],
            (object) ['timestart' => 150, 'timefinished' => 0],
            (object) ['timestart' => 200, 'timefinished' => 300],
        ];
        $this->assertSame([2, 150], report_logic::peak($rows, 400));
        $this->assertSame([0, 0], report_logic::peak([], 400));
    }
}
