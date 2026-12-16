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
 * Marks deducted that core actually applied to a grade (ticket 08 decisions 2-3, D17; DESIGN 4.15).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class applied_penalty {
    /**
     * Marks deducted for an assign_grades row, or null when none applies or it must not be shown.
     *
     * Latest attempt: the gradebook deductedmark, unless the gradebook grade is overridden (D16) or, when
     * $respecthidden, hidden. Older attempts: assign::calculate_penalised_grade() when the row has a penalty.
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $grade The assign_grades row (only id is read; the row is re-fetched).
     * @param bool $respecthidden True for viewers who must not see hidden grades (students).
     * @return float|null
     */
    public static function deducted_for_grade(\assign $assign, \stdClass $grade, bool $respecthidden): ?float {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');

        $graderow = $DB->get_record('assign_grades', ['id' => $grade->id]);
        if (!$graderow) {
            return null;
        }
        $sql = 'SELECT MAX(attemptnumber)
                  FROM {assign_grades}
                 WHERE assignment = :assignment
                   AND userid = :userid';
        $latest = (int) $DB->get_field_sql($sql, ['assignment' => $graderow->assignment, 'userid' => $graderow->userid]);

        if ((int) $graderow->attemptnumber === $latest) {
            $gradeitem = \grade_item::fetch([
                'courseid' => $assign->get_course()->id,
                'itemtype' => 'mod',
                'itemmodule' => 'assign',
                'iteminstance' => $graderow->assignment,
                'itemnumber' => 0,
            ]);
            if (!$gradeitem) {
                return null;
            }
            $gradegrade = $gradeitem->get_grade((int) $graderow->userid, false);
            if (!$gradegrade || empty($gradegrade->id) || $gradegrade->is_overridden()) {
                return null;
            }
            if ($respecthidden && ($gradegrade->is_hidden() || $gradeitem->is_hidden())) {
                return null;
            }
            $deducted = (float) $gradegrade->deductedmark;
            return $deducted > 0 ? $deducted : null;
        }

        if ((float) $graderow->penalty <= 0) {
            return null;
        }
        [, $deducted] = $assign->calculate_penalised_grade($graderow);
        $deducted = (float) $deducted;
        return $deducted > 0 ? $deducted : null;
    }
}
