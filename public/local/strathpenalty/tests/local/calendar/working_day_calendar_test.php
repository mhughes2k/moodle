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
 * Tests for the working-day calendar read side.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(working_day_calendar::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(internal\precedence_resolver::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(calendar_cache::class)]
final class working_day_calendar_test extends \advanced_testcase {
    /** @var string A Wednesday. */
    private const WEDNESDAY = '2027-02-03';

    /** @var string A Thursday. */
    private const THURSDAY = '2027-02-04';

    /** @var string A Saturday. */
    private const SATURDAY = '2027-02-06';

    /** @var \core_course_category Category of the course. */
    private \core_course_category $category;

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass Another course, in another category. */
    private \stdClass $othercourse;

    /** @var \context_module Context of an assignment in the course. */
    private \context_module $modulecontext;

    /** @var \local_strathpenalty_generator The plugin generator. */
    private \local_strathpenalty_generator $generator;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        working_day_calendar::reset_cache();
        $datagenerator = $this->getDataGenerator();
        $this->generator = $datagenerator->get_plugin_generator('local_strathpenalty');
        $this->category = $datagenerator->create_category();
        $this->course = $datagenerator->create_course(['category' => $this->category->id]);
        $othercategory = $datagenerator->create_category();
        $this->othercourse = $datagenerator->create_course(['category' => $othercategory->id]);
        $assign = $datagenerator->create_module('assign', ['course' => $this->course->id]);
        $this->modulecontext = \context_module::instance($assign->cmid);
    }

    /**
     * Insert a calendar row.
     *
     * @param string $date Y-m-d.
     * @param \context|null $context Context, null for site-wide.
     * @param string $kind closure or exception.
     * @param string|null $label Label.
     * @return void
     */
    private function add_row(string $date, ?\context $context, string $kind = 'closure', ?string $label = null): void {
        $this->generator->create_calendar_row([
            'calendardate' => $date,
            'contextid' => $context ? $context->id : null,
            'kind' => $kind,
            'label' => $label,
        ]);
    }

    /**
     * A site-wide closure applies everywhere, with its label.
     */
    public function test_site_closure(): void {
        $this->add_row(self::WEDNESDAY, null, 'closure', 'Closed');
        $contexts = [null, \context_system::instance(), \context_course::instance($this->course->id), $this->modulecontext];
        foreach ($contexts as $context) {
            $calendar = working_day_calendar::for_context($context);
            $this->assertFalse($calendar->is_working_date(self::WEDNESDAY));
            $this->assertTrue($calendar->is_working_date(self::THURSDAY));
            $this->assertSame('Closed', $calendar->closure_label(self::WEDNESDAY));
        }
    }

    /**
     * A category exception cancels a site closure in that category only.
     */
    public function test_category_exception_cancels_site_closure(): void {
        $this->add_row(self::WEDNESDAY, null);
        $this->add_row(self::WEDNESDAY, \context_coursecat::instance($this->category->id), 'exception');
        $this->assertTrue(working_day_calendar::for_context(\context_course::instance($this->course->id))
            ->is_working_date(self::WEDNESDAY));
        $this->assertFalse(working_day_calendar::for_context(\context_course::instance($this->othercourse->id))
            ->is_working_date(self::WEDNESDAY));
        $this->assertFalse(working_day_calendar::for_context(null)->is_working_date(self::WEDNESDAY));
    }

    /**
     * A course closure beats a category exception (nearest context wins, decision I-5).
     */
    public function test_course_closure_beats_category_exception(): void {
        $this->add_row(self::WEDNESDAY, null);
        $this->add_row(self::WEDNESDAY, \context_coursecat::instance($this->category->id), 'exception');
        $this->add_row(self::WEDNESDAY, \context_course::instance($this->course->id), 'closure', 'Course closed');
        $calendar = working_day_calendar::for_context(\context_course::instance($this->course->id));
        $this->assertFalse($calendar->is_working_date(self::WEDNESDAY));
        $this->assertSame('Course closed', $calendar->closure_label(self::WEDNESDAY));
    }

    /**
     * Within one level, an exception cancels a closure.
     */
    public function test_exception_same_level_cancels_closure(): void {
        $coursecontext = \context_course::instance($this->course->id);
        $this->add_row(self::THURSDAY, $coursecontext);
        $this->add_row(self::THURSDAY, $coursecontext, 'exception');
        $this->assertTrue(working_day_calendar::for_context($coursecontext)->is_working_date(self::THURSDAY));
    }

    /**
     * An exception never makes a weekend a working day.
     */
    public function test_exception_never_makes_weekend_working(): void {
        $coursecontext = \context_course::instance($this->course->id);
        $this->add_row(self::SATURDAY, $coursecontext, 'exception');
        $calendar = working_day_calendar::for_context($coursecontext);
        $this->assertFalse($calendar->is_working_date(self::SATURDAY));
        $noon = new \DateTimeImmutable(self::SATURDAY . ' 12:00', new \DateTimeZone('Europe/London'));
        $this->assertFalse($calendar->is_working_day($noon->getTimestamp()));
    }

    /**
     * A module inherits its course's closures; another course does not see them.
     */
    public function test_module_inherits_course(): void {
        $this->add_row(self::THURSDAY, \context_course::instance($this->course->id), 'closure', 'Course closed');
        $calendar = working_day_calendar::for_context($this->modulecontext);
        $this->assertFalse($calendar->is_working_date(self::THURSDAY));
        $this->assertSame('Course closed', $calendar->closure_label(self::THURSDAY));
        $this->assertTrue(working_day_calendar::for_context(\context_course::instance($this->othercourse->id))
            ->is_working_date(self::THURSDAY));
    }

    /**
     * Non-working dates between two times: exclusive start date, inclusive end date, ascending, with kinds and labels.
     */
    public function test_non_working_dates_between(): void {
        $this->add_row(self::WEDNESDAY, null, 'closure', 'Closed');
        $timezone = new \DateTimeZone('Europe/London');
        $calendar = working_day_calendar::for_context(null);
        $from = (new \DateTimeImmutable('2027-02-03 16:00', $timezone))->getTimestamp();
        $to = (new \DateTimeImmutable('2027-02-07 09:00', $timezone))->getTimestamp();
        $this->assertSame(['2027-02-06', '2027-02-07'], array_map(
            static fn(non_working_date $date): string => $date->date,
            $calendar->non_working_dates_between($from, $to)
        ));
        $from = (new \DateTimeImmutable('2027-02-02 16:00', $timezone))->getTimestamp();
        $dates = $calendar->non_working_dates_between($from, $to);
        $this->assertCount(3, $dates);
        $this->assertSame(self::WEDNESDAY, $dates[0]->date);
        $this->assertSame(non_working_date::KIND_CLOSURE, $dates[0]->kind);
        $this->assertSame('Closed', $dates[0]->label);
        $this->assertSame((new \DateTimeImmutable(self::WEDNESDAY, $timezone))->getTimestamp(), $dates[0]->timestamp);
        $this->assertSame(non_working_date::KIND_WEEKEND, $dates[1]->kind);
        $this->assertNull($dates[1]->label);
        $this->assertSame([], $calendar->non_working_dates_between($to, $from));
    }

    /**
     * Within a revision the cache is used; reset_cache() bumps the revision and invalidates it.
     */
    public function test_cache(): void {
        global $DB;
        $coursecontext = \context_course::instance($this->course->id);
        $first = working_day_calendar::for_context($coursecontext);
        $this->assertTrue($first->is_working_date(self::WEDNESDAY));

        // A row written without a reset is not seen: the cached calendar is returned.
        $DB->insert_record('local_strathpenalty_calendar', (object) [
            'contextid' => null,
            'calendardate' => self::WEDNESDAY,
            'kind' => 'closure',
            'source' => 'manual',
            'label' => null,
            'timecreated' => 0,
            'timemodified' => 0,
            'usermodified' => 0,
        ]);
        $this->assertSame($first, working_day_calendar::for_context($coursecontext));

        $revision = (int) get_config('local_strathpenalty', 'calendarrevision');
        working_day_calendar::reset_cache();
        $this->assertSame($revision + 1, (int) get_config('local_strathpenalty', 'calendarrevision'));
        $second = working_day_calendar::for_context($coursecontext);
        $this->assertNotSame($first, $second);
        $this->assertFalse($second->is_working_date(self::WEDNESDAY));
    }

    /**
     * A revision bump made by another process invalidates this process's cache.
     */
    public function test_cache_revision_from_elsewhere(): void {
        $first = working_day_calendar::for_context(null);
        $this->assertSame($first, working_day_calendar::for_context(null));
        set_config('calendarrevision', (int) get_config('local_strathpenalty', 'calendarrevision') + 1, 'local_strathpenalty');
        $this->assertNotSame($first, working_day_calendar::for_context(null));
    }

    /**
     * A new DI container starts with an empty cache.
     */
    public function test_new_container_starts_empty(): void {
        working_day_calendar::for_context($this->modulecontext);
        $this->assertNotNull(\core\di::get(calendar_cache::class)->get((int) $this->modulecontext->id));
        \core\di::reset_container();
        $this->assertNull(\core\di::get(calendar_cache::class)->get((int) $this->modulecontext->id));
    }
}
