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
 * Exception thrown when an exceptional circumstances action is not allowed.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class excircs_exception extends \moodle_exception {
    /** @var string One of excircs_api::REASON_*. */
    public readonly string $reason;

    /**
     * Constructor.
     *
     * @param string $reason One of excircs_api::REASON_*; selects the excircs_error_<reason> string.
     * @param mixed $a Optional string placeholder data.
     */
    public function __construct(string $reason, mixed $a = null) {
        $this->reason = $reason;
        parent::__construct('excircs_error_' . $reason, 'local_strathpenalty', '', $a);
    }
}
