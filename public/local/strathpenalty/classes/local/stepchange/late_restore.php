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

namespace local_strathpenalty\local\stepchange;

/**
 * Late-restore 'decided' marker and notice rule (ticket 16 decision 7; DESIGN 4.12). Foundation-implemented.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class late_restore {
    /** @var string Name of the assign_plugin_config marker row. */
    public const MARKER_NAME = 'decided';

    /** @var string Name of the cut-off setting. */
    public const CUTOFF_CONFIG = 'stepchangecutoff';

    /**
     * Record that the Grade penalty setting of an assignment has been decided. Idempotent.
     *
     * @param int $assignid Assignment id.
     * @return void
     */
    public static function mark_decided(int $assignid): void {
        global $DB;
        $conditions = [
            'assignment' => $assignid,
            'subtype' => 'assignsubmission',
            'plugin' => 'strathpenalty',
            'name' => self::MARKER_NAME,
        ];
        $existing = $DB->get_record('assign_plugin_config', $conditions, 'id, value', IGNORE_MULTIPLE);
        if ($existing) {
            if ($existing->value !== '1') {
                $DB->set_field('assign_plugin_config', 'value', '1', ['id' => $existing->id]);
            }
            return;
        }
        $DB->insert_record('assign_plugin_config', (object) ($conditions + ['value' => '1']));
    }

    /**
     * Whether the marker exists for an assignment.
     *
     * @param int $assignid Assignment id.
     * @return bool
     */
    public static function is_decided(int $assignid): bool {
        global $DB;
        // The value column is text, so it cannot be compared in a plain conditions array.
        $select = 'assignment = :assignment AND subtype = :subtype AND plugin = :plugin AND name = :name AND '
            . $DB->sql_compare_text('value', 10) . ' = :value';
        return $DB->record_exists_select('assign_plugin_config', $select, [
            'assignment' => $assignid,
            'subtype' => 'assignsubmission',
            'plugin' => 'strathpenalty',
            'name' => self::MARKER_NAME,
            'value' => '1',
        ]);
    }

    /**
     * The step-change cut-off (the --due-from date), 0 when unset.
     *
     * @return int
     */
    public static function get_cutoff(): int {
        return (int) get_config('local_strathpenalty', self::CUTOFF_CONFIG);
    }

    /**
     * Store the step-change cut-off.
     *
     * @param int $timestamp The cut-off timestamp.
     * @return void
     */
    public static function set_cutoff(int $timestamp): void {
        set_config(self::CUTOFF_CONFIG, $timestamp, 'local_strathpenalty');
    }

    /**
     * Whether the late-restore notice is due for an assignment.
     *
     * @param \stdClass $assign The assign DB row (needs id, gradepenalty, duedate).
     * @return bool
     */
    public static function is_notice_due(\stdClass $assign): bool {
        $cutoff = self::get_cutoff();
        return empty($assign->gradepenalty)
            && $cutoff > 0
            && (int) $assign->duedate >= $cutoff
            && !self::is_decided((int) $assign->id);
    }
}
