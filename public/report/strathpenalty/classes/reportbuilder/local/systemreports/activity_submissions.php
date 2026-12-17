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
use core_reportbuilder\local\filters\boolean_select;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\report\action;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use core_reportbuilder\system_report;
use local_strathpenalty\local\identity\anonymity;
use report_strathpenalty\local\submission_columns;
use report_strathpenalty\local\submission_rows;
use report_strathpenalty\reportbuilder\local\filters\submission_group;

/**
 * Activity view of the late submission report (module context; D3): one row per submitted attempt of the assignment.
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_submissions extends system_report {
    /** @var string Name of the annotated entity holding the submission columns. */
    private const ENTITY = 'submission';

    /** @var submission_rows Per-render computed values. */
    private submission_rows $rows;

    #[\Override]
    protected function initialise(): void {
        $context = $this->get_context();
        $cm = get_coursemodule_from_id('assign', $context->instanceid, 0, false, MUST_EXIST);
        $assignid = (int) $cm->instance;
        $courseid = (int) $cm->course;
        // Blind marking (ticket 29): participant numbers instead of names, and nothing that sorts or filters by name.
        $hidesidentity = anonymity::hides_identity($cm);
        $this->rows = new submission_rows();

        $submissionalias = database::generate_alias();
        $groupalias = database::generate_alias();
        $this->set_main_table('assign_submission', $submissionalias);
        $this->annotate_entity(self::ENTITY, new lang_string('entity_submission', 'report_strathpenalty'));

        [$assignparam, $statusparam] = database::generate_param_names(2);
        $this->add_base_condition_sql(
            "{$submissionalias}.assignment = :{$assignparam} AND {$submissionalias}.status = :{$statusparam}",
            [$assignparam => $assignid, $statusparam => 'submitted']
        );
        $this->add_base_fields("{$submissionalias}.id");

        $userentity = new user();
        $useralias = $userentity->get_table_alias('user');
        $userjoin = "LEFT JOIN {user} {$useralias} ON {$useralias}.id = {$submissionalias}.userid";
        $this->add_entity($userentity->add_join($userjoin));
        $groupjoin = "LEFT JOIN {groups} {$groupalias} ON {$groupalias}.id = {$submissionalias}.groupid";

        $columns = new submission_columns(self::ENTITY, $submissionalias, $this->rows);
        $this->add_name_column($useralias, $groupalias, $submissionalias, $userjoin, $groupjoin, $cm, $hidesidentity);
        $this->add_column($columns->group());
        $this->add_column($columns->attempt());
        $this->add_column($columns->submission_time());
        $this->add_column($columns->due_date());
        $this->add_column($columns->band());
        $this->add_column($columns->marks_deducted());
        $this->add_column($columns->excircs());
        $this->set_initial_sort_column(self::ENTITY . ':submissiontime', SORT_DESC);

        $this->add_filters_list($submissionalias, $courseid, $hidesidentity);
        $this->add_actions_list($context);

        $this->set_downloadable(true, get_string('pluginname', 'report_strathpenalty'));
    }

    #[\Override]
    protected function can_view(): bool {
        return has_capability('local/strathpenalty:viewlatesubmissionreport', $this->get_context());
    }

    /**
     * Name column: the user's full name, or the group name for team rows, linked per D3. While the assignment hides
     * identities from the viewer: the participant number, unlinked and not sortable (team rows keep the group name, as
     * in the grading table).
     *
     * @param string $useralias Alias of the user table.
     * @param string $groupalias Alias of the groups table.
     * @param string $submissionalias Alias of the assign_submission table.
     * @param string $userjoin Join to the user table.
     * @param string $groupjoin Join to the groups table.
     * @param \stdClass $cm The assignment's course module.
     * @param bool $hidesidentity Whether identities are hidden from the viewer (ticket 29).
     * @return void
     */
    private function add_name_column(
        string $useralias,
        string $groupalias,
        string $submissionalias,
        string $userjoin,
        string $groupjoin,
        \stdClass $cm,
        bool $hidesidentity
    ): void {
        $context = $this->get_context();
        $courseid = (int) $cm->course;
        $namefields = user::get_name_fields_select($useralias);
        $this->add_column((new column('name', new lang_string('col_name', 'report_strathpenalty'), self::ENTITY))
            ->add_joins([$userjoin, $groupjoin])
            ->add_field("{$submissionalias}.userid", 'submitterid')
            ->add_field("{$groupalias}.name", 'groupname')
            ->add_fields($namefields)
            ->set_is_sortable(!$hidesidentity, array_merge(explode(', ', $namefields), ["{$groupalias}.name"]))
            ->add_callback(static function ($value, \stdClass $row) use ($context, $cm, $courseid, $hidesidentity): string {
                if ((int) $row->submitterid === 0) {
                    return $row->groupname === null ? '' : format_string($row->groupname, true, ['context' => $context]);
                }
                if ($hidesidentity) {
                    return s(anonymity::anonymous_label($cm, (int) $row->submitterid));
                }
                foreach (\core_user\fields::get_name_fields() as $namefield) {
                    $row->{$namefield} = $row->{$namefield} ?? '';
                }
                $url = submission_rows::user_url((int) $row->submitterid, $courseid);
                return \html_writer::link($url, s(fullname($row)));
            }));
    }

    /**
     * Filters: full name (not while identities are hidden), group, submission time and "has exceptional circumstances".
     *
     * @param string $submissionalias Alias of the assign_submission table.
     * @param int $courseid The course id.
     * @param bool $hidesidentity Whether identities are hidden from the viewer (ticket 29).
     * @return void
     */
    private function add_filters_list(string $submissionalias, int $courseid, bool $hidesidentity): void {
        if (!$hidesidentity) {
            $this->add_filter_from_entity('user:fullname');
        }

        $context = $this->get_context();
        $this->add_filter((new filter(
            submission_group::class,
            'group',
            new lang_string('group'),
            self::ENTITY,
            "{$submissionalias}.id"
        ))->set_options_callback(static function () use ($courseid, $context): array {
            $options = [];
            foreach (groups_get_all_groups($courseid) as $group) {
                $options[(int) $group->id] = format_string($group->name, true, ['context' => $context]);
            }
            return $options;
        }));

        $this->add_filter(new filter(
            date::class,
            'submissiontime',
            new lang_string('col_submissiontime', 'report_strathpenalty'),
            self::ENTITY,
            "{$submissionalias}.timemodified"
        ));

        $excircsalias = database::generate_alias();
        $this->add_filter(new filter(
            boolean_select::class,
            'hasexcircs',
            new lang_string('filter_hasexcircs', 'report_strathpenalty'),
            self::ENTITY,
            "CASE WHEN EXISTS (SELECT 1 FROM {local_strathpenalty_excircs} {$excircsalias}
                                WHERE {$excircsalias}.submissionid = {$submissionalias}.id) THEN 1 ELSE 0 END"
        ));
    }

    /**
     * Row actions grant and revoke (T14), offered per get_active_for_submission() and the manage capability.
     *
     * @param \context $context The module context.
     * @return void
     */
    private function add_actions_list(\context $context): void {
        $rows = $this->rows;
        $canmanage = has_capability('local/strathpenalty:manageexceptionalcircumstances', $context);

        $this->add_action((new action(
            new \moodle_url('/report/strathpenalty/action.php', [
                'action' => 'grant',
                'contextid' => $context->id,
                'submissionid' => ':id',
            ]),
            new \pix_icon('t/approve', ''),
            ['data-action' => 'grant'],
            false,
            new lang_string('action_grant', 'report_strathpenalty')
        ))->add_callback(static function (\stdClass $row) use ($rows, $canmanage): bool {
            return $canmanage && $rows->get_submission((int) $row->id) !== null
                && $rows->get_active_excircs((int) $row->id) === null;
        }));

        $this->add_action((new action(
            new \moodle_url('/report/strathpenalty/action.php', [
                'action' => 'revoke',
                'contextid' => $context->id,
                'excircsid' => ':activeexcircsid',
            ]),
            new \pix_icon('t/delete', ''),
            ['data-action' => 'revoke'],
            false,
            new lang_string('action_revoke', 'report_strathpenalty')
        ))->add_callback(static function (\stdClass $row) use ($rows, $canmanage): bool {
            if (!$canmanage) {
                return false;
            }
            $active = $rows->get_active_excircs((int) $row->id);
            if ($active === null) {
                return false;
            }
            // The action works on a clone of the row: the placeholder is filled from this value.
            $row->activeexcircsid = $active->id;
            return true;
        }));
    }
}
