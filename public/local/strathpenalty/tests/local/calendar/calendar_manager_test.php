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
 * Tests for the working-day calendar management API.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(calendar_manager::class)]
final class calendar_manager_test extends \advanced_testcase {
    /** @var \local_strathpenalty_generator The plugin generator. */
    private \local_strathpenalty_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        working_day_calendar::reset_cache();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        // Tuesday 2 March 2027, 10:00 in London.
        $now = new \DateTimeImmutable('2027-03-02 10:00', new \DateTimeZone('Europe/London'));
        $this->mock_clock_with_frozen($now->getTimestamp());
        $this->setAdminUser();
    }

    /**
     * The current calendar revision.
     *
     * @return int
     */
    private function revision(): int {
        return (int) get_config('local_strathpenalty', 'calendarrevision');
    }

    /**
     * Whether the config log has an entry with this name.
     *
     * @param string $name The entry name.
     * @return bool
     */
    private function config_logged(string $name): bool {
        global $DB;
        return $DB->record_exists('config_log', ['plugin' => 'local_strathpenalty', 'name' => $name]);
    }

    /**
     * Adding a site-wide closure stores a manual row, resets the cache and logs the change.
     *
     * @return void
     */
    public function test_add_row_site_wide(): void {
        global $DB, $USER;
        $revision = $this->revision();
        $system = \context_system::instance();
        $id = calendar_manager::add_row($system, '2027-03-26', calendar_manager::KIND_CLOSURE, ' Good Friday ');

        $row = $DB->get_record('local_strathpenalty_calendar', ['id' => $id], '*', MUST_EXIST);
        $this->assertNull($row->contextid);
        $this->assertSame('2027-03-26', $row->calendardate);
        $this->assertSame('closure', $row->kind);
        $this->assertSame('manual', $row->source);
        $this->assertSame('Good Friday', $row->label);
        $this->assertEquals($USER->id, $row->usermodified);
        $this->assertGreaterThan($revision, $this->revision());
        $this->assertTrue($this->config_logged('calendar:row:' . $id));
        $this->assertFalse(working_day_calendar::for_context(null)->is_working_date('2027-03-26'));
    }

    /**
     * Rows can be added in a category or course context; the label may be empty.
     *
     * @return void
     */
    public function test_add_row_scoped(): void {
        global $DB;
        $category = $this->getDataGenerator()->create_category();
        $course = $this->getDataGenerator()->create_course(['category' => $category->id]);
        $categorycontext = \context_coursecat::instance($category->id);
        $coursecontext = \context_course::instance($course->id);

        $exceptionid = calendar_manager::add_row($categorycontext, '2027-03-26', calendar_manager::KIND_EXCEPTION, '');
        $closureid = calendar_manager::add_row($coursecontext, '2027-03-26', calendar_manager::KIND_CLOSURE, null);

        $exception = $DB->get_record('local_strathpenalty_calendar', ['id' => $exceptionid]);
        $this->assertEquals($categorycontext->id, $exception->contextid);
        $this->assertNull($exception->label);
        $this->assertEquals($coursecontext->id, $DB->get_field('local_strathpenalty_calendar', 'contextid', ['id' => $closureid]));
    }

    /**
     * The same manual row cannot be added twice in one context.
     *
     * @return void
     */
    public function test_add_row_duplicate(): void {
        calendar_manager::add_row(null, '2027-03-26', calendar_manager::KIND_CLOSURE, 'Good Friday');
        // The same date as an exception is a different row.
        calendar_manager::add_row(null, '2027-03-26', calendar_manager::KIND_EXCEPTION, null);
        $this->expectException(\moodle_exception::class);
        calendar_manager::add_row(null, '2027-03-26', calendar_manager::KIND_CLOSURE, 'Again');
    }

    /**
     * Invalid input to add_row().
     *
     * @return array
     */
    public static function add_row_invalid_provider(): array {
        return [
            'not a date' => ['26/03/2027', 'closure', false],
            'impossible date' => ['2027-02-30', 'closure', false],
            'unknown kind' => ['2027-03-26', 'holiday', false],
            'module context' => ['2027-03-26', 'closure', true],
        ];
    }

    /**
     * add_row() rejects invalid dates, kinds and contexts.
     *
     * @param string $date The date.
     * @param string $kind The kind.
     * @param bool $modulecontext Whether to use a module context.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('add_row_invalid_provider')]
    public function test_add_row_invalid(string $date, string $kind, bool $modulecontext): void {
        $context = null;
        if ($modulecontext) {
            $course = $this->getDataGenerator()->create_course();
            $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
            $context = \context_module::instance($assign->cmid);
        }
        $this->expectException(\coding_exception::class);
        calendar_manager::add_row($context, $date, $kind, null);
    }

    /**
     * Updating a manual row changes its date and label and logs the change.
     *
     * @return void
     */
    public function test_update_row(): void {
        global $DB;
        $id = calendar_manager::add_row(null, '2027-03-26', calendar_manager::KIND_CLOSURE, 'Good Friday');
        $revision = $this->revision();
        $DB->delete_records('config_log');

        calendar_manager::update_row($id, '2027-03-29', 'Easter Monday');

        $row = $DB->get_record('local_strathpenalty_calendar', ['id' => $id]);
        $this->assertSame('2027-03-29', $row->calendardate);
        $this->assertSame('Easter Monday', $row->label);
        $this->assertSame('closure', $row->kind);
        $this->assertGreaterThan($revision, $this->revision());
        $this->assertTrue($this->config_logged('calendar:row:' . $id));
    }

    /**
     * Bulk rows can be edited and deleted on the page; feed rows cannot.
     *
     * @return void
     */
    public function test_update_and_delete_by_source(): void {
        global $DB;
        calendar_manager::replace_bulk_rows(['2027-04-01' => 'Bulk']);
        $bulkid = (int) $DB->get_field('local_strathpenalty_calendar', 'id', ['source' => 'bulk']);
        calendar_manager::update_row($bulkid, '2027-04-02', 'Bulk moved');
        $this->assertSame('2027-04-02', $DB->get_field('local_strathpenalty_calendar', 'calendardate', ['id' => $bulkid]));
        calendar_manager::delete_row($bulkid);
        $this->assertFalse($DB->record_exists('local_strathpenalty_calendar', ['id' => $bulkid]));

        $feedrow = $this->generator->create_calendar_row(['calendardate' => '2027-05-03', 'source' => 'feed:holidays']);
        try {
            calendar_manager::update_row($feedrow->id, '2027-05-04', null);
            $this->fail('Feed rows must be read-only.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('calendar_error_feedreadonly', $exception->errorcode);
        }
        $this->expectException(\moodle_exception::class);
        calendar_manager::delete_row($feedrow->id);
    }

    /**
     * An edit that would duplicate another row is refused.
     *
     * @return void
     */
    public function test_update_row_duplicate(): void {
        calendar_manager::add_row(null, '2027-03-26', calendar_manager::KIND_CLOSURE, null);
        $id = calendar_manager::add_row(null, '2027-03-29', calendar_manager::KIND_CLOSURE, null);
        $this->expectException(\moodle_exception::class);
        calendar_manager::update_row($id, '2027-03-26', null);
    }

    /**
     * Deleting a manual row resets the cache and logs the change.
     *
     * @return void
     */
    public function test_delete_row(): void {
        global $DB;
        $id = calendar_manager::add_row(null, '2027-03-26', calendar_manager::KIND_CLOSURE, null);
        $this->assertFalse(working_day_calendar::for_context(null)->is_working_date('2027-03-26'));
        $DB->delete_records('config_log');

        calendar_manager::delete_row($id);

        $this->assertFalse($DB->record_exists('local_strathpenalty_calendar', ['id' => $id]));
        $this->assertTrue(working_day_calendar::for_context(null)->is_working_date('2027-03-26'));
        $this->assertTrue($this->config_logged('calendar:row:' . $id));
    }

    /**
     * Replacing bulk rows returns added and removed dates, keeps other sources and ignores label-only changes.
     *
     * @return void
     */
    public function test_replace_bulk_rows(): void {
        global $DB;
        $manualid = calendar_manager::add_row(null, '2027-04-01', calendar_manager::KIND_CLOSURE, null);
        $this->generator->create_calendar_row(['calendardate' => '2027-04-05', 'source' => 'feed:holidays']);

        $changed = calendar_manager::replace_bulk_rows(['2027-04-02' => 'A', '2027-04-03' => null]);
        $this->assertSame(['2027-04-02', '2027-04-03'], $changed);

        $revision = $this->revision();
        $changed = calendar_manager::replace_bulk_rows(['2027-04-03' => 'Now labelled', '2027-04-04' => null]);
        $this->assertSame(['2027-04-02', '2027-04-04'], $changed);
        $this->assertGreaterThan($revision, $this->revision());

        $bulk = $DB->get_records_menu('local_strathpenalty_calendar', ['source' => 'bulk'], 'calendardate', 'calendardate, label');
        $this->assertSame(['2027-04-03' => 'Now labelled', '2027-04-04' => null], $bulk);
        $this->assertTrue($DB->record_exists('local_strathpenalty_calendar', ['id' => $manualid]));
        $this->assertTrue($DB->record_exists('local_strathpenalty_calendar', ['source' => 'feed:holidays']));

        // Unchanged input changes nothing.
        $this->assertSame([], calendar_manager::replace_bulk_rows(['2027-04-03' => 'Now labelled', '2027-04-04' => null]));

        // Every bulk row change is in the config log.
        $id = (int) $DB->get_field('local_strathpenalty_calendar', 'id', ['source' => 'bulk', 'calendardate' => '2027-04-04']);
        $this->assertTrue($this->config_logged('calendar:row:' . $id));
    }

    /**
     * Replacing feed rows touches only that feed and logs once per changing sync.
     *
     * @return void
     */
    public function test_replace_and_delete_feed_rows(): void {
        global $DB;
        calendar_manager::replace_feed_rows('other', ['2027-06-01' => null]);
        $changed = calendar_manager::replace_feed_rows('holidays', ['2027-05-03' => 'May Day', '2027-05-31' => 'Spring']);
        $this->assertSame(['2027-05-03', '2027-05-31'], $changed);
        $this->assertTrue($this->config_logged('calendar:feed:holidays'));
        $feedrow = $DB->get_record('local_strathpenalty_calendar', ['source' => 'feed:holidays', 'calendardate' => '2027-05-03']);
        $this->assertEquals(0, $feedrow->usermodified);

        $DB->delete_records('config_log');
        $revision = $this->revision();
        $unchanged = calendar_manager::replace_feed_rows('holidays', ['2027-05-03' => 'May Day', '2027-05-31' => 'Spring']);
        $this->assertSame([], $unchanged);
        $this->assertFalse($this->config_logged('calendar:feed:holidays'));
        $this->assertSame($revision, $this->revision());

        $this->assertSame(['2027-05-03', '2027-05-31'], calendar_manager::delete_feed_rows('holidays'));
        $this->assertFalse($DB->record_exists('local_strathpenalty_calendar', ['source' => 'feed:holidays']));
        $this->assertTrue($DB->record_exists('local_strathpenalty_calendar', ['source' => 'feed:other']));
    }

    /**
     * Feed names are validated.
     *
     * @return void
     */
    public function test_replace_feed_rows_invalid_name(): void {
        $this->expectException(\coding_exception::class);
        calendar_manager::replace_feed_rows('Bad Name', []);
    }

    /**
     * Upcoming closures are looked for in the site-wide calendar only.
     *
     * @return void
     */
    public function test_has_upcoming_closures(): void {
        $category = $this->getDataGenerator()->create_category();
        $categorycontext = \context_coursecat::instance($category->id);
        $this->assertFalse(calendar_manager::has_upcoming_closures(183));

        // A scoped closure does not count.
        calendar_manager::add_row($categorycontext, '2027-04-01', calendar_manager::KIND_CLOSURE, null);
        $this->assertFalse(calendar_manager::has_upcoming_closures(183));

        // A past site-wide closure does not count; a closure beyond the window does not count.
        calendar_manager::add_row(null, '2027-03-01', calendar_manager::KIND_CLOSURE, null);
        calendar_manager::add_row(null, '2027-12-25', calendar_manager::KIND_CLOSURE, null);
        $this->assertFalse(calendar_manager::has_upcoming_closures(183));

        // A site-wide closure cancelled by a site-wide exception does not count.
        calendar_manager::add_row(null, '2027-04-02', calendar_manager::KIND_CLOSURE, null);
        $exceptionid = calendar_manager::add_row(null, '2027-04-02', calendar_manager::KIND_EXCEPTION, null);
        $this->assertFalse(calendar_manager::has_upcoming_closures(183));

        calendar_manager::delete_row($exceptionid);
        $this->assertTrue(calendar_manager::has_upcoming_closures(183));
        $this->assertTrue(calendar_manager::has_upcoming_closures(31));
        $this->assertFalse(calendar_manager::has_upcoming_closures(30));

        // Today counts.
        calendar_manager::replace_bulk_rows(['2027-03-02' => null]);
        $this->assertTrue(calendar_manager::has_upcoming_closures(0));
    }

    /**
     * get_rows() returns site-wide rows plus those of the context and its ancestors, with names.
     *
     * @return void
     */
    public function test_get_rows(): void {
        $category = $this->getDataGenerator()->create_category(['name' => 'Science']);
        $course = $this->getDataGenerator()->create_course(['category' => $category->id, 'fullname' => 'Physics']);
        $othercourse = $this->getDataGenerator()->create_course(['category' => $category->id]);
        $categorycontext = \context_coursecat::instance($category->id);
        $coursecontext = \context_course::instance($course->id);

        $siteid = calendar_manager::add_row(null, '2027-04-03', calendar_manager::KIND_CLOSURE, null);
        $categoryid = calendar_manager::add_row($categorycontext, '2027-04-02', calendar_manager::KIND_CLOSURE, null);
        $courseid = calendar_manager::add_row($coursecontext, '2027-04-01', calendar_manager::KIND_EXCEPTION, null);
        calendar_manager::add_row(\context_course::instance($othercourse->id), '2027-04-01', calendar_manager::KIND_CLOSURE, null);
        $feed = $this->generator->create_calendar_row(['calendardate' => '2027-04-04', 'source' => 'feed:holidays']);

        $rows = calendar_manager::get_rows($coursecontext);
        $this->assertSame([$courseid, $categoryid, $siteid, (int) $feed->id], array_map(fn($row) => (int) $row->id, $rows));
        $this->assertStringContainsString('Physics', $rows[0]->contextname);
        $this->assertStringContainsString('Science', $rows[1]->contextname);
        $this->assertNull($rows[2]->contextname);
        $this->assertNull($rows[2]->feedname);
        $this->assertSame('holidays', $rows[3]->feedname);

        $siterows = calendar_manager::get_rows(\context_system::instance());
        $this->assertSame([$siteid, (int) $feed->id], array_map(fn($row) => (int) $row->id, $siterows));
        $this->assertSame([$siteid, (int) $feed->id], array_map(fn($row) => (int) $row->id, calendar_manager::get_rows()));
    }

    /**
     * Build two assignments in two categories with snapshots.
     *
     * Due Monday 1 March 2027 12:00, submitted Friday 5 March 2027 12:00 (London) unless stated.
     *
     * @return array Keyed objects: category, othercategory, course, othercourse, assign, otherassign, users.
     */
    private function create_affected_fixture(): array {
        global $DB;
        $generator = $this->getDataGenerator();
        $zone = new \DateTimeZone('Europe/London');
        $due = (new \DateTimeImmutable('2027-03-01 12:00', $zone))->getTimestamp();
        $submitted = (new \DateTimeImmutable('2027-03-05 12:00', $zone))->getTimestamp();

        $category = $generator->create_category();
        $othercategory = $generator->create_category();
        $course = $generator->create_course(['category' => $category->id, 'shortname' => 'C1']);
        $othercourse = $generator->create_course(['category' => $othercategory->id, 'shortname' => 'C2']);
        $assign = $generator->create_module('assign', ['course' => $course->id, 'name' => 'Essay']);
        $otherassign = $generator->create_module('assign', ['course' => $othercourse->id, 'name' => 'Report']);
        $offassign = $generator->create_module('assign', ['course' => $course->id, 'name' => 'No penalties']);
        $DB->set_field('assign', 'gradepenalty', 1, ['id' => $assign->id]);
        $DB->set_field('assign', 'gradepenalty', 1, ['id' => $otherassign->id]);
        $DB->set_field('assign', 'gradepenalty', 0, ['id' => $offassign->id]);

        $users = [];
        for ($i = 0; $i < 5; $i++) {
            $users[$i] = $generator->create_user();
        }
        $snapshot = function (int $assignid, int $userid, array $extra = []) use ($due, $submitted): void {
            static $submissionid = 1000;
            $this->generator->create_snapshot(array_merge([
                'assignid' => $assignid,
                'userid' => $userid,
                'submissionid' => $submissionid++,
                'attemptnumber' => 0,
                'duedate' => $due,
                'submissiontime' => $submitted,
                'bandpercentage' => 20,
            ], $extra));
        };
        // Two affected students on the first assignment.
        $snapshot($assign->id, $users[0]->id);
        $snapshot($assign->id, $users[1]->id);
        // No band: never affected.
        $snapshot($assign->id, $users[2]->id, ['bandpercentage' => 0]);
        // An older attempt had a band, the latest has none: not affected.
        $snapshot($assign->id, $users[3]->id, ['attemptnumber' => 0]);
        $snapshot($assign->id, $users[3]->id, ['attemptnumber' => 1, 'bandpercentage' => 0]);
        // Assignment without grade penalties.
        $snapshot($offassign->id, $users[0]->id);
        // The other course.
        $snapshot($otherassign->id, $users[4]->id);

        return [
            'category' => $category,
            'othercategory' => $othercategory,
            'course' => $course,
            'othercourse' => $othercourse,
            'assign' => $assign,
            'otherassign' => $otherassign,
        ];
    }

    /**
     * Which changed dates affect a snapshot due Monday 1 and submitted Friday 5 March 2027.
     *
     * @return array
     */
    public static function affected_dates_provider(): array {
        return [
            'between due and submission' => [['2027-03-03'], true],
            'the submission date' => [['2027-03-05'], true],
            'the due date' => [['2027-03-01'], false],
            'before the due date' => [['2027-02-26'], false],
            'after the submission' => [['2027-03-06'], false],
            'one of several' => [['2027-02-01', '2027-03-04', '2027-04-01'], true],
            'invalid values only' => [['2027-3-3', 'yesterday'], false],
        ];
    }

    /**
     * A change counts only when it lies after the due date and on or before the submission date.
     *
     * @param string[] $dates Changed dates.
     * @param bool $affected Whether the first assignment is affected.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('affected_dates_provider')]
    public function test_affected_assignments_dates(array $dates, bool $affected): void {
        $fixture = $this->create_affected_fixture();
        $results = calendar_manager::affected_assignments($dates, \context_coursecat::instance($fixture['category']->id));
        if (!$affected) {
            $this->assertSame([], $results);
            return;
        }
        $this->assertCount(1, $results);
        $result = $results[0];
        $this->assertSame((int) $fixture['assign']->id, $result->assignid);
        $this->assertSame((int) $fixture['assign']->cmid, $result->cmid);
        $this->assertSame((int) $fixture['course']->id, $result->courseid);
        $this->assertSame('C1', $result->courseshortname);
        $this->assertSame('Essay', $result->name);
        $this->assertSame((int) \context_module::instance($fixture['assign']->cmid)->id, $result->contextid);
        // Users 0 and 1 only: no band, the latest-attempt rule and the disabled assignment exclude the rest.
        $this->assertSame(2, $result->affected);
    }

    /**
     * Site-wide changes cover every assignment; scoped changes only those below the context.
     *
     * @return void
     */
    public function test_affected_assignments_scope(): void {
        $fixture = $this->create_affected_fixture();
        $dates = ['2027-03-03'];
        $assignid = (int) $fixture['assign']->id;
        $otherassignid = (int) $fixture['otherassign']->id;
        $ids = fn(array $results): array => array_map(fn($result) => $result->assignid, $results);

        $this->assertSame([$assignid, $otherassignid], $ids(calendar_manager::affected_assignments($dates, null)));
        $this->assertSame(
            [$assignid, $otherassignid],
            $ids(calendar_manager::affected_assignments($dates, \context_system::instance())),
        );
        $this->assertSame(
            [$assignid],
            $ids(calendar_manager::affected_assignments($dates, \context_course::instance($fixture['course']->id))),
        );
        $this->assertSame(
            [$otherassignid],
            $ids(calendar_manager::affected_assignments($dates, \context_coursecat::instance($fixture['othercategory']->id))),
        );
        $this->assertSame([], calendar_manager::affected_assignments([], null));
    }
}
