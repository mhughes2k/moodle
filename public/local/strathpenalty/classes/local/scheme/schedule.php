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
 * Late penalty schedule for one effective due date, for display (S1 strip, S3 timeline).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class schedule {
    /**
     * Constructor.
     *
     * @param int $duedate The effective due date (t0).
     * @param int[] $thresholds Thresholds t0..t7.
     * @param \local_strathpenalty\local\calendar\non_working_date[] $excluded Non-working dates between t0 and t7.
     * @param int $graceend End of the four-hour exceptional circumstances window.
     * @param int $nomarkafter Submissions after this time receive no mark (t7).
     */
    public function __construct(
        /** @var int The effective due date (t0). */
        public readonly int $duedate,
        /** @var int[] Thresholds t0..t7. */
        public readonly array $thresholds,
        /** @var \local_strathpenalty\local\calendar\non_working_date[] Non-working dates between t0 and t7. */
        public readonly array $excluded,
        /** @var int End of the four-hour exceptional circumstances window. */
        public readonly int $graceend,
        /** @var int Submissions after this time receive no mark. */
        public readonly int $nomarkafter,
    ) {
    }
}
