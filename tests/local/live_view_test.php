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
 * Tests for the learner notice, live view, the screenshot interval and the learner report grade.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\local\live
 * @covers \local_examheartbeat\local\notice
 * @covers \local_examheartbeat\local\learner_report
 */
final class live_view_test extends \advanced_testcase {
    /**
     * Live view runs only while a proctor asked for it recently, and only when it is switched on.
     */
    public function test_watched(): void {
        $cfg = ['liveview' => 1, 'screenmode' => 2];
        $this->assertTrue(live::screen_allowed((object) ['screenrequest' => 5], ['screenmode' => 0]));
        $this->assertFalse(live::screen_allowed((object) ['screenrequest' => 0], ['screenmode' => 0]));
        $now = 1000000;
        $this->assertTrue(live::watched((object) ['livewatch' => $now - 5], $cfg, $now));
        $this->assertFalse(live::watched((object) ['livewatch' => $now - live::WATCHSECS - 1], $cfg, $now));
        $this->assertFalse(live::watched((object) ['livewatch' => 0], $cfg, $now));
        $this->assertFalse(live::watched((object) ['livewatch' => $now], ['liveview' => 0, 'screenmode' => 2], $now));
        $this->assertFalse(live::watched((object) ['livewatch' => $now], ['liveview' => 1, 'screenmode' => 0], $now));
    }

    /**
     * Screenshot intervals under five seconds become five; zero still means on request only.
     */
    public function test_shot_interval(): void {
        $this->assertSame(5, config_manager::clean(['shotinterval' => 1])['shotinterval']);
        $this->assertSame(0, config_manager::clean(['shotinterval' => 0])['shotinterval']);
        $this->assertSame(30, config_manager::clean(['shotinterval' => 30])['shotinterval']);
    }

    /**
     * The notice before the attempt says what is recorded, how often and for how long.
     */
    public function test_notice(): void {
        $off = notice::lines(['screenmode' => 0, 'screenshots' => 0, 'shotinterval' => 60, 'liveview' => 0, 'cameramode' => 0], 90);
        $this->assertCount(1, $off);

        $asked = notice::lines(
            ['screenmode' => 0, 'screenshots' => 1, 'shotinterval' => 10, 'liveview' => 1, 'cameramode' => 0],
            90
        );
        $this->assertContains(get_string('pre_screen_0', 'local_examheartbeat'), $asked);

        $on = notice::lines(['screenmode' => 2, 'screenshots' => 1, 'shotinterval' => 30, 'liveview' => 1, 'cameramode' => 1], 90);
        $text = implode(' ', $on);
        $this->assertStringContainsString('30', $text);
        $this->assertStringContainsString('90', $text);
        $this->assertStringContainsString(get_string('pre_live', 'local_examheartbeat'), $text);
        $this->assertStringContainsString(get_string('pre_camera_1', 'local_examheartbeat'), $text);

        $nolive = notice::lines(
            ['screenmode' => 2, 'screenshots' => 1, 'shotinterval' => 30, 'liveview' => 0, 'cameramode' => 0],
            0
        );
        $this->assertNotContains(get_string('pre_live', 'local_examheartbeat'), $nolive);
        $this->assertContains(get_string('pre_shots_keptforever', 'local_examheartbeat'), $nolive);

        $consent = notice::consent(['screenshots' => 1, 'shotinterval' => 30, 'liveview' => 1], 90);
        $this->assertStringContainsString('30', $consent);
        $this->assertStringContainsString('90', $consent);
    }

    /**
     * Grades are shown on the quiz's own scale.
     */
    public function test_grade(): void {
        $quiz = (object) ['sumgrades' => 20, 'grade' => 10, 'decimalpoints' => 2];
        $this->assertSame(format_float(7.5, 2) . ' / ' . format_float(10, 2), learner_report::grade($quiz, 15));
        $this->assertSame('', learner_report::grade($quiz, null));
        $this->assertSame('', learner_report::grade((object) ['sumgrades' => 0, 'grade' => 10, 'decimalpoints' => 2], 5));
    }
}
