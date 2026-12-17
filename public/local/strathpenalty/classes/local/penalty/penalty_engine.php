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
use local_strathpenalty\local\excircs\excircs_api;
use local_strathpenalty\local\scheme\due_date_resolver;
use local_strathpenalty\local\scheme\scheme;

/**
 * Late penalty engine (DESIGN 4.6). Owned by wp1; is_enabled_for_assignment() and get_assign() are foundation-implemented.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class penalty_engine {
    /**
     * Whether late penalties apply to an assignment: penalties on for assign, this plugin enabled, and the
     * assignment's Grade penalty setting on (decision I-26).
     *
     * Foundation-implemented: the owning WP must not change this body.
     *
     * Core's helper constructs an assign object without loading mod/assign/locallib.php, so it is loaded here
     * (found by the course report Behat scenario, ticket 24).
     *
     * @param int $assignid The assignment id.
     * @return bool
     */
    public static function is_enabled_for_assignment(int $assignid): bool {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        return \core_grades\penalty_manager::is_penalty_enabled_for_module('assign')
            && \core\plugininfo\gradepenalty::is_plugin_enabled('strathpenalty')
            && \mod_assign\penalty\helper::is_penalty_enabled($assignid);
    }

    /**
     * A fresh assign object for an assignment id (never cached across calls, decision I-36).
     *
     * Foundation-implemented: the owning WP must not change this body.
     *
     * @param int $assignid The assignment id.
     * @return \assign
     */
    public static function get_assign(int $assignid): \assign {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        [$course, $cm] = get_course_and_cm_from_instance($assignid, 'assign');
        return new \assign(\context_module::instance($cm->id), $cm, $course);
    }

    /**
     * The whole calculation for core's penalty container. May throw; the calculator catches. Never writes.
     *
     * @param \core_grades\penalty_container $container The container from core.
     * @return penalty_result
     */
    public static function calculate(\core_grades\penalty_container $container): penalty_result {
        $gradeitem = $container->get_grade_item();
        if ($gradeitem->itemtype !== 'mod' || $gradeitem->itemmodule !== 'assign' || (int) $gradeitem->itemnumber !== 0) {
            return new penalty_result(penalty_result::OUTCOME_NOT_APPLICABLE);
        }
        $assignid = (int) $gradeitem->iteminstance;
        $userid = $container->get_userid();
        if (!self::is_enabled_for_assignment($assignid)) {
            return new penalty_result(penalty_result::OUTCOME_NOT_APPLICABLE, $assignid, $userid);
        }

        $assign = self::get_assign($assignid);
        $attemptnumber = submission_lookup::graded_attempt($assignid, $userid);
        if ($attemptnumber === null) {
            return new penalty_result(penalty_result::OUTCOME_NO_ATTEMPT, $assignid, $userid);
        }
        $submission = submission_lookup::submission_for_attempt($assign, $userid, $attemptnumber);
        if ($submission === null) {
            return new penalty_result(penalty_result::OUTCOME_NO_SUBMISSION, $assignid, $userid, $attemptnumber);
        }
        if (!submission_lookup::is_submitted($submission)) {
            return new penalty_result(penalty_result::OUTCOME_NOT_SUBMITTED, $assignid, $userid, $attemptnumber, $submission);
        }

        // The container's due date is ignored (ticket 03 decision 5).
        $effectiveduedate = due_date_resolver::for_submission($assign, $submission);
        $calendar = working_day_calendar::for_context($assign->get_context());
        $thresholds = scheme::thresholds($effectiveduedate->duedate, $calendar);
        $excircs = null;
        if ($effectiveduedate->duedate > 0) {
            $excircs = excircs_api::get_active((int) $submission->id, $effectiveduedate->duedate);
        }
        $submitted = $container->get_submission_date();
        $percentage = scheme::band_percentage($submitted, $effectiveduedate->duedate, $excircs !== null, $thresholds);

        $priorpenalty = $container->get_penalty();
        $current = $container->get_grade_before_penalties() - $priorpenalty;
        $grademax = $container->get_max_grade();
        $gradepass = (float) $gradeitem->gradepass;
        $deduction = scheme::deduction($current, $grademax, $gradepass, $percentage);
        // No mark always shows an effective penalty of 100% (DESIGN amendment A1).
        $effective = $percentage === scheme::NO_MARK ? 100 : scheme::effective_percentage($current, $deduction, $grademax);

        return new penalty_result(
            outcome: penalty_result::OUTCOME_CALCULATED,
            assignid: $assignid,
            userid: $userid,
            attemptnumber: $attemptnumber,
            submission: $submission,
            duedate: $effectiveduedate,
            submissiontime: $submitted,
            bandpercentage: $percentage,
            excircs: $excircs,
            priorpenalty: $priorpenalty,
            gradebefore: $current,
            grademax: $grademax,
            gradepass: $gradepass,
            deduction: $deduction,
            effectivepercentage: $effective,
        );
    }

    /**
     * Live (pre-grading) status of a submission for display. Never writes.
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $submission The assign_submission row (may be a partial grading-table object).
     * @return prospective_status
     */
    public static function prospective_status(\assign $assign, \stdClass $submission): prospective_status {
        global $DB;
        if (!empty($submission->id) && (!isset($submission->status) || !property_exists($submission, 'groupid'))) {
            // Grading-table rows may be partial: re-read the submission row.
            $record = $DB->get_record('assign_submission', ['id' => $submission->id]);
            if ($record) {
                $submission = $record;
            }
        }

        $effectiveduedate = due_date_resolver::for_submission($assign, $submission);
        if ($effectiveduedate->is_disabled()) {
            return new prospective_status(prospective_status::STATE_DISABLED, $effectiveduedate, null);
        }

        $calendar = working_day_calendar::for_context($assign->get_context());
        $schedule = scheme::schedule($effectiveduedate->duedate, $calendar);
        $excircs = !empty($submission->id) ? excircs_api::get_active((int) $submission->id, $effectiveduedate->duedate) : null;
        if (!submission_lookup::is_submitted($submission)) {
            return new prospective_status(
                state: prospective_status::STATE_NOT_SUBMITTED,
                duedate: $effectiveduedate,
                schedule: $schedule,
                activeexcircs: $excircs,
            );
        }

        $submissiontime = (int) $submission->timemodified;
        $hasexcircs = $excircs !== null;
        return new prospective_status(
            state: prospective_status::STATE_SUBMITTED,
            duedate: $effectiveduedate,
            schedule: $schedule,
            submissiontime: $submissiontime,
            percentage: scheme::band_percentage($submissiontime, $effectiveduedate->duedate, $hasexcircs, $schedule->thresholds),
            bandindex: scheme::band_index($submissiontime, $effectiveduedate->duedate, $hasexcircs, $schedule->thresholds),
            ingracewindow: scheme::in_grace_window($submissiontime, $effectiveduedate->duedate),
            activeexcircs: $excircs,
        );
    }
}
