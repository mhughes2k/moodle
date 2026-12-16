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
 * Tests for the local_strathpenalty events.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\event;

use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\excircs\excircs_record;

/**
 * Tests for the local_strathpenalty events (DESIGN 6.1, amendment A3).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(exceptional_circumstance_claimed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(exceptional_circumstance_granted::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(exceptional_circumstance_revoked::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(exceptional_circumstances_purged::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(calendar_feed_sync_failed::class)]
final class events_test extends \advanced_testcase {
    /**
     * Reset the calendar cache.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        working_day_calendar::reset_cache();
    }

    /**
     * Create an assignment with one submission and an exceptional circumstances record.
     *
     * @param bool $team Whether the submission is a group submission.
     * @param array $record Extra excircs fields.
     * @return array [excircs_record $record, \context_module $context, \stdClass $student, \stdClass $submission]
     */
    private function create_record(bool $team, array $record = []): array {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
        $instance = $generator->create_module('assign', [
            'course' => $course->id,
            'duedate' => 1760000400,
            'teamsubmission' => $team ? 1 : 0,
            'gradepenalty' => 1,
        ]);
        $submission = (object) [
            'assignment' => $instance->id,
            'userid' => $team ? 0 : $student->id,
            'groupid' => $team ? $group->id : 0,
            'attemptnumber' => 2,
            'latest' => 1,
            'status' => 'submitted',
            'timecreated' => 1760001000,
            'timemodified' => 1760001000,
        ];
        $submission->id = $DB->insert_record('assign_submission', $submission);
        $row = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_excircs($record + [
            'submissionid' => $submission->id,
            'duedate' => 1760000400,
            'claimedby' => ($record['source'] ?? 'claim') === 'claim' ? $student->id : 0,
        ]);
        $context = \context_module::instance($instance->cmid);
        return [excircs_record::from_record($row), $context, $student, $submission];
    }

    /**
     * Data provider for the exceptional circumstances events.
     *
     * @return array
     */
    public static function excircs_event_provider(): array {
        return [
            'claimed individual' => [exceptional_circumstance_claimed::class, false, 'c', \core\event\base::LEVEL_PARTICIPATING],
            'claimed team' => [exceptional_circumstance_claimed::class, true, 'c', \core\event\base::LEVEL_PARTICIPATING],
            'granted individual' => [exceptional_circumstance_granted::class, false, 'c', \core\event\base::LEVEL_TEACHING],
            'granted team' => [exceptional_circumstance_granted::class, true, 'c', \core\event\base::LEVEL_TEACHING],
            'revoked individual' => [exceptional_circumstance_revoked::class, false, 'u', \core\event\base::LEVEL_TEACHING],
            'revoked team' => [exceptional_circumstance_revoked::class, true, 'u', \core\event\base::LEVEL_TEACHING],
        ];
    }

    /**
     * The exceptional circumstances events carry the record data and the right user ids.
     *
     * @param string $classname Event class.
     * @param bool $team Whether the submission is a group submission.
     * @param string $crud Expected crud.
     * @param int $edulevel Expected edulevel.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('excircs_event_provider')]
    public function test_excircs_events(string $classname, bool $team, string $crud, int $edulevel): void {
        $teacher = $this->getDataGenerator()->create_user();
        $category = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_category();
        $extra = ['categoryid' => $category->id];
        if ($classname !== exceptional_circumstance_claimed::class) {
            $extra += ['source' => 'grant', 'grantedby' => $teacher->id, 'timegranted' => 1760002000];
        }
        if ($classname === exceptional_circumstance_revoked::class) {
            $extra += ['revokedby' => $teacher->id, 'timerevoked' => 1760003000];
        }
        [$record, $context, $student, $submission] = $this->create_record($team, $extra);

        $sink = $this->redirectEvents();
        $classname::create_from_record($record, $context)->trigger();
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertInstanceOf($classname, $event);
        $this->assertEquals($context, $event->get_context());
        $this->assertSame($crud, $event->crud);
        $this->assertSame($edulevel, $event->edulevel);
        $this->assertSame('local_strathpenalty_excircs', $event->objecttable);
        $this->assertEquals($record->id, $event->objectid);

        $expecteduser = $classname === exceptional_circumstance_claimed::class ? $student->id : $teacher->id;
        $this->assertEquals($expecteduser, $event->userid);
        if (!$team) {
            $this->assertEquals($student->id, $event->relateduserid);
        } else if ($classname === exceptional_circumstance_claimed::class) {
            // A team claim relates to the claimant.
            $this->assertEquals($student->id, $event->relateduserid);
        } else {
            // Staff actions on a team record relate to nobody.
            $this->assertEmpty($event->relateduserid);
        }

        $this->assertEquals($record->assignid, $event->other['assignid']);
        $this->assertEquals($submission->id, $event->other['submissionid']);
        $this->assertEquals($record->groupid, $event->other['groupid']);
        $this->assertEquals(1760000400, $event->other['duedate']);
        $this->assertEquals($category->id, $event->other['categoryid']);
        $this->assertEquals(2, $event->other['attemptnumber']);
        $this->assertSame($record->source, $event->other['source']);

        $this->assertSame(
            get_string('event_' . (new \ReflectionClass($classname))->getShortName(), 'local_strathpenalty'),
            $classname::get_name()
        );
        $this->assertStringContainsString("'{$record->id}'", $event->get_description());
        $this->assertEquals(new \moodle_url('/mod/assign/view.php', ['id' => $context->instanceid]), $event->get_url());
        $this->assertSame(
            ['db' => 'local_strathpenalty_excircs', 'restore' => \core\event\base::NOT_MAPPED],
            $classname::get_objectid_mapping()
        );
        $this->assertFalse($classname::get_other_mapping());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * A grant without a category is valid (categoryid null).
     *
     * @return void
     */
    public function test_null_categoryid_accepted(): void {
        $teacher = $this->getDataGenerator()->create_user();
        [$record, $context] = $this->create_record(false, ['source' => 'grant', 'grantedby' => $teacher->id]);
        $this->assertNull($record->categoryid);
        $event = exceptional_circumstance_granted::create_from_record($record, $context);
        $event->trigger();
        $this->assertArrayHasKey('categoryid', $event->other);
        $this->assertNull($event->other['categoryid']);
    }

    /**
     * Data provider for missing keys in the exceptional circumstances events.
     *
     * @return array
     */
    public static function missing_key_provider(): array {
        $classes = [
            exceptional_circumstance_claimed::class,
            exceptional_circumstance_granted::class,
            exceptional_circumstance_revoked::class,
        ];
        $cases = [];
        foreach ($classes as $classname) {
            foreach (['assignid', 'submissionid', 'groupid', 'duedate', 'attemptnumber', 'source', 'categoryid'] as $key) {
                $short = (new \ReflectionClass($classname))->getShortName();
                $cases["{$short} without {$key}"] = [$classname, $key];
            }
        }
        return $cases;
    }

    /**
     * Each required key of the exceptional circumstances events is validated.
     *
     * @param string $classname Event class.
     * @param string $key The key left out.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('missing_key_provider')]
    public function test_excircs_event_missing_key_throws(string $classname, string $key): void {
        [$record, $context, $student] = $this->create_record(false);
        $other = [
            'assignid' => $record->assignid,
            'submissionid' => $record->submissionid,
            'groupid' => 0,
            'duedate' => $record->duedate,
            'categoryid' => null,
            'attemptnumber' => 0,
            'source' => 'claim',
        ];
        unset($other[$key]);
        $this->expectException(\coding_exception::class);
        $classname::create([
            'context' => $context,
            'objectid' => $record->id,
            'userid' => $student->id,
            'relateduserid' => $student->id,
            'other' => $other,
        ]);
    }

    /**
     * The exceptional circumstances events require a module context.
     *
     * @return void
     */
    public function test_excircs_event_requires_module_context(): void {
        [$record, $context, $student] = $this->create_record(false);
        $this->expectException(\coding_exception::class);
        exceptional_circumstance_claimed::create([
            'context' => \context_course::instance($context->get_course_context()->instanceid),
            'objectid' => $record->id,
            'userid' => $student->id,
            'other' => [
                'assignid' => $record->assignid,
                'submissionid' => $record->submissionid,
                'groupid' => 0,
                'duedate' => $record->duedate,
                'categoryid' => null,
                'attemptnumber' => 0,
                'source' => 'claim',
            ],
        ]);
    }

    /**
     * The purge event is created per course by the CLI user 0.
     *
     * @return void
     */
    public function test_exceptional_circumstances_purged(): void {
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);

        $sink = $this->redirectEvents();
        exceptional_circumstances_purged::create_for_course($context, 7, 'course=' . $course->id)->trigger();
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertInstanceOf(exceptional_circumstances_purged::class, $event);
        $this->assertEquals($context, $event->get_context());
        $this->assertEquals(0, $event->userid);
        $this->assertSame('u', $event->crud);
        $this->assertSame(\core\event\base::LEVEL_OTHER, $event->edulevel);
        $this->assertSame(7, $event->other['count']);
        $this->assertSame('course=' . $course->id, $event->other['scope']);
        $this->assertSame(
            get_string('event_exceptional_circumstances_purged', 'local_strathpenalty'),
            exceptional_circumstances_purged::get_name()
        );
        $this->assertStringContainsString("'{$course->id}'", $event->get_description());
        $this->assertEquals(new \moodle_url('/course/view.php', ['id' => $course->id]), $event->get_url());
        $this->assertFalse(exceptional_circumstances_purged::get_other_mapping());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Data provider for missing keys in the purge event.
     *
     * @return array
     */
    public static function purged_missing_key_provider(): array {
        return [
            'without count' => ['count'],
            'without scope' => ['scope'],
        ];
    }

    /**
     * The purge event validates its keys.
     *
     * @param string $key The key left out.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('purged_missing_key_provider')]
    public function test_exceptional_circumstances_purged_missing_key_throws(string $key): void {
        $course = $this->getDataGenerator()->create_course();
        $other = ['count' => 1, 'scope' => 'all'];
        unset($other[$key]);
        $this->expectException(\coding_exception::class);
        exceptional_circumstances_purged::create([
            'context' => \context_course::instance($course->id),
            'userid' => 0,
            'other' => $other,
        ]);
    }

    /**
     * The feed failure event is a system event with a truncated error.
     *
     * @return void
     */
    public function test_calendar_feed_sync_failed(): void {
        $sink = $this->redirectEvents();
        calendar_feed_sync_failed::create_for_feed('holidays', str_repeat('x', 1200))->trigger();
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertInstanceOf(calendar_feed_sync_failed::class, $event);
        $this->assertEquals(\context_system::instance(), $event->get_context());
        $this->assertEquals(0, $event->userid);
        $this->assertSame('r', $event->crud);
        $this->assertSame(\core\event\base::LEVEL_OTHER, $event->edulevel);
        $this->assertSame('holidays', $event->other['feedname']);
        $this->assertSame(1000, \core_text::strlen($event->other['error']));
        $this->assertSame(
            get_string('event_calendar_feed_sync_failed', 'local_strathpenalty'),
            calendar_feed_sync_failed::get_name()
        );
        $this->assertStringContainsString('holidays', $event->get_description());
        $this->assertEquals(new \moodle_url('/local/strathpenalty/calendar.php'), $event->get_url());
        $this->assertFalse(calendar_feed_sync_failed::get_other_mapping());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * The feed failure event validates its keys.
     *
     * @return void
     */
    public function test_calendar_feed_sync_failed_missing_key_throws(): void {
        $this->expectException(\coding_exception::class);
        calendar_feed_sync_failed::create([
            'context' => \context_system::instance(),
            'userid' => 0,
            'other' => ['feedname' => 'holidays'],
        ]);
    }
}
