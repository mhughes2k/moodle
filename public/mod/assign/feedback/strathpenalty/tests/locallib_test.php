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
 * Tests for the late submission penalty feedback plugin.
 *
 * @package    assignfeedback_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace assignfeedback_strathpenalty;

use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\penalty\penalty_engine;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/formslib.php');

/**
 * Tests for assign_feedback_strathpenalty (F1-F3, T2, T7; DESIGN 8.2).
 *
 * Grades are written while penalties are still switched off (so no penalty plugin runs during grading) and the
 * gradebook deduction is then set directly; penalties are switched on just before viewing.
 *
 * @package    assignfeedback_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\assign_feedback_strathpenalty::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\feedback_summary::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\breakdown::class)]
final class locallib_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass The teacher. */
    private \stdClass $teacher;

    /** @var \stdClass The student. */
    private \stdClass $student;

    /**
     * Set up: London time, a course with a teacher and a student; penalties stay off until enable_penalties().
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        working_day_calendar::reset_cache();
        $this->course = $this->getDataGenerator()->create_course();
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * Switch late penalties on for assignments and this penalty plugin.
     */
    private function enable_penalties(): void {
        \core_grades\penalty_manager::enable_module('assign');
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 1);
    }

    /**
     * Create an assignment with Grade penalty set to Yes and a due date.
     *
     * @param array $params Extra assignment fields.
     * @return \assign
     */
    private function create_assign(array $params = []): \assign {
        $instance = $this->getDataGenerator()->create_module('assign', array_merge([
            'course' => $this->course->id,
            'duedate' => (new \DateTimeImmutable('2027-02-03 16:00', new \DateTimeZone('Europe/London')))->getTimestamp(),
            'gradepenalty' => 1,
            'grade' => 100,
        ], $params));
        return penalty_engine::get_assign((int) $instance->id);
    }

    /**
     * The feedback plugin of an assignment.
     *
     * @param \assign $assign The assignment.
     * @return \assign_feedback_strathpenalty
     */
    private function plugin(\assign $assign): \assign_feedback_strathpenalty {
        return $assign->get_feedback_plugin_by_type('strathpenalty');
    }

    /**
     * Grade the student's latest attempt as the teacher and return the assign_grades row.
     *
     * @param \assign $assign The assignment.
     * @param float $value The grade.
     * @return \stdClass
     */
    private function grade(\assign $assign, float $value): \stdClass {
        global $DB;
        $this->setUser($this->teacher);
        $grade = $assign->get_user_grade($this->student->id, true);
        $grade->grade = $value;
        $assign->update_grade($grade);
        return $DB->get_record('assign_grades', ['id' => $grade->id], '*', MUST_EXIST);
    }

    /**
     * Set a field of the student's gradebook grade.
     *
     * @param \assign $assign The assignment.
     * @param string $field The grade_grades field.
     * @param mixed $value The value.
     */
    private function set_gradebook(\assign $assign, string $field, mixed $value): void {
        global $DB;
        $DB->set_field('grade_grades', $field, $value, [
            'itemid' => $assign->get_grade_item()->id,
            'userid' => $this->student->id,
        ]);
    }

    /**
     * Render the F1 summary for a grade passed as a partial stub (as the grading table does).
     *
     * @param \assign $assign The assignment.
     * @param int $gradeid The assign_grades id.
     * @return string
     */
    private function summary(\assign $assign, int $gradeid): string {
        $showviewlink = true;
        $html = $this->plugin($assign)->view_summary((object) ['id' => $gradeid], $showviewlink);
        $this->assertFalse($showviewlink);
        return $html;
    }

    /**
     * Penalties off: no summary, no column, nothing rendered (decision I-23).
     */
    public function test_nothing_when_penalties_off(): void {
        $assign = $this->create_assign();
        $graderow = $this->grade($assign, 70);
        $this->set_gradebook($assign, 'deductedmark', 10);

        $plugin = $this->plugin($assign);
        $this->assertFalse($plugin->has_user_summary());
        $this->assertTrue($plugin->is_empty($graderow));
        $this->assertSame('', $this->summary($assign, (int) $graderow->id));
        $this->assertSame('', $plugin->view($graderow));

        $this->enable_penalties();
        $this->assertTrue($this->plugin($assign)->has_user_summary());
    }

    /**
     * F1: the figure is the gradebook deductedmark, formatted with the grade item's decimals, with a link to F2.
     *
     * Pins deviation L9 (the feedback row shows core's decimal figure).
     */
    public function test_summary_uses_gradebook_figure_and_item_decimals(): void {
        $assign = $this->create_assign();
        $graderow = $this->grade($assign, 70);
        $this->set_gradebook($assign, 'deductedmark', 7.25);
        $this->enable_penalties();

        $plugin = $this->plugin($assign);
        $this->assertFalse($plugin->is_empty($graderow));
        $html = $this->summary($assign, (int) $graderow->id);
        $this->assertStringContainsString('data-region="strathpenalty-feedback-summary"', $html);
        $this->assertStringContainsString('- 7.25 marks', $html);
        $this->assertStringContainsString(get_string('seecalculation', 'assignfeedback_strathpenalty'), $html);
        $this->assertStringContainsString('action=viewpluginassignfeedback', $html);
        $this->assertStringContainsString('gid=' . $graderow->id, $html);

        $gradeitem = $assign->get_grade_item();
        $gradeitem->decimals = 1;
        $gradeitem->update();
        $this->assertStringContainsString('- 7.3 marks', $this->summary($assign, (int) $graderow->id));

        // No deduction in the gradebook: nothing to show.
        $this->set_gradebook($assign, 'deductedmark', 0);
        $this->assertTrue($plugin->is_empty($graderow));
        $this->assertSame('', $this->summary($assign, (int) $graderow->id));
    }

    /**
     * A hidden gradebook grade hides the figure from the student but not from the teacher.
     */
    public function test_hidden_grade_hidden_from_student_only(): void {
        $assign = $this->create_assign();
        $graderow = $this->grade($assign, 70);
        $this->set_gradebook($assign, 'deductedmark', 10);
        $this->set_gradebook($assign, 'hidden', 1);
        $this->enable_penalties();

        $this->setUser($this->student);
        $this->assertTrue($this->plugin($assign)->is_empty($graderow));
        $this->assertSame('', $this->summary($assign, (int) $graderow->id));

        $this->setUser($this->teacher);
        $this->assertFalse($this->plugin($assign)->is_empty($graderow));
        $this->assertStringContainsString('- 10.00 marks', $this->summary($assign, (int) $graderow->id));
    }

    /**
     * An overridden gradebook grade shows no figure to anyone (D16).
     */
    public function test_overridden_grade_shows_nothing(): void {
        $assign = $this->create_assign();
        $graderow = $this->grade($assign, 70);
        $this->set_gradebook($assign, 'deductedmark', 10);
        $this->set_gradebook($assign, 'overridden', time());
        $this->enable_penalties();

        $this->setUser($this->teacher);
        $this->assertTrue($this->plugin($assign)->is_empty($graderow));
        $this->assertSame('', $this->summary($assign, (int) $graderow->id));
    }

    /**
     * Marking workflow: the student sees nothing until the grade is released; the teacher always sees it.
     */
    public function test_hidden_while_workflow_unreleased(): void {
        $assign = $this->create_assign(['markingworkflow' => 1]);
        $this->setUser($this->teacher);
        $flags = $assign->get_user_flags($this->student->id, true);
        $flags->workflowstate = ASSIGN_MARKING_WORKFLOW_STATE_RELEASED;
        $assign->update_user_flags($flags);
        $graderow = $this->grade($assign, 70);
        $this->set_gradebook($assign, 'deductedmark', 10);
        $flags = $assign->get_user_flags($this->student->id, false);
        $flags->workflowstate = ASSIGN_MARKING_WORKFLOW_STATE_INMARKING;
        $assign->update_user_flags($flags);
        $this->enable_penalties();

        $assign = penalty_engine::get_assign((int) $assign->get_instance()->id);
        $this->setUser($this->student);
        $this->assertTrue($this->plugin($assign)->is_empty($graderow));
        $this->assertSame('', $this->summary($assign, (int) $graderow->id));

        $this->setUser($this->teacher);
        $this->assertStringContainsString('- 10.00 marks', $this->summary($assign, (int) $graderow->id));

        $flags = $assign->get_user_flags($this->student->id, false);
        $flags->workflowstate = ASSIGN_MARKING_WORKFLOW_STATE_RELEASED;
        $assign->update_user_flags($flags);
        $assign = penalty_engine::get_assign((int) $assign->get_instance()->id);
        $this->setUser($this->student);
        $this->assertStringContainsString('- 10.00 marks', $this->summary($assign, (int) $graderow->id));
    }

    /**
     * F3: a previous attempt shows the deduction computed by core from assign_grades.penalty.
     */
    public function test_previous_attempt_uses_assign_grades_penalty(): void {
        global $DB;
        $assign = $this->create_assign(['maxattempts' => -1, 'attemptreopenmethod' => 'manual']);
        $oldrow = $this->grade($assign, 70);
        $DB->set_field('assign_grades', 'penalty', 10, ['id' => $oldrow->id]);
        $DB->insert_record('assign_grades', (object) [
            'assignment' => $assign->get_instance()->id,
            'userid' => $this->student->id,
            'timecreated' => time(),
            'timemodified' => time(),
            'grader' => $this->teacher->id,
            'grade' => 80,
            'penalty' => 0,
            'attemptnumber' => 1,
        ]);
        $this->enable_penalties();

        $this->setUser($this->student);
        $this->assertStringContainsString('- 7.00 marks', $this->summary($assign, (int) $oldrow->id));

        $DB->set_field('assign_grades', 'penalty', 0, ['id' => $oldrow->id]);
        $this->assertSame('', $this->summary($assign, (int) $oldrow->id));
    }

    /**
     * Worked-sum cases: snapshot fields, expected rows (data-row => amount text) and rows that must be absent.
     *
     * @return array
     */
    public static function breakdown_provider(): array {
        return [
            'band without floor' => [
                ['gradebefore' => 70, 'bandpercentage' => 10, 'grademax' => 100, 'gradepass' => 40,
                    'deductedmark' => 10, 'effectivepercent' => 10],
                [
                    'markbefore' => '70.00',
                    'band' => '- 10.00',
                    'final' => '60.00',
                    'passmark' => '40.00',
                ],
                ['floor'],
                'Late penalty: 10% of 100.00',
                'Marks deducted 10.00 (an effective penalty of 10%).',
            ],
            'band limited by the pass mark' => [
                ['gradebefore' => 45, 'bandpercentage' => 20, 'grademax' => 100, 'gradepass' => 40,
                    'deductedmark' => 5, 'effectivepercent' => 5],
                [
                    'markbefore' => '45.00',
                    'band' => '- 20.00',
                    'floor' => '+ 15.00',
                    'final' => '40.00',
                    'passmark' => '40.00',
                ],
                [],
                'Late penalty: 20% of 100.00',
                'Marks deducted 5.00 (an effective penalty of 5%).',
            ],
            'no mark' => [
                ['gradebefore' => 30, 'bandpercentage' => 100, 'grademax' => 100, 'gradepass' => 40,
                    'deductedmark' => 30, 'effectivepercent' => 100],
                [
                    'markbefore' => '30.00',
                    'band' => '- 30.00',
                    'final' => '0.00',
                    'passmark' => '40.00',
                ],
                ['floor'],
                'Late penalty: no mark',
                'Marks deducted 30.00 (an effective penalty of 100%).',
            ],
        ];
    }

    /**
     * F2: the worked sum from a consistent snapshot; the pass mark row is always shown.
     *
     * Pins deviation L10 (the breakdown is a worked sum).
     *
     * @param array $snapshotfields Snapshot fields.
     * @param array $expectedrows data-row => amount text.
     * @param array $absentrows data-row values that must not appear.
     * @param string $bandlabel Expected band row label.
     * @param string $effectiveline Expected effective penalty sentence.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('breakdown_provider')]
    public function test_breakdown_worked_sum(
        array $snapshotfields,
        array $expectedrows,
        array $absentrows,
        string $bandlabel,
        string $effectiveline,
    ): void {
        $assign = $this->create_assign();
        $graderow = $this->grade($assign, $snapshotfields['gradebefore']);
        $this->set_gradebook($assign, 'deductedmark', $snapshotfields['deductedmark']);
        $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_snapshot(array_merge([
            'assignid' => $assign->get_instance()->id,
            'userid' => $this->student->id,
            'submissionid' => 0,
            'attemptnumber' => 0,
            'priorpenalty' => 0,
        ], $snapshotfields));
        $this->enable_penalties();

        $this->setUser($this->student);
        $html = $this->plugin($assign)->view($graderow);
        $this->assertStringContainsString('data-region="strathpenalty-breakdown"', $html);
        $this->assertStringContainsString(get_string('breakdown_heading', 'assignfeedback_strathpenalty'), $html);
        foreach ($expectedrows as $row => $amount) {
            $this->assertMatchesRegularExpression(
                '~<tr data-row="' . $row . '">.*?' . preg_quote($amount, '~') . '.*?</tr>~s',
                $html,
                "Row {$row}"
            );
        }
        foreach ($absentrows as $row) {
            $this->assertStringNotContainsString('data-row="' . $row . '"', $html);
        }
        $this->assertStringContainsString('data-row="effective"', $html);
        $this->assertStringContainsString($bandlabel, $html);
        $this->assertStringContainsString($effectiveline, $html);
        $this->assertStringNotContainsString(get_string('breakdown_unavailable', 'assignfeedback_strathpenalty'), $html);
    }

    /**
     * F2 fallback: a missing or mismatched snapshot shows only the marks deducted and the "not available" note.
     *
     * Pins deviation L11 ("breakdown unavailable" fallback).
     */
    public function test_breakdown_unavailable_when_snapshot_missing_or_mismatched(): void {
        $assign = $this->create_assign();
        $graderow = $this->grade($assign, 70);
        $this->set_gradebook($assign, 'deductedmark', 10);
        $this->enable_penalties();
        $this->setUser($this->student);
        $unavailable = get_string('breakdown_unavailable', 'assignfeedback_strathpenalty');

        // Missing.
        $html = $this->plugin($assign)->view($graderow);
        $this->assertStringContainsString($unavailable, $html);
        $this->assertStringContainsString('Marks deducted 10.00', $html);
        $this->assertStringNotContainsString('data-row=', $html);

        // Mismatched: the snapshot explains 5 marks but core deducted 10.
        $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_snapshot([
            'assignid' => $assign->get_instance()->id,
            'userid' => $this->student->id,
            'submissionid' => 0,
            'attemptnumber' => 0,
            'gradebefore' => 70,
            'bandpercentage' => 10,
            'grademax' => 100,
            'gradepass' => 40,
            'deductedmark' => 5,
            'effectivepercent' => 5,
        ]);
        $html = $this->plugin($assign)->view($graderow);
        $this->assertStringContainsString($unavailable, $html);
        $this->assertStringContainsString('Marks deducted 10.00', $html);
        $this->assertStringNotContainsString('data-row=', $html);
    }

    /**
     * F2 with no applied penalty shows the "no late penalty" note.
     */
    public function test_breakdown_none_without_penalty(): void {
        $assign = $this->create_assign();
        $graderow = $this->grade($assign, 70);
        $this->enable_penalties();
        $this->setUser($this->student);

        $html = $this->plugin($assign)->view($graderow);
        $this->assertStringContainsString(get_string('breakdown_none', 'assignfeedback_strathpenalty'), $html);
        $this->assertStringNotContainsString('data-row=', $html);
    }

    /**
     * T7: the offline notice is added only when penalties apply and no online submission plugin is enabled.
     *
     * Pins deviation L13 (offline assignments).
     */
    public function test_offline_notice(): void {
        $offline = $this->create_assign();
        $online = $this->create_assign(['assignsubmission_onlinetext_enabled' => 1]);
        $data = new \stdClass();

        // Penalties off: nothing.
        $mform = new \MoodleQuickForm('testform', 'post', '');
        $this->assertFalse($this->plugin($offline)->get_form_elements_for_user(null, $mform, $data, $this->student->id));
        $this->assertFalse($mform->elementExists('strathpenalty_offline'));

        $this->enable_penalties();
        $offline = penalty_engine::get_assign((int) $offline->get_instance()->id);
        $online = penalty_engine::get_assign((int) $online->get_instance()->id);

        $mform = new \MoodleQuickForm('testform', 'post', '');
        $this->assertTrue($this->plugin($offline)->get_form_elements_for_user(null, $mform, $data, $this->student->id));
        $this->assertTrue($mform->elementExists('strathpenalty_offline'));

        $mform = new \MoodleQuickForm('testform', 'post', '');
        $this->assertFalse($this->plugin($online)->get_form_elements_for_user(null, $mform, $data, $this->student->id));
        $this->assertFalse($mform->elementExists('strathpenalty_offline'));
    }

    /**
     * Fixed overrides: nothing stored, nothing sent to the gradebook.
     */
    public function test_fixed_overrides(): void {
        $assign = $this->create_assign();
        $plugin = $this->plugin($assign);
        $grade = new \stdClass();
        $this->assertTrue($plugin->is_enabled());
        $this->assertFalse($plugin->is_configurable());
        $this->assertFalse($plugin->supports_quickgrading());
        $this->assertFalse($plugin->is_feedback_modified($grade, new \stdClass()));
        $this->assertTrue($plugin->save($grade, new \stdClass()));
        $this->assertSame('', $plugin->text_for_gradebook($grade));
        $this->assertTrue($plugin->delete_instance());
        $this->assertSame([], $plugin->get_config_for_external());
    }
}
