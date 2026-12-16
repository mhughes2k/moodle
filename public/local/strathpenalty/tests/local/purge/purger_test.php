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
 * Tests for the exceptional circumstances purge.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\local\purge;

use local_strathpenalty\event\exceptional_circumstances_purged;
use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\penalty\penalty_engine;

/**
 * Tests for the purger (DESIGN 9.1; ticket 13 decisions 3-4; I-12, I-13).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(purger::class)]
final class purger_test extends \advanced_testcase {
    /** @var int Due date: Wednesday 3 February 2027 16:00 Europe/London. */
    private int $due;

    /** @var int The frozen "now": Monday 1 March 2027 12:00 Europe/London. */
    private int $now;

    /**
     * London time, frozen clock, penalties enabled.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        \core_grades\penalty_manager::enable_module('assign');
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 1);
        working_day_calendar::reset_cache();
        $london = new \DateTimeZone('Europe/London');
        $this->due = (new \DateTimeImmutable('2027-02-03 16:00', $london))->getTimestamp();
        $this->now = (new \DateTimeImmutable('2027-03-01 12:00', $london))->getTimestamp();
        $this->mock_clock_with_frozen($this->now);
    }

    /**
     * Create an assignment in a course.
     *
     * @param \stdClass $course The course.
     * @param bool $team Whether it uses group submissions.
     * @return \stdClass The module instance (with cmid).
     */
    private function create_assignment(\stdClass $course, bool $team = false): \stdClass {
        return $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'duedate' => $this->due,
            'gradepenalty' => 1,
            'grade' => 100,
            'teamsubmission' => $team ? 1 : 0,
        ]);
    }

    /**
     * Insert a submission row.
     *
     * @param int $assignid Assignment id.
     * @param int $userid User (0 for team).
     * @param int $groupid Group (0 for individual).
     * @param int $timemodified Submission time.
     * @return \stdClass
     */
    private function submit(int $assignid, int $userid, int $groupid, int $timemodified): \stdClass {
        global $DB;
        $submission = (object) [
            'assignment' => $assignid,
            'userid' => $userid,
            'groupid' => $groupid,
            'attemptnumber' => 0,
            'status' => 'submitted',
            'latest' => 1,
            'timecreated' => $timemodified,
            'timemodified' => $timemodified,
        ];
        $submission->id = $DB->insert_record('assign_submission', $submission);
        return $submission;
    }

    /**
     * Create an individual exceptional circumstances record (a revoked staff grant) in an assignment.
     *
     * @param \stdClass $instance The assignment.
     * @param array $record Extra fields.
     * @return \stdClass The excircs row.
     */
    private function create_individual_record(\stdClass $instance, array $record = []): \stdClass {
        $student = $this->getDataGenerator()->create_and_enrol(get_course($instance->course), 'student');
        $submission = $this->submit((int) $instance->id, (int) $student->id, 0, $this->due + HOURSECS);
        return $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_excircs($record + [
            'submissionid' => $submission->id,
            'duedate' => $this->due,
        ]);
    }

    /**
     * Local midnight (Europe/London) of a timestamp.
     *
     * @param int $timestamp The timestamp.
     * @return int
     */
    private function midnight(int $timestamp): int {
        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone('Europe/London'))
            ->setTime(0, 0)->getTimestamp();
    }

    /**
     * A scope is required.
     *
     * @return void
     */
    public function test_scope_required(): void {
        $this->expectException(\coding_exception::class);
        new purger(['all' => false]);
    }

    /**
     * The dry run counts per course and changes nothing.
     *
     * @return void
     */
    public function test_dry_run_counts(): void {
        global $DB;
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $assign1 = $this->create_assignment($course1);
        $assign2 = $this->create_assignment($course2);
        $this->create_individual_record($assign1);
        $this->create_individual_record($assign1);
        $this->create_individual_record($assign2);
        // Already purged rows are not counted.
        $this->create_individual_record($assign2, ['timepurged' => $this->now - DAYSECS]);
        $before = $DB->get_records('local_strathpenalty_excircs', null, 'id');

        $sink = $this->redirectEvents();
        $purger = new purger(['all' => true]);
        $this->assertSame([(int) $course1->id => 2, (int) $course2->id => 1], $purger->count_by_course());
        $this->assertSame('all', $purger->describe_scope());
        $this->assertCount(0, $sink->get_events());
        $sink->close();
        $this->assertEquals($before, $DB->get_records('local_strathpenalty_excircs', null, 'id'));
    }

    /**
     * Execute minimises exactly the fields in DESIGN 9.1, fires one event per course and is idempotent.
     *
     * Pins deviation L18 (purge minimises rather than deletes).
     *
     * @return void
     */
    public function test_execute_minimises(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $category = $generator->get_plugin_generator('local_strathpenalty')->create_category();

        // Individual claim.
        $individual = $this->create_assignment($course);
        $created = $this->due + 2 * HOURSECS + 17;
        $claim = $this->create_individual_record($individual, [
            'categoryid' => $category->id,
            'timecreated' => $created,
            'timemodified' => $created + 5,
            'usermodified' => 0,
        ]);
        // Individual grant, then revoked.
        $grant = $this->create_individual_record($individual, [
            'source' => 'grant',
            'claimedby' => 0,
            'grantedby' => $teacher->id,
            'timegranted' => $created + 100,
            'revokedby' => $teacher->id,
            'timerevoked' => $created + 3 * DAYSECS,
            'timecreated' => $created + 100,
            'timemodified' => $created + 3 * DAYSECS,
            'usermodified' => $teacher->id,
        ]);
        // Team claim by one member.
        $team = $this->create_assignment($course, true);
        $member = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        $teamsubmission = $this->submit((int) $team->id, 0, (int) $group->id, $this->due + HOURSECS);
        $teamclaim = $generator->get_plugin_generator('local_strathpenalty')->create_excircs([
            'submissionid' => $teamsubmission->id,
            'duedate' => $this->due,
            'claimedby' => $member->id,
            'categoryid' => $category->id,
            'timecreated' => $created,
            'timemodified' => $created,
            'usermodified' => $member->id,
        ]);

        $sink = $this->redirectEvents();
        $purger = new purger(['courseid' => $course->id]);
        $this->assertSame([(int) $course->id => 3], $purger->execute());
        $events = $sink->get_events();
        $sink->close();

        // One event per course.
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertInstanceOf(exceptional_circumstances_purged::class, $event);
        $this->assertEquals(\context_course::instance($course->id), $event->get_context());
        $this->assertSame(3, $event->other['count']);
        $this->assertSame('course=' . $course->id, $event->other['scope']);

        $row = $DB->get_record('local_strathpenalty_excircs', ['id' => $claim->id]);
        $this->assertEquals($claim->assignid, $row->assignid);
        $this->assertEquals($claim->submissionid, $row->submissionid);
        $this->assertEquals($claim->userid, $row->userid);
        $this->assertEquals(0, $row->groupid);
        $this->assertEquals($this->due, $row->duedate);
        $this->assertEquals($category->id, $row->categoryid);
        $this->assertSame('claim', $row->source);
        // Individual rows keep claimedby (it equals userid).
        $this->assertEquals($claim->userid, $row->claimedby);
        $this->assertEquals(0, $row->grantedby);
        $this->assertNull($row->timegranted);
        $this->assertNull($row->revokedby);
        $this->assertNull($row->timerevoked);
        $this->assertEquals($this->midnight($created), $row->timecreated);
        $this->assertEquals($this->midnight($created + 5), $row->timemodified);
        $this->assertEquals(0, $row->usermodified);
        $this->assertEquals($this->now, $row->timepurged);

        $row = $DB->get_record('local_strathpenalty_excircs', ['id' => $grant->id]);
        $this->assertSame('grant', $row->source);
        $this->assertEquals(0, $row->grantedby);
        $this->assertEquals(0, $row->revokedby);
        $this->assertEquals($this->midnight($created + 100), $row->timegranted);
        // Still revoked: revoked means timerevoked is set.
        $this->assertEquals($this->midnight($created + 3 * DAYSECS), $row->timerevoked);
        $this->assertEquals($this->midnight($created + 100), $row->timecreated);
        $this->assertEquals(0, $row->usermodified);

        $row = $DB->get_record('local_strathpenalty_excircs', ['id' => $teamclaim->id]);
        $this->assertEquals(0, $row->userid);
        $this->assertEquals($group->id, $row->groupid);
        // Team rows lose which member claimed.
        $this->assertEquals(0, $row->claimedby);
        $this->assertEquals(0, $row->usermodified);
        $this->assertEquals($category->id, $row->categoryid);

        // Idempotent: a rerun finds nothing and changes nothing.
        $after = $DB->get_records('local_strathpenalty_excircs', null, 'id');
        $this->mock_clock_with_frozen($this->now + DAYSECS);
        $sink = $this->redirectEvents();
        $rerun = new purger(['courseid' => $course->id]);
        $this->assertSame([], $rerun->count_by_course());
        $this->assertSame([], $rerun->execute());
        $this->assertCount(0, $sink->get_events());
        $sink->close();
        $this->assertEquals($after, $DB->get_records('local_strathpenalty_excircs', null, 'id'));
    }

    /**
     * Each event covers one course when several are purged.
     *
     * @return void
     */
    public function test_one_event_per_course(): void {
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $this->create_individual_record($this->create_assignment($course1));
        $this->create_individual_record($this->create_assignment($course2));
        $this->create_individual_record($this->create_assignment($course2));

        $sink = $this->redirectEvents();
        $result = (new purger(['all' => true]))->execute();
        $events = $sink->get_events();
        $sink->close();

        $this->assertSame([(int) $course1->id => 1, (int) $course2->id => 2], $result);
        $this->assertCount(2, $events);
        $counts = [];
        foreach ($events as $event) {
            $this->assertInstanceOf(exceptional_circumstances_purged::class, $event);
            $counts[(int) $event->courseid] = $event->other['count'];
        }
        $this->assertSame([(int) $course1->id => 1, (int) $course2->id => 2], $counts);
    }

    /**
     * Data provider for the scopes. Each case names which of the four fixture records are in scope.
     *
     * @return array
     */
    public static function scope_provider(): array {
        return [
            'course' => [['courseid' => 'course1'], ['a1', 'a2']],
            'cmid' => [['cmid' => 'a1'], ['a1']],
            'module context' => [['contextid' => 'a2context'], ['a2']],
            'course context' => [['contextid' => 'course2context'], ['b1']],
            'category context with subcategories' => [['contextid' => 'parentcontext'], ['a1', 'a2', 'b1']],
            'category with subcategories' => [['categoryid' => 'parent'], ['a1', 'a2', 'b1']],
            'subcategory only' => [['categoryid' => 'child'], ['b1']],
            'system context' => [['contextid' => 'systemcontext'], ['a1', 'a2', 'b1', 'c1']],
            'ended before' => [['endedbefore' => 'cutoff'], ['a1', 'a2']],
            'created before' => [['createdbefore' => 'cutoff'], ['a1', 'b1']],
            'scopes combine with AND' => [['categoryid' => 'parent', 'createdbefore' => 'cutoff'], ['a1', 'b1']],
            'all' => [['all' => true], ['a1', 'a2', 'b1', 'c1']],
        ];
    }

    /**
     * Each scope selects the expected rows.
     *
     * @param array $options Scope options with symbolic values.
     * @param string[] $expected The fixture records expected in scope.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('scope_provider')]
    public function test_scopes(array $options, array $expected): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $parent = $generator->create_category();
        $child = $generator->create_category(['parent' => $parent->id]);
        $other = $generator->create_category();
        $cutoff = $this->due + 10 * DAYSECS;
        // Course 1 ended before the cut-off, course 2 has no end date, course 3 ends after it.
        $course1 = $generator->create_course(['category' => $parent->id, 'startdate' => $this->due - 90 * DAYSECS,
            'enddate' => $cutoff - DAYSECS]);
        $course2 = $generator->create_course(['category' => $child->id, 'startdate' => $this->due - 90 * DAYSECS,
            'enddate' => 0]);
        $course3 = $generator->create_course(['category' => $other->id, 'startdate' => $this->due - 90 * DAYSECS,
            'enddate' => $cutoff + DAYSECS]);
        $assign1 = $this->create_assignment($course1);
        $assign2 = $this->create_assignment($course1);
        $assign3 = $this->create_assignment($course2);
        $assign4 = $this->create_assignment($course3);
        $records = [
            'a1' => $this->create_individual_record($assign1, ['timecreated' => $cutoff - HOURSECS]),
            'a2' => $this->create_individual_record($assign2, ['timecreated' => $cutoff]),
            'b1' => $this->create_individual_record($assign3, ['timecreated' => $cutoff - DAYSECS]),
            'c1' => $this->create_individual_record($assign4, ['timecreated' => $cutoff + DAYSECS]),
        ];
        $symbols = [
            'course1' => $course1->id,
            'a1' => $assign1->cmid,
            'a2context' => \context_module::instance($assign2->cmid)->id,
            'course2context' => \context_course::instance($course2->id)->id,
            'parentcontext' => \context_coursecat::instance($parent->id)->id,
            'parent' => $parent->id,
            'child' => $child->id,
            'systemcontext' => \context_system::instance()->id,
            'cutoff' => $cutoff,
        ];
        foreach ($options as $key => $value) {
            if (is_string($value)) {
                $options[$key] = (int) $symbols[$value];
            }
        }

        $purger = new purger($options);
        $expectedcount = count($expected);
        $this->assertSame($expectedcount, array_sum($purger->count_by_course()));
        $this->assertSame($expectedcount, array_sum($purger->execute()));
        foreach ($records as $name => $record) {
            $timepurged = $DB->get_field('local_strathpenalty_excircs', 'timepurged', ['id' => $record->id]);
            if (in_array($name, $expected, true)) {
                $this->assertEquals($this->now, $timepurged, "{$name} should be purged");
            } else {
                $this->assertNull($timepurged, "{$name} should not be purged");
            }
        }
    }

    /**
     * The scope description names every option.
     *
     * @return void
     */
    public function test_describe_scope(): void {
        $cutoff = (new \DateTimeImmutable('2027-09-01', new \DateTimeZone('Europe/London')))->getTimestamp();
        $purger = new purger(['courseid' => 4, 'cmid' => 9, 'endedbefore' => $cutoff, 'createdbefore' => $cutoff]);
        $this->assertSame('course=4 cmid=9 ended-before=2027-09-01 created-before=2027-09-01', $purger->describe_scope());
    }

    /**
     * A recalculation after the purge gives the same penalty (the record stays active with the same effect).
     *
     * Pins deviation L18 (purge keeps grades recalculable).
     *
     * @return void
     */
    public function test_recalculation_after_purge_gives_same_penalty(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $instance = $this->create_assignment($course);
        // Submitted two hours late, inside the four-hour exceptional circumstances window.
        $submission = $this->submit((int) $instance->id, (int) $student->id, 0, $this->due + 2 * HOURSECS);
        $DB->insert_record('assign_grades', (object) [
            'assignment' => $instance->id,
            'userid' => $student->id,
            'attemptnumber' => 0,
            'grade' => 60,
            'grader' => 2,
            'timecreated' => $this->due + DAYSECS,
            'timemodified' => $this->due + DAYSECS,
        ]);
        $excircs = $generator->get_plugin_generator('local_strathpenalty')->create_excircs([
            'submissionid' => $submission->id,
            'duedate' => $this->due,
            'categoryid' => $generator->get_plugin_generator('local_strathpenalty')->create_category()->id,
        ]);
        $gradeitem = \grade_item::fetch([
            'courseid' => $course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $instance->id,
            'itemnumber' => 0,
        ]);

        $before = penalty_engine::calculate($this->container($gradeitem, (int) $student->id, 60.0));
        (new purger(['cmid' => $instance->cmid]))->execute();
        $after = penalty_engine::calculate($this->container($gradeitem, (int) $student->id, 60.0));

        $this->assertTrue($before->is_calculated());
        $this->assertTrue($after->is_calculated());
        $this->assertSame((int) $excircs->id, $before->excircs?->id);
        $this->assertSame((int) $excircs->id, $after->excircs?->id);
        $this->assertNotNull($after->excircs->timepurged);
        $this->assertSame($before->bandpercentage, $after->bandpercentage);
        $this->assertSame($before->deduction, $after->deduction);
        $this->assertSame($before->effectivepercentage, $after->effectivepercentage);
    }

    /**
     * A penalty container as core builds it.
     *
     * @param \grade_item $gradeitem The grade item.
     * @param int $userid The user.
     * @param float $raw The raw grade.
     * @return \core_grades\penalty_container
     */
    private function container(\grade_item $gradeitem, int $userid, float $raw): \core_grades\penalty_container {
        $gradegrade = new \grade_grade([
            'itemid' => $gradeitem->id,
            'userid' => $userid,
            'rawgrade' => $raw,
            'finalgrade' => $raw,
        ], false);
        return new \core_grades\penalty_container($gradeitem, $gradegrade, $this->due + 2 * HOURSECS, $this->due);
    }
}
