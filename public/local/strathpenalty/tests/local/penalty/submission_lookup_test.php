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

namespace local_strathpenalty\local\penalty;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

/**
 * Tests for the graded-attempt lookup.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(submission_lookup::class)]
final class submission_lookup_test extends \advanced_testcase {
    /**
     * Set up.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        \local_strathpenalty\local\calendar\working_day_calendar::reset_cache();
    }

    /**
     * Create an assignment.
     *
     * @param \stdClass $course The course.
     * @param array $params Assignment fields.
     * @return \assign
     */
    private function create_assign(\stdClass $course, array $params = []): \assign {
        $instance = $this->getDataGenerator()->create_module('assign', array_merge(['course' => $course->id], $params));
        [$course, $cm] = get_course_and_cm_from_instance($instance->id, 'assign');
        return new \assign(\context_module::instance($cm->id), $cm, $course);
    }

    /**
     * Insert a submission row.
     *
     * @param \assign $assign The assignment.
     * @param int $userid User id (0 for a team row).
     * @param int $groupid Group id.
     * @param int $attemptnumber Attempt number.
     * @param string $status Status.
     * @return int Submission id.
     */
    private function add_submission(\assign $assign, int $userid, int $groupid, int $attemptnumber, string $status): int {
        global $DB;
        return (int) $DB->insert_record('assign_submission', (object) [
            'assignment' => $assign->get_default_instance()->id,
            'userid' => $userid,
            'groupid' => $groupid,
            'attemptnumber' => $attemptnumber,
            'status' => $status,
            'latest' => 0,
            'timecreated' => 1000,
            'timemodified' => 1000 + $attemptnumber,
        ]);
    }

    /**
     * Insert a grade row.
     *
     * @param \assign $assign The assignment.
     * @param int $userid User id.
     * @param int $attemptnumber Attempt number.
     * @param float $grade Grade.
     * @return void
     */
    private function add_grade(\assign $assign, int $userid, int $attemptnumber, float $grade): void {
        global $DB;
        $DB->insert_record('assign_grades', (object) [
            'assignment' => $assign->get_default_instance()->id,
            'userid' => $userid,
            'attemptnumber' => $attemptnumber,
            'grade' => $grade,
            'grader' => 2,
            'timecreated' => 1000,
            'timemodified' => 1000,
        ]);
    }

    /**
     * The graded attempt is the highest attempt with a grade >= 0; -1 grades are ignored.
     */
    public function test_graded_attempt(): void {
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->create_assign($course);
        $assignid = (int) $assign->get_default_instance()->id;
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->assertNull(submission_lookup::graded_attempt($assignid, $user->id));
        $this->add_grade($assign, $user->id, 0, -1);
        $this->assertNull(submission_lookup::graded_attempt($assignid, $user->id));
        $this->add_grade($assign, $user->id, 1, 0);
        $this->assertSame(1, submission_lookup::graded_attempt($assignid, $user->id));
        $this->add_grade($assign, $user->id, 2, -1);
        $this->assertSame(1, submission_lookup::graded_attempt($assignid, $user->id));
        $this->add_grade($assign, $other->id, 3, 50);
        $this->assertSame(1, submission_lookup::graded_attempt($assignid, $user->id));
        $this->assertSame(3, submission_lookup::graded_attempt($assignid, $other->id));
    }

    /**
     * Individual submissions: the row of the requested attempt.
     */
    public function test_submission_for_attempt_individual(): void {
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->create_assign($course);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $first = $this->add_submission($assign, $user->id, 0, 0, ASSIGN_SUBMISSION_STATUS_REOPENED);
        $second = $this->add_submission($assign, $user->id, 0, 1, ASSIGN_SUBMISSION_STATUS_SUBMITTED);

        $this->assertSame($first, (int) submission_lookup::submission_for_attempt($assign, $user->id, 0)->id);
        $this->assertSame($second, (int) submission_lookup::submission_for_attempt($assign, $user->id, 1)->id);
        $this->assertNull(submission_lookup::submission_for_attempt($assign, $user->id, 2));
    }

    /**
     * Team submissions: the group's row of the requested attempt.
     */
    public function test_submission_for_attempt_team(): void {
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->create_assign($course, ['teamsubmission' => 1]);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        $teamrow = $this->add_submission($assign, 0, (int) $group->id, 0, ASSIGN_SUBMISSION_STATUS_SUBMITTED);
        $this->add_submission($assign, $user->id, (int) $group->id, 0, ASSIGN_SUBMISSION_STATUS_NEW);

        $submission = submission_lookup::submission_for_attempt($assign, $user->id, 0);
        $this->assertSame($teamrow, (int) $submission->id);
        $this->assertNull(submission_lookup::submission_for_attempt($assign, $user->id, 1));
    }

    /**
     * Only status submitted counts as submitted.
     */
    public function test_is_submitted(): void {
        $this->assertTrue(submission_lookup::is_submitted((object) ['status' => ASSIGN_SUBMISSION_STATUS_SUBMITTED]));
        $this->assertFalse(submission_lookup::is_submitted((object) ['status' => ASSIGN_SUBMISSION_STATUS_DRAFT]));
        $this->assertFalse(submission_lookup::is_submitted((object) ['status' => ASSIGN_SUBMISSION_STATUS_NEW]));
        $this->assertFalse(submission_lookup::is_submitted((object) ['status' => ASSIGN_SUBMISSION_STATUS_REOPENED]));
        $this->assertFalse(submission_lookup::is_submitted((object) []));
    }
}
