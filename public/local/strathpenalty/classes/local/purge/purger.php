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
 * Minimisation (purge) of exceptional circumstances records.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\local\purge;

use local_strathpenalty\event\exceptional_circumstances_purged;

/**
 * Minimises exceptional circumstances records in a scope (DESIGN 9.1; ticket 13 decisions 3-4; I-12, I-13).
 *
 * A purged row loses the identities of the people who acted on it (granter, reviser, and the claiming member of a team)
 * and its dates are coarsened to local midnight. What the penalty calculation needs (assignment, submission, student or
 * group, due date, category, source and revoked state) is kept, so a recalculation gives the same penalty. Snapshots are
 * never touched. Purge is idempotent: rows with `timepurged` set are skipped.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class purger {
    /** @var int Rows updated per batch (one transaction per batch). */
    public const BATCH_SIZE = 500;

    /** @var string[] Option keys holding ids. */
    private const ID_OPTIONS = ['contextid', 'courseid', 'categoryid', 'cmid'];

    /** @var string[] Option keys holding timestamps. */
    private const TIME_OPTIONS = ['endedbefore', 'createdbefore'];

    /** @var array<string, int|bool|null> The normalised options. */
    private array $options;

    /**
     * Constructor.
     *
     * @param array $options keys: contextid, courseid, categoryid, cmid, endedbefore (int timestamp), createdbefore (int
     *     timestamp), all (bool). At least one scope option is required; scopes combine with AND.
     * @throws \coding_exception When no scope is given or a value is invalid.
     */
    public function __construct(array $options) {
        $normalised = [];
        foreach (array_merge(self::ID_OPTIONS, self::TIME_OPTIONS) as $key) {
            if (isset($options[$key]) && $options[$key] !== '' && $options[$key] !== false) {
                $value = (int) $options[$key];
                if ($value <= 0) {
                    throw new \coding_exception("The purge option '{$key}' must be a positive integer.");
                }
                $normalised[$key] = $value;
            } else {
                $normalised[$key] = null;
            }
        }
        $normalised['all'] = !empty($options['all']);
        $hasscope = $normalised['all'];
        foreach (array_merge(self::ID_OPTIONS, self::TIME_OPTIONS) as $key) {
            $hasscope = $hasscope || $normalised[$key] !== null;
        }
        if (!$hasscope) {
            throw new \coding_exception('At least one purge scope option is required.');
        }
        if ($normalised['contextid'] !== null) {
            // Throws when the context does not exist.
            \context::instance_by_id($normalised['contextid'], MUST_EXIST);
        }
        $this->options = $normalised;
    }

    /**
     * Count the rows that would be purged, per course.
     *
     * @return array<int, int> courseid => count of rows not yet purged and in scope, ordered by course id.
     */
    public function count_by_course(): array {
        global $DB;
        [$where, $params] = $this->scope_sql();
        $sql = "SELECT a.course, COUNT(e.id) AS numrecords
                  FROM {local_strathpenalty_excircs} e
                  JOIN {assign} a ON a.id = e.assignid
                  JOIN {course} c ON c.id = a.course
                 WHERE {$where}
              GROUP BY a.course
              ORDER BY a.course";
        $counts = [];
        foreach ($DB->get_records_sql_menu($sql, $params) as $courseid => $count) {
            $counts[(int) $courseid] = (int) $count;
        }
        return $counts;
    }

    /**
     * Purge the rows in scope in batches of BATCH_SIZE per course, triggering one event per course.
     *
     * @return array<int, int> courseid => number of rows purged.
     */
    public function execute(): array {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $timezone = \core_date::get_server_timezone_object();
        $scope = $this->describe_scope();
        $results = [];
        foreach (array_keys($this->count_by_course()) as $courseid) {
            [$where, $params] = $this->scope_sql();
            $params['purgecourseid'] = $courseid;
            $sql = "SELECT e.*
                      FROM {local_strathpenalty_excircs} e
                      JOIN {assign} a ON a.id = e.assignid
                      JOIN {course} c ON c.id = a.course
                     WHERE {$where} AND a.course = :purgecourseid
                  ORDER BY e.id";
            $count = 0;
            // Purged rows leave the scope (timepurged is set), so each query returns the next batch.
            $batch = $DB->get_records_sql($sql, $params, 0, self::BATCH_SIZE);
            while ($batch) {
                $transaction = $DB->start_delegated_transaction();
                foreach ($batch as $record) {
                    $DB->update_record('local_strathpenalty_excircs', self::minimise($record, $now, $timezone));
                    $count++;
                }
                $transaction->allow_commit();
                $batch = $DB->get_records_sql($sql, $params, 0, self::BATCH_SIZE);
            }
            $results[$courseid] = $count;
            $context = \context_course::instance($courseid, IGNORE_MISSING);
            if ($count > 0 && $context) {
                exceptional_circumstances_purged::create_for_course($context, $count, $scope)->trigger();
            }
        }
        return $results;
    }

    /**
     * A one-line, plain English summary of the scope (used in CLI output and the purge event).
     *
     * @return string
     */
    public function describe_scope(): string {
        $parts = [];
        $labels = [
            'contextid' => 'context',
            'courseid' => 'course',
            'categoryid' => 'category',
            'cmid' => 'cmid',
        ];
        foreach ($labels as $key => $label) {
            if ($this->options[$key] !== null) {
                $parts[] = "{$label}={$this->options[$key]}";
            }
        }
        $timezone = \core_date::get_server_timezone_object();
        $timelabels = ['endedbefore' => 'ended-before', 'createdbefore' => 'created-before'];
        foreach ($timelabels as $key => $label) {
            if ($this->options[$key] !== null) {
                $date = (new \DateTimeImmutable('@' . $this->options[$key]))->setTimezone($timezone)->format('Y-m-d');
                $parts[] = "{$label}={$date}";
            }
        }
        if ($this->options['all']) {
            $parts[] = 'all';
        }
        return implode(' ', $parts);
    }

    /**
     * Build the WHERE clause for the scope. Expects aliases e (excircs), a (assign) and c (course).
     *
     * @return array [string $where, array $params]
     */
    private function scope_sql(): array {
        global $DB;
        $conditions = ['e.timepurged IS NULL'];
        $params = [];
        if ($this->options['courseid'] !== null) {
            $conditions[] = 'a.course = :courseid';
            $params['courseid'] = $this->options['courseid'];
        }
        if ($this->options['endedbefore'] !== null) {
            $conditions[] = 'c.enddate > 0 AND c.enddate < :endedbefore';
            $params['endedbefore'] = $this->options['endedbefore'];
        }
        if ($this->options['createdbefore'] !== null) {
            $conditions[] = 'e.timecreated < :createdbefore';
            $params['createdbefore'] = $this->options['createdbefore'];
        }
        $cmconditions = [];
        if ($this->options['cmid'] !== null) {
            $cmconditions[] = 'cm.id = :cmid';
            $params['cmid'] = $this->options['cmid'];
        }
        $contextids = [];
        if ($this->options['contextid'] !== null) {
            $contextids['ctx'] = $this->options['contextid'];
        }
        if ($this->options['categoryid'] !== null) {
            $categorycontext = \context_coursecat::instance($this->options['categoryid'], IGNORE_MISSING);
            // An unknown category matches nothing.
            $contextids['cat'] = $categorycontext ? (int) $categorycontext->id : -1;
        }
        foreach ($contextids as $prefix => $contextid) {
            $context = $contextid > 0 ? \context::instance_by_id($contextid, IGNORE_MISSING) : false;
            if (!$context) {
                $cmconditions[] = '1 = 0';
                continue;
            }
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                continue;
            }
            $cmconditions[] = "(ctx.id = :{$prefix}id OR " . $DB->sql_like('ctx.path', ":{$prefix}path") . ')';
            $params["{$prefix}id"] = $context->id;
            $params["{$prefix}path"] = $context->path . '/%';
        }
        if ($cmconditions) {
            $conditions[] = "EXISTS (
                SELECT 1
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                  JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :modulelevel
                 WHERE cm.instance = a.id AND " . implode(' AND ', $cmconditions) . '
            )';
            $params['modulename'] = 'assign';
            $params['modulelevel'] = CONTEXT_MODULE;
        }
        return [implode(' AND ', $conditions), $params];
    }

    /**
     * The minimised version of one row (DESIGN 9.1).
     *
     * @param \stdClass $record The excircs row.
     * @param int $now The purge time.
     * @param \DateTimeZone $timezone The site timezone.
     * @return \stdClass The row to update.
     */
    private static function minimise(\stdClass $record, int $now, \DateTimeZone $timezone): \stdClass {
        $update = (object) [
            'id' => $record->id,
            'grantedby' => 0,
            'usermodified' => 0,
            'timecreated' => self::local_midnight((int) $record->timecreated, $timezone),
            'timemodified' => self::local_midnight((int) $record->timemodified, $timezone),
            'timepurged' => $now,
        ];
        if ($record->revokedby !== null) {
            $update->revokedby = 0;
        }
        if ($record->timegranted !== null) {
            $update->timegranted = self::local_midnight((int) $record->timegranted, $timezone);
        }
        if ($record->timerevoked !== null) {
            $update->timerevoked = self::local_midnight((int) $record->timerevoked, $timezone);
        }
        if ((int) $record->groupid > 0) {
            // Which team member claimed is audit trail (ticket 13 decision 3); on individual rows it equals userid.
            $update->claimedby = 0;
        }
        return $update;
    }

    /**
     * Local midnight (site timezone) of the date of a timestamp.
     *
     * @param int $timestamp The timestamp.
     * @param \DateTimeZone $timezone The site timezone.
     * @return int
     */
    private static function local_midnight(int $timestamp, \DateTimeZone $timezone): int {
        if ($timestamp <= 0) {
            return $timestamp;
        }
        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone($timezone)->setTime(0, 0)->getTimestamp();
    }
}
