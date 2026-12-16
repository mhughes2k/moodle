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

namespace local_strathpenalty\check;

use core\check\result;
use local_strathpenalty\local\calendar\alerts;

/**
 * Status check: the site-wide working-day calendar has closure days ahead (DESIGN 6.6, decision I-6).
 *
 * The check name comes from the string checkcalendar_coverage through core's default get_name().
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calendar_coverage extends \core\check\check {
    /**
     * Link to the working-day calendar page.
     *
     * @return \action_link|null
     */
    #[\Override]
    public function get_action_link(): ?\action_link {
        return new \action_link(
            new \moodle_url('/local/strathpenalty/calendar.php'),
            get_string('calendar_heading', 'local_strathpenalty'),
        );
    }

    /**
     * WARNING when the site-wide calendar has no closure in the coming alerts::STALE_DAYS days, else OK.
     *
     * @return result
     */
    #[\Override]
    public function get_result(): result {
        if (alerts::is_stale()) {
            return new result(result::WARNING, get_string('check_coverage_stale', 'local_strathpenalty', alerts::STALE_DAYS));
        }
        return new result(result::OK, get_string('check_coverage_ok', 'local_strathpenalty'));
    }
}
