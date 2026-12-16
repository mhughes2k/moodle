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
 * Late submission penalty feedback plugin: shows the marks deducted and how they were calculated.
 *
 * @package    assignfeedback_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use assignfeedback_strathpenalty\output\breakdown;
use assignfeedback_strathpenalty\output\feedback_summary;
use local_strathpenalty\local\penalty\applied_penalty;
use local_strathpenalty\local\penalty\penalty_engine;
use local_strathpenalty\local\snapshot\snapshot_api;

/**
 * Feedback plugin showing late penalties (DESIGN 8.2: F1-F3, T2, T7).
 *
 * The figure shown is always the one core actually applied (applied_penalty, ticket 08 decisions 2-3); this plugin
 * stores nothing and never changes a grade.
 *
 * @package    assignfeedback_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_feedback_strathpenalty extends assign_feedback_plugin {
    /** @var int Decimal places used when the assignment has no grade item. */
    private const DEFAULT_DECIMALS = 2;

    /**
     * Get the name of the feedback plugin.
     *
     * @return string
     */
    #[\Override]
    public function get_name() {
        return get_string('pluginname', 'assignfeedback_strathpenalty');
    }

    /**
     * Always enabled: whether anything is shown is decided by the assignment's late penalty setting.
     *
     * @return bool
     */
    #[\Override]
    public function is_enabled() {
        return true;
    }

    /**
     * Not configurable per assignment.
     *
     * @return bool
     */
    #[\Override]
    public function is_configurable() {
        return false;
    }

    /**
     * Show a summary only when late penalties apply to this assignment (decision I-23).
     *
     * @return bool
     */
    #[\Override]
    public function has_user_summary() {
        return $this->is_penalty_enabled();
    }

    /**
     * This plugin has no feedback of its own to modify.
     *
     * @param stdClass $grade The grade.
     * @param stdClass $data Form data.
     * @return bool
     */
    #[\Override]
    public function is_feedback_modified(stdClass $grade, stdClass $data) {
        return false;
    }

    /**
     * No quick grading.
     *
     * @return bool
     */
    #[\Override]
    public function supports_quickgrading() {
        return false;
    }

    /**
     * Nothing to save.
     *
     * @param stdClass $grade The grade.
     * @param stdClass $data Form data.
     * @return bool
     */
    #[\Override]
    public function save(stdClass $grade, stdClass $data) {
        return true;
    }

    /**
     * Nothing is sent to the gradebook as feedback text.
     *
     * @param stdClass $grade The grade.
     * @return string
     */
    #[\Override]
    public function text_for_gradebook(stdClass $grade) {
        return '';
    }

    /**
     * Nothing to delete: penalty data is owned by local_strathpenalty.
     *
     * @return bool
     */
    #[\Override]
    public function delete_instance() {
        return true;
    }

    /**
     * No configuration exposed to web services.
     *
     * @return array
     */
    #[\Override]
    public function get_config_for_external() {
        return [];
    }

    /**
     * Empty when there is no applied penalty the current user may see.
     *
     * @param stdClass $grade The grade (possibly a partial row; re-fetched by id).
     * @return bool
     */
    #[\Override]
    public function is_empty(stdClass $grade) {
        return $this->get_figure($grade) === null;
    }

    /**
     * F1/F3/T2: the marks deducted with a link to the calculation.
     *
     * @param stdClass $grade The grade (possibly a partial row; re-fetched by id).
     * @param bool $showviewlink Always set to false: this plugin prints its own link.
     * @return string
     */
    #[\Override]
    public function view_summary(stdClass $grade, &$showviewlink) {
        global $OUTPUT;

        $showviewlink = false;
        $figure = $this->get_figure($grade);
        if ($figure === null) {
            return '';
        }
        $url = new \moodle_url('/mod/assign/view.php', [
            'id' => $this->assignment->get_course_module()->id,
            'action' => 'viewpluginassignfeedback',
            'plugin' => 'strathpenalty',
            'gid' => $grade->id,
        ]);
        return $OUTPUT->render(new feedback_summary($figure, $this->get_decimals(), $url));
    }

    /**
     * F2: how the late penalty was calculated.
     *
     * @param stdClass $grade The grade.
     * @return string
     */
    #[\Override]
    public function view(stdClass $grade) {
        global $OUTPUT;

        if (!$this->is_penalty_enabled()) {
            return '';
        }
        $graderow = $this->load_grade($grade);
        $figure = $graderow ? $this->figure_for_row($graderow) : null;
        $snapshot = null;
        if ($figure !== null) {
            $snapshot = snapshot_api::get((int) $graderow->assignment, (int) $graderow->userid, (int) $graderow->attemptnumber);
        }
        return $OUTPUT->render(new breakdown($figure, $snapshot, $this->get_decimals()));
    }

    /**
     * T7: on assignments without online submissions, tell the grader to apply any late penalty manually.
     *
     * @param mixed $grade The grade (stdClass or null).
     * @param MoodleQuickForm $mform The grading form.
     * @param stdClass $data Form data.
     * @param int $userid The user being graded.
     * @return bool True when an element was added.
     */
    #[\Override]
    public function get_form_elements_for_user($grade, MoodleQuickForm $mform, stdClass $data, $userid) {
        if (!$this->is_penalty_enabled() || $this->assignment->is_any_submission_plugin_enabled()) {
            return false;
        }
        $mform->addElement(
            'static',
            'strathpenalty_offline',
            get_string('offlinenotice_label', 'assignfeedback_strathpenalty'),
            get_string('offlinenotice', 'assignfeedback_strathpenalty')
        );
        return true;
    }

    /**
     * Whether late penalties apply to this assignment (the common gate, DESIGN 8).
     *
     * @return bool
     */
    private function is_penalty_enabled(): bool {
        $instance = $this->assignment->get_instance();
        if (!$instance || empty($instance->id)) {
            return false;
        }
        return penalty_engine::is_enabled_for_assignment((int) $instance->id);
    }

    /**
     * Whether hidden gradebook grades must be respected for the current user (students).
     *
     * @return bool
     */
    private function respect_hidden(): bool {
        return !has_capability('mod/assign:grade', $this->assignment->get_context());
    }

    /**
     * The applied penalty figure for a grade, or null when penalties are off, none applies or it must not be shown.
     *
     * @param stdClass $grade The grade (only id is used; the row is re-fetched).
     * @return float|null
     */
    private function get_figure(stdClass $grade): ?float {
        if (!$this->is_penalty_enabled()) {
            return null;
        }
        $graderow = $this->load_grade($grade);
        return $graderow ? $this->figure_for_row($graderow) : null;
    }

    /**
     * Re-fetch an assign_grades row by id (the grading table passes partial rows) and check it belongs here.
     *
     * @param stdClass $grade The grade (only id is used).
     * @return stdClass|null The full row, or null when missing or from another assignment.
     */
    private function load_grade(stdClass $grade): ?stdClass {
        global $DB;

        if (empty($grade->id)) {
            return null;
        }
        $graderow = $DB->get_record('assign_grades', ['id' => $grade->id]);
        if (!$graderow || (int) $graderow->assignment !== (int) $this->assignment->get_instance()->id) {
            return null;
        }
        return $graderow;
    }

    /**
     * The applied penalty figure for a full assign_grades row (through applied_penalty, never re-implemented here).
     *
     * For viewers who must respect hidden grades (students), the latest attempt also shows nothing while marking
     * workflow has not released it.
     *
     * @param stdClass $graderow The assign_grades row.
     * @return float|null
     */
    private function figure_for_row(stdClass $graderow): ?float {
        global $DB;

        $respecthidden = $this->respect_hidden();
        $figure = applied_penalty::deducted_for_grade($this->assignment, $graderow, $respecthidden);
        if ($figure === null || !$respecthidden || empty($this->assignment->get_instance()->markingworkflow)) {
            return $figure;
        }
        $latest = (int) $DB->get_field_sql(
            'SELECT MAX(attemptnumber) FROM {assign_grades} WHERE assignment = :assignment AND userid = :userid',
            ['assignment' => $graderow->assignment, 'userid' => $graderow->userid]
        );
        if (
            (int) $graderow->attemptnumber === $latest
                && $this->assignment->get_grading_status((int) $graderow->userid) !== ASSIGN_MARKING_WORKFLOW_STATE_RELEASED
        ) {
            return null;
        }
        return $figure;
    }

    /**
     * Decimal places of the assignment's grade item.
     *
     * @return int
     */
    private function get_decimals(): int {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $instance = $this->assignment->get_instance();
        $gradeitem = \grade_item::fetch([
            'courseid' => $instance->course,
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $instance->id,
            'itemnumber' => 0,
        ]);
        if (!$gradeitem) {
            return self::DEFAULT_DECIMALS;
        }
        return (int) $gradeitem->get_decimals();
    }
}
