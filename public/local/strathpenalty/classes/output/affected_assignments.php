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

namespace local_strathpenalty\output;

/**
 * Affected assignments panel after a working-day calendar change (DESIGN 8.6, ticket 12 decision 9).
 *
 * Template local_strathpenalty/affected_assignments (data-region "strathpenalty-affected").
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class affected_assignments implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param array $sections Each ['feedname' => ?string, 'dates' => string[] ('Y-m-d'),
     *     'assignments' => \stdClass[] from calendar_manager::affected_assignments()].
     */
    public function __construct(
        /** @var array Sections of the panel. */
        protected readonly array $sections,
    ) {
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output The renderer.
     * @return array
     */
    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $timezone = \core_date::get_server_timezone_object();
        $dateformat = get_string('strftimedate', 'langconfig');
        $sections = [];
        foreach ($this->sections as $section) {
            $dates = [];
            foreach ($section['dates'] as $date) {
                $timestamp = (new \DateTimeImmutable($date, $timezone))->getTimestamp();
                $dates[] = userdate($timestamp, $dateformat, \core_date::get_server_timezone());
            }
            $items = [];
            foreach ($section['assignments'] as $assignment) {
                $context = \context::instance_by_id($assignment->contextid, IGNORE_MISSING) ?: \context_system::instance();
                $items[] = [
                    'name' => format_string($assignment->name, true, ['context' => $context]),
                    'course' => format_string($assignment->courseshortname, true, ['context' => $context]),
                    'count' => get_string('affected_count', 'local_strathpenalty', $assignment->affected),
                    'url' => (new \moodle_url('/mod/assign/view.php', ['id' => $assignment->cmid]))->out(false),
                    'recalculateurl' => (new \moodle_url('/grade/penalty/view.php', [
                        'contextid' => $assignment->contextid,
                        'cm' => $assignment->cmid,
                    ]))->out(false),
                ];
            }
            $feedname = $section['feedname'] ?? null;
            $sections[] = [
                'feedheading' => $feedname === null ? null : get_string('affected_feedheading', 'local_strathpenalty', $feedname),
                'intro' => get_string('affected_intro', 'local_strathpenalty', implode(', ', $dates)),
                'hasitems' => !empty($items),
                'items' => $items,
            ];
        }
        return ['sections' => $sections];
    }
}
