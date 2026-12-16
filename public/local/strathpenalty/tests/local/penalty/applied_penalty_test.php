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
 * Tests for the applied penalty helper.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\local\penalty;

use local_strathpenalty\local\calendar\working_day_calendar;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Tests for applied_penalty (DESIGN 4.15; ticket 08 decisions 2-3, D16, D17).
 *
 * Penalties are not switched on: the helper does not gate on them, and this keeps penalty plugins out of grading.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(applied_penalty::class)]
final class applied_penalty_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass The teacher. */
    private \stdClass $teacher;

    /** @var \stdClass The student. */
    private \stdClass $student;

    /** @var \assign The assignment. */
    private \assign $assign;

    /**
     * Set up a course, a teacher, a student and an assignment out of 100.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        working_day_calendar::reset_cache();
        $this->course = $this->getDataGenerator()->create_course();
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $instance = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'duedate' => (new \DateTimeImmutable('2027-02-03 16:00', new \DateTimeZone('Europe/London')))->getTimestamp(),
            'gradepenalty' => 1,
            'grade' => 100,
            'maxattempts' => -1,
            'attemptreopenmethod' => 'manual',
        ]);
        $this->assign = penalty_engine::get_assign((int) $instance->id);
    }

    /**
     * Grade the student's latest attempt (pushes the grade to the gradebook) and return the assign_grades row.
     *
     * @param float $value The grade.
     * @return \stdClass
     */
    private function grade(float $value): \stdClass {
        global $DB;
        $this->setUser($this->teacher);
        $grade = $this->assign->get_user_grade($this->student->id, true);
        $grade->grade = $value;
        $this->assign->update_grade($grade);
        return $DB->get_record('assign_grades', ['id' => $grade->id], '*', MUST_EXIST);
    }

    /**
     * Set a field of the student's gradebook grade.
     *
     * @param string $field The grade_grades field.
     * @param mixed $value The value.
     */
    private function set_gradebook(string $field, mixed $value): void {
        global $DB;
        $DB->set_field('grade_grades', $field, $value, [
            'itemid' => $this->assign->get_grade_item()->id,
            'userid' => $this->student->id,
        ]);
    }

    /**
     * Insert a later attempt so that the given row is no longer the latest.
     *
     * @param int $attemptnumber The new attempt number.
     * @return \stdClass The inserted row.
     */
    private function add_attempt(int $attemptnumber): \stdClass {
        global $DB;
        $record = (object) [
            'assignment' => $this->assign->get_instance()->id,
            'userid' => $this->student->id,
            'timecreated' => time(),
            'timemodified' => time(),
            'grader' => $this->teacher->id,
            'grade' => 80,
            'penalty' => 0,
            'attemptnumber' => $attemptnumber,
        ];
        $record->id = $DB->insert_record('assign_grades', $record);
        return $record;
    }

    /**
     * Latest attempt: the gradebook deductedmark; zero means none. Only the id of the passed row is read.
     */
    public function test_latest_attempt_reads_gradebook(): void {
        global $DB;
        $graderow = $this->grade(70);
        $this->set_gradebook('deductedmark', 12.5);

        $this->assertEqualsWithDelta(12.5, applied_penalty::deducted_for_grade($this->assign, $graderow, true), 0.00001);
        $stub = (object) ['id' => $graderow->id];
        $this->assertEqualsWithDelta(12.5, applied_penalty::deducted_for_grade($this->assign, $stub, false), 0.00001);

        // The assign_grades penalty is ignored for the latest attempt.
        $DB->set_field('assign_grades', 'penalty', 50, ['id' => $graderow->id]);
        $this->assertEqualsWithDelta(12.5, applied_penalty::deducted_for_grade($this->assign, $graderow, true), 0.00001);

        $this->set_gradebook('deductedmark', 0);
        $this->assertNull(applied_penalty::deducted_for_grade($this->assign, $graderow, true));
    }

    /**
     * An overridden gradebook grade gives null for everyone (D16).
     */
    public function test_overridden_gives_null(): void {
        $graderow = $this->grade(70);
        $this->set_gradebook('deductedmark', 10);
        $this->set_gradebook('overridden', time());

        $this->assertNull(applied_penalty::deducted_for_grade($this->assign, $graderow, true));
        $this->assertNull(applied_penalty::deducted_for_grade($this->assign, $graderow, false));
    }

    /**
     * Hidden grade or hidden grade item: null only when hidden grades are respected.
     */
    public function test_hidden_only_when_respected(): void {
        global $DB;
        $graderow = $this->grade(70);
        $this->set_gradebook('deductedmark', 10);

        $this->set_gradebook('hidden', 1);
        $this->assertNull(applied_penalty::deducted_for_grade($this->assign, $graderow, true));
        $this->assertEqualsWithDelta(10.0, applied_penalty::deducted_for_grade($this->assign, $graderow, false), 0.00001);

        $this->set_gradebook('hidden', 0);
        $DB->set_field('grade_items', 'hidden', 1, ['id' => $this->assign->get_grade_item()->id]);
        $this->assertNull(applied_penalty::deducted_for_grade($this->assign, $graderow, true));
        $this->assertEqualsWithDelta(10.0, applied_penalty::deducted_for_grade($this->assign, $graderow, false), 0.00001);
    }

    /**
     * Older attempt: core's calculate_penalised_grade() from assign_grades.penalty; the gradebook is not read.
     */
    public function test_older_attempt_uses_calculate_penalised_grade(): void {
        global $DB;
        $oldrow = $this->grade(70);
        $this->set_gradebook('deductedmark', 99);
        $DB->set_field('assign_grades', 'penalty', 10, ['id' => $oldrow->id]);
        $this->add_attempt(1);

        $this->assertEqualsWithDelta(7.0, applied_penalty::deducted_for_grade($this->assign, $oldrow, true), 0.00001);

        $DB->set_field('assign_grades', 'penalty', 0, ['id' => $oldrow->id]);
        $this->assertNull(applied_penalty::deducted_for_grade($this->assign, $oldrow, true));
    }

    /**
     * No grade: a missing row, or a latest attempt with no gradebook grade, gives null.
     */
    public function test_no_grade_gives_null(): void {
        $this->assertNull(applied_penalty::deducted_for_grade($this->assign, (object) ['id' => 0], true));
        $this->assertNull(applied_penalty::deducted_for_grade($this->assign, (object) ['id' => 999999], false));

        // An assign_grades row that was never pushed to the gradebook.
        $graderow = $this->add_attempt(0);
        $this->assertNull(applied_penalty::deducted_for_grade($this->assign, $graderow, false));
    }
}
