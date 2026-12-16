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

namespace local_strathpenalty\check;

use core\check\result;
use local_strathpenalty\local\calendar\working_day_calendar;

/**
 * Tests for the working-day calendar status checks.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(calendar_feeds::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(calendar_coverage::class)]
final class checks_test extends \advanced_testcase {
    /** @var \local_strathpenalty_generator The plugin generator. */
    private \local_strathpenalty_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        working_day_calendar::reset_cache();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        $now = new \DateTimeImmutable('2027-03-02 10:00', new \DateTimeZone('Europe/London'));
        $this->mock_clock_with_frozen($now->getTimestamp());
    }

    /**
     * Both checks are registered through lib.php and named from the foundation strings.
     *
     * @return void
     */
    public function test_registration_and_names(): void {
        $checks = \core\check\manager::get_checks('status');
        $ours = array_values(array_filter($checks, fn($check) => $check->get_component() === 'local_strathpenalty'));
        $this->assertCount(2, $ours);
        $this->assertSame(get_string('checkcalendar_feeds', 'local_strathpenalty'), (new calendar_feeds())->get_name());
        $this->assertSame(get_string('checkcalendar_coverage', 'local_strathpenalty'), (new calendar_coverage())->get_name());
        $this->assertNotNull((new calendar_feeds())->get_action_link());
    }

    /**
     * Feeds check: NA without feeds, OK when syncing, ERROR when a configured feed's last attempt failed.
     *
     * @return void
     */
    public function test_calendar_feeds(): void {
        $check = new calendar_feeds();
        $this->assertSame(result::NA, $check->get_result()->get_status());

        set_config('feeds', "holidays https://example.com/a.ics\nterm https://example.com/b.ics", 'local_strathpenalty');
        // Never synced yet.
        $this->assertSame(result::OK, $check->get_result()->get_status());

        $this->generator->create_feed_state(['name' => 'holidays', 'lastattempt' => 2000, 'lastsuccess' => 2000]);
        $state = $this->generator->create_feed_state([
            'name' => 'term',
            'lastattempt' => 3000,
            'lastsuccess' => 2000,
            'lasterror' => 'HTTP 500',
        ]);
        $result = $check->get_result();
        $this->assertSame(result::ERROR, $result->get_status());
        $this->assertStringContainsString('term', $result->get_details());

        // A failing feed that is no longer configured is ignored.
        set_config('feeds', 'holidays https://example.com/a.ics', 'local_strathpenalty');
        $this->assertSame(result::OK, $check->get_result()->get_status());
        $this->assertNotEmpty($state->id);
    }

    /**
     * Coverage check: WARNING without site-wide closures in the next 183 days, OK with one; scoped rows do not count.
     *
     * @return void
     */
    public function test_calendar_coverage(): void {
        $check = new calendar_coverage();
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        $category = $this->getDataGenerator()->create_category();
        $this->generator->create_calendar_row([
            'calendardate' => '2027-04-02',
            'contextid' => \context_coursecat::instance($category->id)->id,
        ]);
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        $this->generator->create_calendar_row(['calendardate' => '2027-08-30', 'source' => 'feed:holidays']);
        $this->assertSame(result::OK, $check->get_result()->get_status());
    }
}
