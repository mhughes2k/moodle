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

use local_strathpenalty\local\category\category_api;
use local_strathpenalty\local\excircs\excircs_api;
use local_strathpenalty\local\excircs\excircs_record;
use local_strathpenalty\local\identity\anonymity;
use local_strathpenalty\local\penalty\applied_penalty;
use local_strathpenalty\local\penalty\penalty_engine;
use local_strathpenalty\local\penalty\prospective_status;
use local_strathpenalty\local\penalty\status_text;
use local_strathpenalty\local\scheme\due_date_resolver;
use local_strathpenalty\local\scheme\effective_due_date;

/**
 * Per-render computed values for submission rows of the late submission reports.
 *
 * One instance belongs to one report render: assignment objects, statuses and names are cached for that render only
 * (never across requests). Lateness depends on overrides, extensions, team members and the calendar, so these values are
 * computed in PHP rather than SQL (decision I-9).
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class submission_rows {
    /** @var \assign[] Assignment objects by assignment id. */
    private array $assigns = [];

    /** @var array<int, ?\stdClass> Loaded row details by submission id (null when unavailable). */
    private array $details = [];

    /** @var array<int, ?string> User full names by user id (null when unknown). */
    private array $usernames = [];

    /** @var array<int, ?string> Category display names by category id (null when missing). */
    private array $categorynames = [];

    /**
     * The assignment object for an assignment id (cached for this render).
     *
     * @param int $assignid The assignment id.
     * @return \assign
     */
    public function get_assign(int $assignid): \assign {
        if (!array_key_exists($assignid, $this->assigns)) {
            $this->assigns[$assignid] = penalty_engine::get_assign($assignid);
        }
        return $this->assigns[$assignid];
    }

    /**
     * Load the details of a submission row: the row, its assignment, effective due date and prospective status.
     *
     * @param int $submissionid The assign_submission id.
     * @return \stdClass|null Object with submission, assign, duedate and status; null when it cannot be computed.
     */
    private function load(int $submissionid): ?\stdClass {
        global $DB;
        if (array_key_exists($submissionid, $this->details)) {
            return $this->details[$submissionid];
        }
        $details = null;
        try {
            $submission = $DB->get_record('assign_submission', ['id' => $submissionid]);
            if ($submission) {
                $assign = $this->get_assign((int) $submission->assignment);
                $details = (object) [
                    'submission' => $submission,
                    'assign' => $assign,
                    'duedate' => due_date_resolver::for_submission($assign, $submission),
                    'status' => penalty_engine::prospective_status($assign, $submission),
                ];
            }
        } catch (\Throwable $exception) {
            debugging('Late submission report: could not compute submission ' . $submissionid . ': ' .
                $exception->getMessage(), DEBUG_DEVELOPER);
            $details = null;
        }
        $this->details[$submissionid] = $details;
        return $details;
    }

    /**
     * The assign_submission row.
     *
     * @param int $submissionid The assign_submission id.
     * @return \stdClass|null
     */
    public function get_submission(int $submissionid): ?\stdClass {
        return $this->load($submissionid)?->submission;
    }

    /**
     * The effective due date of a submission row.
     *
     * @param int $submissionid The assign_submission id.
     * @return effective_due_date|null
     */
    public function get_due_date(int $submissionid): ?effective_due_date {
        return $this->load($submissionid)?->duedate;
    }

    /**
     * The prospective (live) status of a submission row.
     *
     * @param int $submissionid The assign_submission id.
     * @return prospective_status|null
     */
    public function get_status(int $submissionid): ?prospective_status {
        return $this->load($submissionid)?->status;
    }

    /**
     * The active exceptional circumstances record of a submission row, if any (ticket 04 decision 3).
     *
     * @param int $submissionid The assign_submission id.
     * @return excircs_record|null
     */
    public function get_active_excircs(int $submissionid): ?excircs_record {
        $details = $this->load($submissionid);
        if ($details === null) {
            return null;
        }
        return excircs_api::get_active_for_submission($details->assign, $details->submission);
    }

    /**
     * Band text of a submission row (shared status wording, decision I-39).
     *
     * @param int $submissionid The assign_submission id.
     * @return string Plain text; empty when unavailable.
     */
    public function band_text(int $submissionid): string {
        $status = $this->get_status($submissionid);
        return $status === null ? '' : status_text::for_status($status);
    }

    /**
     * Marks deducted (D17) for the attempt's assign_grades rows.
     *
     * Individual rows give one entry for the submitter; team rows give one entry per team member, unless $userid
     * restricts the result to that member.
     *
     * @param int $submissionid The assign_submission id.
     * @param int|null $userid Only this user (cross-course view), or null for everyone the row covers.
     * @return array<int, ?float> Deducted marks by user id (null when no penalty was applied).
     */
    public function get_deductions(int $submissionid, ?int $userid = null): array {
        global $DB;
        $details = $this->load($submissionid);
        if ($details === null) {
            return [];
        }
        $submission = $details->submission;
        if ((int) $submission->userid > 0) {
            $userids = [(int) $submission->userid];
        } else {
            $userids = due_date_resolver::team_member_ids($details->assign, (int) $submission->groupid);
        }
        if ($userid !== null) {
            $userids = in_array($userid, $userids, true) ? [$userid] : [];
        }
        $deductions = [];
        foreach ($userids as $memberid) {
            $grades = $DB->get_records('assign_grades', [
                'assignment' => (int) $submission->assignment,
                'userid' => $memberid,
                'attemptnumber' => (int) $submission->attemptnumber,
            ], 'id DESC', '*', 0, 1);
            $grade = reset($grades);
            if (!$grade) {
                continue;
            }
            $deductions[$memberid] = applied_penalty::deducted_for_grade($details->assign, $grade, false);
        }
        return $deductions;
    }

    /**
     * Format a mark with the assignment's grade item decimals.
     *
     * @param int $assignid The assignment id.
     * @param float $value The mark.
     * @return string
     */
    public function format_mark(int $assignid, float $value): string {
        $decimals = 2;
        try {
            $gradeitem = $this->get_assign($assignid)->get_grade_item();
            if ($gradeitem) {
                $decimals = (int) $gradeitem->get_decimals();
            }
        } catch (\Throwable $exception) {
            $decimals = 2;
        }
        return format_float($value, $decimals);
    }

    /**
     * Exceptional circumstances history of a submission row for display (T13, D9).
     *
     * Each record gives one entry: state (active, revoked or lapsed) and its lines of plain text.
     *
     * @param int $submissionid The assign_submission id.
     * @return array<int, array{state: string, lines: string[]}>
     */
    public function get_history(int $submissionid): array {
        $details = $this->load($submissionid);
        $currentduedate = $details === null ? 0 : $details->duedate->duedate;
        $entries = [];
        foreach (excircs_api::history($submissionid) as $record) {
            $state = $record->get_state($currentduedate);
            $lines = [];
            if ($record->source === excircs_record::SOURCE_GRANT) {
                $lines[] = get_string('history_granted', 'report_strathpenalty', (object) [
                    'who' => $this->staff_name($record->grantedby),
                    'when' => $this->format_date($record->timegranted ?? $record->timecreated),
                ]);
            } else if ($record->claimedby > 0) {
                $lines[] = get_string('history_claimed', 'report_strathpenalty', (object) [
                    'who' => $this->student_name((int) $record->assignid, (int) $record->claimedby)
                        ?? get_string('staff_unknown', 'local_strathpenalty'),
                    'when' => $this->format_date($record->timecreated),
                ]);
            }
            if ($record->categoryid !== null) {
                $categoryname = $this->category_name($record->categoryid);
                if ($categoryname !== null) {
                    $lines[] = get_string('history_category', 'report_strathpenalty', $categoryname);
                }
            }
            if ($state === excircs_record::STATE_REVOKED) {
                $lines[] = get_string('history_revoked', 'report_strathpenalty', (object) [
                    'who' => $this->staff_name((int) $record->revokedby),
                    'when' => $this->format_date((int) $record->timerevoked),
                ]);
            } else if ($state === excircs_record::STATE_LAPSED) {
                $lines[] = get_string('history_lapsed', 'report_strathpenalty', (object) [
                    'old' => $this->format_date($record->duedate),
                    'current' => $this->format_date($currentduedate),
                ]);
            }
            $entries[] = ['state' => $state, 'lines' => $lines];
        }
        return $entries;
    }

    /**
     * A date for display, or "No due date" for 0.
     *
     * @param int $timestamp The timestamp.
     * @return string
     */
    public function format_date(int $timestamp): string {
        if ($timestamp <= 0) {
            return get_string('duedate_none', 'report_strathpenalty');
        }
        return userdate($timestamp, get_string('strftimedatetime', 'langconfig'));
    }

    /**
     * Full name of a user, or null when the user does not exist.
     *
     * @param int $userid The user id.
     * @return string|null
     */
    public function user_name(int $userid): ?string {
        if ($userid <= 0) {
            return null;
        }
        if (!array_key_exists($userid, $this->usernames)) {
            $user = \core_user::get_user($userid);
            $this->usernames[$userid] = $user ? fullname($user) : null;
        }
        return $this->usernames[$userid];
    }

    /**
     * A student's name for this viewer: the participant number while the assignment hides identities (ticket 29),
     * otherwise the full name; null when the user does not exist.
     *
     * @param int $assignid The assignment id.
     * @param int $userid The student.
     * @return string|null
     */
    public function student_name(int $assignid, int $userid): ?string {
        if ($userid <= 0) {
            return null;
        }
        if (anonymity::hides_identity_for_assign($assignid)) {
            return anonymity::anonymous_label($this->get_assign($assignid)->get_course_module(), $userid);
        }
        return $this->user_name($userid);
    }

    /**
     * Name of a staff member for history lines: "staff" when unknown, e.g. after purge.
     *
     * @param int $userid The user id (0 after purge).
     * @return string
     */
    private function staff_name(int $userid): string {
        return $this->user_name($userid) ?? get_string('staff_unknown', 'local_strathpenalty');
    }

    /**
     * Display name of a category, or null when it no longer exists.
     *
     * @param int $categoryid The category id.
     * @return string|null
     */
    private function category_name(int $categoryid): ?string {
        if (!array_key_exists($categoryid, $this->categorynames)) {
            $category = category_api::get($categoryid);
            $this->categorynames[$categoryid] = $category?->get_display_name();
        }
        return $this->categorynames[$categoryid];
    }

    /**
     * Link target for a user's name in the reports (D3, ticket 09 decision 8).
     *
     * Holders of viewalllatesubmissionreports (system) go to the cross-course view; others to the course profile.
     *
     * @param int $userid The user id.
     * @param int $courseid The course id.
     * @return \moodle_url
     */
    public static function user_url(int $userid, int $courseid): \moodle_url {
        if (has_capability('local/strathpenalty:viewalllatesubmissionreports', \context_system::instance())) {
            return new \moodle_url('/report/strathpenalty/user.php', ['userid' => $userid]);
        }
        return new \moodle_url('/user/view.php', ['id' => $userid, 'course' => $courseid]);
    }
}
