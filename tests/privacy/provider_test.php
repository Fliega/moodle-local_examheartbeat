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

namespace local_examheartbeat\privacy;

use core_privacy\local\metadata\collection;

/**
 * Tests for the privacy provider.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\privacy\provider
 */
final class provider_test extends \advanced_testcase {
    /**
     * Every table that holds personal data is declared.
     */
    public function test_metadata_declares_the_tables(): void {
        $items = provider::get_metadata(new collection('local_examheartbeat'))->get_collection();
        $names = array_map(static fn($item) => $item->get_name(), $items);
        foreach (['session', 'event', 'alert', 'command', 'receipt', 'shot', 'note', 'notelog', 'share'] as $table) {
            $this->assertContains('local_examheartbeat_' . $table, $names, $table);
        }
    }
}
