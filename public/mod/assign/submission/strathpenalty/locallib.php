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
 * Late submission assignment submission subplugin.
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use assignsubmission_strathpenalty\form\claim_form;
use assignsubmission_strathpenalty\output\detail;
use assignsubmission_strathpenalty\output\staff_summary;
use assignsubmission_strathpenalty\output\summary;
use local_strathpenalty\local\cleanup\cleanup;
use local_strathpenalty\local\excircs\excircs_api;
use local_strathpenalty\local\excircs\excircs_exception;
use local_strathpenalty\local\penalty\penalty_engine;
use local_strathpenalty\local\stepchange\late_restore;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/assign/submissionplugin.php');

/**
 * Late submission status, schedule and exceptional circumstances claims shown on assignment submissions (DESIGN 8.1).
 *
 * The plugin stores nothing itself and never takes part in submitting.
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_submission_strathpenalty extends assign_submission_plugin {
    /** @var string The plugin page action that records a claim. */
    public const ACTION_CLAIM = 'claim';

    /**
     * The plugin name.
     *
     * @return string
     */
    #[\Override]
    public function get_name() {
        return get_string('pluginname', 'assignsubmission_strathpenalty');
    }

    /**
     * Always enabled: penalties are switched on and off by the assignment's Grade penalty setting.
     *
     * @return bool
     */
    #[\Override]
    public function is_enabled() {
        return true;
    }

    /**
     * Not shown in the assignment settings form.
     *
     * @return bool
     */
    #[\Override]
    public function is_configurable() {
        return false;
    }

    /**
     * Never accepts submission content.
     *
     * @return bool
     */
    #[\Override]
    public function allow_submissions() {
        return false;
    }

    /**
     * Holds no submission content.
     *
     * @param stdClass $submissionorgrade The assign_submission row.
     * @return bool
     */
    #[\Override]
    public function is_empty(stdClass $submissionorgrade) {
        return true;
    }

    /**
     * Submitted data is always empty.
     *
     * @param stdClass $data The submitted form data.
     * @return bool
     */
    #[\Override]
    public function submission_is_empty(stdClass $data) {
        return true;
    }

    /**
     * Show the summary row and the grading-table column only when penalties apply to this assignment (I-23).
     *
     * @return bool
     */
    #[\Override]
    public function has_user_summary() {
        $instance = $this->assignment->has_instance() ? $this->assignment->get_instance() : null;
        if (empty($instance->id)) {
            return false;
        }
        return penalty_engine::is_enabled_for_assignment((int) $instance->id);
    }

    /**
     * Nothing to expose to external functions.
     *
     * @return array
     */
    #[\Override]
    public function get_config_for_external() {
        return [];
    }

    /**
     * Adds no settings.
     *
     * @param MoodleQuickForm $mform The settings form.
     * @return void
     */
    #[\Override]
    public function get_settings(MoodleQuickForm $mform) {
    }

    /**
     * Every settings save records that the Grade penalty choice has been made (late-restore notice, ticket 16).
     *
     * @param stdClass $formdata The settings form data.
     * @return bool
     */
    #[\Override]
    public function save_settings(stdClass $formdata) {
        late_restore::mark_decided((int) $this->assignment->get_instance()->id);
        return true;
    }

    /**
     * Remove this assignment's late submission data (assignment delete, course reset).
     *
     * @return bool
     */
    #[\Override]
    public function delete_instance() {
        cleanup::delete_for_assignment((int) $this->assignment->get_instance()->id);
        return true;
    }

    /**
     * S1/S4 (student) or T1/T4 (staff) summary.
     *
     * @param stdClass $submissionorgrade The assign_submission row (may be a partial grading-table object).
     * @param bool $showviewlink Set to false: the plugin prints its own links (I-33).
     * @return string
     */
    #[\Override]
    public function view_summary(stdClass $submissionorgrade, &$showviewlink) {
        global $OUTPUT;
        $showviewlink = false;

        $record = $this->fetch_submission($submissionorgrade);
        if ($record === null || !$this->has_user_summary()) {
            return '';
        }
        $status = penalty_engine::prospective_status($this->assignment, $record);
        if (!$this->is_student_view($record)) {
            return $OUTPUT->render(new staff_summary($this->assignment, $record, $status));
        }
        [$claimform, $deadline] = $this->claim_form_for($record);
        return $OUTPUT->render(new summary($this->assignment, $record, $status, $claimform, $deadline));
    }

    /**
     * S3: details and schedule.
     *
     * @param stdClass $submissionorgrade The assign_submission row.
     * @return string
     */
    #[\Override]
    public function view(stdClass $submissionorgrade) {
        global $OUTPUT;
        $record = $this->fetch_submission($submissionorgrade);
        if ($record === null || !$this->has_user_summary()) {
            return '';
        }
        $status = penalty_engine::prospective_status($this->assignment, $record);
        [$claimform, $deadline] = $this->is_student_view($record) ? $this->claim_form_for($record) : [null, 0];
        return $OUTPUT->render(new detail($status, $claimform, $deadline));
    }

    /**
     * Late-restore notice on the assignment view page for editors.
     *
     * @return string
     */
    #[\Override]
    public function view_header() {
        global $OUTPUT;
        if (!$this->assignment->has_instance()) {
            return '';
        }
        if (!has_capability('moodle/course:manageactivities', $this->assignment->get_context())) {
            return '';
        }
        if (!late_restore::is_notice_due($this->assignment->get_instance())) {
            return '';
        }
        return $OUTPUT->notification(
            get_string('latesrestorenotice', 'local_strathpenalty'),
            \core\output\notification::NOTIFY_WARNING,
            false,
        );
    }

    /**
     * Plugin pages: only 'claim' (S2); anything else returns to the assignment.
     *
     * @param string $action The plugin action.
     * @return string
     */
    #[\Override]
    public function view_page($action) {
        if ($action === self::ACTION_CLAIM) {
            [$url, $message, $type] = $this->process_claim();
            redirect($url, $message, null, $type);
        }
        redirect($this->view_url());
    }

    /**
     * Handle a posted claim form (S2). Separate from view_page() so it can be tested without a redirect.
     *
     * @return array{0: moodle_url, 1: string, 2: string} Redirect URL, message and notification type.
     * @throws moodle_exception When the submission does not belong to this assignment, or the sesskey is invalid.
     */
    public function process_claim(): array {
        global $DB, $USER;
        require_sesskey();

        $submissionid = required_param('sid', PARAM_INT);
        $submission = $DB->get_record('assign_submission', ['id' => $submissionid]);
        if (!$submission || (int) $submission->assignment !== (int) $this->assignment->get_instance()->id) {
            throw new moodle_exception('invalidrecord', 'error', '', 'assign_submission');
        }

        $data = claim_form::create_for($this->assignment, $submissionid)->get_data();
        if (!$data) {
            return [$this->view_url(), '', \core\output\notification::NOTIFY_INFO];
        }

        try {
            excircs_api::claim($this->assignment, $submission, (int) $USER->id, (int) ($data->categoryid ?? 0));
        } catch (excircs_exception $exception) {
            return [
                $this->view_url(),
                get_string('claim_failed', 'assignsubmission_strathpenalty', $exception->getMessage()),
                \core\output\notification::NOTIFY_ERROR,
            ];
        }
        return [
            $this->view_url(),
            get_string('claim_saved', 'assignsubmission_strathpenalty'),
            \core\output\notification::NOTIFY_SUCCESS,
        ];
    }

    /**
     * The assignment view page.
     *
     * @return moodle_url
     */
    private function view_url(): moodle_url {
        return new moodle_url('/mod/assign/view.php', ['id' => $this->assignment->get_course_module()->id]);
    }

    /**
     * Re-read the assign_submission row (the grading table passes partial objects).
     *
     * @param stdClass $submission The submission object from core.
     * @return stdClass|null The fresh row, or null when there is none.
     */
    private function fetch_submission(stdClass $submission): ?stdClass {
        global $DB;
        if (empty($submission->id)) {
            return null;
        }
        $record = $DB->get_record('assign_submission', ['id' => $submission->id]);
        return $record ?: null;
    }

    /**
     * Student mode iff the viewer is the submitter or a member of the submitting team (I-34, D11).
     *
     * @param stdClass $submission The assign_submission row.
     * @return bool
     */
    private function is_student_view(stdClass $submission): bool {
        global $USER;
        if ((int) $submission->userid > 0) {
            return (int) $submission->userid === (int) $USER->id;
        }
        $groupid = (int) $submission->groupid;
        if ($groupid > 0) {
            return groups_is_member($groupid, $USER->id);
        }
        // Default-group team submission: its members are the participants in no submission group.
        return has_capability('mod/assign:submit', $this->assignment->get_context())
            && $this->assignment->get_submission_group($USER->id) === false;
    }

    /**
     * The claim form and the claim deadline when the current user may claim now.
     *
     * @param stdClass $submission The assign_submission row.
     * @return array{0: claim_form|null, 1: int}
     */
    private function claim_form_for(stdClass $submission): array {
        global $USER;
        $eligibility = excircs_api::claim_eligibility($this->assignment, $submission, (int) $USER->id);
        if (!$eligibility->eligible) {
            return [null, 0];
        }
        return [claim_form::create_for($this->assignment, (int) $submission->id), $eligibility->deadline];
    }
}
