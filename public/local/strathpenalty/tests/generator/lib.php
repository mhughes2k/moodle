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
 * Data generator for local_strathpenalty (DESIGN 15.0).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_strathpenalty\local\calendar\working_day_calendar;

/**
 * Data generator for local_strathpenalty.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_strathpenalty_generator extends component_generator_base {
    /** @var int Number of categories created, for default names. */
    protected int $categorycount = 0;

    /**
     * Reset the generator state between tests.
     *
     * @return void
     */
    #[\Override]
    public function reset() {
        $this->categorycount = 0;
    }

    /**
     * Current time from the clock.
     *
     * @return int
     */
    protected function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }

    /**
     * Create an exceptional circumstances category.
     *
     * @param array $record Field values; defaults: name 'Category N', visible 1, sortorder max + 1.
     * @return stdClass The inserted record.
     */
    public function create_category(array $record = []): stdClass {
        global $DB;
        $this->categorycount++;
        $now = $this->now();
        $maxsortorder = $DB->get_field_sql('SELECT MAX(sortorder) FROM {local_strathpenalty_category}');
        $record = (object) array_merge([
            'name' => 'Category ' . $this->categorycount,
            'visible' => 1,
            'sortorder' => $maxsortorder === null || $maxsortorder === false ? 0 : (int) $maxsortorder + 1,
            'timecreated' => $now,
            'timemodified' => $now,
            'usermodified' => 0,
        ], $record);
        $record->id = $DB->insert_record('local_strathpenalty_category', $record);
        return $record;
    }

    /**
     * Create an exceptional circumstances record.
     *
     * @param array $record Field values; submissionid and duedate are required.
     * @return stdClass The inserted record.
     * @throws coding_exception When a required field is missing.
     */
    public function create_excircs(array $record): stdClass {
        global $DB;
        foreach (['submissionid', 'duedate'] as $required) {
            if (!array_key_exists($required, $record)) {
                throw new coding_exception("create_excircs() requires '{$required}'.");
            }
        }
        $submission = $DB->get_record('assign_submission', ['id' => $record['submissionid']], '*', MUST_EXIST);
        $now = $this->now();
        $source = $record['source'] ?? 'claim';
        $record = (object) array_merge([
            'assignid' => (int) $submission->assignment,
            'userid' => (int) $submission->userid,
            'groupid' => (int) $submission->groupid,
            'categoryid' => null,
            'source' => $source,
            'claimedby' => $source === 'claim' ? (int) $submission->userid : 0,
            'grantedby' => 0,
            'timegranted' => null,
            'revokedby' => null,
            'timerevoked' => null,
            'timepurged' => null,
            'timecreated' => $now,
            'timemodified' => $now,
            'usermodified' => 0,
        ], $record);
        $record->id = $DB->insert_record('local_strathpenalty_excircs', $record);
        return $record;
    }

    /**
     * Create a snapshot.
     *
     * @param array $record Field values; assignid, userid and submissionid are required.
     * @return stdClass The inserted record.
     * @throws coding_exception When a required field is missing.
     */
    public function create_snapshot(array $record): stdClass {
        global $DB;
        foreach (['assignid', 'userid', 'submissionid'] as $required) {
            if (!array_key_exists($required, $record)) {
                throw new coding_exception("create_snapshot() requires '{$required}'.");
            }
        }
        $record = (object) array_merge([
            'attemptnumber' => 0,
            'duedate' => 0,
            'accurate' => 1,
            'submissiontime' => 0,
            'bandpercentage' => 0,
            'excircsid' => null,
            'gradebefore' => 0,
            'priorpenalty' => 0,
            'grademax' => 0,
            'gradepass' => 0,
            'deductedmark' => 0,
            'effectivepercent' => 0,
            'timecalculated' => $this->now(),
        ], $record);
        $record->id = $DB->insert_record('local_strathpenalty_snapshot', $record);
        return $record;
    }

    /**
     * Create a working-day calendar row and reset the calendar cache.
     *
     * @param array $record Field values; calendardate is required.
     * @return stdClass The inserted record.
     * @throws coding_exception When a required field is missing.
     */
    public function create_calendar_row(array $record): stdClass {
        global $DB;
        if (!array_key_exists('calendardate', $record)) {
            throw new coding_exception("create_calendar_row() requires 'calendardate'.");
        }
        $now = $this->now();
        $record = (object) array_merge([
            'contextid' => null,
            'kind' => 'closure',
            'source' => 'manual',
            'label' => null,
            'timecreated' => $now,
            'timemodified' => $now,
            'usermodified' => 0,
        ], $record);
        $record->id = $DB->insert_record('local_strathpenalty_calendar', $record);
        working_day_calendar::reset_cache();
        return $record;
    }

    /**
     * Create a feed sync state row.
     *
     * @param array $record Field values; name is required.
     * @return stdClass The inserted record.
     * @throws coding_exception When a required field is missing.
     */
    public function create_feed_state(array $record): stdClass {
        global $DB;
        if (!array_key_exists('name', $record)) {
            throw new coding_exception("create_feed_state() requires 'name'.");
        }
        $now = $this->now();
        $record = (object) array_merge([
            'lastattempt' => 0,
            'lastsuccess' => 0,
            'lasterror' => null,
            'numdates' => 0,
            'lastchanged' => null,
            'alerted' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ], $record);
        $record->id = $DB->insert_record('local_strathpenalty_feed', $record);
        return $record;
    }

    /**
     * Create a submission with a given submission time (Behat 'late submissions'; ticket 24 decision 2).
     *
     * The submission is made through mod_assign's generator, then its time is set, so scenarios can use gaps
     * relative to the due date that give the same band on any day.
     *
     * @param array $data cmid and userid required; submitted (timestamp, default now), onlinetext, status (default
     *     submitted).
     * @return stdClass The assign_submission row.
     */
    public function create_late_submission(array $data): stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        foreach (['cmid', 'userid'] as $required) {
            if (empty($data[$required])) {
                throw new coding_exception("create_late_submission() requires '{$required}'.");
            }
        }
        $status = $data['status'] ?? ASSIGN_SUBMISSION_STATUS_SUBMITTED;
        $this->datagenerator->get_plugin_generator('mod_assign')->create_submission([
            'cmid' => $data['cmid'],
            'userid' => $data['userid'],
            'onlinetext' => $data['onlinetext'] ?? 'Submitted work',
            'status' => $status,
        ]);
        $assign = $this->assign((int) $data['cmid']);
        if (!empty($assign->get_instance()->teamsubmission)) {
            $submission = $assign->get_group_submission((int) $data['userid'], 0, false);
        } else {
            $submission = $assign->get_user_submission((int) $data['userid'], false);
        }
        $submission->status = $status;
        $submission->timemodified = (int) ($data['submitted'] ?? $this->now());
        $DB->update_record('assign_submission', $submission);
        return $submission;
    }

    /**
     * Grade a student's latest attempt through assign::save_grade(), which pushes the grade to the gradebook, so core
     * applies the late penalty and the snapshot is written as in production (Behat 'grades').
     *
     * @param array $data cmid, userid and grade required; graderid (default admin), applytoall, workflowstate,
     *     addattempt, hidden (hide the grade in the gradebook), withoutsnapshot (delete the snapshot afterwards, as for a
     *     grade made before the port).
     * @return void
     */
    public function create_grade(array $data): void {
        global $DB, $USER;
        foreach (['cmid', 'userid'] as $required) {
            if (empty($data[$required])) {
                throw new coding_exception("create_grade() requires '{$required}'.");
            }
        }
        $assign = $this->assign((int) $data['cmid']);
        $previous = $USER;
        $grader = !empty($data['graderid']) ? \core_user::get_user((int) $data['graderid']) : get_admin();
        \core\session\manager::set_user($grader);
        try {
            $grade = (object) [
                'grade' => (float) $data['grade'],
                'attemptnumber' => -1,
                'applytoall' => (int) ($data['applytoall'] ?? 0),
                'addattempt' => (int) ($data['addattempt'] ?? 0),
            ];
            if (!empty($data['workflowstate'])) {
                $grade->workflowstate = $data['workflowstate'];
            }
            $assign->save_grade((int) $data['userid'], $grade);
            if (!empty($data['hidden'])) {
                $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign',
                    'iteminstance' => $assign->get_instance()->id, 'itemnumber' => 0,
                    'courseid' => $assign->get_course()->id]);
                $gradegrade = $item->get_grade((int) $data['userid'], false);
                $gradegrade->set_hidden(1);
            }
            if (!empty($data['withoutsnapshot'])) {
                $DB->delete_records('local_strathpenalty_snapshot', [
                    'assignid' => $assign->get_instance()->id,
                    'userid' => (int) $data['userid'],
                ]);
            }
        } finally {
            \core\session\manager::set_user($previous);
        }
    }

    /**
     * Record exceptional circumstances on a student's latest submission, keyed to its effective due date (Behat
     * 'exceptional circumstances').
     *
     * @param array $data cmid and userid required; source (claim or grant, default claim), category (name), granterid.
     * @return stdClass The inserted record.
     */
    public function create_excircs_for_user(array $data): stdClass {
        global $DB;
        $assign = $this->assign((int) $data['cmid']);
        if (!empty($assign->get_instance()->teamsubmission)) {
            $submission = $assign->get_group_submission((int) $data['userid'], 0, false);
        } else {
            $submission = $assign->get_user_submission((int) $data['userid'], false);
        }
        if (!$submission) {
            throw new coding_exception('create_excircs_for_user() needs a submission first.');
        }
        $source = $data['source'] ?? 'claim';
        $record = [
            'submissionid' => (int) $submission->id,
            'duedate' => \local_strathpenalty\local\scheme\due_date_resolver::for_submission($assign, $submission)->duedate,
            'source' => $source,
            'claimedby' => $source === 'claim' ? (int) $data['userid'] : 0,
        ];
        if (!empty($data['category'])) {
            $record['categoryid'] = (int) $DB->get_field('local_strathpenalty_category', 'id',
                ['name' => $data['category']], MUST_EXIST);
        }
        if ($source === 'grant') {
            $record['grantedby'] = (int) ($data['granterid'] ?? get_admin()->id);
            $record['timegranted'] = $this->now();
        }
        return $this->create_excircs($record);
    }

    /**
     * An assign instance for a course module id.
     *
     * @param int $cmid The course module id.
     * @return \assign
     */
    protected function assign(int $cmid): \assign {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'assign');
        return new \assign(\context_module::instance($cm->id), $cm, $course);
    }
}
