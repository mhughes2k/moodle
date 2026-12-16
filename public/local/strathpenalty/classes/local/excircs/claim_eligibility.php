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

namespace local_strathpenalty\local\excircs;

/**
 * Whether a user may claim exceptional circumstances for a submission now, and why not.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class claim_eligibility {
    /**
     * Constructor.
     *
     * @param bool $eligible Whether the claim is allowed.
     * @param string $reason One of excircs_api::REASON_*; REASON_OK when eligible.
     * @param int $deadline End of the four-hour window, or 0 when there is no due date.
     */
    public function __construct(
        /** @var bool Whether the claim is allowed. */
        public readonly bool $eligible,
        /** @var string One of excircs_api::REASON_*. */
        public readonly string $reason,
        /** @var int End of the four-hour window, or 0. */
        public readonly int $deadline,
    ) {
    }
}
