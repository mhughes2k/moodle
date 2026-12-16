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
 * Ticket 22: penalties follow post-grading changes (section 12.1).
 *
 * @package    gradepenalty_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace gradepenalty_strathpenalty;

use gradepenalty_strathpenalty\tests\penalty_testcase;
use local_strathpenalty\local\snapshot\snapshot_api;
use mod_assign\override_manager;

/**
 * Ticket 22 scenarios 1-5: the late penalty is recalculated (or deliberately not) after grading.
 *
 * Every scenario starts from a student who submitted on Saturday 16 January 2027 12:00 (10% band) to an assignment due
 * Friday 15 January 2027 16:00 and was graded 70 (10 marks deducted, final 60). This file runs first in the serial test
 * phase; any failure halts integration (section 12).
 *
 * @package    gradepenalty_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(penalty_calculator::class)]
final class post_grading_recalculation_test extends penalty_testcase {
    /**
     * The common starting point: a late submission graded 70 with 10 marks deducted.
     *
     * @param array $params Extra assignment settings.
     * @return array{0: \mod_assign_testable_assign, 1: \stdClass} The assignment and the student.
     */
    private function graded_late_submission(array $params = []): array {
        $assign = $this->create_penalty_assign($params);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->submit($assign, $student, self::london('2027-01-16 12:00'));
        $this->grade($assign, $student, 70);
        $this->assert_marks($assign, (int) $student->id, 70, 10);
        return [$assign, $student];
    }

    /**
     * Assert the marks, then push the grade again and assert nothing changes (idempotent).
     *
     * @param \assign $assign The assignment.
     * @param int $userid The student.
     * @param float $raw Expected raw grade.
     * @param float $deducted Expected marks deducted.
     * @return void
     */
    private function assert_marks_stable(\assign $assign, int $userid, float $raw, float $deducted): void {
        $this->assert_marks($assign, $userid, $raw, $deducted);
        $this->push_again($assign, $userid);
        $this->assert_marks($assign, $userid, $raw, $deducted);
    }

    /**
     * Update the assignment as the settings form would.
     *
     * @param \mod_assign_testable_assign $assign The assignment.
     * @param array $fields Fields to change.
     * @return void
     */
    private function update_assignment(\mod_assign_testable_assign $assign, array $fields): void {
        $this->setAdminUser();
        $instance = clone $assign->get_instance();
        $instance->instance = $instance->id;
        $instance->advancedgradingmethod_submissions = '';
        $instance->assignsubmission_onlinetext_enabled = 1;
        foreach ($fields as $key => $value) {
            $instance->$key = $value;
        }
        $assign->update_instance($instance);
        $this->setUser($this->teacher);
    }

    /**
     * Scenario 1: the due date is corrected after grading with "Recalculate penalty" set to yes.
     */
    public function test_scenario1_due_date_corrected(): void {
        [$assign, $student] = $this->graded_late_submission();

        $this->update_assignment($assign, [
            'duedate' => self::london('2027-01-18 16:00'),
            'recalculatepenalty' => 'yes',
        ]);

        $this->assert_marks_stable($assign, (int) $student->id, 70, 0);
    }

    /**
     * Scenario 2: a user override is created, edited and deleted after grading.
     *
     * Pins deviation D15 (a user override recalculates only the affected student).
     */
    public function test_scenario2_user_override(): void {
        [$assign, $student] = $this->graded_late_submission();
        $manager = new override_manager($assign->get_instance(), $assign->get_context());

        [$overrideid] = $manager->save_overrides([[
            'assignid' => $assign->get_instance()->id,
            'userid' => $student->id,
            'duedate' => self::london('2027-01-18 16:00'),
        ]], true);
        $this->assert_marks_stable($assign, (int) $student->id, 70, 0);

        $manager->save_overrides([[
            'id' => $overrideid,
            'assignid' => $assign->get_instance()->id,
            'userid' => $student->id,
            'duedate' => self::london('2027-01-15 16:00'),
        ]], true);
        $this->assert_marks_stable($assign, (int) $student->id, 70, 10);

        $manager->delete_overrides_by_id([$overrideid], true, true);
        $this->assert_marks_stable($assign, (int) $student->id, 70, 10);
    }

    /**
     * Scenario 2: a group override on an individual assignment recalculates exactly the group's members (D14) and
     * creates no grades or snapshots for members who did not submit (D15).
     *
     * Pins deviation D14 (a group override recalculates exactly its members).
     */
    public function test_scenario2_group_override(): void {
        [$assign, $student] = $this->graded_late_submission();
        $assignid = (int) $assign->get_instance()->id;

        // A second graded late student outside the group.
        $outsider = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->submit($assign, $outsider, self::london('2027-01-16 12:00'));
        $this->grade($assign, $outsider, 70);
        $this->assert_marks($assign, (int) $outsider->id, 70, 10);

        // A group of two: the graded student and a student who never submitted.
        $nonsubmitter = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $nonsubmitter->id]);

        $manager = new override_manager($assign->get_instance(), $assign->get_context());
        $manager->save_overrides([[
            'assignid' => $assignid,
            'groupid' => $group->id,
            'duedate' => self::london('2027-01-18 16:00'),
        ]], true);

        $this->assert_marks_stable($assign, (int) $student->id, 70, 0);
        $this->assert_marks($assign, (int) $outsider->id, 70, 10);
        $this->assertNull($this->gradebook_grade($assign, (int) $nonsubmitter->id));
        $this->assertNull(snapshot_api::get($assignid, (int) $nonsubmitter->id, 0));
    }

    /**
     * Scenario 3: an extension granted after grading removes the penalty (observer top-up).
     */
    public function test_scenario3_extension(): void {
        [$assign, $student] = $this->graded_late_submission();

        $assign->save_user_extension((int) $student->id, self::london('2027-01-18 17:00'));

        $this->assert_marks_stable($assign, (int) $student->id, 70, 0);
    }

    /**
     * Scenario 3, team variant: an extension for one member recalculates every member.
     */
    public function test_scenario3_extension_team(): void {
        $assign = $this->create_penalty_assign(['teamsubmission' => 1, 'preventsubmissionnotingroup' => 0]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $membera = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $memberb = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $membera->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $memberb->id]);

        $this->submit($assign, $membera, self::london('2027-01-16 12:00'));
        $this->grade($assign, $membera, 70);
        $this->grade($assign, $memberb, 70);
        $this->assert_marks($assign, (int) $membera->id, 70, 10);
        $this->assert_marks($assign, (int) $memberb->id, 70, 10);

        $assign->save_user_extension((int) $membera->id, self::london('2027-01-18 17:00'));

        $this->assert_marks_stable($assign, (int) $membera->id, 70, 0);
        $this->assert_marks_stable($assign, (int) $memberb->id, 70, 0);
    }

    /**
     * Scenario 4: a regrade recalculates the penalty from the new mark.
     *
     * Pins deviation D16 (core gradebook semantics: a regrade recalculates).
     */
    public function test_scenario4_regrade(): void {
        [$assign, $student] = $this->graded_late_submission();

        $this->grade($assign, $student, 80);

        $this->assert_marks_stable($assign, (int) $student->id, 80, 10);
        $snapshot = snapshot_api::get((int) $assign->get_instance()->id, (int) $student->id, 0);
        $this->assertNotNull($snapshot);
        $this->assertEqualsWithDelta(80.0, $snapshot->gradebefore, 0.00001);
        $this->assertEqualsWithDelta(10.0, $snapshot->deductedmark, 0.00001);
    }

    /**
     * Scenario 5: a due date change with "Recalculate penalty" set to no leaves the penalty alone (ticket 05 decision 2).
     *
     * Pins deviation L4 ("recalculate: no" keeps the old penalty).
     */
    public function test_scenario5_due_date_change_without_recalculation(): void {
        [$assign, $student] = $this->graded_late_submission();

        $this->update_assignment($assign, [
            'duedate' => self::london('2027-01-18 16:00'),
            'recalculatepenalty' => 'no',
        ]);

        $this->assert_marks($assign, (int) $student->id, 70, 10);
    }

    /**
     * A teacher's gradebook override wins: no penalty while overridden, and removing the override restores it.
     *
     * Pins deviation D16 (core gradebook semantics: a teacher override wins).
     * Pins deviation L21 (strathlate overrides stay as final marks: core skips overridden grades).
     */
    public function test_teacher_override_wins(): void {
        [$assign, $student] = $this->graded_late_submission();
        $userid = (int) $student->id;
        $gradeitem = $this->grade_item($assign);

        // The teacher overrides the final grade in the gradebook.
        $gradeitem->update_final_grade($userid, 65, 'gradebook');
        $grade = $this->gradebook_grade($assign, $userid);
        $this->assertNotEmpty($grade->overridden);
        $this->assertEqualsWithDelta(65.0, (float) $grade->finalgrade, 0.00001);

        // Pushing the grade again (a recalculation) leaves the override alone.
        $this->push_again($assign, $userid);
        $grade = $this->gradebook_grade($assign, $userid);
        $this->assertEqualsWithDelta(65.0, (float) $grade->finalgrade, 0.00001);
        $this->assertEqualsWithDelta(70.0, (float) $grade->rawgrade, 0.00001);
        // Core leaves the earlier deductedmark on the row but does not apply it; the feedback plugin shows nothing for an
        // overridden grade. Pinned so a core change is noticed.
        $this->assertEqualsWithDelta(10.0, (float) $grade->deductedmark, 0.00001);

        // Removing the override and pushing again brings the penalty back.
        $gradegrade = \grade_grade::fetch(['itemid' => $gradeitem->id, 'userid' => $userid]);
        $gradegrade->set_overridden(false);
        $this->push_again($assign, $userid);
        $this->assert_marks_stable($assign, $userid, 70, 10);
    }
}
