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

namespace report_strathpenalty;

use core_reportbuilder\system_report_factory;
use local_strathpenalty\local\identity\anonymity;
use local_strathpenalty\tests\blind_marking_fixture;
use PHPUnit\Framework\Attributes\CoversClass;
use report_strathpenalty\local\action_controller;
use report_strathpenalty\reportbuilder\local\systemreports\activity_submissions;
use report_strathpenalty\reportbuilder\local\systemreports\course_summary;
use report_strathpenalty\reportbuilder\local\systemreports\user_submissions;
use report_strathpenalty\tests\report_fixture;

/**
 * Blind marking in the late reports (ticket 29): every surface that shows a student, for a user who is a teacher
 * (mod/assign:viewblinddetails prohibited) and a class administrator (allowed). Hidden by default; shown after switching
 * to the class administrator role; shown once identities are revealed.
 *
 * Pins deviation L28 (identities hidden on blind-marked assignments as in the grading table).
 *
 * @package    report_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(activity_submissions::class)]
#[CoversClass(course_summary::class)]
#[CoversClass(user_submissions::class)]
#[CoversClass(action_controller::class)]
#[CoversClass(local\submission_rows::class)]
#[CoversClass(local\lateness::class)]
final class blind_marking_test extends \advanced_testcase {
    use blind_marking_fixture;
    use report_fixture;

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass A late student. */
    private \stdClass $student;

    /** @var \assign The blind-marked assignment. */
    private \assign $blind;

    /** @var \assign An assignment without blind marking. */
    private \assign $open;

    /** @var \stdClass The student's submission to the blind assignment. */
    private \stdClass $blindsubmission;

    /** @var \stdClass The teacher who is also a class administrator. */
    private \stdClass $dual;

    #[\Override]
    protected function setUp(): void {
        global $PAGE;
        parent::setUp();
        $this->resetAfterTest();
        $PAGE->set_url('/report/strathpenalty/index.php');
        $this->enable_penalties();
        $this->set_up_blind_roles();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->student = $generator->create_and_enrol($this->course, 'student',
            ['firstname' => 'Alpha', 'lastname' => 'Hidden']);
        $this->blind = $this->create_penalty_assignment($this->course, ['name' => 'Blind essay', 'blindmarking' => 1]);
        $this->open = $this->create_penalty_assignment($this->course, ['name' => 'Open essay']);
        $this->blindsubmission = $this->submit($this->blind, (int) $this->student->id, self::$due + DAYSECS);
        $this->submit($this->open, (int) $this->student->id, self::$due + DAYSECS);
        $this->dual = $this->create_dual_role_user($this->course);
        anonymity::reset_caches();
    }

    /**
     * Render the activity view of the blind assignment as the current user.
     *
     * @return string HTML.
     */
    private function render_activity(): string {
        global $PAGE;
        $context = $this->blind->get_context();
        $PAGE->set_url('/report/strathpenalty/index.php', ['contextid' => $context->id]);
        \core_reportbuilder\manager::reset_caches();
        return system_report_factory::create(activity_submissions::class, $context)->output();
    }

    /**
     * The student's participant number on the blind assignment.
     *
     * @return string
     */
    private function label(): string {
        return anonymity::anonymous_label($this->blind->get_course_module(), (int) $this->student->id);
    }

    /**
     * Surface 1: the activity view shows the participant number, unlinked, with no name sorting or name filter.
     */
    public function test_activity_view_name(): void {
        $this->setUser($this->dual);
        \core_reportbuilder\manager::reset_caches();
        $report = system_report_factory::create(activity_submissions::class, $this->blind->get_context());
        $this->assertFalse($report->get_column('submission:name')->get_is_sortable());
        $this->assertArrayNotHasKey('user:fullname', $report->get_filters());

        $html = $this->render_activity();
        $this->assertStringNotContainsString('Alpha Hidden', $html);
        $this->assertStringContainsString($this->label(), $html);
        $this->assertStringNotContainsString('user/view.php?id=' . $this->student->id, $html);

        $this->switch_to_class_administrator($this->dual, $this->course);
        $this->assertStringContainsString('Alpha Hidden', $this->render_activity());

        $this->setUser($this->dual);
        $this->reveal_identities((int) $this->blind->get_instance()->id);
        \core_reportbuilder\manager::reset_caches();
        $report = system_report_factory::create(activity_submissions::class, $this->blind->get_context());
        $this->assertTrue($report->get_column('submission:name')->get_is_sortable());
        $this->assertStringContainsString('Alpha Hidden', $this->render_activity());
    }

    /**
     * Surface 1: the claimant in the exceptional circumstances history is the participant number.
     */
    public function test_activity_view_claimant(): void {
        $this->create_excircs($this->blindsubmission, ['source' => 'claim']);

        $this->setUser($this->dual);
        $html = $this->render_activity();
        $this->assertStringContainsString(get_string('history_claimed', 'report_strathpenalty',
            (object) ['who' => $this->label(), 'when' => '']), $html);
        $this->assertStringNotContainsString('Alpha Hidden', $html);

        $this->switch_to_class_administrator($this->dual, $this->course);
        $this->assertStringContainsString('Alpha Hidden', $this->render_activity());
    }

    /**
     * Surface 1: team rows keep the group name (as the grading table does) and list members by participant number.
     */
    public function test_activity_view_team_members(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $team = $this->create_penalty_assignment($this->course, ['name' => 'Team essay', 'blindmarking' => 1,
            'teamsubmission' => 1, 'preventsubmissionnotingroup' => 0]);
        $group = $generator->create_group(['courseid' => $this->course->id, 'name' => 'Red team']);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $this->student->id]);
        $submission = $team->get_group_submission((int) $this->student->id, (int) $group->id, true);
        $DB->update_record('assign_submission', (object) ['id' => $submission->id, 'status' => 'submitted',
            'timemodified' => self::$due + DAYSECS]);
        // Members are listed with their deduction once graded.
        $DB->insert_record('assign_grades', (object) ['assignment' => $team->get_instance()->id,
            'userid' => $this->student->id, 'attemptnumber' => 0, 'grade' => 70, 'grader' => 2,
            'timecreated' => self::$due + 2 * DAYSECS, 'timemodified' => self::$due + 2 * DAYSECS]);

        $this->setUser($this->dual);
        $context = $team->get_context();
        $html = system_report_factory::create(activity_submissions::class, $context)->output();
        $this->assertStringContainsString('Red team', $html);
        $this->assertStringContainsString(
            anonymity::anonymous_label($team->get_course_module(), (int) $this->student->id), $html);
        $this->assertStringNotContainsString('Alpha Hidden', $html);
    }

    /**
     * Surfaces 1 and 5: the activity view download follows the screen.
     */
    public function test_activity_view_download(): void {
        $this->setUser($this->dual);
        $rows = $this->download_rows(activity_submissions::class, $this->blind->get_context());
        $this->assertCount(1, $rows);
        $this->assertSame($this->label(), $rows[0]['submission:name']);
        $this->assertStringNotContainsString('Alpha Hidden', implode(' ', $rows[0]));

        $this->switch_to_class_administrator($this->dual, $this->course);
        $rows = $this->download_rows(activity_submissions::class, $this->blind->get_context());
        $this->assertSame('Alpha Hidden', $rows[0]['submission:name']);
    }

    /**
     * Surface 2: grant and revoke confirmation and result messages use the participant number.
     */
    public function test_grant_and_revoke_messages(): void {
        $context = $this->blind->get_context();
        $this->setUser($this->dual);
        $controller = action_controller::create('grant', $context, (int) $this->blindsubmission->id);
        $this->assertSame($this->label(), $controller->get_subject_name());
        $messages = $controller->process((object) ['categoryid' => 0], (int) $this->dual->id);
        $this->assertSame(get_string('grant_success', 'report_strathpenalty', $this->label()), $messages[0][0]);

        $record = \local_strathpenalty\local\excircs\excircs_api::history((int) $this->blindsubmission->id)[0];
        $controller = action_controller::create('revoke', $context, (int) $record->id);
        $this->assertSame($this->label(), $controller->get_subject_name());

        $this->switch_to_class_administrator($this->dual, $this->course);
        $controller = action_controller::create('revoke', $context, (int) $record->id);
        $this->assertSame('Alpha Hidden', $controller->get_subject_name());

        $this->setUser($this->dual);
        $this->reveal_identities((int) $this->blind->get_instance()->id);
        $controller = action_controller::create('revoke', $context, (int) $record->id);
        $this->assertSame('Alpha Hidden', $controller->get_subject_name());
    }

    /**
     * Surfaces 3 and 5: the course view leaves the blind assignment out of the count and the list, on screen and in
     * the download.
     */
    public function test_course_summary(): void {
        $coursecontext = \context_course::instance($this->course->id);
        $blindcontextid = $this->blind->get_context()->id;
        $opencontextid = $this->open->get_context()->id;

        $this->setUser($this->dual);
        \core_reportbuilder\manager::reset_caches();
        $html = system_report_factory::create(course_summary::class, $coursecontext)->output();
        $this->assertStringNotContainsString('contextid=' . $blindcontextid, $html);
        $this->assertStringContainsString('contextid=' . $opencontextid, $html);
        $row = $this->student_row($this->download_rows(course_summary::class, $coursecontext));
        $this->assertSame('1', $row['lateness:latecount']);
        $this->assertStringNotContainsString('Blind essay', $row['lateness:assignments']);
        $this->assertStringContainsString('Open essay', $row['lateness:assignments']);

        $this->switch_to_class_administrator($this->dual, $this->course);
        \core_reportbuilder\manager::reset_caches();
        $html = system_report_factory::create(course_summary::class, $coursecontext)->output();
        $this->assertStringContainsString('contextid=' . $blindcontextid, $html);
        $row = $this->student_row($this->download_rows(course_summary::class, $coursecontext));
        $this->assertSame('2', $row['lateness:latecount']);

        $this->setUser($this->dual);
        $this->reveal_identities((int) $this->blind->get_instance()->id);
        $row = $this->student_row($this->download_rows(course_summary::class, $coursecontext));
        $this->assertSame('2', $row['lateness:latecount']);
    }

    /**
     * Surfaces 4 and 5: the cross-course view leaves out the blind assignment's rows, checked in the module context
     * despite the viewer's system capability.
     */
    public function test_user_view(): void {
        global $DB;
        $managerroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        role_assign($managerroleid, $this->dual->id, \context_system::instance()->id);
        accesslib_clear_all_caches_for_unit_testing();
        $system = \context_system::instance();
        $parameters = ['userid' => (int) $this->student->id];

        $this->setUser($this->dual);
        $this->assertTrue(has_capability('local/strathpenalty:viewalllatesubmissionreports', $system));
        $assignments = array_column($this->download_rows(user_submissions::class, $system, $parameters),
            'submission:assignment');
        $this->assertSame(['Open essay'], $assignments);
        \core_reportbuilder\manager::reset_caches();
        $html = system_report_factory::create(user_submissions::class, $system, '', '', 0, $parameters)->output();
        $this->assertStringNotContainsString('Blind essay', $html);

        $this->switch_to_class_administrator($this->dual, $this->course);
        $assignments = array_column($this->download_rows(user_submissions::class, $system, $parameters),
            'submission:assignment');
        $this->assertEqualsCanonicalizing(['Open essay', 'Blind essay'], $assignments);

        $this->setUser($this->dual);
        $this->reveal_identities((int) $this->blind->get_instance()->id);
        $assignments = array_column($this->download_rows(user_submissions::class, $system, $parameters),
            'submission:assignment');
        $this->assertEqualsCanonicalizing(['Open essay', 'Blind essay'], $assignments);
    }

    /**
     * The student's row of the course view download.
     *
     * @param array $rows Download rows.
     * @return array
     */
    private function student_row(array $rows): array {
        foreach ($rows as $row) {
            if (str_contains($row['lateness:name'], 'Alpha Hidden')) {
                return $row;
            }
        }
        $this->fail('The student has no row.');
    }
}
