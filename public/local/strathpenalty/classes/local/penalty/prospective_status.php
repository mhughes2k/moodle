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

namespace local_strathpenalty\local\penalty;

use local_strathpenalty\local\excircs\excircs_record;
use local_strathpenalty\local\scheme\effective_due_date;
use local_strathpenalty\local\scheme\schedule;

/**
 * Live (pre-grading) late penalty status of a submission, for display (DESIGN 4.2).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class prospective_status {
    /** @var string The submission has not been submitted. */
    public const STATE_NOT_SUBMITTED = 'notsubmitted';

    /** @var string The effective due date is 0: late penalties are disabled. */
    public const STATE_DISABLED = 'disabled';

    /** @var string The submission has been submitted. */
    public const STATE_SUBMITTED = 'submitted';

    /**
     * Constructor.
     *
     * @param string $state One of the STATE_* constants.
     * @param effective_due_date $duedate The effective due date.
     * @param schedule|null $schedule The schedule; null when STATE_DISABLED.
     * @param int $submissiontime The submission time when STATE_SUBMITTED.
     * @param int $percentage Band percentage including active exceptional circumstances; 0 unless submitted.
     * @param int|null $bandindex Band index including active exceptional circumstances.
     * @param bool $ingracewindow Whether the submission is inside the four-hour window.
     * @param excircs_record|null $activeexcircs The active exceptional circumstances record, if any.
     */
    public function __construct(
        /** @var string One of the STATE_* constants. */
        public readonly string $state,
        /** @var effective_due_date The effective due date. */
        public readonly effective_due_date $duedate,
        /** @var schedule|null The schedule; null when disabled. */
        public readonly ?schedule $schedule,
        /** @var int The submission time. */
        public readonly int $submissiontime = 0,
        /** @var int Band percentage. */
        public readonly int $percentage = 0,
        /** @var int|null Band index. */
        public readonly ?int $bandindex = null,
        /** @var bool Whether the submission is inside the four-hour window. */
        public readonly bool $ingracewindow = false,
        /** @var excircs_record|null The active exceptional circumstances record. */
        public readonly ?excircs_record $activeexcircs = null,
    ) {
    }
}
