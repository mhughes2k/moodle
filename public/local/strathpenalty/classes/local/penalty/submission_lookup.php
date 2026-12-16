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

/**
 * Graded-attempt and submission lookups (DESIGN 4.5). Foundation-implemented.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class submission_lookup {
    /**
     * Highest attempt number with a grade >= 0 for a user.
     *
     * @param int $assignid The assignment id.
     * @param int $userid The user id.
     * @return int|null Null when the user has no grade.
     */
    public static function graded_attempt(int $assignid, int $userid): ?int {
        global $DB;
        $sql = 'SELECT MAX(attemptnumber)
                  FROM {assign_grades}
                 WHERE assignment = :assignid
                   AND userid = :userid
                   AND grade >= 0';
        $attemptnumber = $DB->get_field_sql($sql, ['assignid' => $assignid, 'userid' => $userid]);
        if ($attemptnumber === false || $attemptnumber === null) {
            return null;
        }
        return (int) $attemptnumber;
    }

    /**
     * The submission row of an attempt (the group's row for team submissions).
     *
     * @param \assign $assign The assignment.
     * @param int $userid The user id.
     * @param int $attemptnumber The attempt number.
     * @return \stdClass|null Null when there is no row.
     */
    public static function submission_for_attempt(\assign $assign, int $userid, int $attemptnumber): ?\stdClass {
        if (!empty($assign->get_default_instance()->teamsubmission)) {
            $submission = $assign->get_group_submission($userid, 0, false, $attemptnumber);
        } else {
            $submission = $assign->get_user_submission($userid, false, $attemptnumber);
        }
        return $submission ?: null;
    }

    /**
     * Whether a submission row has status submitted.
     *
     * @param \stdClass $submission The assign_submission row.
     * @return bool
     */
    public static function is_submitted(\stdClass $submission): bool {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        return isset($submission->status) && $submission->status === ASSIGN_SUBMISSION_STATUS_SUBMITTED;
    }
}
