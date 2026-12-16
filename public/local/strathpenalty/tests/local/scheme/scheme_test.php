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

use local_strathpenalty\local\calendar\non_working_date;
use local_strathpenalty\local\calendar\working_day_calendar;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/strathpenalty/tests/fixtures/parity_oracle.php');

/**
 * Tests for the scheme constants and pure functions.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(scheme::class)]
final class scheme_test extends \advanced_testcase {
    /** @var int The due date used by the prototype parity cases. */
    private const DUE = 1760000400;

    /** @var int One hour. */
    private const HOUR = 3600;

    /**
     * An all-working UTC calendar (parity with strathlate's 24-hour steps).
     *
     * @return working_day_calendar
     */
    private static function all_working_calendar(): working_day_calendar {
        return new working_day_calendar([], false, new \DateTimeZone('UTC'));
    }

    /**
     * Thresholds are 24 hours apart on an all-working UTC calendar, t0 is the due date.
     */
    public function test_thresholds_all_working(): void {
        $thresholds = scheme::thresholds(self::DUE, self::all_working_calendar());
        $this->assertCount(scheme::THRESHOLD_COUNT, $thresholds);
        foreach ($thresholds as $index => $threshold) {
            $this->assertSame(self::DUE + $index * DAYSECS, $threshold);
        }
    }

    /**
     * No due date gives no thresholds and no schedule.
     */
    public function test_thresholds_no_due_date(): void {
        $calendar = self::all_working_calendar();
        $this->assertSame([], scheme::thresholds(0, $calendar));
        $this->assertSame([], scheme::thresholds(-5, $calendar));
        $this->assertNull(scheme::schedule(0, $calendar));
    }

    /**
     * When no working day is found within MAX_SCAN_DAYS, thresholds are padded with plain days (decision I-21).
     */
    public function test_thresholds_padding(): void {
        $timezone = new \DateTimeZone('UTC');
        $due = (new \DateTimeImmutable('2027-01-04 16:00', $timezone))->getTimestamp();
        $closures = [];
        $day = new \DateTimeImmutable('2027-01-04', $timezone);
        for ($i = 0; $i < 400; $i++) {
            $day = $day->modify('+1 day');
            $closures[$day->format('Y-m-d')] = null;
        }
        $calendar = new working_day_calendar($closures, true, $timezone);
        $thresholds = scheme::thresholds($due, $calendar);
        $this->assertCount(scheme::THRESHOLD_COUNT, $thresholds);
        $this->assertSame($due, $thresholds[0]);
        for ($index = 1; $index < scheme::THRESHOLD_COUNT; $index++) {
            $this->assertSame($due + (scheme::MAX_SCAN_DAYS + $index) * DAYSECS, $thresholds[$index]);
        }
    }

    /**
     * Band percentage and band index at the band edges.
     *
     * @param int $late Seconds after the due date.
     * @param bool $hasexcircs Whether exceptional circumstances apply.
     * @param int $percentage Expected percentage.
     * @param int|null $index Expected band index.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('band_provider')]
    public function test_band_percentage_and_index(int $late, bool $hasexcircs, int $percentage, ?int $index): void {
        $thresholds = scheme::thresholds(self::DUE, self::all_working_calendar());
        $submitted = self::DUE + $late;
        $this->assertSame($percentage, scheme::band_percentage($submitted, self::DUE, $hasexcircs, $thresholds));
        $this->assertSame($index, scheme::band_index($submitted, self::DUE, $hasexcircs, $thresholds));
    }

    /**
     * Data provider for test_band_percentage_and_index.
     *
     * @return array
     */
    public static function band_provider(): array {
        $cases = [
            'early' => [-1, false, 0, null],
            'exactly due' => [0, false, 0, null],
            'one second late' => [1, false, 10, 0],
            'within grace with excircs' => [4 * self::HOUR, true, 0, null],
            'after grace with excircs' => [4 * self::HOUR + 1, true, 10, 0],
            'within grace without excircs' => [4 * self::HOUR, false, 10, 0],
            'no mark' => [7 * DAYSECS + 1, false, 100, 7],
            'no mark with excircs' => [7 * DAYSECS + 1, true, 100, 7],
        ];
        foreach (scheme::BANDS as $index => $band) {
            $cases["band {$index} last second"] = [($index + 1) * DAYSECS, false, $band, $index];
            $cases["band {$index} first second"] = [$index * DAYSECS + 1, false, $band, $index];
        }
        return $cases;
    }

    /**
     * No due date means no penalty, whatever the thresholds.
     */
    public function test_band_no_due_date(): void {
        $this->assertSame(0, scheme::band_percentage(time(), 0, false, []));
        $this->assertNull(scheme::band_index(time(), 0, false, []));
    }

    /**
     * A wrong number of thresholds is a coding error.
     */
    public function test_band_requires_eight_thresholds(): void {
        $this->expectException(\coding_exception::class);
        scheme::band_percentage(self::DUE + 1, self::DUE, false, [self::DUE]);
    }

    /**
     * Deduction rules: no penalty, no mark, pass floor (D6) and below pass (D7).
     *
     * @param float $current Grade before the penalty.
     * @param float $grademax Maximum grade.
     * @param float $gradepass Pass mark.
     * @param int $percentage Band percentage.
     * @param float $expected Expected deduction.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('deduction_provider')]
    public function test_deduction(float $current, float $grademax, float $gradepass, int $percentage, float $expected): void {
        $this->assertEqualsWithDelta($expected, scheme::deduction($current, $grademax, $gradepass, $percentage), 0.0000001);
    }

    /**
     * Data provider for test_deduction.
     *
     * @return array
     */
    public static function deduction_provider(): array {
        return [
            'no penalty' => [70, 100, 40, 0, 0],
            'ten percent' => [70, 100, 40, 10, 10],
            'percentage points of max, not of mark' => [15, 20, 8, 15, 3],
            'floored at pass' => [45, 100, 40, 10, 5],
            'exactly pass' => [40, 100, 40, 20, 0],
            'below pass' => [35, 100, 40, 20, 0],
            'no mark' => [90, 100, 40, 100, 90],
            'no mark below pass' => [30, 100, 40, 100, 30],
            'no mark of zero' => [0, 100, 40, 100, 0],
            'no mark of a negative grade' => [-2, 100, 40, 100, 0],
        ];
    }

    /**
     * Effective percentage is rounded up and follows strathlate's float path (decision I-43).
     *
     * Pins deviation D8 (the effective percentage is rounded up).
     */
    public function test_effective_percentage(): void {
        $this->assertSame(0, scheme::effective_percentage(70, 0, 100));
        $this->assertSame(0, scheme::effective_percentage(70, 10, 0));
        $this->assertSame(10, scheme::effective_percentage(70, 10, 100));
        $this->assertSame(5, scheme::effective_percentage(45, 5, 100));
        $this->assertSame(90, scheme::effective_percentage(90, 90, 100));
        // 20.5 of 37 with 15%: 5.55 deducted. ceil(5.55 / 37 * 100) is 15, but the subtraction path gives 16 (I-43).
        $deduction = scheme::deduction(20.5, 37, 14.8, 15);
        $this->assertSame(16, scheme::effective_percentage(20.5, $deduction, 37));
    }

    /**
     * The four-hour window and grace end.
     */
    public function test_in_grace_window(): void {
        $this->assertSame(self::DUE + 14400, scheme::grace_end(self::DUE));
        $this->assertFalse(scheme::in_grace_window(self::DUE, self::DUE));
        $this->assertTrue(scheme::in_grace_window(self::DUE + 1, self::DUE));
        $this->assertTrue(scheme::in_grace_window(self::DUE + 14400, self::DUE));
        $this->assertFalse(scheme::in_grace_window(self::DUE + 14401, self::DUE));
        $this->assertFalse(scheme::in_grace_window(100, 0));
    }

    /**
     * Local dates use the given time zone, else the site time zone.
     */
    public function test_local_date(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        // 2026-06-30 23:30 UTC is 2026-07-01 00:30 BST.
        $timestamp = (new \DateTimeImmutable('2026-06-30 23:30', new \DateTimeZone('UTC')))->getTimestamp();
        $this->assertSame('2026-06-30', scheme::local_date($timestamp, new \DateTimeZone('UTC')));
        $this->assertSame('2026-07-01', scheme::local_date($timestamp));
    }

    /**
     * The schedule carries thresholds, excluded dates, grace end and the no-mark boundary.
     */
    public function test_schedule(): void {
        $timezone = new \DateTimeZone('UTC');
        // Friday 15 January 2027 16:00 UTC, closure on Tuesday 19 January.
        $due = (new \DateTimeImmutable('2027-01-15 16:00', $timezone))->getTimestamp();
        $calendar = new working_day_calendar(['2027-01-19' => 'Closed'], true, $timezone);
        $schedule = scheme::schedule($due, $calendar);
        $this->assertInstanceOf(schedule::class, $schedule);
        $this->assertSame($due, $schedule->duedate);
        $this->assertSame(scheme::thresholds($due, $calendar), $schedule->thresholds);
        $this->assertSame($due + scheme::GRACE_SECONDS, $schedule->graceend);
        $this->assertSame($schedule->thresholds[7], $schedule->nomarkafter);
        // Working days: 18, 20, 21, 22, 25, 26, 27 January.
        $this->assertSame((new \DateTimeImmutable('2027-01-27 16:00', $timezone))->getTimestamp(), $schedule->nomarkafter);
        $dates = array_map(static fn(non_working_date $date): string => $date->date . ':' . $date->kind, $schedule->excluded);
        $this->assertSame([
            '2027-01-16:weekend',
            '2027-01-17:weekend',
            '2027-01-19:closure',
            '2027-01-23:weekend',
            '2027-01-24:weekend',
        ], $dates);
        $this->assertSame('Closed', $schedule->excluded[2]->label);
    }

    /**
     * The prototype's named parity cases against the frozen oracle (DESIGN 12).
     *
     * @param int $late Seconds after the due date.
     * @param float $raw Raw grade.
     * @param float $grademax Maximum grade.
     * @param float $gradepass Pass mark.
     * @param bool $hasexcircs Whether exceptional circumstances apply.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('parity_cases_provider')]
    public function test_parity_named_cases(int $late, float $raw, float $grademax, float $gradepass, bool $hasexcircs): void {
        $submitted = self::DUE + $late;
        $thresholds = scheme::thresholds(self::DUE, self::all_working_calendar());
        $percentage = scheme::band_percentage($submitted, self::DUE, $hasexcircs, $thresholds);
        $deduction = scheme::deduction($raw, $grademax, $gradepass, $percentage);

        $oraclepercentage = \local_strathpenalty_parity_oracle::penalty($submitted, self::DUE, $hasexcircs);
        [$oraclefinal, $oracleeffective] = \local_strathpenalty_parity_oracle::final_grade(
            $raw,
            $oraclepercentage,
            $grademax,
            $gradepass
        );
        $this->assertSame($oraclepercentage, $percentage);
        $this->assertEqualsWithDelta($oraclefinal, $raw - $deduction, 0.000005);
        $effective = $percentage === scheme::NO_MARK ? 100 : scheme::effective_percentage($raw, $deduction, $grademax);
        $this->assertSame($oracleeffective, $effective);
    }

    /**
     * The penalised grades of the algorithm doc, section 7.3 (assets/strathlate-algorithm.md; amendment A1).
     *
     * @param float $raw Mark awarded.
     * @param int $percentage Band.
     * @param float $grademax Maximum grade.
     * @param float $gradepass Pass mark.
     * @param float $final Expected final grade.
     * @param float $deducted Expected marks deducted.
     * @param int $effective Expected effective percentage.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('algorithm_doc_grades_provider')]
    public function test_algorithm_doc_grades(
        float $raw,
        int $percentage,
        float $grademax,
        float $gradepass,
        float $final,
        float $deducted,
        int $effective
    ): void {
        $deduction = scheme::deduction($raw, $grademax, $gradepass, $percentage);
        $this->assertEqualsWithDelta($deducted, $deduction, 0.000005);
        $this->assertEqualsWithDelta($final, max(0.0, $raw - $deduction), 0.000005);
        $actual = $percentage === scheme::NO_MARK ? 100 : scheme::effective_percentage($raw, $deduction, $grademax);
        $this->assertSame($effective, $actual);
    }

    /**
     * Rows of algorithm doc section 7.3: [raw, band, max, pass, final, deducted, effective %].
     *
     * @return array
     */
    public static function algorithm_doc_grades_provider(): array {
        return [
            'full band' => [70, 10, 100, 40, 60, 10, 10],
            'pass-mark floor' => [45, 20, 100, 40, 40, 5, 5],
            'below pass: no deduction' => [38, 10, 100, 40, 38, 0, 0],
            'at pass: no deduction' => [40, 10, 100, 40, 40, 0, 0],
            'no mark ignores the floor' => [70, 100, 100, 40, 0, 70, 100],
            'no mark applies below pass too' => [30, 100, 100, 40, 0, 30, 100],
            'band is a percentage of max' => [15, 25, 20, 8, 10, 5, 25],
            'floor with rounded-up effective percentage' => [9.3, 10, 20, 8, 8, 1.3, 7],
        ];
    }

    /**
     * The 19 named cases of the penalty maths prototype: [seconds late, raw, max, pass, excircs].
     *
     * @return array
     */
    public static function parity_cases_provider(): array {
        $hour = self::HOUR;
        return [
            'on time (early)' => [-$hour, 70, 100, 40, false],
            'exactly at due date' => [0, 70, 100, 40, false],
            '1s late gives 10%' => [1, 70, 100, 40, false],
            '24h exactly is still 10%' => [24 * $hour, 70, 100, 40, false],
            '24h+1s gives 15%' => [24 * $hour + 1, 70, 100, 40, false],
            'day 7 last second gives 40%' => [7 * 24 * $hour, 90, 100, 40, false],
            '7d+1s gives no mark' => [7 * 24 * $hour + 1, 90, 100, 40, false],
            'no mark, raw below pass' => [8 * 24 * $hour, 30, 100, 40, false],
            'floor: 45 - 10% gives 40' => [2 * $hour, 45, 100, 40, false],
            'exactly pass gives no penalty' => [30 * $hour, 40, 100, 40, false],
            'below pass gives no penalty' => [30 * $hour, 35, 100, 40, false],
            'excircs: 3h59 late gives 0' => [4 * $hour - 60, 70, 100, 40, true],
            'excircs: 4h exactly gives 0' => [4 * $hour, 70, 100, 40, true],
            'excircs: 4h+1s gives 10%' => [4 * $hour + 1, 70, 100, 40, true],
            'excircs: no mark still applies' => [8 * 24 * $hour, 70, 100, 40, true],
            'max 20 pass 8, 2d late' => [30 * $hour, 15, 20, 8, false],
            'max 37, fractional' => [50 * $hour, 33.5, 37, 14.8, false],
            'fractional floor' => [2 * $hour, 52.3, 100, 40, false],
            'raw 0 late' => [2 * $hour, 0, 100, 40, false],
        ];
    }
}
