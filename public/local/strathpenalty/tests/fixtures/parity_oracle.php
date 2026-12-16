<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Frozen parity oracle for the late penalty scheme (DESIGN 12).
 *
 * Written from the strathlate functional inventory sections 1.4 and 1.5 (not from strathlate code): thresholds are
 * plain 24-hour steps from the due date, every day counts, and the final grade follows strathlate's arithmetic.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Frozen parity oracle. Do not change it to make a test pass: it is the reference.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class local_strathpenalty_parity_oracle {
    /** @var int[] Penalty bands, percentage points of the maximum grade. */
    private const PENALTIES = [10, 15, 20, 25, 30, 35, 40];

    /** @var int No mark. */
    private const NO_MARK = 100;

    /** @var int Seconds in a penalty day (inventory 1.2: always 24 hours). */
    private const DAY = 86400;

    /** @var int The four-hour exceptional circumstances window. */
    private const GRACE = 14400;

    /**
     * Penalty percentage for a submission time (inventory 1.4).
     *
     * @param int $submitted Submission time.
     * @param int $duedate Due date.
     * @param bool $hasexcircs Whether exceptional circumstances apply.
     * @return int 0, 10..40 or 100.
     */
    public static function penalty(int $submitted, int $duedate, bool $hasexcircs): int {
        $thresholds = [];
        for ($index = 0; $index <= count(self::PENALTIES); $index++) {
            $thresholds[] = $duedate + $index * self::DAY;
        }
        if ($submitted <= $thresholds[0]) {
            return 0;
        }
        if ($submitted > $thresholds[count(self::PENALTIES)]) {
            return self::NO_MARK;
        }
        if ($hasexcircs && $submitted <= $thresholds[0] + self::GRACE) {
            return 0;
        }
        foreach (self::PENALTIES as $index => $penalty) {
            if ($thresholds[$index] < $submitted && $submitted <= $thresholds[$index + 1]) {
                return $penalty;
            }
        }
        return 0;
    }

    /**
     * Final grade and applied percentage (inventory 1.5).
     *
     * @param float $raw Raw grade.
     * @param int $penalty Penalty percentage from penalty().
     * @param float $grademax Maximum grade.
     * @param float $gradepass Pass mark.
     * @return array{0: float, 1: int} Final grade and applied (effective) percentage.
     */
    public static function final_grade(float $raw, int $penalty, float $grademax, float $gradepass): array {
        if ($penalty === self::NO_MARK) {
            // No mark always reports an applied percentage of 100 (algorithm doc section 6; DESIGN amendment A1).
            return [0.0, 100];
        } else if ($penalty === 0) {
            return [$raw, 0];
        } else if ($raw > $gradepass) {
            $adjusted = $raw - ($grademax / 100) * $penalty;
            if ($adjusted < $gradepass) {
                $adjusted = $gradepass;
            }
        } else {
            return [$raw, 0];
        }
        $appliedmarks = $raw - $adjusted;
        $appliedpercentage = $appliedmarks > 0 && $grademax > 0 ? (int) ceil($appliedmarks / $grademax * 100) : 0;
        return [$adjusted, $appliedpercentage];
    }
}
