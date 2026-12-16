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

namespace local_strathpenalty\local\recalc;

use local_strathpenalty\local\penalty\penalty_engine;
use local_strathpenalty\local\penalty\penalty_result;
use local_strathpenalty\local\scheme\due_date_resolver;
use local_strathpenalty\local\snapshot\snapshot_api;
use local_strathpenalty\task\team_consistency;

/**
 * Targeted recalculation and team consistency (DESIGN 4.10).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class recalculation {
    /**
     * Push grades again for graded users of an assignment so core recalculates their penalty (ticket 05 decision 3).
     *
     * @param int $assignid Assignment id.
     * @param int[] $userids Users to consider; only users with a grade >= 0 are pushed.
     * @return void
     */
    public static function top_up(int $assignid, array $userids): void {
        global $CFG, $DB;
        $userids = array_values(array_unique(array_filter(array_map('intval', $userids), fn(int $id): bool => $id > 0)));
        if ($assignid <= 0 || empty($userids)) {
            return;
        }
        if (!penalty_engine::is_enabled_for_assignment($assignid)) {
            return;
        }

        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['assignid'] = $assignid;
        $gradeduserids = $DB->get_fieldset_sql(
            "SELECT DISTINCT userid
               FROM {assign_grades}
              WHERE assignment = :assignid AND grade >= 0 AND userid {$insql}
           ORDER BY userid ASC",
            $params
        );
        if (empty($gradeduserids)) {
            return;
        }

        require_once($CFG->dirroot . '/mod/assign/lib.php');
        $assignrecord = $DB->get_record('assign', ['id' => $assignid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('assign', $assignid, $assignrecord->course, false, MUST_EXIST);
        $assignrecord->cmidnumber = $cm->idnumber;
        foreach ($gradeduserids as $userid) {
            // Never pass 0: assign_update_grades() would push the whole assignment.
            assign_update_grades($assignrecord, (int) $userid);
        }
    }

    /**
     * Users affected by a change to a submission row (the student, or every team member, including the default group).
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $submission The assign_submission row.
     * @return int[]
     */
    public static function affected_users_for_submission(\assign $assign, \stdClass $submission): array {
        if ((int) $submission->userid > 0) {
            return [(int) $submission->userid];
        }
        return self::normalise_ids(due_date_resolver::team_member_ids($assign, (int) $submission->groupid));
    }

    /**
     * Users affected by a change for one user (the user, or the user's whole team).
     *
     * @param \assign $assign The assignment.
     * @param int $userid The user.
     * @return int[]
     */
    public static function affected_users_for_user(\assign $assign, int $userid): array {
        if (empty($assign->get_default_instance()->teamsubmission)) {
            return [$userid];
        }
        $group = $assign->get_submission_group($userid);
        $groupid = $group ? (int) $group->id : 0;
        $userids = due_date_resolver::team_member_ids($assign, $groupid);
        $userids[] = $userid;
        return self::normalise_ids($userids);
    }

    /**
     * Queue a recalculation for teammates whose snapshot used a different due date (ticket 05 decision 4). Never throws.
     *
     * @param penalty_result $result A calculated result.
     * @return void
     */
    public static function check_team_consistency(penalty_result $result): void {
        try {
            if (!$result->is_calculated() || $result->duedate === null || !$result->duedate->team) {
                return;
            }
            $assign = penalty_engine::get_assign($result->assignid);
            if (empty($assign->get_default_instance()->teamsubmission)) {
                return;
            }
            $groupid = $result->submission !== null ? (int) $result->submission->groupid : $result->duedate->groupid;
            $teammateids = array_values(array_diff(
                self::normalise_ids(due_date_resolver::team_member_ids($assign, $groupid)),
                [$result->userid]
            ));
            if (empty($teammateids)) {
                return;
            }
            $snapshots = snapshot_api::get_for_users($result->assignid, $teammateids, $result->attemptnumber);
            $differing = [];
            foreach ($snapshots as $userid => $snapshot) {
                if ($snapshot->duedate !== $result->duedate->duedate) {
                    $differing[] = (int) $userid;
                }
            }
            if (!empty($differing)) {
                team_consistency::queue($result->assignid, $differing);
            }
        } catch (\Throwable $exception) {
            debugging('local_strathpenalty team consistency check failed: ' . $exception->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Unique positive integer ids, sorted ascending.
     *
     * @param array $ids Ids.
     * @return int[]
     */
    private static function normalise_ids(array $ids): array {
        $ids = array_unique(array_filter(array_map('intval', $ids), fn(int $id): bool => $id > 0));
        sort($ids);
        return array_values($ids);
    }
}
