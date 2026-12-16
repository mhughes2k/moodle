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
 * Penalty calculation failed event.
 *
 * @package    gradepenalty_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace gradepenalty_strathpenalty\event;

/**
 * Event fired when the late penalty for a grade could not be calculated, so the grade was released without it.
 *
 * @package    gradepenalty_strathpenalty
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - int assignid: the assignment id (0 if unknown).
 *      - int attemptnumber: the graded attempt number (-1 if unknown).
 *      - string errorclass: the class of the exception.
 *      - string error: the exception message (at most 1000 characters).
 * }
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class penalty_calculation_failed extends \core\event\base {
    /** @var int Maximum length of the stored error message. */
    public const MAX_ERROR_LENGTH = 1000;

    /**
     * Create the event for a failed calculation.
     *
     * @param int $assignid The assignment id (0 if unknown).
     * @param int $userid The student whose grade was being penalised.
     * @param int $attemptnumber The graded attempt number (-1 if unknown).
     * @param \context $context The module context, or the system context when there is no course module.
     * @param \Throwable $exception The failure.
     * @return self
     */
    public static function create_for_failure(
        int $assignid,
        int $userid,
        int $attemptnumber,
        \context $context,
        \Throwable $exception,
    ): self {
        return self::create([
            'context' => $context,
            'userid' => 0,
            'relateduserid' => $userid > 0 ? $userid : null,
            'other' => [
                'assignid' => $assignid,
                'attemptnumber' => $attemptnumber,
                'errorclass' => get_class($exception),
                'error' => \core_text::substr($exception->getMessage(), 0, self::MAX_ERROR_LENGTH),
            ],
        ]);
    }

    /**
     * Initialise the event data.
     *
     * @return void
     */
    #[\Override]
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Return the localised event name.
     *
     * @return string
     */
    #[\Override]
    public static function get_name(): string {
        return get_string('event_penalty_calculation_failed', 'gradepenalty_strathpenalty');
    }

    /**
     * Return a non-localised description of the event.
     *
     * @return string
     */
    #[\Override]
    public function get_description(): string {
        return "The late penalty for the user with id '$this->relateduserid' on the assignment with id " .
            "'{$this->other['assignid']}' (attempt {$this->other['attemptnumber']}) could not be calculated, so the grade " .
            "was released without it: {$this->other['errorclass']}: {$this->other['error']}";
    }

    /**
     * Return the URL related to the event, if any.
     *
     * @return \moodle_url|null
     */
    #[\Override]
    public function get_url(): ?\moodle_url {
        if ($this->contextlevel == CONTEXT_MODULE) {
            return new \moodle_url('/mod/assign/view.php', ['id' => $this->contextinstanceid]);
        }
        return null;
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
        foreach (['assignid', 'attemptnumber', 'errorclass', 'error'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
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
