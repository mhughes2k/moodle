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
 * Exceptional circumstances categories API (DESIGN 4.8).
 *
 * Owned by wp2. get_all(), get() and has_visible() are foundation-implemented.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class category_api {
    /**
     * All categories ordered by sortorder, id.
     *
     * Foundation-implemented: the owning WP must not change this body.
     *
     * @param bool $visibleonly Only visible categories.
     * @return category_record[]
     */
    public static function get_all(bool $visibleonly = false): array {
        global $DB;
        $conditions = $visibleonly ? ['visible' => 1] : [];
        $records = $DB->get_records('local_strathpenalty_category', $conditions, 'sortorder ASC, id ASC');
        return array_values(array_map([category_record::class, 'from_record'], $records));
    }

    /**
     * A category by id.
     *
     * Foundation-implemented: the owning WP must not change this body.
     *
     * @param int $id Category id.
     * @return category_record|null
     */
    public static function get(int $id): ?category_record {
        global $DB;
        $record = $DB->get_record('local_strathpenalty_category', ['id' => $id]);
        return $record ? category_record::from_record($record) : null;
    }

    /**
     * Whether any category is visible (no visible categories = student claims off).
     *
     * Foundation-implemented: the owning WP must not change this body.
     *
     * @return bool
     */
    public static function has_visible(): bool {
        global $DB;
        return $DB->record_exists('local_strathpenalty_category', ['visible' => 1]);
    }

    /**
     * Create a category at the end of the list.
     *
     * @param string $name Multilang name.
     * @param bool $visible Whether visible.
     * @return category_record
     */
    public static function create(string $name, bool $visible = true): category_record {
        global $DB;
        $name = trim($name);
        if ($name === '') {
            throw new \coding_exception('A category name must not be empty.');
        }
        $now = self::now();
        $maxsortorder = $DB->get_field_sql('SELECT MAX(sortorder) FROM {local_strathpenalty_category}');
        $row = (object) [
            'name' => $name,
            'sortorder' => $maxsortorder === null || $maxsortorder === false ? 0 : (int) $maxsortorder + 1,
            'visible' => $visible ? 1 : 0,
            'timecreated' => $now,
            'timemodified' => $now,
            'usermodified' => self::current_user_id(),
        ];
        $row->id = $DB->insert_record('local_strathpenalty_category', $row);
        self::log_config_change((int) $row->id, 'name', null, $name);
        return category_record::from_record($row);
    }

    /**
     * Rename a category.
     *
     * @param int $id Category id.
     * @param string $name New name.
     * @return category_record
     */
    public static function update(int $id, string $name): category_record {
        global $DB;
        $name = trim($name);
        if ($name === '') {
            throw new \coding_exception('A category name must not be empty.');
        }
        $oldname = $DB->get_field('local_strathpenalty_category', 'name', ['id' => $id], MUST_EXIST);
        $DB->update_record('local_strathpenalty_category', (object) [
            'id' => $id,
            'name' => $name,
            'timemodified' => self::now(),
            'usermodified' => self::current_user_id(),
        ]);
        self::log_config_change($id, 'name', $oldname, $name);
        return self::get($id);
    }

    /**
     * Show or hide a category.
     *
     * @param int $id Category id.
     * @param bool $visible Whether visible.
     * @return void
     */
    public static function set_visible(int $id, bool $visible): void {
        global $DB;
        $oldvisible = $DB->get_field('local_strathpenalty_category', 'visible', ['id' => $id], MUST_EXIST);
        $DB->update_record('local_strathpenalty_category', (object) [
            'id' => $id,
            'visible' => $visible ? 1 : 0,
            'timemodified' => self::now(),
            'usermodified' => self::current_user_id(),
        ]);
        self::log_config_change($id, 'visible', (string) (int) $oldvisible, $visible ? '1' : '0');
    }

    /**
     * Move a category up or down and renumber 0..n-1.
     *
     * @param int $id Category id.
     * @param int $direction -1 = up, +1 = down.
     * @return void
     */
    public static function move(int $id, int $direction): void {
        global $DB;
        if ($direction !== -1 && $direction !== 1) {
            throw new \coding_exception('The direction must be -1 (up) or +1 (down).');
        }
        $ids = array_map(fn(category_record $category): int => $category->id, self::get_all());
        $position = array_search($id, $ids, true);
        if ($position === false) {
            throw new \coding_exception('Unknown category id ' . $id . '.');
        }
        $target = $position + $direction;
        if ($target >= 0 && $target < count($ids)) {
            [$ids[$position], $ids[$target]] = [$ids[$target], $ids[$position]];
        }

        $sortorders = $DB->get_records_menu('local_strathpenalty_category', null, '', 'id, sortorder');
        $now = self::now();
        $userid = self::current_user_id();
        $transaction = $DB->start_delegated_transaction();
        foreach ($ids as $sortorder => $categoryid) {
            if ((int) $sortorders[$categoryid] !== $sortorder) {
                $DB->update_record('local_strathpenalty_category', (object) [
                    'id' => $categoryid,
                    'sortorder' => $sortorder,
                    'timemodified' => $now,
                    'usermodified' => $userid,
                ]);
            }
        }
        $transaction->allow_commit();
    }

    /**
     * Whether any exceptional circumstances record (any state) uses the category.
     *
     * @param int $id Category id.
     * @return bool
     */
    public static function is_in_use(int $id): bool {
        global $DB;
        return $DB->record_exists('local_strathpenalty_excircs', ['categoryid' => $id]);
    }

    /**
     * Delete a category when not in use.
     *
     * @param int $id Category id.
     * @return bool False (and no change) when in use.
     */
    public static function delete(int $id): bool {
        global $DB;
        if (self::is_in_use($id)) {
            return false;
        }
        $oldname = $DB->get_field('local_strathpenalty_category', 'name', ['id' => $id]);
        $DB->delete_records('local_strathpenalty_category', ['id' => $id]);
        if ($oldname !== false) {
            self::log_config_change($id, 'name', $oldname, null);
        }
        return true;
    }

    /**
     * Case-insensitive match on the formatted, trimmed name.
     *
     * @param string $name Name to find.
     * @return category_record|null
     */
    public static function find_by_name(string $name): ?category_record {
        $wanted = self::normalise($name);
        if ($wanted === '') {
            return null;
        }
        foreach (self::get_all() as $category) {
            if (self::normalise($category->name) === $wanted) {
                return $category;
            }
        }
        return null;
    }

    /**
     * Id of the category with this name, creating a hidden one when none exists (ticket 16 decision 3).
     *
     * @param string $name Category name.
     * @return int
     */
    public static function find_or_create_hidden(string $name): int {
        $category = self::find_by_name($name);
        if ($category !== null) {
            return $category->id;
        }
        return self::create($name, false)->id;
    }

    /**
     * The comparison form of a name: formatted (system context, filters such as multilang applied), trimmed, lower case.
     *
     * @param string $name A multilang name.
     * @return string
     */
    private static function normalise(string $name): string {
        $formatted = format_string($name, true, ['context' => \context_system::instance(), 'escape' => false]);
        return \core_text::strtolower(trim($formatted));
    }

    /**
     * The current user id, 0 in CLI and cron without a user.
     *
     * @return int
     */
    private static function current_user_id(): int {
        global $USER;
        return (int) ($USER->id ?? 0);
    }

    /**
     * The current time from the clock.
     *
     * @return int
     */
    private static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }

    /**
     * Record a category change in the config log (ticket 18 decision 5; DESIGN amendment A3).
     *
     * @param int $id Category id.
     * @param string $field Changed field.
     * @param string|null $oldvalue Previous value, null when created.
     * @param string|null $newvalue New value, null when deleted.
     * @return void
     */
    private static function log_config_change(int $id, string $field, ?string $oldvalue, ?string $newvalue): void {
        add_to_config_log('category:' . $id . ':' . $field, $oldvalue, $newvalue, 'local_strathpenalty');
    }
}
