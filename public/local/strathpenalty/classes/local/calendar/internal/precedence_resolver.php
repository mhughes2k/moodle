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

namespace local_strathpenalty\local\calendar\internal;

/**
 * Resolves calendar rows into closure dates: nearest context wins, exceptions cancel closures (DESIGN 4.3, decision I-5).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class precedence_resolver {
    /** @var string Calendar row kind: closure. */
    public const KIND_CLOSURE = 'closure';

    /** @var string Calendar row kind: working-day exception. */
    public const KIND_EXCEPTION = 'exception';

    /**
     * Resolve calendar rows into closure dates.
     *
     * @param \stdClass[] $records Rows with id, calendardate, kind, label and depth (null or 0 for site-wide rows),
     *     all from contexts that apply to the target context.
     * @return array<string, ?string> Closure dates ('Y-m-d' => label or null), sorted by date.
     */
    public static function resolve(array $records): array {
        // Keep, for each date, only the rows at the greatest depth.
        $bydate = [];
        $depths = [];
        foreach ($records as $record) {
            $date = (string) $record->calendardate;
            $depth = (int) ($record->depth ?? 0);
            if (!isset($depths[$date]) || $depth > $depths[$date]) {
                $depths[$date] = $depth;
                $bydate[$date] = [];
            }
            if ($depth === $depths[$date]) {
                $bydate[$date][] = $record;
            }
        }

        $closures = [];
        foreach ($bydate as $date => $rows) {
            usort($rows, static fn(\stdClass $a, \stdClass $b): int => (int) $a->id <=> (int) $b->id);
            $hasexception = false;
            $hasclosure = false;
            $label = null;
            foreach ($rows as $row) {
                if ($row->kind === self::KIND_EXCEPTION) {
                    $hasexception = true;
                } else if ($row->kind === self::KIND_CLOSURE) {
                    $hasclosure = true;
                    if ($label === null && $row->label !== null && $row->label !== '') {
                        $label = (string) $row->label;
                    }
                }
            }
            if ($hasclosure && !$hasexception) {
                $closures[$date] = $label;
            }
        }
        ksort($closures, SORT_STRING);
        return $closures;
    }
}
