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

namespace report_strathpenalty\reportbuilder\local\filters;

use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\helpers\database;

/**
 * Group filter for submission rows: a row matches a group when it is that group's team submission or its submitter
 * is a member of the group.
 *
 * The filter's field SQL must be the assign_submission id column; its options are group ids => names.
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submission_group extends select {
    #[\Override]
    public function get_sql_filter(array $values): array {
        $operator = (int) ($values["{$this->name}_operator"] ?? self::ANY_VALUE);
        $value = (int) ($values["{$this->name}_value"] ?? 0);
        $options = $this->get_select_options();
        if (!in_array($operator, [self::EQUAL_TO, self::NOT_EQUAL_TO], true) || !array_key_exists($value, $options)) {
            return ['', []];
        }

        [$submissionalias, $memberalias] = database::generate_aliases(2);
        [$teamparam, $memberparam] = database::generate_param_names(2);
        $fieldsql = $this->filter->get_field_sql();
        $params = $this->filter->get_field_params();
        $subquery = "SELECT {$submissionalias}.id
                       FROM {assign_submission} {$submissionalias}
                  LEFT JOIN {groups_members} {$memberalias}
                         ON {$memberalias}.userid = {$submissionalias}.userid AND {$submissionalias}.userid > 0
                      WHERE {$submissionalias}.groupid = :{$teamparam} OR {$memberalias}.groupid = :{$memberparam}";
        $params[$teamparam] = $value;
        $params[$memberparam] = $value;
        $not = $operator === self::NOT_EQUAL_TO ? 'NOT ' : '';
        return ["{$fieldsql} {$not}IN ({$subquery})", $params];
    }
}
