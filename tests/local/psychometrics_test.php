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
 * Tests for the statistics used in the exam report.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\local\psychometrics
 */
final class psychometrics_test extends \basic_testcase {
    /**
     * Location and spread.
     */
    public function test_basic_statistics(): void {
        $x = [2, 4, 4, 4, 5, 5, 7, 9];
        $this->assertEqualsWithDelta(5.0, psychometrics::mean($x), 1e-9);
        $this->assertEqualsWithDelta(4.5, psychometrics::median($x), 1e-9);
        $this->assertEqualsWithDelta(2.13809, psychometrics::sd($x), 1e-4);
        $this->assertEqualsWithDelta(1.75, psychometrics::percentile([1, 2, 3, 4], 25), 1e-9);
        $this->assertNull(psychometrics::sd([1]));
        $this->assertNull(psychometrics::mean([]));
    }

    /**
     * Shape of a distribution.
     */
    public function test_shape(): void {
        $this->assertEqualsWithDelta(0.0, psychometrics::skewness([1, 2, 3, 4, 5]), 1e-9);
        $this->assertNull(psychometrics::kurtosis([1, 2, 3]));
        $expected = 2.776 * psychometrics::sd([1, 2, 3, 4, 5]) / sqrt(5);
        $this->assertEqualsWithDelta($expected, psychometrics::ci95_halfwidth([1, 2, 3, 4, 5]), 1e-9);
    }

    /**
     * Correlation.
     */
    public function test_pearson(): void {
        $this->assertEqualsWithDelta(1.0, psychometrics::pearson([1, 2, 3, 4], [2, 4, 6, 8]), 1e-9);
        $this->assertNull(psychometrics::pearson([1, 1, 1], [1, 2, 3]));
    }

    /**
     * Reliability.
     */
    public function test_cronbach_alpha(): void {
        $this->assertEqualsWithDelta(1.0, psychometrics::cronbach_alpha([[1, 1, 1], [0, 0, 0], [1, 1, 1], [0, 0, 0]]), 1e-9);
        $this->assertNull(psychometrics::cronbach_alpha([[1, 0], [0, 1], [1, 0], [0, 1]]), 'Equal totals have no variance.');
        $this->assertEqualsWithDelta(0.0, psychometrics::cronbach_alpha([[1, 0], [0, 1], [1, 1], [0, 0]]), 1e-9);
        $this->assertNull(psychometrics::cronbach_alpha([[1, 1], [1, 1]]));
        $this->assertEqualsWithDelta(4.0, psychometrics::sem(10.0, 0.84), 1e-9);
    }

    /**
     * Facility and discrimination of items.
     */
    public function test_item_analysis(): void {
        $items = psychometrics::item_analysis([[1, 1, 0], [1, 0, 0], [0, 0, 1], [1, 1, 1], [0, 0, 0]]);
        $this->assertEqualsWithDelta(0.6, $items[0]['facility'], 1e-9);
        $this->assertNotNull($items[0]['discrimination']);
    }

    /**
     * Histogram bins, including the top edge.
     */
    public function test_histogram(): void {
        $this->assertSame([2, 1, 0, 0, 0, 1, 0, 0, 0, 2], psychometrics::histogram([0, 5, 10, 55, 100, 100], 10));
    }
}
