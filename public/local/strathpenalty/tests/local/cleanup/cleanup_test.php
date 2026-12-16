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
 * Tests for delete cleanup.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\local\cleanup;

use local_strathpenalty\local\calendar\working_day_calendar;

/**
 * Tests for delete cleanup (DESIGN 4.11, 6.2, 6.3, 10).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(cleanup::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_strathpenalty\hook_callbacks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_strathpenalty\observer::class)]
final class cleanup_test extends \advanced_testcase {
    /**
     * Reset the calendar cache; no recycle bin (it would back up deleted modules and courses).
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $this->resetAfterTest();
        set_config('coursebinenable', 0, 'tool_recyclebin');
        set_config('categorybinenable', 0, 'tool_recyclebin');
        working_day_calendar::reset_cache();
    }

    /**
     * Create an assignment with one exceptional circumstances record and one snapshot.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $student An enrolled student.
     * @return \stdClass The assign instance record.
     */
    private function create_assignment_with_data(\stdClass $course, \stdClass $student): \stdClass {
        $generator = $this->getDataGenerator();
        $instance = $generator->create_module('assign', ['course' => $course->id, 'duedate' => 1760000400]);
        [$assigncourse, $cm] = get_course_and_cm_from_instance($instance->id, 'assign');
        $assign = new \assign(\context_module::instance($cm->id), $cm, $assigncourse);
        $submission = $assign->get_user_submission((int) $student->id, true);
        $plugingenerator = $generator->get_plugin_generator('local_strathpenalty');
        $plugingenerator->create_excircs(['submissionid' => $submission->id, 'duedate' => 1760000400]);
        $plugingenerator->create_snapshot([
            'assignid' => $instance->id,
            'userid' => $student->id,
            'submissionid' => $submission->id,
        ]);
        return $instance;
    }

    /**
     * Number of rows of both tables for an assignment.
     *
     * @param int $assignid Assignment id.
     * @return int
     */
    private function count_rows(int $assignid): int {
        global $DB;
        return $DB->count_records('local_strathpenalty_excircs', ['assignid' => $assignid])
            + $DB->count_records('local_strathpenalty_snapshot', ['assignid' => $assignid]);
    }

    /**
     * delete_for_assignment() deletes only that assignment's rows and is idempotent.
     *
     * Pins deviation D19 (delete cleanup).
     *
     * @return void
     */
    public function test_delete_for_assignment(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $deleted = $this->create_assignment_with_data($course, $student);
        $kept = $this->create_assignment_with_data($course, $student);
        global $DB;
        foreach ([$deleted, $kept] as $assign) {
            $DB->insert_record('local_strathpenalty_failalert', (object) [
                'assignid' => $assign->id, 'windowstart' => 1, 'affectedcount' => 1, 'timenotified' => 1,
            ]);
        }

        cleanup::delete_for_assignment((int) $deleted->id);
        cleanup::delete_for_assignment((int) $deleted->id);

        $this->assertFalse($DB->record_exists('local_strathpenalty_failalert', ['assignid' => $deleted->id]));
        $this->assertTrue($DB->record_exists('local_strathpenalty_failalert', ['assignid' => $kept->id]));

        $this->assertSame(0, $this->count_rows((int) $deleted->id));
        $this->assertSame(2, $this->count_rows((int) $kept->id));
    }

    /**
     * Deleting a course (before_course_deleted hook) removes its assignments' rows and its calendar rows.
     *
     * Pins deviation D19 (delete cleanup).
     *
     * @return void
     */
    public function test_course_delete_via_hook(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $plugingenerator = $generator->get_plugin_generator('local_strathpenalty');
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $generator->enrol_user($student->id, $othercourse->id, 'student');
        $deleted = $this->create_assignment_with_data($course, $student);
        $kept = $this->create_assignment_with_data($othercourse, $student);
        $coursecontextid = \context_course::instance($course->id)->id;
        $plugingenerator->create_calendar_row(['calendardate' => '2027-03-26', 'contextid' => $coursecontextid]);
        $plugingenerator->create_calendar_row([
            'calendardate' => '2027-03-26',
            'contextid' => \context_course::instance($othercourse->id)->id,
        ]);
        $plugingenerator->create_calendar_row(['calendardate' => '2027-03-29']);

        delete_course($course, false, false);

        $this->assertSame(0, $this->count_rows((int) $deleted->id));
        $this->assertSame(2, $this->count_rows((int) $kept->id));
        $this->assertFalse($DB->record_exists('local_strathpenalty_calendar', ['contextid' => $coursecontextid]));
        $this->assertSame(2, $DB->count_records('local_strathpenalty_calendar'));
    }

    /**
     * A course reset with "Delete all submissions" removes the assignment's rows.
     *
     * Pins deviation D19 (delete cleanup).
     *
     * @return void
     */
    public function test_course_reset_with_delete_submissions(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $instance = $this->create_assignment_with_data($course, $student);
        $this->setAdminUser();

        reset_course_userdata((object) [
            'id' => $course->id,
            'reset_start_date' => 0,
            'reset_end_date' => 0,
            'reset_assign_submissions' => 1,
        ]);

        $this->assertSame(0, $this->count_rows((int) $instance->id));
    }

    /**
     * Deleting a course category removes the calendar rows scoped to it and resets the calendar cache.
     *
     * @return void
     */
    public function test_category_delete_removes_calendar_rows(): void {
        global $DB;
        // Deleting a category needs a user who can see and manage it.
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $plugingenerator = $generator->get_plugin_generator('local_strathpenalty');
        $category = $generator->create_category();
        $othercategory = $generator->create_category();
        $categorycontextid = \context_coursecat::instance($category->id)->id;
        $plugingenerator->create_calendar_row([
            'calendardate' => '2027-03-26',
            'contextid' => $categorycontextid,
            'kind' => 'exception',
        ]);
        $plugingenerator->create_calendar_row([
            'calendardate' => '2027-03-26',
            'contextid' => \context_coursecat::instance($othercategory->id)->id,
        ]);
        $plugingenerator->create_calendar_row(['calendardate' => '2027-03-29']);
        $revision = (int) get_config('local_strathpenalty', 'calendarrevision');

        \core_course_category::get($category->id)->delete_full(false);

        $this->assertFalse($DB->record_exists('local_strathpenalty_calendar', ['contextid' => $categorycontextid]));
        $this->assertSame(2, $DB->count_records('local_strathpenalty_calendar'));
        $this->assertGreaterThan($revision, (int) get_config('local_strathpenalty', 'calendarrevision'));
    }

    /**
     * delete_calendar_rows_for_context() deletes only that context's rows and bumps the calendar revision.
     *
     * @return void
     */
    public function test_delete_calendar_rows_for_context(): void {
        global $DB;
        $plugingenerator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        $course = $this->getDataGenerator()->create_course();
        $contextid = (int) \context_course::instance($course->id)->id;
        $plugingenerator->create_calendar_row(['calendardate' => '2027-03-26', 'contextid' => $contextid]);
        $plugingenerator->create_calendar_row(['calendardate' => '2027-03-29']);
        $revision = (int) get_config('local_strathpenalty', 'calendarrevision');

        cleanup::delete_calendar_rows_for_context($contextid);

        $this->assertSame(1, $DB->count_records('local_strathpenalty_calendar'));
        $this->assertSame($revision + 1, (int) get_config('local_strathpenalty', 'calendarrevision'));
    }
}
