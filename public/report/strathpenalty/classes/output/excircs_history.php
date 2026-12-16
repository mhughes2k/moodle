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

namespace report_strathpenalty\output;

/**
 * Exceptional circumstances history cell of the activity and user views (T13, D9).
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class excircs_history implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param array<int, array{state: string, lines: string[]}> $entries One entry per record, from
     *     {@see \report_strathpenalty\local\submission_rows::get_history()}.
     */
    public function __construct(
        /** @var array<int, array{state: string, lines: string[]}> One entry per record. */
        public readonly array $entries,
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $records = [];
        foreach ($this->entries as $entry) {
            $records[] = [
                'state' => $entry['state'],
                'lines' => array_values($entry['lines']),
            ];
        }
        return [
            'hasrecords' => !empty($records),
            'records' => $records,
        ];
    }
}
