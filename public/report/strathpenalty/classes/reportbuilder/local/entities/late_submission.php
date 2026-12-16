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

namespace report_strathpenalty\reportbuilder\local\entities;

use core\lang_string;
use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\boolean_select;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\number;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use local_strathpenalty\local\penalty\prospective_status;
use local_strathpenalty\local\penalty\status_text;
use local_strathpenalty\local\scheme\effective_due_date;

/**
 * Late submission entity: one penalty breakdown snapshot with its assignment and gradebook grade (ticket 17 decision 1).
 *
 * No exceptional circumstances columns.
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class late_submission extends base {
    #[\Override]
    protected function get_default_tables(): array {
        return [
            'local_strathpenalty_snapshot',
            'assign',
            'grade_items',
            'grade_grades',
        ];
    }

    #[\Override]
    protected function get_default_entity_title(): lang_string {
        return new lang_string('entity_late_submission', 'report_strathpenalty');
    }

    /**
     * Join from the snapshot to its assignment.
     *
     * @return string
     */
    public function get_assign_join(): string {
        $snapshotalias = $this->get_table_alias('local_strathpenalty_snapshot');
        $assignalias = $this->get_table_alias('assign');
        return "LEFT JOIN {assign} {$assignalias} ON {$assignalias}.id = {$snapshotalias}.assignid";
    }

    /**
     * Joins from the snapshot to the assignment's grade item and the user's gradebook grade.
     *
     * @return string[]
     */
    public function get_grade_joins(): array {
        $snapshotalias = $this->get_table_alias('local_strathpenalty_snapshot');
        $itemalias = $this->get_table_alias('grade_items');
        $gradealias = $this->get_table_alias('grade_grades');
        return [
            "LEFT JOIN {grade_items} {$itemalias}
                    ON {$itemalias}.itemtype = 'mod' AND {$itemalias}.itemmodule = 'assign'
                   AND {$itemalias}.iteminstance = {$snapshotalias}.assignid AND {$itemalias}.itemnumber = 0",
            "LEFT JOIN {grade_grades} {$gradealias}
                    ON {$gradealias}.itemid = {$itemalias}.id AND {$gradealias}.userid = {$snapshotalias}.userid",
        ];
    }

    #[\Override]
    protected function get_available_columns(): array {
        $snapshotalias = $this->get_table_alias('local_strathpenalty_snapshot');
        $assignalias = $this->get_table_alias('assign');
        $gradealias = $this->get_table_alias('grade_grades');
        $entityname = $this->get_entity_name();
        $floatformatter = static function (?float $value): string {
            return $value === null ? '' : format_float($value, 2);
        };

        $columns[] = (new column('assignmentname', new lang_string('col_assignment', 'report_strathpenalty'), $entityname))
            ->add_join($this->get_assign_join())
            ->add_field("{$assignalias}.name")
            ->set_is_sortable(true)
            ->add_callback(static function (?string $name): string {
                return $name === null ? '' : format_string($name);
            });

        $columns[] = (new column('attempt', new lang_string('col_attempt', 'report_strathpenalty'), $entityname))
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$snapshotalias}.attemptnumber + 1", 'attempt')
            ->set_is_sortable(true);

        $columns[] = (new column('duedate', new lang_string('col_duedateused', 'report_strathpenalty'), $entityname))
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$snapshotalias}.duedate")
            ->set_is_sortable(true)
            ->add_callback([format::class, 'userdate']);

        $columns[] = (new column('accurate', new lang_string('col_accurate', 'report_strathpenalty'), $entityname))
            ->set_type(column::TYPE_BOOLEAN)
            ->add_field("{$snapshotalias}.accurate")
            ->set_is_sortable(true)
            ->add_callback([format::class, 'boolean_as_text']);

        $columns[] = (new column('submissiontime', new lang_string('col_submissiontime', 'report_strathpenalty'), $entityname))
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$snapshotalias}.submissiontime")
            ->set_is_sortable(true)
            ->add_callback([format::class, 'userdate']);

        $columns[] = (new column('band', new lang_string('col_band', 'report_strathpenalty'), $entityname))
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$snapshotalias}.bandpercentage")
            ->set_is_sortable(true)
            // The value is shown as status text, so an average or sum of bands means nothing.
            ->set_disabled_aggregation(['avg', 'sum'])
            ->add_callback(static function (?int $percentage): string {
                if ($percentage === null) {
                    return '';
                }
                // Same wording as the other views through the shared helper (decision I-39).
                $status = new prospective_status(
                    prospective_status::STATE_SUBMITTED,
                    new effective_due_date(0),
                    null,
                    0,
                    $percentage,
                );
                return status_text::for_status($status);
            });

        $columns[] = (new column('markbefore', new lang_string('col_markbefore', 'report_strathpenalty'), $entityname))
            ->set_type(column::TYPE_FLOAT)
            ->add_field("{$snapshotalias}.gradebefore")
            ->set_is_sortable(true)
            ->add_callback($floatformatter);

        $columns[] = (new column('passmark', new lang_string('col_passmark', 'report_strathpenalty'), $entityname))
            ->set_type(column::TYPE_FLOAT)
            ->add_field("{$snapshotalias}.gradepass")
            ->set_is_sortable(true)
            ->add_callback($floatformatter);

        $columns[] = (new column('maxgrade', new lang_string('col_maxgrade', 'report_strathpenalty'), $entityname))
            ->set_type(column::TYPE_FLOAT)
            ->add_field("{$snapshotalias}.grademax")
            ->set_is_sortable(true)
            ->add_callback($floatformatter);

        $columns[] = (new column(
            'calculateddeduction',
            new lang_string('col_calculateddeduction', 'report_strathpenalty'),
            $entityname
        ))
            ->set_type(column::TYPE_FLOAT)
            ->add_field("{$snapshotalias}.deductedmark")
            ->set_is_sortable(true)
            ->add_callback($floatformatter);

        $columns[] = (new column('marksdeducted', new lang_string('col_marksdeducted', 'report_strathpenalty'), $entityname))
            ->set_type(column::TYPE_FLOAT)
            ->add_joins($this->get_grade_joins())
            ->add_field("{$gradealias}.deductedmark")
            ->set_is_sortable(true)
            ->add_callback($floatformatter);

        $columns[] = (new column('overridden', new lang_string('col_overridden', 'report_strathpenalty'), $entityname))
            ->set_type(column::TYPE_BOOLEAN)
            ->add_joins($this->get_grade_joins())
            ->add_field("CASE WHEN {$gradealias}.overridden > 0 THEN 1 ELSE 0 END", 'overridden')
            ->set_is_sortable(true)
            ->add_callback([format::class, 'boolean_as_text']);

        $columns[] = (new column(
            'effectivepenalty',
            new lang_string('col_effectivepenalty', 'report_strathpenalty'),
            $entityname
        ))
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$snapshotalias}.effectivepercent")
            ->set_is_sortable(true)
            ->set_disabled_aggregation(['sum'])
            ->add_callback(static function (int|float|null $percent): string {
                if ($percent === null) {
                    return '';
                }
                // Whole numbers for a single row; an average keeps one decimal place.
                $value = (float) $percent == floor((float) $percent) ? (string) (int) $percent : format_float($percent, 1);
                return get_string('percents', 'core', $value);
            });

        $columns[] = (new column('timecalculated', new lang_string('col_timecalculated', 'report_strathpenalty'), $entityname))
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$snapshotalias}.timecalculated")
            ->set_is_sortable(true)
            ->add_callback([format::class, 'userdate']);

        return $columns;
    }

    #[\Override]
    protected function get_available_filters(): array {
        $snapshotalias = $this->get_table_alias('local_strathpenalty_snapshot');
        $assignalias = $this->get_table_alias('assign');
        $gradealias = $this->get_table_alias('grade_grades');
        $entityname = $this->get_entity_name();

        $filters[] = (new filter(
            text::class,
            'assignmentname',
            new lang_string('col_assignment', 'report_strathpenalty'),
            $entityname,
            "{$assignalias}.name"
        ))->add_join($this->get_assign_join());

        $filters[] = new filter(
            number::class,
            'band',
            new lang_string('col_band', 'report_strathpenalty'),
            $entityname,
            "{$snapshotalias}.bandpercentage"
        );

        $filters[] = new filter(
            date::class,
            'duedate',
            new lang_string('col_duedateused', 'report_strathpenalty'),
            $entityname,
            "{$snapshotalias}.duedate"
        );

        $filters[] = new filter(
            boolean_select::class,
            'accurate',
            new lang_string('col_accurate', 'report_strathpenalty'),
            $entityname,
            "{$snapshotalias}.accurate"
        );

        $filters[] = new filter(
            date::class,
            'submissiontime',
            new lang_string('col_submissiontime', 'report_strathpenalty'),
            $entityname,
            "{$snapshotalias}.submissiontime"
        );

        $filters[] = new filter(
            number::class,
            'calculateddeduction',
            new lang_string('col_calculateddeduction', 'report_strathpenalty'),
            $entityname,
            "{$snapshotalias}.deductedmark"
        );

        $filters[] = (new filter(
            boolean_select::class,
            'overridden',
            new lang_string('col_overridden', 'report_strathpenalty'),
            $entityname,
            "CASE WHEN {$gradealias}.overridden > 0 THEN 1 ELSE 0 END"
        ))->add_joins($this->get_grade_joins());

        $filters[] = new filter(
            number::class,
            'effectivepenalty',
            new lang_string('col_effectivepenalty', 'report_strathpenalty'),
            $entityname,
            "{$snapshotalias}.effectivepercent"
        );

        $filters[] = new filter(
            date::class,
            'timecalculated',
            new lang_string('col_timecalculated', 'report_strathpenalty'),
            $entityname,
            "{$snapshotalias}.timecalculated"
        );

        return $filters;
    }
}
