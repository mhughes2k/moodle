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

namespace local_strathpenalty\output;

use local_strathpenalty\local\category\category_record;

/**
 * The exceptional circumstances categories table (DESIGN 8.6), template local_strathpenalty/categories_table.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class categories_table implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param category_record[] $categories Categories in display order.
     * @param array<int, bool> $inuse Category id => whether any exceptional circumstances record uses it.
     */
    public function __construct(
        /** @var category_record[] Categories in display order. */
        protected readonly array $categories,
        /** @var array<int, bool> Category id => in use. */
        protected readonly array $inuse,
    ) {
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output The renderer.
     * @return array
     */
    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $baseurl = new \moodle_url('/local/strathpenalty/categories.php');
        $count = count($this->categories);
        $rows = [];
        foreach (array_values($this->categories) as $index => $category) {
            $actionurl = function (string $action) use ($baseurl, $category): string {
                $params = ['action' => $action, 'id' => $category->id, 'sesskey' => sesskey()];
                return (new \moodle_url($baseurl, $params))->out(false);
            };
            $inuse = !empty($this->inuse[$category->id]);
            $deleteurl = new \moodle_url($baseurl, ['action' => 'delete', 'id' => $category->id]);
            $rows[] = [
                'id' => $category->id,
                'name' => $category->get_display_name(),
                'visible' => $category->visible,
                'inuse' => $inuse,
                'editurl' => (new \moodle_url($baseurl, ['action' => 'edit', 'id' => $category->id]))->out(false),
                'moveupurl' => $index > 0 ? $actionurl('moveup') : null,
                'movedownurl' => $index < $count - 1 ? $actionurl('movedown') : null,
                'hideurl' => $category->visible ? $actionurl('hide') : null,
                'showurl' => $category->visible ? null : $actionurl('show'),
                'deleteurl' => $inuse ? null : $deleteurl->out(false),
            ];
        }
        return [
            'hasrows' => !empty($rows),
            'rows' => $rows,
            'addurl' => (new \moodle_url($baseurl, ['action' => 'add']))->out(false),
        ];
    }
}
