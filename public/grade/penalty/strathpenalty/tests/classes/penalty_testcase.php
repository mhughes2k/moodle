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
 * Shared set-up for the gradepenalty_strathpenalty end-to-end tests.
 *
 * @package    gradepenalty_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace gradepenalty_strathpenalty\tests;

use local_strathpenalty\local\calendar\working_day_calendar;
use mod_assign_test_generator;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/mod/assign/tests/generator.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Base class: Europe/London, frozen clock, penalties enabled, a course with a teacher and an assignment due
 * Friday 15 January 2027 16:00 (section 12.1 common set-up).
 *
 * @package    gradepenalty_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class penalty_testcase extends \advanced_testcase {
    use mod_assign_test_generator;

    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The editing teacher. */
    protected \stdClass $teacher;

    /** @var \frozen_clock The frozen clock. */
    protected \frozen_clock $clock;

    /**
     * Set up: London time, frozen clock, penalties enabled for assign and this plugin, a course and a teacher.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $this->clock = $this->mock_clock_with_frozen(self::london('2027-01-20 09:00'));
        \core_grades\penalty_manager::enable_module('assign');
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 1);
        working_day_calendar::reset_cache();
        $this->course = $this->getDataGenerator()->create_course();
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
    }

    /**
     * A Europe/London wall-clock time as a timestamp.
     *
     * @param string $datetime Date and time, 'Y-m-d H:i'.
     * @return int
     */
    protected static function london(string $datetime): int {
        return (new \DateTimeImmutable($datetime, new \DateTimeZone('Europe/London')))->getTimestamp();
    }

    /**
     * The due date of the common set-up: Friday 15 January 2027 16:00.
     *
     * @return int
     */
    protected static function due(): int {
        return self::london('2027-01-15 16:00');
    }

    /**
     * Create an onlinetext assignment with late penalties on, max 100 and a pass mark of 40 on the grade item.
     *
     * @param array $params Extra assignment settings.
     * @return \mod_assign_testable_assign
     */
    protected function create_penalty_assign(array $params = []): \mod_assign_testable_assign {
        $assign = $this->create_instance($this->course, array_merge([
            'duedate' => self::due(),
            'grade' => 100,
            'gradepenalty' => 1,
            'assignsubmission_onlinetext_enabled' => 1,
        ], $params));
        $gradeitem = $this->grade_item($assign);
        $gradeitem->gradepass = 40;
        $gradeitem->update();
        return $assign;
    }

    /**
     * The assignment's grade item.
     *
     * @param \assign $assign The assignment.
     * @return \grade_item
     */
    protected function grade_item(\assign $assign): \grade_item {
        return \grade_item::fetch([
            'courseid' => $this->course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $assign->get_instance()->id,
            'itemnumber' => 0,
        ]);
    }

    /**
     * Submit for the student (or the student's team) and set the submission time.
     *
     * @param \mod_assign_testable_assign $assign The assignment.
     * @param \stdClass $student The student.
     * @param int $timemodified The submission time to record.
     * @param bool $final Whether to submit for grading (otherwise the submission stays as saved).
     * @return void
     */
    protected function submit(
        \mod_assign_testable_assign $assign,
        \stdClass $student,
        int $timemodified,
        bool $final = true
    ): void {
        global $DB;
        $this->add_submission($student, $assign, 'Submission text');
        if ($final) {
            $this->submit_for_grading($student, $assign);
        }
        if ($assign->get_instance()->teamsubmission) {
            $submission = $assign->get_group_submission((int) $student->id, 0, false);
        } else {
            $submission = $assign->get_user_submission((int) $student->id, false);
        }
        $DB->set_field('assign_submission', 'timemodified', $timemodified, ['id' => $submission->id]);
        $this->setUser($this->teacher);
    }

    /**
     * Grade a student's attempt as the teacher (pushes to the gradebook, which applies the penalty).
     *
     * @param \mod_assign_testable_assign $assign The assignment.
     * @param \stdClass $student The student.
     * @param float $grade The mark.
     * @param array $data Extra grading form data (e.g. workflowstate).
     * @param int $attemptnumber The attempt.
     * @return void
     */
    protected function grade(
        \mod_assign_testable_assign $assign,
        \stdClass $student,
        float $grade,
        array $data = [],
        int $attemptnumber = 0
    ): void {
        $this->setUser($this->teacher);
        $assign->testable_apply_grade_to_user(
            (object) array_merge($data, ['grade' => $grade]),
            (int) $student->id,
            $attemptnumber
        );
    }

    /**
     * The gradebook grade of a student, or null when there is none.
     *
     * @param \assign $assign The assignment.
     * @param int $userid The student.
     * @return \stdClass|null The grade_grades row.
     */
    protected function gradebook_grade(\assign $assign, int $userid): ?\stdClass {
        global $DB;
        $record = $DB->get_record('grade_grades', ['itemid' => $this->grade_item($assign)->id, 'userid' => $userid]);
        return $record ?: null;
    }

    /**
     * Assert the gradebook and assignment marks of a student.
     *
     * @param \assign $assign The assignment.
     * @param int $userid The student.
     * @param float $raw Expected raw grade (and assign_grades.grade).
     * @param float $deducted Expected marks deducted.
     * @return void
     */
    protected function assert_marks(\assign $assign, int $userid, float $raw, float $deducted): void {
        global $DB;
        $grade = $this->gradebook_grade($assign, $userid);
        $this->assertNotNull($grade);
        $this->assertEqualsWithDelta($raw, (float) $grade->rawgrade, 0.00001);
        $this->assertEqualsWithDelta($deducted, (float) $grade->deductedmark, 0.00001);
        $this->assertEqualsWithDelta($raw - $deducted, (float) $grade->finalgrade, 0.00001);
        $assigngrade = $DB->get_field_sql(
            'SELECT grade FROM {assign_grades} WHERE assignment = :assignid AND userid = :userid ORDER BY attemptnumber DESC',
            ['assignid' => $assign->get_instance()->id, 'userid' => $userid],
            IGNORE_MULTIPLE
        );
        $this->assertEqualsWithDelta($raw, (float) $assigngrade, 0.00001);
    }

    /**
     * Push the assignment's grades for one user again, as core does (the idempotence check of section 12.1).
     *
     * @param \assign $assign The assignment.
     * @param int $userid The student.
     * @return void
     */
    protected function push_again(\assign $assign, int $userid): void {
        global $DB;
        $record = $DB->get_record('assign', ['id' => $assign->get_instance()->id], '*', MUST_EXIST);
        $record->cmidnumber = $assign->get_course_module()->idnumber;
        assign_update_grades($record, $userid);
    }
}
