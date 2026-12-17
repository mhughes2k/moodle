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
 * Callbacks for local_strathpenalty. Every function only delegates to an autoloaded class.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add late submission policy elements to the activity settings form.
 *
 * @param moodleform_mod $formwrapper The activity settings form.
 * @param MoodleQuickForm $mform The form's quickform object.
 * @return void
 */
function local_strathpenalty_coursemodule_standard_elements(moodleform_mod $formwrapper, MoodleQuickForm $mform): void {
    \local_strathpenalty\form\coursemodule_extension::standard_elements($formwrapper, $mform);
}

/**
 * Validate the late submission policy rules on the activity settings form.
 *
 * @param moodleform_mod $formwrapper The activity settings form.
 * @param array $data The submitted form data.
 * @return array Errors keyed by element name.
 */
function local_strathpenalty_coursemodule_validation(moodleform_mod $formwrapper, array $data): array {
    return \local_strathpenalty\form\coursemodule_extension::validation($formwrapper, $data);
}

/**
 * Status checks shown on Reports > System status.
 *
 * @return \core\check\check[]
 */
function local_strathpenalty_status_checks(): array {
    return [
        new \local_strathpenalty\check\calendar_feeds(),
        new \local_strathpenalty\check\calendar_coverage(),
    ];
}

/**
 * Add the working-day calendar link to the course category settings navigation.
 *
 * @param navigation_node $navigation The category settings node.
 * @param context_coursecat $context The category context.
 * @return void
 */
function local_strathpenalty_extend_navigation_category_settings(navigation_node $navigation, context_coursecat $context): void {
    \local_strathpenalty\local\calendar\navigation::extend_category_settings($navigation, $context);
}

/**
 * Add the working-day calendar link to the course "More" menu, for calendar managers who don't get it in core's
 * "Grade penalties" node (ticket 30).
 *
 * @param navigation_node $navigation The course navigation node.
 * @param stdClass $course The course.
 * @param context_course $context The course context.
 * @return void
 */
function local_strathpenalty_extend_navigation_course(
    navigation_node $navigation,
    stdClass $course,
    context_course $context,
): void {
    \local_strathpenalty\local\calendar\navigation::extend_course($navigation, $course, $context);
}
