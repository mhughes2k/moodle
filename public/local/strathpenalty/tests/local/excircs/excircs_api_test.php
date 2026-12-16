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
 * Tests for the exceptional circumstances API.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\local\excircs;

use local_strathpenalty\event\exceptional_circumstance_claimed;
use local_strathpenalty\event\exceptional_circumstance_granted;
use local_strathpenalty\event\exceptional_circumstance_revoked;
use local_strathpenalty\local\calendar\working_day_calendar;

/**
 * Tests for the exceptional circumstances API (DESIGN 4.7).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(excircs_api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(excircs_record::class)]
final class excircs_api_test extends \advanced_testcase {
    /** @var int Due date used by the tests (Thursday 9 October 2025, 10:00 Europe/London). */
    private const DUE = 1760000400;

    /** @var int One hour. */
    private const HOUR = 3600;

    /**
     * Enable penalties and reset the calendar cache.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        \core_grades\penalty_manager::enable_module('assign');
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 1);
        working_day_calendar::reset_cache();
    }

    /**
     * Create a course, an assignment and enrolled users.
     *
     * @param array $settings Extra assignment settings.
     * @return array{0: \stdClass, 1: \assign, 2: \stdClass, 3: \stdClass, 4: \stdClass} Course, assign, student,
     *     second student, teacher.
     */
    private function create_assignment(array $settings = []): array {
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
        return [$course, $this->get_assign((int) $instance->id), $student, $otherstudent, $teacher];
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
     * Create an individual submission row with a status and a submission time.
     *
     * @param \assign $assign The assignment.
     * @param int $userid The student.
     * @param string $status The submission status.
     * @param int $timemodified The submission time.
     * @return \stdClass The fresh assign_submission row.
     */
    private function make_submission(\assign $assign, int $userid, string $status, int $timemodified): \stdClass {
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
     * Create a visible category.
     *
     * @param array $record Overrides.
     * @return int Category id.
     */
    private function make_category(array $record = []): int {
        return (int) $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_category($record)->id;
    }

    /**
     * Data provider for test_claim_eligibility_reasons.
     *
     * @return array
     */
    public static function claim_eligibility_reasons_provider(): array {
        return [
            'eligible' => ['ok', excircs_api::REASON_OK],
            'penalties off for the assignment' => ['notenabled', excircs_api::REASON_NOT_ENABLED],
            'no visible categories' => ['nocategories', excircs_api::REASON_NO_CATEGORIES],
            'capability prohibited' => ['nopermission', excircs_api::REASON_NO_PERMISSION],
            'another student' => ['notsubmitter', excircs_api::REASON_NOT_SUBMITTER],
            'draft' => ['notsubmitted', excircs_api::REASON_NOT_SUBMITTED],
            'not the latest attempt' => ['notlatest', excircs_api::REASON_NOT_LATEST],
            'override removes the due date' => ['noduedate', excircs_api::REASON_NO_DUE_DATE],
            'submitted on time' => ['notlate', excircs_api::REASON_NOT_LATE],
            'window closed' => ['windowclosed', excircs_api::REASON_WINDOW_CLOSED],
            'already recorded' => ['alreadyrecorded', excircs_api::REASON_ALREADY_RECORDED],
        ];
    }

    /**
     * Every claim_eligibility() reason, in isolation.
     *
     * @param string $scenario Scenario name.
     * @param string $expected Expected reason.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('claim_eligibility_reasons_provider')]
    public function test_claim_eligibility_reasons(string $scenario, string $expected): void {
        global $DB;
        [, $assign, $student, $otherstudent] = $this->create_assignment();
        $assignid = (int) $assign->get_instance()->id;
        $claimant = (int) $student->id;
        $now = self::DUE + 2 * self::HOUR;
        $status = ASSIGN_SUBMISSION_STATUS_SUBMITTED;
        $submitted = self::DUE + self::HOUR;

        if ($scenario !== 'nocategories') {
            $this->make_category();
        }
        switch ($scenario) {
            case 'notenabled':
                $DB->set_field('assign', 'gradepenalty', 0, ['id' => $assignid]);
                break;
            case 'nopermission':
                $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
                assign_capability(
                    'local/strathpenalty:claimexceptionalcircumstances',
                    CAP_PROHIBIT,
                    $roleid,
                    $assign->get_context()->id,
                    true
                );
                break;
            case 'notsubmitter':
                $claimant = (int) $otherstudent->id;
                break;
            case 'notsubmitted':
                $status = ASSIGN_SUBMISSION_STATUS_DRAFT;
                break;
            case 'noduedate':
                $DB->insert_record('assign_overrides', (object) [
                    'assignid' => $assignid,
                    'userid' => $student->id,
                    'duedate' => 0,
                ]);
                break;
            case 'notlate':
                $submitted = self::DUE - self::HOUR;
                break;
            case 'windowclosed':
                $now = self::DUE + 5 * self::HOUR;
                break;
        }
        $submission = $this->make_submission($assign, (int) $student->id, $status, $submitted);
        if ($scenario === 'notlatest') {
            $DB->set_field('assign_submission', 'latest', 0, ['id' => $submission->id]);
            $submission->latest = 0;
        }
        if ($scenario === 'alreadyrecorded') {
            $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_excircs([
                'submissionid' => $submission->id,
                'duedate' => self::DUE,
            ]);
        }

        $assign = $this->get_assign($assignid);
        $eligibility = excircs_api::claim_eligibility($assign, $submission, $claimant, $now);

        $this->assertSame($expected, $eligibility->reason);
        $this->assertSame($expected === excircs_api::REASON_OK, $eligibility->eligible);
        $expecteddeadline = $scenario === 'noduedate' ? 0 : self::DUE + 4 * self::HOUR;
        $this->assertSame($expecteddeadline, $eligibility->deadline);
    }

    /**
     * A claim inside the window is recorded and fires the claimed event; outside the window it is refused.
     *
     * Pins deviation D4 (claims only inside the window, checked on the server).
     *
     * @return void
     */
    public function test_claim_inside_and_outside_window(): void {
        [, $assign, $student] = $this->create_assignment();
        $categoryid = $this->make_category();
        $submission = $this->make_submission(
            $assign,
            (int) $student->id,
            ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            self::DUE + self::HOUR
        );

        $sink = $this->redirectEvents();
        $record = excircs_api::claim($assign, $submission, (int) $student->id, $categoryid, self::DUE + 4 * self::HOUR);
        $events = $sink->get_events();
        $sink->close();

        $this->assertSame(excircs_record::SOURCE_CLAIM, $record->source);
        $this->assertSame((int) $student->id, $record->claimedby);
        $this->assertSame((int) $student->id, $record->userid);
        $this->assertSame(0, $record->groupid);
        $this->assertSame(0, $record->grantedby);
        $this->assertNull($record->timegranted);
        $this->assertSame(self::DUE, $record->duedate);
        $this->assertSame($categoryid, $record->categoryid);
        $this->assertSame(self::DUE + 4 * self::HOUR, $record->timecreated);
        $this->assertSame((int) $student->id, $record->usermodified);

        $claimed = array_values(array_filter($events, fn($event) => $event instanceof exceptional_circumstance_claimed));
        $this->assertCount(1, $claimed);
        $this->assertSame((int) $student->id, (int) $claimed[0]->userid);
        $this->assertSame((int) $student->id, (int) $claimed[0]->relateduserid);
        $this->assertSame($record->id, (int) $claimed[0]->objectid);
        $this->assertSame(0, $claimed[0]->other['attemptnumber']);
        $this->assertSame('claim', $claimed[0]->other['source']);

        // A second student, outside the window.
        [, $assign2, $student2] = $this->create_assignment();
        $submission2 = $this->make_submission(
            $assign2,
            (int) $student2->id,
            ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            self::DUE + self::HOUR
        );
        try {
            excircs_api::claim($assign2, $submission2, (int) $student2->id, $categoryid, self::DUE + 4 * self::HOUR + 1);
            $this->fail('A claim after the window must be refused.');
        } catch (excircs_exception $exception) {
            $this->assertSame(excircs_api::REASON_WINDOW_CLOSED, $exception->reason);
        }
    }

    /**
     * A claim with a hidden or unknown category is refused.
     *
     * @return void
     */
    public function test_claim_invalid_category(): void {
        [, $assign, $student] = $this->create_assignment();
        $this->make_category();
        $hiddenid = $this->make_category(['visible' => 0]);
        $submission = $this->make_submission(
            $assign,
            (int) $student->id,
            ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            self::DUE + self::HOUR
        );

        foreach ([$hiddenid, $hiddenid + 1000] as $categoryid) {
            try {
                excircs_api::claim($assign, $submission, (int) $student->id, $categoryid, self::DUE + self::HOUR);
                $this->fail('An invalid category must be refused.');
            } catch (excircs_exception $exception) {
                $this->assertSame(excircs_api::REASON_INVALID_CATEGORY, $exception->reason);
            }
        }
    }

    /**
     * A team member may claim for the group submission; a student outside the group may not (D4, D11).
     *
     * Pins deviation D4 (claims only from the submitter or a team member).
     *
     * @return void
     */
    public function test_team_member_claim_and_non_member_rejected(): void {
        [$course, $assign, $member, $outsider] = $this->create_assignment([
            'teamsubmission' => 1,
            'preventsubmissionnotingroup' => 0,
        ]);
        $categoryid = $this->make_category();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        $othergroup = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $othergroup->id, 'userid' => $outsider->id]);

        $assign = $this->get_assign((int) $assign->get_instance()->id);
        $submission = $this->make_group_submission($assign, (int) $member->id, (int) $group->id, self::DUE + self::HOUR);

        $eligibility = excircs_api::claim_eligibility($assign, $submission, (int) $outsider->id, self::DUE + 2 * self::HOUR);
        $this->assertSame(excircs_api::REASON_NOT_SUBMITTER, $eligibility->reason);

        $record = excircs_api::claim($assign, $submission, (int) $member->id, $categoryid, self::DUE + 2 * self::HOUR);
        $this->assertSame(0, $record->userid);
        $this->assertSame((int) $group->id, $record->groupid);
        $this->assertSame((int) $member->id, $record->claimedby);
    }

    /**
     * Create a group submission (team assignment) with status submitted.
     *
     * @param \assign $assign The assignment.
     * @param int $userid A member.
     * @param int $groupid The group (0 = default group).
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
     * Grants work on any row: on-time individual (no effect, D12), team (D10); one active per due date.
     *
     * Pins deviation D10 (staff grants on team submissions).
     *
     * @return void
     */
    public function test_grant_on_any_row(): void {
        [, $assign, $student, , $teacher] = $this->create_assignment();
        $submission = $this->make_submission(
            $assign,
            (int) $student->id,
            ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            self::DUE - self::HOUR
        );

        $this->assertFalse(excircs_api::would_have_effect($assign, $submission));
        $record = excircs_api::grant($assign, $submission, (int) $teacher->id, null, self::DUE + 10 * self::HOUR);
        $this->assertSame(excircs_record::SOURCE_GRANT, $record->source);
        $this->assertSame((int) $teacher->id, $record->grantedby);
        $this->assertSame(0, $record->claimedby);
        $this->assertSame(self::DUE + 10 * self::HOUR, $record->timegranted);
        $this->assertNull($record->categoryid);
        $this->assertSame(self::DUE, $record->duedate);

        // One active row per (submission, due date).
        try {
            excircs_api::grant($assign, $submission, (int) $teacher->id);
            $this->fail('A second active record must be refused.');
        } catch (excircs_exception $exception) {
            $this->assertSame(excircs_api::REASON_ALREADY_RECORDED, $exception->reason);
        }

        // Team row.
        [$teamcourse, $teamassign, $member, , $teamteacher] = $this->create_assignment(['teamsubmission' => 1]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $teamcourse->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        $teamassign = $this->get_assign((int) $teamassign->get_instance()->id);
        $groupsubmission = $this->make_group_submission(
            $teamassign,
            (int) $member->id,
            (int) $group->id,
            self::DUE + 30 * self::HOUR
        );
        $teamrecord = excircs_api::grant($teamassign, $groupsubmission, (int) $teamteacher->id);
        $this->assertSame(0, $teamrecord->userid);
        $this->assertSame((int) $group->id, $teamrecord->groupid);
    }

    /**
     * Grant permission, wrong assignment and invalid category checks.
     *
     * @return void
     */
    public function test_grant_refusals(): void {
        [, $assign, $student, $otherstudent, $teacher] = $this->create_assignment();
        [, $otherassign, $otherassignstudent] = $this->create_assignment();
        $hiddenid = $this->make_category(['visible' => 0]);
        $submission = $this->make_submission(
            $assign,
            (int) $student->id,
            ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            self::DUE + self::HOUR
        );
        $foreign = $this->make_submission(
            $otherassign,
            (int) $otherassignstudent->id,
            ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            self::DUE + self::HOUR
        );

        $cases = [
            excircs_api::REASON_NO_PERMISSION => fn() => excircs_api::grant($assign, $submission, (int) $otherstudent->id),
            excircs_api::REASON_WRONG_ASSIGNMENT => fn() => excircs_api::grant($assign, $foreign, (int) $teacher->id),
            excircs_api::REASON_INVALID_CATEGORY => fn() => excircs_api::grant(
                $assign,
                $submission,
                (int) $teacher->id,
                $hiddenid
            ),
        ];
        foreach ($cases as $reason => $callable) {
            try {
                $callable();
                $this->fail("Expected {$reason}.");
            } catch (excircs_exception $exception) {
                $this->assertSame($reason, $exception->reason);
            }
        }
    }

    /**
     * A grant on a submission without a due date is stored with due date 0 and found as active.
     *
     * @return void
     */
    public function test_grant_with_effective_due_date_zero(): void {
        global $DB;
        [, $assign, $student, , $teacher] = $this->create_assignment();
        $assignid = (int) $assign->get_instance()->id;
        $DB->insert_record('assign_overrides', (object) ['assignid' => $assignid, 'userid' => $student->id, 'duedate' => 0]);
        $assign = $this->get_assign($assignid);
        $submission = $this->make_submission(
            $assign,
            (int) $student->id,
            ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            self::DUE + self::HOUR
        );

        $record = excircs_api::grant($assign, $submission, (int) $teacher->id);
        $this->assertSame(0, $record->duedate);
        $active = excircs_api::get_active_for_submission($assign, $submission);
        $this->assertNotNull($active);
        $this->assertSame($record->id, $active->id);
    }

    /**
     * Revoke is soft, a revoked row cannot be revoked again, a new grant after revoke adds a row; events and states.
     *
     * Pins deviation L1 (soft revoke).
     *
     * @return void
     */
    public function test_revoke_regrant_events_and_states(): void {
        [, $assign, $student, $otherstudent, $teacher] = $this->create_assignment();
        [, $otherassign, , , $otherteacher] = $this->create_assignment();
        $submission = $this->make_submission(
            $assign,
            (int) $student->id,
            ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            self::DUE + self::HOUR
        );

        $sink = $this->redirectEvents();
        $granted = excircs_api::grant($assign, $submission, (int) $teacher->id, null, self::DUE + 5 * self::HOUR);
        $this->assertSame(excircs_record::STATE_ACTIVE, $granted->get_state(self::DUE));

        // Permission and assignment checks.
        foreach (
            [
            excircs_api::REASON_NO_PERMISSION => fn() => excircs_api::revoke($assign, $granted->id, (int) $otherstudent->id),
            excircs_api::REASON_WRONG_ASSIGNMENT => fn() => excircs_api::revoke(
                $otherassign,
                $granted->id,
                (int) $otherteacher->id
            ),
            ] as $reason => $callable
        ) {
            try {
                $callable();
                $this->fail("Expected {$reason}.");
            } catch (excircs_exception $exception) {
                $this->assertSame($reason, $exception->reason);
            }
        }

        $revoked = excircs_api::revoke($assign, $granted->id, (int) $teacher->id, self::DUE + 6 * self::HOUR);
        $this->assertTrue($revoked->is_revoked());
        $this->assertSame((int) $teacher->id, $revoked->revokedby);
        $this->assertSame(self::DUE + 6 * self::HOUR, $revoked->timerevoked);
        $this->assertSame(excircs_record::STATE_REVOKED, $revoked->get_state(self::DUE));
        $this->assertNull(excircs_api::get_active((int) $submission->id, self::DUE));

        try {
            excircs_api::revoke($assign, $granted->id, (int) $teacher->id);
            $this->fail('A revoked row cannot be revoked again.');
        } catch (excircs_exception $exception) {
            $this->assertSame(excircs_api::REASON_NOT_ACTIVE, $exception->reason);
        }

        $regranted = excircs_api::grant($assign, $submission, (int) $teacher->id, null, self::DUE + 7 * self::HOUR);
        $events = $sink->get_events();
        $sink->close();

        $this->assertNotSame($granted->id, $regranted->id);
        $history = excircs_api::history((int) $submission->id);
        $this->assertSame([$granted->id, $regranted->id], array_map(fn($record) => $record->id, $history));
        $this->assertCount(2, excircs_api::get_for_assignment((int) $assign->get_instance()->id));

        // Lapsed: recorded against an older due date (D9).
        $this->assertSame(excircs_record::STATE_LAPSED, $regranted->get_state(self::DUE + 86400));

        $grantevents = array_values(array_filter($events, fn($event) => $event instanceof exceptional_circumstance_granted));
        $revokeevents = array_values(array_filter($events, fn($event) => $event instanceof exceptional_circumstance_revoked));
        $this->assertCount(2, $grantevents);
        $this->assertCount(1, $revokeevents);
        $this->assertSame((int) $teacher->id, (int) $grantevents[0]->userid);
        $this->assertSame((int) $student->id, (int) $grantevents[0]->relateduserid);
        $this->assertArrayHasKey('categoryid', $grantevents[0]->other);
        $this->assertNull($grantevents[0]->other['categoryid']);
        $this->assertSame('grant', $grantevents[0]->other['source']);
        $this->assertArrayHasKey('attemptnumber', $grantevents[0]->other);
        $this->assertSame((int) $teacher->id, (int) $revokeevents[0]->userid);
        $this->assertSame($granted->id, (int) $revokeevents[0]->objectid);
    }

    /**
     * An active row lapses when the due date changes (D9), so a new grant is allowed.
     *
     * Pins deviation D9 (exceptional circumstances lapse when the due date changes).
     *
     * @return void
     */
    public function test_grant_after_due_date_change(): void {
        global $DB;
        [, $assign, $student, , $teacher] = $this->create_assignment();
        $submission = $this->make_submission(
            $assign,
            (int) $student->id,
            ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            self::DUE + self::HOUR
        );
        $first = excircs_api::grant($assign, $submission, (int) $teacher->id);

        $DB->insert_record('assign_user_flags', (object) [
            'assignment' => $assign->get_instance()->id,
            'userid' => $student->id,
            'extensionduedate' => self::DUE + 86400,
        ]);
        $assign = $this->get_assign((int) $assign->get_instance()->id);
        $this->assertNull(excircs_api::get_active_for_submission($assign, $submission));

        $second = excircs_api::grant($assign, $submission, (int) $teacher->id);
        $this->assertSame(self::DUE + 86400, $second->duedate);
        $this->assertSame(excircs_record::STATE_LAPSED, excircs_api::get($first->id)->get_state(self::DUE + 86400));
    }

    /**
     * would_have_effect() is true for a late submission inside the window and false on time.
     *
     * Pins deviation D12 (grants are allowed anywhere, with a no-effect notice).
     *
     * @return void
     */
    public function test_would_have_effect(): void {
        [, $assign, $student, $otherstudent] = $this->create_assignment();
        $late = $this->make_submission(
            $assign,
            (int) $student->id,
            ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            self::DUE + self::HOUR
        );
        $ontime = $this->make_submission(
            $assign,
            (int) $otherstudent->id,
            ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            self::DUE - self::HOUR
        );
        $this->assertTrue(excircs_api::would_have_effect($assign, $late));
        $this->assertFalse(excircs_api::would_have_effect($assign, $ontime));
    }
}
