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
 * Tests for incident notes: cleaning, change tracking and storage.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\local\notes
 */
final class notes_test extends \advanced_testcase {
    /**
     * Unknown categories fall back to other, and numbers are kept in range.
     */
    public function test_clean(): void {
        $clean = notes::clean([
            'summary' => '  Wifi dropped  ',
            'category' => 'nonsense',
            'severity' => 9,
            'status' => 7,
            'showstopper' => 1,
        ]);
        $this->assertSame('Wifi dropped', $clean['summary']);
        $this->assertSame('other', $clean['category']);
        $this->assertSame(3, $clean['severity']);
        $this->assertSame(notes::CLOSED, $clean['status']);
        $this->assertSame(1, $clean['showstopper']);
        $this->assertContains('seb', notes::CATEGORIES);
    }

    /**
     * An incident needs a summary.
     */
    public function test_clean_requires_summary(): void {
        $this->expectException(\moodle_exception::class);
        notes::clean(['summary' => '   ']);
    }

    /**
     * Only real changes are listed.
     */
    public function test_diff(): void {
        $old = notes::clean(['summary' => 'A', 'status' => notes::OPEN]);
        $new = notes::clean(['summary' => 'A', 'status' => notes::ADDRESSED, 'resolution' => 'Moved to another desk']);
        $changes = notes::diff($old, $new);
        $this->assertArrayHasKey('status', $changes);
        $this->assertArrayHasKey('resolution', $changes);
        $this->assertArrayNotHasKey('summary', $changes);
    }

    /**
     * Escalating needs someone to escalate to.
     */
    public function test_escalation_needs_a_name(): void {
        $this->resetAfterTest();
        $this->expectException(\moodle_exception::class);
        notes::save(1, ['summary' => 'Server slow', 'status' => notes::ESCALATED], 2);
    }

    /**
     * An exam wide incident is stored, edited and keeps an audit trail.
     */
    public function test_save_edit_and_history(): void {
        global $DB;
        $this->resetAfterTest();
        $id = notes::save(1, ['summary' => 'Fire drill', 'category' => 'environment', 'severity' => 2], 2, 1000);
        $this->assertSame(1, $DB->count_records('local_examheartbeat_note'));
        notes::save(1, ['id' => $id, 'summary' => 'Fire drill', 'category' => 'environment', 'severity' => 2,
            'status' => notes::ADDRESSED, 'resolution' => 'Resumed after 5 minutes'], 2, 1300);
        $note = $DB->get_record('local_examheartbeat_note', ['id' => $id], '*', MUST_EXIST);
        $this->assertEquals(1300, $note->timeresolved);
        $this->assertGreaterThanOrEqual(2, $DB->count_records('local_examheartbeat_notelog', ['noteid' => $id]));
        $this->assertCount(1, notes::all(1));
        $this->assertNotEmpty(notes::history($id, 1));
    }
}
