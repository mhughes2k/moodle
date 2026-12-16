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

/**
 * Restore of late submission data attached to assignment submissions.
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_strathpenalty\local\category\category_api;

/**
 * Restores exceptional circumstances records and penalty snapshots (DESIGN 10; ticket 16, ticket 04 decision 2).
 *
 * Nothing is restored when the restore shifts dates: the records are keyed to the original due dates.
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_assignsubmission_strathpenalty_subplugin extends restore_subplugin {
    /** @var int Reference timestamp used to measure the restore's date offset. */
    private const OFFSET_PROBE = 1000000000;

    /**
     * Paths processed under each submission element.
     *
     * @return restore_path_element[]
     */
    protected function define_submission_subplugin_structure() {
        return [
            new restore_path_element($this->get_namefor('excircs'), $this->get_pathfor('/excircs')),
            new restore_path_element($this->get_namefor('snapshot'), $this->get_pathfor('/snapshot')),
        ];
    }

    /**
     * Restore one exceptional circumstances record.
     *
     * @param array|stdClass $data The backed-up record.
     * @return void
     */
    public function process_assignsubmission_strathpenalty_excircs($data) {
        global $DB;
        if ($this->dates_shifted()) {
            return;
        }
        $data = (object) $data;
        $oldid = (int) $data->id;

        // Map the backed-up submission id, as core's submission subplugins do: assign's restore records the
        // 'submission' mapping under another path element name, so get_new_parentid() cannot find it.
        $submissionid = $this->get_mappingid('submission', (int) $data->submissionid);
        if (!$submissionid) {
            return;
        }
        $userid = $this->map_required('user', (int) $data->userid);
        $groupid = $this->map_required('group', (int) $data->groupid);
        if ($userid === null || $groupid === null) {
            return;
        }

        $record = (object) [
            'assignid' => $this->get_new_parentid('assign'),
            'submissionid' => $submissionid,
            'userid' => $userid,
            'groupid' => $groupid,
            'duedate' => (int) $data->duedate,
            'categoryid' => $this->map_category($data),
            'source' => $data->source,
            'claimedby' => $this->map_staff((int) $data->claimedby),
            'grantedby' => $this->map_staff((int) $data->grantedby),
            'timegranted' => self::nullable_int($data->timegranted ?? null),
            'revokedby' => ($data->revokedby ?? null) === null ? null : $this->map_staff((int) $data->revokedby),
            'timerevoked' => self::nullable_int($data->timerevoked ?? null),
            'timepurged' => self::nullable_int($data->timepurged ?? null),
            'timecreated' => (int) $data->timecreated,
            'timemodified' => (int) $data->timemodified,
            'usermodified' => $this->map_staff((int) $data->usermodified),
        ];
        $newid = $DB->insert_record('local_strathpenalty_excircs', $record);
        $this->set_mapping('strathpenalty_excircs', $oldid, $newid);
    }

    /**
     * Restore one penalty snapshot (skipped when one already exists for the user and attempt).
     *
     * @param array|stdClass $data The backed-up record.
     * @return void
     */
    public function process_assignsubmission_strathpenalty_snapshot($data) {
        global $DB;
        if ($this->dates_shifted()) {
            return;
        }
        $data = (object) $data;

        $submissionid = $this->get_mappingid('submission', (int) $data->submissionid);
        $userid = $this->get_mappingid('user', (int) $data->userid);
        if (!$submissionid || !$userid) {
            return;
        }
        $assignid = $this->get_new_parentid('assign');
        $attemptnumber = (int) $data->attemptnumber;
        // Check, then write: restore runs in a transaction, never provoke a duplicate-key error.
        $existing = [
            'assignid' => $assignid,
            'userid' => $userid,
            'attemptnumber' => $attemptnumber,
        ];
        if ($DB->record_exists('local_strathpenalty_snapshot', $existing)) {
            return;
        }
        $excircsid = null;
        if (!empty($data->excircsid)) {
            $excircsid = $this->get_mappingid('strathpenalty_excircs', (int) $data->excircsid, null) ?: null;
        }

        $DB->insert_record('local_strathpenalty_snapshot', (object) [
            'assignid' => $assignid,
            'userid' => $userid,
            'attemptnumber' => $attemptnumber,
            'submissionid' => $submissionid,
            'duedate' => (int) $data->duedate,
            'accurate' => (int) $data->accurate,
            'submissiontime' => (int) $data->submissiontime,
            'bandpercentage' => (int) $data->bandpercentage,
            'excircsid' => $excircsid,
            'gradebefore' => $data->gradebefore,
            'priorpenalty' => $data->priorpenalty,
            'grademax' => $data->grademax,
            'gradepass' => $data->gradepass,
            'deductedmark' => $data->deductedmark,
            'effectivepercent' => (int) $data->effectivepercent,
            'timecalculated' => (int) $data->timecalculated,
        ]);
    }

    /**
     * Whether this restore shifts dates (then nothing is restored; ticket 04 decision 2, ticket 16 decision 1).
     *
     * @return bool
     */
    private function dates_shifted(): bool {
        $offset = $this->apply_date_offset(self::OFFSET_PROBE) - self::OFFSET_PROBE;
        return $offset !== 0;
    }

    /**
     * Map an id that must survive: 0 stays 0, a non-zero id without a mapping gives null (skip the row).
     *
     * @param string $itemname Mapping item name ('user' or 'group').
     * @param int $oldid The backed-up id.
     * @return int|null
     */
    private function map_required(string $itemname, int $oldid): ?int {
        if ($oldid === 0) {
            return 0;
        }
        $newid = $this->get_mappingid($itemname, $oldid);
        return $newid ? (int) $newid : null;
    }

    /**
     * Map a staff user id, falling back to 0.
     *
     * @param int $oldid The backed-up user id.
     * @return int
     */
    private function map_staff(int $oldid): int {
        if ($oldid === 0) {
            return 0;
        }
        return (int) $this->get_mappingid('user', $oldid, 0);
    }

    /**
     * The category for a restored record: the same id on the same site, else by name (hidden when new), else null.
     *
     * @param stdClass $data The backed-up record.
     * @return int|null
     */
    private function map_category(stdClass $data): ?int {
        $oldid = (int) ($data->categoryid ?? 0);
        if ($oldid > 0 && $this->task->is_samesite() && category_api::get($oldid) !== null) {
            return $oldid;
        }
        $name = trim((string) ($data->categoryname ?? ''));
        if ($oldid > 0 && $name !== '') {
            return category_api::find_or_create_hidden($name);
        }
        return null;
    }

    /**
     * An int or null.
     *
     * @param mixed $value The backed-up value.
     * @return int|null
     */
    private static function nullable_int(mixed $value): ?int {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
