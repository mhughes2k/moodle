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

namespace local_strathpenalty\form;

use core\plugininfo\gradepenalty;
use core_grades\penalty_manager;
use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\penalty\penalty_engine;
use local_strathpenalty\local\scheme\scheme;
use local_strathpenalty\local\stepchange\late_restore;

/**
 * Tests for the assignment settings form callbacks (DESIGN 8.3; T9, T10, late-restore notice, decision I-7).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(coursemodule_extension::class)]
final class coursemodule_extension_test extends \advanced_testcase {
    /** @var string Site timezone used by every test. */
    private const TIMEZONE = 'Europe/London';

    /**
     * Load the form libraries.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/course/moodleform_mod.php');
        require_once($CFG->dirroot . '/mod/assign/mod_form.php');
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
    }

    /**
     * Turn on core grade penalties for assignments and this penalty plugin; fix the site timezone.
     *
     * @return void
     */
    private function enable_penalties(): void {
        $this->setTimezone(self::TIMEZONE, self::TIMEZONE);
        penalty_manager::enable_module('assign');
        gradepenalty::enable_plugin('strathpenalty', 1);
        working_day_calendar::reset_cache();
    }

    /**
     * A local timestamp in the site timezone.
     *
     * @param string $datetime Date and time, e.g. '2027-03-01 10:00'.
     * @return int
     */
    private function local_time(string $datetime): int {
        return (new \DateTimeImmutable($datetime, new \DateTimeZone(self::TIMEZONE)))->getTimestamp();
    }

    /**
     * Build the settings form for a new assignment, as course/modedit.php does.
     *
     * @param \stdClass $course The course.
     * @return \mod_assign_mod_form
     */
    private function build_new_form(\stdClass $course): \mod_assign_mod_form {
        global $PAGE;
        // A fresh page per form, as each real request gets one: the theme is fixed once a form is built.
        $PAGE = new \moodle_page();
        $PAGE->set_course($course);
        [, , $section, , $data] = prepare_new_moduleinfo_data($course, 'assign', 0);
        return new \mod_assign_mod_form($data, $section->section, null, $course);
    }

    /**
     * Build the settings form for an existing assignment, as course/modedit.php does.
     *
     * @param \stdClass $course The course.
     * @param int $cmid The course module id.
     * @return \mod_assign_mod_form
     */
    private function build_edit_form(\stdClass $course, int $cmid): \mod_assign_mod_form {
        global $PAGE;
        // A fresh page per form, as each real request gets one: the theme is fixed once a form is built.
        $PAGE = new \moodle_page();
        $PAGE->set_course($course);
        $cm = get_coursemodule_from_id('assign', $cmid, 0, false, MUST_EXIST);
        [$cm, , , $data, $section] = get_moduleinfo_data($cm, $course);
        return new \mod_assign_mod_form($data, $section->section, $cm, $course);
    }

    /**
     * The quickform object of a form.
     *
     * @param \moodleform $form The form.
     * @return \MoodleQuickForm
     */
    private function get_mform(\moodleform $form): \MoodleQuickForm {
        $property = new \ReflectionProperty(\moodleform::class, '_form');
        return $property->getValue($form);
    }

    /**
     * The hideIf rules registered on a quickform.
     *
     * @param \MoodleQuickForm $mform The form.
     * @return array Indexed by dependent-on element, condition and value.
     */
    private function get_hideifs(\MoodleQuickForm $mform): array {
        $property = new \ReflectionProperty(\MoodleQuickForm::class, '_hideifs');
        return $property->getValue($mform);
    }

    /**
     * Valid submitted data for a points-graded assignment with Grade penalty Yes and a due date.
     *
     * @param int $duedate The due date.
     * @param array $overrides Values to change.
     * @return array
     */
    private function form_data(int $duedate, array $overrides = []): array {
        return array_merge([
            'gradepenalty' => 1,
            'duedate' => $duedate,
            'cutoffdate' => 0,
            'grade' => 100,
            'gradepass' => '40',
        ], $overrides);
    }

    /**
     * Remove the 'decided' marker rows of an assignment.
     *
     * @param int $assignid The assignment id.
     * @return void
     */
    private function delete_marker(int $assignid): void {
        global $DB;
        $DB->delete_records('assign_plugin_config', [
            'assignment' => $assignid,
            'subtype' => 'assignsubmission',
            'plugin' => 'strathpenalty',
            'name' => late_restore::MARKER_NAME,
        ]);
    }

    /**
     * A new assignment defaults to Grade penalty Yes (ticket 06 decision 2).
     *
     * @return void
     */
    public function test_new_instance_defaults_to_yes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_penalties();
        $course = $this->getDataGenerator()->create_course();

        $mform = $this->get_mform($this->build_new_form($course));

        $this->assertTrue($mform->elementExists('gradepenalty'));
        $this->assertEquals(1, $mform->_defaultValues['gradepenalty']);
    }

    /**
     * Editing an existing assignment keeps core's default (the saved value is loaded later by core).
     *
     * @return void
     */
    public function test_existing_instance_keeps_core_default(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_penalties();
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'gradepenalty' => 1]);

        $mform = $this->get_mform($this->build_edit_form($course, (int) $assign->cmid));

        $this->assertEquals(0, $mform->_defaultValues['gradepenalty']);
    }

    /**
     * Nothing is added when core grade penalties are off for assignments (no Grade penalty element).
     *
     * @return void
     */
    public function test_nothing_added_when_penalties_disabled(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->setTimezone(self::TIMEZONE, self::TIMEZONE);
        penalty_manager::disable_module('assign');
        $course = $this->getDataGenerator()->create_course();

        $mform = $this->get_mform($this->build_new_form($course));

        $this->assertFalse($mform->elementExists('gradepenalty'));
        $this->assertFalse($mform->elementExists(coursemodule_extension::NOTE));
        $this->assertFalse($mform->elementExists(coursemodule_extension::OFFLINE_WARNING));
    }

    /**
     * The T9 note and the offline warning follow Grade penalty, with their hide rules (ticket 09 decision 3).
     *
     * Pins deviation L13 (settings-form warning for offline assignments).
     *
     * @return void
     */
    public function test_note_and_offline_warning_added(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_penalties();
        set_config('policyurl', '', 'local_strathpenalty');
        $course = $this->getDataGenerator()->create_course();

        $mform = $this->get_mform($this->build_new_form($course));

        $this->assertTrue($mform->elementExists(coursemodule_extension::NOTE));
        $this->assertTrue($mform->elementExists(coursemodule_extension::OFFLINE_WARNING));
        $penaltyindex = $mform->_elementIndex['gradepenalty'];
        $this->assertSame($penaltyindex + 1, $mform->_elementIndex[coursemodule_extension::NOTE]);
        $this->assertSame($penaltyindex + 2, $mform->_elementIndex[coursemodule_extension::OFFLINE_WARNING]);
        $this->assertFalse($mform->elementExists(coursemodule_extension::LATE_RESTORE_NOTICE));

        // Decision I-29: no policy URL means the variant without a link.
        $notehtml = $mform->getElement(coursemodule_extension::NOTE)->toHtml();
        $this->assertStringContainsString(get_string('form_settingsnote_nourl', 'local_strathpenalty'), $notehtml);
        $warninghtml = $mform->getElement(coursemodule_extension::OFFLINE_WARNING)->toHtml();
        $this->assertStringContainsString(get_string('form_offlinewarning', 'local_strathpenalty'), $warninghtml);

        $hideifs = $this->get_hideifs($mform);
        $this->assertContains(coursemodule_extension::NOTE, $hideifs['gradepenalty']['eq'][0]);
        $this->assertContains(coursemodule_extension::OFFLINE_WARNING, $hideifs['gradepenalty']['eq'][0]);
        $this->assertContains(coursemodule_extension::NOTE, $hideifs['duedate[enabled]']['notchecked'][1]);
        $this->assertContains(coursemodule_extension::NOTE, $hideifs['grade[modgrade_type]']['neq']['point']);

        // The offline warning hides when any online submission type is ticked; comments never count.
        foreach (['assignsubmission_onlinetext_enabled', 'assignsubmission_file_enabled'] as $checkboxname) {
            $this->assertContains(coursemodule_extension::OFFLINE_WARNING, $hideifs[$checkboxname]['checked'][1]);
        }
        $this->assertNotContains(
            coursemodule_extension::OFFLINE_WARNING,
            $hideifs['assignsubmission_comments_enabled']['checked'][1] ?? [],
        );
    }

    /**
     * With a policy URL the T9 note links to it (decision I-29).
     *
     * Pins deviation D18 (configurable policy URL).
     *
     * @return void
     */
    public function test_note_links_to_policy_url(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_penalties();
        $policyurl = 'https://example.com/late-policy';
        set_config('policyurl', $policyurl, 'local_strathpenalty');
        $course = $this->getDataGenerator()->create_course();

        $mform = $this->get_mform($this->build_new_form($course));

        $notehtml = $mform->getElement(coursemodule_extension::NOTE)->toHtml();
        $expected = get_string('form_settingsnote', 'local_strathpenalty', (object) ['policyurl' => $policyurl]);
        $this->assertStringContainsString($expected, $notehtml);
    }

    /**
     * The late-restore notice shows before Grade penalty on an existing assignment that is due (ticket 16 decision 7).
     *
     * Pins deviation L23 (late restores arrive with penalties off and a teacher notice).
     *
     * @return void
     */
    public function test_late_restore_notice_shown_when_due(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_penalties();
        $cutoff = $this->local_time('2027-01-04 00:00');
        late_restore::set_cutoff($cutoff);
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'gradepenalty' => 0,
            'duedate' => $cutoff + WEEKSECS,
        ]);
        $this->delete_marker((int) $assign->id);

        $mform = $this->get_mform($this->build_edit_form($course, (int) $assign->cmid));

        $this->assertTrue($mform->elementExists(coursemodule_extension::LATE_RESTORE_NOTICE));
        $this->assertSame(
            $mform->_elementIndex['gradepenalty'] - 1,
            $mform->_elementIndex[coursemodule_extension::LATE_RESTORE_NOTICE],
        );
        $noticehtml = $mform->getElement(coursemodule_extension::LATE_RESTORE_NOTICE)->toHtml();
        $this->assertStringContainsString(get_string('latesrestorenotice', 'local_strathpenalty'), $noticehtml);

        // Once decided, the notice goes.
        late_restore::mark_decided((int) $assign->id);
        $mform = $this->get_mform($this->build_edit_form($course, (int) $assign->cmid));
        $this->assertFalse($mform->elementExists(coursemodule_extension::LATE_RESTORE_NOTICE));
    }

    /**
     * No late-restore notice when Grade penalty is Yes or for a new assignment.
     *
     * @return void
     */
    public function test_late_restore_notice_not_shown(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_penalties();
        $cutoff = $this->local_time('2027-01-04 00:00');
        late_restore::set_cutoff($cutoff);
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'gradepenalty' => 1,
            'duedate' => $cutoff + WEEKSECS,
        ]);
        $this->delete_marker((int) $assign->id);

        $mform = $this->get_mform($this->build_edit_form($course, (int) $assign->cmid));
        $this->assertFalse($mform->elementExists(coursemodule_extension::LATE_RESTORE_NOTICE));

        $mform = $this->get_mform($this->build_new_form($course));
        $this->assertFalse($mform->elementExists(coursemodule_extension::LATE_RESTORE_NOTICE));
    }

    /**
     * A pass mark above 0 is required when the penalty applies (T10).
     *
     * @return void
     */
    public function test_validation_requires_pass_mark(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_penalties();
        $course = $this->getDataGenerator()->create_course();
        $form = $this->build_new_form($course);
        $duedate = $this->local_time('2027-03-01 10:00');
        $expected = get_string('form_error_passmark', 'local_strathpenalty');

        foreach (['', '0', '-5'] as $gradepass) {
            $errors = coursemodule_extension::validation($form, $this->form_data($duedate, ['gradepass' => $gradepass]));
            $this->assertSame(['gradepass' => $expected], $errors, "Pass mark '{$gradepass}'");
        }
        $this->assertSame([], coursemodule_extension::validation($form, $this->form_data($duedate)));
    }

    /**
     * The cut-off date must be on or after t7, counting closures that apply to the course (T10).
     *
     * @return void
     */
    public function test_validation_cutoff_against_t7_with_closures(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_penalties();
        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $duedate = $this->local_time('2027-03-01 10:00');

        $before = scheme::thresholds($duedate, working_day_calendar::for_context($coursecontext));
        $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_calendar_row([
            'contextid' => $coursecontext->id,
            'calendardate' => '2027-03-03',
        ]);
        $after = scheme::thresholds($duedate, working_day_calendar::for_context($coursecontext));
        $t7before = $before[scheme::THRESHOLD_COUNT - 1];
        $t7 = $after[scheme::THRESHOLD_COUNT - 1];
        $this->assertGreaterThan($t7before, $t7, 'The closure moves t7 later.');

        $form = $this->build_new_form($course);

        // On the t7 the closure-free calendar gives: too soon.
        $errors = coursemodule_extension::validation($form, $this->form_data($duedate, ['cutoffdate' => $t7before]));
        $this->assertSame(
            ['cutoffdate' => get_string('form_error_cutoff', 'local_strathpenalty', userdate($t7))],
            $errors,
        );

        // On or after t7, or no cut-off: fine.
        $this->assertSame([], coursemodule_extension::validation($form, $this->form_data($duedate, ['cutoffdate' => $t7])));
        $this->assertSame([], coursemodule_extension::validation(
            $form,
            $this->form_data($duedate, ['cutoffdate' => $t7 + DAYSECS]),
        ));
        $this->assertSame([], coursemodule_extension::validation($form, $this->form_data($duedate, ['cutoffdate' => 0])));
    }

    /**
     * Both errors are reported together.
     *
     * @return void
     */
    public function test_validation_reports_both_errors(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_penalties();
        $course = $this->getDataGenerator()->create_course();
        $form = $this->build_new_form($course);
        $duedate = $this->local_time('2027-03-01 10:00');

        $errors = coursemodule_extension::validation(
            $form,
            $this->form_data($duedate, ['gradepass' => '', 'cutoffdate' => $duedate + HOURSECS]),
        );

        $this->assertEqualsCanonicalizing(['gradepass', 'cutoffdate'], array_keys($errors));
    }

    /**
     * No validation when Grade penalty is No.
     *
     * @return void
     */
    public function test_no_validation_when_penalty_off(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_penalties();
        $course = $this->getDataGenerator()->create_course();
        $form = $this->build_new_form($course);
        $duedate = $this->local_time('2027-03-01 10:00');

        $data = $this->form_data($duedate, ['gradepenalty' => 0, 'gradepass' => '', 'cutoffdate' => $duedate + HOURSECS]);

        $this->assertSame([], coursemodule_extension::validation($form, $data));
    }

    /**
     * Decision I-7: Grade penalty Yes with no due date, or with scale grading, saves without error and gets no penalty.
     *
     * @return void
     */
    public function test_no_due_date_or_scale_saves_and_is_not_penalised(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_penalties();
        $course = $this->getDataGenerator()->create_course();
        $scale = $this->getDataGenerator()->create_scale(['courseid' => $course->id]);
        $form = $this->build_new_form($course);
        $duedate = $this->local_time('2027-03-01 10:00');

        // Saves without error: no "due date required" or "points required" check, and the rest is skipped.
        $nodue = $this->form_data(0, ['gradepass' => '', 'cutoffdate' => HOURSECS]);
        $this->assertSame([], coursemodule_extension::validation($form, $nodue));
        $scaled = $this->form_data($duedate, ['grade' => -$scale->id, 'gradepass' => '', 'cutoffdate' => $duedate + HOURSECS]);
        $this->assertSame([], coursemodule_extension::validation($form, $scaled));

        // Gets no penalty: core and this plugin both treat the assignment as not penalised.
        $nodueassign = $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'gradepenalty' => 1,
            'duedate' => 0,
        ]);
        $scaleassign = $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'gradepenalty' => 1,
            'duedate' => $duedate,
            'grade' => -$scale->id,
        ]);
        $pointsassign = $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'gradepenalty' => 1,
            'duedate' => $duedate,
            'grade' => 100,
        ]);
        foreach ([$nodueassign, $scaleassign] as $assign) {
            $this->assertFalse(\mod_assign\penalty\helper::is_penalty_enabled((int) $assign->id));
            $this->assertFalse(penalty_engine::is_enabled_for_assignment((int) $assign->id));
        }
        // Control: the same setup with a due date and points is penalised.
        $this->assertTrue(penalty_engine::is_enabled_for_assignment((int) $pointsassign->id));
    }

    /**
     * Forms of other activities are left alone.
     *
     * @return void
     */
    public function test_other_activity_forms_ignored(): void {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/mod/page/mod_form.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->enable_penalties();
        $course = $this->getDataGenerator()->create_course();
        $PAGE->set_course($course);
        [, , $section, , $data] = prepare_new_moduleinfo_data($course, 'page', 0);
        $form = new \mod_page_mod_form($data, $section->section, null, $course);

        $this->assertFalse($this->get_mform($form)->elementExists(coursemodule_extension::NOTE));
        $data = $this->form_data($this->local_time('2027-03-01 10:00'), ['gradepass' => '']);
        $this->assertSame([], coursemodule_extension::validation($form, $data));
    }
}
