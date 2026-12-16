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

namespace local_strathpenalty\local\excircs;

/**
 * One exceptional circumstances record (table local_strathpenalty_excircs).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class excircs_record {
    /** @var string Claimed by a student. */
    public const SOURCE_CLAIM = 'claim';

    /** @var string Granted by staff. */
    public const SOURCE_GRANT = 'grant';

    /** @var string Not revoked and recorded against the current effective due date. */
    public const STATE_ACTIVE = 'active';

    /** @var string Revoked. */
    public const STATE_REVOKED = 'revoked';

    /** @var string Not revoked, but recorded against an older due date (D9). */
    public const STATE_LAPSED = 'lapsed';

    /**
     * Constructor.
     *
     * @param int $id Record id.
     * @param int $assignid Assignment id.
     * @param int $submissionid Submission id.
     * @param int $userid Student for individual submissions, 0 for team.
     * @param int $groupid Group for team submissions, 0 for individual.
     * @param int $duedate Effective due date the record applies to.
     * @param int|null $categoryid Category id, or null.
     * @param string $source SOURCE_CLAIM or SOURCE_GRANT.
     * @param int $claimedby Student who claimed, 0 for grants and purged team rows.
     * @param int $grantedby Staff user who granted, 0 for claims and after purge.
     * @param int|null $timegranted Grant time, null for claims.
     * @param int|null $revokedby Staff user who revoked, null while not revoked.
     * @param int|null $timerevoked Revocation time, null while not revoked.
     * @param int|null $timepurged When the purge minimised the row, or null.
     * @param int $timecreated Time created.
     * @param int $timemodified Time modified.
     * @param int $usermodified User who last modified the row.
     */
    public function __construct(
        /** @var int Record id. */
        public readonly int $id,
        /** @var int Assignment id. */
        public readonly int $assignid,
        /** @var int Submission id. */
        public readonly int $submissionid,
        /** @var int Student for individual submissions, 0 for team. */
        public readonly int $userid,
        /** @var int Group for team submissions, 0 for individual. */
        public readonly int $groupid,
        /** @var int Effective due date the record applies to. */
        public readonly int $duedate,
        /** @var int|null Category id, or null. */
        public readonly ?int $categoryid,
        /** @var string SOURCE_CLAIM or SOURCE_GRANT. */
        public readonly string $source,
        /** @var int Student who claimed, 0 for grants and purged team rows. */
        public readonly int $claimedby,
        /** @var int Staff user who granted, 0 for claims and after purge. */
        public readonly int $grantedby,
        /** @var int|null Grant time, null for claims. */
        public readonly ?int $timegranted,
        /** @var int|null Staff user who revoked, null while not revoked. */
        public readonly ?int $revokedby,
        /** @var int|null Revocation time, null while not revoked. */
        public readonly ?int $timerevoked,
        /** @var int|null When the purge minimised the row, or null. */
        public readonly ?int $timepurged,
        /** @var int Time created. */
        public readonly int $timecreated,
        /** @var int Time modified. */
        public readonly int $timemodified,
        /** @var int User who last modified the row. */
        public readonly int $usermodified,
    ) {
    }

    /**
     * Build from a database record.
     *
     * @param \stdClass $record A local_strathpenalty_excircs row.
     * @return self
     */
    public static function from_record(\stdClass $record): self {
        return new self(
            id: (int) $record->id,
            assignid: (int) $record->assignid,
            submissionid: (int) $record->submissionid,
            userid: (int) $record->userid,
            groupid: (int) $record->groupid,
            duedate: (int) $record->duedate,
            categoryid: isset($record->categoryid) ? (int) $record->categoryid : null,
            source: (string) $record->source,
            claimedby: (int) $record->claimedby,
            grantedby: (int) $record->grantedby,
            timegranted: isset($record->timegranted) ? (int) $record->timegranted : null,
            revokedby: isset($record->revokedby) ? (int) $record->revokedby : null,
            timerevoked: isset($record->timerevoked) ? (int) $record->timerevoked : null,
            timepurged: isset($record->timepurged) ? (int) $record->timepurged : null,
            timecreated: (int) $record->timecreated,
            timemodified: (int) $record->timemodified,
            usermodified: (int) $record->usermodified,
        );
    }

    /**
     * Whether the record has been revoked.
     *
     * @return bool
     */
    public function is_revoked(): bool {
        return $this->timerevoked !== null;
    }

    /**
     * Whether the record has been minimised by the purge.
     *
     * @return bool
     */
    public function is_purged(): bool {
        return $this->timepurged !== null;
    }

    /**
     * Whether the record is active for an effective due date (ticket 04 decision 3).
     *
     * @param int $effectiveduedate The submission's current effective due date.
     * @return bool
     */
    public function is_active_for(int $effectiveduedate): bool {
        return !$this->is_revoked() && $this->duedate === $effectiveduedate;
    }

    /**
     * Display state of the record (D9).
     *
     * @param int $effectiveduedate The submission's current effective due date.
     * @return string STATE_ACTIVE, STATE_REVOKED or STATE_LAPSED.
     */
    public function get_state(int $effectiveduedate): string {
        if ($this->is_revoked()) {
            return self::STATE_REVOKED;
        }
        return $this->duedate === $effectiveduedate ? self::STATE_ACTIVE : self::STATE_LAPSED;
    }
}
