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
 * Tests for the gradepenalty_strathpenalty penalty calculator.
 *
 * @package    gradepenalty_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace gradepenalty_strathpenalty;

use gradepenalty_strathpenalty\event\penalty_calculation_failed;
use gradepenalty_strathpenalty\tests\penalty_testcase;
use local_strathpenalty\local\calendar\calendar_cache;
use local_strathpenalty\local\penalty\failure_notifier;
use local_strathpenalty\local\snapshot\snapshot_api;

/**
 * Tests for the penalty calculator, end to end through assignment grading.
 *
 * @package    gradepenalty_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(penalty_calculator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(penalty_calculation_failed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(failure_notifier::class)]
final class penalty_calculator_test extends penalty_testcase {
    /**
     * A late submission (10% band) has the deduction aggregated and a snapshot written.
     */
    public function test_aggregates_deduction_and_writes_snapshot(): void {
        $assign = $this->create_penalty_assign();
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->submit($assign, $student, self::london('2027-01-16 12:00'));

        $this->grade($assign, $student, 70);

        $this->assert_marks($assign, (int) $student->id, 70, 10);
        $snapshot = snapshot_api::get((int) $assign->get_instance()->id, (int) $student->id, 0);
        $this->assertNotNull($snapshot);
        $this->assertSame(self::due(), $snapshot->duedate);
        $this->assertSame(10, $snapshot->bandpercentage);
        $this->assertEqualsWithDelta(70.0, $snapshot->gradebefore, 0.00001);
        $this->assertEqualsWithDelta(10.0, $snapshot->deductedmark, 0.00001);
        $this->assertSame($this->clock->time(), $snapshot->timecalculated);
    }

    /**
     * An on-time submission gets no deduction but still a snapshot (decision I-15).
     */
    public function test_snapshot_written_for_zero_penalty(): void {
        $assign = $this->create_penalty_assign();
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->submit($assign, $student, self::london('2027-01-15 15:00'));

        $this->grade($assign, $student, 70);

        $this->assert_marks($assign, (int) $student->id, 70, 0);
        $snapshot = snapshot_api::get((int) $assign->get_instance()->id, (int) $student->id, 0);
        $this->assertNotNull($snapshot);
        $this->assertSame(0, $snapshot->bandpercentage);
        $this->assertEqualsWithDelta(0.0, $snapshot->deductedmark, 0.00001);
    }

    /**
     * A failing calculation never escapes: no penalty, the failure event, debugging and one throttled notification.
     */
    public function test_failure_never_throws(): void {
        global $DB;
        $assign = $this->create_penalty_assign();
        $assignid = (int) $assign->get_instance()->id;
        $first = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $second = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $third = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        foreach ([$first, $second, $third] as $student) {
            $this->submit($assign, $student, self::london('2027-01-16 12:00'));
        }

        // Break the engine: the calendar cache is not a cache, so the calculation throws.
        \core\di::set(calendar_cache::class, new \stdClass());
        $events = $this->redirectEvents();
        $messages = $this->redirectMessages();

        $this->grade($assign, $first, 70);
        $this->assertDebuggingCalled();

        $this->assert_marks($assign, (int) $first->id, 70, 0);
        $this->assertNull(snapshot_api::get($assignid, (int) $first->id, 0));
        $failures = array_values(array_filter(
            $events->get_events(),
            fn($event): bool => $event instanceof penalty_calculation_failed
        ));
        $this->assertCount(1, $failures);
        $event = $failures[0];
        $this->assertEquals($assign->get_context(), $event->get_context());
        $this->assertSame(0, (int) $event->userid);
        $this->assertSame((int) $first->id, (int) $event->relateduserid);
        $this->assertSame($assignid, $event->other['assignid']);
        $this->assertSame(0, $event->other['attemptnumber']);
        $this->assertSame('Error', $event->other['errorclass']);
        $this->assertNotEmpty($event->other['error']);
        $this->assertEquals(
            new \moodle_url('/mod/assign/view.php', ['id' => $assign->get_course_module()->id]),
            $event->get_url()
        );

        $sent = array_values(array_filter(
            $messages->get_messages(),
            fn($message): bool => $message->component === 'local_strathpenalty' && $message->eventtype === 'calculationfailed'
        ));
        $this->assertCount(1, $sent);
        $this->assertSame((int) $this->teacher->id, (int) $sent[0]->useridto);
        $messages->clear();

        // A second failure inside the 24-hour window is counted but not notified.
        $this->clock->bump(HOURSECS);
        $this->grade($assign, $second, 70);
        $this->assertDebuggingCalled();
        $this->assert_marks($assign, (int) $second->id, 70, 0);
        $this->assertCount(0, array_filter(
            $messages->get_messages(),
            fn($message): bool => $message->component === 'local_strathpenalty'
        ));
        $alert = $DB->get_record('local_strathpenalty_failalert', ['assignid' => $assignid], '*', MUST_EXIST);
        $this->assertSame(2, (int) $alert->affectedcount);

        // Once the window has passed, the next failure is notified again.
        $this->clock->bump(DAYSECS);
        $this->grade($assign, $third, 70);
        $this->assertDebuggingCalled();
        $this->assertCount(1, array_filter(
            $messages->get_messages(),
            fn($message): bool => $message->component === 'local_strathpenalty'
        ));
        $alert = $DB->get_record('local_strathpenalty_failalert', ['assignid' => $assignid], '*', MUST_EXIST);
        $this->assertSame(1, (int) $alert->affectedcount);
        $this->assertSame($this->clock->time(), (int) $alert->windowstart);
    }

    /**
     * A teammate whose snapshot used a different due date gets a team consistency task queued.
     */
    public function test_team_consistency_task_queued(): void {
        $assign = $this->create_penalty_assign(['teamsubmission' => 1, 'preventsubmissionnotingroup' => 0]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $membera = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $memberb = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $membera->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $memberb->id]);
        $this->submit($assign, $membera, self::london('2027-01-16 12:00'));
        $this->grade($assign, $membera, 70);
        $this->grade($assign, $memberb, 70);
        $this->assertEmpty(\core\task\manager::get_adhoc_tasks('\local_strathpenalty\task\team_consistency'));

        // Move member A's due date without any event, so member B's snapshot keeps the old team due date.
        $flags = $assign->get_user_flags((int) $membera->id, true);
        $flags->extensionduedate = self::london('2027-01-18 17:00');
        $assign->update_user_flags($flags);
        $this->grade($assign, $membera, 70);

        $tasks = \core\task\manager::get_adhoc_tasks('\local_strathpenalty\task\team_consistency');
        $this->assertCount(1, $tasks);
    }

    /**
     * A graded attempt that was never submitted gets no penalty (ticket 09 decision 1).
     *
     * Pins deviation L17 (no penalty unless the graded attempt was submitted).
     */
    public function test_not_submitted_graded_attempt(): void {
        $assign = $this->create_penalty_assign(['submissiondrafts' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->submit($assign, $student, self::london('2027-01-20 08:00'), false);

        $this->grade($assign, $student, 70);

        $this->assert_marks($assign, (int) $student->id, 70, 0);
        $this->assertNull(snapshot_api::get((int) $assign->get_instance()->id, (int) $student->id, 0));
    }

    /**
     * With marking workflow, the penalty is applied when the grade is released.
     */
    public function test_marking_workflow_release(): void {
        $assign = $this->create_penalty_assign(['markingworkflow' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->submit($assign, $student, self::london('2027-01-16 12:00'));

        $this->grade($assign, $student, 70, ['workflowstate' => ASSIGN_MARKING_WORKFLOW_STATE_INMARKING]);
        $grade = $this->gradebook_grade($assign, (int) $student->id);
        $this->assertTrue($grade === null || $grade->rawgrade === null);

        $this->grade($assign, $student, 70, ['workflowstate' => ASSIGN_MARKING_WORKFLOW_STATE_RELEASED]);
        $this->assert_marks($assign, (int) $student->id, 70, 10);
    }

    /**
     * With blind marking, the penalty is applied when identities are revealed.
     */
    public function test_blind_marking_reveal(): void {
        $assign = $this->create_penalty_assign(['blindmarking' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->submit($assign, $student, self::london('2027-01-16 12:00'));
        $this->grade($assign, $student, 70);

        $this->setAdminUser();
        $assign->reveal_identities();

        $this->assert_marks($assign, (int) $student->id, 70, 10);
    }

    /**
     * A reopened attempt graded without a new submission gets no penalty.
     */
    public function test_reopened_attempt_graded_without_submission(): void {
        $assign = $this->create_penalty_assign([
            'attemptreopenmethod' => ASSIGN_ATTEMPT_REOPEN_METHOD_MANUAL,
            'maxattempts' => -1,
        ]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->submit($assign, $student, self::london('2027-01-16 12:00'));
        $this->grade($assign, $student, 70);
        $this->assert_marks($assign, (int) $student->id, 70, 10);

        $this->setUser($this->teacher);
        // Core's process_add_attempt() checks the sesskey, as the grading page sends it.
        $_POST['sesskey'] = sesskey();
        $assign->testable_process_add_attempt((int) $student->id);
        $this->grade($assign, $student, 80, [], 1);

        $this->assert_marks($assign, (int) $student->id, 80, 0);
    }

    /**
     * A reopened attempt with a late resubmission is measured from its own submission time and gets its own snapshot.
     *
     * Due Friday 15 January 16:00; Saturday and Sunday are not working days, so 10% runs to Monday 18 January 16:00 and
     * 15% to Tuesday 19 January 16:00.
     *
     * Pins deviation D16 (core gradebook semantics: a reopened attempt is recalculated).
     */
    public function test_reopened_attempt_with_late_resubmission(): void {
        $assign = $this->create_penalty_assign([
            'attemptreopenmethod' => ASSIGN_ATTEMPT_REOPEN_METHOD_MANUAL,
            'maxattempts' => -1,
        ]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $userid = (int) $student->id;
        $assignid = (int) $assign->get_instance()->id;
        $this->submit($assign, $student, self::london('2027-01-16 12:00'));
        $this->grade($assign, $student, 70);
        $this->assert_marks($assign, $userid, 70, 10);

        $this->setUser($this->teacher);
        // Core's process_add_attempt() checks the sesskey, as the grading page sends it.
        $_POST['sesskey'] = sesskey();
        $assign->testable_process_add_attempt($userid);
        $this->submit($assign, $student, self::london('2027-01-19 12:00'));
        $this->grade($assign, $student, 80, [], 1);

        $this->assert_marks($assign, $userid, 80, 15);
        $first = snapshot_api::get($assignid, $userid, 0);
        $second = snapshot_api::get($assignid, $userid, 1);
        $this->assertSame(10, $first->bandpercentage);
        $this->assertSame(15, $second->bandpercentage);
        $this->assertSame(self::london('2027-01-19 12:00'), $second->submissiontime);
        $this->assertEqualsWithDelta(15.0, $second->deductedmark, 0.00001);
    }

    /**
     * A team graded late with "apply to all members" gives every member the same deduction and a snapshot.
     */
    public function test_team_graded_late_apply_to_all(): void {
        $assign = $this->create_penalty_assign(['teamsubmission' => 1, 'preventsubmissionnotingroup' => 0]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $members = [];
        foreach (['a', 'b', 'c'] as $unused) {
            $member = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
            $members[] = $member;
        }
        $this->submit($assign, $members[0], self::london('2027-01-16 12:00'));

        $this->setUser($this->teacher);
        $assign->save_grade((int) $members[0]->id, (object) ['grade' => 70, 'applytoall' => 1, 'attemptnumber' => 0]);

        $assignid = (int) $assign->get_instance()->id;
        foreach ($members as $member) {
            $this->assert_marks($assign, (int) $member->id, 70, 10);
            $snapshot = snapshot_api::get($assignid, (int) $member->id, 0);
            $this->assertNotNull($snapshot);
            $this->assertSame(10, $snapshot->bandpercentage);
        }
    }
}
