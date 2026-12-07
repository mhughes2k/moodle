<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace assignfeedback_offline\event;

/**
 * The offline grading worksheet has been downloaded.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - int groupid: The id of the group the worksheet was limited to, or 0 for all participants.
 * }
 *
 * @package    assignfeedback_offline
 * @since      Moodle 6.0
 * @copyright  2026 Michael Hughes
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grading_worksheet_downloaded extends \core\event\base {
    /**
     * Create the event for an assignment.
     *
     * @param \assign $assign The assignment the worksheet was downloaded from
     * @param int $groupid The group the worksheet was limited to, or 0 for all participants
     * @return self
     */
    public static function create_from_assign(\assign $assign, int $groupid): self {
        return self::create([
            'context' => $assign->get_context(),
            'objectid' => $assign->get_instance()->id,
            'other' => [
                'groupid' => $groupid,
            ],
        ]);
    }

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'assign';
    }

    #[\Override]
    public static function get_name() {
        return get_string('eventgradingworksheetdownloaded', 'assignfeedback_offline');
    }

    #[\Override]
    public function get_description() {
        $description = "The user with id '$this->userid' downloaded the offline grading worksheet for the assignment " .
            "with course module id '$this->contextinstanceid'";
        if (!empty($this->other['groupid'])) {
            $description .= " for the group with id '{$this->other['groupid']}'";
        }
        return $description . '.';
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/assign/view.php', ['id' => $this->contextinstanceid, 'action' => 'grading']);
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();

        if (!isset($this->other['groupid'])) {
            throw new \coding_exception('The \'groupid\' value must be set in other.');
        }
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'assign', 'restore' => 'assign'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return [
            'groupid' => ['db' => 'groups', 'restore' => 'group'],
        ];
    }
}
