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

namespace local_strathpenalty\local\scheme;

/**
 * Effective due date of a submission (ticket 03 decision 5).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class effective_due_date {
    /**
     * Constructor.
     *
     * @param int $duedate The effective due date; 0 means no due date and no penalty.
     * @param bool $accurate False when team members' due dates differ.
     * @param bool $team True for a team submission.
     * @param int $groupid The submission's group (0 for individual or default-group submissions).
     */
    public function __construct(
        /** @var int The effective due date; 0 means no due date. */
        public readonly int $duedate,
        /** @var bool False when team members' due dates differ. */
        public readonly bool $accurate = true,
        /** @var bool True for a team submission. */
        public readonly bool $team = false,
        /** @var int The submission's group. */
        public readonly int $groupid = 0,
    ) {
    }

    /**
     * Whether late penalties are disabled because there is no due date.
     *
     * @return bool
     */
    public function is_disabled(): bool {
        return $this->duedate <= 0;
    }
}
