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

namespace local_strathpenalty\local\identity;

/**
 * Whether a viewer may see students' real identities in an activity (ticket 29; deviation L28).
 *
 * The one place that decides whether late penalty pages hide identities. Blind marking is a mod_assign feature, so only
 * assignments can hide identities; any other module returns false. The assign rule is the grading table's
 * (`assign_grading_table`): identities are hidden while `blindmarking` is on and `revealidentities` is off, unless the
 * viewer has `mod/assign:viewblinddetails` in the module.
 *
 * The capability is always checked live with has_capability() in the module context, so a Prohibit on a teacher role
 * wins over an Allow on another role, and "Switch role to..." takes effect on the next request. Nothing here grants
 * sight of identities through this plugin's own capabilities or a system-level role. Only the assignment's settings are
 * cached, for the request.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class anonymity {
    /** @var string The capability that lets a viewer see identities on a blind-marked assignment. */
    public const CAPABILITY = 'mod/assign:viewblinddetails';

    /** @var array<int, bool> Whether an assignment is blind and not yet revealed, by assignment id (request cache). */
    private static array $blind = [];

    /**
     * Whether identities are hidden from the viewer in this activity.
     *
     * @param \cm_info|\stdClass $cm The course module (id, instance and modname are used).
     * @param int|null $viewerid The viewer; null for the current user.
     * @return bool
     */
    public static function hides_identity(\cm_info|\stdClass $cm, ?int $viewerid = null): bool {
        if (($cm->modname ?? '') !== 'assign') {
            return false;
        }
        if (!self::is_blind((int) $cm->instance)) {
            return false;
        }
        $context = \context_module::instance((int) $cm->id);
        return !has_capability(self::CAPABILITY, $context, $viewerid);
    }

    /**
     * Whether identities are hidden from the viewer in an assignment, by assignment id.
     *
     * @param int $assignid The assignment id.
     * @param int|null $viewerid The viewer; null for the current user.
     * @return bool
     */
    public static function hides_identity_for_assign(int $assignid, ?int $viewerid = null): bool {
        if (!self::is_blind($assignid)) {
            return false;
        }
        $cm = get_coursemodule_from_instance('assign', $assignid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return false;
        }
        return self::hides_identity($cm, $viewerid);
    }

    /**
     * The label shown in place of a student's name while identities are hidden: "Participant <number>", the number core
     * shows in the grading table for this assignment.
     *
     * @param \cm_info|\stdClass $cm The assignment's course module.
     * @param int $userid The student.
     * @return string
     */
    public static function anonymous_label(\cm_info|\stdClass $cm, int $userid): string {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        return get_string('hiddenuser', 'assign') . \assign::get_uniqueid_for_user_static((int) $cm->instance, $userid);
    }

    /**
     * Assignments whose identities are hidden from the viewer, optionally only in some courses.
     *
     * For reports that select rows across assignments in SQL (cross-course view, report source): the rows of these
     * assignments are left out.
     *
     * @param int|null $viewerid The viewer; null for the current user.
     * @param int[]|null $courseids Only assignments in these courses; null for the whole site.
     * @return int[] Assignment ids.
     */
    public static function hidden_assign_ids(?int $viewerid = null, ?array $courseids = null): array {
        global $DB;
        if ($courseids === []) {
            return [];
        }
        $params = ['modulename' => 'assign', 'blind' => 1, 'revealed' => 0];
        $coursesql = '';
        if ($courseids !== null) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_map('intval', $courseids), SQL_PARAMS_NAMED, 'course');
            $coursesql = "AND a.course {$insql}";
            $params += $inparams;
        }
        $records = $DB->get_records_sql(
            "SELECT a.id, cm.id AS cmid
               FROM {assign} a
               JOIN {modules} m ON m.name = :modulename
               JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = a.id
              WHERE a.blindmarking = :blind AND a.revealidentities = :revealed
                    {$coursesql}",
            $params
        );
        $hidden = [];
        foreach ($records as $record) {
            self::$blind[(int) $record->id] = true;
            $context = \context_module::instance((int) $record->cmid);
            if (!has_capability(self::CAPABILITY, $context, $viewerid)) {
                $hidden[] = (int) $record->id;
            }
        }
        return $hidden;
    }

    /**
     * Forget the cached assignment settings (tests, or after changing blind marking within one request).
     *
     * @return void
     */
    public static function reset_caches(): void {
        self::$blind = [];
    }

    /**
     * Whether an assignment is blind-marked and its identities not yet revealed.
     *
     * @param int $assignid The assignment id.
     * @return bool
     */
    private static function is_blind(int $assignid): bool {
        global $DB;
        if (!array_key_exists($assignid, self::$blind)) {
            $record = $DB->get_record('assign', ['id' => $assignid], 'id, blindmarking, revealidentities');
            self::$blind[$assignid] = $record && !empty($record->blindmarking) && empty($record->revealidentities);
        }
        return self::$blind[$assignid];
    }
}
