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

namespace local_strathpenalty\local\calendar;

/**
 * Tests for the iCalendar feed reader.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(ical_parser::class)]
final class ical_parser_test extends \advanced_testcase {
    /**
     * Read a fixture.
     *
     * @param string $name File name in tests/fixtures.
     * @return string
     */
    private static function fixture(string $name): string {
        return file_get_contents(__DIR__ . '/../../fixtures/' . $name);
    }

    /**
     * All-day events give their dates, DTEND exclusive; no DTEND means one day.
     *
     * @return void
     */
    public function test_all_day_events(): void {
        $dates = ical_parser::parse(self::fixture('closures_allday.ics'), new \DateTimeZone('Europe/London'));
        $this->assertSame(['2027-03-26' => 'Good Friday', '2027-03-29' => 'Easter Monday'], $dates);
    }

    /**
     * Multi-day events cover every date; cancelled events are skipped; folded and escaped summaries are read.
     *
     * @return void
     */
    public function test_multi_day_events(): void {
        $dates = ical_parser::parse(self::fixture('closures_multiday.ics'), new \DateTimeZone('Europe/London'));
        $expected = [
            '2027-09-20' => 'Two days',
            '2027-09-21' => 'Two days',
        ];
        $day = new \DateTimeImmutable('2027-12-24');
        while ($day->format('Y-m-d') <= '2028-01-03') {
            $expected[$day->format('Y-m-d')] = 'Winter closure, all buildings';
            $day = $day->modify('+1 day');
        }
        $this->assertSame($expected, $dates);
        $this->assertArrayNotHasKey('2027-11-15', $dates);
    }

    /**
     * Timed events give every local date they touch, in the given time zone.
     *
     * @return void
     */
    public function test_timed_events(): void {
        $dates = ical_parser::parse(self::fixture('closures_timed.ics'), new \DateTimeZone('Europe/London'));
        $this->assertSame([
            '2027-05-03' => 'Bank holiday',
            '2027-05-30' => 'Overnight',
            '2027-05-31' => 'Overnight',
            '2027-06-10' => 'Ends at midnight',
            '2027-07-02' => 'Starts late in UTC',
        ], $dates);

        // In UTC the late event stays on 1 July.
        $utcdates = ical_parser::parse(self::fixture('closures_timed.ics'), new \DateTimeZone('UTC'));
        $this->assertArrayHasKey('2027-07-01', $utcdates);
        $this->assertArrayNotHasKey('2027-07-02', $utcdates);
    }

    /**
     * The site time zone is used by default.
     *
     * @return void
     */
    public function test_default_time_zone(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $dates = ical_parser::parse(self::fixture('closures_timed.ics'));
        $this->assertArrayHasKey('2027-07-02', $dates);
    }

    /**
     * Content that is not a usable calendar.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        return [
            'html page' => ["<html><body>Not found</body></html>", 'feed_error_notical'],
            'empty' => ['', 'feed_error_notical'],
            'no events' => ["BEGIN:VCALENDAR\r\nVERSION:2.0\r\nEND:VCALENDAR\r\n", 'feed_error_noevents'],
            'only cancelled or broken events' => [
                "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20270230\r\nEND:VEVENT\r\n"
                    . "BEGIN:VEVENT\r\nSTATUS:CANCELLED\r\nDTSTART;VALUE=DATE:20270301\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n",
                'feed_error_noevents',
            ],
        ];
    }

    /**
     * Unusable content throws, so a feed failure keeps the previous dates.
     *
     * @param string $content The content.
     * @param string $errorcode Expected error code.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_provider')]
    public function test_invalid_content(string $content, string $errorcode): void {
        try {
            ical_parser::parse($content, new \DateTimeZone('UTC'));
            $this->fail('An exception was expected.');
        } catch (\moodle_exception $exception) {
            $this->assertSame($errorcode, $exception->errorcode);
        }
    }
}
