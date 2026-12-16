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
 * One non-working local date (weekend or closure) inside a penalty schedule.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class non_working_date {
    /** @var string A Saturday or Sunday. */
    public const KIND_WEEKEND = 'weekend';

    /** @var string A closure day from the working-day calendar. */
    public const KIND_CLOSURE = 'closure';

    /**
     * Constructor.
     *
     * @param string $date Local date, Y-m-d.
     * @param int $timestamp Local midnight of that date in the site time zone.
     * @param string $kind KIND_WEEKEND or KIND_CLOSURE.
     * @param string|null $label Closure label, if any.
     */
    public function __construct(
        /** @var string Local date, Y-m-d. */
        public readonly string $date,
        /** @var int Local midnight of that date. */
        public readonly int $timestamp,
        /** @var string KIND_WEEKEND or KIND_CLOSURE. */
        public readonly string $kind,
        /** @var string|null Closure label, if any. */
        public readonly ?string $label = null,
    ) {
    }
}
