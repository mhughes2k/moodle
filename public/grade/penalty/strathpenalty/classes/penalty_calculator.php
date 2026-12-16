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
 * Penalty calculator for the University late submission policy.
 *
 * @package    gradepenalty_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace gradepenalty_strathpenalty;

use core_grades\penalty_container;
use gradepenalty_strathpenalty\event\penalty_calculation_failed;
use local_strathpenalty\local\penalty\failure_notifier;
use local_strathpenalty\local\penalty\penalty_engine;
use local_strathpenalty\local\penalty\penalty_result;
use local_strathpenalty\local\penalty\submission_lookup;
use local_strathpenalty\local\recalc\recalculation;
use local_strathpenalty\local\snapshot\snapshot_api;

/**
 * Thin adapter between core grade penalties and the local_strathpenalty penalty engine.
 *
 * Nothing ever escapes {@see self::calculate_penalty()}: core turns an exception into a fatal error.
 *
 * @package    gradepenalty_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class penalty_calculator extends \core_grades\penalty_calculator {
    /**
     * Calculate the late penalty and aggregate it into the container; record the breakdown snapshot.
     *
     * Never throws. On failure the grade is released without the late penalty, the failure is logged and the markers told.
     *
     * @param penalty_container $container The container from core.
     * @return void
     */
    #[\Override]
    public static function calculate_penalty(penalty_container $container): void {
        try {
            $result = penalty_engine::calculate($container);
        } catch (\Throwable $exception) {
            self::fail($container, null, $exception);
            return;
        }

        try {
            if (!$result->is_calculated()) {
                return;
            }
            if ($result->deduction > 0 && is_finite($result->deduction)) {
                $container->aggregate_penalty($result->deduction);
            }
        } catch (\Throwable $exception) {
            self::fail($container, $result, $exception);
            return;
        }

        try {
            $now = \core\di::get(\core\clock::class)->time();
            snapshot_api::upsert($result->to_snapshot($now));
        } catch (\Throwable $exception) {
            debugging('gradepenalty_strathpenalty: snapshot not saved: ' . $exception->getMessage(), DEBUG_DEVELOPER);
        }

        try {
            recalculation::check_team_consistency($result);
        } catch (\Throwable $exception) {
            debugging('gradepenalty_strathpenalty: team consistency check failed: ' . $exception->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Report a failed calculation: debugging, the failure event and the teacher notification. Never throws.
     *
     * @param penalty_container $container The container from core.
     * @param penalty_result|null $result The engine result, when the engine returned one.
     * @param \Throwable $exception The failure.
     * @return void
     */
    private static function fail(penalty_container $container, ?penalty_result $result, \Throwable $exception): void {
        debugging('gradepenalty_strathpenalty: ' . $exception->getMessage(), DEBUG_DEVELOPER);

        $assignid = 0;
        $userid = 0;
        $attemptnumber = -1;
        try {
            $userid = $container->get_userid();
            if ($result !== null) {
                $assignid = $result->assignid;
                $attemptnumber = $result->attemptnumber;
            } else {
                $gradeitem = $container->get_grade_item();
                if ($gradeitem->itemtype === 'mod' && $gradeitem->itemmodule === 'assign') {
                    $assignid = (int) $gradeitem->iteminstance;
                }
            }
            if ($assignid > 0 && $attemptnumber < 0 && $userid > 0) {
                $attemptnumber = submission_lookup::graded_attempt($assignid, $userid) ?? -1;
            }
        } catch (\Throwable $lookupexception) {
            // Keep whatever was found; the event still records the failure.
            $attemptnumber = -1;
        }

        try {
            $context = \context_system::instance();
            if ($assignid > 0) {
                $cm = get_coursemodule_from_instance('assign', $assignid);
                if ($cm) {
                    $context = \context_module::instance($cm->id);
                }
            }
            penalty_calculation_failed::create_for_failure($assignid, $userid, $attemptnumber, $context, $exception)
                ->trigger();
        } catch (\Throwable $eventexception) {
            debugging(
                'gradepenalty_strathpenalty: failure event not triggered: ' . $eventexception->getMessage(),
                DEBUG_DEVELOPER
            );
        }

        try {
            failure_notifier::notify($assignid, $userid, $attemptnumber, $exception);
        } catch (\Throwable $notifyexception) {
            debugging(
                'gradepenalty_strathpenalty: failure notification failed: ' . $notifyexception->getMessage(),
                DEBUG_DEVELOPER
            );
        }
    }
}
