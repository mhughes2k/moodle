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

namespace report_strathpenalty\reportbuilder\datasource;

use core_reportbuilder\exception\source_unavailable_exception;
use core_reportbuilder\local\helpers\audience;
use core_reportbuilder\manager;
use core_reportbuilder\tests\core_reportbuilder_testcase;
use local_strathpenalty\tests\blind_marking_fixture;

/**
 * Tests for the late submissions custom report source.
 *
 * @package    report_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(late_submissions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_strathpenalty\reportbuilder\local\entities\late_submission::class)]
final class late_submissions_test extends core_reportbuilder_testcase {
    use blind_marking_fixture;

    /**
     * Create a course with an assignment, a teacher and two students, each student with a snapshot and a grade.
     *
     * The first student's grade has the penalty applied (deductedmark 10); the second student's grade was overridden by
     * a teacher (overridden set, gradebook deduction 0) while the snapshot still holds the calculated deduction.
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: \stdClass, 3: \stdClass, 4: \stdClass} Course, assignment, teacher,
     *     first student, second student.
     */
    private function create_fixture(): array {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student', ['firstname' => 'Ann']);
        $otherstudent = $generator->create_and_enrol($course, 'student', ['firstname' => 'Bob']);
        $assign = $generator->create_module('assign', ['course' => $course->id, 'name' => 'Essay', 'grade' => 100]);
        $gradeitem = \grade_item::fetch([
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $assign->id,
            'itemnumber' => 0,
            'courseid' => $course->id,
        ]);

        $localgenerator = $generator->get_plugin_generator('local_strathpenalty');
        foreach ([[$student, 0, 0], [$otherstudent, 1, 0]] as [$user, $overridden, $gradebookdeduction]) {
            $submission = $DB->get_record('assign_submission', ['assignment' => $assign->id, 'userid' => $user->id]);
            $submissionid = $submission ? (int) $submission->id : (int) $DB->insert_record('assign_submission', (object) [
                'assignment' => $assign->id,
                'userid' => $user->id,
                'status' => 'submitted',
                'timecreated' => 1760000000,
                'timemodified' => 1760100000,
                'attemptnumber' => 0,
                'latest' => 1,
            ]);
            $localgenerator->create_snapshot([
                'assignid' => $assign->id,
                'userid' => $user->id,
                'submissionid' => $submissionid,
                'duedate' => 1760000400,
                'submissiontime' => 1760100000,
                'bandpercentage' => 20,
                'gradebefore' => 70,
                'grademax' => 100,
                'gradepass' => 40,
                'deductedmark' => 10,
                'effectivepercent' => 10,
            ]);
            $DB->insert_record('grade_grades', (object) [
                'itemid' => $gradeitem->id,
                'userid' => $user->id,
                'rawgrade' => 70,
                'finalgrade' => $overridden ? 75 : 60,
                'deductedmark' => $overridden ? $gradebookdeduction : 10,
                'overridden' => $overridden ? 1760200000 : 0,
            ]);
        }
        return [$course, $assign, $teacher, $student, $otherstudent];
    }

    /**
     * The source is only available to holders of viewalllatesubmissionreports at system level.
     *
     * Pins deviation L27 (the datasource is for managers only).
     *
     * @return void
     */
    public function test_is_available(): void {
        $this->resetAfterTest();
        [, , $teacher] = $this->create_fixture();

        $this->setUser($teacher);
        $this->assertFalse(late_submissions::is_available());

        $this->setAdminUser();
        $this->assertTrue(late_submissions::is_available());

        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id, \context_system::instance()->id);
        $this->setUser($manager);
        $this->assertTrue(late_submissions::is_available());
    }

    /**
     * A custom report on the source (author or audience viewer) is unavailable to a teacher.
     *
     * Pins deviation L27 (the datasource is for managers only).
     *
     * @return void
     */
    public function test_report_unavailable_for_teacher(): void {
        $this->resetAfterTest();
        [, , $teacher] = $this->create_fixture();

        $this->setAdminUser();
        $report = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder')
            ->create_report(['name' => 'Late', 'source' => late_submissions::class, 'default' => 1]);

        $this->setUser($teacher);
        $this->expectException(source_unavailable_exception::class);
        manager::get_report_from_persistent($report);
    }

    /**
     * Being in a report's audience does not get round the system capability: the source stays unavailable (ticket 17).
     *
     * Pins deviation L27 (the datasource is for managers only).
     *
     * @return void
     */
    public function test_report_unavailable_for_teacher_in_audience(): void {
        $this->resetAfterTest();
        [, , $teacher] = $this->create_fixture();

        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $report = $generator->create_report(['name' => 'Late', 'source' => late_submissions::class, 'default' => 1]);
        $generator->create_audience([
            'reportid' => $report->get('id'),
            'classname' => \core_reportbuilder\reportbuilder\audience\manual::class,
            'configdata' => ['users' => [$teacher->id]],
        ]);
        audience::purge_caches();

        // The teacher is in the audience, so the report is listed for them...
        $this->assertContains((int) $report->get('id'), array_map('intval', audience::user_reports_list((int) $teacher->id)));

        // ...but the source refuses to load without the system capability.
        $this->setUser($teacher);
        $this->expectException(source_unavailable_exception::class);
        manager::get_report_from_persistent($report);
    }

    /**
     * The datasource offers no exceptional circumstances column, filter or condition, so custom reports cannot include them.
     *
     * Pins deviation L26 (custom reports cannot include exceptional circumstances).
     *
     * @return void
     */
    public function test_no_exceptional_circumstances_fields(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $report = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder')
            ->create_report(['name' => 'Late', 'source' => late_submissions::class, 'default' => 0]);
        $source = manager::get_report_from_persistent($report);

        $names = array_merge(
            array_keys($source->get_columns()),
            array_keys($source->get_filters()),
            array_keys($source->get_conditions()),
        );
        $this->assertNotEmpty($names);
        foreach ($names as $name) {
            $this->assertDoesNotMatchRegularExpression('/excirc|exceptional|claim|grant|revoke|categor/i', $name);
        }
    }

    /**
     * Calculated deduction (snapshot) versus marks deducted (gradebook) and the overridden flag.
     *
     * Pins deviation L15 (Report builder datasource with a marks-deducted column).
     *
     * @return void
     */
    public function test_columns(): void {
        $this->resetAfterTest();
        [, , , $student, $otherstudent] = $this->create_fixture();
        $this->setAdminUser();

        $rbgenerator = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $report = $rbgenerator->create_report(['name' => 'Late', 'source' => late_submissions::class, 'default' => 0]);
        foreach (
            [
            'user:fullname',
            'late_submission:assignmentname',
            'late_submission:band',
            'late_submission:markbefore',
            'late_submission:calculateddeduction',
            'late_submission:marksdeducted',
            'late_submission:overridden',
            'late_submission:effectivepenalty',
            ] as $uniqueidentifier
        ) {
            $rbgenerator->create_column(['reportid' => $report->get('id'), 'uniqueidentifier' => $uniqueidentifier,
                'sortenabled' => $uniqueidentifier === 'user:fullname']);
        }

        $content = $this->get_custom_report_content($report->get('id'));
        $this->assertEquals([
            [fullname($student), 'Essay', '20% penalty', '70.00', '10.00', '10.00', 'No', '10%'],
            [fullname($otherstudent), 'Essay', '20% penalty', '70.00', '10.00', '0.00', 'Yes', '10%'],
        ], array_map('array_values', $content));
    }

    /**
     * The default report shows only snapshots with a band above 0.
     *
     * Pins deviation L15 (Report builder datasource).
     *
     * @return void
     */
    public function test_default_condition_band(): void {
        global $DB;
        $this->resetAfterTest();
        [, $assign, , $student] = $this->create_fixture();
        $this->setAdminUser();

        $DB->set_field('local_strathpenalty_snapshot', 'bandpercentage', 0, ['assignid' => $assign->id, 'userid' => $student->id]);
        $report = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder')
            ->create_report(['name' => 'Late', 'source' => late_submissions::class, 'default' => 1]);

        $content = $this->get_custom_report_content($report->get('id'));
        $this->assertCount(1, $content);
    }

    /**
     * Stress test the source columns.
     *
     * @return void
     */
    public function test_stress_datasource(): void {
        if (!PHPUNIT_LONGTEST) {
            $this->markTestSkipped('PHPUNIT_LONGTEST is not defined');
        }
        $this->resetAfterTest();
        $this->create_fixture();
        $this->setAdminUser();

        $this->datasource_stress_test_columns(late_submissions::class);
        $this->datasource_stress_test_columns_aggregation(late_submissions::class);
        $this->datasource_stress_test_conditions(late_submissions::class, 'late_submission:assignmentname');
    }

    /**
     * Rows of a blind-marked assignment are left out for a viewer who may not de-anonymise it, checked in the module
     * context whatever their system role; shown after switching to the class administrator role and after reveal.
     *
     * Pins deviation L28 (identities hidden on blind-marked assignments as in the grading table).
     *
     * @return void
     */
    public function test_blind_marking(): void {
        global $DB;
        $this->resetAfterTest();
        $this->set_up_blind_roles();
        [$course, $assign] = $this->create_fixture();
        $DB->set_field('assign', 'blindmarking', 1, ['id' => $assign->id]);
        $open = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'name' => 'Open', 'grade' => 100]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_snapshot([
            'assignid' => $open->id, 'userid' => $student->id, 'submissionid' => 0, 'bandpercentage' => 10,
            'grademax' => 100, 'gradebefore' => 70, 'deductedmark' => 10, 'effectivepercent' => 10,
        ]);
        $dual = $this->create_dual_role_user($course);
        $managerroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        role_assign($managerroleid, $dual->id, \context_system::instance()->id);
        accesslib_clear_all_caches_for_unit_testing();
        \local_strathpenalty\local\identity\anonymity::reset_caches();

        $rbgenerator = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $this->setAdminUser();
        $report = $rbgenerator->create_report(['name' => 'Late', 'source' => late_submissions::class, 'default' => 0]);
        $rbgenerator->create_column(['reportid' => $report->get('id'), 'uniqueidentifier' => 'late_submission:assignmentname']);

        $this->setUser($dual);
        $names = array_column(array_map('array_values', $this->get_custom_report_content($report->get('id'))), 0);
        $this->assertSame(['Open'], $names);

        $this->switch_to_class_administrator($dual, $course);
        manager::reset_caches();
        $names = array_column(array_map('array_values', $this->get_custom_report_content($report->get('id'))), 0);
        $this->assertEqualsCanonicalizing(['Essay', 'Essay', 'Open'], $names);

        $this->setUser($dual);
        $this->reveal_identities((int) $assign->id);
        manager::reset_caches();
        $names = array_column(array_map('array_values', $this->get_custom_report_content($report->get('id'))), 0);
        $this->assertEqualsCanonicalizing(['Essay', 'Essay', 'Open'], $names);
    }
}
