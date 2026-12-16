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
 * Event fired when a working-day calendar feed cannot be updated.
 *
 * @package    local_strathpenalty
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - string feedname: the feed name.
 *      - string error: the error message (at most 1000 characters).
 * }
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calendar_feed_sync_failed extends \core\event\base {
    /**
     * Create the event for a failed feed sync.
     *
     * @param string $feedname The feed name.
     * @param string $error The error message.
     * @return self
     */
    public static function create_for_feed(string $feedname, string $error): self {
        return self::create([
            'context' => \context_system::instance(),
            'userid' => 0,
            'other' => [
                'feedname' => $feedname,
                'error' => \core_text::substr($error, 0, 1000),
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
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Return the localised event name.
     *
     * @return string
     */
    #[\Override]
    public static function get_name(): string {
        return get_string('event_calendar_feed_sync_failed', 'local_strathpenalty');
    }

    /**
     * Return a non-localised description of the event.
     *
     * @return string
     */
    #[\Override]
    public function get_description(): string {
        return "The working-day calendar feed '{$this->other['feedname']}' failed to update: {$this->other['error']}";
    }

    /**
     * Return the URL related to the event, if any.
     *
     * @return \moodle_url|null
     */
    #[\Override]
    public function get_url(): ?\moodle_url {
        return new \moodle_url('/local/strathpenalty/calendar.php');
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
        foreach (['feedname', 'error'] as $key) {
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
