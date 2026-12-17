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

namespace report_strathpenalty\reportbuilder\local\systemreports;

use core\lang_string;
use core_reportbuilder\local\entities\course;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\report\column;
use core_reportbuilder\system_report;
use local_strathpenalty\local\identity\anonymity;
use report_strathpenalty\local\submission_columns;
use report_strathpenalty\local\submission_rows;

/**
 * Cross-course view of one user's submissions (system context, parameter userid; D3).
 *
 * Rows: the user's own submitted attempts and their team's submitted attempts on assignments with Grade penalty on,
 * prefiltered in SQL to a superset of the late ones (submitted after the earliest due date that can apply; decision
 * I-9). A row on time thanks to an extension shows "No penalty". No actions.
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class user_submissions extends system_report {
    /** @var string Name of the annotated entity holding the submission columns. */
    private const ENTITY = 'submission';

    #[\Override]
    protected function initialise(): void {
        $userid = (int) $this->get_parameter('userid', 0, PARAM_INT);
        $rows = new submission_rows();

        [$submissionalias, $assignalias] = database::generate_aliases(2);
        $this->set_main_table('assign_submission', $submissionalias);
        $this->add_join("JOIN {assign} {$assignalias} ON {$assignalias}.id = {$submissionalias}.assignment");
        $this->annotate_entity(self::ENTITY, new lang_string('entity_submission', 'report_strathpenalty'));
        [$where, $params] = $this->get_rows_condition($submissionalias, $assignalias, $userid);
        $this->add_base_condition_sql($where, $params);
        // Blind-marked assignments the viewer may not de-anonymise are left out, each checked in its own module context
        // whatever the viewer's system capability (ticket 29).
        $hiddenassignids = anonymity::hidden_assign_ids(null, $this->get_candidate_course_ids($userid));
        if ($hiddenassignids) {
            global $DB;
            [$notinsql, $notinparams] = $DB->get_in_or_equal($hiddenassignids, SQL_PARAMS_NAMED,
                database::generate_param_name() . '_', false);
            $this->add_base_condition_sql("{$assignalias}.id {$notinsql}", $notinparams);
        }
        $this->add_base_fields("{$submissionalias}.id");

        $courseentity = new course();
        $coursealias = $courseentity->get_table_alias('course');
        $this->add_entity($courseentity->add_join("JOIN {course} {$coursealias} ON {$coursealias}.id = {$assignalias}.course"));

        $columns = new submission_columns(self::ENTITY, $submissionalias, $rows);
        $this->add_column_from_entity('course:coursefullnamewithlink');
        $this->add_assignment_column($assignalias);
        $this->add_column($columns->group());
        $this->add_column($columns->submission_time());
        $this->add_column($columns->due_date());
        $this->add_column($columns->band());
        $this->add_column($columns->marks_deducted($userid));
        $this->add_column($columns->excircs());
        $this->set_initial_sort_column(self::ENTITY . ':submissiontime', SORT_DESC);

        $this->add_filter_from_entity('course:fullname');
        $this->set_downloadable(true, get_string('pluginname', 'report_strathpenalty'));
    }

    #[\Override]
    protected function can_view(): bool {
        return has_capability('local/strathpenalty:viewalllatesubmissionreports', \context_system::instance());
    }

    /**
     * Courses whose assignments can have rows for the user: courses the user is enrolled in (team rows need enrolment or
     * group membership) and courses with the user's own submissions.
     *
     * @param int $userid The user shown.
     * @return int[] Course ids.
     */
    private function get_candidate_course_ids(int $userid): array {
        global $DB;
        $courseids = array_map('intval', array_keys(enrol_get_all_users_courses($userid, false, 'id')));
        $owncourses = $DB->get_fieldset_sql(
            "SELECT DISTINCT a.course
               FROM {assign_submission} s
               JOIN {assign} a ON a.id = s.assignment
              WHERE s.userid = :userid",
            ['userid' => $userid]
        );
        return array_values(array_unique(array_merge($courseids, array_map('intval', $owncourses))));
    }

    /**
     * SQL condition selecting the user's own and team submitted attempts that may be late.
     *
     * @param string $submissionalias Alias of the assign_submission table.
     * @param string $assignalias Alias of the assign table.
     * @param int $userid The user shown.
     * @return array{0: string, 1: array} Where clause and parameters.
     */
    private function get_rows_condition(string $submissionalias, string $assignalias, int $userid): array {
        [$memberalias, $nogroupmemberalias, $nogroupalias, $groupingalias, $groupinggroupalias, $enrolalias,
            $userenrolalias, $overridealias] = database::generate_aliases(8);
        [$ownparam, $memberparam, $enrolparam, $nogroupparam, $statusparam, $penaltyparam] =
            database::generate_param_names(6);
        $where = "{$assignalias}.gradepenalty = :{$penaltyparam}
              AND {$submissionalias}.status = :{$statusparam}
              AND ({$submissionalias}.userid = :{$ownparam}
                   OR ({$submissionalias}.userid = 0 AND {$assignalias}.teamsubmission = 1 AND {$submissionalias}.groupid > 0
                       AND {$submissionalias}.groupid IN (SELECT {$memberalias}.groupid
                                              FROM {groups_members} {$memberalias}
                                             WHERE {$memberalias}.userid = :{$memberparam})
                       AND ({$assignalias}.teamsubmissiongroupingid = 0
                            OR {$submissionalias}.groupid IN (SELECT {$groupingalias}.groupid
                                                  FROM {groupings_groups} {$groupingalias}
                                                 WHERE {$groupingalias}.groupingid = {$assignalias}.teamsubmissiongroupingid)))
                   OR ({$submissionalias}.userid = 0 AND {$assignalias}.teamsubmission = 1 AND {$submissionalias}.groupid = 0
                       AND EXISTS (SELECT 1
                                     FROM {user_enrolments} {$userenrolalias}
                                     JOIN {enrol} {$enrolalias} ON {$enrolalias}.id = {$userenrolalias}.enrolid
                                    WHERE {$userenrolalias}.userid = :{$enrolparam}
                                      AND {$enrolalias}.courseid = {$assignalias}.course)
                       AND NOT EXISTS (SELECT 1
                                         FROM {groups_members} {$nogroupmemberalias}
                                         JOIN {groups} {$nogroupalias} ON {$nogroupalias}.id = {$nogroupmemberalias}.groupid
                                        WHERE {$nogroupmemberalias}.userid = :{$nogroupparam}
                                          AND {$nogroupalias}.courseid = {$assignalias}.course
                                          AND ({$assignalias}.teamsubmissiongroupingid = 0
                                               OR {$nogroupalias}.id IN (
                                                   SELECT {$groupinggroupalias}.groupid
                                                     FROM {groupings_groups} {$groupinggroupalias}
                                                    WHERE {$groupinggroupalias}.groupingid =
                                                          {$assignalias}.teamsubmissiongroupingid)))))
              AND {$submissionalias}.timemodified > COALESCE((SELECT MIN({$overridealias}.duedate)
                                                  FROM {assign_overrides} {$overridealias}
                                                 WHERE {$overridealias}.assignid = {$assignalias}.id
                                                   AND {$overridealias}.duedate > 0
                                                   AND {$overridealias}.duedate < {$assignalias}.duedate), {$assignalias}.duedate)";
        $params = [
            $penaltyparam => 1,
            $statusparam => 'submitted',
            $ownparam => $userid,
            $memberparam => $userid,
            $enrolparam => $userid,
            $nogroupparam => $userid,
        ];
        return [$where, $params];
    }

    /**
     * Assignment column, linked to its activity view where the viewer may open it.
     *
     * @param string $assignalias Alias of the assign table.
     * @return void
     */
    private function add_assignment_column(string $assignalias): void {
        $this->add_column((new column('assignment', new lang_string('col_assignment', 'report_strathpenalty'), self::ENTITY))
            ->add_field("{$assignalias}.name")
            ->add_field("{$assignalias}.id", 'assignid')
            ->add_field("{$assignalias}.course", 'courseid')
            ->set_is_sortable(true, ["{$assignalias}.name"])
            ->add_callback(static function (?string $name, \stdClass $row): string {
                if ($name === null) {
                    return '';
                }
                $cm = get_fast_modinfo((int) $row->courseid)->get_instances_of('assign')[(int) $row->assignid] ?? null;
                if ($cm === null) {
                    return format_string($name);
                }
                $modulecontext = \context_module::instance($cm->id);
                $formattedname = format_string($name, true, ['context' => $modulecontext]);
                if (!has_capability('local/strathpenalty:viewlatesubmissionreport', $modulecontext)) {
                    return $formattedname;
                }
                $url = new \moodle_url('/report/strathpenalty/index.php', ['contextid' => $modulecontext->id]);
                return \html_writer::link($url, $formattedname);
            }));
    }
}
