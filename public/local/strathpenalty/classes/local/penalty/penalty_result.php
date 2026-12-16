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
use local_strathpenalty\local\snapshot\snapshot;

/**
 * Result of one late penalty calculation for the core penalty container (DESIGN 4.2).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class penalty_result {
    /** @var string Not the assignment's main grade item, or penalties are off for the assignment. */
    public const OUTCOME_NOT_APPLICABLE = 'notapplicable';

    /** @var string No assign_grades row with a grade >= 0. */
    public const OUTCOME_NO_ATTEMPT = 'noattempt';

    /** @var string No submission row for the graded attempt. */
    public const OUTCOME_NO_SUBMISSION = 'nosubmission';

    /** @var string The graded attempt was never submitted (ticket 09 decision 1). */
    public const OUTCOME_NOT_SUBMITTED = 'notsubmitted';

    /** @var string A penalty (possibly 0) was calculated. */
    public const OUTCOME_CALCULATED = 'calculated';

    /**
     * Constructor.
     *
     * @param string $outcome One of the OUTCOME_* constants.
     * @param int $assignid The assignment id.
     * @param int $userid The user id.
     * @param int $attemptnumber The graded attempt, -1 when unknown.
     * @param \stdClass|null $submission The graded attempt's submission row.
     * @param effective_due_date|null $duedate The effective due date used.
     * @param int $submissiontime The submission time used.
     * @param int $bandpercentage The band percentage (0, 10..40, 100).
     * @param excircs_record|null $excircs The active exceptional circumstances record used.
     * @param float $priorpenalty Penalty applied by earlier penalty plugins.
     * @param float $gradebefore Grade before this penalty (raw minus prior penalty).
     * @param float $grademax Maximum grade.
     * @param float $gradepass Pass mark.
     * @param float $deduction Marks to deduct.
     * @param int $effectivepercentage Rounded-up effective percentage.
     */
    public function __construct(
        /** @var string One of the OUTCOME_* constants. */
        public readonly string $outcome,
        /** @var int The assignment id. */
        public readonly int $assignid = 0,
        /** @var int The user id. */
        public readonly int $userid = 0,
        /** @var int The graded attempt. */
        public readonly int $attemptnumber = -1,
        /** @var \stdClass|null The graded attempt's submission row. */
        public readonly ?\stdClass $submission = null,
        /** @var effective_due_date|null The effective due date used. */
        public readonly ?effective_due_date $duedate = null,
        /** @var int The submission time used. */
        public readonly int $submissiontime = 0,
        /** @var int The band percentage. */
        public readonly int $bandpercentage = 0,
        /** @var excircs_record|null The active exceptional circumstances record used. */
        public readonly ?excircs_record $excircs = null,
        /** @var float Penalty applied by earlier penalty plugins. */
        public readonly float $priorpenalty = 0.0,
        /** @var float Grade before this penalty. */
        public readonly float $gradebefore = 0.0,
        /** @var float Maximum grade. */
        public readonly float $grademax = 0.0,
        /** @var float Pass mark. */
        public readonly float $gradepass = 0.0,
        /** @var float Marks to deduct. */
        public readonly float $deduction = 0.0,
        /** @var int Rounded-up effective percentage. */
        public readonly int $effectivepercentage = 0,
    ) {
    }

    /**
     * Whether a penalty (possibly 0) was calculated.
     *
     * @return bool
     */
    public function is_calculated(): bool {
        return $this->outcome === self::OUTCOME_CALCULATED;
    }

    /**
     * Snapshot of this result.
     *
     * @param int $timecalculated The calculation time.
     * @return snapshot
     * @throws \coding_exception When the result is not calculated.
     */
    public function to_snapshot(int $timecalculated): snapshot {
        if (!$this->is_calculated() || $this->submission === null || $this->duedate === null) {
            throw new \coding_exception('Only a calculated penalty_result can be turned into a snapshot.');
        }
        return new snapshot(
            assignid: $this->assignid,
            userid: $this->userid,
            attemptnumber: $this->attemptnumber,
            submissionid: (int) $this->submission->id,
            duedate: $this->duedate->duedate,
            accurate: $this->duedate->accurate,
            submissiontime: $this->submissiontime,
            bandpercentage: $this->bandpercentage,
            excircsid: $this->excircs?->id,
            gradebefore: $this->gradebefore,
            priorpenalty: $this->priorpenalty,
            grademax: $this->grademax,
            gradepass: $this->gradepass,
            deductedmark: $this->deduction,
            effectivepercent: $this->effectivepercentage,
            timecalculated: $timecalculated,
        );
    }
}
