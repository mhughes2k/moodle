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

namespace report_strathpenalty\output;

/**
 * Effective due date cell of the late submission reports, with the not-accurate flag.
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class due_date implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param string $date The formatted due date.
     * @param bool $accurate Whether the effective due date is accurate (false for inconsistent team due dates).
     */
    public function __construct(
        /** @var string The formatted due date. */
        public readonly string $date,
        /** @var bool Whether the effective due date is accurate. */
        public readonly bool $accurate,
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        return [
            'date' => $this->date,
            'notaccurate' => !$this->accurate,
        ];
    }
}
