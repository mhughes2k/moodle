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
 * Behat data generator for local_strathpenalty (ticket 24 decision 2).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_strathpenalty_generator extends behat_generator_base {
    #[\Override]
    protected function get_creatable_entities(): array {
        return [
            'late submissions' => [
                'singular' => 'late submission',
                'datagenerator' => 'late_submission',
                'required' => ['assign', 'user'],
                'switchids' => ['assign' => 'cmid', 'user' => 'userid'],
            ],
            'grades' => [
                'singular' => 'grade',
                'datagenerator' => 'grade',
                'required' => ['assign', 'user', 'grade'],
                'switchids' => ['assign' => 'cmid', 'user' => 'userid', 'grader' => 'graderid'],
            ],
            'categories' => [
                'singular' => 'category',
                'datagenerator' => 'category',
                'required' => ['name'],
            ],
            'exceptional circumstances' => [
                'singular' => 'exceptional circumstance',
                'datagenerator' => 'excircs_for_user',
                'required' => ['assign', 'user'],
                'switchids' => ['assign' => 'cmid', 'user' => 'userid', 'granter' => 'granterid'],
            ],
        ];
    }

    /**
     * The course module id of an assignment, from its name or idnumber.
     *
     * @param string $identifier Activity name or idnumber.
     * @return int
     */
    protected function get_assign_id(string $identifier): int {
        return $this->get_cm_by_activity_name('assign', $identifier)->id;
    }

    /**
     * The grader's user id.
     *
     * @param string $username Username.
     * @return int
     */
    protected function get_grader_id(string $username): int {
        return $this->get_user_id($username);
    }

    /**
     * The granter's user id.
     *
     * @param string $username Username.
     * @return int
     */
    protected function get_granter_id(string $username): int {
        return $this->get_user_id($username);
    }
}
