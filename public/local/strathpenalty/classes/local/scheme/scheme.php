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

namespace local_strathpenalty\local\scheme;

use local_strathpenalty\local\calendar\working_day_calendar;

/**
 * University late submission scheme: constants and pure functions (DESIGN 4.1).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scheme {
    /** @var int[] Percentage points of the maximum grade per band; band k covers (t[k], t[k+1]]. */
    public const BANDS = [10, 15, 20, 25, 30, 35, 40];

    /** @var int No penalty. */
    public const NO_PENALTY = 0;

    /** @var int No mark. */
    public const NO_MARK = 100;

    /** @var int The four-hour exceptional circumstances window, in real elapsed seconds. */
    public const GRACE_SECONDS = 14400;

    /** @var int Number of thresholds (t0..t7). */
    public const THRESHOLD_COUNT = 8;

    /** @var int Maximum calendar days scanned for seven working days before padding (decision I-21). */
    public const MAX_SCAN_DAYS = 60;

    /**
     * Thresholds t0..t7 for a due date.
     *
     * @param int $duedate The effective due date.
     * @param working_day_calendar $calendar The calendar that applies to the assignment.
     * @return int[] Eight timestamps, or an empty array when $duedate <= 0.
     */
    public static function thresholds(int $duedate, working_day_calendar $calendar): array {
        if ($duedate <= 0) {
            return [];
        }
        $timezone = $calendar->get_timezone();
        $duelocal = (new \DateTimeImmutable('@' . $duedate))->setTimezone($timezone);
        $hour = (int) $duelocal->format('G');
        $minute = (int) $duelocal->format('i');
        $second = (int) $duelocal->format('s');
        $day = $duelocal->setTime(0, 0, 0);
        $thresholds = [$duedate];
        $scanned = 0;
        while (count($thresholds) < self::THRESHOLD_COUNT && $scanned < self::MAX_SCAN_DAYS) {
            $day = $day->modify('+1 day');
            $scanned++;
            if ($calendar->is_working_date($day->format('Y-m-d'))) {
                $thresholds[] = $day->setTime($hour, $minute, $second)->getTimestamp();
            }
        }
        // Pad with plain days so the search always ends (decision I-21).
        while (count($thresholds) < self::THRESHOLD_COUNT) {
            $day = $day->modify('+1 day');
            $thresholds[] = $day->setTime($hour, $minute, $second)->getTimestamp();
        }
        return $thresholds;
    }

    /**
     * Full schedule for display.
     *
     * @param int $duedate The effective due date.
     * @param working_day_calendar $calendar The calendar that applies to the assignment.
     * @return schedule|null Null when $duedate <= 0.
     */
    public static function schedule(int $duedate, working_day_calendar $calendar): ?schedule {
        if ($duedate <= 0) {
            return null;
        }
        $thresholds = self::thresholds($duedate, $calendar);
        $nomarkafter = $thresholds[self::THRESHOLD_COUNT - 1];
        return new schedule(
            duedate: $duedate,
            thresholds: $thresholds,
            excluded: $calendar->non_working_dates_between($duedate, $nomarkafter),
            graceend: self::grace_end($duedate),
            nomarkafter: $nomarkafter,
        );
    }

    /**
     * Band percentage for a submission time. Pure.
     *
     * @param int $submitted The submission time.
     * @param int $duedate The effective due date.
     * @param bool $hasexcircs Whether active exceptional circumstances apply.
     * @param int[] $thresholds Thresholds from thresholds().
     * @return int 0 (on time or waived), 10..40, or 100 (no mark).
     * @throws \coding_exception When $duedate > 0 and $thresholds is not eight ascending timestamps.
     */
    public static function band_percentage(int $submitted, int $duedate, bool $hasexcircs, array $thresholds): int {
        $index = self::band_index($submitted, $duedate, $hasexcircs, $thresholds);
        if ($index === null) {
            return self::NO_PENALTY;
        }
        return self::BANDS[$index] ?? self::NO_MARK;
    }

    /**
     * Band index for a submission time. Pure.
     *
     * @param int $submitted The submission time.
     * @param int $duedate The effective due date.
     * @param bool $hasexcircs Whether active exceptional circumstances apply.
     * @param int[] $thresholds Thresholds from thresholds().
     * @return int|null Null when band_percentage() is 0; 0..6 = index into BANDS; 7 = no mark.
     * @throws \coding_exception When $duedate > 0 and $thresholds is not eight ascending timestamps.
     */
    public static function band_index(int $submitted, int $duedate, bool $hasexcircs, array $thresholds): ?int {
        if ($duedate <= 0) {
            return null;
        }
        if (count($thresholds) !== self::THRESHOLD_COUNT) {
            throw new \coding_exception('Exactly ' . self::THRESHOLD_COUNT . ' thresholds are required.');
        }
        $thresholds = array_values($thresholds);
        if ($submitted <= $thresholds[0]) {
            return null;
        }
        $last = self::THRESHOLD_COUNT - 1;
        if ($submitted > $thresholds[$last]) {
            return count(self::BANDS);
        }
        if ($hasexcircs && $submitted <= $thresholds[0] + self::GRACE_SECONDS) {
            return null;
        }
        for ($k = 0; $k < $last; $k++) {
            if ($thresholds[$k] < $submitted && $submitted <= $thresholds[$k + 1]) {
                return $k;
            }
        }
        // Only reachable with thresholds that are not ascending.
        throw new \coding_exception('Thresholds must be in ascending order.');
    }

    /**
     * Marks to deduct (>= 0). Pure; keep the exact float expression for parity.
     *
     * @param float $current Grade before this penalty (raw grade minus earlier plugins' penalty).
     * @param float $grademax Maximum grade.
     * @param float $gradepass Pass mark.
     * @param int $percentage Band percentage.
     * @return float
     */
    public static function deduction(float $current, float $grademax, float $gradepass, int $percentage): float {
        if ($percentage === self::NO_PENALTY) {
            return 0.0;
        }
        if ($percentage === self::NO_MARK) {
            return max(0.0, $current);
        }
        if (!($current > $gradepass)) {
            return 0.0;
        }
        return min(($grademax / 100) * $percentage, $current - $gradepass);
    }

    /**
     * Rounded-up effective percentage, computed as strathlate does (D8). Pure.
     *
     * @param float $current Grade before this penalty.
     * @param float $deducted Marks deducted.
     * @param float $grademax Maximum grade.
     * @return int
     */
    public static function effective_percentage(float $current, float $deducted, float $grademax): int {
        if ($deducted <= 0 || $grademax <= 0) {
            return 0;
        }
        // Same float path as strathlate: adjusted grade first, then the marks applied (decision I-43).
        $adjusted = $current - $deducted;
        $appliedmarks = $current - $adjusted;
        return (int) ceil($appliedmarks / $grademax * 100);
    }

    /**
     * End of the four-hour exceptional circumstances window.
     *
     * @param int $duedate The effective due date.
     * @return int
     */
    public static function grace_end(int $duedate): int {
        return $duedate + self::GRACE_SECONDS;
    }

    /**
     * Whether a submission time is inside the four-hour window after the due date.
     *
     * @param int $submitted The submission time.
     * @param int $duedate The effective due date.
     * @return bool
     */
    public static function in_grace_window(int $submitted, int $duedate): bool {
        return $duedate > 0 && $duedate < $submitted && $submitted <= self::grace_end($duedate);
    }

    /**
     * Local Y-m-d date of a timestamp.
     *
     * @param int $timestamp The timestamp.
     * @param \DateTimeZone|null $timezone Time zone; default the site time zone.
     * @return string
     */
    public static function local_date(int $timestamp, ?\DateTimeZone $timezone = null): string {
        $timezone = $timezone ?? \core_date::get_server_timezone_object();
        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone($timezone)->format('Y-m-d');
    }
}
