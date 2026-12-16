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

namespace local_strathpenalty\event;

use local_strathpenalty\local\excircs\excircs_record;

/**
 * Event fired when a student claims exceptional circumstances for a late submission.
 *
 * @package    local_strathpenalty
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - int assignid: the assignment id.
 *      - int submissionid: the submission id (one attempt).
 *      - int groupid: the group id for team submissions, 0 for individual submissions.
 *      - int duedate: the effective due date the record applies to.
 *      - int|null categoryid: the category id, or null.
 * }
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exceptional_circumstance_claimed extends \core\event\base {
    /**
     * Create the event from an exceptional circumstances record.
     *
     * @param excircs_record $record The record that was written.
     * @param \context_module $context The assignment's module context.
     * @return self
     */
    public static function create_from_record(excircs_record $record, \context_module $context): self {
        global $DB;
        $attemptnumber = $DB->get_field('assign_submission', 'attemptnumber', ['id' => $record->submissionid]);
        $event = self::create([
            'context' => $context,
            'objectid' => $record->id,
            'userid' => $record->claimedby,
            // For a team claim the related user is the claimant (ticket 18 decision 4).
            'relateduserid' => $record->userid > 0 ? $record->userid : ($record->claimedby > 0 ? $record->claimedby : null),
            'other' => [
                'assignid' => $record->assignid,
                'submissionid' => $record->submissionid,
                'groupid' => $record->groupid,
                'duedate' => $record->duedate,
                'categoryid' => $record->categoryid,
                'attemptnumber' => $attemptnumber === false ? -1 : (int) $attemptnumber,
                'source' => $record->source,
            ],
        ]);
        return $event;
    }

    /**
     * Initialise the event data.
     *
     * @return void
     */
    #[\Override]
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'local_strathpenalty_excircs';
    }

    /**
     * Return the localised event name.
     *
     * @return string
     */
    #[\Override]
    public static function get_name(): string {
        return get_string('event_exceptional_circumstance_claimed', 'local_strathpenalty');
    }

    /**
     * Return a non-localised description of the event.
     *
     * @return string
     */
    #[\Override]
    public function get_description(): string {
        return "The user with id '$this->userid' claimed exceptional circumstances with id '$this->objectid' " .
            "for the submission with id '{$this->other['submissionid']}' on the assignment with course module id " .
            "'$this->contextinstanceid'.";
    }

    /**
     * Return the URL of the assignment.
     *
     * @return \moodle_url
     */
    #[\Override]
    public function get_url(): \moodle_url {
        return new \moodle_url('/mod/assign/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Validate the event data.
     *
     * @return void
     * @throws \coding_exception When required data is missing.
     */
    #[\Override]
    protected function validate_data(): void {
        parent::validate_data();
        if ($this->contextlevel != CONTEXT_MODULE) {
            throw new \coding_exception('Context level must be CONTEXT_MODULE.');
        }
        foreach (['assignid', 'submissionid', 'groupid', 'duedate', 'attemptnumber', 'source'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
        if (!array_key_exists('categoryid', $this->other)) {
            throw new \coding_exception("The 'categoryid' value must be set in other (null is allowed).");
        }
    }

    /**
     * Mapping of the object id for restore.
     *
     * @return array
     */
    #[\Override]
    public static function get_objectid_mapping(): array {
        return ['db' => 'local_strathpenalty_excircs', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * Mapping of the other data for restore.
     *
     * @return bool
     */
    #[\Override]
    public static function get_other_mapping(): bool {
        return false;
    }
}
