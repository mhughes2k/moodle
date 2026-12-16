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

use core\output\notification;
use local_strathpenalty\local\excircs\excircs_exception;
use report_strathpenalty\form\grant_form;
use report_strathpenalty\form\revoke_form;
use report_strathpenalty\local\action_controller;
use report_strathpenalty\tests\report_fixture;

/**
 * Tests for grant and revoke from the report (T14): capability, sesskey and record in context (D2).
 *
 * @package    report_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(action_controller::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(grant_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(revoke_form::class)]
final class action_test extends \advanced_testcase {
    use report_fixture;

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass Editing teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \assign The assignment. */
    private \assign $assign;

    /**
     * Enable penalties and create a course, an assignment, a teacher and a student.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->enable_penalties();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->assign = $this->create_penalty_assignment($this->course);
    }

    /**
     * Clear simulated form submissions.
     *
     * @return void
     */
    protected function tearDown(): void {
        $_POST = [];
        $_GET = [];
        parent::tearDown();
    }

    /**
     * Only grant and revoke are accepted.
     *
     * @return void
     */
    public function test_invalid_action(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invalidaction', 'error'));
        action_controller::require_valid_action('delete');
    }

    /**
     * The context must be an assignment's module context.
     *
     * @return void
     */
    public function test_resolve_context(): void {
        [$context, $course, $cm] = action_controller::resolve_context($this->assign->get_context()->id);
        $this->assertEquals($this->assign->get_context()->id, $context->id);
        $this->assertEquals($this->course->id, $course->id);
        $this->assertEquals($this->assign->get_course_module()->id, $cm->id);

        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $this->course->id]);
        foreach ([\context_course::instance($this->course->id)->id, \context_module::instance($forum->cmid)->id] as $id) {
            try {
                action_controller::resolve_context($id);
                $this->fail('Expected invalidcontext');
            } catch (\moodle_exception $exception) {
                $this->assertEquals('invalidcontext', $exception->errorcode);
            }
        }
    }

    /**
     * Grant and revoke require the manage capability.
     *
     * @return void
     */
    public function test_requires_capability(): void {
        $submission = $this->submit($this->assign, $this->student->id, self::$due + DAYSECS);
        $record = $this->create_excircs($submission);
        $this->setUser($this->student);
        foreach ([['grant', $submission->id], ['revoke', $record->id]] as [$action, $id]) {
            try {
                action_controller::create($action, $this->assign->get_context(), (int) $id);
                $this->fail('Expected required_capability_exception');
            } catch (\required_capability_exception $exception) {
                $this->assertSame('nopermissions', $exception->errorcode);
                $this->assertStringContainsString(
                    get_capability_string('local/strathpenalty:manageexceptionalcircumstances'),
                    $exception->getMessage()
                );
            }
        }
    }

    /**
     * The submission or record must belong to the context's assignment (D2).
     *
     * Pins deviation D2 (grant and revoke are checked against the context).
     *
     * @return void
     */
    public function test_record_in_context(): void {
        $other = $this->create_penalty_assignment($this->course);
        $othersubmission = $this->submit($other, $this->student->id, self::$due + DAYSECS);
        $otherrecord = $this->create_excircs($othersubmission);
        $this->setUser($this->teacher);
        foreach (
            [['grant', $othersubmission->id], ['revoke', $otherrecord->id], ['revoke', $otherrecord->id + 1000]] as [$action, $id]
        ) {
            try {
                action_controller::create($action, $this->assign->get_context(), (int) $id);
                $this->fail('Expected excircs_exception');
            } catch (excircs_exception $exception) {
                $this->assertEquals('wrongassignment', $exception->reason);
            }
        }
    }

    /**
     * A submitted form without the right sesskey is rejected.
     *
     * Pins deviation D2 (grant and revoke need a sesskey).
     *
     * @return void
     */
    public function test_requires_sesskey(): void {
        $submission = $this->submit($this->assign, $this->student->id, self::$due + DAYSECS);
        $this->setUser($this->teacher);
        $controller = action_controller::create('grant', $this->assign->get_context(), (int) $submission->id);

        grant_form::mock_submit([
            'action' => 'grant',
            'contextid' => $this->assign->get_context()->id,
            'submissionid' => $submission->id,
            'categoryid' => 0,
        ]);
        $_POST['sesskey'] = 'wrongsesskey';
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invalidsesskey', 'error'));
        $controller->get_form();
    }

    /**
     * Grant then revoke through the forms.
     *
     * Pins deviation L14 (staff grants carry an optional category).
     *
     * @return void
     */
    public function test_grant_and_revoke(): void {
        global $DB;
        $category = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_category();
        $submission = $this->submit($this->assign, $this->student->id, self::$due + DAYSECS);
        $this->setUser($this->teacher);
        $context = $this->assign->get_context();

        $controller = action_controller::create('grant', $context, (int) $submission->id);
        $this->assertEquals(fullname($this->student), $controller->get_subject_name());
        grant_form::mock_submit([
            'action' => 'grant',
            'contextid' => $context->id,
            'submissionid' => $submission->id,
            'categoryid' => $category->id,
        ]);
        $data = $controller->get_form()->get_data();
        $this->assertNotNull($data);
        $notifications = $controller->process($data, (int) $this->teacher->id);
        $this->assertEquals(notification::NOTIFY_SUCCESS, $notifications[0][1]);
        $record = $DB->get_record('local_strathpenalty_excircs', ['submissionid' => $submission->id], '*', MUST_EXIST);
        $this->assertEquals('grant', $record->source);
        $this->assertEquals($this->teacher->id, $record->grantedby);
        $this->assertEquals($category->id, $record->categoryid);

        // A second grant for the same due date is refused with an error notification.
        $notifications = $controller->process($data, (int) $this->teacher->id);
        $this->assertEquals(notification::NOTIFY_ERROR, $notifications[0][1]);

        $_POST = [];
        $controller = action_controller::create('revoke', $context, (int) $record->id);
        revoke_form::mock_submit([
            'action' => 'revoke',
            'contextid' => $context->id,
            'excircsid' => $record->id,
        ]);
        $data = $controller->get_form()->get_data();
        $this->assertNotNull($data);
        $notifications = $controller->process($data, (int) $this->teacher->id);
        $this->assertEquals(notification::NOTIFY_SUCCESS, $notifications[0][1]);
        $this->assertEquals(
            $this->teacher->id,
            $DB->get_field('local_strathpenalty_excircs', 'revokedby', ['id' => $record->id])
        );
    }

    /**
     * A grant that cannot change the penalty is still recorded, with the no-effect notice (D12).
     *
     * Pins deviation D12 (grants are allowed anywhere, with a no-effect notice).
     *
     * @return void
     */
    public function test_grant_no_effect(): void {
        global $DB;
        $submission = $this->submit($this->assign, $this->student->id, self::$due - HOURSECS);
        $this->setUser($this->teacher);
        $context = $this->assign->get_context();
        $controller = action_controller::create('grant', $context, (int) $submission->id);

        grant_form::mock_submit([
            'action' => 'grant',
            'contextid' => $context->id,
            'submissionid' => $submission->id,
            'categoryid' => 0,
        ]);
        $data = $controller->get_form()->get_data();
        $notifications = $controller->process($data, (int) $this->teacher->id);
        $this->assertEquals([
            notification::NOTIFY_SUCCESS,
            notification::NOTIFY_WARNING,
        ], array_column($notifications, 1));
        $this->assertEquals(get_string('noeffect', 'report_strathpenalty'), $notifications[1][0]);
        $this->assertTrue($DB->record_exists(
            'local_strathpenalty_excircs',
            ['submissionid' => $submission->id, 'categoryid' => null]
        ));
    }
}
