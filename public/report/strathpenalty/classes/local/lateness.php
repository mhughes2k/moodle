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

use local_strathpenalty\local\penalty\penalty_engine;
use local_strathpenalty\local\penalty\prospective_status;

/**
 * Late submission counts for the course view (D3, decision I-9).
 *
 * A late attempt is a submitted attempt (individual, or the user's team submission) whose prospective status has a
 * penalty percentage above 0, on an assignment of the course with penalties enabled.
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lateness {
    /**
     * Number of late submitted attempts of a user in one course only.
     *
     * @param int $userid The user id.
     * @param int $courseid The course id.
     * @param int[] $excludeassignids Assignments to leave out (blind-marked ones the viewer may not de-anonymise).
     * @return int
     */
    public static function late_attempts_in_course(int $userid, int $courseid, array $excludeassignids = []): int {
        return array_sum(self::late_assignments_in_course($userid, $courseid, $excludeassignids));
    }

    /**
     * Late submitted attempts of a user in one course, by assignment.
     *
     * @param int $userid The user id.
     * @param int $courseid The course id.
     * @param int[] $excludeassignids Assignments to leave out (blind-marked ones the viewer may not de-anonymise).
     * @return array<int, int> Count of late attempts by assignment id (only assignments with at least one).
     */
    public static function late_assignments_in_course(int $userid, int $courseid, array $excludeassignids = []): array {
        global $DB;
        $params = [
            'courseid' => $courseid,
            'status' => 'submitted',
            'userid' => $userid,
            'memberid' => $userid,
        ];
        // Team rows are narrowed to the user's groups (or the default group 0) here and checked exactly below.
        $sql = "SELECT s.*
                  FROM {assign_submission} s
                  JOIN {assign} a ON a.id = s.assignment
                 WHERE a.course = :courseid
                   AND a.gradepenalty = 1
                   AND s.status = :status
                   AND (s.userid = :userid
                        OR (s.userid = 0 AND a.teamsubmission = 1
                            AND (s.groupid = 0
                                 OR s.groupid IN (SELECT gm.groupid FROM {groups_members} gm WHERE gm.userid = :memberid))))
              ORDER BY s.assignment, s.id";
        $submissions = $DB->get_records_sql($sql, $params);

        $assigns = [];
        $counts = [];
        $excluded = array_flip(array_map('intval', $excludeassignids));
        foreach ($submissions as $submission) {
            $assignid = (int) $submission->assignment;
            if (isset($excluded[$assignid])) {
                continue;
            }
            try {
                if (!array_key_exists($assignid, $assigns)) {
                    $assigns[$assignid] = penalty_engine::is_enabled_for_assignment($assignid)
                        ? penalty_engine::get_assign($assignid) : null;
                }
                $assign = $assigns[$assignid];
                if ($assign === null) {
                    continue;
                }
                if ((int) $submission->userid === 0) {
                    $group = $assign->get_submission_group($userid);
                    $groupid = $group ? (int) $group->id : 0;
                    if ($groupid !== (int) $submission->groupid) {
                        continue;
                    }
                }
                $status = penalty_engine::prospective_status($assign, $submission);
            } catch (\Throwable $exception) {
                debugging('Late submission report: could not compute submission ' . $submission->id . ': ' .
                    $exception->getMessage(), DEBUG_DEVELOPER);
                continue;
            }
            if ($status->state === prospective_status::STATE_SUBMITTED && $status->percentage > 0) {
                $counts[$assignid] = ($counts[$assignid] ?? 0) + 1;
            }
        }
        return $counts;
    }
}
