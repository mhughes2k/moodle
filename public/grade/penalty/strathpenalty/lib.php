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
 * Library callbacks for the University late submission policy grade penalty plugin.
 *
 * @package    gradepenalty_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The settings page of the late submission policy (core links it from the grade penalty plugin management page).
 *
 * @return \core\url
 */
function gradepenalty_strathpenalty_get_settings_url(): \core\url {
    return new \core\url('/admin/settings.php', ['section' => 'local_strathpenalty_settings']);
}

/**
 * Add the "Late submissions" and "Working-day calendar" children to core's course "Grade penalties" node.
 *
 * Core only shows the node (and so the Recalculate penalties page) when an enabled plugin adds a child, so "Late
 * submissions" is added exactly for users who can open the late submission report and edit grades in the course
 * (decision I-8). The calendar child needs moodle/grade:edit too (ticket 30): see local_strathpenalty's calendar
 * navigation class.
 *
 * @param navigation_node $navigation The "Grade penalties" container node.
 * @param stdClass $course The course.
 * @param context $context The course context.
 * @return void
 */
function gradepenalty_strathpenalty_extend_navigation_course(
    navigation_node $navigation,
    stdClass $course,
    context $context,
): void {
    if (
        has_capability('local/strathpenalty:viewlatesubmissionreport', $context)
        && has_capability('moodle/grade:edit', $context)
    ) {
        $url = new \core\url('/report/strathpenalty/index.php', ['contextid' => $context->id]);
        $navigation->add(
            get_string('nav_latesubmissions', 'gradepenalty_strathpenalty'),
            $url,
            navigation_node::TYPE_SETTING,
            null,
            'gradepenalty_strathpenalty'
        );
    }
    if ($context instanceof \core\context\course) {
        \local_strathpenalty\local\calendar\navigation::extend_grade_penalties($navigation, $course, $context);
    }
}

/**
 * Add the "Late submissions" child to core's activity "Grade penalties" node.
 *
 * Added for users who can open the activity's late submission report and grade the assignment (decision I-8).
 *
 * @param navigation_node $navigation The "Grade penalties" container node.
 * @param cm_info $cm The course module.
 * @return void
 */
function gradepenalty_strathpenalty_extend_navigation_module(navigation_node $navigation, cm_info $cm): void {
    if ($cm->modname !== 'assign') {
        return;
    }
    $context = context_module::instance($cm->id);
    if (
        !has_capability('local/strathpenalty:viewlatesubmissionreport', $context)
        || !has_capability('mod/assign:grade', $context)
    ) {
        return;
    }
    $url = new \core\url('/report/strathpenalty/index.php', ['contextid' => $context->id]);
    $navigation->add(
        get_string('nav_latesubmissions', 'gradepenalty_strathpenalty'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'gradepenalty_strathpenalty'
    );
}
