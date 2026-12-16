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

namespace local_strathpenalty\admin;

use local_strathpenalty\local\calendar\calendar_manager;
use local_strathpenalty\local\calendar\working_day_calendar;

/**
 * Tests for the bulk closures textarea (an editor over the site-wide bulk rows) and the feeds textarea validation.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(bulkclosures_setting::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(feeds_setting::class)]
final class bulkclosures_setting_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        working_day_calendar::reset_cache();
        $this->setAdminUser();
    }

    /**
     * A new bulk setting.
     *
     * @return bulkclosures_setting
     */
    private function bulk_setting(): bulkclosures_setting {
        return new bulkclosures_setting('local_strathpenalty/bulkclosures', 'Bulk', '');
    }

    /**
     * Bulk rows by date.
     *
     * @return array<string, ?string>
     */
    private function bulk_rows(): array {
        global $DB;
        return $DB->get_records_menu('local_strathpenalty_calendar', ['source' => 'bulk'], 'calendardate', 'calendardate, label');
    }

    /**
     * Valid lines replace the bulk rows; the stored config value stays empty; duplicates collapse.
     *
     * @return void
     */
    public function test_write_valid(): void {
        global $DB;
        $manualid = calendar_manager::add_row(null, '2027-01-04', calendar_manager::KIND_CLOSURE, null);
        $setting = $this->bulk_setting();
        $this->assertSame('', $setting->get_setting());

        $result = $setting->write_setting("2027-03-29\r\n\n  2027-03-26   Good Friday  \n2027-03-26 Duplicate\n");

        $this->assertSame('', $result);
        $this->assertSame(['2027-03-26' => 'Good Friday', '2027-03-29' => null], $this->bulk_rows());
        $this->assertSame('', get_config('local_strathpenalty', 'bulkclosures'));
        $this->assertSame("2027-03-26 Good Friday\n2027-03-29", $setting->get_setting());
        $this->assertTrue($DB->record_exists('local_strathpenalty_calendar', ['id' => $manualid]));
        $this->assertFalse(working_day_calendar::for_context(null)->is_working_date('2027-03-29'));
    }

    /**
     * Invalid lines.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        return [
            'wrong format' => ["2027-03-26 Good Friday\n26/03/2027", '2'],
            'impossible date' => ["2027-02-30\n\n2027-03-26\n2027-13-01 Bad month", '1, 4'],
            'text only' => ['Good Friday', '1'],
        ];
    }

    /**
     * Any invalid line returns an error naming the lines and changes nothing.
     *
     * @param string $text The submitted text.
     * @param string $lines The line numbers expected in the error.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_provider')]
    public function test_write_invalid(string $text, string $lines): void {
        $setting = $this->bulk_setting();
        $setting->write_setting('2027-01-05 Existing');

        $result = $setting->write_setting($text);

        $this->assertSame(get_string('settings_bulkclosures_error', 'local_strathpenalty', $lines), $result);
        $this->assertSame(['2027-01-05' => 'Existing'], $this->bulk_rows());
        $this->assertNotTrue($setting->validate($text));
    }

    /**
     * An empty textarea removes every bulk row; edits on the management page show in the textarea.
     *
     * @return void
     */
    public function test_empty_and_page_edits(): void {
        global $DB;
        $setting = $this->bulk_setting();
        $setting->write_setting("2027-01-05 Existing\n2027-01-06");
        $id = (int) $DB->get_field('local_strathpenalty_calendar', 'id', ['source' => 'bulk', 'calendardate' => '2027-01-05']);

        calendar_manager::update_row($id, '2027-01-07', 'Moved');
        $this->assertSame("2027-01-06\n2027-01-07 Moved", $setting->get_setting());

        $this->assertSame('', $setting->write_setting(''));
        $this->assertSame([], $this->bulk_rows());
        $this->assertSame('', $setting->get_setting());
    }

    /**
     * The feeds textarea accepts "<name> <url>" lines with unique names.
     *
     * @return void
     */
    public function test_feeds_setting_validation(): void {
        $setting = new feeds_setting('local_strathpenalty/feeds', 'Feeds', '');
        $this->assertTrue($setting->validate(''));
        $this->assertTrue($setting->validate("holidays https://example.com/a.ics\n\nterm_dates http://example.com/b.ics\n"));
        $this->assertSame(
            get_string('settings_feeds_error_lines', 'local_strathpenalty', '2, 3'),
            $setting->validate("holidays https://example.com/a.ics\nHolidays https://example.com/b.ics\nother ftp://example.com/c"),
        );
        $this->assertSame(
            get_string('settings_feeds_error_duplicate', 'local_strathpenalty', 'holidays'),
            $setting->validate("holidays https://example.com/a.ics\nholidays https://example.com/b.ics"),
        );

        $this->assertSame('', $setting->write_setting("holidays https://example.com/a.ics\n"));
        $this->assertSame('holidays https://example.com/a.ics', get_config('local_strathpenalty', 'feeds'));
        $this->assertNotSame('', $setting->write_setting('not valid'));
        $this->assertSame('holidays https://example.com/a.ics', get_config('local_strathpenalty', 'feeds'));
    }
}
