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
 * An offline grading worksheet has been imported.
 *
 * This records the bulk action. The individual changes it makes are still
 * logged by their own events, such as \mod_assign\event\submission_graded.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - int gradeupdates: The number of grades updated.
 *      - int markupdates: The number of marks updated.
 *      - int feedbackupdates: The number of feedback values updated.
 *      - bool ignoremodified: Whether records modified in Moodle since the worksheet was downloaded could be overwritten.
 * }
 *
 * @package    assignfeedback_offline
 * @since      Moodle 6.0
 * @copyright  2026 Michael Hughes
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grading_worksheet_imported extends \core\event\base {
    /**
     * Create the event for an assignment.
     *
     * @param \assign $assign The assignment the worksheet was imported into
     * @param int $gradeupdates The number of grades updated
     * @param int $markupdates The number of marks updated
     * @param int $feedbackupdates The number of feedback values updated
     * @param bool $ignoremodified Whether more recently modified records could be overwritten
     * @return self
     */
    public static function create_from_assign(
        \assign $assign,
        int $gradeupdates,
        int $markupdates,
        int $feedbackupdates,
        bool $ignoremodified,
    ): self {
        return self::create([
            'context' => $assign->get_context(),
            'objectid' => $assign->get_instance()->id,
            'other' => [
                'gradeupdates' => $gradeupdates,
                'markupdates' => $markupdates,
                'feedbackupdates' => $feedbackupdates,
                'ignoremodified' => $ignoremodified,
            ],
        ]);
    }

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'assign';
    }

    #[\Override]
    public static function get_name() {
        return get_string('eventgradingworksheetimported', 'assignfeedback_offline');
    }

    #[\Override]
    public function get_description() {
        $description = "The user with id '$this->userid' imported an offline grading worksheet into the assignment " .
            "with course module id '$this->contextinstanceid'. It updated {$this->other['gradeupdates']} grade(s), " .
            "{$this->other['markupdates']} mark(s) and {$this->other['feedbackupdates']} feedback value(s).";
        if (!empty($this->other['ignoremodified'])) {
            $description .= ' Records modified in Moodle after the worksheet was downloaded could be overwritten.';
        }
        return $description;
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/assign/view.php', ['id' => $this->contextinstanceid, 'action' => 'grading']);
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();

        foreach (['gradeupdates', 'markupdates', 'feedbackupdates', 'ignoremodified'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'assign', 'restore' => 'assign'];
    }

    #[\Override]
    public static function get_other_mapping() {
        // Nothing in other is a database id.
        return false;
    }
}
