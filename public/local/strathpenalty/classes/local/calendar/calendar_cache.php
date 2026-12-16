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

namespace local_strathpenalty\local\calendar;

/**
 * Per-process cache of resolved working-day calendars, obtained through \core\di (decision I-37).
 *
 * @package    local_strathpenalty
 *
 * The cache is dropped whenever the calendarrevision setting changes, so long-running processes see calendar edits
 * made by other processes. PHPUnit resets the DI container for every test.
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class calendar_cache {
    /** @var working_day_calendar[] Calendars keyed by context id (0 = site). */
    private array $calendars = [];

    /** @var int|null The calendar revision the cached entries belong to. */
    private ?int $revision = null;

    /**
     * Cached calendar for a context id at the current revision.
     *
     * @param int $contextid Context id, 0 for site-wide.
     * @return working_day_calendar|null
     */
    public function get(int $contextid): ?working_day_calendar {
        $this->check_revision();
        return $this->calendars[$contextid] ?? null;
    }

    /**
     * Store a calendar for a context id.
     *
     * @param int $contextid Context id, 0 for site-wide.
     * @param working_day_calendar $calendar The resolved calendar.
     * @return void
     */
    public function set(int $contextid, working_day_calendar $calendar): void {
        $this->check_revision();
        $this->calendars[$contextid] = $calendar;
    }

    /**
     * Forget everything held by this instance.
     *
     * @return void
     */
    public function reset(): void {
        $this->calendars = [];
        $this->revision = null;
    }

    /**
     * Drop all entries when the stored revision differs from the configured one.
     *
     * @return void
     */
    private function check_revision(): void {
        $current = (int) get_config('local_strathpenalty', 'calendarrevision');
        if ($this->revision !== $current) {
            $this->calendars = [];
            $this->revision = $current;
        }
    }
}
