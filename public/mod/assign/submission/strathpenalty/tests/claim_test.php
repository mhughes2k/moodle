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
 * Tests for the student claim page action.
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace assignsubmission_strathpenalty;

use assignsubmission_strathpenalty\form\claim_form;
use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\excircs\excircs_api;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/mod/assign/submission/strathpenalty/locallib.php');

/**
 * Tests for view_page('claim') (S2, DESIGN 8.1).
 *
 * @package    assignsubmission_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\assign_submission_strathpenalty::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(claim_form::class)]
final class claim_test extends \advanced_testcase {
    /** @var int Due date used by the tests (Thursday 9 October 2025, 10:00 Europe/London). */
    private const DUE = 1760000400;

    /** @var int One hour. */
    private const HOUR = 3600;

    /** @var \assign The assignment. */
    private \assign $assign;

    /** @var \stdClass The submitting student. */
    private \stdClass $student;

    /** @var \stdClass Another student. */
    private \stdClass $otherstudent;

    /** @var \stdClass The student's late submission. */
    private \stdClass $submission;

    /** @var int A visible category id. */
    private int $categoryid;

    /**
     * Enable penalties and create an assignment with a late submission inside the four-hour window.
     *
     * @return void
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        \core_grades\penalty_manager::enable_module('assign');
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 1);
        working_day_calendar::reset_cache();
        $this->mock_clock_with_frozen(self::DUE + 3 * self::HOUR);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $this->student = $generator->create_and_enrol($course, 'student');
        $this->otherstudent = $generator->create_and_enrol($course, 'student');
        $instance = $generator->create_module('assign', [
            'course' => $course->id,
            'duedate' => self::DUE,
            'gradepenalty' => 1,
            'grade' => 100,
        ]);
        $this->assign = $this->get_assign((int) $instance->id);
        $this->categoryid = (int) $generator->get_plugin_generator('local_strathpenalty')->create_category()->id;

        $submission = $this->assign->get_user_submission((int) $this->student->id, true);
        $DB->update_record('assign_submission', (object) [
            'id' => $submission->id,
            'status' => ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            'timemodified' => self::DUE + 2 * self::HOUR,
        ]);
        $this->submission = $DB->get_record('assign_submission', ['id' => $submission->id], '*', MUST_EXIST);
        $this->setUser($this->student);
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
     * The plugin instance.
     *
     * @return \assign_submission_strathpenalty
     */
    private function get_plugin(): \assign_submission_strathpenalty {
        return $this->assign->get_submission_plugin_by_type('strathpenalty');
    }

    /**
     * Simulate a posted claim form.
     *
     * @param int $submissionid The submission id posted.
     * @param int $categoryid The category id posted.
     * @return void
     */
    private function post_claim(int $submissionid, int $categoryid): void {
        claim_form::mock_submit([
            'id' => $this->assign->get_course_module()->id,
            'action' => 'viewpluginpage',
            'pluginsubtype' => 'assignsubmission',
            'plugin' => 'strathpenalty',
            'pluginaction' => 'claim',
            'sid' => $submissionid,
            'categoryid' => $categoryid,
        ]);
    }

    /**
     * The assignment view URL.
     *
     * @return string
     */
    private function view_url(): string {
        return (new \moodle_url('/mod/assign/view.php', ['id' => $this->assign->get_course_module()->id]))->out(false);
    }

    /**
     * Number of exceptional circumstances records.
     *
     * @return int
     */
    private function count_records(): int {
        global $DB;
        return $DB->count_records('local_strathpenalty_excircs');
    }

    /**
     * A valid claim is recorded and the student is sent back with a success message.
     *
     * @return void
     */
    public function test_claim_success(): void {
        $this->post_claim((int) $this->submission->id, $this->categoryid);
        [$url, $message, $type] = $this->get_plugin()->process_claim();

        $this->assertSame($this->view_url(), $url->out(false));
        $this->assertSame(get_string('claim_saved', 'assignsubmission_strathpenalty'), $message);
        $this->assertSame(\core\output\notification::NOTIFY_SUCCESS, $type);
        $active = excircs_api::get_active((int) $this->submission->id, self::DUE);
        $this->assertNotNull($active);
        $this->assertSame($this->categoryid, $active->categoryid);
        $this->assertSame((int) $this->student->id, $active->claimedby);
    }

    /**
     * view_page('claim') records the claim and redirects (redirect throws under PHPUnit).
     *
     * @return void
     */
    public function test_view_page_claim_redirects(): void {
        $this->post_claim((int) $this->submission->id, $this->categoryid);
        try {
            $this->get_plugin()->view_page('claim');
            $this->fail('A redirect was expected.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('redirecterrordetected', $exception->errorcode);
        }
        $this->assertSame(1, $this->count_records());
    }

    /**
     * Any other plugin action only redirects and records nothing.
     *
     * @return void
     */
    public function test_view_page_unknown_action(): void {
        $this->post_claim((int) $this->submission->id, $this->categoryid);
        try {
            $this->get_plugin()->view_page('other');
            $this->fail('A redirect was expected.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('redirecterrordetected', $exception->errorcode);
        }
        $this->assertSame(0, $this->count_records());
    }

    /**
     * With a wrong sesskey nothing is recorded.
     *
     * @return void
     */
    public function test_claim_requires_sesskey(): void {
        $this->post_claim((int) $this->submission->id, $this->categoryid);
        $_POST['sesskey'] = 'wrongsesskey';
        try {
            $this->get_plugin()->process_claim();
            $this->fail('An invalid sesskey exception was expected.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('invalidsesskey', $exception->errorcode);
        }
        $this->assertSame(0, $this->count_records());
    }

    /**
     * A submission of another assignment (or none) is rejected.
     *
     * Pins deviation D4 (claims are checked on the server).
     *
     * @return void
     */
    public function test_claim_rejects_submission_of_another_assignment(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->student->id, $course->id, 'student');
        $instance = $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'duedate' => self::DUE,
            'gradepenalty' => 1,
        ]);
        $otherassign = $this->get_assign((int) $instance->id);
        $othersubmission = $otherassign->get_user_submission((int) $this->student->id, true);

        foreach ([(int) $othersubmission->id, -1] as $submissionid) {
            $this->post_claim($submissionid, $this->categoryid);
            try {
                $this->get_plugin()->process_claim();
                $this->fail('An invalid record exception was expected.');
            } catch (\moodle_exception $exception) {
                $this->assertSame('invalidrecord', $exception->errorcode);
            }
        }
        $this->assertSame(0, $this->count_records());
    }

    /**
     * A request without the form submitted goes back to the assignment without a message.
     *
     * @return void
     */
    public function test_claim_form_not_submitted(): void {
        $_POST = ['sesskey' => sesskey(), 'sid' => $this->submission->id];
        [$url, $message] = $this->get_plugin()->process_claim();
        $this->assertSame($this->view_url(), $url->out(false));
        $this->assertSame('', $message);
        $this->assertSame(0, $this->count_records());
    }

    /**
     * Data provider for test_claim_failure.
     *
     * @return array
     */
    public static function claim_failure_provider(): array {
        return [
            'window closed' => ['windowclosed', excircs_api::REASON_WINDOW_CLOSED],
            'not the submitter' => ['otherstudent', excircs_api::REASON_NOT_SUBMITTER],
            'hidden category' => ['hiddencategory', excircs_api::REASON_INVALID_CATEGORY],
            'already recorded' => ['alreadyrecorded', excircs_api::REASON_ALREADY_RECORDED],
            'penalties off' => ['penaltiesoff', excircs_api::REASON_NOT_ENABLED],
        ];
    }

    /**
     * Each refused claim returns the error message and records nothing new.
     *
     * @param string $case The failure to set up.
     * @param string $reason The expected excircs_api reason.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('claim_failure_provider')]
    public function test_claim_failure(string $case, string $reason): void {
        global $DB;
        $categoryid = $this->categoryid;
        $expectedcount = 0;
        switch ($case) {
            case 'windowclosed':
                $this->mock_clock_with_frozen(self::DUE + 5 * self::HOUR);
                break;
            case 'otherstudent':
                $this->setUser($this->otherstudent);
                break;
            case 'hiddencategory':
                $categoryid = (int) $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')
                    ->create_category(['visible' => 0])->id;
                break;
            case 'alreadyrecorded':
                excircs_api::claim($this->assign, $this->submission, (int) $this->student->id, $this->categoryid);
                $expectedcount = 1;
                break;
            case 'penaltiesoff':
                $DB->set_field('assign', 'gradepenalty', 0, ['id' => $this->assign->get_instance()->id]);
                $this->assign = $this->get_assign((int) $this->assign->get_instance()->id);
                break;
        }

        $this->post_claim((int) $this->submission->id, $categoryid);
        [$url, $message, $type] = $this->get_plugin()->process_claim();

        $this->assertSame($this->view_url(), $url->out(false));
        $this->assertSame(\core\output\notification::NOTIFY_ERROR, $type);
        $error = get_string('excircs_error_' . $reason, 'local_strathpenalty');
        $this->assertSame(get_string('claim_failed', 'assignsubmission_strathpenalty', $error), $message);
        $this->assertSame($expectedcount, $this->count_records());
    }
}
