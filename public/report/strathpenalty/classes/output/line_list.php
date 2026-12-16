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

namespace report_strathpenalty\output;

/**
 * A short list of lines (optionally links) shown in one report cell.
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class line_list implements \renderable, \templatable {
    /** @var array<int, array{text: string, url: ?\moodle_url}> The lines. */
    private array $lines = [];

    /**
     * Constructor.
     *
     * @param string $region The data-region value of the list.
     */
    public function __construct(
        /** @var string The data-region value of the list. */
        public readonly string $region,
    ) {
    }

    /**
     * Add a line.
     *
     * @param string $text Plain text (escaped by the template).
     * @param \moodle_url|null $url Optional link target.
     * @return self
     */
    public function add(string $text, ?\moodle_url $url = null): self {
        $this->lines[] = ['text' => $text, 'url' => $url];
        return $this;
    }

    /**
     * Whether the list has no lines.
     *
     * @return bool
     */
    public function is_empty(): bool {
        return empty($this->lines);
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $lines = [];
        foreach ($this->lines as $line) {
            $lines[] = [
                'text' => $line['text'],
                'url' => $line['url'] ? $line['url']->out(false) : null,
            ];
        }
        return [
            'region' => $this->region,
            'lines' => $lines,
        ];
    }
}
