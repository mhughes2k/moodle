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

namespace report_strathpenalty\reportbuilder\local\systemreports;

use core_reportbuilder\exception\report_access_exception;
use core_reportbuilder\system_report_factory;
use report_strathpenalty\local\lateness;
use report_strathpenalty\tests\report_fixture;

/**
 * Tests for the course view of the late submission report.
 *
 * @package    report_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(course_summary::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(lateness::class)]
final class course_summary_test extends \advanced_testcase {
    use report_fixture;

    /**
     * Enable penalties.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->enable_penalties();
    }

    /**
     * The count covers late submitted attempts in this course only, on penalty-enabled assignments.
     *
     * Pins deviation D3 (report views are scoped to their context).
     *
     * @return void
     */
    public function test_count_only_this_course(): void {
        global $PAGE;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $generator->enrol_user($student->id, $othercourse->id, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $first = $this->create_penalty_assignment($course);
        $second = $this->create_penalty_assignment($course);
        $ontime = $this->create_penalty_assignment($course);
        $nopenalty = $this->create_penalty_assignment($course, ['gradepenalty' => 0]);
        $elsewhere = $this->create_penalty_assignment($othercourse);
        $this->submit($first, $student->id, self::$due + DAYSECS);
        $this->submit($second, $student->id, self::$due + 2 * DAYSECS);
        $this->submit($ontime, $student->id, self::$due - HOURSECS);
        $this->submit($nopenalty, $student->id, self::$due + DAYSECS);
        $this->submit($elsewhere, $student->id, self::$due + DAYSECS);

        $this->assertEquals(2, lateness::late_attempts_in_course((int) $student->id, (int) $course->id));
        $this->assertEquals(1, lateness::late_attempts_in_course((int) $student->id, (int) $othercourse->id));
        $this->assertEquals(0, lateness::late_attempts_in_course((int) $teacher->id, (int) $course->id));
        $this->assertEqualsCanonicalizing(
            [$first->get_instance()->id, $second->get_instance()->id],
            array_keys(lateness::late_assignments_in_course((int) $student->id, (int) $course->id))
        );

        $this->setUser($teacher);
        $PAGE->set_url('/report/strathpenalty/index.php', ['contextid' => \context_course::instance($course->id)->id]);
        $html = system_report_factory::create(course_summary::class, \context_course::instance($course->id))->output();
        $this->assertStringContainsString('contextid=' . $first->get_context()->id, $html);
        $this->assertStringContainsString('contextid=' . $second->get_context()->id, $html);
        $this->assertStringNotContainsString('contextid=' . $ontime->get_context()->id, $html);
        $this->assertStringNotContainsString('contextid=' . $elsewhere->get_context()->id, $html);
    }

    /**
     * Team submissions count for each member of the submitting group.
     *
     * @return void
     */
    public function test_team_submission_counts_for_members(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $member = $generator->create_and_enrol($course, 'student');
        $outsider = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        $othergroup = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        $generator->create_group_member(['groupid' => $othergroup->id, 'userid' => $outsider->id]);
        $assign = $this->create_penalty_assignment($course, ['teamsubmission' => 1]);

        $submission = $assign->get_group_submission($member->id, $group->id, true);
        $DB->update_record('assign_submission', (object) [
            'id' => $submission->id,
            'status' => 'submitted',
            'timemodified' => self::$due + DAYSECS,
        ]);

        $this->assertEquals(1, lateness::late_attempts_in_course((int) $member->id, (int) $course->id));
        $this->assertEquals(0, lateness::late_attempts_in_course((int) $outsider->id, (int) $course->id));
    }

    /**
     * A student cannot open the course view.
     *
     * @return void
     */
    public function test_requires_capability(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');

        $this->setUser($student);
        $this->expectException(report_access_exception::class);
        system_report_factory::create(course_summary::class, \context_course::instance($course->id));
    }
}
