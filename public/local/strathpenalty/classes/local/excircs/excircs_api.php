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

use local_strathpenalty\event\exceptional_circumstance_claimed;
use local_strathpenalty\event\exceptional_circumstance_granted;
use local_strathpenalty\event\exceptional_circumstance_revoked;
use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\category\category_api;
use local_strathpenalty\local\penalty\penalty_engine;
use local_strathpenalty\local\penalty\submission_lookup;
use local_strathpenalty\local\scheme\due_date_resolver;
use local_strathpenalty\local\scheme\scheme;

/**
 * Exceptional circumstances API (DESIGN 4.7).
 *
 * Owned by wp2. get(), get_active() and get_active_for_submission() are foundation-implemented.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class excircs_api {
    /** @var string Eligible. */
    public const REASON_OK = 'ok';

    /** @var string Penalties are off for the assignment. */
    public const REASON_NOT_ENABLED = 'notenabled';

    /** @var string No visible categories: claims are off. */
    public const REASON_NO_CATEGORIES = 'nocategories';

    /** @var string The category does not exist or is hidden. */
    public const REASON_INVALID_CATEGORY = 'invalidcategory';

    /** @var string Missing capability. */
    public const REASON_NO_PERMISSION = 'nopermission';

    /** @var string The claimant is not the submitter or a team member (D4, D11). */
    public const REASON_NOT_SUBMITTER = 'notsubmitter';

    /** @var string The submission has not been submitted. */
    public const REASON_NOT_SUBMITTED = 'notsubmitted';

    /** @var string Not the latest attempt (decision I-22). */
    public const REASON_NOT_LATEST = 'notlatest';

    /** @var string No effective due date. */
    public const REASON_NO_DUE_DATE = 'noduedate';

    /** @var string The submission was not late. */
    public const REASON_NOT_LATE = 'notlate';

    /** @var string The four-hour window has closed. */
    public const REASON_WINDOW_CLOSED = 'windowclosed';

    /** @var string An active record already exists. */
    public const REASON_ALREADY_RECORDED = 'alreadyrecorded';

    /** @var string The record is already revoked. */
    public const REASON_NOT_ACTIVE = 'notactive';

    /** @var string The submission or record belongs to another assignment. */
    public const REASON_WRONG_ASSIGNMENT = 'wrongassignment';

    /**
     * Whether a user may claim now, and the deadline.
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $submission The assign_submission row.
     * @param int $userid The claimant.
     * @param int|null $now Time to check against; default the clock.
     * @return claim_eligibility
     */
    public static function claim_eligibility(
        \assign $assign,
        \stdClass $submission,
        int $userid,
        ?int $now = null,
    ): claim_eligibility {
        $now = $now ?? self::now();
        $duedate = due_date_resolver::for_submission($assign, $submission)->duedate;
        $deadline = $duedate > 0 ? scheme::grace_end($duedate) : 0;

        if (!penalty_engine::is_enabled_for_assignment(self::assign_id($assign))) {
            return self::ineligible(self::REASON_NOT_ENABLED, $deadline);
        }

        if (!category_api::has_visible()) {
            return self::ineligible(self::REASON_NO_CATEGORIES, $deadline);
        }
        if (!has_capability('local/strathpenalty:claimexceptionalcircumstances', $assign->get_context(), $userid)) {
            return self::ineligible(self::REASON_NO_PERMISSION, $deadline);
        }
        if (!self::is_submitter($assign, $submission, $userid)) {
            return self::ineligible(self::REASON_NOT_SUBMITTER, $deadline);
        }
        if (!submission_lookup::is_submitted($submission)) {
            return self::ineligible(self::REASON_NOT_SUBMITTED, $deadline);
        }
        if (empty($submission->latest)) {
            return self::ineligible(self::REASON_NOT_LATEST, $deadline);
        }
        if ($duedate <= 0) {
            return self::ineligible(self::REASON_NO_DUE_DATE, 0);
        }
        if ((int) $submission->timemodified <= $duedate) {
            return self::ineligible(self::REASON_NOT_LATE, $deadline);
        }
        if ($now < $duedate || $now > $deadline) {
            return self::ineligible(self::REASON_WINDOW_CLOSED, $deadline);
        }
        if (self::get_active((int) $submission->id, $duedate) !== null) {
            return self::ineligible(self::REASON_ALREADY_RECORDED, $deadline);
        }
        return new claim_eligibility(true, self::REASON_OK, $deadline);
    }

    /**
     * Record a student claim.
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $submission The assign_submission row.
     * @param int $userid The claimant.
     * @param int $categoryid A visible category.
     * @param int|null $now Time of the claim; default the clock.
     * @return excircs_record
     * @throws excircs_exception When the claim is not allowed.
     */
    public static function claim(
        \assign $assign,
        \stdClass $submission,
        int $userid,
        int $categoryid,
        ?int $now = null,
    ): excircs_record {
        global $DB;
        $now = $now ?? self::now();

        $eligibility = self::claim_eligibility($assign, $submission, $userid, $now);
        if (!$eligibility->eligible) {
            throw new excircs_exception($eligibility->reason);
        }
        $category = category_api::get($categoryid);
        if ($category === null || !$category->visible) {
            throw new excircs_exception(self::REASON_INVALID_CATEGORY);
        }

        $duedate = due_date_resolver::for_submission($assign, $submission)->duedate;
        $row = (object) [
            'assignid' => self::assign_id($assign),
            'submissionid' => (int) $submission->id,
            'userid' => (int) $submission->userid,
            'groupid' => (int) $submission->groupid,
            'duedate' => $duedate,
            'categoryid' => $categoryid,
            'source' => excircs_record::SOURCE_CLAIM,
            'claimedby' => $userid,
            'grantedby' => 0,
            'timegranted' => null,
            'revokedby' => null,
            'timerevoked' => null,
            'timepurged' => null,
            'timecreated' => $now,
            'timemodified' => $now,
            'usermodified' => $userid,
        ];
        $row->id = $DB->insert_record('local_strathpenalty_excircs', $row);
        $record = excircs_record::from_record($row);

        exceptional_circumstance_claimed::create_from_record($record, self::module_context($assign))->trigger();
        return $record;
    }

    /**
     * Record a staff grant.
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $submission The assign_submission row.
     * @param int $granterid The staff user.
     * @param int|null $categoryid A visible category, or null.
     * @param int|null $now Time of the grant; default the clock.
     * @return excircs_record
     * @throws excircs_exception When the grant is not allowed.
     */
    public static function grant(
        \assign $assign,
        \stdClass $submission,
        int $granterid,
        ?int $categoryid = null,
        ?int $now = null
    ): excircs_record {
        global $DB;
        $now = $now ?? self::now();

        if (!has_capability('local/strathpenalty:manageexceptionalcircumstances', $assign->get_context(), $granterid)) {
            throw new excircs_exception(self::REASON_NO_PERMISSION);
        }
        if ((int) $submission->assignment !== self::assign_id($assign)) {
            throw new excircs_exception(self::REASON_WRONG_ASSIGNMENT);
        }
        if ($categoryid !== null) {
            $category = category_api::get($categoryid);
            if ($category === null || !$category->visible) {
                throw new excircs_exception(self::REASON_INVALID_CATEGORY);
            }
        }
        $duedate = due_date_resolver::for_submission($assign, $submission)->duedate;
        if (self::get_active((int) $submission->id, $duedate) !== null) {
            throw new excircs_exception(self::REASON_ALREADY_RECORDED);
        }

        $row = (object) [
            'assignid' => self::assign_id($assign),
            'submissionid' => (int) $submission->id,
            'userid' => (int) $submission->userid,
            'groupid' => (int) $submission->groupid,
            'duedate' => $duedate,
            'categoryid' => $categoryid,
            'source' => excircs_record::SOURCE_GRANT,
            'claimedby' => 0,
            'grantedby' => $granterid,
            'timegranted' => $now,
            'revokedby' => null,
            'timerevoked' => null,
            'timepurged' => null,
            'timecreated' => $now,
            'timemodified' => $now,
            'usermodified' => $granterid,
        ];
        $row->id = $DB->insert_record('local_strathpenalty_excircs', $row);
        $record = excircs_record::from_record($row);

        exceptional_circumstance_granted::create_from_record($record, self::module_context($assign))->trigger();
        return $record;
    }

    /**
     * Revoke a record (soft revoke: the row is kept).
     *
     * @param \assign $assign The assignment.
     * @param int $excircsid The record id.
     * @param int $revokerid The staff user.
     * @param int|null $now Time of the revocation; default the clock.
     * @return excircs_record The updated record.
     * @throws excircs_exception When the revocation is not allowed.
     */
    public static function revoke(\assign $assign, int $excircsid, int $revokerid, ?int $now = null): excircs_record {
        global $DB;
        $now = $now ?? self::now();

        if (!has_capability('local/strathpenalty:manageexceptionalcircumstances', $assign->get_context(), $revokerid)) {
            throw new excircs_exception(self::REASON_NO_PERMISSION);
        }
        $existing = self::get($excircsid);
        if ($existing === null || $existing->assignid !== self::assign_id($assign)) {
            throw new excircs_exception(self::REASON_WRONG_ASSIGNMENT);
        }
        if ($existing->is_revoked()) {
            throw new excircs_exception(self::REASON_NOT_ACTIVE);
        }

        $DB->update_record('local_strathpenalty_excircs', (object) [
            'id' => $existing->id,
            'revokedby' => $revokerid,
            'timerevoked' => $now,
            'timemodified' => $now,
            'usermodified' => $revokerid,
        ]);
        $record = self::get($existing->id);

        exceptional_circumstance_revoked::create_from_record($record, self::module_context($assign))->trigger();
        return $record;
    }

    /**
     * The active record for a submission row and effective due date (newest by id).
     *
     * Foundation-implemented: the owning WP must not change this body.
     *
     * @param int $submissionid The submission id.
     * @param int $effectiveduedate The current effective due date.
     * @return excircs_record|null
     */
    public static function get_active(int $submissionid, int $effectiveduedate): ?excircs_record {
        global $DB;
        $records = $DB->get_records(
            'local_strathpenalty_excircs',
            ['submissionid' => $submissionid, 'duedate' => $effectiveduedate, 'timerevoked' => null],
            'id DESC',
            '*',
            0,
            1
        );
        $record = reset($records);
        return $record ? excircs_record::from_record($record) : null;
    }

    /**
     * The active record for a submission at its current effective due date (no special case for due date 0).
     *
     * Foundation-implemented: the owning WP must not change this body.
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $submission The assign_submission row.
     * @return excircs_record|null
     */
    public static function get_active_for_submission(\assign $assign, \stdClass $submission): ?excircs_record {
        $effectiveduedate = due_date_resolver::for_submission($assign, $submission);
        return self::get_active((int) $submission->id, $effectiveduedate->duedate);
    }

    /**
     * A record by id.
     *
     * Foundation-implemented: the owning WP must not change this body.
     *
     * @param int $id The record id.
     * @return excircs_record|null
     */
    public static function get(int $id): ?excircs_record {
        global $DB;
        $record = $DB->get_record('local_strathpenalty_excircs', ['id' => $id]);
        return $record ? excircs_record::from_record($record) : null;
    }

    /**
     * All records for a submission (all due dates and states), ordered by timecreated, id.
     *
     * @param int $submissionid The submission id.
     * @return excircs_record[]
     */
    public static function history(int $submissionid): array {
        global $DB;
        $records = $DB->get_records(
            'local_strathpenalty_excircs',
            ['submissionid' => $submissionid],
            'timecreated ASC, id ASC'
        );
        return array_values(array_map([excircs_record::class, 'from_record'], $records));
    }

    /**
     * All records for an assignment, ordered by submissionid, timecreated, id.
     *
     * @param int $assignid The assignment id.
     * @return excircs_record[]
     */
    public static function get_for_assignment(int $assignid): array {
        global $DB;
        $records = $DB->get_records(
            'local_strathpenalty_excircs',
            ['assignid' => $assignid],
            'submissionid ASC, timecreated ASC, id ASC'
        );
        return array_values(array_map([excircs_record::class, 'from_record'], $records));
    }

    /**
     * Whether an active record would change the current band (D12).
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $submission The assign_submission row.
     * @return bool
     */
    public static function would_have_effect(\assign $assign, \stdClass $submission): bool {
        if (!submission_lookup::is_submitted($submission)) {
            return false;
        }
        $duedate = due_date_resolver::for_submission($assign, $submission)->duedate;
        if ($duedate <= 0) {
            return false;
        }
        $thresholds = scheme::thresholds($duedate, working_day_calendar::for_context($assign->get_context()));
        $submitted = (int) $submission->timemodified;
        return scheme::band_percentage($submitted, $duedate, false, $thresholds)
            !== scheme::band_percentage($submitted, $duedate, true, $thresholds);
    }

    /**
     * Whether a user is the submitter of a submission row (D4, D11).
     *
     * Individual: the row's own user. Team: a member of the row's group, or, for the default group (groupid 0), a user
     * whose submission group is the default group.
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $submission The assign_submission row.
     * @param int $userid The user.
     * @return bool
     */
    private static function is_submitter(\assign $assign, \stdClass $submission, int $userid): bool {
        if ((int) $submission->userid > 0) {
            return (int) $submission->userid === $userid;
        }
        $groupid = (int) $submission->groupid;
        if ($groupid > 0) {
            return groups_is_member($groupid, $userid);
        }
        return $assign->get_submission_group($userid) === false;
    }

    /**
     * An ineligible result.
     *
     * @param string $reason One of the REASON_* constants.
     * @param int $deadline End of the four-hour window, or 0.
     * @return claim_eligibility
     */
    private static function ineligible(string $reason, int $deadline): claim_eligibility {
        return new claim_eligibility(false, $reason, $deadline);
    }

    /**
     * The assignment id (the instance row id; never depends on the viewer).
     *
     * @param \assign $assign The assignment.
     * @return int
     */
    private static function assign_id(\assign $assign): int {
        return (int) $assign->get_default_instance()->id;
    }

    /**
     * The module context of an assignment.
     *
     * @param \assign $assign The assignment.
     * @return \context_module
     * @throws \coding_exception When the context is not a module context.
     */
    private static function module_context(\assign $assign): \context_module {
        $context = $assign->get_context();
        if (!$context instanceof \context_module) {
            throw new \coding_exception('The assignment has no module context.');
        }
        return $context;
    }

    /**
     * The current time from the clock.
     *
     * @return int
     */
    private static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }
}
