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

namespace report_strathpenalty\reportbuilder\datasource;

use core_reportbuilder\datasource;
use core_reportbuilder\local\entities\course;
use core_reportbuilder\local\entities\user;
use core_reportbuilder\local\filters\number;
use core_reportbuilder\local\helpers\database;
use local_strathpenalty\local\identity\anonymity;
use report_strathpenalty\reportbuilder\local\entities\late_submission;

/**
 * Late submissions custom report source: penalty breakdown snapshots with the gradebook (ticket 17 decision 1).
 *
 * Only available to holders of viewalllatesubmissionreports at system level.
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class late_submissions extends datasource {
    #[\Override]
    public static function get_name(): string {
        return get_string('datasource_late_submissions', 'report_strathpenalty');
    }

    #[\Override]
    public static function is_available(): bool {
        return has_capability('local/strathpenalty:viewalllatesubmissionreports', \context_system::instance());
    }

    #[\Override]
    protected function initialise(): void {
        $latesubmission = new late_submission();
        $snapshotalias = $latesubmission->get_table_alias('local_strathpenalty_snapshot');
        $this->set_main_table('local_strathpenalty_snapshot', $snapshotalias);
        $this->add_entity($latesubmission);

        // Blind-marked assignments the viewer may not de-anonymise are left out, each checked in its own module context
        // (ticket 29). The source is built afresh for each viewer, including schedules.
        $hiddenassignids = anonymity::hidden_assign_ids();
        if ($hiddenassignids) {
            global $DB;
            [$notinsql, $notinparams] = $DB->get_in_or_equal($hiddenassignids, SQL_PARAMS_NAMED,
                database::generate_param_name() . '_', false);
            $this->add_base_condition_sql("{$snapshotalias}.assignid {$notinsql}", $notinparams);
        }

        $userentity = new user();
        $useralias = $userentity->get_table_alias('user');
        $this->add_entity($userentity->add_join(
            "LEFT JOIN {user} {$useralias} ON {$useralias}.id = {$snapshotalias}.userid"
        ));

        $courseentity = new course();
        $coursealias = $courseentity->get_table_alias('course');
        $assignalias = $latesubmission->get_table_alias('assign');
        $this->add_entity($courseentity->add_joins([
            $latesubmission->get_assign_join(),
            "LEFT JOIN {course} {$coursealias} ON {$coursealias}.id = {$assignalias}.course",
        ]));

        $this->add_all_from_entities();
    }

    #[\Override]
    public function get_default_columns(): array {
        return [
            'user:fullname',
            'course:fullname',
            'late_submission:assignmentname',
            'late_submission:attempt',
            'late_submission:band',
            'late_submission:calculateddeduction',
            'late_submission:marksdeducted',
            'late_submission:overridden',
        ];
    }

    #[\Override]
    public function get_default_column_sorting(): array {
        return [
            'user:fullname' => SORT_ASC,
            'late_submission:assignmentname' => SORT_ASC,
            'late_submission:attempt' => SORT_ASC,
        ];
    }

    #[\Override]
    public function get_default_filters(): array {
        return [
            'user:fullname',
            'course:fullname',
            'late_submission:submissiontime',
        ];
    }

    #[\Override]
    public function get_default_conditions(): array {
        return [
            'late_submission:band',
        ];
    }

    #[\Override]
    public function get_default_condition_values(): array {
        return [
            'late_submission:band_operator' => number::GREATER_THAN,
            'late_submission:band_value1' => 0,
        ];
    }
}
