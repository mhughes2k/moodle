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
 * Tests for the step change.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\local\stepchange;

use local_strathpenalty\local\calendar\working_day_calendar;
use local_strathpenalty\local\category\category_api;

/**
 * Tests for the step change (DESIGN 9.2; tickets 14-16; I-11).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(step_change::class)]
final class step_change_test extends \advanced_testcase {
    /** @var int The --due-from date: 1 September 2027 00:00 Europe/London. */
    private int $duefrom;

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var array<string, \stdClass> Fixture assignments by name. */
    private array $assignments = [];

    /**
     * London time, frozen clock and strathlate configuration.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->setTimezone('Europe/London', 'Europe/London');
        working_day_calendar::reset_cache();
        $london = new \DateTimeZone('Europe/London');
        $this->duefrom = (new \DateTimeImmutable('2027-09-01', $london))->getTimestamp();
        $this->mock_clock_with_frozen((new \DateTimeImmutable('2027-08-20 10:00', $london))->getTimestamp());
        set_config('version', 2024100100, 'assignsubmission_strathlate');
        set_config(
            'exceptionalcircumstancereasons',
            "Illness\n  Bereavement  \n\nillness\nCaring duties\r\n",
            'assignsubmission_strathlate'
        );
        $this->course = $this->getDataGenerator()->create_course();
    }

    /**
     * Create the fixture assignments.
     *
     * - switchon: in scope, Grade penalty No, no opt-out => switched on.
     * - optedout: in scope, opt-out rows '1' then '0' (lowest id wins => opted out; conflict).
     * - notoptedout: in scope, opt-out rows '0' then '1' (lowest id wins => switched on; conflict).
     * - duplicate: in scope, opt-out rows '1' and '1' (duplicate but not conflicting => opted out).
     * - alreadyon: in scope, Grade penalty Yes.
     * - before: due before the cut-off (out of scope).
     * - scale: graded with a scale (out of scope).
     * - nodue: no due date (out of scope).
     *
     * @return void
     */
    private function create_fixtures(): void {
        $due = $this->duefrom + 10 * DAYSECS;
        $definitions = [
            'switchon' => ['duedate' => $this->duefrom, 'gradepenalty' => 0],
            'optedout' => ['duedate' => $due, 'gradepenalty' => 0],
            'notoptedout' => ['duedate' => $due, 'gradepenalty' => 0],
            'duplicate' => ['duedate' => $due, 'gradepenalty' => 0],
            'alreadyon' => ['duedate' => $due, 'gradepenalty' => 1],
            'before' => ['duedate' => $this->duefrom - 1, 'gradepenalty' => 0],
            'scale' => ['duedate' => $due, 'gradepenalty' => 0, 'grade' => -1],
            'nodue' => ['duedate' => 0, 'gradepenalty' => 0],
        ];
        foreach ($definitions as $name => $definition) {
            $this->assignments[$name] = $this->getDataGenerator()->create_module('assign', $definition + [
                'course' => $this->course->id,
                'name' => $name,
                'grade' => 100,
            ]);
        }
        $this->add_optout('optedout', '1');
        $this->add_optout('optedout', '0');
        $this->add_optout('notoptedout', '0');
        $this->add_optout('notoptedout', '1');
        $this->add_optout('duplicate', '1');
        $this->add_optout('duplicate', '1');
        $this->add_optout('before', '1');
        $this->add_optout('before', '0');
    }

    /**
     * Add a strathlate opt-out row.
     *
     * @param string $name Fixture assignment name.
     * @param string $value The value.
     * @return void
     */
    private function add_optout(string $name, string $value): void {
        global $DB;
        $DB->insert_record('assign_plugin_config', (object) [
            'assignment' => $this->assignments[$name]->id,
            'subtype' => 'assignsubmission',
            'plugin' => 'strathlate',
            'name' => 'optout',
            'value' => $value,
        ]);
    }

    /**
     * The Grade penalty setting of a fixture assignment.
     *
     * @param string $name Fixture assignment name.
     * @return int
     */
    private function gradepenalty(string $name): int {
        global $DB;
        return (int) $DB->get_field('assign', 'gradepenalty', ['id' => $this->assignments[$name]->id]);
    }

    /**
     * Fixture assignment id.
     *
     * @param string $name Fixture assignment name.
     * @return int
     */
    private function id(string $name): int {
        return (int) $this->assignments[$name]->id;
    }

    /**
     * Reasons are trimmed, non-empty and unique case-insensitively; presence follows the strathlate version.
     *
     * Pins deviation L19 (reasons become categories).
     *
     * @return void
     */
    public function test_strathlate_reasons_and_presence(): void {
        $this->assertTrue(step_change::strathlate_present());
        $this->assertSame(['Illness', 'Bereavement', 'Caring duties'], step_change::strathlate_reasons());
        unset_config('version', 'assignsubmission_strathlate');
        unset_config('exceptionalcircumstancereasons', 'assignsubmission_strathlate');
        $this->assertFalse(step_change::strathlate_present());
        $this->assertSame([], step_change::strathlate_reasons());
    }

    /**
     * A dry run reports what would happen and changes nothing.
     *
     * @return void
     */
    public function test_dry_run_changes_nothing(): void {
        global $DB;
        $this->create_fixtures();
        $manifest = make_request_directory() . '/manifest.csv';
        $assignbefore = $DB->get_records('assign', null, 'id', 'id, gradepenalty');
        $configbefore = $DB->count_records('assign_plugin_config');

        $result = (new step_change($this->duefrom, false, $manifest))->run();

        $this->assertTrue($result['strathlatepresent']);
        $this->assertSame(2, $result['switchedon']);
        $this->assertSame(2, $result['optedout']);
        $this->assertSame(1, $result['alreadyon']);
        $this->assertSame(5, $result['marked']);
        $this->assertSame(3, $result['categoriescreated']);
        $this->assertSame(['Illness', 'Bereavement', 'Caring duties'], $result['categories']);
        $this->assertEqualsCanonicalizing([$this->id('optedout'), $this->id('notoptedout')], $result['conflicts']);
        $this->assertSame('', $result['manifest']);
        $this->assertCount(5, $result['rows']);

        $this->assertEquals($assignbefore, $DB->get_records('assign', null, 'id', 'id, gradepenalty'));
        $this->assertSame($configbefore, $DB->count_records('assign_plugin_config'));
        $this->assertSame(0, $DB->count_records('local_strathpenalty_category'));
        $this->assertSame(0, late_restore::get_cutoff());
        $this->assertFileDoesNotExist($manifest);
    }

    /**
     * Execute switches on the in-scope assignments, carries opt-outs forward (lowest id wins), writes markers, the cut-off
     * and the manifest, and creates the missing categories.
     *
     * @return void
     */
    public function test_execute(): void {
        $this->create_fixtures();
        category_api::create('illness');
        $manifest = make_request_directory() . '/sub/manifest.csv';

        $result = (new step_change($this->duefrom, true, $manifest))->run();

        $this->assertSame(2, $result['switchedon']);
        $this->assertSame(2, $result['optedout']);
        $this->assertSame(1, $result['alreadyon']);
        $this->assertSame(5, $result['marked']);
        $this->assertSame(['Bereavement', 'Caring duties'], $result['categories']);
        $this->assertSame(2, $result['categoriescreated']);
        $this->assertEqualsCanonicalizing([$this->id('optedout'), $this->id('notoptedout')], $result['conflicts']);
        $this->assertSame($manifest, $result['manifest']);

        $this->assertSame(1, $this->gradepenalty('switchon'));
        $this->assertSame(1, $this->gradepenalty('notoptedout'));
        $this->assertSame(0, $this->gradepenalty('optedout'));
        $this->assertSame(0, $this->gradepenalty('duplicate'));
        $this->assertSame(1, $this->gradepenalty('alreadyon'));
        $this->assertSame(0, $this->gradepenalty('before'));
        $this->assertSame(0, $this->gradepenalty('scale'));
        $this->assertSame(0, $this->gradepenalty('nodue'));

        foreach (['switchon', 'notoptedout', 'optedout', 'duplicate', 'alreadyon'] as $name) {
            $this->assertTrue(late_restore::is_decided($this->id($name)), "{$name} should be marked");
        }
        foreach (['before', 'scale', 'nodue'] as $name) {
            $this->assertFalse(late_restore::is_decided($this->id($name)), "{$name} should not be marked");
        }
        $this->assertSame($this->duefrom, late_restore::get_cutoff());

        $names = array_map(fn($category) => $category->name, category_api::get_all());
        $this->assertSame(['illness', 'Bereavement', 'Caring duties'], array_values($names));
        foreach (category_api::get_all() as $category) {
            $this->assertTrue($category->visible);
        }

        $this->assertFileExists($manifest);
        $lines = array_map(
            fn(string $line): array => str_getcsv($line, ',', '"', ''),
            file($manifest, FILE_IGNORE_NEW_LINES)
        );
        $this->assertSame(step_change::MANIFEST_COLUMNS, $lines[0]);
        $this->assertCount(6, $lines);
        $actions = [];
        foreach (array_slice($lines, 1) as $line) {
            $row = array_combine(step_change::MANIFEST_COLUMNS, $line);
            $actions[$row['assignmentname']] = [$row['previousgradepenalty'], $row['action']];
            $this->assertEquals($this->course->id, $row['courseid']);
            $this->assertSame($this->course->shortname, $row['courseshortname']);
            $this->assertEquals($this->assignments[$row['assignmentname']]->cmid, $row['cmid']);
        }
        ksort($actions);
        $this->assertSame([
            'alreadyon' => ['1', step_change::ACTION_ALREADY_ON],
            'duplicate' => ['0', step_change::ACTION_OPTED_OUT],
            'notoptedout' => ['0', step_change::ACTION_SWITCHED_ON],
            'optedout' => ['0', step_change::ACTION_OPTED_OUT],
            'switchon' => ['0', step_change::ACTION_SWITCHED_ON],
        ], $actions);
    }

    /**
     * A rerun is idempotent: nothing more is switched or created.
     *
     * @return void
     */
    public function test_rerun_is_idempotent(): void {
        global $DB;
        $this->create_fixtures();
        $directory = make_request_directory();
        (new step_change($this->duefrom, true, $directory . '/first.csv'))->run();
        $markers = $DB->count_records('assign_plugin_config', ['plugin' => 'strathpenalty', 'name' => 'decided']);

        $result = (new step_change($this->duefrom, true, $directory . '/second.csv'))->run();

        $this->assertSame(0, $result['switchedon']);
        $this->assertSame(2, $result['optedout']);
        $this->assertSame(3, $result['alreadyon']);
        $this->assertSame(0, $result['categoriescreated']);
        $this->assertSame(3, $DB->count_records('local_strathpenalty_category'));
        $this->assertSame($markers, $DB->count_records('assign_plugin_config', ['plugin' => 'strathpenalty',
            'name' => 'decided']));
    }

    /**
     * With strathlate absent nothing is switched, marked or created; only the cut-off is stored (I-11).
     *
     * @return void
     */
    public function test_strathlate_absent(): void {
        global $DB;
        $this->create_fixtures();
        unset_config('version', 'assignsubmission_strathlate');
        $manifest = make_request_directory() . '/manifest.csv';

        $dryrun = (new step_change($this->duefrom, false, $manifest))->run();
        $this->assertFalse($dryrun['strathlatepresent']);
        $this->assertSame(0, late_restore::get_cutoff());

        $result = (new step_change($this->duefrom, true, $manifest))->run();
        $this->assertFalse($result['strathlatepresent']);
        $this->assertSame(0, $result['switchedon']);
        $this->assertSame(0, $result['marked']);
        $this->assertSame(0, $result['categoriescreated']);
        $this->assertSame([], $result['rows']);
        $this->assertSame(0, $this->gradepenalty('switchon'));
        $this->assertFalse(late_restore::is_decided($this->id('switchon')));
        $this->assertSame(0, $DB->count_records('local_strathpenalty_category'));
        $this->assertSame($this->duefrom, late_restore::get_cutoff());
        $this->assertFileDoesNotExist($manifest);
    }

    /**
     * Rollback switches back only the manifest's switched-on assignments, as a dry run unless executed.
     *
     * @return void
     */
    public function test_rollback(): void {
        $this->create_fixtures();
        $manifest = make_request_directory() . '/manifest.csv';
        (new step_change($this->duefrom, true, $manifest))->run();

        $this->assertSame(2, step_change::rollback($manifest, false));
        $this->assertSame(1, $this->gradepenalty('switchon'));

        $this->assertSame(2, step_change::rollback($manifest, true));
        $this->assertSame(0, $this->gradepenalty('switchon'));
        $this->assertSame(0, $this->gradepenalty('notoptedout'));
        // Already on before the step change: untouched.
        $this->assertSame(1, $this->gradepenalty('alreadyon'));

        // Rerunning the rollback finds nothing left to switch off.
        $this->assertSame(0, step_change::rollback($manifest, true));
    }

    /**
     * Rollback rejects a file that is not a manifest.
     *
     * @return void
     */
    public function test_rollback_rejects_other_files(): void {
        $path = make_request_directory() . '/other.csv';
        file_put_contents($path, "id,name\n1,x\n");
        $this->expectException(\moodle_exception::class);
        step_change::rollback($path, false);
    }
}
