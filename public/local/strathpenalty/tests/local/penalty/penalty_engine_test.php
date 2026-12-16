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

namespace local_strathpenalty\local\penalty;

use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\scheme\scheme;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Tests for the penalty engine.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(penalty_engine::class)]
final class penalty_engine_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var int Due date: Wednesday 3 February 2027 16:00 Europe/London. */
    private int $due;

    /**
     * Set up: London time, penalties enabled for assign and this plugin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        \core_grades\penalty_manager::enable_module('assign');
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 1);
        working_day_calendar::reset_cache();
        $this->due = (new \DateTimeImmutable('2027-02-03 16:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        $this->course = $this->getDataGenerator()->create_course();
    }

    /**
     * Create an assignment with late penalties on.
     *
     * @param array $params Assignment fields.
     * @return \assign
     */
    private function create_assign(array $params = []): \assign {
        $instance = $this->getDataGenerator()->create_module('assign', array_merge([
            'course' => $this->course->id,
            'duedate' => $this->due,
            'gradepenalty' => 1,
            'grade' => 100,
        ], $params));
        return penalty_engine::get_assign((int) $instance->id);
    }

    /**
     * Insert a submission row and (optionally) a grade for its attempt.
     *
     * @param \assign $assign The assignment.
     * @param int $userid The user.
     * @param string $status Submission status.
     * @param int $timemodified Submission time.
     * @param bool $graded Whether to add a grade for the attempt.
     * @return \stdClass The submission row.
     */
    private function submit(\assign $assign, int $userid, string $status, int $timemodified, bool $graded = true): \stdClass {
        global $DB;
        $assignid = (int) $assign->get_default_instance()->id;
        $submission = (object) [
            'assignment' => $assignid,
            'userid' => $userid,
            'groupid' => 0,
            'attemptnumber' => 0,
            'status' => $status,
            'latest' => 1,
            'timecreated' => $timemodified,
            'timemodified' => $timemodified,
        ];
        $submission->id = $DB->insert_record('assign_submission', $submission);
        if ($graded) {
            $DB->insert_record('assign_grades', (object) [
                'assignment' => $assignid,
                'userid' => $userid,
                'attemptnumber' => 0,
                'grade' => 50,
                'grader' => 2,
                'timecreated' => $timemodified,
                'timemodified' => $timemodified,
            ]);
        }
        return $submission;
    }

    /**
     * The assignment's grade item.
     *
     * @param \assign $assign The assignment.
     * @return \grade_item
     */
    private function grade_item(\assign $assign): \grade_item {
        return \grade_item::fetch([
            'courseid' => $this->course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $assign->get_default_instance()->id,
            'itemnumber' => 0,
        ]);
    }

    /**
     * A container as core builds it.
     *
     * @param \grade_item $gradeitem The grade item.
     * @param int $userid The user.
     * @param float $raw Raw grade.
     * @param int $submitted Submission date.
     * @param float $priorpenalty Penalty already aggregated by an earlier plugin.
     * @return \core_grades\penalty_container
     */
    private function container(
        \grade_item $gradeitem,
        int $userid,
        float $raw,
        int $submitted,
        float $priorpenalty = 0.0
    ): \core_grades\penalty_container {
        $gradegrade = new \grade_grade([
            'itemid' => $gradeitem->id,
            'userid' => $userid,
            'rawgrade' => $raw,
            'finalgrade' => $raw,
        ], false);
        // The container's due date is deliberately wrong: the engine must ignore it.
        $container = new \core_grades\penalty_container($gradeitem, $gradegrade, $submitted, 1);
        if ($priorpenalty > 0) {
            $container->aggregate_penalty($priorpenalty);
        }
        return $container;
    }

    /**
     * Calculate for a user's submission in a new assignment.
     *
     * @param float $raw Raw grade.
     * @param int $late Seconds after the due date.
     * @param float $gradepass Pass mark.
     * @param float $priorpenalty Penalty from an earlier plugin.
     * @return penalty_result
     */
    private function calculate_simple(float $raw, int $late, float $gradepass = 40, float $priorpenalty = 0.0): penalty_result {
        $assign = $this->create_assign();
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->submit($assign, (int) $user->id, ASSIGN_SUBMISSION_STATUS_SUBMITTED, $this->due + $late);
        $gradeitem = $this->grade_item($assign);
        $gradeitem->gradepass = $gradepass;
        return penalty_engine::calculate($this->container($gradeitem, (int) $user->id, $raw, $this->due + $late, $priorpenalty));
    }

    /**
     * Grade items that are not the assignment's main item are not applicable.
     */
    public function test_calculate_not_assign(): void {
        $assign = $this->create_assign();
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $manual = new \grade_item(['courseid' => $this->course->id, 'itemtype' => 'manual', 'itemname' => 'Manual',
            'grademax' => 100], false);
        $result = penalty_engine::calculate($this->container($manual, (int) $user->id, 50, $this->due + 10));
        $this->assertSame(penalty_result::OUTCOME_NOT_APPLICABLE, $result->outcome);

        $otheritem = $this->grade_item($assign);
        $otheritem->itemnumber = 1;
        $result = penalty_engine::calculate($this->container($otheritem, (int) $user->id, 50, $this->due + 10));
        $this->assertSame(penalty_result::OUTCOME_NOT_APPLICABLE, $result->outcome);
        $this->assertFalse($result->is_calculated());
    }

    /**
     * Penalties off for the assignment, for assign, or for this plugin: not applicable.
     */
    public function test_calculate_disabled(): void {
        $assign = $this->create_assign(['gradepenalty' => 0]);
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->submit($assign, (int) $user->id, ASSIGN_SUBMISSION_STATUS_SUBMITTED, $this->due + 10);
        $result = penalty_engine::calculate($this->container($this->grade_item($assign), (int) $user->id, 50, $this->due + 10));
        $this->assertSame(penalty_result::OUTCOME_NOT_APPLICABLE, $result->outcome);

        $assign = $this->create_assign();
        $this->submit($assign, (int) $user->id, ASSIGN_SUBMISSION_STATUS_SUBMITTED, $this->due + 10);
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 0);
        $result = penalty_engine::calculate($this->container($this->grade_item($assign), (int) $user->id, 50, $this->due + 10));
        $this->assertSame(penalty_result::OUTCOME_NOT_APPLICABLE, $result->outcome);
    }

    /**
     * No graded attempt, no submission row, and submissions that are not submitted.
     *
     * @param string|null $status Submission status, or null for no row.
     * @param bool $graded Whether the attempt is graded.
     * @param string $outcome Expected outcome.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('outcomes_provider')]
    public function test_calculate_outcomes(?string $status, bool $graded, string $outcome): void {
        global $DB;
        $assign = $this->create_assign();
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        if ($status !== null) {
            $this->submit($assign, (int) $user->id, $status, $this->due + DAYSECS, $graded);
        } else if ($graded) {
            $DB->insert_record('assign_grades', (object) [
                'assignment' => $assign->get_default_instance()->id,
                'userid' => $user->id,
                'attemptnumber' => 0,
                'grade' => 50,
                'grader' => 2,
                'timecreated' => 0,
                'timemodified' => 0,
            ]);
        }
        $container = $this->container($this->grade_item($assign), (int) $user->id, 70, $this->due + DAYSECS);
        $result = penalty_engine::calculate($container);
        $this->assertSame($outcome, $result->outcome);
        $this->assertSame(0.0, $result->deduction);
    }

    /**
     * Data provider for test_calculate_outcomes.
     *
     * @return array
     */
    public static function outcomes_provider(): array {
        return [
            'no graded attempt' => [ASSIGN_SUBMISSION_STATUS_SUBMITTED, false, penalty_result::OUTCOME_NO_ATTEMPT],
            'graded, no submission row' => [null, true, penalty_result::OUTCOME_NO_SUBMISSION],
            'new' => [ASSIGN_SUBMISSION_STATUS_NEW, true, penalty_result::OUTCOME_NOT_SUBMITTED],
            'draft' => [ASSIGN_SUBMISSION_STATUS_DRAFT, true, penalty_result::OUTCOME_NOT_SUBMITTED],
            'reopened' => [ASSIGN_SUBMISSION_STATUS_REOPENED, true, penalty_result::OUTCOME_NOT_SUBMITTED],
        ];
    }

    /**
     * A late submission is calculated with every field filled in.
     */
    public function test_calculate_submitted(): void {
        $result = $this->calculate_simple(70, HOURSECS);
        $this->assertTrue($result->is_calculated());
        $this->assertSame(penalty_result::OUTCOME_CALCULATED, $result->outcome);
        $this->assertSame(0, $result->attemptnumber);
        $this->assertSame($this->due, $result->duedate->duedate);
        $this->assertSame($this->due + HOURSECS, $result->submissiontime);
        $this->assertSame(10, $result->bandpercentage);
        $this->assertNull($result->excircs);
        $this->assertSame(0.0, $result->priorpenalty);
        $this->assertSame(70.0, $result->gradebefore);
        $this->assertSame(100.0, $result->grademax);
        $this->assertSame(40.0, $result->gradepass);
        $this->assertEqualsWithDelta(10.0, $result->deduction, 0.000001);
        $this->assertSame(10, $result->effectivepercentage);
        $this->assertSame(ASSIGN_SUBMISSION_STATUS_SUBMITTED, $result->submission->status);
    }

    /**
     * On time: calculated with no deduction.
     */
    public function test_calculate_on_time(): void {
        $result = $this->calculate_simple(70, 0);
        $this->assertSame(penalty_result::OUTCOME_CALCULATED, $result->outcome);
        $this->assertSame(0, $result->bandpercentage);
        $this->assertSame(0.0, $result->deduction);
        $this->assertSame(0, $result->effectivepercentage);
    }

    /**
     * Floor at the pass mark (D6).
     *
     * Pins deviation D6 (the floor applies only when the raw grade is above the pass mark).
     */
    public function test_calculate_floor(): void {
        $result = $this->calculate_simple(45, HOURSECS);
        $this->assertSame(10, $result->bandpercentage);
        $this->assertEqualsWithDelta(5.0, $result->deduction, 0.000001);
        $this->assertSame(5, $result->effectivepercentage);
    }

    /**
     * Below the pass mark, no penalty (D7); with no mark, the grade is still 0.
     *
     * Pins deviation D7 (no mark is 0 even at or below the pass mark).
     */
    public function test_calculate_below_pass(): void {
        $result = $this->calculate_simple(35, HOURSECS);
        $this->assertSame(10, $result->bandpercentage);
        $this->assertSame(0.0, $result->deduction);
        $this->assertSame(0, $result->effectivepercentage);

        $result = $this->calculate_simple(30, 30 * DAYSECS);
        $this->assertSame(scheme::NO_MARK, $result->bandpercentage);
        $this->assertEqualsWithDelta(30.0, $result->deduction, 0.000001);
        // No mark always shows an effective penalty of 100% (amendment A1).
        $this->assertSame(100, $result->effectivepercentage);
    }

    /**
     * A penalty from an earlier plugin is taken off before ours (container pre-aggregated).
     */
    public function test_calculate_prior_penalty(): void {
        $result = $this->calculate_simple(70, HOURSECS, 40, 25);
        $this->assertSame(25.0, $result->priorpenalty);
        $this->assertSame(45.0, $result->gradebefore);
        $this->assertEqualsWithDelta(5.0, $result->deduction, 0.000001);
        $this->assertSame(5, $result->effectivepercentage);
    }

    /**
     * Exceptional circumstances waive a submission within four hours, not after.
     */
    public function test_calculate_excircs(): void {
        $assign = $this->create_assign();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        $inside = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $outside = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $gradeitem = $this->grade_item($assign);
        $gradeitem->gradepass = 40;

        $submission = $this->submit($assign, (int) $inside->id, ASSIGN_SUBMISSION_STATUS_SUBMITTED, $this->due + 3 * HOURSECS);
        $excircs = $generator->create_excircs(['submissionid' => $submission->id, 'duedate' => $this->due]);
        $result = penalty_engine::calculate($this->container($gradeitem, (int) $inside->id, 70, $this->due + 3 * HOURSECS));
        $this->assertSame(0, $result->bandpercentage);
        $this->assertSame(0.0, $result->deduction);
        $this->assertSame((int) $excircs->id, (int) $result->excircs->id);

        $submission = $this->submit($assign, (int) $outside->id, ASSIGN_SUBMISSION_STATUS_SUBMITTED, $this->due + 5 * HOURSECS);
        $generator->create_excircs(['submissionid' => $submission->id, 'duedate' => $this->due]);
        $result = penalty_engine::calculate($this->container($gradeitem, (int) $outside->id, 70, $this->due + 5 * HOURSECS));
        $this->assertSame(10, $result->bandpercentage);
        $this->assertNotNull($result->excircs);
    }

    /**
     * Exceptional circumstances recorded against a due date lapse when the due date changes (D9).
     *
     * Pins deviation D9 (exceptional circumstances lapse when the due date changes).
     */
    public function test_calculate_excircs_lapses_after_due_date_change(): void {
        $assign = $this->create_assign();
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submitted = $this->due + 2 * HOURSECS;
        $submission = $this->submit($assign, (int) $user->id, ASSIGN_SUBMISSION_STATUS_SUBMITTED, $submitted);
        $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')
            ->create_excircs(['submissionid' => $submission->id, 'duedate' => $this->due]);
        $gradeitem = $this->grade_item($assign);
        $gradeitem->gradepass = 40;
        $this->assertSame(0, penalty_engine::calculate($this->container($gradeitem, (int) $user->id, 70, $submitted))
            ->bandpercentage);

        // An extension of one hour: the record no longer matches the effective due date.
        $flags = $assign->get_user_flags($user->id, true);
        $flags->extensionduedate = $this->due + HOURSECS;
        $assign->update_user_flags($flags);
        $result = penalty_engine::calculate($this->container($gradeitem, (int) $user->id, 70, $submitted));
        $this->assertSame($this->due + HOURSECS, $result->duedate->duedate);
        $this->assertNull($result->excircs);
        $this->assertSame(10, $result->bandpercentage);
    }

    /**
     * The submission date comes from the container, and weekends are skipped by the calendar.
     */
    public function test_calculate_uses_container_submission_date_and_calendar(): void {
        // Wednesday 16:00 due; Monday 8 February 2027 15:00 is after t2 (Fri 5 Feb 16:00) and before t3 (Mon 8 Feb 16:00).
        $submitted = (new \DateTimeImmutable('2027-02-08 15:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        $result = $this->calculate_simple(70, $submitted - $this->due);
        $this->assertSame(20, $result->bandpercentage);

        // A course closure on Thursday 4 February moves every band by one working day.
        $assign = $this->create_assign();
        $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_calendar_row([
            'calendardate' => '2027-02-04',
            'contextid' => \context_course::instance($this->course->id)->id,
        ]);
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->submit($assign, (int) $user->id, ASSIGN_SUBMISSION_STATUS_SUBMITTED, $this->due);
        $gradeitem = $this->grade_item($assign);
        $gradeitem->gradepass = 40;
        $result = penalty_engine::calculate($this->container($gradeitem, (int) $user->id, 70, $submitted));
        $this->assertSame(15, $result->bandpercentage);
    }

    /**
     * K-4: the band amount comes from the grade item's grademax, the floor from its gradepass, applied to the raw grade.
     */
    public function test_calculate_scaled_grade_item(): void {
        $assign = $this->create_assign();
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->submit($assign, (int) $user->id, ASSIGN_SUBMISSION_STATUS_SUBMITTED, $this->due + HOURSECS);
        $gradeitem = $this->grade_item($assign);
        // The assignment grades out of 100; the grade item is then rescaled to 50.
        $this->assertEquals(100, $gradeitem->grademax);
        $gradeitem->grademax = 50;
        $gradeitem->multfactor = 0.5;
        $gradeitem->gradepass = 20;

        $result = penalty_engine::calculate($this->container($gradeitem, (int) $user->id, 70, $this->due + HOURSECS));
        $this->assertSame(10, $result->bandpercentage);
        $this->assertSame(50.0, $result->grademax);
        $this->assertSame(20.0, $result->gradepass);
        $this->assertSame(70.0, $result->gradebefore);
        // 10% of grademax 50 = 5 marks, taken from the raw grade 70.
        $this->assertEqualsWithDelta(5.0, $result->deduction, 0.000001);
        $this->assertSame(10, $result->effectivepercentage);

        // The floor is the grade item's gradepass, on the raw grade: 22 - 5 would go below 20.
        $result = penalty_engine::calculate($this->container($gradeitem, (int) $user->id, 22, $this->due + HOURSECS));
        $this->assertEqualsWithDelta(2.0, $result->deduction, 0.000001);
    }

    /**
     * Prospective status: disabled, not submitted, submitted, with exceptional circumstances, and partial rows.
     */
    public function test_prospective_status(): void {
        $nodue = $this->create_assign(['duedate' => 0]);
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $submission = $this->submit($nodue, (int) $user->id, ASSIGN_SUBMISSION_STATUS_SUBMITTED, $this->due, false);
        $status = penalty_engine::prospective_status($nodue, $submission);
        $this->assertSame(prospective_status::STATE_DISABLED, $status->state);
        $this->assertNull($status->schedule);

        $assign = $this->create_assign();
        $draft = $this->submit($assign, (int) $user->id, ASSIGN_SUBMISSION_STATUS_DRAFT, $this->due + DAYSECS, false);
        $status = penalty_engine::prospective_status($assign, $draft);
        $this->assertSame(prospective_status::STATE_NOT_SUBMITTED, $status->state);
        $this->assertSame($this->due, $status->schedule->duedate);
        $this->assertSame(0, $status->percentage);
        $this->assertNull($status->bandindex);

        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $late = $this->submit($assign, (int) $other->id, ASSIGN_SUBMISSION_STATUS_SUBMITTED, $this->due + 2 * HOURSECS, false);
        $status = penalty_engine::prospective_status($assign, $late);
        $this->assertSame(prospective_status::STATE_SUBMITTED, $status->state);
        $this->assertSame($this->due + 2 * HOURSECS, $status->submissiontime);
        $this->assertSame(10, $status->percentage);
        $this->assertSame(0, $status->bandindex);
        $this->assertTrue($status->ingracewindow);
        $this->assertNull($status->activeexcircs);
        $calendar = working_day_calendar::for_context($assign->get_context());
        $this->assertSame(scheme::thresholds($this->due, $calendar), $status->schedule->thresholds);

        // A partial grading-table object is re-read; active exceptional circumstances waive the band.
        $excircs = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')
            ->create_excircs(['submissionid' => $late->id, 'duedate' => $this->due]);
        $status = penalty_engine::prospective_status($assign, (object) ['id' => $late->id, 'userid' => $other->id]);
        $this->assertSame(prospective_status::STATE_SUBMITTED, $status->state);
        $this->assertSame(0, $status->percentage);
        $this->assertNull($status->bandindex);
        $this->assertTrue($status->ingracewindow);
        $this->assertSame((int) $excircs->id, (int) $status->activeexcircs->id);
    }
}
