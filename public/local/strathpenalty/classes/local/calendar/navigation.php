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

namespace local_strathpenalty\local\calendar;

/**
 * Navigation links to the working-day calendar page for course categories and courses (DESIGN 8.6, decision I-6).
 *
 * In a course the link goes in core's "Grade penalties" container (built from the grade penalty plugins' callbacks,
 * ticket 30), but only for users who may also edit grades there: core's Grade penalties page offers "Recalculate
 * penalties" to anyone who can see it, with no capability check of its own, so decision I-8 (the node only for users
 * with the report capability and moodle/grade:edit) still holds. Calendar managers without moodle/grade:edit get the
 * link in the course "More" menu instead.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class navigation {
    /** @var string The capability needed in the context to see the link. */
    private const CAPABILITY = 'local/strathpenalty:manageworkingdaycalendar';

    /** @var string Node key. */
    public const NODE_KEY = 'local_strathpenalty_calendar';

    /**
     * Add the calendar link to course category settings.
     *
     * @param \navigation_node $navigation The category settings node.
     * @param \context_coursecat $context The category context.
     * @return void
     */
    public static function extend_category_settings(\navigation_node $navigation, \context_coursecat $context): void {
        self::add_node($navigation, $context);
    }

    /**
     * Add the calendar link to core's "Grade penalties" container of a course (called by gradepenalty_strathpenalty).
     *
     * @param \navigation_node $navigation The "Grade penalties" container node.
     * @param \stdClass $course The course.
     * @param \context_course $context The course context.
     * @return void
     */
    public static function extend_grade_penalties(\navigation_node $navigation, \stdClass $course, \context_course $context): void {
        if ((int) $course->id === (int) SITEID || !self::in_grade_penalties($context)) {
            return;
        }
        self::add_node($navigation, $context);
    }

    /**
     * Add the calendar link to the course "More" menu, for calendar managers who don't get it in "Grade penalties".
     *
     * @param \navigation_node $navigation The course navigation node.
     * @param \stdClass $course The course.
     * @param \context_course $context The course context.
     * @return void
     */
    public static function extend_course(\navigation_node $navigation, \stdClass $course, \context_course $context): void {
        if ((int) $course->id === (int) SITEID || self::in_grade_penalties($context)) {
            return;
        }
        self::add_node($navigation, $context);
    }

    /**
     * Whether the course link belongs in core's "Grade penalties" container for the current user.
     *
     * Core only builds the container's children while gradepenalty_strathpenalty is enabled.
     *
     * @param \context_course $context The course context.
     * @return bool
     */
    private static function in_grade_penalties(\context_course $context): bool {
        return \core\plugininfo\gradepenalty::is_plugin_enabled('strathpenalty')
            && has_capability('moodle/grade:edit', $context);
    }

    /**
     * Add the link when the user holds the capability in the context.
     *
     * @param \navigation_node $navigation The parent node.
     * @param \context $context The context.
     * @return void
     */
    private static function add_node(\navigation_node $navigation, \context $context): void {
        if (!has_capability(self::CAPABILITY, $context) || $navigation->get(self::NODE_KEY) !== false) {
            return;
        }
        $navigation->add(
            get_string('calendar_nav', 'local_strathpenalty'),
            new \moodle_url('/local/strathpenalty/calendar.php', ['contextid' => $context->id]),
            \navigation_node::TYPE_SETTING,
            null,
            self::NODE_KEY,
            new \pix_icon('i/calendar', ''),
        );
    }
}
