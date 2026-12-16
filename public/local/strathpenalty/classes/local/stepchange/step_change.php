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
 * The step change from strathlate to the core grade penalty.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\local\stepchange;

use local_strathpenalty\local\category\category_api;

/**
 * Switches Grade penalty on for in-scope assignments, carrying strathlate's opt-outs forward (DESIGN 9.2; tickets 14-16).
 *
 * Dry run unless constructed with `$execute = true`; idempotent and re-runnable. Logs nothing in Moodle (amendment A3):
 * the CLI output and the manifest CSV are the record.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class step_change {
    /** @var string Action: Grade penalty switched on by this run. */
    public const ACTION_SWITCHED_ON = 'switchedon';

    /** @var string Action: opted out of strathlate, Grade penalty left unchanged. */
    public const ACTION_OPTED_OUT = 'optedout';

    /** @var string Action: Grade penalty was already on. */
    public const ACTION_ALREADY_ON = 'alreadyon';

    /** @var string[] Manifest CSV columns, in order. */
    public const MANIFEST_COLUMNS = [
        'assignid',
        'cmid',
        'courseid',
        'courseshortname',
        'assignmentname',
        'duedate',
        'previousgradepenalty',
        'action',
    ];

    /**
     * Constructor.
     *
     * @param int $duefrom Assignments due at or after this timestamp are in scope (local midnight of --due-from).
     * @param bool $execute Whether to make changes (false = dry run).
     * @param string|null $manifestpath Where to write the manifest on execute; null = the default path in dataroot.
     */
    public function __construct(
        /** @var int Assignments due at or after this timestamp are in scope. */
        private readonly int $duefrom,
        /** @var bool Whether to make changes. */
        private readonly bool $execute,
        /** @var string|null Manifest path, null for the default. */
        private readonly ?string $manifestpath = null,
    ) {
    }

    /**
     * Whether strathlate's configuration is still readable.
     *
     * @return bool
     */
    public static function strathlate_present(): bool {
        return get_config('assignsubmission_strathlate', 'version') !== false;
    }

    /**
     * The strathlate exceptional circumstances reasons: trimmed, non-empty lines, unique case-insensitively (first wins).
     *
     * @return string[]
     */
    public static function strathlate_reasons(): array {
        $setting = get_config('assignsubmission_strathlate', 'exceptionalcircumstancereasons');
        if ($setting === false || $setting === null) {
            return [];
        }
        $reasons = [];
        foreach (preg_split('/\R/', (string) $setting) as $line) {
            $line = trim($line);
            $key = \core_text::strtolower($line);
            if ($line === '' || array_key_exists($key, $reasons)) {
                continue;
            }
            $reasons[$key] = $line;
        }
        return array_values($reasons);
    }

    /**
     * The default manifest path for a run at the current time.
     *
     * @return string
     */
    public static function default_manifest_path(): string {
        global $CFG;
        $now = \core\di::get(\core\clock::class)->time();
        $stamp = (new \DateTimeImmutable('@' . $now))->setTimezone(\core_date::get_server_timezone_object())->format('YmdHis');
        return $CFG->dataroot . '/local_strathpenalty/stepchange/manifest-' . $stamp . '.csv';
    }

    /**
     * Runs (or simulates) the whole step.
     *
     * @return array Summary with keys: strathlatepresent (bool), switchedon, optedout, alreadyon, marked,
     *     categoriescreated (ints), categories (string[] names created or to create), conflicts (int[] assign ids),
     *     manifest (string path written, '' on a dry run or when nothing was written), rows (array[] manifest rows).
     */
    public function run(): array {
        global $DB;
        $result = [
            'strathlatepresent' => self::strathlate_present(),
            'switchedon' => 0,
            'optedout' => 0,
            'alreadyon' => 0,
            'marked' => 0,
            'categoriescreated' => 0,
            'categories' => [],
            'conflicts' => [],
            'manifest' => '',
            'rows' => [],
        ];

        if (!$result['strathlatepresent']) {
            // Decision I-11: only the cut-off is stored; nothing is switched, marked or created.
            if ($this->execute) {
                late_restore::set_cutoff($this->duefrom);
            }
            return $result;
        }

        // Categories from the strathlate reasons.
        foreach (self::strathlate_reasons() as $reason) {
            if (category_api::find_by_name($reason) !== null) {
                continue;
            }
            if ($this->execute) {
                category_api::create($reason, true);
            }
            $result['categories'][] = $reason;
        }
        $result['categoriescreated'] = count($result['categories']);

        // Assignments in scope and their strathlate opt-out.
        [$optouts, $result['conflicts']] = $this->load_optouts();
        $assignments = $this->load_assignments();
        $coursestorebuild = [];
        foreach ($assignments as $assignment) {
            $previous = (int) $assignment->gradepenalty;
            if (!empty($optouts[$assignment->id])) {
                $action = self::ACTION_OPTED_OUT;
            } else if ($previous === 1) {
                $action = self::ACTION_ALREADY_ON;
            } else {
                $action = self::ACTION_SWITCHED_ON;
            }
            $result[$action]++;
            if ($this->execute) {
                if ($action === self::ACTION_SWITCHED_ON) {
                    $DB->set_field('assign', 'gradepenalty', 1, ['id' => $assignment->id]);
                    $coursestorebuild[(int) $assignment->course] = true;
                }
                late_restore::mark_decided((int) $assignment->id);
            }
            $result['marked']++;
            $result['rows'][] = [
                'assignid' => (int) $assignment->id,
                'cmid' => (int) $assignment->cmid,
                'courseid' => (int) $assignment->course,
                'courseshortname' => (string) $assignment->shortname,
                'assignmentname' => (string) $assignment->name,
                'duedate' => (int) $assignment->duedate,
                'previousgradepenalty' => $previous,
                'action' => $action,
            ];
        }
        foreach (array_keys($coursestorebuild) as $courseid) {
            rebuild_course_cache($courseid, true);
        }

        if ($this->execute) {
            late_restore::set_cutoff($this->duefrom);
            $path = $this->manifestpath ?? self::default_manifest_path();
            $this->write_manifest($path, $result['rows']);
            $result['manifest'] = $path;
        }
        return $result;
    }

    /**
     * Writes the manifest CSV (execute only).
     *
     * @param string $path File path; its directory is created when missing.
     * @param array $rows Rows keyed by the MANIFEST_COLUMNS.
     * @return void
     * @throws \moodle_exception When the file cannot be written.
     */
    public function write_manifest(string $path, array $rows): void {
        if (!$this->execute) {
            return;
        }
        $directory = dirname($path);
        $handle = check_dir_exists($directory, true, true) ? fopen($path, 'w') : false;
        if ($handle === false) {
            throw new \moodle_exception('stepchange_error_manifestunwritable', 'local_strathpenalty', '', $path);
        }
        fputcsv($handle, self::MANIFEST_COLUMNS, ',', '"', '');
        foreach ($rows as $row) {
            $line = [];
            foreach (self::MANIFEST_COLUMNS as $column) {
                $line[] = $row[$column] ?? '';
            }
            fputcsv($handle, $line, ',', '"', '');
        }
        fclose($handle);
    }

    /**
     * Reads a manifest and sets Grade penalty off for the rows this step switched on.
     *
     * Only assignments that still exist and still have Grade penalty on are counted (and changed on execute).
     *
     * @param string $path The manifest CSV.
     * @param bool $execute Whether to make changes (false = dry run).
     * @return int The number of assignments switched off (or that would be).
     * @throws \moodle_exception When the manifest cannot be read or is not a step-change manifest.
     */
    public static function rollback(string $path, bool $execute): int {
        global $DB;
        $handle = is_readable($path) ? fopen($path, 'r') : false;
        if ($handle === false) {
            throw new \moodle_exception('stepchange_error_manifestunreadable', 'local_strathpenalty', '', $path);
        }
        $header = fgetcsv($handle, null, ',', '"', '');
        if ($header !== self::MANIFEST_COLUMNS) {
            fclose($handle);
            throw new \moodle_exception('stepchange_error_manifestinvalid', 'local_strathpenalty', '', $path);
        }
        $assignids = [];
        $line = fgetcsv($handle, null, ',', '"', '');
        while ($line !== false) {
            if (count($line) === count(self::MANIFEST_COLUMNS)) {
                $row = array_combine(self::MANIFEST_COLUMNS, $line);
                if ($row['action'] === self::ACTION_SWITCHED_ON && (int) $row['assignid'] > 0) {
                    $assignids[(int) $row['assignid']] = true;
                }
            }
            $line = fgetcsv($handle, null, ',', '"', '');
        }
        fclose($handle);

        $count = 0;
        $coursestorebuild = [];
        foreach (array_keys($assignids) as $assignid) {
            $assignment = $DB->get_record('assign', ['id' => $assignid], 'id, course, gradepenalty');
            if (!$assignment || (int) $assignment->gradepenalty !== 1) {
                continue;
            }
            $count++;
            if ($execute) {
                $DB->set_field('assign', 'gradepenalty', 0, ['id' => $assignid]);
                $coursestorebuild[(int) $assignment->course] = true;
            }
        }
        foreach (array_keys($coursestorebuild) as $courseid) {
            rebuild_course_cache($courseid, true);
        }
        return $count;
    }

    /**
     * The in-scope assignments: due at or after the cut-off, with a due date and a point grade.
     *
     * @return \stdClass[] Rows with id, course, name, duedate, gradepenalty, cmid, shortname.
     */
    private function load_assignments(): array {
        global $DB;
        $sql = "SELECT a.id, a.course, a.name, a.duedate, a.gradepenalty, COALESCE(cm.id, 0) AS cmid, c.shortname
                  FROM {assign} a
                  JOIN {course} c ON c.id = a.course
                  JOIN {modules} m ON m.name = :modulename
             LEFT JOIN {course_modules} cm ON cm.instance = a.id AND cm.module = m.id
                 WHERE a.duedate >= :duefrom AND a.duedate > 0 AND a.grade > 0
              ORDER BY a.course, a.id";
        return $DB->get_records_sql($sql, ['modulename' => 'assign', 'duefrom' => $this->duefrom]);
    }

    /**
     * The strathlate opt-out of each in-scope assignment (lowest-id row wins) and the conflicting duplicates.
     *
     * @return array [array<int, bool> $optouts assignid => opted out, int[] $conflicts assign ids with differing rows]
     */
    private function load_optouts(): array {
        global $DB;
        $sql = "SELECT apc.id, apc.assignment, apc.value
                  FROM {assign_plugin_config} apc
                  JOIN {assign} a ON a.id = apc.assignment
                 WHERE apc.subtype = :subtype AND apc.plugin = :plugin AND apc.name = :name
                       AND a.duedate >= :duefrom AND a.duedate > 0 AND a.grade > 0
              ORDER BY apc.assignment, apc.id";
        $params = [
            'subtype' => 'assignsubmission',
            'plugin' => 'strathlate',
            'name' => 'optout',
            'duefrom' => $this->duefrom,
        ];
        $optouts = [];
        $values = [];
        $records = $DB->get_recordset_sql($sql, $params);
        foreach ($records as $record) {
            $assignid = (int) $record->assignment;
            $value = trim((string) $record->value);
            if (!array_key_exists($assignid, $optouts)) {
                $optouts[$assignid] = $value === '1';
            }
            $values[$assignid][$value] = true;
        }
        $records->close();
        $conflicts = [];
        foreach ($values as $assignid => $distinct) {
            if (count($distinct) > 1) {
                $conflicts[] = $assignid;
            }
        }
        return [$optouts, $conflicts];
    }
}
