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

use local_strathpenalty\local\calendar\calendar_manager;

/**
 * The working-day calendar row table (DESIGN 8.6), template local_strathpenalty/calendar_rows.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calendar_rows implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \stdClass[] $rows Rows from calendar_manager::get_rows().
     * @param \context $pagecontext The page context (system, course category or course).
     * @param bool $canmanage Whether the viewer holds the management capability in the page context.
     */
    public function __construct(
        /** @var \stdClass[] Rows from calendar_manager::get_rows(). */
        protected readonly array $rows,
        /** @var \context The page context. */
        protected readonly \context $pagecontext,
        /** @var bool Whether the viewer can manage rows in the page context. */
        protected readonly bool $canmanage,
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
        $pageissystem = $this->pagecontext->contextlevel == CONTEXT_SYSTEM;
        $pageurl = new \moodle_url('/local/strathpenalty/calendar.php', ['contextid' => $this->pagecontext->id]);
        $dateformat = get_string('strftimedaydate', 'langconfig');
        $servertimezone = \core_date::get_server_timezone();
        $rows = [];
        foreach ($this->rows as $row) {
            $isfeed = $row->feedname !== null;
            $ownrow = $pageissystem
                ? $row->contextid === null
                : ($row->contextid !== null && (int) $row->contextid === (int) $this->pagecontext->id);
            $canedit = $this->canmanage && $ownrow && !$isfeed;
            $timestamp = (new \DateTimeImmutable($row->calendardate, \core_date::get_server_timezone_object()))->getTimestamp();
            if ($isfeed) {
                $source = get_string('calendar_source_feed', 'local_strathpenalty', $row->feedname);
            } else if ($row->source === calendar_manager::SOURCE_BULK) {
                $source = get_string('calendar_source_bulk', 'local_strathpenalty');
            } else {
                $source = get_string('calendar_source_manual', 'local_strathpenalty');
            }
            $isexception = $row->kind === calendar_manager::KIND_EXCEPTION;
            $rowcontext = null;
            if ($row->contextid !== null) {
                $rowcontext = \context::instance_by_id((int) $row->contextid, IGNORE_MISSING) ?: null;
            }
            $rowcontext = $rowcontext ?? \context_system::instance();
            $rows[] = [
                'id' => (int) $row->id,
                'date' => userdate($timestamp, $dateformat, $servertimezone),
                'isodate' => $row->calendardate,
                'isexception' => $isexception,
                'kind' => get_string($isexception ? 'calendar_kind_exception' : 'calendar_kind_closure', 'local_strathpenalty'),
                'label' => $row->label === null ? '' : format_string($row->label, true, ['context' => $rowcontext]),
                'source' => $source,
                'context' => $row->contextid === null
                    ? get_string('calendar_sitewide', 'local_strathpenalty')
                    : (string) $row->contextname,
                'lastchanged' => userdate((int) $row->timemodified),
                'editurl' => $canedit ? (new \moodle_url($pageurl, ['action' => 'edit', 'id' => $row->id]))->out(false) : null,
                'deleteurl' => $canedit ? (new \moodle_url($pageurl, ['action' => 'delete', 'id' => $row->id]))->out(false) : null,
                'exceptionurl' => ($this->canmanage && $isfeed)
                    ? (new \moodle_url($pageurl, ['action' => 'except', 'id' => $row->id]))->out(false)
                    : null,
            ];
        }
        return [
            'hasrows' => !empty($rows),
            'rows' => $rows,
            'addurl' => $this->canmanage ? (new \moodle_url($pageurl, ['action' => 'add']))->out(false) : null,
        ];
    }
}
