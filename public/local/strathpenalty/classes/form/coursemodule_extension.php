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

use core\output\notification;
use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\scheme\scheme;
use local_strathpenalty\local\stepchange\late_restore;

/**
 * Assignment settings form additions and validation (DESIGN 8.3; T9, T10, late-restore notice).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class coursemodule_extension {
    /** @var string Name of the core Grade penalty element. */
    public const GRADEPENALTY = 'gradepenalty';

    /** @var string Name of the T9 policy note element. */
    public const NOTE = 'strathpenalty_note';

    /** @var string Name of the offline warning element. */
    public const OFFLINE_WARNING = 'strathpenalty_offlinewarning';

    /** @var string Name of the late-restore notice element. */
    public const LATE_RESTORE_NOTICE = 'strathpenalty_latesrestorenotice';

    /** @var string[] Submission plugins that do not count as online submissions. */
    public const IGNORED_SUBMISSION_PLUGINS = ['comments', 'strathpenalty'];

    /**
     * Add the late submission policy elements to the activity settings form.
     *
     * @param \moodleform_mod $formwrapper The activity settings form.
     * @param \MoodleQuickForm $mform The form's quickform object.
     * @return void
     */
    public static function standard_elements(\moodleform_mod $formwrapper, \MoodleQuickForm $mform): void {
        if (!self::applies($formwrapper) || !$mform->elementExists(self::GRADEPENALTY)) {
            return;
        }

        // Default Yes for new instances (ticket 06 decision 2).
        $current = $formwrapper->get_current();
        $isnew = empty($current->instance);
        if ($isnew) {
            $mform->setDefault(self::GRADEPENALTY, 1);
        }

        // T9 note and offline warning, directly after the Grade penalty element.
        $nextname = self::find_next_element_name($mform, self::GRADEPENALTY);
        self::insert_before($mform, $mform->createElement('static', self::NOTE, '', self::get_note_html()), $nextname);
        $mform->hideIf(self::NOTE, self::GRADEPENALTY, 'eq', 0);
        $mform->hideIf(self::NOTE, 'duedate[enabled]', 'notchecked');
        $mform->hideIf(self::NOTE, 'grade[modgrade_type]', 'neq', 'point');

        self::insert_before(
            $mform,
            $mform->createElement('static', self::OFFLINE_WARNING, '', self::notification_html('form_offlinewarning')),
            $nextname,
        );
        $mform->hideIf(self::OFFLINE_WARNING, self::GRADEPENALTY, 'eq', 0);
        foreach (self::get_submission_plugin_checkbox_names($mform) as $checkboxname) {
            $mform->hideIf(self::OFFLINE_WARNING, $checkboxname, 'checked');
        }

        // Late-restore notice (ticket 16 decision 7), before the Grade penalty element.
        if (!$isnew) {
            $assignrecord = self::get_assign_record((int) $formwrapper->get_instance());
            if ($assignrecord && late_restore::is_notice_due($assignrecord)) {
                $notice = $mform->createElement(
                    'static',
                    self::LATE_RESTORE_NOTICE,
                    '',
                    self::notification_html('latesrestorenotice'),
                );
                $mform->insertElementBefore($notice, self::GRADEPENALTY);
            }
        }
    }

    /**
     * Validate the late submission policy rules (T10; ticket 06 decision 3 as amended by decision I-7).
     *
     * Only applies when Grade penalty is Yes, a due date is set and the assignment uses point grading. The "due date
     * required" and "points required" checks are deliberately not enforced (decision I-7).
     *
     * @param \moodleform_mod $formwrapper The activity settings form.
     * @param array $data The submitted data.
     * @return array Errors keyed by element name.
     */
    public static function validation(\moodleform_mod $formwrapper, array $data): array {
        if (!self::applies($formwrapper)) {
            return [];
        }
        if (
            empty($data[self::GRADEPENALTY])
            || empty($data['duedate'])
            || !isset($data['grade'])
            || (float) $data['grade'] <= 0
        ) {
            return [];
        }

        $errors = [];

        // Pass mark above 0 required. A non-numeric value is left to core's own validation.
        $gradepass = unformat_float($data['gradepass'] ?? '', true);
        if ($gradepass !== false && ($gradepass === null || $gradepass <= 0)) {
            $errors['gradepass'] = get_string('form_error_passmark', 'local_strathpenalty');
        }

        // Cut-off on or after t7 (the end of the last late penalty band).
        if (!empty($data['cutoffdate'])) {
            $calendar = working_day_calendar::for_context($formwrapper->get_context());
            $thresholds = scheme::thresholds((int) $data['duedate'], $calendar);
            if ($thresholds && (int) $data['cutoffdate'] < $thresholds[scheme::THRESHOLD_COUNT - 1]) {
                $errors['cutoffdate'] = get_string(
                    'form_error_cutoff',
                    'local_strathpenalty',
                    userdate($thresholds[scheme::THRESHOLD_COUNT - 1]),
                );
            }
        }

        return $errors;
    }

    /**
     * Whether the form is the assignment settings form.
     *
     * @param \moodleform_mod $formwrapper The activity settings form.
     * @return bool
     */
    private static function applies(\moodleform_mod $formwrapper): bool {
        return $formwrapper instanceof \mod_assign_mod_form;
    }

    /**
     * The T9 note text, with the policy link when a policy URL is configured (decision I-29).
     *
     * @return string HTML.
     */
    private static function get_note_html(): string {
        $policyurl = trim((string) get_config('local_strathpenalty', 'policyurl'));
        if ($policyurl === '') {
            return get_string('form_settingsnote_nourl', 'local_strathpenalty');
        }
        $url = new \moodle_url($policyurl);
        return get_string('form_settingsnote', 'local_strathpenalty', (object) ['policyurl' => $url->out()]);
    }

    /**
     * A warning notification for a local_strathpenalty string.
     *
     * @param string $identifier The string key.
     * @return string HTML.
     */
    private static function notification_html(string $identifier): string {
        global $OUTPUT;
        return $OUTPUT->notification(
            get_string($identifier, 'local_strathpenalty'),
            notification::NOTIFY_WARNING,
            false,
        );
    }

    /**
     * The name of the first uniquely named element after an element, in form order.
     *
     * @param \MoodleQuickForm $mform The form.
     * @param string $name The element to look after.
     * @return string|null Null when there is no such element.
     */
    private static function find_next_element_name(\MoodleQuickForm $mform, string $name): ?string {
        $position = $mform->_elementIndex[$name];
        foreach ($mform->_elements as $index => $element) {
            if ($index <= $position) {
                continue;
            }
            $candidate = (string) $element->getName();
            if (
                $candidate !== ''
                && ($mform->_elementIndex[$candidate] ?? null) === $index
                && empty($mform->_duplicateIndex[$candidate])
            ) {
                return $candidate;
            }
        }
        return null;
    }

    /**
     * Insert an element before a named element, or append it when there is none.
     *
     * @param \MoodleQuickForm $mform The form.
     * @param \HTML_QuickForm_element $element The element to insert.
     * @param string|null $beforename The element to insert before, or null to append.
     * @return void
     */
    private static function insert_before(\MoodleQuickForm $mform, \HTML_QuickForm_element $element, ?string $beforename): void {
        if ($beforename === null) {
            $mform->addElement($element);
        } else {
            $mform->insertElementBefore($element, $beforename);
        }
    }

    /**
     * Names of the submission plugin "enabled" checkboxes that count as online submissions.
     *
     * Core puts these checkboxes in the 'submissionplugins' group, so top-level elements and that group's elements are
     * both searched.
     *
     * @param \MoodleQuickForm $mform The form.
     * @return string[]
     */
    private static function get_submission_plugin_checkbox_names(\MoodleQuickForm $mform): array {
        $candidates = $mform->_elements;
        if ($mform->elementExists('submissionplugins')) {
            $group = $mform->getElement('submissionplugins');
            if ($group instanceof \HTML_QuickForm_group) {
                $candidates = array_merge($candidates, $group->getElements());
            }
        }

        $ignored = array_map(
            fn(string $plugin): string => 'assignsubmission_' . $plugin . '_enabled',
            self::IGNORED_SUBMISSION_PLUGINS,
        );
        $names = [];
        foreach ($candidates as $element) {
            $elementname = (string) $element->getName();
            if (
                $element->getType() === 'checkbox'
                && preg_match('/^assignsubmission_[a-z0-9]+_enabled$/', $elementname)
                && !in_array($elementname, $ignored, true)
            ) {
                $names[$elementname] = $elementname;
            }
        }
        return array_values($names);
    }

    /**
     * The assign row fields needed by the late-restore rule.
     *
     * @param int $assignid The assignment id.
     * @return \stdClass|null
     */
    private static function get_assign_record(int $assignid): ?\stdClass {
        global $DB;
        if ($assignid <= 0) {
            return null;
        }
        $record = $DB->get_record('assign', ['id' => $assignid], 'id, gradepenalty, duedate');
        return $record ?: null;
    }
}
