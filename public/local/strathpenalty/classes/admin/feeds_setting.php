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

use local_strathpenalty\local\calendar\feed_config;

/**
 * The calendar feeds textarea: one feed per line, "<name> <url>", names unique (DESIGN 5.2).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feeds_setting extends \admin_setting_configtextarea {
    /**
     * Constructor.
     *
     * @param string $name Setting name ('local_strathpenalty/feeds').
     * @param string $visiblename Label.
     * @param string $description Description.
     */
    public function __construct(string $name, string $visiblename, string $description) {
        parent::__construct($name, $visiblename, $description, '', PARAM_RAW_TRIMMED, '80', '5');
    }

    /**
     * Validate the feed lines.
     *
     * @param string $data The submitted text.
     * @return true|string True when valid, else an error message.
     */
    #[\Override]
    public function validate($data) {
        $parsed = feed_config::parse((string) $data);
        if ($parsed['invalidlines']) {
            return get_string('settings_feeds_error_lines', 'local_strathpenalty', implode(', ', $parsed['invalidlines']));
        }
        if ($parsed['duplicates']) {
            return get_string('settings_feeds_error_duplicate', 'local_strathpenalty', implode(', ', $parsed['duplicates']));
        }
        return true;
    }

    /**
     * Store the trimmed text after validation.
     *
     * @param string $data The submitted text.
     * @return string Empty on success, else an error message.
     */
    #[\Override]
    public function write_setting($data) {
        return parent::write_setting(trim((string) $data));
    }
}
