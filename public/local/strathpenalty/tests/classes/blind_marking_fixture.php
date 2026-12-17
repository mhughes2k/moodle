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

namespace local_strathpenalty\tests;

use local_strathpenalty\local\identity\anonymity;

/**
 * Blind-marking roles as Strathclyde sets them up (ticket 29): teachers have mod/assign:viewblinddetails prohibited; a
 * class administrator role allows it. A user with both roles sees identities only after switching to the class
 * administrator role.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait blind_marking_fixture {
    /** @var int|null The class administrator role id. */
    protected ?int $classadminroleid = null;

    /**
     * Set up the roles: Prohibit on editingteacher and teacher, a class administrator role with Allow.
     *
     * @return int The class administrator role id.
     */
    protected function set_up_blind_roles(): int {
        global $DB;
        $system = \context_system::instance();
        foreach (['editingteacher', 'teacher'] as $shortname) {
            $roleid = (int) $DB->get_field('role', 'id', ['shortname' => $shortname], MUST_EXIST);
            assign_capability(anonymity::CAPABILITY, CAP_PROHIBIT, $roleid, $system->id, true);
        }
        $this->classadminroleid = (int) create_role('Class administrator', 'classadmin', '', 'editingteacher');
        foreach (get_default_capabilities('editingteacher') as $capability => $permission) {
            assign_capability($capability, $permission, $this->classadminroleid, $system->id, true);
        }
        assign_capability(anonymity::CAPABILITY, CAP_ALLOW, $this->classadminroleid, $system->id, true);
        set_role_contextlevels($this->classadminroleid, [CONTEXT_COURSE, CONTEXT_MODULE]);
        accesslib_clear_all_caches_for_unit_testing();
        anonymity::reset_caches();
        return $this->classadminroleid;
    }

    /**
     * A user enrolled as editing teacher who also holds the class administrator role in the course.
     *
     * @param \stdClass $course The course.
     * @return \stdClass The user.
     */
    protected function create_dual_role_user(\stdClass $course): \stdClass {
        $generator = $this->getDataGenerator();
        $user = $generator->create_and_enrol($course, 'editingteacher');
        role_assign($this->classadminroleid, $user->id, \context_course::instance($course->id)->id);
        accesslib_clear_all_caches_for_unit_testing();
        return $user;
    }

    /**
     * Log in as the user and switch to the class administrator role in the course, as "Switch role to..." does.
     *
     * @param \stdClass $user The dual-role user.
     * @param \stdClass $course The course.
     * @return void
     */
    protected function switch_to_class_administrator(\stdClass $user, \stdClass $course): void {
        $this->setUser($user);
        role_switch($this->classadminroleid, \context_course::instance($course->id));
        anonymity::reset_caches();
    }

    /**
     * Reveal an assignment's identities, as "Reveal student identities" does.
     *
     * @param int $assignid The assignment id.
     * @return void
     */
    protected function reveal_identities(int $assignid): void {
        global $DB;
        $DB->set_field('assign', 'revealidentities', 1, ['id' => $assignid]);
        anonymity::reset_caches();
    }
}
