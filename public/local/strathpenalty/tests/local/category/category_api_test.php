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

/**
 * Tests for the categories API.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\local\category;

/**
 * Tests for the categories API (DESIGN 4.8).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(category_api::class)]
final class category_api_test extends \advanced_testcase {
    /**
     * Ids of all categories in display order.
     *
     * @return int[]
     */
    private function ordered_ids(): array {
        return array_map(fn(category_record $category): int => $category->id, category_api::get_all());
    }

    /**
     * Create, update, show/hide, delete.
     *
     * @return void
     */
    public function test_crud(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->mock_clock_with_frozen(1760000400);

        $this->assertFalse(category_api::has_visible());
        $illness = category_api::create('  Illness  ');
        $this->assertSame('Illness', $illness->name);
        $this->assertTrue($illness->visible);
        $this->assertSame(0, $illness->sortorder);
        $this->assertSame(1760000400, $illness->timecreated);
        $this->assertSame((int) get_admin()->id, $illness->usermodified);
        $this->assertTrue(category_api::has_visible());

        $updated = category_api::update($illness->id, 'Illness or injury');
        $this->assertSame('Illness or injury', $updated->name);
        $this->assertSame('Illness or injury', category_api::get($illness->id)->name);

        category_api::set_visible($illness->id, false);
        $this->assertFalse(category_api::get($illness->id)->visible);
        $this->assertFalse(category_api::has_visible());
        $this->assertSame([], category_api::get_all(true));
        category_api::set_visible($illness->id, true);
        $this->assertTrue(category_api::get($illness->id)->visible);

        $hidden = category_api::create('Bereavement', false);
        $this->assertFalse($hidden->visible);
        $this->assertSame(1, $hidden->sortorder);

        $this->assertTrue(category_api::delete($hidden->id));
        $this->assertNull(category_api::get($hidden->id));

        $this->expectException(\coding_exception::class);
        category_api::create('   ');
    }

    /**
     * Creation appends; move swaps with the neighbour and renumbers 0..n-1; moves past the ends change nothing.
     *
     * @return void
     */
    public function test_ordering(): void {
        $this->resetAfterTest();
        $first = category_api::create('First');
        $second = category_api::create('Second');
        $third = category_api::create('Third');
        $this->assertSame([$first->id, $second->id, $third->id], $this->ordered_ids());

        category_api::move($third->id, -1);
        $this->assertSame([$first->id, $third->id, $second->id], $this->ordered_ids());

        category_api::move($first->id, 1);
        $this->assertSame([$third->id, $first->id, $second->id], $this->ordered_ids());

        category_api::move($third->id, -1);
        category_api::move($second->id, 1);
        $this->assertSame([$third->id, $first->id, $second->id], $this->ordered_ids());

        // Renumbered 0..n-1 even after a gap left by a delete.
        category_api::delete($first->id);
        category_api::move($second->id, -1);
        $this->assertSame([$second->id, $third->id], $this->ordered_ids());
        $this->assertSame([0, 1], array_map(
            fn(category_record $category): int => $category->sortorder,
            category_api::get_all()
        ));
    }

    /**
     * A category used by any record is not deleted (hide instead).
     *
     * @return void
     */
    public function test_hide_not_delete_when_in_use(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $submissionid = $this->get_submission_id((int) $assign->id, (int) $student->id);

        $category = category_api::create('Illness');
        $this->assertFalse(category_api::is_in_use($category->id));
        $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_excircs([
            'submissionid' => $submissionid,
            'duedate' => 0,
            'categoryid' => $category->id,
            'timerevoked' => 1760000400,
            'revokedby' => 2,
        ]);
        $this->assertTrue(category_api::is_in_use($category->id));
        $this->assertFalse(category_api::delete($category->id));
        $this->assertNotNull(category_api::get($category->id));

        category_api::set_visible($category->id, false);
        $this->assertFalse(category_api::get($category->id)->visible);
    }

    /**
     * An assign_submission row id for a user.
     *
     * @param int $assignid Assignment id.
     * @param int $userid User id.
     * @return int
     */
    private function get_submission_id(int $assignid, int $userid): int {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        [$course, $cm] = get_course_and_cm_from_instance($assignid, 'assign');
        $assign = new \assign(\context_module::instance($cm->id), $cm, $course);
        return (int) $assign->get_user_submission($userid, true)->id;
    }

    /**
     * find_by_name() is case-insensitive, trims, and compares formatted (multilang) names.
     *
     * @return void
     */
    public function test_find_by_name(): void {
        $this->resetAfterTest();
        $illness = category_api::create('Illness');
        $this->assertSame($illness->id, category_api::find_by_name('  ILLNESS ')->id);
        $this->assertNull(category_api::find_by_name('Bereavement'));
        $this->assertNull(category_api::find_by_name('   '));

        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        $multilang = category_api::create('<span lang="en" class="multilang">Caring duties</span>' .
            '<span lang="fr" class="multilang">Obligations familiales</span>');
        $this->assertSame($multilang->id, category_api::find_by_name('caring duties')->id);
        $this->assertSame($multilang->id, category_api::find_by_name(
            '<span lang="en" class="multilang">CARING DUTIES</span><span lang="de" class="multilang">Pflege</span>'
        )->id);
    }

    /**
     * find_or_create_hidden() returns an existing match, else a new hidden category at the end.
     *
     * @return void
     */
    public function test_find_or_create_hidden(): void {
        $this->resetAfterTest();
        $illness = category_api::create('Illness');
        $this->assertSame($illness->id, category_api::find_or_create_hidden('illness'));

        $newid = category_api::find_or_create_hidden('Jury service');
        $created = category_api::get($newid);
        $this->assertFalse($created->visible);
        $this->assertSame('Jury service', $created->name);
        $this->assertSame(1, $created->sortorder);
        $this->assertSame($newid, category_api::find_or_create_hidden('JURY SERVICE'));
        $this->assertCount(2, category_api::get_all());
    }

    /**
     * Category changes are written to the config log (ticket 18 decision 5; DESIGN amendment A3).
     *
     * @return void
     */
    public function test_changes_go_to_config_log(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $category = category_api::create('IT issues');
        category_api::update($category->id, 'IT problems');
        category_api::set_visible($category->id, false);

        $logs = $DB->get_records_select(
            'config_log',
            'plugin = :plugin AND ' . $DB->sql_like('name', ':name'),
            ['plugin' => 'local_strathpenalty', 'name' => 'category:%'],
            'id ASC'
        );
        $entries = array_map(fn($log) => [$log->name, $log->oldvalue, $log->value], array_values($logs));
        $this->assertSame([
            ['category:' . $category->id . ':name', null, 'IT issues'],
            ['category:' . $category->id . ':name', 'IT issues', 'IT problems'],
            ['category:' . $category->id . ':visible', '1', '0'],
        ], $entries);
    }
}
