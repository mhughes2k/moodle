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

namespace local_strathpenalty\local\scheme;

/**
 * Effective due date rules (DESIGN 4.4). Owned by wp1.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class due_date_resolver {
    /**
     * Individual due date rule for one user: override, else the user's instance due date, then any later extension.
     *
     * @param \assign $assign The assignment.
     * @param int $userid The user.
     * @return int The due date, 0 when there is none.
     */
    public static function for_user(\assign $assign, int $userid): int {
        $override = $assign->override_exists($userid);
        $duedate = (int) ($override->duedate ?? $assign->get_instance($userid)->duedate);
        $flags = $assign->get_user_flags($userid, false);
        if ($flags && !empty($flags->extensionduedate) && (int) $flags->extensionduedate > $duedate) {
            $duedate = (int) $flags->extensionduedate;
        }
        return $duedate;
    }

    /**
     * Effective due date for a submission row (individual when userid > 0, team when userid == 0).
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $submission The assign_submission row.
     * @return effective_due_date
     */
    public static function for_submission(\assign $assign, \stdClass $submission): effective_due_date {
        global $DB;
        if ((int) $submission->userid > 0) {
            return new effective_due_date(self::for_user($assign, (int) $submission->userid));
        }
        $groupid = (int) ($submission->groupid ?? 0);
        if ($groupid === 0) {
            // Default group: the instance row, never a per-user value (decision I-16).
            return new effective_due_date((int) $assign->get_default_instance()->duedate, true, true, 0);
        }
        $memberids = self::team_member_ids($assign, $groupid);
        if (empty($memberids)) {
            $overrideduedate = $DB->get_field(
                'assign_overrides',
                'duedate',
                ['assignid' => $assign->get_default_instance()->id, 'groupid' => $groupid]
            );
            // Base due date raised to a later group override; a NULL override due date changes nothing (amendment A2).
            $duedate = (int) $assign->get_default_instance()->duedate;
            if ($overrideduedate !== false && $overrideduedate !== null && (int) $overrideduedate > $duedate) {
                $duedate = (int) $overrideduedate;
            }
            return new effective_due_date($duedate, true, true, $groupid);
        }
        $duedates = [];
        foreach ($memberids as $memberid) {
            $memberduedate = self::for_user($assign, $memberid);
            if ($memberduedate <= 0) {
                return new effective_due_date(0, false, true, $groupid);
            }
            $duedates[] = $memberduedate;
        }
        return new effective_due_date(max($duedates), count(array_unique($duedates)) === 1, true, $groupid);
    }

    /**
     * Team members used by the team rule, sorted ascending. Group 0 is the default group.
     *
     * @param \assign $assign The assignment.
     * @param int $groupid The group id, or 0 for users without a submission group.
     * @return int[] User ids.
     */
    public static function team_member_ids(\assign $assign, int $groupid): array {
        $users = get_enrolled_users($assign->get_context(), 'mod/assign:submit', $groupid, 'u.id', null, 0, 0, true);
        $memberids = [];
        foreach ($users as $user) {
            $userid = (int) $user->id;
            $group = $assign->get_submission_group($userid);
            if ($groupid > 0) {
                if ($group && (int) $group->id === $groupid) {
                    $memberids[] = $userid;
                }
            } else if ($group === false) {
                $memberids[] = $userid;
            }
        }
        sort($memberids, SORT_NUMERIC);
        return $memberids;
    }
}
