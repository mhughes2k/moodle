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

namespace local_strathpenalty\task;

use local_strathpenalty\local\calendar\alerts;
use local_strathpenalty\local\calendar\manager_internal\feed_sync;

/**
 * Scheduled task: sync the working-day calendar feeds (DESIGN 6.6). Owned by wp3; get_name() is foundation-implemented.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_calendar_feeds extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * Foundation-implemented: the owning WP must not change this body.
     *
     * @return string
     */
    #[\Override]
    public function get_name(): string {
        return get_string('task_synccalendarfeeds', 'local_strathpenalty');
    }

    /**
     * Run the task.
     *
     * @return void
     */
    #[\Override]
    public function execute(): void {
        feed_sync::sync_all();
        if (alerts::check_staleness()) {
            mtrace('The site-wide working-day calendar has no closure days in the coming months: admins alerted.');
        }
    }
}
