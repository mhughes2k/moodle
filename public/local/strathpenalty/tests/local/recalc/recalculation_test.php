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
 * Tests for targeted recalculation and team consistency.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\local\recalc;

use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\penalty\penalty_result;
use local_strathpenalty\local\scheme\effective_due_date;
use local_strathpenalty\task\team_consistency;

/**
 * Tests for targeted recalculation and team consistency (DESIGN 4.10).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(recalculation::class)]
final class recalculation_test extends \advanced_testcase {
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
     * Write an assign_grades row directly (not pushed to the gradebook).
     *
     * @param int $assignid Assignment id.
     * @param int $userid User id.
     * @param float $grade Grade (-1 = not graded).
     * @return void
     */
    private function write_assign_grade(int $assignid, int $userid, float $grade): void {
        global $DB;
        // Core only pushes a grade that matches the user's latest submission attempt, so make sure one exists.
        $this->get_assign($assignid)->get_user_submission($userid, true);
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
     * The user's gradebook grade row for the assignment, if any.
     *
     * @param \stdClass $instance The assign instance record.
     * @param int $userid User id.
     * @return \grade_grade|null
     */
    private function gradebook_grade(\stdClass $instance, int $userid): ?\grade_grade {
        $gradeitem = \grade_item::fetch([
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $instance->id,
            'itemnumber' => 0,
            'courseid' => $instance->course,
        ]);
        $grade = \grade_grade::fetch(['itemid' => $gradeitem->id, 'userid' => $userid]);
        return $grade ?: null;
    }

    /**
     * top_up() pushes only the listed users that have a grade; never the whole assignment; no-op when disabled.
     *
     * @return void
     */
    public function test_top_up_only_graded_users(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $graded = $generator->create_and_enrol($course, 'student');
        $ungraded = $generator->create_and_enrol($course, 'student');
        $notlisted = $generator->create_and_enrol($course, 'student');
        $instance = $generator->create_module('assign', [
            'course' => $course->id,
            'duedate' => self::DUE,
            'gradepenalty' => 1,
            'grade' => 100,
        ]);
        $this->write_assign_grade((int) $instance->id, (int) $graded->id, 72.0);
        $this->write_assign_grade((int) $instance->id, (int) $ungraded->id, -1.0);
        $this->write_assign_grade((int) $instance->id, (int) $notlisted->id, 55.0);

        recalculation::top_up((int) $instance->id, []);
        $this->assertNull($this->gradebook_grade($instance, (int) $graded->id));

        recalculation::top_up((int) $instance->id, [(int) $graded->id, (int) $ungraded->id, 0]);

        $this->assertEqualsWithDelta(72.0, (float) $this->gradebook_grade($instance, (int) $graded->id)->finalgrade, 0.00001);
        $this->assertNull($this->gradebook_grade($instance, (int) $ungraded->id));
        $this->assertNull($this->gradebook_grade($instance, (int) $notlisted->id));

        // Disabled for the assignment: no-op.
        $DB->set_field('assign', 'gradepenalty', 0, ['id' => $instance->id]);
        recalculation::top_up((int) $instance->id, [(int) $notlisted->id]);
        $this->assertNull($this->gradebook_grade($instance, (int) $notlisted->id));
    }

    /**
     * Affected users: individual = the user; team = the group's members, including the default group (groupid 0).
     *
     * @return void
     */
    public function test_affected_users(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $membera = $generator->create_and_enrol($course, 'student');
        $memberb = $generator->create_and_enrol($course, 'student');
        $nogroupa = $generator->create_and_enrol($course, 'student');
        $nogroupb = $generator->create_and_enrol($course, 'student');
        $generator->create_and_enrol($course, 'editingteacher');
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $membera->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $memberb->id]);

        $teaminstance = $generator->create_module('assign', [
            'course' => $course->id,
            'duedate' => self::DUE,
            'teamsubmission' => 1,
            'preventsubmissionnotingroup' => 0,
        ]);
        $individualinstance = $generator->create_module('assign', ['course' => $course->id, 'duedate' => self::DUE]);
        $team = $this->get_assign((int) $teaminstance->id);
        $individual = $this->get_assign((int) $individualinstance->id);

        $groupsubmission = $team->get_group_submission((int) $membera->id, (int) $group->id, true);
        $defaultsubmission = $team->get_group_submission((int) $nogroupa->id, 0, true);
        $individualsubmission = $individual->get_user_submission((int) $membera->id, true);

        $expectedgroup = [(int) $membera->id, (int) $memberb->id];
        sort($expectedgroup);
        $expecteddefault = [(int) $nogroupa->id, (int) $nogroupb->id];
        sort($expecteddefault);

        $this->assertSame($expectedgroup, recalculation::affected_users_for_submission($team, $groupsubmission));
        $this->assertSame($expecteddefault, recalculation::affected_users_for_submission($team, $defaultsubmission));
        $this->assertSame(
            [(int) $membera->id],
            recalculation::affected_users_for_submission($individual, $individualsubmission)
        );

        $this->assertSame($expectedgroup, recalculation::affected_users_for_user($team, (int) $memberb->id));
        $this->assertSame($expecteddefault, recalculation::affected_users_for_user($team, (int) $nogroupb->id));
        $this->assertSame([(int) $memberb->id], recalculation::affected_users_for_user($individual, (int) $memberb->id));
    }

    /**
     * Team consistency queues only teammates whose snapshot used another due date, and nothing once consistent.
     *
     * @return void
     */
    public function test_check_team_consistency(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $plugingenerator = $generator->get_plugin_generator('local_strathpenalty');
        $course = $generator->create_course();
        $calculated = $generator->create_and_enrol($course, 'student');
        $differing = $generator->create_and_enrol($course, 'student');
        $same = $generator->create_and_enrol($course, 'student');
        $nosnapshot = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        foreach ([$calculated, $differing, $same, $nosnapshot] as $user) {
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        }
        $instance = $generator->create_module('assign', [
            'course' => $course->id,
            'duedate' => self::DUE,
            'teamsubmission' => 1,
            'gradepenalty' => 1,
            'grade' => 100,
        ]);
        $assign = $this->get_assign((int) $instance->id);
        $submission = $assign->get_group_submission((int) $calculated->id, (int) $group->id, true);

        $differingsnapshot = $plugingenerator->create_snapshot([
            'assignid' => $instance->id,
            'userid' => $differing->id,
            'submissionid' => $submission->id,
            'duedate' => self::DUE - 86400,
        ]);
        $plugingenerator->create_snapshot([
            'assignid' => $instance->id,
            'userid' => $same->id,
            'submissionid' => $submission->id,
            'duedate' => self::DUE,
        ]);
        // A snapshot for another attempt is ignored.
        $plugingenerator->create_snapshot([
            'assignid' => $instance->id,
            'userid' => $same->id,
            'submissionid' => $submission->id,
            'attemptnumber' => 1,
            'duedate' => self::DUE - 86400,
        ]);

        $result = new penalty_result(
            outcome: penalty_result::OUTCOME_CALCULATED,
            assignid: (int) $instance->id,
            userid: (int) $calculated->id,
            attemptnumber: 0,
            submission: $submission,
            duedate: new effective_due_date(self::DUE, true, true, (int) $group->id),
        );
        recalculation::check_team_consistency($result);

        $tasks = \core\task\manager::get_adhoc_tasks(team_consistency::class);
        $this->assertCount(1, $tasks);
        $task = reset($tasks);
        $this->assertSame((int) $instance->id, (int) $task->get_custom_data()->assignid);
        $this->assertSame([(int) $differing->id], array_map('intval', $task->get_custom_data()->userids));

        // Consistent now: nothing more is queued.
        $DB->delete_records('task_adhoc');
        $DB->set_field('local_strathpenalty_snapshot', 'duedate', self::DUE, ['id' => $differingsnapshot->id]);
        recalculation::check_team_consistency($result);
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(team_consistency::class));

        // Not calculated or individual: no-op, never throws.
        recalculation::check_team_consistency(new penalty_result(penalty_result::OUTCOME_NOT_APPLICABLE));
        $individualresult = new penalty_result(
            outcome: penalty_result::OUTCOME_CALCULATED,
            assignid: (int) $instance->id,
            userid: (int) $calculated->id,
            attemptnumber: 0,
            submission: $submission,
            duedate: new effective_due_date(self::DUE),
        );
        recalculation::check_team_consistency($individualresult);
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(team_consistency::class));
    }
}
