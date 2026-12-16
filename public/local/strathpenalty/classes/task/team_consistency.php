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

use core\task\manager;
use local_strathpenalty\local\recalc\recalculation;

/**
 * Adhoc task: recalculate teammates whose snapshot used a different due date (DESIGN 4.10).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class team_consistency extends \core\task\adhoc_task {
    /**
     * Queue the task (deduplicated) for some users of an assignment.
     *
     * @param int $assignid Assignment id.
     * @param int[] $userids User ids.
     * @return void
     */
    public static function queue(int $assignid, array $userids): void {
        $userids = array_values(array_unique(array_filter(array_map('intval', $userids))));
        if ($assignid <= 0 || empty($userids)) {
            return;
        }
        sort($userids);
        $task = new self();
        $task->set_component('local_strathpenalty');
        $task->set_custom_data(['assignid' => $assignid, 'userids' => $userids]);
        manager::queue_adhoc_task($task, true);
    }

    /**
     * Run the task: recalculation::top_up() for the queued users.
     *
     * @return void
     */
    #[\Override]
    public function execute(): void {
        $data = $this->get_custom_data();
        $assignid = (int) ($data->assignid ?? 0);
        $userids = array_map('intval', (array) ($data->userids ?? []));
        mtrace('Recalculating late penalties for ' . count($userids) . ' user(s) of assignment ' . $assignid . '.');
        recalculation::top_up($assignid, $userids);
    }
}
