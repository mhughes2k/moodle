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

namespace local_strathpenalty\local\category;

/**
 * One exceptional circumstances category (table local_strathpenalty_category).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class category_record {
    /**
     * Constructor.
     *
     * @param int $id Category id.
     * @param string $name Multilang name.
     * @param int $sortorder Display order.
     * @param bool $visible Whether offered for new claims and grants.
     * @param int $timecreated Time created.
     * @param int $timemodified Time modified.
     * @param int $usermodified User who last modified the row.
     */
    public function __construct(
        /** @var int Category id. */
        public readonly int $id,
        /** @var string Multilang name. */
        public readonly string $name,
        /** @var int Display order. */
        public readonly int $sortorder,
        /** @var bool Whether offered for new claims and grants. */
        public readonly bool $visible,
        /** @var int Time created. */
        public readonly int $timecreated,
        /** @var int Time modified. */
        public readonly int $timemodified,
        /** @var int User who last modified the row. */
        public readonly int $usermodified,
    ) {
    }

    /**
     * Build from a database record.
     *
     * @param \stdClass $record A local_strathpenalty_category row.
     * @return self
     */
    public static function from_record(\stdClass $record): self {
        return new self(
            id: (int) $record->id,
            name: (string) $record->name,
            sortorder: (int) $record->sortorder,
            visible: !empty($record->visible),
            timecreated: (int) $record->timecreated,
            timemodified: (int) $record->timemodified,
            usermodified: (int) $record->usermodified,
        );
    }

    /**
     * The name formatted for display (system context).
     *
     * @return string
     */
    public function get_display_name(): string {
        return format_string($this->name, true, ['context' => \context_system::instance()]);
    }
}
