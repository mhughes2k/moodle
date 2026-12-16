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
 * Tests for the backup and restore of late submission data.
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace assignsubmission_strathpenalty\backup;

use local_strathpenalty\local\calendar\working_day_calendar;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/mod/assign/tests/fixtures/testable_assign.php');
require_once($CFG->dirroot . '/backup/moodle2/backup_plan_builder.class.php');
require_once($CFG->dirroot . '/backup/moodle2/restore_plan_builder.class.php');
require_once($CFG->dirroot . '/mod/assign/submission/strathpenalty/backup/moodle2/'
    . 'backup_assignsubmission_strathpenalty_subplugin.class.php');
require_once($CFG->dirroot . '/mod/assign/submission/strathpenalty/backup/moodle2/'
    . 'restore_assignsubmission_strathpenalty_subplugin.class.php');

/**
 * Tests for the backup/restore bridge (DESIGN 10; ticket 16; ticket 04 decision 2; known issue K-1).
 *
 * @package    assignsubmission_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_assignsubmission_strathpenalty_subplugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_assignsubmission_strathpenalty_subplugin::class)]
final class backup_restore_test extends \advanced_testcase {
    /** @var int Due date used by the tests (Thursday 9 October 2025, 10:00 Europe/London). */
    private const DUE = 1760000400;

    /** @var int One hour. */
    private const HOUR = 3600;

    /** @var \stdClass The source course. */
    private \stdClass $course;

    /** @var \mod_assign_testable_assign The source assignment. */
    private \mod_assign_testable_assign $assign;

    /** @var \stdClass A student. */
    private \stdClass $student;

    /** @var \stdClass A second student. */
    private \stdClass $otherstudent;

    /** @var \stdClass A teacher. */
    private \stdClass $teacher;

    /**
     * Enable penalties and create a course with an assignment.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        \core_grades\penalty_manager::enable_module('assign');
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 1);
        working_day_calendar::reset_cache();
        $this->mock_clock_with_frozen(self::DUE + DAYSECS);

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['startdate' => self::DUE - 30 * DAYSECS]);
        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->otherstudent = $generator->create_and_enrol($this->course, 'student');
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $instance = $generator->create_module('assign', [
            'course' => $this->course->id,
            'duedate' => self::DUE,
            'gradepenalty' => 1,
            'grade' => 100,
        ]);
        [$course, $cm] = get_course_and_cm_from_instance($instance->id, 'assign');
        $this->assign = new \mod_assign_testable_assign(\context_module::instance($cm->id), $cm, $course);
        $this->setAdminUser();
    }

    /**
     * Create a submitted individual submission.
     *
     * @param \stdClass $user The student.
     * @param int $timemodified The submission time.
     * @return \stdClass The assign_submission row.
     */
    private function submit(\stdClass $user, int $timemodified): \stdClass {
        global $DB;
        $submission = $this->assign->get_user_submission((int) $user->id, true);
        $DB->update_record('assign_submission', (object) [
            'id' => $submission->id,
            'status' => ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            'timemodified' => $timemodified,
        ]);
        return $DB->get_record('assign_submission', ['id' => $submission->id], '*', MUST_EXIST);
    }

    /**
     * Create a claim, a revoked grant and a snapshot linked to the claim for the student.
     *
     * @param int $categoryid The claim's category.
     * @return \stdClass The claim record.
     */
    private function create_student_data(int $categoryid): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        $submission = $this->submit($this->student, self::DUE + 2 * self::HOUR);
        $claim = $generator->create_excircs([
            'submissionid' => $submission->id,
            'duedate' => self::DUE,
            'categoryid' => $categoryid,
            'source' => 'claim',
        ]);
        $generator->create_excircs([
            'submissionid' => $submission->id,
            'duedate' => self::DUE - DAYSECS,
            'source' => 'grant',
            'grantedby' => $this->teacher->id,
            'timegranted' => self::DUE - DAYSECS,
            'revokedby' => $this->teacher->id,
            'timerevoked' => self::DUE - DAYSECS + self::HOUR,
        ]);
        $generator->create_snapshot([
            'assignid' => $this->assign->get_instance()->id,
            'userid' => $this->student->id,
            'submissionid' => $submission->id,
            'duedate' => self::DUE,
            'submissiontime' => self::DUE + 2 * self::HOUR,
            'excircsid' => $claim->id,
            'gradebefore' => 70,
            'grademax' => 100,
            'gradepass' => 40,
        ]);
        return $claim;
    }

    /**
     * Back the course up and restore it into a new course.
     *
     * @param bool $userdata Whether user data is included.
     * @param int $newstartdate A new course start date (shifts dates), or 0 to keep the dates.
     * @param callable|null $inbetween Called between backup and restore.
     * @return \stdClass The restored assign row.
     */
    private function backup_and_restore(bool $userdata, int $newstartdate = 0, ?callable $inbetween = null): \stdClass {
        global $CFG, $DB, $USER;
        $CFG->backup_file_logger_level = \backup::LOG_NONE;

        $controller = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
        );
        $controller->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $controller->get_plan()->get_setting('users')->set_value($userdata);
        $backupid = $controller->get_backupid();
        $controller->execute_plan();
        $controller->destroy();

        if ($inbetween !== null) {
            $inbetween();
        }

        $newcourseid = \restore_dbops::create_new_course(
            $this->course->fullname,
            $this->course->shortname . '_2',
            $this->course->category,
        );
        $restore = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE,
        );
        if ($newstartdate) {
            $restore->get_plan()->get_setting('course_startdate')->set_value($newstartdate);
        }
        $restore->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $restore->get_plan()->get_setting('users')->set_value($userdata);
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();

        return $DB->get_record('assign', ['course' => $newcourseid], '*', MUST_EXIST);
    }

    /**
     * Without a date shift, exceptional circumstances and snapshots are restored and linked to the new rows.
     *
     * Pins deviation D19 (backup and restore).
     *
     * @return void
     */
    public function test_restored_without_date_shift(): void {
        global $DB;
        $category = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_category(['name' => 'Illness']);
        $claim = $this->create_student_data((int) $category->id);

        $newassign = $this->backup_and_restore(true);

        $newsubmission = $DB->get_record('assign_submission', [
            'assignment' => $newassign->id,
            'userid' => $this->student->id,
        ], '*', MUST_EXIST);
        $records = $DB->get_records('local_strathpenalty_excircs', ['assignid' => $newassign->id], 'duedate DESC');
        $this->assertCount(2, $records);
        [$newclaim, $newgrant] = array_values($records);

        $this->assertEquals($newsubmission->id, $newclaim->submissionid);
        $this->assertEquals($this->student->id, $newclaim->userid);
        $this->assertEquals(0, $newclaim->groupid);
        $this->assertEquals(self::DUE, $newclaim->duedate);
        $this->assertEquals($category->id, $newclaim->categoryid);
        $this->assertSame('claim', $newclaim->source);
        $this->assertEquals($claim->claimedby, $newclaim->claimedby);
        $this->assertNull($newclaim->revokedby);

        $this->assertSame('grant', $newgrant->source);
        $this->assertNull($newgrant->categoryid);
        $this->assertEquals($this->teacher->id, $newgrant->grantedby);
        $this->assertEquals($this->teacher->id, $newgrant->revokedby);
        $this->assertEquals(self::DUE - DAYSECS + self::HOUR, $newgrant->timerevoked);

        $snapshot = $DB->get_record('local_strathpenalty_snapshot', ['assignid' => $newassign->id], '*', MUST_EXIST);
        $this->assertEquals($this->student->id, $snapshot->userid);
        $this->assertEquals($newsubmission->id, $snapshot->submissionid);
        $this->assertEquals($newclaim->id, $snapshot->excircsid);
        $this->assertEquals(self::DUE, $snapshot->duedate);

        // The source rows are untouched.
        $this->assertSame(2, $DB->count_records('local_strathpenalty_excircs', ['assignid' => $this->assign->get_instance()->id]));
    }

    /**
     * A restore that shifts dates drops both record types.
     *
     * Pins deviation L25 (date-shifted restores drop exceptional circumstances and snapshots).
     *
     * @return void
     */
    public function test_dropped_with_date_shift(): void {
        global $DB;
        $category = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_category();
        $this->create_student_data((int) $category->id);

        $newassign = $this->backup_and_restore(true, self::DUE - 30 * DAYSECS + WEEKSECS);

        $this->assertNotEquals(self::DUE, (int) $newassign->duedate);
        $this->assertTrue($DB->record_exists('assign_submission', ['assignment' => $newassign->id]));
        $this->assertFalse($DB->record_exists('local_strathpenalty_excircs', ['assignid' => $newassign->id]));
        $this->assertFalse($DB->record_exists('local_strathpenalty_snapshot', ['assignid' => $newassign->id]));
    }

    /**
     * Without user data nothing is backed up.
     *
     * @return void
     */
    public function test_no_user_data_restores_nothing(): void {
        global $DB;
        $category = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_category();
        $this->create_student_data((int) $category->id);

        $newassign = $this->backup_and_restore(false);

        $this->assertFalse($DB->record_exists('local_strathpenalty_excircs', ['assignid' => $newassign->id]));
        $this->assertFalse($DB->record_exists('local_strathpenalty_snapshot', ['assignid' => $newassign->id]));
    }

    /**
     * A category missing on the target is matched by name (case-insensitive), else created hidden.
     *
     * @return void
     */
    public function test_category_mapping_by_name_and_hidden_creation(): void {
        global $DB;
        $generator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        $illness = $generator->create_category(['name' => 'Illness']);
        $bereavement = $generator->create_category(['name' => 'Bereavement']);
        $this->create_student_data((int) $illness->id);
        $othersubmission = $this->submit($this->otherstudent, self::DUE + self::HOUR);
        $generator->create_excircs([
            'submissionid' => $othersubmission->id,
            'duedate' => self::DUE,
            'categoryid' => $bereavement->id,
            'source' => 'claim',
        ]);

        $matchid = 0;
        $newassign = $this->backup_and_restore(true, 0, function () use ($DB, $generator, $illness, $bereavement, &$matchid): void {
            // Both categories disappear; one with the same name in another case exists instead.
            $DB->delete_records_list('local_strathpenalty_category', 'id', [$illness->id, $bereavement->id]);
            $matchid = (int) $generator->create_category(['name' => 'ILLNESS'])->id;
        });

        $studentclaim = $DB->get_record('local_strathpenalty_excircs', [
            'assignid' => $newassign->id,
            'userid' => $this->student->id,
            'source' => 'claim',
        ], '*', MUST_EXIST);
        $this->assertEquals($matchid, $studentclaim->categoryid);

        $otherclaim = $DB->get_record('local_strathpenalty_excircs', [
            'assignid' => $newassign->id,
            'userid' => $this->otherstudent->id,
        ], '*', MUST_EXIST);
        $created = $DB->get_record('local_strathpenalty_category', ['id' => $otherclaim->categoryid], '*', MUST_EXIST);
        $this->assertSame('Bereavement', $created->name);
        $this->assertEquals(0, $created->visible);
    }

    /**
     * Known issue K-1 (pins core): core does not back up grade_grades.deductedmark, so the restored grade shows none.
     *
     * If core starts restoring it, this test fails and should be updated.
     *
     * Pins deviation L24 (restored grades lose deductedmark; pins core, K-1).
     *
     * @return void
     */
    public function test_restored_grade_has_no_deductedmark(): void {
        global $DB;
        $this->submit($this->student, self::DUE + 2 * self::HOUR);
        $this->setUser($this->teacher);
        $this->assign->testable_apply_grade_to_user((object) ['grade' => 70], (int) $this->student->id, 0);
        $this->setAdminUser();

        $item = \grade_item::fetch([
            'courseid' => $this->course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $this->assign->get_instance()->id,
            'itemnumber' => 0,
        ]);
        $original = $DB->get_record('grade_grades', ['itemid' => $item->id, 'userid' => $this->student->id], '*', MUST_EXIST);
        $this->assertGreaterThan(0, (float) $original->deductedmark);

        $newassign = $this->backup_and_restore(true);

        $newitem = \grade_item::fetch([
            'courseid' => $newassign->course,
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $newassign->id,
            'itemnumber' => 0,
        ]);
        $restored = $DB->get_record('grade_grades', ['itemid' => $newitem->id, 'userid' => $this->student->id], '*', MUST_EXIST);
        $this->assertEqualsWithDelta((float) $original->rawgrade, (float) $restored->rawgrade, 0.00001);
        $this->assertEqualsWithDelta(0.0, (float) $restored->deductedmark, 0.00001);
    }
}
