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
 * Tests for per quiz settings.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\local\config_manager
 */
final class config_manager_test extends \advanced_testcase {
    /**
     * Out of range values are pulled back and unknown keys are dropped.
     */
    public function test_clean(): void {
        $clean = config_manager::clean(['interval' => 1, 'idlesecs' => 999999, 'cameramode' => 9, 'bogus' => 1]);
        $this->assertGreaterThanOrEqual(5, $clean['interval']);
        $this->assertLessThan(999999, $clean['idlesecs']);
        $this->assertArrayNotHasKey('bogus', $clean);
        $this->assertSame(array_keys(config_manager::DEFAULTS), array_keys($clean));
    }

    /**
     * Saving and reading back.
     */
    public function test_save_and_get(): void {
        $this->resetAfterTest();
        $before = config_manager::get(42);
        $this->assertSame(config_manager::DEFAULTS['interval'], $before['interval']);
        $saved = config_manager::save(42, ['interval' => 30, 'batterylow' => 35], true);
        $this->assertSame(30, $saved['interval']);
        $again = config_manager::get(42);
        $this->assertSame(35, $again['batterylow']);
        $this->assertSame($before['lagms'], $again['lagms'], 'Untouched settings keep their value.');
    }

    /**
     * A teacher's save keeps only the teacher's settings, and site defaults still reach the quiz.
     */
    public function test_teacher_save(): void {
        $this->resetAfterTest();
        $saved = config_manager::save(43, ['screenmode' => 2, 'interval' => 99]);
        $this->assertSame(2, $saved['screenmode']);
        $this->assertSame(config_manager::DEFAULTS['interval'], $saved['interval'], 'Teachers cannot change the interval.');
        $this->assertSame(['screenmode'], array_keys(config_manager::stored(43)));
        set_config('def_lostsecs', 200, 'local_examheartbeat');
        config_manager::reset();
        $this->assertSame(200, config_manager::get(43)['lostsecs'], 'A new site default reaches a saved quiz.');
    }
}
