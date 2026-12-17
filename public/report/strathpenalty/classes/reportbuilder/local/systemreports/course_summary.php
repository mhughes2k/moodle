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
use core_reportbuilder\local\entities\user;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\report\column;
use core_reportbuilder\system_report;
use local_strathpenalty\local\identity\anonymity;
use report_strathpenalty\local\lateness;
use report_strathpenalty\local\submission_rows;
use report_strathpenalty\output\line_list;

/**
 * Course view of the late submission report (course context; D3): one row per user enrolled in the course, with
 * the number of late attempts in this course only (computed, not sortable; decision I-9).
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_summary extends system_report {
    /** @var string Name of the annotated entity holding the computed columns. */
    private const ENTITY = 'lateness';

    #[\Override]
    protected function initialise(): void {
        $courseid = (int) $this->get_context()->instanceid;
        // Blind-marked assignments the viewer may not de-anonymise are left out of the count and the list (ticket 29).
        $hiddenassignids = anonymity::hidden_assign_ids(null, [$courseid]);

        $userentity = new user();
        $useralias = $userentity->get_table_alias('user');
        $this->set_main_table('user', $useralias);
        $this->add_entity($userentity);
        $this->annotate_entity(self::ENTITY, new lang_string('entity_late_submission', 'report_strathpenalty'));

        [$enrolalias, $userenrolalias] = database::generate_aliases(2);
        [$courseparam, $deletedparam] = database::generate_param_names(2);
        $this->add_base_condition_sql(
            "{$useralias}.deleted = :{$deletedparam}
             AND EXISTS (SELECT 1
                           FROM {user_enrolments} {$userenrolalias}
                           JOIN {enrol} {$enrolalias} ON {$enrolalias}.id = {$userenrolalias}.enrolid
                          WHERE {$userenrolalias}.userid = {$useralias}.id AND {$enrolalias}.courseid = :{$courseparam})",
            [$courseparam => $courseid, $deletedparam => 0]
        );
        $this->add_base_fields("{$useralias}.id");

        $this->add_name_column($useralias, $courseid);
        $this->add_column((new column('latecount', new lang_string('col_latecount', 'report_strathpenalty'), self::ENTITY))
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$useralias}.id", 'userid')
            ->add_callback(static function (?int $userid) use ($courseid, $hiddenassignids): string {
                return $userid ? (string) lateness::late_attempts_in_course($userid, $courseid, $hiddenassignids) : '';
            }));
        $this->add_assignments_column($useralias, $courseid, $hiddenassignids);
        $this->set_initial_sort_column(self::ENTITY . ':name', SORT_ASC);

        $this->add_filter_from_entity('user:fullname');
        $this->set_downloadable(true, get_string('pluginname', 'report_strathpenalty'));
    }

    #[\Override]
    protected function can_view(): bool {
        return has_capability('local/strathpenalty:viewlatesubmissionreport', $this->get_context());
    }

    /**
     * Full name column linked per D3.
     *
     * @param string $useralias Alias of the user table.
     * @param int $courseid The course id.
     * @return void
     */
    private function add_name_column(string $useralias, int $courseid): void {
        $namefields = user::get_name_fields_select($useralias);
        $this->add_column((new column('name', new lang_string('col_name', 'report_strathpenalty'), self::ENTITY))
            ->add_field("{$useralias}.id", 'userid')
            ->add_fields($namefields)
            ->set_is_sortable(true, explode(', ', $namefields))
            ->add_callback(static function ($value, \stdClass $row) use ($courseid): string {
                foreach (\core_user\fields::get_name_fields() as $namefield) {
                    $row->{$namefield} = $row->{$namefield} ?? '';
                }
                $url = submission_rows::user_url((int) $row->userid, $courseid);
                return \html_writer::link($url, s(fullname($row)));
            }));
    }

    /**
     * Links to each affected assignment's activity view (plain name where the viewer may not open it).
     *
     * @param string $useralias Alias of the user table.
     * @param int $courseid The course id.
     * @param int[] $hiddenassignids Assignments left out while they hide identities from the viewer (ticket 29).
     * @return void
     */
    private function add_assignments_column(string $useralias, int $courseid, array $hiddenassignids): void {
        $this->add_column((new column(
            'assignments',
            new lang_string('col_assignments', 'report_strathpenalty'),
            self::ENTITY
        ))
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$useralias}.id", 'userid')
            ->add_callback(static function (?int $userid) use ($courseid, $hiddenassignids): string {
                global $OUTPUT;
                if (!$userid) {
                    return '';
                }
                // Course modules of the course's assignments, keyed by assignment id.
                $instances = get_fast_modinfo($courseid)->get_instances_of('assign');
                $list = new line_list('strathpenalty-assignments');
                foreach (array_keys(lateness::late_assignments_in_course($userid, $courseid, $hiddenassignids)) as $assignid) {
                    $cm = $instances[$assignid] ?? null;
                    if ($cm === null) {
                        continue;
                    }
                    $modulecontext = \context_module::instance($cm->id);
                    $url = has_capability('local/strathpenalty:viewlatesubmissionreport', $modulecontext)
                        ? new \moodle_url('/report/strathpenalty/index.php', ['contextid' => $modulecontext->id])
                        : null;
                    $list->add($cm->get_formatted_name(), $url);
                }
                return $list->is_empty() ? '' : $OUTPUT->render($list);
            }));
    }
}
