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

use local_strathpenalty\local\scheme\scheme;

/**
 * Localised status text shared by S1/S4, T1/T4 and the report band column (DESIGN 4.15).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class status_text {
    /**
     * Localised status text for a prospective status.
     *
     * @param prospective_status $status The status.
     * @return string
     */
    public static function for_status(prospective_status $status): string {
        if ($status->state === prospective_status::STATE_DISABLED) {
            return get_string('status_disabled', 'local_strathpenalty');
        }
        if ($status->state === prospective_status::STATE_NOT_SUBMITTED) {
            return get_string('status_notsubmitted', 'local_strathpenalty');
        }
        if ($status->percentage === scheme::NO_MARK) {
            return get_string('status_nomark', 'local_strathpenalty');
        }
        if ($status->percentage > 0) {
            return get_string('status_band', 'local_strathpenalty', $status->percentage);
        }
        return get_string('status_nopenalty', 'local_strathpenalty');
    }
}
