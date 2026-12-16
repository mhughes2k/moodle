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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/strathpenalty/tests/fixtures/parity_oracle.php');

/**
 * Ticket 12 working-day worked examples, in Europe/London (DESIGN 12).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(scheme::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(working_day_calendar::class)]
final class working_day_examples_test extends \advanced_testcase {
    /**
     * Timestamp of a Europe/London wall-clock time.
     *
     * @param string $local Local time, 'Y-m-d H:i'.
     * @return int
     */
    private static function london(string $local): int {
        return (new \DateTimeImmutable($local, new \DateTimeZone('Europe/London')))->getTimestamp();
    }

    /**
     * Thresholds t0..t7 for each worked example.
     *
     * Pins deviation D5 (real working days with closures).
     *
     * @param string $due Local due time.
     * @param array $closures Closure dates.
     * @param string $t1 Expected end of the 10% band.
     * @param string $t7 Expected no-mark boundary.
     * @param int $firstbandhours Expected length of the 10% band in hours.
     * @param string[] $all Expected t0..t7.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('examples_provider')]
    public function test_worked_examples(
        string $due,
        array $closures,
        string $t1,
        string $t7,
        int $firstbandhours,
        array $all
    ): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $calendar = new working_day_calendar($closures);
        $this->assertSame('Europe/London', $calendar->get_timezone()->getName());

        $duedate = self::london($due);
        $thresholds = scheme::thresholds($duedate, $calendar);
        $this->assertSame($duedate, $thresholds[0]);
        $this->assertSame(self::london($t1), $thresholds[1]);
        $this->assertSame(self::london($t7), $thresholds[7]);
        $this->assertSame($firstbandhours * HOURSECS, $thresholds[1] - $thresholds[0]);
        $this->assertSame(array_map([self::class, 'london'], $all), $thresholds);
    }

    /**
     * Data provider for test_worked_examples (ticket 12 table).
     *
     * @return array
     */
    public static function examples_provider(): array {
        return [
            'weekend' => [
                '2027-01-15 16:00', [], '2027-01-18 16:00', '2027-01-26 16:00', 72,
                ['2027-01-15 16:00', '2027-01-18 16:00', '2027-01-19 16:00', '2027-01-20 16:00', '2027-01-21 16:00',
                    '2027-01-22 16:00', '2027-01-25 16:00', '2027-01-26 16:00'],
            ],
            'closures Fri 26 and Mon 29 Mar 2027' => [
                '2027-03-25 16:00', ['2027-03-26' => 'Good Friday', '2027-03-29' => 'Easter Monday'],
                '2027-03-30 16:00', '2027-04-07 16:00', 119,
                ['2027-03-25 16:00', '2027-03-30 16:00', '2027-03-31 16:00', '2027-04-01 16:00', '2027-04-02 16:00',
                    '2027-04-05 16:00', '2027-04-06 16:00', '2027-04-07 16:00'],
            ],
            'due on a Saturday' => [
                '2027-01-16 12:00', [], '2027-01-18 12:00', '2027-01-26 12:00', 48,
                ['2027-01-16 12:00', '2027-01-18 12:00', '2027-01-19 12:00', '2027-01-20 12:00', '2027-01-21 12:00',
                    '2027-01-22 12:00', '2027-01-25 12:00', '2027-01-26 12:00'],
            ],
            'clocks forward 2026' => [
                '2026-03-27 16:00', [], '2026-03-30 16:00', '2026-04-07 16:00', 71,
                ['2026-03-27 16:00', '2026-03-30 16:00', '2026-03-31 16:00', '2026-04-01 16:00', '2026-04-02 16:00',
                    '2026-04-03 16:00', '2026-04-06 16:00', '2026-04-07 16:00'],
            ],
            'clocks back 2026' => [
                '2026-10-23 16:00', [], '2026-10-26 16:00', '2026-11-03 16:00', 73,
                ['2026-10-23 16:00', '2026-10-26 16:00', '2026-10-27 16:00', '2026-10-28 16:00', '2026-10-29 16:00',
                    '2026-10-30 16:00', '2026-11-02 16:00', '2026-11-03 16:00'],
            ],
            'grace across midnight' => [
                '2027-01-15 22:00', [], '2027-01-18 22:00', '2027-01-26 22:00', 72,
                ['2027-01-15 22:00', '2027-01-18 22:00', '2027-01-19 22:00', '2027-01-20 22:00', '2027-01-21 22:00',
                    '2027-01-22 22:00', '2027-01-25 22:00', '2027-01-26 22:00'],
            ],
        ];
    }

    /**
     * Grace across midnight: a Friday 22:00 due date gives a window to Saturday 02:00, and the schedule shows it.
     */
    public function test_grace_across_midnight(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $calendar = new working_day_calendar();
        $duedate = self::london('2027-01-15 22:00');
        $schedule = scheme::schedule($duedate, $calendar);
        $this->assertSame(self::london('2027-01-16 02:00'), $schedule->graceend);
        $this->assertTrue(scheme::in_grace_window(self::london('2027-01-16 01:59'), $duedate));
        $this->assertTrue(scheme::in_grace_window(self::london('2027-01-16 02:00'), $duedate));
        $this->assertFalse(scheme::in_grace_window(self::london('2027-01-16 02:01'), $duedate));
        // With exceptional circumstances, Saturday 01:00 is waived; without, it is in the 10% band.
        $submitted = self::london('2027-01-16 01:00');
        $this->assertSame(0, scheme::band_percentage($submitted, $duedate, true, $schedule->thresholds));
        $this->assertSame(10, scheme::band_percentage($submitted, $duedate, false, $schedule->thresholds));
    }

    /**
     * Across the clocks-forward weekend, the excluded dates are the weekend and a late Monday submission is in band 10%.
     *
     * Pins deviation D5 (real working days with closures).
     */
    public function test_closures_schedule_excluded_dates(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $calendar = new working_day_calendar(['2027-03-26' => 'Good Friday', '2027-03-29' => 'Easter Monday']);
        $duedate = self::london('2027-03-25 16:00');
        $schedule = scheme::schedule($duedate, $calendar);
        $excluded = [];
        foreach ($schedule->excluded as $date) {
            $excluded[] = $date->date . ':' . $date->kind . ':' . ($date->label ?? '');
        }
        $this->assertSame([
            '2027-03-26:closure:Good Friday',
            '2027-03-27:weekend:',
            '2027-03-28:weekend:',
            '2027-03-29:closure:Easter Monday',
            '2027-04-03:weekend:',
            '2027-04-04:weekend:',
        ], $excluded);
        // Monday 29 March 2027 is a closure, so a submission then is still in the 10% band.
        $this->assertSame(10, scheme::band_percentage(self::london('2027-03-29 15:00'), $duedate, false, $schedule->thresholds));
        $this->assertSame(15, scheme::band_percentage(self::london('2027-03-30 16:01'), $duedate, false, $schedule->thresholds));
    }

    /**
     * Bands step to the same wall-clock time each day, so across a clock change the port and strathlate's fixed 24-hour
     * steps disagree for exactly one hour per boundary (measured against real strathlate in assets/parity-check).
     *
     * Every day counts here, to isolate the clock change from weekends; the oracle uses strathlate's 24-hour steps.
     *
     * Pins deviation D5 (lateness steps at the actual due time on each day, ticket 12 decision 5).
     *
     * @param string $due Local due time.
     * @param string $submitted Local submission time.
     * @param int $port Expected band from the port.
     * @param int $strathlate Expected band from strathlate's 24-hour steps.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('clock_change_provider')]
    public function test_clock_change_against_24_hour_steps(string $due, string $submitted, int $port, int $strathlate): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $calendar = new working_day_calendar([], false);
        $duedate = self::london($due);
        $time = self::london($submitted);

        $this->assertSame($port, scheme::band_percentage($time, $duedate, false, scheme::thresholds($duedate, $calendar)));
        $this->assertSame($strathlate, \local_strathpenalty_parity_oracle::penalty($time, $duedate, false));
    }

    /**
     * Data provider for test_clock_change_against_24_hour_steps.
     *
     * @return array
     */
    public static function clock_change_provider(): array {
        return [
            // Clocks go back on Sunday 26 October 2025: the day is 25 hours long.
            'autumn, before the shifted hour' => ['2025-10-23 09:00', '2025-10-26 07:59', 20, 20],
            'autumn, in the shifted hour: port kinder' => ['2025-10-23 09:00', '2025-10-26 08:30', 20, 25],
            'autumn, after the shifted hour' => ['2025-10-23 09:00', '2025-10-26 09:01', 25, 25],
            // Clocks go forward on Sunday 29 March 2026: the day is 23 hours long.
            'spring, before the shifted hour' => ['2026-03-26 09:00', '2026-03-29 08:59', 20, 20],
            'spring, in the shifted hour: port stricter' => ['2026-03-26 09:00', '2026-03-29 09:30', 25, 20],
            'spring, after the shifted hour' => ['2026-03-26 09:00', '2026-03-29 10:01', 25, 25],
        ];
    }
}
