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
use report_strathpenalty\local\submission_rows;
use report_strathpenalty\tests\report_fixture;

/**
 * Tests for the activity view of the late submission report.
 *
 * @package    report_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(activity_submissions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(submission_rows::class)]
final class activity_submissions_test extends \advanced_testcase {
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
     * Render the activity view for an assignment as the current user.
     *
     * @param \assign $assign The assignment.
     * @return string HTML.
     */
    private function render_report(\assign $assign): string {
        global $PAGE;
        $PAGE->set_url('/report/strathpenalty/index.php', ['contextid' => $assign->get_context()->id]);
        return system_report_factory::create(activity_submissions::class, $assign->get_context())->output();
    }

    /**
     * Rows are the submitted attempts of this assignment only (D3); drafts are excluded.
     *
     * Pins deviation D3 (report views are scoped to their context).
     *
     * @return void
     */
    public function test_scoped_to_assignment(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $alpha = $generator->create_and_enrol($course, 'student', ['firstname' => 'Alpha', 'lastname' => 'Student']);
        $beta = $generator->create_and_enrol($course, 'student', ['firstname' => 'Beta', 'lastname' => 'Student']);
        $gamma = $generator->create_and_enrol($course, 'student', ['firstname' => 'Gamma', 'lastname' => 'Student']);
        $assign = $this->create_penalty_assignment($course);
        $otherassign = $this->create_penalty_assignment($course);
        $this->submit($assign, $alpha->id, self::$due + DAYSECS);
        $this->submit($assign, $gamma->id, self::$due + DAYSECS, 'draft');
        $this->submit($otherassign, $beta->id, self::$due + DAYSECS);

        $this->setUser($teacher);
        $html = $this->render_report($assign);
        $this->assertStringContainsString('Alpha Student', $html);
        $this->assertStringNotContainsString('Beta Student', $html);
        $this->assertStringNotContainsString('Gamma Student', $html);
    }

    /**
     * A student cannot open the activity view.
     *
     * @return void
     */
    public function test_requires_capability(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $assign = $this->create_penalty_assignment($course);

        $this->setUser($student);
        $this->expectException(report_access_exception::class);
        $this->render_report($assign);
    }

    /**
     * A record kept against an older due date shows "No longer applies" (D9); an active one shows who granted it.
     *
     * @return void
     */
    public function test_history_lapsed_and_active(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher', ['firstname' => 'Terry', 'lastname' => 'Teacher']);
        $student = $generator->create_and_enrol($course, 'student', ['firstname' => 'Sam', 'lastname' => 'Student']);
        $assign = $this->create_penalty_assignment($course);
        $submission = $this->submit($assign, $student->id, self::$due + DAYSECS);
        $olddue = self::$due - DAYSECS;
        $this->create_excircs($submission, ['duedate' => $olddue, 'claimedby' => $student->id, 'timecreated' => $olddue]);
        $this->create_excircs($submission, [
            'source' => 'grant',
            'grantedby' => $teacher->id,
            'timegranted' => self::$due + 2 * DAYSECS,
        ]);

        $this->setUser($teacher);
        $rows = new submission_rows();
        $history = $rows->get_history((int) $submission->id);
        $this->assertCount(2, $history);
        $this->assertEquals('lapsed', $history[0]['state']);
        $format = get_string('strftimedatetime', 'langconfig');
        $lapsed = get_string('history_lapsed', 'report_strathpenalty', (object) [
            'old' => userdate($olddue, $format),
            'current' => userdate(self::$due, $format),
        ]);
        $this->assertContains($lapsed, $history[0]['lines']);
        $this->assertEquals('active', $history[1]['state']);
        $granted = get_string('history_granted', 'report_strathpenalty', (object) [
            'who' => fullname($teacher),
            'when' => userdate(self::$due + 2 * DAYSECS, $format),
        ]);
        $this->assertEquals([$granted], $history[1]['lines']);

        $html = $this->render_report($assign);
        $this->assertStringContainsString(s($lapsed), $html);
        $this->assertStringContainsString(s($granted), $html);
    }

    /**
     * After a purge the staff name is unknown and a claim with claimedby 0 has no "Claimed by" line.
     *
     * @return void
     */
    public function test_history_purged(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $assign = $this->create_penalty_assignment($course);
        $submission = $this->submit($assign, $student->id, self::$due + DAYSECS);
        $this->create_excircs($submission, ['claimedby' => 0, 'timepurged' => self::$due]);
        $this->create_excircs($submission, ['source' => 'grant', 'grantedby' => 0, 'revokedby' => 0,
            'timegranted' => self::$due, 'timerevoked' => self::$due + HOURSECS, 'timepurged' => self::$due]);

        $history = (new submission_rows())->get_history((int) $submission->id);
        $this->assertEquals([], $history[0]['lines']);
        $this->assertEquals('revoked', $history[1]['state']);
        $staff = get_string('staff_unknown', 'local_strathpenalty');
        $this->assertStringContainsString($staff, $history[1]['lines'][0]);
        $this->assertStringContainsString($staff, $history[1]['lines'][1]);
    }

    /**
     * Grant is offered when no record is active, revoke when one is, and neither without the manage capability.
     *
     * Pins deviation L6 (viewing the report is separate from managing exceptional circumstances).
     *
     * @return void
     */
    public function test_actions(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');
        $assign = $this->create_penalty_assignment($course);
        $submission = $this->submit($assign, $student->id, self::$due + DAYSECS);

        $this->setUser($teacher);
        $html = $this->render_report($assign);
        $this->assertStringContainsString('submissionid=' . $submission->id, $html);
        $this->assertStringNotContainsString('excircsid=', $html);

        // A lapsed record is not active: grant is still offered.
        $this->create_excircs($submission, ['duedate' => self::$due - DAYSECS]);
        $html = $this->render_report($assign);
        $this->assertStringContainsString('submissionid=' . $submission->id, $html);
        $this->assertStringNotContainsString('excircsid=', $html);

        $record = $this->create_excircs($submission);
        $html = $this->render_report($assign);
        $this->assertStringContainsString('excircsid=' . $record->id, $html);
        $this->assertStringNotContainsString('submissionid=' . $submission->id, $html);

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability(
            'local/strathpenalty:manageexceptionalcircumstances',
            CAP_PROHIBIT,
            $roleid,
            $assign->get_context()->id,
            true
        );
        // Each real request builds the report afresh; within one test the report manager reuses its instance.
        \core_reportbuilder\manager::reset_caches();
        $html = $this->render_report($assign);
        $this->assertStringNotContainsString('excircsid=', $html);
        $this->assertStringNotContainsString('submissionid=', $html);
    }

    /**
     * Band and marks deducted use the shared helpers.
     *
     * Pins deviation D17 (the report shows the penalty).
     *
     * @return void
     */
    public function test_band_text(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $assign = $this->create_penalty_assignment($course);
        $ontime = $this->submit($assign, $student->id, self::$due - HOURSECS);

        $rows = new submission_rows();
        $this->assertEquals(get_string('status_nopenalty', 'local_strathpenalty'), $rows->band_text((int) $ontime->id));
        $this->assertEquals([], $rows->get_deductions((int) $ontime->id));
    }
}
