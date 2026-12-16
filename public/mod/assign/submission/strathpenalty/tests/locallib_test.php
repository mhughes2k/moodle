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
 * Tests for the Late submission assignment submission subplugin.
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace assignsubmission_strathpenalty;

use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\stepchange\late_restore;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/mod/assign/submission/strathpenalty/locallib.php');

/**
 * Tests for assign_submission_strathpenalty (DESIGN 8.1).
 *
 * @package    assignsubmission_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\assign_submission_strathpenalty::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\summary::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\staff_summary::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\detail::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(form\claim_form::class)]
final class locallib_test extends \advanced_testcase {
    /** @var int Due date used by the tests (Thursday 9 October 2025, 10:00 Europe/London). */
    private const DUE = 1760000400;

    /** @var int One hour. */
    private const HOUR = 3600;

    /**
     * Enable penalties, set the time zone and reset the calendar cache.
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
        $this->mock_clock_with_frozen(self::DUE + 3 * self::HOUR);
    }

    /**
     * Create a course, an assignment and enrolled users.
     *
     * @param array $settings Extra assignment settings.
     * @return array{0: \stdClass, 1: \assign, 2: \stdClass, 3: \stdClass, 4: \stdClass} Course, assign, student,
     *     second student, teacher.
     */
    private function create_assignment(array $settings = []): array {
        global $PAGE;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $otherstudent = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $instance = $generator->create_module('assign', array_merge([
            'course' => $course->id,
            'duedate' => self::DUE,
            'gradepenalty' => 1,
            'grade' => 100,
        ], $settings));
        $assign = $this->get_assign((int) $instance->id);
        $PAGE->set_url(new \moodle_url('/mod/assign/view.php', ['id' => $assign->get_course_module()->id]));
        return [$course, $assign, $student, $otherstudent, $teacher];
    }

    /**
     * A fresh assign object.
     *
     * @param int $assignid Assignment id.
     * @return \assign
     */
    private function get_assign(int $assignid): \assign {
        [$course, $cm] = get_course_and_cm_from_instance($assignid, 'assign');
        return new \assign(\context_module::instance($cm->id), $cm, $course);
    }

    /**
     * The plugin instance for an assignment.
     *
     * @param \assign $assign The assignment.
     * @return \assign_submission_strathpenalty
     */
    private function get_plugin(\assign $assign): \assign_submission_strathpenalty {
        $plugin = $assign->get_submission_plugin_by_type('strathpenalty');
        $this->assertInstanceOf(\assign_submission_strathpenalty::class, $plugin);
        return $plugin;
    }

    /**
     * Create an individual submission row with a status and a submission time.
     *
     * @param \assign $assign The assignment.
     * @param int $userid The student.
     * @param int $timemodified The submission time.
     * @param string $status The submission status.
     * @return \stdClass The fresh assign_submission row.
     */
    private function make_submission(
        \assign $assign,
        int $userid,
        int $timemodified,
        string $status = ASSIGN_SUBMISSION_STATUS_SUBMITTED,
    ): \stdClass {
        global $DB;
        $submission = $assign->get_user_submission($userid, true);
        $DB->update_record('assign_submission', (object) [
            'id' => $submission->id,
            'status' => $status,
            'timemodified' => $timemodified,
        ]);
        return $DB->get_record('assign_submission', ['id' => $submission->id], '*', MUST_EXIST);
    }

    /**
     * Create a group submission with status submitted.
     *
     * @param \assign $assign The assignment.
     * @param int $userid A member of the group.
     * @param int $groupid The group.
     * @param int $timemodified The submission time.
     * @return \stdClass The fresh assign_submission row.
     */
    private function make_group_submission(\assign $assign, int $userid, int $groupid, int $timemodified): \stdClass {
        global $DB;
        $submission = $assign->get_group_submission($userid, $groupid, true);
        $DB->update_record('assign_submission', (object) [
            'id' => $submission->id,
            'status' => ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            'timemodified' => $timemodified,
        ]);
        return $DB->get_record('assign_submission', ['id' => $submission->id], '*', MUST_EXIST);
    }

    /**
     * Create a category.
     *
     * @param array $record Overrides.
     * @return \stdClass The category record.
     */
    private function make_category(array $record = []): \stdClass {
        return $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_category($record);
    }

    /**
     * Render the summary of a submission as a user.
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $submission The submission.
     * @param \stdClass $user The viewer.
     * @return string
     */
    private function summary_as(\assign $assign, \stdClass $submission, \stdClass $user): string {
        $this->setUser($user);
        $showviewlink = true;
        $html = $this->get_plugin($assign)->view_summary($submission, $showviewlink);
        $this->assertFalse($showviewlink);
        return $html;
    }

    /**
     * The fixed overrides.
     *
     * @return void
     */
    public function test_fixed_overrides(): void {
        [, $assign] = $this->create_assignment();
        $plugin = $this->get_plugin($assign);
        $this->assertSame(get_string('pluginname', 'assignsubmission_strathpenalty'), $plugin->get_name());
        $this->assertTrue($plugin->is_enabled());
        $this->assertFalse($plugin->is_configurable());
        $this->assertFalse($plugin->allow_submissions());
        $this->assertTrue($plugin->is_empty(new \stdClass()));
        $this->assertTrue($plugin->submission_is_empty(new \stdClass()));
        $this->assertSame([], $plugin->get_config_for_external());
        $this->assertTrue($plugin->has_user_summary());
    }

    /**
     * Student view of a late submission: status, strip with the current band, details link, no staff line.
     *
     * @return void
     */
    public function test_view_summary_student(): void {
        [, $assign, $student] = $this->create_assignment();
        // Two hours late: first band (10%), strip segment 1.
        $submission = $this->make_submission($assign, (int) $student->id, self::DUE + 2 * self::HOUR);

        $html = $this->summary_as($assign, $submission, $student);
        $this->assertStringContainsString('data-region="strathpenalty-summary"', $html);
        $this->assertStringContainsString(get_string('status_band', 'local_strathpenalty', 10), $html);
        $this->assertStringContainsString('data-region="strathpenalty-strip"', $html);
        $this->assertMatchesRegularExpression('/data-band-index="1"\s+data-current="1"/', $html);
        $this->assertSame(1, substr_count($html, 'data-current="1"'));
        $this->assertStringContainsString('action=viewpluginassignsubmission', $html);
        $this->assertStringNotContainsString('data-region="strathpenalty-staff-summary"', $html);
        $this->assertStringNotContainsString('data-region="strathpenalty-notaccurate"', $html);
    }

    /**
     * S4: each attempt in the submission history shows its own late penalty status, from its own submission time.
     *
     * @return void
     */
    public function test_view_summary_previous_attempt(): void {
        global $DB;
        [, $assign, $student] = $this->create_assignment([
            'attemptreopenmethod' => ASSIGN_ATTEMPT_REOPEN_METHOD_MANUAL,
            'maxattempts' => -1,
        ]);
        // Attempt 0: two hours late (10%).
        $first = $this->make_submission($assign, (int) $student->id, self::DUE + 2 * self::HOUR);
        // Attempt 1: a day and six hours late, past the first working-day boundary (15%).
        $DB->set_field('assign_submission', 'latest', 0, ['id' => $first->id]);
        $secondid = $DB->insert_record('assign_submission', (object) [
            'assignment' => $assign->get_instance()->id,
            'userid' => $student->id,
            'groupid' => 0,
            'attemptnumber' => 1,
            'latest' => 1,
            'status' => ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            'timecreated' => self::DUE + 30 * self::HOUR,
            'timemodified' => self::DUE + 30 * self::HOUR,
        ]);
        $second = $DB->get_record('assign_submission', ['id' => $secondid], '*', MUST_EXIST);

        $assign = $this->get_assign((int) $assign->get_instance()->id);
        $firsthtml = $this->summary_as($assign, $first, $student);
        $secondhtml = $this->summary_as($assign, $second, $student);
        $this->assertStringContainsString(get_string('status_band', 'local_strathpenalty', 10), $firsthtml);
        $this->assertStringNotContainsString(get_string('status_band', 'local_strathpenalty', 15), $firsthtml);
        $this->assertStringContainsString(get_string('status_band', 'local_strathpenalty', 15), $secondhtml);
    }

    /**
     * Staff view of the same submission: one line with the exceptional circumstances state, no strip or claim form.
     *
     * @return void
     */
    public function test_view_summary_staff(): void {
        [, $assign, $student, , $teacher] = $this->create_assignment();
        $this->make_category(['name' => 'Illness']);
        $submission = $this->make_submission($assign, (int) $student->id, self::DUE + 2 * self::HOUR);

        $html = $this->summary_as($assign, $submission, $teacher);
        $this->assertStringContainsString('data-region="strathpenalty-staff-summary"', $html);
        $this->assertStringContainsString(get_string('status_band', 'local_strathpenalty', 10), $html);
        $this->assertStringContainsString(get_string('staff_excircs_none', 'assignsubmission_strathpenalty'), $html);
        $this->assertStringNotContainsString('data-region="strathpenalty-strip"', $html);
        $this->assertStringNotContainsString('data-region="strathpenalty-claim"', $html);
    }

    /**
     * Staff lines for a claim, a grant with a category and a grant without one.
     *
     * @return void
     */
    public function test_view_summary_staff_excircs_lines(): void {
        global $DB;
        [$course, $assign, $student, $otherstudent, $teacher] = $this->create_assignment();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        $category = $this->make_category(['name' => 'Illness']);
        $submission = $this->make_submission($assign, (int) $student->id, self::DUE + 2 * self::HOUR);
        $othersubmission = $this->make_submission($assign, (int) $otherstudent->id, self::DUE + 2 * self::HOUR);

        $generator->create_excircs([
            'submissionid' => $submission->id,
            'duedate' => self::DUE,
            'categoryid' => $category->id,
            'source' => 'claim',
        ]);
        $html = $this->summary_as($assign, $submission, $teacher);
        $this->assertStringContainsString(
            get_string('staff_excircs_claimed', 'assignsubmission_strathpenalty', 'Illness'),
            $html,
        );
        // The claim waives the penalty inside the four-hour window.
        $this->assertStringContainsString(get_string('status_nopenalty', 'local_strathpenalty'), $html);

        $grant = $generator->create_excircs([
            'submissionid' => $othersubmission->id,
            'duedate' => self::DUE,
            'categoryid' => $category->id,
            'source' => 'grant',
            'grantedby' => $teacher->id,
            'timegranted' => self::DUE,
        ]);
        $html = $this->summary_as($assign, $othersubmission, $teacher);
        $this->assertStringContainsString(
            get_string('staff_excircs_granted', 'assignsubmission_strathpenalty', [
                'category' => 'Illness',
                'granter' => fullname($teacher),
            ]),
            $html,
        );

        // Without a category and with a purged granter.
        $DB->update_record('local_strathpenalty_excircs', (object) ['id' => $grant->id, 'categoryid' => null, 'grantedby' => 0]);
        $html = $this->summary_as($assign, $othersubmission, $teacher);
        $this->assertStringContainsString(
            get_string(
                'staff_excircs_granted_nocategory',
                'assignsubmission_strathpenalty',
                get_string('staff_unknown', 'local_strathpenalty'),
            ),
            $html,
        );
    }

    /**
     * The claim form shows only for the submitter, inside the window, with a visible category.
     *
     * Pins deviation D11 (the claim form is only for the submitting student).
     *
     * @return void
     */
    public function test_claim_form_only_for_submitter(): void {
        [, $assign, $student, $otherstudent, $teacher] = $this->create_assignment();
        $this->make_category();
        $submission = $this->make_submission($assign, (int) $student->id, self::DUE + 2 * self::HOUR);
        $formid = 'strathpenaltyclaim_' . $submission->id;

        $html = $this->summary_as($assign, $submission, $student);
        $this->assertStringContainsString('data-region="strathpenalty-claim"', $html);
        $this->assertStringContainsString('id="' . $formid . '"', $html);

        foreach ([$otherstudent, $teacher] as $viewer) {
            $html = $this->summary_as($assign, $submission, $viewer);
            $this->assertStringNotContainsString($formid, $html);
        }

        // Outside the window: no form.
        $this->mock_clock_with_frozen(self::DUE + 5 * self::HOUR);
        $html = $this->summary_as($assign, $submission, $student);
        $this->assertStringNotContainsString($formid, $html);
    }

    /**
     * No visible category means no claim form.
     *
     * @return void
     */
    public function test_claim_form_hidden_without_categories(): void {
        [, $assign, $student] = $this->create_assignment();
        $this->make_category(['visible' => 0]);
        $submission = $this->make_submission($assign, (int) $student->id, self::DUE + 2 * self::HOUR);
        $html = $this->summary_as($assign, $submission, $student);
        $this->assertStringNotContainsString('data-region="strathpenalty-claim"', $html);
    }

    /**
     * Team submission: a member gets student mode and the claim form; a non-member gets staff mode.
     *
     * Pins deviation D11 (the claim form is offered to team members).
     *
     * @return void
     */
    public function test_claim_form_for_team_member(): void {
        [$course, $assign, $member, $outsider] = $this->create_assignment([
            'teamsubmission' => 1,
            'preventsubmissionnotingroup' => 0,
        ]);
        $this->make_category();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        $othergroup = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $othergroup->id, 'userid' => $outsider->id]);
        $assign = $this->get_assign((int) $assign->get_instance()->id);
        $submission = $this->make_group_submission($assign, (int) $member->id, (int) $group->id, self::DUE + self::HOUR);

        $html = $this->summary_as($assign, $submission, $member);
        $this->assertStringContainsString('data-region="strathpenalty-summary"', $html);
        $this->assertStringContainsString('strathpenaltyclaim_' . $submission->id, $html);

        $html = $this->summary_as($assign, $submission, $outsider);
        $this->assertStringContainsString('data-region="strathpenalty-staff-summary"', $html);
        $this->assertStringNotContainsString('strathpenaltyclaim_', $html);
    }

    /**
     * A user override without a due date disables penalties for that student: help icon, no strip, no link.
     *
     * Pins deviation L8 (with Grade penalty = No students see nothing).
     *
     * @return void
     */
    public function test_view_summary_disabled(): void {
        global $DB;
        [, $assign, $student] = $this->create_assignment();
        $DB->insert_record('assign_overrides', (object) [
            'assignid' => $assign->get_instance()->id,
            'userid' => $student->id,
            'duedate' => 0,
        ]);
        $assign = $this->get_assign((int) $assign->get_instance()->id);
        $submission = $this->make_submission($assign, (int) $student->id, self::DUE + 2 * self::HOUR);

        $html = $this->summary_as($assign, $submission, $student);
        $this->assertStringContainsString(get_string('status_disabled', 'local_strathpenalty'), $html);
        $this->assertStringNotContainsString('data-region="strathpenalty-strip"', $html);
        $this->assertStringNotContainsString('action=viewpluginassignsubmission', $html);
        $this->assertStringNotContainsString('data-region="strathpenalty-timeline"', $this->get_plugin($assign)->view($submission));
    }

    /**
     * Inconsistent team due dates show the not-accurate badge (student and staff).
     *
     * @return void
     */
    public function test_view_summary_not_accurate(): void {
        global $DB;
        [$course, $assign, $member, $secondmember, $teacher] = $this->create_assignment([
            'teamsubmission' => 1,
            'preventsubmissionnotingroup' => 0,
        ]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $secondmember->id]);
        $DB->insert_record('assign_overrides', (object) [
            'assignid' => $assign->get_instance()->id,
            'userid' => $secondmember->id,
            'duedate' => self::DUE + DAYSECS,
        ]);
        $assign = $this->get_assign((int) $assign->get_instance()->id);
        $submission = $this->make_group_submission($assign, (int) $member->id, (int) $group->id, self::DUE + self::HOUR);

        foreach ([$member, $teacher] as $viewer) {
            $html = $this->summary_as($assign, $submission, $viewer);
            $this->assertStringContainsString('data-region="strathpenalty-notaccurate"', $html);
            $this->assertStringContainsString(get_string('notaccurate', 'local_strathpenalty'), $html);
        }
    }

    /**
     * Penalties off for the assignment: no summary at all (I-23).
     *
     * Pins deviation L8 (with Grade penalty = No students see nothing).
     *
     * @return void
     */
    public function test_has_user_summary_false_when_penalties_off(): void {
        [, $assign, $student] = $this->create_assignment(['gradepenalty' => 0]);
        $plugin = $this->get_plugin($assign);
        $this->assertFalse($plugin->has_user_summary());
        $submission = $this->make_submission($assign, (int) $student->id, self::DUE + 2 * self::HOUR);
        $this->assertSame('', $this->summary_as($assign, $submission, $student));

        // Grade penalties switched off for assign site-wide.
        [, $otherassign] = $this->create_assignment();
        \core_grades\penalty_manager::disable_module('assign');
        $this->assertFalse($this->get_plugin($otherassign)->has_user_summary());
    }

    /**
     * S3: band sentence, timeline with the current band and the policy intro.
     *
     * Pins deviation L10 (the schedule is a timeline).
     *
     * @return void
     */
    public function test_view_detail(): void {
        [, $assign, $student] = $this->create_assignment();
        set_config('policyurl', 'https://example.com/policy', 'local_strathpenalty');
        $submission = $this->make_submission($assign, (int) $student->id, self::DUE + 2 * self::HOUR);
        $this->setUser($student);

        $html = $this->get_plugin($assign)->view($submission);
        $this->assertStringContainsString(get_string('detail_heading', 'assignsubmission_strathpenalty'), $html);
        $this->assertStringContainsString('data-region="strathpenalty-timeline"', $html);
        $this->assertMatchesRegularExpression('/data-threshold="0"\s+data-current="1"/', $html);
        $this->assertStringContainsString('data-threshold="7"', $html);
        // Thursday due date: the weekend is excluded.
        $this->assertStringContainsString('data-excluded="2025-10-11"', $html);
        $this->assertStringContainsString('data-excluded="2025-10-12"', $html);
        $this->assertStringContainsString('href="https://example.com/policy"', $html);
        $this->assertStringContainsString(get_string('detail_excircs_none', 'assignsubmission_strathpenalty'), $html);
    }

    /**
     * A staff grant is shown to the student without the granter's identity.
     *
     * Pins deviation D13 (granter stored as data, students see "staff").
     *
     * @return void
     */
    public function test_view_detail_staff_grant_is_anonymous(): void {
        [, $assign, $student, , $teacher] = $this->create_assignment();
        $submission = $this->make_submission($assign, (int) $student->id, self::DUE + 2 * self::HOUR);
        \local_strathpenalty\local\excircs\excircs_api::grant($assign, $submission, (int) $teacher->id);
        $this->setUser($student);

        $html = $this->get_plugin($assign)->view($submission);
        $this->assertStringContainsString(get_string('detail_excircs_granted', 'assignsubmission_strathpenalty'), $html);
        $this->assertStringNotContainsString(fullname($teacher), $html);
        $this->assertStringNotContainsString($teacher->lastname, $html);
    }

    /**
     * save_settings() writes the 'decided' marker.
     *
     * @return void
     */
    public function test_save_settings_writes_marker(): void {
        [, $assign] = $this->create_assignment();
        $assignid = (int) $assign->get_instance()->id;
        $this->assertFalse(late_restore::is_decided($assignid));
        $this->assertTrue($this->get_plugin($assign)->save_settings(new \stdClass()));
        $this->assertTrue(late_restore::is_decided($assignid));
    }

    /**
     * The late-restore notice shows to editors only, and disappears once the settings are saved.
     *
     * @return void
     */
    public function test_view_header_notice(): void {
        [, $assign, $student, , $teacher] = $this->create_assignment(['gradepenalty' => 0]);
        late_restore::set_cutoff(self::DUE - DAYSECS);
        $plugin = $this->get_plugin($assign);

        $this->setUser($teacher);
        $this->assertStringContainsString(get_string('latesrestorenotice', 'local_strathpenalty'), $plugin->view_header());

        $this->setUser($student);
        $this->assertSame('', $plugin->view_header());

        $plugin->save_settings(new \stdClass());
        $this->setUser($teacher);
        $this->assertSame('', $this->get_plugin($this->get_assign((int) $assign->get_instance()->id))->view_header());
    }

    /**
     * delete_instance() removes the assignment's exceptional circumstances and snapshots.
     *
     * @return void
     */
    public function test_delete_instance_cleanup(): void {
        global $DB;
        [, $assign, $student] = $this->create_assignment();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        $submission = $this->make_submission($assign, (int) $student->id, self::DUE + 2 * self::HOUR);
        $assignid = (int) $assign->get_instance()->id;
        $generator->create_excircs(['submissionid' => $submission->id, 'duedate' => self::DUE]);
        $generator->create_snapshot([
            'assignid' => $assignid,
            'userid' => $student->id,
            'submissionid' => $submission->id,
        ]);

        $this->assertTrue($this->get_plugin($assign)->delete_instance());
        $this->assertFalse($DB->record_exists('local_strathpenalty_excircs', ['assignid' => $assignid]));
        $this->assertFalse($DB->record_exists('local_strathpenalty_snapshot', ['assignid' => $assignid]));
    }
}
