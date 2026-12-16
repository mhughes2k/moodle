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

use local_strathpenalty\local\scheme\scheme;

/**
 * Working-day calendar management: every write to local_strathpenalty_calendar made by staff or feeds (DESIGN 4.14).
 *
 * Every write resets the calendar cache and records the change in the config log (DESIGN amendment A3). Capability checks
 * are the caller's job (DESIGN 8.6, decision I-6).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class calendar_manager {
    /** @var string A closure day. */
    public const KIND_CLOSURE = 'closure';

    /** @var string A working-day exception (cancels closures). */
    public const KIND_EXCEPTION = 'exception';

    /** @var string A row added on the management page. */
    public const SOURCE_MANUAL = 'manual';

    /** @var string A row from the bulk closures setting. */
    public const SOURCE_BULK = 'bulk';

    /** @var string Prefix of the source of a feed row. */
    public const SOURCE_FEED_PREFIX = 'feed:';

    /** @var string Pattern of a feed name. */
    public const FEED_NAME_PATTERN = '/^[a-z0-9_]{1,40}$/';

    /** @var string The calendar table. */
    private const TABLE = 'local_strathpenalty_calendar';

    /**
     * Add a manual closure or working-day exception.
     *
     * @param \context|null $context Null or the system context for a site-wide row, else a course category or course context.
     * @param string $calendardate Local date 'Y-m-d'.
     * @param string $kind self::KIND_CLOSURE or self::KIND_EXCEPTION.
     * @param string|null $label Optional label.
     * @return int The new row id.
     * @throws \coding_exception For an invalid date, kind or context.
     * @throws \moodle_exception When the same row already exists.
     */
    public static function add_row(?\context $context, string $calendardate, string $kind, ?string $label): int {
        global $DB;
        $contextid = self::context_id($context);
        self::require_valid_date($calendardate);
        if ($kind !== self::KIND_CLOSURE && $kind !== self::KIND_EXCEPTION) {
            throw new \coding_exception('Invalid calendar row kind: ' . $kind);
        }
        if (self::row_exists($contextid, $calendardate, $kind, self::SOURCE_MANUAL, 0)) {
            throw new \moodle_exception('calendar_error_duplicate', 'local_strathpenalty');
        }
        $now = self::now();
        $row = (object) [
            'contextid' => $contextid,
            'calendardate' => $calendardate,
            'kind' => $kind,
            'source' => self::SOURCE_MANUAL,
            'label' => self::clean_label($label),
            'timecreated' => $now,
            'timemodified' => $now,
            'usermodified' => self::current_user_id(),
        ];
        $row->id = (int) $DB->insert_record(self::TABLE, $row);
        working_day_calendar::reset_cache();
        self::log_row($row->id, null, self::describe_row($row));
        return $row->id;
    }

    /**
     * Edit the date and label of a manual or bulk row; its kind, context and source are fixed.
     *
     * @param int $id Row id.
     * @param string $calendardate New local date 'Y-m-d'.
     * @param string|null $label New label.
     * @return void
     * @throws \coding_exception For an invalid date.
     * @throws \moodle_exception For a feed row, or when the edit would duplicate another row.
     */
    public static function update_row(int $id, string $calendardate, ?string $label): void {
        global $DB;
        self::require_valid_date($calendardate);
        $row = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        if (self::is_feed_source($row->source)) {
            throw new \moodle_exception('calendar_error_feedreadonly', 'local_strathpenalty');
        }
        $contextid = $row->contextid === null ? null : (int) $row->contextid;
        if (self::row_exists($contextid, $calendardate, $row->kind, $row->source, $id)) {
            throw new \moodle_exception('calendar_error_duplicate', 'local_strathpenalty');
        }
        $old = self::describe_row($row);
        $row->calendardate = $calendardate;
        $row->label = self::clean_label($label);
        $row->timemodified = self::now();
        $row->usermodified = self::current_user_id();
        $DB->update_record(self::TABLE, $row);
        working_day_calendar::reset_cache();
        self::log_row((int) $row->id, $old, self::describe_row($row));
    }

    /**
     * Delete a manual or bulk row. Feed rows cannot be deleted (cancel them with an exception).
     *
     * @param int $id Row id.
     * @return void
     * @throws \moodle_exception For a feed row.
     */
    public static function delete_row(int $id): void {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        if (self::is_feed_source($row->source)) {
            throw new \moodle_exception('calendar_error_feedreadonly', 'local_strathpenalty');
        }
        $DB->delete_records(self::TABLE, ['id' => $id]);
        working_day_calendar::reset_cache();
        self::log_row($id, self::describe_row($row), null);
    }

    /**
     * Replace all site-wide bulk closure rows (DESIGN 5.3).
     *
     * @param array<string, ?string> $dates 'Y-m-d' => label or null.
     * @return string[] The changed dates (added and removed), sorted.
     * @throws \coding_exception For an invalid date.
     */
    public static function replace_bulk_rows(array $dates): array {
        return self::replace_source_rows(self::SOURCE_BULK, $dates, true);
    }

    /**
     * Replace all rows of the feed source feed:<name> (site-wide closures).
     *
     * @param string $feedname Feed name.
     * @param array<string, ?string> $dates 'Y-m-d' => label or null.
     * @return string[] The changed dates (added and removed), sorted; [] and nothing logged when unchanged.
     * @throws \coding_exception For an invalid feed name or date.
     */
    public static function replace_feed_rows(string $feedname, array $dates): array {
        return self::replace_source_rows(self::feed_source($feedname), $dates, false);
    }

    /**
     * Delete the rows of a feed that is no longer configured (decision I-20).
     *
     * @param string $feedname Feed name.
     * @return string[] The removed dates, sorted.
     * @throws \coding_exception For an invalid feed name.
     */
    public static function delete_feed_rows(string $feedname): array {
        return self::replace_source_rows(self::feed_source($feedname), [], false);
    }

    /**
     * Whether the site-wide resolved calendar has a closure in [today, today + $days] (decision I-6).
     *
     * @param int $days Number of days ahead.
     * @return bool
     */
    public static function has_upcoming_closures(int $days): bool {
        global $DB;
        $timezone = \core_date::get_server_timezone_object();
        $today = new \DateTimeImmutable('@' . self::now());
        $today = $today->setTimezone($timezone);
        $from = $today->format('Y-m-d');
        $to = $today->modify('+' . max(0, $days) . ' days')->format('Y-m-d');
        $records = $DB->get_records_select(
            self::TABLE,
            'contextid IS NULL AND calendardate >= :fromdate AND calendardate <= :todate',
            ['fromdate' => $from, 'todate' => $to],
            'id ASC',
            'id, calendardate, kind',
        );
        $kinds = [];
        foreach ($records as $record) {
            $kinds[$record->calendardate][$record->kind] = true;
        }
        foreach ($kinds as $present) {
            if (!empty($present[self::KIND_CLOSURE]) && empty($present[self::KIND_EXCEPTION])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Rows that apply to a context: site-wide rows plus the rows of the context and its ancestors.
     *
     * Each row is a stdClass with the table fields plus contextname (null for site-wide rows) and feedname (null unless
     * a feed row). Ordered by calendardate, id.
     *
     * @param \context|null $within Null or the system context for site-wide rows only.
     * @return \stdClass[]
     */
    public static function get_rows(?\context $within = null): array {
        global $DB;
        $where = 'contextid IS NULL';
        $params = [];
        if ($within !== null && $within->contextlevel != CONTEXT_SYSTEM) {
            [$insql, $params] = $DB->get_in_or_equal($within->get_parent_context_ids(true), SQL_PARAMS_NAMED, 'ctx');
            $where .= " OR contextid {$insql}";
        }
        $records = $DB->get_records_select(self::TABLE, $where, $params, 'calendardate ASC, id ASC');
        $names = [];
        $rows = [];
        foreach ($records as $record) {
            $record->contextname = null;
            if ($record->contextid !== null) {
                $contextid = (int) $record->contextid;
                if (!array_key_exists($contextid, $names)) {
                    $rowcontext = \context::instance_by_id($contextid, IGNORE_MISSING);
                    $names[$contextid] = $rowcontext ? $rowcontext->get_context_name(false) : '';
                }
                $record->contextname = $names[$contextid];
            }
            $record->feedname = self::is_feed_source($record->source)
                ? substr($record->source, strlen(self::SOURCE_FEED_PREFIX))
                : null;
            $rows[] = $record;
        }
        return $rows;
    }

    /**
     * Assignments whose graded late submissions may be affected by a working-day change on any of $dates (decision 9, I-41).
     *
     * Counts the latest graded attempt's snapshot per user with a band above 0 whose local due date is before a changed
     * date and whose local submission date is on or after it.
     *
     * @param string[] $dates Changed dates 'Y-m-d'; invalid values are ignored.
     * @param \context|null $context Null or system = every assignment; else only assignments at or below this context.
     * @return \stdClass[] {assignid, cmid, courseid, courseshortname, name, contextid, affected}, ordered by course, name.
     */
    public static function affected_assignments(array $dates, ?\context $context): array {
        global $DB;
        $dates = array_values(array_unique(array_filter($dates, [self::class, 'is_valid_date'])));
        if (!$dates) {
            return [];
        }
        sort($dates);
        $timezone = \core_date::get_server_timezone_object();
        $mindate = (new \DateTimeImmutable($dates[0], $timezone))->getTimestamp();
        $maxdate = (new \DateTimeImmutable(end($dates), $timezone))->getTimestamp();

        $params = [
            'modulename' => 'assign',
            'contextlevel' => CONTEXT_MODULE,
            'maxdue' => $maxdate + DAYSECS,
            'minsubmitted' => $mindate - DAYSECS,
        ];
        $scopesql = '';
        if ($context !== null && $context->contextlevel != CONTEXT_SYSTEM) {
            $scopesql = 'AND (ctx.id = :scopeid OR ' . $DB->sql_like('ctx.path', ':scopepath') . ')';
            $params['scopeid'] = $context->id;
            $params['scopepath'] = $context->path . '/%';
        }
        $sql = "SELECT snap.id, snap.assignid, snap.userid, snap.duedate, snap.submissiontime,
                       a.name, a.course AS courseid, c.shortname AS courseshortname, cm.id AS cmid, ctx.id AS contextid
                  FROM {local_strathpenalty_snapshot} snap
                  JOIN {assign} a ON a.id = snap.assignid AND a.gradepenalty = 1
                  JOIN {course} c ON c.id = a.course
                  JOIN {modules} m ON m.name = :modulename
                  JOIN {course_modules} cm ON cm.instance = a.id AND cm.module = m.id
                  JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :contextlevel
                 WHERE snap.bandpercentage > 0
                   AND snap.duedate <= :maxdue
                   AND snap.submissiontime >= :minsubmitted
                   AND snap.attemptnumber = (
                           SELECT MAX(latest.attemptnumber)
                             FROM {local_strathpenalty_snapshot} latest
                            WHERE latest.assignid = snap.assignid AND latest.userid = snap.userid
                       )
                       {$scopesql}";
        $results = [];
        $users = [];
        $recordset = $DB->get_recordset_sql($sql, $params);
        foreach ($recordset as $record) {
            $duelocal = scheme::local_date((int) $record->duedate, $timezone);
            $submittedlocal = scheme::local_date((int) $record->submissiontime, $timezone);
            $hit = false;
            foreach ($dates as $date) {
                if ($duelocal < $date && $date <= $submittedlocal) {
                    $hit = true;
                    break;
                }
            }
            if (!$hit) {
                continue;
            }
            $assignid = (int) $record->assignid;
            if (!isset($results[$assignid])) {
                $results[$assignid] = (object) [
                    'assignid' => $assignid,
                    'cmid' => (int) $record->cmid,
                    'courseid' => (int) $record->courseid,
                    'courseshortname' => $record->courseshortname,
                    'name' => $record->name,
                    'contextid' => (int) $record->contextid,
                    'affected' => 0,
                ];
            }
            $users[$assignid][(int) $record->userid] = true;
        }
        $recordset->close();
        foreach ($results as $assignid => $result) {
            $result->affected = count($users[$assignid]);
        }
        $results = array_values($results);
        usort($results, function (\stdClass $first, \stdClass $second): int {
            return [$first->courseid, $first->name, $first->assignid] <=> [$second->courseid, $second->name, $second->assignid];
        });
        return $results;
    }

    /**
     * Whether a string is a valid calendar date in the form 'Y-m-d'.
     *
     * @param mixed $value The value.
     * @return bool
     */
    public static function is_valid_date(mixed $value): bool {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches)) {
            return false;
        }
        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }

    /**
     * Replace every site-wide closure row of one source with the given dates.
     *
     * @param string $source The source (bulk or feed:<name>).
     * @param array<string, ?string> $dates 'Y-m-d' => label or null.
     * @param bool $logrows True to log each row change, false to log one feed entry.
     * @return string[] Changed dates, sorted.
     */
    private static function replace_source_rows(string $source, array $dates, bool $logrows): array {
        global $DB;
        foreach (array_keys($dates) as $date) {
            self::require_valid_date((string) $date);
        }
        $existing = $DB->get_records(self::TABLE, ['source' => $source], 'id ASC');
        $now = self::now();
        $userid = $logrows ? self::current_user_id() : 0;
        $kept = [];
        $deleted = [];
        $updated = [];
        foreach ($existing as $row) {
            $date = $row->calendardate;
            $misplaced = $row->contextid !== null || $row->kind !== self::KIND_CLOSURE;
            if ($misplaced || !array_key_exists($date, $dates) || isset($kept[$date])) {
                $deleted[] = $row;
                continue;
            }
            $kept[$date] = $row;
            $label = self::clean_label($dates[$date]);
            if ($row->label !== $label) {
                $updated[] = [$row, $label];
            }
        }
        $added = array_diff_key($dates, $kept);
        if (!$deleted && !$updated && !$added) {
            return [];
        }

        $transaction = $DB->start_delegated_transaction();
        $logs = [];
        foreach ($deleted as $row) {
            $DB->delete_records(self::TABLE, ['id' => $row->id]);
            $logs[] = [(int) $row->id, self::describe_row($row), null];
        }
        foreach ($updated as [$row, $label]) {
            $old = self::describe_row($row);
            $row->label = $label;
            $row->timemodified = $now;
            $row->usermodified = $userid;
            $DB->update_record(self::TABLE, $row);
            $logs[] = [(int) $row->id, $old, self::describe_row($row)];
        }
        ksort($added);
        foreach ($added as $date => $label) {
            $row = (object) [
                'contextid' => null,
                'calendardate' => (string) $date,
                'kind' => self::KIND_CLOSURE,
                'source' => $source,
                'label' => self::clean_label($label),
                'timecreated' => $now,
                'timemodified' => $now,
                'usermodified' => $userid,
            ];
            $row->id = (int) $DB->insert_record(self::TABLE, $row);
            $logs[] = [$row->id, null, self::describe_row($row)];
        }
        $transaction->allow_commit();
        working_day_calendar::reset_cache();

        $removeddates = [];
        foreach ($deleted as $row) {
            if (!isset($kept[$row->calendardate])) {
                $removeddates[$row->calendardate] = true;
            }
        }
        $removeddates = array_keys($removeddates);
        $addeddates = array_map('strval', array_keys($added));
        $changed = array_values(array_unique(array_merge($addeddates, $removeddates)));
        sort($changed);

        if ($logrows) {
            foreach ($logs as [$id, $old, $new]) {
                self::log_row($id, $old, $new);
            }
        } else if ($changed || $updated) {
            sort($removeddates);
            sort($addeddates);
            add_to_config_log(
                'calendar:' . $source,
                $removeddates ? 'removed: ' . implode(',', $removeddates) : null,
                $addeddates ? 'added: ' . implode(',', $addeddates) : null,
                'local_strathpenalty',
            );
        }
        return $changed;
    }

    /**
     * Whether a row with the same key exists.
     *
     * @param int|null $contextid Context id or null.
     * @param string $calendardate Date.
     * @param string $kind Kind.
     * @param string $source Source.
     * @param int $excludeid Row id to ignore (0 for none).
     * @return bool
     */
    private static function row_exists(?int $contextid, string $calendardate, string $kind, string $source, int $excludeid): bool {
        global $DB;
        $params = ['calendardate' => $calendardate, 'kind' => $kind, 'source' => $source, 'excludeid' => $excludeid];
        $contextsql = 'contextid IS NULL';
        if ($contextid !== null) {
            $contextsql = 'contextid = :contextid';
            $params['contextid'] = $contextid;
        }
        return $DB->record_exists_select(
            self::TABLE,
            "{$contextsql} AND calendardate = :calendardate AND kind = :kind AND source = :source AND id <> :excludeid",
            $params,
        );
    }

    /**
     * The stored context id for a row context.
     *
     * @param \context|null $context The context.
     * @return int|null Null for site-wide.
     * @throws \coding_exception For a context that is not system, course category or course.
     */
    private static function context_id(?\context $context): ?int {
        if ($context === null || $context->contextlevel == CONTEXT_SYSTEM) {
            return null;
        }
        if ($context->contextlevel != CONTEXT_COURSECAT && $context->contextlevel != CONTEXT_COURSE) {
            throw new \coding_exception('Calendar rows belong to the site, a course category or a course.');
        }
        return (int) $context->id;
    }

    /**
     * Throw unless the date is valid.
     *
     * @param string $calendardate The date.
     * @return void
     * @throws \coding_exception For an invalid date.
     */
    private static function require_valid_date(string $calendardate): void {
        if (!self::is_valid_date($calendardate)) {
            throw new \coding_exception('Invalid calendar date: ' . $calendardate);
        }
    }

    /**
     * The source value of a feed.
     *
     * @param string $feedname Feed name.
     * @return string
     * @throws \coding_exception For an invalid feed name.
     */
    private static function feed_source(string $feedname): string {
        if (!preg_match(self::FEED_NAME_PATTERN, $feedname)) {
            throw new \coding_exception('Invalid feed name: ' . $feedname);
        }
        return self::SOURCE_FEED_PREFIX . $feedname;
    }

    /**
     * Whether a source is a feed source.
     *
     * @param string $source The source.
     * @return bool
     */
    private static function is_feed_source(string $source): bool {
        return str_starts_with($source, self::SOURCE_FEED_PREFIX);
    }

    /**
     * Trimmed label limited to 255 characters, or null when empty.
     *
     * @param string|null $label The label.
     * @return string|null
     */
    private static function clean_label(?string $label): ?string {
        $label = trim((string) $label);
        return $label === '' ? null : \core_text::substr($label, 0, 255);
    }

    /**
     * A one-line description of a row for the config log.
     *
     * @param \stdClass $row The row.
     * @return string
     */
    private static function describe_row(\stdClass $row): string {
        return 'context=' . ($row->contextid === null ? 'site' : (int) $row->contextid)
            . ' date=' . $row->calendardate
            . ' kind=' . $row->kind
            . ' source=' . $row->source
            . ' label=' . ($row->label ?? '');
    }

    /**
     * Record a row change in the config log (DESIGN amendment A3).
     *
     * @param int $id Row id.
     * @param string|null $oldvalue Previous description, null when created.
     * @param string|null $newvalue New description, null when deleted.
     * @return void
     */
    private static function log_row(int $id, ?string $oldvalue, ?string $newvalue): void {
        add_to_config_log('calendar:row:' . $id, $oldvalue, $newvalue, 'local_strathpenalty');
    }

    /**
     * The current user id, 0 in CLI and cron without a user.
     *
     * @return int
     */
    private static function current_user_id(): int {
        global $USER;
        return (int) ($USER->id ?? 0);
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
