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
 * Feedback summary renderable (F1/F3/T2).
 *
 * @package    assignfeedback_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace assignfeedback_strathpenalty\output;

/**
 * Marks deducted by late penalties for one grade, with a link to the calculation (DESIGN 8.2).
 *
 * @package    assignfeedback_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class feedback_summary implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param float $deducted Marks deducted (the applied penalty figure).
     * @param int $decimals Decimal places of the assignment's grade item.
     * @param \moodle_url $calculationurl Link to the F2 breakdown.
     */
    public function __construct(
        /** @var float Marks deducted. */
        public readonly float $deducted,
        /** @var int Decimal places used to display marks. */
        public readonly int $decimals,
        /** @var \moodle_url Link to the F2 breakdown. */
        public readonly \moodle_url $calculationurl,
    ) {
    }

    /**
     * Export the data for the template.
     *
     * @param \renderer_base $output The renderer.
     * @return array
     */
    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        return [
            'marks' => get_string(
                'summary_marks',
                'assignfeedback_strathpenalty',
                format_float($this->deducted, $this->decimals)
            ),
            'calculationurl' => $this->calculationurl->out(false),
        ];
    }
}
