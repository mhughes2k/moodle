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

namespace local_strathpenalty\local\snapshot;

/**
 * Breakdown snapshot of one late penalty calculation (table local_strathpenalty_snapshot).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class snapshot {
    /**
     * Constructor.
     *
     * @param int $assignid Assignment id.
     * @param int $userid Student.
     * @param int $attemptnumber Graded attempt.
     * @param int $submissionid Submission row of the graded attempt.
     * @param int $duedate Effective due date used.
     * @param bool $accurate Whether the due date was the same for every team member.
     * @param int $submissiontime Submission time used.
     * @param int $bandpercentage Band percentage.
     * @param int|null $excircsid Active exceptional circumstances record used, or null.
     * @param float $gradebefore Grade before this penalty.
     * @param float $priorpenalty Penalty from earlier plugins.
     * @param float $grademax Maximum grade.
     * @param float $gradepass Pass mark.
     * @param float $deductedmark Marks deducted.
     * @param int $effectivepercent Rounded-up effective percentage.
     * @param int $timecalculated Calculation time.
     * @param int $id Row id, 0 when not stored.
     */
    public function __construct(
        /** @var int Assignment id. */
        public readonly int $assignid,
        /** @var int Student. */
        public readonly int $userid,
        /** @var int Graded attempt. */
        public readonly int $attemptnumber,
        /** @var int Submission row of the graded attempt. */
        public readonly int $submissionid,
        /** @var int Effective due date used. */
        public readonly int $duedate,
        /** @var bool Whether the due date was the same for every team member. */
        public readonly bool $accurate,
        /** @var int Submission time used. */
        public readonly int $submissiontime,
        /** @var int Band percentage. */
        public readonly int $bandpercentage,
        /** @var int|null Active exceptional circumstances record used, or null. */
        public readonly ?int $excircsid,
        /** @var float Grade before this penalty. */
        public readonly float $gradebefore,
        /** @var float Penalty from earlier plugins. */
        public readonly float $priorpenalty,
        /** @var float Maximum grade. */
        public readonly float $grademax,
        /** @var float Pass mark. */
        public readonly float $gradepass,
        /** @var float Marks deducted. */
        public readonly float $deductedmark,
        /** @var int Rounded-up effective percentage. */
        public readonly int $effectivepercent,
        /** @var int Calculation time. */
        public readonly int $timecalculated,
        /** @var int Row id, 0 when not stored. */
        public readonly int $id = 0,
    ) {
    }

    /**
     * Build from a database record.
     *
     * @param \stdClass $record A local_strathpenalty_snapshot row.
     * @return self
     */
    public static function from_record(\stdClass $record): self {
        return new self(
            assignid: (int) $record->assignid,
            userid: (int) $record->userid,
            attemptnumber: (int) $record->attemptnumber,
            submissionid: (int) $record->submissionid,
            duedate: (int) $record->duedate,
            accurate: !empty($record->accurate),
            submissiontime: (int) $record->submissiontime,
            bandpercentage: (int) $record->bandpercentage,
            excircsid: isset($record->excircsid) ? (int) $record->excircsid : null,
            gradebefore: (float) $record->gradebefore,
            priorpenalty: (float) $record->priorpenalty,
            grademax: (float) $record->grademax,
            gradepass: (float) $record->gradepass,
            deductedmark: (float) $record->deductedmark,
            effectivepercent: (int) $record->effectivepercent,
            timecalculated: (int) $record->timecalculated,
            id: (int) $record->id,
        );
    }

    /**
     * Database record for this snapshot; includes id only when > 0.
     *
     * @return \stdClass
     */
    public function to_record(): \stdClass {
        $record = (object) [
            'assignid' => $this->assignid,
            'userid' => $this->userid,
            'attemptnumber' => $this->attemptnumber,
            'submissionid' => $this->submissionid,
            'duedate' => $this->duedate,
            'accurate' => $this->accurate ? 1 : 0,
            'submissiontime' => $this->submissiontime,
            'bandpercentage' => $this->bandpercentage,
            'excircsid' => $this->excircsid,
            'gradebefore' => $this->gradebefore,
            'priorpenalty' => $this->priorpenalty,
            'grademax' => $this->grademax,
            'gradepass' => $this->gradepass,
            'deductedmark' => $this->deductedmark,
            'effectivepercent' => $this->effectivepercent,
            'timecalculated' => $this->timecalculated,
        ];
        if ($this->id > 0) {
            $record->id = $this->id;
        }
        return $record;
    }
}
