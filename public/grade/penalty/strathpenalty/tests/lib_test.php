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
 * Tests for the gradepenalty_strathpenalty navigation callbacks.
 *
 * @package    gradepenalty_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace gradepenalty_strathpenalty;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/grade/penalty/strathpenalty/lib.php');

/**
 * Tests for the "Late submissions" child of core's "Grade penalties" node (decision I-8).
 *
 * @package    gradepenalty_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('gradepenalty_strathpenalty_extend_navigation_course')]
#[\PHPUnit\Framework\Attributes\CoversFunction('gradepenalty_strathpenalty_extend_navigation_module')]
#[\PHPUnit\Framework\Attributes\CoversFunction('gradepenalty_strathpenalty_get_settings_url')]
final class lib_test extends \advanced_testcase {
    /** @var string The key of the node this plugin adds. */
    private const NODE_KEY = 'gradepenalty_strathpenalty';

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \cm_info The assignment's course module. */
    private \cm_info $cm;

    /**
     * Set up: penalties enabled, a course with an assignment.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        \core_grades\penalty_manager::enable_module('assign');
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 1);
        \local_strathpenalty\local\calendar\working_day_calendar::reset_cache();
        $this->course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'duedate' => time() + WEEKSECS,
            'gradepenalty' => 1,
            'grade' => 100,
        ]);
        $this->cm = get_fast_modinfo($this->course)->get_cm((int) $assign->cmid);
    }

    /**
     * Run the course callback as the current user.
     *
     * @return \navigation_node The container passed to the callback.
     */
    private function course_node(): \navigation_node {
        $node = new \navigation_node(['text' => 'Grade penalties', 'key' => 'gradepenalty']);
        gradepenalty_strathpenalty_extend_navigation_course(
            $node,
            $this->course,
            \context_course::instance($this->course->id)
        );
        return $node;
    }

    /**
     * Run the module callback as the current user.
     *
     * @return \navigation_node The container passed to the callback.
     */
    private function module_node(): \navigation_node {
        $node = new \navigation_node(['text' => 'Grade penalties', 'key' => 'gradepenalty']);
        gradepenalty_strathpenalty_extend_navigation_module($node, $this->cm);
        return $node;
    }

    /**
     * Data provider: role => [child in course node, child in module node].
     *
     * @return array
     */
    public static function roles_provider(): array {
        return [
            'student' => ['student', false, false],
            'non-editing teacher (no moodle/grade:edit in the course)' => ['teacher', false, true],
            'editing teacher' => ['editingteacher', true, true],
            'manager' => ['manager', true, true],
        ];
    }

    /**
     * The child is added exactly for roles holding both capabilities, and links to the right report.
     *
     * @param string $role Role shortname.
     * @param bool $incourse Expected child in the course node.
     * @param bool $inmodule Expected child in the module node.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('roles_provider')]
    public function test_child_by_role(string $role, bool $incourse, bool $inmodule): void {
        $user = $this->getDataGenerator()->create_and_enrol($this->course, $role);
        $this->setUser($user);

        $coursechild = $this->course_node()->get(self::NODE_KEY, \navigation_node::TYPE_SETTING);
        $modulechild = $this->module_node()->get(self::NODE_KEY, \navigation_node::TYPE_SETTING);

        $this->assertSame($incourse, $coursechild !== false);
        $this->assertSame($inmodule, $modulechild !== false);
        if ($incourse) {
            $expected = new \moodle_url(
                '/report/strathpenalty/index.php',
                ['contextid' => \context_course::instance($this->course->id)->id]
            );
            $this->assertSame($expected->out(false), $coursechild->action->out(false));
            $this->assertSame(get_string('nav_latesubmissions', 'gradepenalty_strathpenalty'), $coursechild->text);
        }
        if ($inmodule) {
            $expected = new \moodle_url(
                '/report/strathpenalty/index.php',
                ['contextid' => \context_module::instance($this->cm->id)->id]
            );
            $this->assertSame($expected->out(false), $modulechild->action->out(false));
        }
    }

    /**
     * Without the report capability there is no child, even with the grading capability.
     */
    public function test_no_child_without_report_capability(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability(
            'local/strathpenalty:viewlatesubmissionreport',
            CAP_PROHIBIT,
            $roleid,
            \context_course::instance($this->course->id)->id,
            true
        );
        $this->setUser($user);

        $this->assertFalse($this->course_node()->get(self::NODE_KEY, \navigation_node::TYPE_SETTING));
        $this->assertFalse($this->module_node()->get(self::NODE_KEY, \navigation_node::TYPE_SETTING));
    }

    /**
     * Without the grading capability there is no child, even with the report capability.
     */
    public function test_no_child_without_grading_capability(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        $coursecontextid = \context_course::instance($this->course->id)->id;
        assign_capability('moodle/grade:edit', CAP_PROHIBIT, $roleid, $coursecontextid, true);
        assign_capability('mod/assign:grade', CAP_PROHIBIT, $roleid, $coursecontextid, true);
        $this->setUser($user);

        $this->assertFalse($this->course_node()->get(self::NODE_KEY, \navigation_node::TYPE_SETTING));
        $this->assertFalse($this->module_node()->get(self::NODE_KEY, \navigation_node::TYPE_SETTING));
    }

    /**
     * Data provider: role => [Recalculate page reachable at course level, at activity level].
     *
     * @return array
     */
    public static function recalculate_provider(): array {
        return [
            'non-editing teacher' => ['teacher', false, true],
            'editing teacher' => ['editingteacher', true, true],
            'manager' => ['manager', true, true],
            'student' => ['student', false, false],
        ];
    }

    /**
     * Core keeps its "Grade penalties" node (the Recalculate penalties page) only when this plugin adds a child.
     *
     * @param string $role Role shortname.
     * @param bool $course Expected reachable at course level.
     * @param bool $module Expected reachable at activity level.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('recalculate_provider')]
    public function test_recalculate_page_reachable(string $role, bool $course, bool $module): void {
        $user = $this->getDataGenerator()->create_and_enrol($this->course, $role);
        $this->setUser($user);

        $root = new \navigation_node(['text' => 'Root', 'key' => 'root']);
        \core_grades\penalty_manager::extend_navigation_course(
            $root,
            $this->course,
            \context_course::instance($this->course->id)
        );
        $this->assertSame($course, $root->get('gradepenalty', \navigation_node::TYPE_CONTAINER) !== false);

        $page = new \moodle_page();
        $page->set_cm($this->cm, $this->course);
        $page->set_url(new \moodle_url('/mod/assign/view.php', ['id' => $this->cm->id]));
        $settings = new \settings_navigation($page);
        $modulesettings = new \navigation_node(['text' => 'Module', 'key' => 'modulesettings']);
        \core_grades\penalty_manager::extend_navigation_module($settings, $modulesettings);
        $this->assertSame($module, $modulesettings->get('gradepenalty', \navigation_node::TYPE_CONTAINER) !== false);
    }

    /**
     * The settings URL points at the local plugin's settings page.
     */
    public function test_get_settings_url(): void {
        $this->assertSame(
            (new \moodle_url('/admin/settings.php', ['section' => 'local_strathpenalty_settings']))->out(false),
            gradepenalty_strathpenalty_get_settings_url()->out(false)
        );
    }
}
