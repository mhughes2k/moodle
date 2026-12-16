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

namespace local_strathpenalty;

use local_strathpenalty\local\cleanup\cleanup;
use local_strathpenalty\local\penalty\penalty_engine;
use local_strathpenalty\local\recalc\recalculation;
use local_strathpenalty\local\scheme\due_date_resolver;

/**
 * Event observers (DESIGN 6.2).
 *
 * Every handler catches \Throwable and reports it through debugging(): an observer never breaks the caller. Observers
 * are internal, so they run inside the caller's transaction and see its writes.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * An extension was granted: recalculate the user (or the whole team).
     *
     * @param \mod_assign\event\extension_granted $event The event.
     * @return void
     */
    public static function extension_granted(\mod_assign\event\extension_granted $event): void {
        try {
            $assignid = (int) $event->objectid;
            $assign = penalty_engine::get_assign($assignid);
            recalculation::top_up($assignid, recalculation::affected_users_for_user($assign, (int) $event->relateduserid));
        } catch (\Throwable $exception) {
            self::report(__FUNCTION__, $exception);
        }
    }

    /**
     * A user joined a group: recalculate affected team assignments.
     *
     * @param \core\event\group_member_added $event The event.
     * @return void
     */
    public static function group_member_added(\core\event\group_member_added $event): void {
        try {
            self::group_membership_changed((int) $event->courseid, (int) $event->objectid, (int) $event->relateduserid);
        } catch (\Throwable $exception) {
            self::report(__FUNCTION__, $exception);
        }
    }

    /**
     * A user left a group: recalculate affected team assignments.
     *
     * @param \core\event\group_member_removed $event The event.
     * @return void
     */
    public static function group_member_removed(\core\event\group_member_removed $event): void {
        try {
            self::group_membership_changed((int) $event->courseid, (int) $event->objectid, (int) $event->relateduserid);
        } catch (\Throwable $exception) {
            self::report(__FUNCTION__, $exception);
        }
    }

    /**
     * Exceptional circumstances were claimed, granted or revoked: recalculate the affected users.
     *
     * @param \core\event\base $event The event.
     * @return void
     */
    public static function excircs_changed(\core\event\base $event): void {
        global $DB;
        try {
            $assignid = (int) ($event->other['assignid'] ?? 0);
            $submissionid = (int) ($event->other['submissionid'] ?? 0);
            $submission = $DB->get_record('assign_submission', ['id' => $submissionid]);
            if (!$submission || (int) $submission->assignment !== $assignid) {
                return;
            }
            $assign = penalty_engine::get_assign($assignid);
            recalculation::top_up($assignid, recalculation::affected_users_for_submission($assign, $submission));
        } catch (\Throwable $exception) {
            self::report(__FUNCTION__, $exception);
        }
    }

    /**
     * A course module was deleted: clean up assignment data (safety net, decision I-28).
     *
     * @param \core\event\course_module_deleted $event The event.
     * @return void
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        try {
            if (($event->other['modulename'] ?? '') === 'assign') {
                cleanup::delete_for_assignment((int) $event->other['instanceid']);
            }
        } catch (\Throwable $exception) {
            self::report(__FUNCTION__, $exception);
        }
    }

    /**
     * A course category was deleted: delete its calendar rows.
     *
     * @param \core\event\course_category_deleted $event The event.
     * @return void
     */
    public static function course_category_deleted(\core\event\course_category_deleted $event): void {
        try {
            cleanup::delete_calendar_rows_for_context((int) $event->contextid);
        } catch (\Throwable $exception) {
            self::report(__FUNCTION__, $exception);
        }
    }

    /**
     * Recalculate the team assignments of a course affected by a group membership change (decision I-27).
     *
     * Assignments considered: team submission, grade penalty on, a due date, a points grade, and either no team grouping
     * or a team grouping that contains the group. Users: the group's current team members plus the changed user.
     *
     * @param int $courseid Course id.
     * @param int $groupid Group id.
     * @param int $userid The user who joined or left.
     * @return void
     */
    private static function group_membership_changed(int $courseid, int $groupid, int $userid): void {
        global $DB;
        $assignments = $DB->get_records_select(
            'assign',
            'course = :courseid AND teamsubmission = 1 AND gradepenalty = 1 AND duedate > 0 AND grade > 0',
            ['courseid' => $courseid],
            'id ASC',
            'id, teamsubmissiongroupingid'
        );
        foreach ($assignments as $assignment) {
            try {
                $groupingid = (int) $assignment->teamsubmissiongroupingid;
                $ingrouping = $groupingid === 0
                    || $DB->record_exists('groupings_groups', ['groupingid' => $groupingid, 'groupid' => $groupid]);
                if (!$ingrouping) {
                    continue;
                }
                $assignid = (int) $assignment->id;
                $assign = penalty_engine::get_assign($assignid);
                $userids = due_date_resolver::team_member_ids($assign, $groupid);
                $userids[] = $userid;
                recalculation::top_up($assignid, $userids);
            } catch (\Throwable $exception) {
                self::report(__FUNCTION__, $exception);
            }
        }
    }

    /**
     * Report a failure without breaking the caller.
     *
     * @param string $handler The handler name.
     * @param \Throwable $exception The failure.
     * @return void
     */
    private static function report(string $handler, \Throwable $exception): void {
        debugging('local_strathpenalty observer ' . $handler . ' failed: ' . $exception->getMessage(), DEBUG_DEVELOPER);
    }
}
