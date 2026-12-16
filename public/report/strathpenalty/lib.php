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
 * Navigation callbacks for the late submission report.
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the course view to the course reports navigation (T11).
 *
 * @param navigation_node $navigation The course reports node.
 * @param stdClass $course The course.
 * @param context $context The course context.
 * @return void
 */
function report_strathpenalty_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context): void {
    if (!has_capability('local/strathpenalty:viewlatesubmissionreport', $context)) {
        return;
    }
    $url = new moodle_url('/report/strathpenalty/index.php', ['contextid' => $context->id]);
    $navigation->add(
        get_string('pluginname', 'report_strathpenalty'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'report_strathpenalty',
        new pix_icon('i/report', '')
    );
}

/**
 * Add the activity view to an assignment's navigation (T12).
 *
 * @param navigation_node $navigation The module node.
 * @param cm_info $cm The course module.
 * @return void
 */
function report_strathpenalty_extend_navigation_module(navigation_node $navigation, cm_info $cm): void {
    if ($cm->modname !== 'assign') {
        return;
    }
    $context = context_module::instance($cm->id);
    if (!has_capability('local/strathpenalty:viewlatesubmissionreport', $context)) {
        return;
    }
    $url = new moodle_url('/report/strathpenalty/index.php', ['contextid' => $context->id]);
    $navigation->add(
        get_string('pluginname', 'report_strathpenalty'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'report_strathpenalty',
        new pix_icon('i/report', '')
    );
}

/**
 * Add the cross-course view of a user to their profile (ticket 07 decision 3).
 *
 * @param \core_user\output\myprofile\tree $tree The profile tree.
 * @param stdClass $user The profile owner.
 * @param bool $iscurrentuser Whether the profile is the viewer's own.
 * @param stdClass|null $course The course, when viewing a course profile.
 * @return bool
 */
function report_strathpenalty_myprofile_navigation(
    \core_user\output\myprofile\tree $tree,
    stdClass $user,
    bool $iscurrentuser,
    ?stdClass $course
): bool {
    if (!has_capability('local/strathpenalty:viewalllatesubmissionreports', context_system::instance())) {
        return true;
    }
    $url = new moodle_url('/report/strathpenalty/user.php', ['userid' => $user->id]);
    $node = new \core_user\output\myprofile\node(
        'reports',
        'strathpenalty',
        get_string('pluginname', 'report_strathpenalty'),
        null,
        $url
    );
    $tree->add_node($node);
    return true;
}
