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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/strathpenalty/lib.php');
require_once($CFG->dirroot . '/grade/penalty/strathpenalty/lib.php');

/**
 * Where the working-day calendar link appears in a course and a category (ticket 30).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(navigation::class)]
final class navigation_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \context_course The course context. */
    private \context_course $coursecontext;

    /**
     * Set up: grade penalties on with this scheme, one course.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        \core_grades\penalty_manager::enable_module('assign');
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 1);
        $this->course = $this->getDataGenerator()->create_course();
        $this->coursecontext = \context_course::instance($this->course->id);
    }

    /**
     * Core's "Grade penalties" container for the course, as core builds it, or false when core removes it.
     *
     * @return \navigation_node|false
     */
    private function grade_penalties_node(): \navigation_node|false {
        $root = new \navigation_node(['text' => 'Course', 'key' => 'courseadmin']);
        \core_grades\penalty_manager::extend_navigation_course($root, $this->course, $this->coursecontext);
        return $root->get('gradepenalty', \navigation_node::TYPE_CONTAINER);
    }

    /**
     * The course admin ("More") node after local_strathpenalty's course callback.
     *
     * @return \navigation_node
     */
    private function more_node(): \navigation_node {
        $node = new \navigation_node(['text' => 'Course', 'key' => 'courseadmin']);
        local_strathpenalty_extend_navigation_course($node, $this->course, $this->coursecontext);
        return $node;
    }

    /**
     * Whether a node has the calendar link as a child.
     *
     * @param \navigation_node|false $node The node.
     * @return bool
     */
    private function has_calendar(\navigation_node|false $node): bool {
        return $node !== false && $node->get(navigation::NODE_KEY, \navigation_node::TYPE_SETTING) !== false;
    }

    /**
     * A user enrolled with a role, with optional capability overrides in the course.
     *
     * @param string $role Role shortname.
     * @param array<string, int> $overrides Capability => permission.
     * @return void
     */
    private function login_as(string $role, array $overrides = []): void {
        global $DB;
        $user = $this->getDataGenerator()->create_and_enrol($this->course, $role);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => $role], MUST_EXIST);
        foreach ($overrides as $capability => $permission) {
            assign_capability($capability, $permission, $roleid, $this->coursecontext->id, true);
        }
        $this->setUser($user);
    }

    /**
     * A manager (calendar and grade editing) gets the link in Grade penalties only.
     */
    public function test_manager_in_grade_penalties(): void {
        $this->login_as('manager');

        $this->assertTrue($this->has_calendar($this->grade_penalties_node()));
        $this->assertFalse($this->has_calendar($this->more_node()));
        $expected = new \moodle_url('/local/strathpenalty/calendar.php', ['contextid' => $this->coursecontext->id]);
        $link = $this->grade_penalties_node()->get(navigation::NODE_KEY, \navigation_node::TYPE_SETTING);
        $this->assertSame($expected->out(false), $link->action->out(false));
    }

    /**
     * A calendar manager without moodle/grade:edit gets the link in "More", and no Grade penalties node (its page offers
     * Recalculate penalties with no capability check, so it stays gated as decision I-8 has it).
     */
    public function test_calendar_only_in_more(): void {
        $this->login_as('editingteacher', [
            'local/strathpenalty:manageworkingdaycalendar' => CAP_ALLOW,
            'moodle/grade:edit' => CAP_PROHIBIT,
        ]);

        $this->assertFalse($this->grade_penalties_node());
        $this->assertTrue($this->has_calendar($this->more_node()));
    }

    /**
     * With the scheme's penalty plugin off, core builds no children, so a manager gets the link in "More".
     */
    public function test_plugin_disabled_in_more(): void {
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 0);
        $this->login_as('manager');

        $this->assertFalse($this->has_calendar($this->grade_penalties_node()));
        $this->assertTrue($this->has_calendar($this->more_node()));
    }

    /**
     * Without the calendar capability there is no link anywhere (an editing teacher by default).
     */
    public function test_no_capability_no_link(): void {
        $this->login_as('editingteacher');

        $this->assertFalse($this->has_calendar($this->grade_penalties_node()));
        $this->assertFalse($this->has_calendar($this->more_node()));
    }

    /**
     * The site course gets no course link.
     */
    public function test_site_course_no_link(): void {
        $this->setAdminUser();
        $this->course = get_site();
        $this->coursecontext = \context_course::instance(SITEID);

        $this->assertFalse($this->has_calendar($this->grade_penalties_node()));
        $this->assertFalse($this->has_calendar($this->more_node()));
    }

    /**
     * A category manager gets the link in the category settings.
     */
    public function test_category_settings(): void {
        $category = $this->getDataGenerator()->create_category();
        $categorycontext = \context_coursecat::instance($category->id);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $user->id, $categorycontext->id);
        $this->setUser($user);

        $node = new \navigation_node(['text' => 'Category', 'key' => 'categorysettings']);
        local_strathpenalty_extend_navigation_category_settings($node, $categorycontext);
        $this->assertTrue($this->has_calendar($node));
    }
}
