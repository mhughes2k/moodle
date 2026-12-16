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

/**
 * Privacy provider for local_strathpenalty.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\provider as metadata_provider;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\plugin\provider as request_provider;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\category\category_api;
use local_strathpenalty\local\cleanup\cleanup;
use local_strathpenalty\local\excircs\excircs_record;
use local_strathpenalty\local\penalty\penalty_engine;
use local_strathpenalty\local\scheme\due_date_resolver;

/**
 * Privacy provider for exceptional circumstances records, breakdown snapshots and policy settings (DESIGN 11; ticket 17).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider implements core_userlist_provider, metadata_provider, request_provider {
    /** @var string[] Fields of an excircs row that may hold a staff or claimant user id. */
    private const EXCIRCS_ACTOR_FIELDS = ['claimedby', 'grantedby', 'revokedby', 'usermodified'];

    /**
     * Describe the personal data held.
     *
     * @param collection $collection The collection to add to.
     * @return collection
     */
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $excircsfields = [];
        foreach (
            ['assignid', 'submissionid', 'userid', 'groupid', 'duedate', 'categoryid', 'source', 'claimedby',
                'grantedby', 'timegranted', 'revokedby', 'timerevoked', 'timepurged', 'timecreated', 'timemodified',
                'usermodified'] as $field
        ) {
            $excircsfields[$field] = 'privacy:metadata:local_strathpenalty_excircs:' . $field;
        }
        $collection->add_database_table(
            'local_strathpenalty_excircs',
            $excircsfields,
            'privacy:metadata:local_strathpenalty_excircs'
        );

        $snapshotfields = [];
        foreach (
            ['assignid', 'userid', 'attemptnumber', 'submissionid', 'duedate', 'accurate', 'submissiontime',
                'bandpercentage', 'excircsid', 'gradebefore', 'priorpenalty', 'grademax', 'gradepass', 'deductedmark',
                'effectivepercent', 'timecalculated'] as $field
        ) {
            $snapshotfields[$field] = 'privacy:metadata:local_strathpenalty_snapshot:' . $field;
        }
        $collection->add_database_table(
            'local_strathpenalty_snapshot',
            $snapshotfields,
            'privacy:metadata:local_strathpenalty_snapshot'
        );

        foreach (['local_strathpenalty_calendar', 'local_strathpenalty_category'] as $table) {
            $collection->add_database_table($table, [
                'usermodified' => "privacy:metadata:{$table}:usermodified",
                'timemodified' => "privacy:metadata:{$table}:timemodified",
            ], "privacy:metadata:{$table}");
        }

        // Teacher notifications (calculationfailed) and admin alerts (calendaralert); amendment A3.
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    /**
     * The contexts holding data about a user.
     *
     * @param int $userid The user.
     * @return contextlist
     */
    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();

        [$excircswhere, $excircsparams] = self::excircs_user_where($userid);
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :modulelevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                  JOIN {local_strathpenalty_excircs} e ON e.assignid = cm.instance
                 WHERE {$excircswhere}";
        $contextlist->add_from_sql($sql, $excircsparams + self::module_params());

        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :modulelevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                  JOIN {local_strathpenalty_snapshot} s ON s.assignid = cm.instance
                 WHERE s.userid = :userid";
        $contextlist->add_from_sql($sql, ['userid' => $userid] + self::module_params());

        $sql = "SELECT c.contextid
                  FROM {local_strathpenalty_calendar} c
                  JOIN {context} ctx ON ctx.id = c.contextid
                 WHERE c.usermodified = :userid";
        $contextlist->add_from_sql($sql, ['userid' => $userid]);

        $sitewide = $DB->record_exists_select(
            'local_strathpenalty_calendar',
            'contextid IS NULL AND usermodified = :userid',
            ['userid' => $userid]
        );
        if ($sitewide || $DB->record_exists('local_strathpenalty_category', ['usermodified' => $userid])) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * The users with data in a context.
     *
     * @param userlist $userlist The list to fill.
     * @return void
     */
    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_MODULE) {
            $assignid = self::get_assignid($context);
            if ($assignid === null) {
                return;
            }
            $params = ['assignid' => $assignid];
            foreach (array_merge(['userid'], self::EXCIRCS_ACTOR_FIELDS) as $field) {
                $userlist->add_from_sql($field, "SELECT {$field} FROM {local_strathpenalty_excircs}
                    WHERE assignid = :assignid AND {$field} > 0", $params);
            }
            $userlist->add_from_sql('userid', "SELECT gm.userid
                  FROM {groups_members} gm
                  JOIN {local_strathpenalty_excircs} e ON e.groupid = gm.groupid
                 WHERE e.assignid = :assignid AND e.groupid > 0", $params);
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_strathpenalty_snapshot} WHERE assignid = :assignid',
                $params
            );
            return;
        }

        [$calendarwhere, $calendarparams] = self::calendar_context_where($context);
        $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {local_strathpenalty_calendar}
            WHERE {$calendarwhere} AND usermodified > 0", $calendarparams);
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $userlist->add_from_sql('usermodified', 'SELECT usermodified FROM {local_strathpenalty_category}
                WHERE usermodified > 0', []);
        }
    }

    /**
     * Export the data of a user in the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     * @return void
     */
    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_MODULE) {
                $assignid = self::get_assignid($context);
                if ($assignid !== null) {
                    self::export_assignment($context, $assignid, $userid);
                }
                continue;
            }
            self::export_changes($context, $userid);
        }
    }

    /**
     * Delete all data in a context.
     *
     * @param \context $context The context.
     * @return void
     */
    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel == CONTEXT_MODULE) {
            $assignid = self::get_assignid($context);
            if ($assignid !== null) {
                cleanup::delete_for_assignment($assignid);
            }
            return;
        }
        // Configuration is never deleted, only its author is removed.
        [$calendarwhere, $calendarparams] = self::calendar_context_where($context);
        $DB->set_field_select('local_strathpenalty_calendar', 'usermodified', 0, $calendarwhere, $calendarparams);
        working_day_calendar::reset_cache();
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $DB->set_field('local_strathpenalty_category', 'usermodified', 0, []);
        }
    }

    /**
     * Delete the data of one user in the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     * @return void
     */
    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_users_in_context($context, [$userid]);
        }
    }

    /**
     * Delete the data of several users in one context.
     *
     * @param approved_userlist $userlist The approved users.
     * @return void
     */
    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $userids = array_map('intval', $userlist->get_userids());
        if ($userids) {
            self::delete_users_in_context($userlist->get_context(), $userids);
        }
    }

    /**
     * Delete the data of users in a context: in an assignment their snapshots and individual records go, and they are
     * removed as actors from every record (team records are kept); elsewhere they are removed as authors of settings.
     *
     * @param \context $context The context.
     * @param int[] $userids The users.
     * @return void
     */
    private static function delete_users_in_context(\context $context, array $userids): void {
        global $DB;
        if ($context->contextlevel == CONTEXT_MODULE) {
            $assignid = self::get_assignid($context);
            if ($assignid === null) {
                return;
            }
            [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $params = $inparams + ['assignid' => $assignid];
            $DB->delete_records_select('local_strathpenalty_snapshot', "assignid = :assignid AND userid {$insql}", $params);
            $individualwhere = "assignid = :assignid AND groupid = 0 AND userid {$insql}";
            // Remaining snapshots of other users must not point at a deleted record.
            $DB->set_field_select(
                'local_strathpenalty_snapshot',
                'excircsid',
                null,
                "excircsid IN (SELECT id FROM {local_strathpenalty_excircs} WHERE {$individualwhere})",
                $params
            );
            $DB->delete_records_select('local_strathpenalty_excircs', $individualwhere, $params);
            foreach (self::EXCIRCS_ACTOR_FIELDS as $field) {
                $DB->set_field_select(
                    'local_strathpenalty_excircs',
                    $field,
                    0,
                    "assignid = :assignid AND {$field} {$insql}",
                    $params
                );
            }
            return;
        }
        [$calendarwhere, $calendarparams] = self::calendar_context_where($context);
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->set_field_select(
            'local_strathpenalty_calendar',
            'usermodified',
            0,
            "{$calendarwhere} AND usermodified {$insql}",
            $calendarparams + $inparams
        );
        working_day_calendar::reset_cache();
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $DB->set_field_select('local_strathpenalty_category', 'usermodified', 0, "usermodified {$insql}", $inparams);
        }
    }

    /**
     * Export the exceptional circumstances records and snapshots of a user in one assignment.
     *
     * @param \context $context The module context.
     * @param int $assignid The assignment id.
     * @param int $userid The user.
     * @return void
     */
    private static function export_assignment(\context $context, int $assignid, int $userid): void {
        global $DB;
        [$excircswhere, $excircsparams] = self::excircs_user_where($userid);
        $records = $DB->get_records_sql("SELECT e.*
              FROM {local_strathpenalty_excircs} e
             WHERE e.assignid = :assignid AND ({$excircswhere})
          ORDER BY e.timecreated, e.id", $excircsparams + ['assignid' => $assignid]);
        if ($records) {
            $staff = get_string('privacy:staff', 'local_strathpenalty');
            $duedates = [];
            $exported = [];
            foreach ($records as $row) {
                $record = excircs_record::from_record($row);
                if (!array_key_exists($record->submissionid, $duedates)) {
                    $duedates[$record->submissionid] = self::effective_due_date($assignid, $record->submissionid);
                }
                $category = $record->categoryid !== null ? category_api::get($record->categoryid) : null;
                $exported[] = (object) [
                    'category' => $category?->get_display_name(),
                    'source' => get_string('privacy:export:source_' . $record->source, 'local_strathpenalty'),
                    'state' => get_string(
                        'privacy:export:state_' . $record->get_state($duedates[$record->submissionid]),
                        'local_strathpenalty'
                    ),
                    'duedate' => $record->duedate > 0 ? transform::datetime($record->duedate) : null,
                    'groupsubmission' => transform::yesno($record->groupid > 0),
                    'claimedby' => self::export_claimant($record, $userid),
                    'grantedby' => $record->grantedby > 0 ? $staff : null,
                    'revokedby' => $record->is_revoked() ? $staff : null,
                    'yougranted' => transform::yesno($record->grantedby === $userid),
                    'yourevoked' => transform::yesno($record->revokedby === $userid),
                    'youmodified' => transform::yesno($record->usermodified === $userid),
                    'timecreated' => transform::datetime($record->timecreated),
                    'timegranted' => $record->timegranted !== null ? transform::datetime($record->timegranted) : null,
                    'timerevoked' => $record->timerevoked !== null ? transform::datetime($record->timerevoked) : null,
                    'timepurged' => $record->timepurged !== null ? transform::datetime($record->timepurged) : null,
                ];
            }
            writer::with_context($context)->export_data(
                [get_string('privacy:path:excircs', 'local_strathpenalty')],
                (object) ['records' => $exported]
            );
        }

        $snapshots = $DB->get_records(
            'local_strathpenalty_snapshot',
            ['assignid' => $assignid, 'userid' => $userid],
            'attemptnumber'
        );
        if ($snapshots) {
            $exported = [];
            foreach ($snapshots as $snapshot) {
                $exported[] = (object) [
                    'attemptnumber' => (int) $snapshot->attemptnumber + 1,
                    'duedate' => (int) $snapshot->duedate > 0 ? transform::datetime($snapshot->duedate) : null,
                    'accurate' => transform::yesno((bool) $snapshot->accurate),
                    'submissiontime' => (int) $snapshot->submissiontime > 0 ? transform::datetime($snapshot->submissiontime) : null,
                    'bandpercentage' => (int) $snapshot->bandpercentage,
                    'exceptionalcircumstances' => transform::yesno($snapshot->excircsid !== null),
                    'gradebefore' => (float) $snapshot->gradebefore,
                    'priorpenalty' => (float) $snapshot->priorpenalty,
                    'grademax' => (float) $snapshot->grademax,
                    'gradepass' => (float) $snapshot->gradepass,
                    'deductedmark' => (float) $snapshot->deductedmark,
                    'effectivepercent' => (int) $snapshot->effectivepercent,
                    'timecalculated' => transform::datetime($snapshot->timecalculated),
                ];
            }
            writer::with_context($context)->export_data(
                [get_string('privacy:path:snapshots', 'local_strathpenalty')],
                (object) ['snapshots' => $exported]
            );
        }
    }

    /**
     * Export the calendar dates and categories a user last changed in a non-module context.
     *
     * @param \context $context The context.
     * @param int $userid The user.
     * @return void
     */
    private static function export_changes(\context $context, int $userid): void {
        global $DB;
        [$calendarwhere, $calendarparams] = self::calendar_context_where($context);
        $rows = $DB->get_records_select(
            'local_strathpenalty_calendar',
            "{$calendarwhere} AND usermodified = :userid",
            $calendarparams + ['userid' => $userid],
            'calendardate, id'
        );
        $dates = [];
        foreach ($rows as $row) {
            $dates[] = (object) [
                'date' => $row->calendardate,
                'kind' => $row->kind,
                'source' => $row->source,
                'label' => $row->label === null ? null : format_string($row->label, true, ['context' => $context]),
                'timemodified' => transform::datetime($row->timemodified),
            ];
        }
        $categories = [];
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $rows = $DB->get_records('local_strathpenalty_category', ['usermodified' => $userid], 'sortorder, id');
            foreach ($rows as $row) {
                $categories[] = (object) [
                    'name' => format_string($row->name, true, ['context' => $context]),
                    'visible' => transform::yesno((bool) $row->visible),
                    'timemodified' => transform::datetime($row->timemodified),
                ];
            }
        }
        if (!$dates && !$categories) {
            return;
        }
        $data = new \stdClass();
        if ($dates) {
            $data->calendardates = $dates;
        }
        if ($categories) {
            $data->categories = $categories;
        }
        writer::with_context($context)->export_data([get_string('privacy:path:changes', 'local_strathpenalty')], $data);
    }

    /**
     * How the claimant of a record is shown to the exporting user.
     *
     * The claimant is the user themself or another member of their team; a purged team row no longer knows who claimed.
     *
     * @param excircs_record $record The record.
     * @param int $userid The exporting user.
     * @return string|null Null for staff grants.
     */
    private static function export_claimant(excircs_record $record, int $userid): ?string {
        if ($record->source !== excircs_record::SOURCE_CLAIM) {
            return null;
        }
        if ($record->claimedby === 0) {
            return get_string('privacy:export:notknown', 'local_strathpenalty');
        }
        if ($record->claimedby === $userid) {
            return fullname(\core_user::get_user($userid));
        }
        // Another member of the team: their identity is their own data.
        return null;
    }

    /**
     * The current effective due date of a submission, used for the record state (D9).
     *
     * @param int $assignid The assignment id.
     * @param int $submissionid The submission id.
     * @return int The due date, or -1 when it cannot be worked out (records then show as lapsed unless revoked).
     */
    private static function effective_due_date(int $assignid, int $submissionid): int {
        global $DB;
        $submission = $DB->get_record('assign_submission', ['id' => $submissionid]);
        if (!$submission) {
            return -1;
        }
        try {
            return due_date_resolver::for_submission(penalty_engine::get_assign($assignid), $submission)->duedate;
        } catch (\Throwable $exception) {
            debugging('Could not work out the effective due date for submission ' . $submissionid . ': ' .
                $exception->getMessage(), DEBUG_DEVELOPER);
            return -1;
        }
    }

    /**
     * WHERE fragment (alias e) matching the excircs rows that relate to a user.
     *
     * @param int $userid The user.
     * @return array [string $where, array $params]
     */
    private static function excircs_user_where(int $userid): array {
        $conditions = ['e.userid = :excircsuserid'];
        $params = ['excircsuserid' => $userid];
        foreach (self::EXCIRCS_ACTOR_FIELDS as $field) {
            $conditions[] = "e.{$field} = :excircs{$field}";
            $params["excircs{$field}"] = $userid;
        }
        $conditions[] = '(e.groupid > 0 AND EXISTS (
            SELECT 1 FROM {groups_members} gm WHERE gm.groupid = e.groupid AND gm.userid = :excircsmember))';
        $params['excircsmember'] = $userid;
        return [implode(' OR ', $conditions), $params];
    }

    /**
     * WHERE fragment (no alias) matching the calendar rows held in a context (site-wide rows in the system context).
     *
     * @param \context $context The context.
     * @return array [string $where, array $params]
     */
    private static function calendar_context_where(\context $context): array {
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            return ['(contextid IS NULL OR contextid = :calendarcontextid)', ['calendarcontextid' => $context->id]];
        }
        return ['contextid = :calendarcontextid', ['calendarcontextid' => $context->id]];
    }

    /**
     * Parameters for the module/context joins.
     *
     * @return array
     */
    private static function module_params(): array {
        return ['modulelevel' => CONTEXT_MODULE, 'modulename' => 'assign'];
    }

    /**
     * The assignment id of an assignment module context.
     *
     * @param \context $context A module context.
     * @return int|null Null when the context is not an assignment.
     */
    private static function get_assignid(\context $context): ?int {
        global $DB;
        $instance = $DB->get_field_sql("SELECT cm.instance
              FROM {course_modules} cm
              JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
             WHERE cm.id = :cmid", ['modulename' => 'assign', 'cmid' => $context->instanceid]);
        return $instance === false ? null : (int) $instance;
    }
}
