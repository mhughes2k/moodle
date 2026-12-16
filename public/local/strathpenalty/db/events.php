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
 * Event observer registrations for local_strathpenalty.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\mod_assign\event\extension_granted',
        'callback' => '\local_strathpenalty\observer::extension_granted',
    ],
    [
        'eventname' => '\core\event\group_member_added',
        'callback' => '\local_strathpenalty\observer::group_member_added',
    ],
    [
        'eventname' => '\core\event\group_member_removed',
        'callback' => '\local_strathpenalty\observer::group_member_removed',
    ],
    [
        'eventname' => '\local_strathpenalty\event\exceptional_circumstance_claimed',
        'callback' => '\local_strathpenalty\observer::excircs_changed',
    ],
    [
        'eventname' => '\local_strathpenalty\event\exceptional_circumstance_granted',
        'callback' => '\local_strathpenalty\observer::excircs_changed',
    ],
    [
        'eventname' => '\local_strathpenalty\event\exceptional_circumstance_revoked',
        'callback' => '\local_strathpenalty\observer::excircs_changed',
    ],
    [
        'eventname' => '\core\event\course_module_deleted',
        'callback' => '\local_strathpenalty\observer::course_module_deleted',
    ],
    [
        'eventname' => '\core\event\course_category_deleted',
        'callback' => '\local_strathpenalty\observer::course_category_deleted',
    ],
];
