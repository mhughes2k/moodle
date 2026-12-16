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
use local_strathpenalty\local\calendar\feed_config;

/**
 * Status check: the configured working-day calendar feeds are syncing (DESIGN 6.6).
 *
 * The check name comes from the string checkcalendar_feeds through core's default get_name().
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calendar_feeds extends \core\check\check {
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
     * ERROR when a configured feed's last attempt failed, NA without feeds, else OK.
     *
     * @return result
     */
    #[\Override]
    public function get_result(): result {
        global $DB;
        $feeds = feed_config::get_feeds();
        if (!$feeds) {
            return new result(result::NA, get_string('check_feeds_none', 'local_strathpenalty'));
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($feeds), SQL_PARAMS_NAMED);
        $states = $DB->get_records_select('local_strathpenalty_feed', "name {$insql}", $params, 'name ASC');
        $failing = [];
        foreach ($states as $state) {
            if ($state->lasterror !== null && $state->lasterror !== '' && (int) $state->lastattempt >= (int) $state->lastsuccess) {
                $failing[] = get_string('check_feeds_failing_item', 'local_strathpenalty', (object) [
                    'feed' => s($state->name),
                    'error' => s($state->lasterror),
                ]);
            }
        }
        if ($failing) {
            $details = \html_writer::alist($failing);
            return new result(result::ERROR, get_string('check_feeds_error', 'local_strathpenalty', count($failing)), $details);
        }
        return new result(result::OK, get_string('check_feeds_ok', 'local_strathpenalty', count($feeds)));
    }
}
