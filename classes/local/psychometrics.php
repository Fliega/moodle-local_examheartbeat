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
 * Descriptive statistics and classical test theory, with no database access.
 *
 * Every method returns null instead of guessing when the data cannot support the number.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class psychometrics {
    /** @var float[] Two sided 95% critical values of Student's t for 1 to 30 degrees of freedom. */
    private const T95 = [
        12.706, 4.303, 3.182, 2.776, 2.571, 2.447, 2.365, 2.306, 2.262, 2.228, 2.201, 2.179, 2.160, 2.145, 2.131,
        2.120, 2.110, 2.101, 2.093, 2.086, 2.080, 2.074, 2.069, 2.064, 2.060, 2.056, 2.052, 2.048, 2.045, 2.042,
    ];

    /**
     * Arithmetic mean.
     *
     * @param float[] $x Values.
     * @return float|null
     */
    public static function mean(array $x): ?float {
        return $x ? array_sum($x) / count($x) : null;
    }

    /**
     * Median.
     *
     * @param float[] $x Values.
     * @return float|null
     */
    public static function median(array $x): ?float {
        return self::percentile($x, 50);
    }

    /**
     * Percentile with linear interpolation between ranks.
     *
     * @param float[] $x Values.
     * @param float $p Percentile from 0 to 100.
     * @return float|null
     */
    public static function percentile(array $x, float $p): ?float {
        if (!$x) {
            return null;
        }
        sort($x);
        $rank = max(0.0, min(100.0, $p)) / 100 * (count($x) - 1);
        $low = (int) floor($rank);
        $high = (int) ceil($rank);
        return $x[$low] + ($x[$high] - $x[$low]) * ($rank - $low);
    }

    /**
     * Sample variance.
     *
     * @param float[] $x Values.
     * @return float|null Null with fewer than two values.
     */
    public static function variance(array $x): ?float {
        $n = count($x);
        if ($n < 2) {
            return null;
        }
        $m = array_sum($x) / $n;
        $sum = 0.0;
        foreach ($x as $v) {
            $sum += ($v - $m) ** 2;
        }
        return $sum / ($n - 1);
    }

    /**
     * Sample standard deviation.
     *
     * @param float[] $x Values.
     * @return float|null
     */
    public static function sd(array $x): ?float {
        $variance = self::variance($x);
        return $variance === null ? null : sqrt($variance);
    }

    /**
     * Adjusted Fisher-Pearson skewness (G1).
     *
     * @param float[] $x Values.
     * @return float|null Null with fewer than three values or no spread.
     */
    public static function skewness(array $x): ?float {
        $n = count($x);
        $sd = self::sd($x);
        if ($n < 3 || !$sd) {
            return null;
        }
        $m = array_sum($x) / $n;
        $sum = 0.0;
        foreach ($x as $v) {
            $sum += (($v - $m) / $sd) ** 3;
        }
        return $n / (($n - 1) * ($n - 2)) * $sum;
    }

    /**
     * Excess kurtosis (G2).
     *
     * @param float[] $x Values.
     * @return float|null Null with fewer than four values or no spread.
     */
    public static function kurtosis(array $x): ?float {
        $n = count($x);
        $sd = self::sd($x);
        if ($n < 4 || !$sd) {
            return null;
        }
        $m = array_sum($x) / $n;
        $sum = 0.0;
        foreach ($x as $v) {
            $sum += (($v - $m) / $sd) ** 4;
        }
        return $n * ($n + 1) / (($n - 1) * ($n - 2) * ($n - 3)) * $sum - 3 * ($n - 1) ** 2 / (($n - 2) * ($n - 3));
    }

    /**
     * Half width of the 95% confidence interval of the mean.
     *
     * @param float[] $x Values.
     * @return float|null
     */
    public static function ci95_halfwidth(array $x): ?float {
        $n = count($x);
        $sd = self::sd($x);
        if ($n < 2 || $sd === null) {
            return null;
        }
        $df = $n - 1;
        $t = $df <= 30 ? self::T95[$df - 1] : ($df <= 120 ? 1.99 : 1.96);
        return $t * $sd / sqrt($n);
    }

    /**
     * Pearson correlation.
     *
     * @param float[] $x First variable.
     * @param float[] $y Second variable, same length.
     * @return float|null Null when either variable does not vary.
     */
    public static function pearson(array $x, array $y): ?float {
        $n = count($x);
        if ($n < 3 || $n !== count($y)) {
            return null;
        }
        $mx = array_sum($x) / $n;
        $my = array_sum($y) / $n;
        $sxy = $sxx = $syy = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $dx = $x[$i] - $mx;
            $dy = $y[$i] - $my;
            $sxy += $dx * $dy;
            $sxx += $dx * $dx;
            $syy += $dy * $dy;
        }
        return ($sxx > 0 && $syy > 0) ? $sxy / sqrt($sxx * $syy) : null;
    }

    /**
     * Cronbach's alpha, which equals KR-20 when every item is scored 0 or 1.
     *
     * @param float[][] $scores One row per learner, one column per question.
     * @return float|null Null with fewer than two questions or learners, or when totals do not vary.
     */
    public static function cronbach_alpha(array $scores): ?float {
        $n = count($scores);
        if ($n < 2) {
            return null;
        }
        $k = count(reset($scores));
        if ($k < 2) {
            return null;
        }
        $totals = [];
        $itemvar = 0.0;
        for ($j = 0; $j < $k; $j++) {
            $column = array_column($scores, $j);
            $itemvar += (float) self::variance($column);
        }
        foreach ($scores as $row) {
            $totals[] = array_sum($row);
        }
        $totalvar = self::variance($totals);
        if (!$totalvar) {
            return null;
        }
        return $k / ($k - 1) * (1 - $itemvar / $totalvar);
    }

    /**
     * Standard error of measurement.
     *
     * @param float|null $sd Standard deviation of the total scores.
     * @param float|null $alpha Reliability.
     * @return float|null
     */
    public static function sem(?float $sd, ?float $alpha): ?float {
        if ($sd === null || $alpha === null || $alpha > 1) {
            return null;
        }
        return $sd * sqrt(max(0.0, 1 - $alpha));
    }

    /**
     * Per question difficulty and discrimination.
     *
     * Facility is the mean share of the available mark. Discrimination is the correlation of the
     * question with the total of all the other questions, so a question never correlates with itself.
     *
     * @param float[][] $scores One row per learner, one column per question, as a share of the question's mark (0 to 1).
     * @return array[] Per question: facility and discrimination (null when it cannot be told).
     */
    public static function item_analysis(array $scores): array {
        $n = count($scores);
        if (!$n) {
            return [];
        }
        $k = count(reset($scores));
        $totals = array_map('array_sum', $scores);
        $out = [];
        for ($j = 0; $j < $k; $j++) {
            $column = array_column($scores, $j);
            $rest = [];
            foreach ($scores as $i => $row) {
                $rest[] = $totals[$i] - $row[$j];
            }
            $out[$j] = [
                'facility' => self::mean($column),
                'discrimination' => $k > 1 ? self::pearson($column, $rest) : null,
            ];
        }
        return $out;
    }

    /**
     * Counts values into equal bins.
     *
     * @param float[] $x Values.
     * @param int $bins Number of bins.
     * @param float $min Lower bound of the first bin.
     * @param float $max Upper bound of the last bin, which includes it.
     * @return int[] Count per bin.
     */
    public static function histogram(array $x, int $bins = 10, float $min = 0.0, float $max = 100.0): array {
        $counts = array_fill(0, $bins, 0);
        $width = ($max - $min) / $bins;
        foreach ($x as $v) {
            $index = (int) floor(($v - $min) / $width);
            $counts[max(0, min($bins - 1, $index))]++;
        }
        return $counts;
    }
}
