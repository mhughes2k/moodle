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

/**
 * Event fired when exceptional circumstances records of a course are minimised by the purge script.
 *
 * @package    local_strathpenalty
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - int count: the number of records minimised.
 *      - string scope: a summary of the purge options.
 * }
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exceptional_circumstances_purged extends \core\event\base {
    /**
     * Create the event for one course of a purge run.
     *
     * @param \context_course $context The course context.
     * @param int $count The number of records minimised.
     * @param string $scope A summary of the purge options.
     * @return self
     */
    public static function create_for_course(\context_course $context, int $count, string $scope): self {
        return self::create([
            'context' => $context,
            'userid' => 0,
            'other' => [
                'count' => $count,
                'scope' => $scope,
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
        return get_string('event_exceptional_circumstances_purged', 'local_strathpenalty');
    }

    /**
     * Return a non-localised description of the event.
     *
     * @return string
     */
    #[\Override]
    public function get_description(): string {
        return "{$this->other['count']} exceptional circumstances records in the course with id '$this->courseid' were " .
            "minimised (scope: {$this->other['scope']}).";
    }

    /**
     * Return the URL related to the event, if any.
     *
     * @return \moodle_url|null
     */
    #[\Override]
    public function get_url(): ?\moodle_url {
        return new \moodle_url('/course/view.php', ['id' => $this->courseid]);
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
        foreach (['count', 'scope'] as $key) {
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
