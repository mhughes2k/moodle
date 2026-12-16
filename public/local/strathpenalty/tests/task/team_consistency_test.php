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
 * Tests for the team consistency adhoc task.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\task;

use local_strathpenalty\local\calendar\working_day_calendar;

/**
 * Tests for the team consistency adhoc task (DESIGN 4.10).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(team_consistency::class)]
final class team_consistency_test extends \advanced_testcase {
    /**
     * Enable penalties and reset the calendar cache.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $this->resetAfterTest();
        \core_grades\penalty_manager::enable_module('assign');
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 1);
        working_day_calendar::reset_cache();
    }

    /**
     * Queueing is deduplicated and ignores empty input; running the task pushes the queued users' grades.
     *
     * @return void
     */
    public function test_queue_and_execute(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $instance = $generator->create_module('assign', [
            'course' => $course->id,
            'duedate' => 1760000400,
            'gradepenalty' => 1,
            'grade' => 100,
        ]);
        // Core only pushes a grade that matches the user's latest submission attempt, so make sure one exists.
        [$assigncourse, $cm] = get_course_and_cm_from_instance($instance->id, 'assign');
        $assign = new \assign(\context_module::instance($cm->id), $cm, $assigncourse);
        $assign->get_user_submission((int) $student->id, true);
        $DB->insert_record('assign_grades', (object) [
            'assignment' => $instance->id,
            'userid' => $student->id,
            'timecreated' => 1760000400,
            'timemodified' => 1760000400,
            'grader' => 2,
            'grade' => 64.0,
            'attemptnumber' => 0,
        ]);

        team_consistency::queue((int) $instance->id, []);
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(team_consistency::class));

        team_consistency::queue((int) $instance->id, [(int) $student->id, (int) $student->id]);
        team_consistency::queue((int) $instance->id, [(int) $student->id]);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(team_consistency::class));

        $this->expectOutputRegex('/Recalculating late penalties/');
        $this->runAdhocTasks(team_consistency::class);

        $gradeitem = \grade_item::fetch([
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $instance->id,
            'itemnumber' => 0,
            'courseid' => $course->id,
        ]);
        $grade = \grade_grade::fetch(['itemid' => $gradeitem->id, 'userid' => $student->id]);
        $this->assertEqualsWithDelta(64.0, (float) $grade->finalgrade, 0.00001);
    }
}
