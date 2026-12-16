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

namespace local_strathpenalty\admin;

use local_strathpenalty\local\calendar\calendar_manager;

/**
 * Bulk closures textarea: an editor over the site-wide bulk closure rows, never a separate store (DESIGN 5.3).
 *
 * Each line is "YYYY-MM-DD" optionally followed by a label. The config value itself is always ''.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bulkclosures_setting extends \admin_setting_configtextarea {
    /** @var string Pattern of one line. */
    private const LINE_PATTERN = '/^(\d{4}-\d{2}-\d{2})(?:\s+(.*))?$/';

    /**
     * Constructor.
     *
     * @param string $name Setting name ('local_strathpenalty/bulkclosures').
     * @param string $visiblename Label.
     * @param string $description Description.
     */
    public function __construct(string $name, string $visiblename, string $description) {
        parent::__construct($name, $visiblename, $description, '', PARAM_RAW, '60', '12');
    }

    /**
     * The current bulk rows as lines "YYYY-MM-DD label", sorted by date. Never null.
     *
     * @return string
     */
    #[\Override]
    public function get_setting() {
        global $DB;
        $rows = $DB->get_records(
            'local_strathpenalty_calendar',
            ['source' => calendar_manager::SOURCE_BULK],
            'calendardate ASC, id ASC',
            'id, calendardate, label',
        );
        $lines = [];
        foreach ($rows as $row) {
            $lines[] = trim($row->calendardate . ' ' . ($row->label ?? ''));
        }
        return implode("\n", $lines);
    }

    /**
     * Validate the lines without saving.
     *
     * @param string $data The submitted text.
     * @return true|string True when valid, else an error message naming the invalid lines.
     */
    #[\Override]
    public function validate($data) {
        $parsed = self::parse((string) $data);
        if ($parsed['invalidlines']) {
            return get_string('settings_bulkclosures_error', 'local_strathpenalty', implode(', ', $parsed['invalidlines']));
        }
        return true;
    }

    /**
     * Replace the bulk rows with the submitted lines; on any invalid line change nothing.
     *
     * @param string $data The submitted text.
     * @return string Empty on success, else an error message.
     */
    #[\Override]
    public function write_setting($data) {
        $parsed = self::parse((string) $data);
        if ($parsed['invalidlines']) {
            return get_string('settings_bulkclosures_error', 'local_strathpenalty', implode(', ', $parsed['invalidlines']));
        }
        calendar_manager::replace_bulk_rows($parsed['dates']);
        return $this->config_write($this->name, '') ? '' : get_string('errorsetting', 'admin');
    }

    /**
     * Parse the textarea.
     *
     * @param string $text The text.
     * @return array{dates: array<string, ?string>, invalidlines: int[]} Dates (duplicates collapse; the first non-empty
     *     label wins) and the 1-based numbers of invalid lines.
     */
    public static function parse(string $text): array {
        $dates = [];
        $invalidlines = [];
        $lines = preg_split('/\r\n|\r|\n/', $text);
        foreach ($lines as $index => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (!preg_match(self::LINE_PATTERN, $line, $matches) || !calendar_manager::is_valid_date($matches[1])) {
                $invalidlines[] = $index + 1;
                continue;
            }
            $label = trim(clean_param($matches[2] ?? '', PARAM_TEXT));
            $label = $label === '' ? null : $label;
            if (!array_key_exists($matches[1], $dates) || $dates[$matches[1]] === null) {
                $dates[$matches[1]] = $label;
            }
        }
        ksort($dates);
        return ['dates' => $dates, 'invalidlines' => $invalidlines];
    }
}
