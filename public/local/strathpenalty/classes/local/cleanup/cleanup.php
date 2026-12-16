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

namespace local_strathpenalty\local\cleanup;

use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\snapshot\snapshot_api;

/**
 * Delete cleanup for assignments, courses and contexts (DESIGN 4.11).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cleanup {
    /**
     * Delete the snapshots, exceptional circumstances records and failure alert throttle of an assignment. Idempotent.
     *
     * @param int $assignid Assignment id.
     * @return void
     */
    public static function delete_for_assignment(int $assignid): void {
        global $DB;
        snapshot_api::delete_for_assignment($assignid);
        $DB->delete_records('local_strathpenalty_excircs', ['assignid' => $assignid]);
        $DB->delete_records('local_strathpenalty_failalert', ['assignid' => $assignid]);
    }

    /**
     * Delete the data of every assignment in a course and the calendar rows of the course context.
     *
     * @param int $courseid Course id.
     * @return void
     */
    public static function delete_for_course(int $courseid): void {
        global $DB;
        $assignids = $DB->get_fieldset('assign', 'id', ['course' => $courseid]);
        foreach ($assignids as $assignid) {
            self::delete_for_assignment((int) $assignid);
        }
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if ($context) {
            self::delete_calendar_rows_for_context((int) $context->id);
        }
    }

    /**
     * Delete the calendar rows of a context and reset the calendar cache.
     *
     * @param int $contextid Context id.
     * @return void
     */
    public static function delete_calendar_rows_for_context(int $contextid): void {
        global $DB;
        $DB->delete_records('local_strathpenalty_calendar', ['contextid' => $contextid]);
        working_day_calendar::reset_cache();
    }
}
