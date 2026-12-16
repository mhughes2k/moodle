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

namespace local_strathpenalty\local\snapshot;

/**
 * Snapshot storage (DESIGN 4.9). get() and get_for_users() are foundation-implemented.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class snapshot_api {
    /**
     * Insert or update the snapshot keyed (assignid, userid, attemptnumber). Check, then write.
     *
     * @param snapshot $snapshot The snapshot.
     * @return void
     */
    public static function upsert(snapshot $snapshot): void {
        global $DB;
        $record = $snapshot->to_record();
        unset($record->id);
        $existingid = $DB->get_field('local_strathpenalty_snapshot', 'id', [
            'assignid' => $snapshot->assignid,
            'userid' => $snapshot->userid,
            'attemptnumber' => $snapshot->attemptnumber,
        ]);
        if ($existingid) {
            $record->id = (int) $existingid;
            $DB->update_record('local_strathpenalty_snapshot', $record);
        } else {
            $DB->insert_record('local_strathpenalty_snapshot', $record);
        }
    }

    /**
     * The snapshot for one user and attempt.
     *
     * Foundation-implemented: the owning WP must not change this body.
     *
     * @param int $assignid Assignment id.
     * @param int $userid User id.
     * @param int $attemptnumber Attempt number.
     * @return snapshot|null
     */
    public static function get(int $assignid, int $userid, int $attemptnumber): ?snapshot {
        global $DB;
        $record = $DB->get_record(
            'local_strathpenalty_snapshot',
            ['assignid' => $assignid, 'userid' => $userid, 'attemptnumber' => $attemptnumber]
        );
        return $record ? snapshot::from_record($record) : null;
    }

    /**
     * Snapshots for several users and one attempt.
     *
     * Foundation-implemented: the owning WP must not change this body.
     *
     * @param int $assignid Assignment id.
     * @param int[] $userids User ids.
     * @param int $attemptnumber Attempt number.
     * @return snapshot[] Keyed by user id.
     */
    public static function get_for_users(int $assignid, array $userids, int $attemptnumber): array {
        global $DB;
        if (empty($userids)) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_map('intval', $userids), SQL_PARAMS_NAMED);
        $params['assignid'] = $assignid;
        $params['attemptnumber'] = $attemptnumber;
        $records = $DB->get_records_select(
            'local_strathpenalty_snapshot',
            "assignid = :assignid AND attemptnumber = :attemptnumber AND userid {$insql}",
            $params
        );
        $snapshots = [];
        foreach ($records as $record) {
            $snapshots[(int) $record->userid] = snapshot::from_record($record);
        }
        return $snapshots;
    }

    /**
     * Delete all snapshots of an assignment.
     *
     * @param int $assignid Assignment id.
     * @return void
     */
    public static function delete_for_assignment(int $assignid): void {
        global $DB;
        $DB->delete_records('local_strathpenalty_snapshot', ['assignid' => $assignid]);
    }
}
