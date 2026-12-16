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
 * Tests for the event observers.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty;

use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\excircs\excircs_api;
use local_strathpenalty\local\recalc\recalculation;

/**
 * Tests for the event observers (DESIGN 6.2).
 *
 * Recalculation is detected by writing assign_grades rows directly (not pushed to the gradebook) and checking that the
 * observer pushed them.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
final class observer_test extends \advanced_testcase {
    /** @var int Due date used by the tests (Thursday 9 October 2025, 10:00 Europe/London). */
    private const DUE = 1760000400;

    /**
     * Enable penalties and reset the calendar cache.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        \core_grades\penalty_manager::enable_module('assign');
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 1);
        working_day_calendar::reset_cache();
    }

    /**
     * Create an assignment with penalties on.
     *
     * @param \stdClass $course The course.
     * @param array $settings Extra settings.
     * @return \stdClass The assign instance record (with cmid).
     */
    private function create_assignment(\stdClass $course, array $settings = []): \stdClass {
        return $this->getDataGenerator()->create_module('assign', array_merge([
            'course' => $course->id,
            'duedate' => self::DUE,
            'gradepenalty' => 1,
            'grade' => 100,
        ], $settings));
    }

    /**
     * A fresh assign object.
     *
     * @param int $assignid Assignment id.
     * @return \assign
     */
    private function get_assign(int $assignid): \assign {
        [$course, $cm] = get_course_and_cm_from_instance($assignid, 'assign');
        return new \assign(\context_module::instance($cm->id), $cm, $course);
    }

    /**
     * Write or change an assign_grades row directly (not pushed to the gradebook).
     *
     * @param int $assignid Assignment id.
     * @param int $userid User id.
     * @param float $grade Grade.
     * @return void
     */
    private function write_assign_grade(int $assignid, int $userid, float $grade): void {
        global $DB;
        // Core only pushes a grade that matches the user's latest submission attempt, so make sure one exists.
        $this->get_assign($assignid)->get_user_submission($userid, true);
        $existing = $DB->get_record('assign_grades', ['assignment' => $assignid, 'userid' => $userid, 'attemptnumber' => 0]);
        if ($existing) {
            $DB->set_field('assign_grades', 'grade', $grade, ['id' => $existing->id]);
            return;
        }
        $DB->insert_record('assign_grades', (object) [
            'assignment' => $assignid,
            'userid' => $userid,
            'timecreated' => self::DUE,
            'timemodified' => self::DUE,
            'grader' => 2,
            'grade' => $grade,
            'attemptnumber' => 0,
        ]);
    }

    /**
     * Assert the user's gradebook raw grade, marks deducted and final grade, and the unchanged assign grade.
     *
     * @param \stdClass $instance The assign instance record.
     * @param int $userid User id.
     * @param float $raw Expected raw grade (the mark before penalty).
     * @param float $deducted Expected marks deducted.
     * @return void
     */
    private function assert_marks(\stdClass $instance, int $userid, float $raw, float $deducted): void {
        global $DB;
        $gradeitem = \grade_item::fetch([
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $instance->id,
            'itemnumber' => 0,
            'courseid' => $instance->course,
        ]);
        $grade = \grade_grade::fetch(['itemid' => $gradeitem->id, 'userid' => $userid]);
        $this->assertNotFalse($grade);
        $this->assertEqualsWithDelta($raw, (float) $grade->rawgrade, 0.00001);
        $this->assertEqualsWithDelta($deducted, (float) $grade->deductedmark, 0.00001);
        $this->assertEqualsWithDelta($raw - $deducted, (float) $grade->finalgrade, 0.00001);
        $assigngrade = $DB->get_field('assign_grades', 'grade', ['assignment' => $instance->id, 'userid' => $userid,
            'attemptnumber' => 0]);
        $this->assertEqualsWithDelta($raw, (float) $assigngrade, 0.00001);
    }

    /**
     * The user's final grade in the gradebook, or null.
     *
     * @param \stdClass $instance The assign instance record.
     * @param int $userid User id.
     * @return float|null
     */
    private function final_grade(\stdClass $instance, int $userid): ?float {
        $gradeitem = \grade_item::fetch([
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $instance->id,
            'itemnumber' => 0,
            'courseid' => $instance->course,
        ]);
        if (!$gradeitem) {
            return null;
        }
        $grade = \grade_grade::fetch(['itemid' => $gradeitem->id, 'userid' => $userid]);
        return ($grade && $grade->finalgrade !== null) ? (float) $grade->finalgrade : null;
    }

    /**
     * Mark a submission row submitted at a time.
     *
     * @param \stdClass $submission The assign_submission row.
     * @param int $timemodified Submission time.
     * @return \stdClass The fresh row.
     */
    private function submit(\stdClass $submission, int $timemodified): \stdClass {
        global $DB;
        $DB->update_record('assign_submission', (object) [
            'id' => $submission->id,
            'status' => ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            'timemodified' => $timemodified,
        ]);
        return $DB->get_record('assign_submission', ['id' => $submission->id], '*', MUST_EXIST);
    }

    /**
     * An extension recalculates the student (individual) or the whole team.
     *
     * @return void
     */
    public function test_extension_granted(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $membera = $generator->create_and_enrol($course, 'student');
        $memberb = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $membera->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $memberb->id]);
        $individual = $this->create_assignment($course);
        $team = $this->create_assignment($course, ['teamsubmission' => 1]);
        $this->setAdminUser();

        $this->write_assign_grade((int) $individual->id, (int) $student->id, 61.0);
        $this->get_assign((int) $individual->id)->save_user_extension((int) $student->id, self::DUE + 86400);
        $this->assertEqualsWithDelta(61.0, $this->final_grade($individual, (int) $student->id), 0.00001);

        $this->write_assign_grade((int) $team->id, (int) $membera->id, 62.0);
        $this->write_assign_grade((int) $team->id, (int) $memberb->id, 63.0);
        $this->get_assign((int) $team->id)->save_user_extension((int) $membera->id, self::DUE + 86400);
        $this->assertEqualsWithDelta(62.0, $this->final_grade($team, (int) $membera->id), 0.00001);
        $this->assertEqualsWithDelta(63.0, $this->final_grade($team, (int) $memberb->id), 0.00001);
    }

    /**
     * Adding or removing a group member recalculates the team and the moved user.
     *
     * @return void
     */
    public function test_group_member_added_and_removed(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $member = $generator->create_and_enrol($course, 'student');
        $joiner = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        $team = $this->create_assignment($course, ['teamsubmission' => 1]);
        $individual = $this->create_assignment($course);

        $this->write_assign_grade((int) $team->id, (int) $member->id, 50.0);
        $this->write_assign_grade((int) $team->id, (int) $joiner->id, 51.0);
        $this->write_assign_grade((int) $individual->id, (int) $joiner->id, 52.0);

        groups_add_member($group->id, $joiner->id);
        $this->assertEqualsWithDelta(50.0, $this->final_grade($team, (int) $member->id), 0.00001);
        $this->assertEqualsWithDelta(51.0, $this->final_grade($team, (int) $joiner->id), 0.00001);
        // Individual assignments are not touched.
        $this->assertNull($this->final_grade($individual, (int) $joiner->id));

        $this->write_assign_grade((int) $team->id, (int) $member->id, 70.0);
        $this->write_assign_grade((int) $team->id, (int) $joiner->id, 71.0);
        groups_remove_member($group->id, $joiner->id);
        $this->assertEqualsWithDelta(70.0, $this->final_grade($team, (int) $member->id), 0.00001);
        $this->assertEqualsWithDelta(71.0, $this->final_grade($team, (int) $joiner->id), 0.00001);
    }

    /**
     * Grant and revoke change the gradebook grade of a late submission; revoke is soft and restores the penalty.
     *
     * Pins deviation L1 (soft revoke: the record is kept and the penalty returns).
     *
     * @return void
     */
    public function test_grant_and_revoke_change_grade(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $instance = $this->create_assignment($course);
        $assign = $this->get_assign((int) $instance->id);
        $submission = $this->submit($assign->get_user_submission((int) $student->id, true), self::DUE + 3600);

        // One hour late: the 10% band, so 10 marks off 80.
        $this->write_assign_grade((int) $instance->id, (int) $student->id, 80.0);
        recalculation::top_up((int) $instance->id, [(int) $student->id]);
        $this->assert_marks($instance, (int) $student->id, 80.0, 10.0);

        // A grant inside the four-hour window waives the penalty; the mark before penalty is untouched.
        $record = excircs_api::grant($assign, $submission, (int) $teacher->id);
        $this->assert_marks($instance, (int) $student->id, 80.0, 0.0);

        // A soft revoke puts the penalty back.
        excircs_api::revoke($this->get_assign((int) $instance->id), $record->id, (int) $teacher->id);
        $this->assert_marks($instance, (int) $student->id, 80.0, 10.0);
    }

    /**
     * A grant on a default-group (groupid 0) team submission recalculates its members.
     *
     * @return void
     */
    public function test_grant_on_default_group_submission(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $nogroupa = $generator->create_and_enrol($course, 'student');
        $nogroupb = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $instance = $this->create_assignment($course, ['teamsubmission' => 1, 'preventsubmissionnotingroup' => 0]);
        $assign = $this->get_assign((int) $instance->id);
        $submission = $this->submit($assign->get_group_submission((int) $nogroupa->id, 0, true), self::DUE - 3600);

        $this->write_assign_grade((int) $instance->id, (int) $nogroupa->id, 44.0);
        $this->write_assign_grade((int) $instance->id, (int) $nogroupb->id, 45.0);
        excircs_api::grant($assign, $submission, (int) $teacher->id);

        $this->assertEqualsWithDelta(44.0, $this->final_grade($instance, (int) $nogroupa->id), 0.00001);
        $this->assertEqualsWithDelta(45.0, $this->final_grade($instance, (int) $nogroupb->id), 0.00001);
    }

    /**
     * The course_module_deleted observer deletes the assignment's data (safety net).
     *
     * @return void
     */
    public function test_course_module_deleted(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $plugingenerator = $generator->get_plugin_generator('local_strathpenalty');
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $instance = $this->create_assignment($course);
        $kept = $this->create_assignment($course);
        $submission = $this->get_assign((int) $instance->id)->get_user_submission((int) $student->id, true);
        $keptsubmission = $this->get_assign((int) $kept->id)->get_user_submission((int) $student->id, true);
        $plugingenerator->create_excircs(['submissionid' => $submission->id, 'duedate' => self::DUE]);
        $plugingenerator->create_snapshot([
            'assignid' => $instance->id,
            'userid' => $student->id,
            'submissionid' => $submission->id,
        ]);
        $plugingenerator->create_excircs(['submissionid' => $keptsubmission->id, 'duedate' => self::DUE]);

        $event = \core\event\course_module_deleted::create([
            'courseid' => $course->id,
            'context' => \context_module::instance($instance->cmid),
            'objectid' => $instance->cmid,
            'other' => ['modulename' => 'assign', 'instanceid' => $instance->id],
        ]);
        observer::course_module_deleted($event);

        $this->assertFalse($DB->record_exists('local_strathpenalty_excircs', ['assignid' => $instance->id]));
        $this->assertFalse($DB->record_exists('local_strathpenalty_snapshot', ['assignid' => $instance->id]));
        $this->assertTrue($DB->record_exists('local_strathpenalty_excircs', ['assignid' => $kept->id]));

        // Other modules are ignored.
        $event = \core\event\course_module_deleted::create([
            'courseid' => $course->id,
            'context' => \context_module::instance($kept->cmid),
            'objectid' => $kept->cmid,
            'other' => ['modulename' => 'forum', 'instanceid' => $kept->id],
        ]);
        observer::course_module_deleted($event);
        $this->assertTrue($DB->record_exists('local_strathpenalty_excircs', ['assignid' => $kept->id]));
    }

    /**
     * A student submission update does not top up the grade (no observer on submission events).
     *
     * Pins deviation L3 (a submission edit after grading triggers no recalculation).
     *
     * @return void
     */
    public function test_no_top_up_on_submission_updated(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $instance = $this->create_assignment($course);
        $this->write_assign_grade((int) $instance->id, (int) $student->id, 66.0);

        $generator->get_plugin_generator('mod_assign')->create_submission([
            'userid' => $student->id,
            'cmid' => $instance->cmid,
            'status' => ASSIGN_SUBMISSION_STATUS_SUBMITTED,
        ]);

        $this->assertNotEquals(66.0, $this->final_grade($instance, (int) $student->id));
    }
}
