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
 * Tests for outage detection and the verdict on how an exam went.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\local\report_logic
 */
final class report_logic_test extends \basic_testcase {
    /**
     * Twelve healthy minutes of heartbeat history.
     *
     * @return array[]
     */
    private function healthy(): array {
        $rows = [];
        for ($i = 0; $i < 12; $i++) {
            $rows[] = ['t' => $i * 60, 'beats' => 10, 'active' => 20, 'idle' => 0, 'lost' => 0];
        }
        return $rows;
    }

    /**
     * A healthy exam has no windows.
     */
    public function test_no_windows_when_healthy(): void {
        $this->assertSame([], report_logic::windows($this->healthy()));
    }

    /**
     * Missing minutes are a gap, but a single missing minute is noise.
     */
    public function test_gap(): void {
        $rows = $this->healthy();
        unset($rows[4], $rows[5], $rows[6]);
        $windows = report_logic::windows(array_values($rows));
        $this->assertCount(1, $windows);
        $this->assertSame('gap', $windows[0]['type']);
        $this->assertSame(3, $windows[0]['minutes']);
        $rows = $this->healthy();
        unset($rows[4]);
        $this->assertSame([], report_logic::windows(array_values($rows)));
    }

    /**
     * Zero heartbeats while learners were live is a flat line, and many lost at once is a mass loss.
     */
    public function test_flatline_and_massloss(): void {
        $rows = $this->healthy();
        $rows[3]['beats'] = 0;
        $rows[4]['beats'] = 0;
        $windows = report_logic::windows($rows);
        $this->assertCount(1, $windows);
        $this->assertSame('flatline', $windows[0]['type']);
        $rows = $this->healthy();
        $rows[8]['lost'] = 10;
        $rows[8]['active'] = 10;
        $windows = report_logic::windows($rows);
        $this->assertCount(1, $windows);
        $this->assertSame('massloss', $windows[0]['type']);
    }

    /**
     * Each level of the verdict.
     */
    public function test_verdict_levels(): void {
        $this->assertSame('smooth', report_logic::verdict(['attempts' => 50])['level']);
        $this->assertSame('minor', report_logic::verdict(['attempts' => 50, 'incidents' => 2])['level']);
        $this->assertSame('minor', report_logic::verdict(['attempts' => 40, 'devicepct' => 3])['level']);
        $this->assertSame('disrupted', report_logic::verdict(['attempts' => 50, 'massloss' => 1])['level']);
        $this->assertSame('disrupted', report_logic::verdict(['attempts' => 40, 'devicepct' => 12])['level']);
        $this->assertSame('compromised', report_logic::verdict(['attempts' => 50, 'showstoppers' => 1])['level']);
        $this->assertSame('compromised', report_logic::verdict(['attempts' => 50, 'outageminutes' => 12])['level']);
    }

    /**
     * Nobody sat the exam, so nothing can have gone wrong.
     */
    public function test_verdict_without_attempts(): void {
        $verdict = report_logic::verdict(['attempts' => 0, 'showstoppers' => 1]);
        $this->assertSame('smooth', $verdict['level']);
        $this->assertSame([['noattempts', 0]], $verdict['reasons']);
    }
}
