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
 * Tests for the plain rules in the logic class.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\local\logic
 */
final class logic_test extends \basic_testcase {
    /**
     * The status ladder from finished down to active.
     */
    public function test_derive_status(): void {
        $cfg = ['lostsecs' => 60, 'idlesecs' => 180];
        $base = ['lastbeat' => 1000, 'idlesecs' => 0, 'visible' => true, 'focused' => true, 'finished' => false];
        $this->assertSame(logic::STATUS_ACTIVE, logic::derive_status($base, $cfg, 1005));
        $this->assertSame(logic::STATUS_LOST, logic::derive_status($base, $cfg, 1100));
        $this->assertSame(logic::STATUS_IDLE, logic::derive_status(['idlesecs' => 200] + $base, $cfg, 1005));
        $this->assertSame(logic::STATUS_AWAY, logic::derive_status(['visible' => false] + $base, $cfg, 1005));
        $this->assertSame(logic::STATUS_FINISHED, logic::derive_status(['finished' => true] + $base, $cfg, 5000));
    }

    /**
     * The deadline prefers Moodle's own value and otherwise the earlier of the limits.
     */
    public function test_deadline_and_time_left(): void {
        $this->assertSame(5000, logic::deadline(5000, 100, 600, 900));
        $this->assertSame(700, logic::deadline(null, 100, 600, 900));
        $this->assertSame(900, logic::deadline(null, 100, 0, 900));
        $this->assertNull(logic::deadline(null, 100, 0, 0));
        $this->assertSame(0, logic::time_left(100, 200));
        $this->assertSame(50, logic::time_left(250, 200));
        $this->assertNull(logic::time_left(null, 200));
    }

    /**
     * Stuck means active, but no progress for a long time.
     */
    public function test_is_stuck(): void {
        $cfg = ['lostsecs' => 60, 'idlesecs' => 180, 'stucksecs' => 300];
        $s = ['lastbeat' => 1000, 'idlesecs' => 0, 'pagesince' => 100, 'answeredsince' => 200, 'finished' => false];
        $this->assertTrue(logic::is_stuck($s, $cfg, 1005));
        $this->assertFalse(logic::is_stuck(['answeredsince' => 900] + $s, $cfg, 1005));
        $this->assertFalse(logic::is_stuck(['finished' => true] + $s, $cfg, 1005));
        $this->assertFalse(logic::is_stuck($s, $cfg, 1500), 'A lost learner is lost, not stuck.');
    }

    /**
     * Behind schedule needs most of the time gone and few answers.
     */
    public function test_is_behind(): void {
        $this->assertTrue(logic::is_behind(800, 0, 1000, 2, 20));
        $this->assertFalse(logic::is_behind(800, 0, 1000, 10, 20));
        $this->assertFalse(logic::is_behind(500, 0, 1000, 0, 20));
        $this->assertFalse(logic::is_behind(800, 0, null, 0, 20));
    }

    /**
     * Address changes follow the configured mode.
     */
    public function test_ip_changed(): void {
        $this->assertFalse(logic::ip_changed('10.0.0.1', '10.0.0.2', 0));
        $this->assertTrue(logic::ip_changed('10.0.0.1', '10.0.0.2', 1));
        $this->assertFalse(logic::ip_changed('10.0.0.1', '10.0.0.2', 2));
        $this->assertTrue(logic::ip_changed('10.0.0.1', '10.0.1.2', 2));
        $this->assertFalse(logic::ip_changed('', '10.0.1.2', 1));
        $this->assertFalse(logic::ip_changed('10.0.0.1', '10.0.0.1', 1));
    }

    /**
     * Safe Exam Browser is recognised in both user agent styles and not guessed.
     */
    public function test_seb_detection(): void {
        $seb = 'Mozilla/5.0 (Windows NT 10.0; Win64;' .
            ' x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 SEB/3.5.0';
        $this->assertTrue(logic::is_seb($seb));
        $this->assertSame('3.5.0', logic::seb_version($seb));
        $this->assertSame('3.1.2', logic::seb_version('Mozilla/5.0 (iPad; CPU OS 16_0) SEB_iOS/3.1.2'));
        $this->assertFalse(logic::is_seb('Mozilla/5.0 (Windows NT 10.0) Chrome/120 Safari/537.36'));
        $this->assertFalse(logic::is_seb('Mozilla/5.0 Firefox/120.0 SEBASTIAN'));
    }

    /**
     * Platform and form factor.
     */
    public function test_platform(): void {
        $this->assertSame(['Android', 'phone'], logic::platform('Mozilla/5.0 (Linux; Android 13; Pixel 7) Mobile Safari'));
        $this->assertSame(['Android', 'tablet'], logic::platform('Mozilla/5.0 (Linux; Android 13; SM-T) Safari'));
        $this->assertSame(['iPadOS', 'tablet'], logic::platform('Mozilla/5.0 (iPad; CPU OS 16_0)'));
        $this->assertSame(['Windows', 'desktop'], logic::platform('Mozilla/5.0 (Windows NT 10.0)'));
    }

    /**
     * Battery and network states.
     */
    public function test_device_states(): void {
        $this->assertSame('unknown', logic::battery_state(-1, -1, 20));
        $this->assertSame('critical', logic::battery_state(5, 0, 20));
        $this->assertSame('low', logic::battery_state(15, 0, 20));
        $this->assertSame('ok', logic::battery_state(5, 1, 20));
        $this->assertSame('ok', logic::battery_state(60, 0, 20));
        $this->assertSame('ok', logic::net_state(0, '', 2000));
        $this->assertSame('slow', logic::net_state(2500, '4g', 2000));
        $this->assertSame('bad', logic::net_state(4500, '4g', 2000));
        $this->assertSame('bad', logic::net_state(100, '2g', 2000));
        $this->assertTrue(logic::stalled(9000, 8000));
        $this->assertFalse(logic::stalled(100, 8000));
    }

    /**
     * Small numeric helpers.
     */
    public function test_helpers(): void {
        $this->assertSame(1000, logic::ema(0, 1000));
        $this->assertSame(1300, logic::ema(1000, 2000));
        $this->assertSame(50, logic::progress_percent(5, 10));
        $this->assertSame(0, logic::progress_percent(5, 0));
        $this->assertSame(100, logic::progress_percent(15, 10));
        $this->assertSame(5, logic::clamp(9, 1, 5));
        $this->assertSame(1, logic::clamp('x', 1, 5));
    }

    /**
     * Events from the browser are limited to a known list.
     */
    public function test_client_events(): void {
        $this->assertContains('camera_lost', logic::CLIENT_EVENTS);
        $this->assertNotContains('page', logic::CLIENT_EVENTS);
        $this->assertNotContains('blocked', logic::CLIENT_EVENTS, 'A learner must not be able to log a block.');
        $this->assertSame(logic::SEV_INFO, logic::event_severity('no_such_event'));
        $this->assertSame(0, logic::risk_weight('no_such_event'));
    }
}
