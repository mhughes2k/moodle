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
 * The calendar feeds admin setting: one feed per line, "<name> <url>" (DESIGN 3.6, 5.2).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class feed_config {
    /** @var string Pattern of one feed line. */
    public const LINE_PATTERN = '/^([a-z0-9_]{1,40})\s+(https?:\/\/\S+)$/';

    /**
     * Parse the setting text.
     *
     * @param string $text The setting value.
     * @return array{feeds: array<string, string>, invalidlines: int[], duplicates: string[]} Feeds name => URL (first
     *     occurrence of each name wins), the 1-based numbers of invalid lines, and the names given more than once.
     */
    public static function parse(string $text): array {
        $feeds = [];
        $invalidlines = [];
        $duplicates = [];
        $lines = preg_split('/\r\n|\r|\n/', $text);
        foreach ($lines as $index => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (!preg_match(self::LINE_PATTERN, $line, $matches)) {
                $invalidlines[] = $index + 1;
                continue;
            }
            $name = $matches[1];
            if (array_key_exists($name, $feeds)) {
                $duplicates[$name] = $name;
                continue;
            }
            $feeds[$name] = $matches[2];
        }
        return ['feeds' => $feeds, 'invalidlines' => $invalidlines, 'duplicates' => array_values($duplicates)];
    }

    /**
     * The configured feeds (valid lines only).
     *
     * @return array<string, string> Feed name => URL.
     */
    public static function get_feeds(): array {
        $text = (string) get_config('local_strathpenalty', 'feeds');
        return self::parse($text)['feeds'];
    }
}
