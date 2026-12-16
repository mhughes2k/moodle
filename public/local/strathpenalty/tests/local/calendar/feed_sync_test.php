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

use local_strathpenalty\event\calendar_feed_sync_failed;
use local_strathpenalty\local\calendar\manager_internal\feed_sync;
use local_strathpenalty\task\sync_calendar_feeds;

/**
 * Tests for calendar feed synchronisation, failure alerts and the sync task.
 *
 * HTTP is mocked with \curl::mock_response().
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(feed_sync::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(feed_config::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(alerts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sync_calendar_feeds::class)]
final class feed_sync_test extends \advanced_testcase {
    /** @var \local_strathpenalty_generator The plugin generator. */
    private \local_strathpenalty_generator $generator;

    /** @var int The frozen time. */
    private int $now;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        working_day_calendar::reset_cache();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        $this->now = (new \DateTimeImmutable('2027-03-02 02:30', new \DateTimeZone('Europe/London')))->getTimestamp();
        $this->mock_clock_with_frozen($this->now);
    }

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
     * Run a callable while discarding mtrace output.
     *
     * @param callable $callable The code to run.
     * @return mixed Its result.
     */
    private function quietly(callable $callable): mixed {
        ob_start();
        try {
            return $callable();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The calendaralert messages caught by a sink.
     *
     * @param \core\test\phpunit\message_sink $sink The sink.
     * @return array
     */
    private function alerts(\core\test\phpunit\message_sink $sink): array {
        return $sink->get_messages_by_component_and_type('local_strathpenalty', 'calendaralert');
    }

    /**
     * Dates of a source, sorted.
     *
     * @param string $source The source.
     * @return string[]
     */
    private function dates_of(string $source): array {
        global $DB;
        return array_values($DB->get_fieldset_select(
            'local_strathpenalty_calendar',
            'calendardate',
            'source = :source ORDER BY calendardate',
            ['source' => $source],
        ));
    }

    /**
     * Feed lines are parsed; invalid lines and duplicate names are reported.
     *
     * @return void
     */
    public function test_feed_config_parse(): void {
        $parsed = feed_config::parse("holidays https://example.com/a.ics\n\n  bad line\nholidays http://example.com/b.ics\n"
            . "Upper https://example.com/c.ics\nterm_2 https://example.com/d.ics");
        $this->assertSame(['holidays' => 'https://example.com/a.ics', 'term_2' => 'https://example.com/d.ics'], $parsed['feeds']);
        $this->assertSame([3, 5], $parsed['invalidlines']);
        $this->assertSame(['holidays'], $parsed['duplicates']);
    }

    /**
     * A successful sync replaces only that feed's rows and records the state.
     *
     * @return void
     */
    public function test_sync_success_replaces_only_that_feed(): void {
        global $DB;
        set_config('feeds', 'holidays https://example.com/holidays.ics', 'local_strathpenalty');
        $this->generator->create_calendar_row(['calendardate' => '2027-01-04', 'source' => 'feed:holidays']);
        $this->generator->create_calendar_row(['calendardate' => '2027-03-26', 'source' => 'manual']);
        $this->generator->create_calendar_row(['calendardate' => '2027-03-26', 'source' => 'bulk']);
        \curl::mock_response(self::fixture('closures_allday.ics'));

        $results = $this->quietly(fn() => feed_sync::sync_all());

        $this->assertSame(['holidays' => true], $results);
        $this->assertSame(['2027-03-26', '2027-03-29'], $this->dates_of('feed:holidays'));
        $this->assertSame(['2027-03-26'], $this->dates_of('manual'));
        $this->assertSame(['2027-03-26'], $this->dates_of('bulk'));
        $state = $DB->get_record('local_strathpenalty_feed', ['name' => 'holidays'], '*', MUST_EXIST);
        $this->assertEquals($this->now, $state->lastsuccess);
        $this->assertEquals($this->now, $state->lastattempt);
        $this->assertNull($state->lasterror);
        $this->assertEquals(2, $state->numdates);
        $this->assertSame('2027-01-04,2027-03-26,2027-03-29', $state->lastchanged);
        $this->assertEquals(0, $state->alerted);
        $this->assertFalse(working_day_calendar::for_context(null)->is_working_date('2027-03-29'));
    }

    /**
     * A failure keeps the rows, triggers the event every time and alerts the admins once per failure streak.
     *
     * @return void
     */
    public function test_sync_failure_keeps_rows_and_alerts_once(): void {
        global $DB;
        $this->generator->create_calendar_row(['calendardate' => '2027-03-26', 'source' => 'feed:holidays']);
        $this->generator->create_feed_state(['name' => 'holidays', 'lastsuccess' => $this->now - DAYSECS]);
        $messagesink = $this->redirectMessages();
        $eventsink = $this->redirectEvents();

        \curl::mock_response('<html><body>Server error</body></html>');
        $this->assertFalse($this->quietly(fn() => feed_sync::sync_feed('holidays', 'https://example.com/holidays.ics')));

        $this->assertSame(['2027-03-26'], $this->dates_of('feed:holidays'));
        $state = $DB->get_record('local_strathpenalty_feed', ['name' => 'holidays'], '*', MUST_EXIST);
        $this->assertNotEmpty($state->lasterror);
        $this->assertEquals($this->now, $state->lastattempt);
        $this->assertEquals($this->now - DAYSECS, $state->lastsuccess);
        $this->assertEquals(1, $state->alerted);
        $failures = array_filter($eventsink->get_events(), fn($event) => $event instanceof calendar_feed_sync_failed);
        $this->assertCount(1, $failures);
        $this->assertSame('holidays', reset($failures)->other['feedname']);
        $messages = $messagesink->get_messages_by_component_and_type('local_strathpenalty', 'calendaralert');
        $this->assertCount(count(get_admins()), $messages);
        $this->assertStringContainsString('holidays', reset($messages)->subject);

        // A second failure in the same streak: event again, no new alert.
        $messagesink->clear();
        $eventsink->clear();
        \curl::mock_response('still not a calendar');
        $this->assertFalse($this->quietly(fn() => feed_sync::sync_feed('holidays', 'https://example.com/holidays.ics')));
        $failures = array_filter($eventsink->get_events(), fn($event) => $event instanceof calendar_feed_sync_failed);
        $this->assertCount(1, $failures);
        $this->assertCount(0, $messagesink->get_messages_by_component_and_type('local_strathpenalty', 'calendaralert'));

        // A success ends the streak.
        \curl::mock_response(self::fixture('closures_allday.ics'));
        $this->assertTrue($this->quietly(fn() => feed_sync::sync_feed('holidays', 'https://example.com/holidays.ics')));
        $state = $DB->get_record('local_strathpenalty_feed', ['name' => 'holidays'], '*', MUST_EXIST);
        $this->assertNull($state->lasterror);
        $this->assertEquals(0, $state->alerted);
        $this->assertSame('2027-03-29', $state->lastchanged);

        // The next failure alerts again.
        $messagesink->clear();
        \curl::mock_response('broken');
        $this->quietly(fn() => feed_sync::sync_feed('holidays', 'https://example.com/holidays.ics'));
        $this->assertCount(count(get_admins()), $this->alerts($messagesink));
        $this->assertSame(['2027-03-26', '2027-03-29'], $this->dates_of('feed:holidays'));
    }

    /**
     * A feed removed from the setting loses its rows and state at the next sync.
     *
     * @return void
     */
    public function test_removed_feed_deletes_rows(): void {
        global $DB;
        set_config('feeds', '', 'local_strathpenalty');
        $this->generator->create_calendar_row(['calendardate' => '2027-03-26', 'source' => 'feed:old']);
        $this->generator->create_calendar_row(['calendardate' => '2027-03-29', 'source' => 'manual']);
        $this->generator->create_feed_state(['name' => 'old']);
        $this->generator->create_feed_state(['name' => 'stateonly']);

        $this->assertSame([], $this->quietly(fn() => feed_sync::sync_all()));

        $this->assertSame([], $this->dates_of('feed:old'));
        $this->assertSame(['2027-03-29'], $this->dates_of('manual'));
        $this->assertFalse($DB->record_exists('local_strathpenalty_feed', []));
        $this->assertTrue(working_day_calendar::for_context(null)->is_working_date('2027-03-26'));
    }

    /**
     * The task syncs feeds and sends the stale-calendar alert once per stale period.
     *
     * @return void
     */
    public function test_task_and_stale_alert(): void {
        set_config('feeds', '', 'local_strathpenalty');
        $messagesink = $this->redirectMessages();
        $task = new sync_calendar_feeds();

        // No closures ahead: stale, alert once.
        $this->quietly(fn() => $task->execute());
        $this->assertCount(count(get_admins()), $this->alerts($messagesink));
        $this->assertSame('2027-03-02', get_config('local_strathpenalty', 'stalealertsent'));
        $messagesink->clear();
        $this->quietly(fn() => $task->execute());
        $this->assertCount(0, $messagesink->get_messages_by_component_and_type('local_strathpenalty', 'calendaralert'));

        // Not stale any more: the marker is cleared.
        $this->generator->create_calendar_row(['calendardate' => '2027-04-02', 'source' => 'bulk']);
        $this->assertFalse(alerts::check_staleness());
        $this->assertFalse(get_config('local_strathpenalty', 'stalealertsent'));

        // Stale again later: a new alert.
        $this->mock_clock_with_frozen($this->now + 60 * DAYSECS);
        $this->assertTrue(alerts::check_staleness());
    }
}
