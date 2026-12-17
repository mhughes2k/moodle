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

namespace report_strathpenalty\local;

use core\output\notification;
use local_strathpenalty\local\category\category_api;
use local_strathpenalty\local\excircs\excircs_api;
use local_strathpenalty\local\excircs\excircs_exception;
use local_strathpenalty\local\excircs\excircs_record;
use local_strathpenalty\local\identity\anonymity;
use report_strathpenalty\form\grant_form;
use report_strathpenalty\form\revoke_form;

/**
 * Grant and revoke of exceptional circumstances from the activity view (T14; ticket 09 decision 9; D2, D12, D13).
 *
 * The page (`action.php`) resolves the context, calls require_login(), then {@see self::create()} which checks the
 * capability and that the record belongs to the context's assignment. The moodleform checks the sesskey.
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class action_controller {
    /** @var string Grant action. */
    public const ACTION_GRANT = 'grant';

    /** @var string Revoke action. */
    public const ACTION_REVOKE = 'revoke';

    /**
     * Constructor.
     *
     * @param string $action ACTION_GRANT or ACTION_REVOKE.
     * @param \context_module $context The assignment's module context.
     * @param \assign $assign The assignment.
     * @param \stdClass $submission The assign_submission row acted on.
     * @param excircs_record|null $record The record to revoke (revoke only).
     */
    private function __construct(
        /** @var string ACTION_GRANT or ACTION_REVOKE. */
        public readonly string $action,
        /** @var \context_module The assignment's module context. */
        public readonly \context_module $context,
        /** @var \assign The assignment. */
        public readonly \assign $assign,
        /** @var \stdClass The assign_submission row acted on. */
        public readonly \stdClass $submission,
        /** @var excircs_record|null The record to revoke (revoke only). */
        public readonly ?excircs_record $record,
    ) {
    }

    /**
     * Throw unless the action is grant or revoke.
     *
     * @param string $action The requested action.
     * @return void
     * @throws \moodle_exception invalidaction
     */
    public static function require_valid_action(string $action): void {
        if (!in_array($action, [self::ACTION_GRANT, self::ACTION_REVOKE], true)) {
            throw new \moodle_exception('invalidaction');
        }
    }

    /**
     * Resolve a context id to an assignment's module context, its course and course module.
     *
     * @param int $contextid The context id.
     * @return array{0: \context_module, 1: \stdClass, 2: \cm_info} Context, course and course module.
     * @throws \moodle_exception invalidcontext when it is not an assignment's module context.
     */
    public static function resolve_context(int $contextid): array {
        $context = \context::instance_by_id($contextid, IGNORE_MISSING);
        if (!$context instanceof \context_module) {
            throw new \moodle_exception('invalidcontext');
        }
        [$course, $cm] = get_course_and_cm_from_cmid($context->instanceid);
        if ($cm->modname !== 'assign') {
            throw new \moodle_exception('invalidcontext');
        }
        return [$context, $course, $cm];
    }

    /**
     * Check permission and load the record acted on. Call after require_login().
     *
     * @param string $action ACTION_GRANT or ACTION_REVOKE.
     * @param \context_module $context The assignment's module context.
     * @param int $id The submission id (grant) or the exceptional circumstances record id (revoke).
     * @return self
     * @throws \moodle_exception invalidaction, missing capability, or excircs_exception(wrongassignment) when the record
     *     is not in this assignment (D2).
     */
    public static function create(string $action, \context_module $context, int $id): self {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        self::require_valid_action($action);
        require_capability('local/strathpenalty:manageexceptionalcircumstances', $context);

        [$course, $cm] = get_course_and_cm_from_cmid($context->instanceid, 'assign');
        $assign = new \assign($context, $cm, $course);
        $assignid = (int) $cm->instance;

        $record = null;
        if ($action === self::ACTION_REVOKE) {
            $record = excircs_api::get($id);
            if ($record === null || $record->assignid !== $assignid) {
                throw new excircs_exception(excircs_api::REASON_WRONG_ASSIGNMENT);
            }
            $submissionid = $record->submissionid;
        } else {
            $submissionid = $id;
        }
        $submission = $DB->get_record('assign_submission', ['id' => $submissionid]);
        if (!$submission || (int) $submission->assignment !== $assignid) {
            throw new excircs_exception(excircs_api::REASON_WRONG_ASSIGNMENT);
        }
        return new self($action, $context, $assign, $submission, $record);
    }

    /**
     * The user or group the submission belongs to, for the confirmation and result text. While the assignment hides
     * identities from the viewer, a student is shown by participant number (ticket 29).
     *
     * @return string
     */
    public function get_subject_name(): string {
        if ((int) $this->submission->userid > 0) {
            $cm = $this->assign->get_course_module();
            if (anonymity::hides_identity($cm)) {
                return anonymity::anonymous_label($cm, (int) $this->submission->userid);
            }
            $user = \core_user::get_user((int) $this->submission->userid);
            return $user ? fullname($user) : '';
        }
        $group = (int) $this->submission->groupid > 0 ? groups_get_group((int) $this->submission->groupid) : false;
        if (!$group) {
            return get_string('defaultteam', 'assign');
        }
        return format_string($group->name, true, ['context' => $this->context]);
    }

    /**
     * The page URL for this action.
     *
     * @return \moodle_url
     */
    public function get_page_url(): \moodle_url {
        $params = ['action' => $this->action, 'contextid' => $this->context->id];
        if ($this->action === self::ACTION_REVOKE) {
            $params['excircsid'] = $this->record->id;
        } else {
            $params['submissionid'] = $this->submission->id;
        }
        return new \moodle_url('/report/strathpenalty/action.php', $params);
    }

    /**
     * The activity view to return to.
     *
     * @return \moodle_url
     */
    public function get_return_url(): \moodle_url {
        return new \moodle_url('/report/strathpenalty/index.php', ['contextid' => $this->context->id]);
    }

    /**
     * The confirmation form (posts back to the page URL).
     *
     * @return \moodleform
     */
    public function get_form(): \moodleform {
        if ($this->action === self::ACTION_REVOKE) {
            return new revoke_form($this->get_page_url(), [
                'contextid' => $this->context->id,
                'excircsid' => $this->record->id,
                'name' => $this->get_subject_name(),
            ]);
        }
        $categories = [];
        foreach (category_api::get_all(true) as $category) {
            $categories[$category->id] = $category->get_display_name();
        }
        return new grant_form($this->get_page_url(), [
            'contextid' => $this->context->id,
            'submissionid' => (int) $this->submission->id,
            'name' => $this->get_subject_name(),
            'categories' => $categories,
            'noeffect' => !excircs_api::would_have_effect($this->assign, $this->submission),
        ]);
    }

    /**
     * Apply the submitted form.
     *
     * @param \stdClass $data The form data.
     * @param int $userid The acting staff member.
     * @return array<int, array{0: string, 1: string}> Notifications to show: message and notification type.
     */
    public function process(\stdClass $data, int $userid): array {
        try {
            if ($this->action === self::ACTION_REVOKE) {
                excircs_api::revoke($this->assign, $this->record->id, $userid);
                return [[get_string('revoke_success', 'report_strathpenalty', $this->get_subject_name()),
                    notification::NOTIFY_SUCCESS]];
            }
            $categoryid = (int) ($data->categoryid ?? 0);
            $haseffect = excircs_api::would_have_effect($this->assign, $this->submission);
            excircs_api::grant($this->assign, $this->submission, $userid, $categoryid > 0 ? $categoryid : null);
            $notifications = [[get_string('grant_success', 'report_strathpenalty', $this->get_subject_name()),
                notification::NOTIFY_SUCCESS]];
            if (!$haseffect) {
                $notifications[] = [get_string('noeffect', 'report_strathpenalty'), notification::NOTIFY_WARNING];
            }
            return $notifications;
        } catch (excircs_exception $exception) {
            return [[$exception->getMessage(), notification::NOTIFY_ERROR]];
        }
    }
}
