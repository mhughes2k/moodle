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

namespace report_strathpenalty\tests;

use local_strathpenalty\local\calendar\working_day_calendar;

/**
 * Shared fixtures for the late submission report tests.
 *
 * @package    report_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait report_fixture {
    /** @var int Due date used by the tests (Thursday 9 October 2025, 10:00 Europe/London). */
    protected static int $due = 1760000400;

    /**
     * Enable late penalties for assignments and reset the working-day calendar cache.
     *
     * @return void
     */
    protected function enable_penalties(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $this->setTimezone('Europe/London', 'Europe/London');
        \core_grades\penalty_manager::enable_module('assign');
        \core\plugininfo\gradepenalty::enable_plugin('strathpenalty', 1);
        working_day_calendar::reset_cache();
    }

    /**
     * Create an assignment with late penalties on.
     *
     * @param \stdClass $course The course.
     * @param array $settings Extra assignment settings.
     * @return \assign
     */
    protected function create_penalty_assignment(\stdClass $course, array $settings = []): \assign {
        $instance = $this->getDataGenerator()->create_module('assign', array_merge([
            'course' => $course->id,
            'duedate' => self::$due,
            'gradepenalty' => 1,
            'grade' => 100,
        ], $settings));
        [$course, $cm] = get_course_and_cm_from_instance($instance->id, 'assign');
        return new \assign(\context_module::instance($cm->id), $cm, $course);
    }

    /**
     * Create (or update) a user's submission with a status and submission time.
     *
     * @param \assign $assign The assignment.
     * @param int $userid The student.
     * @param int $timemodified The submission time.
     * @param string $status The submission status.
     * @return \stdClass The fresh assign_submission row.
     */
    protected function submit(\assign $assign, int $userid, int $timemodified, string $status = 'submitted'): \stdClass {
        global $DB;
        $submission = $assign->get_user_submission($userid, true);
        $DB->update_record('assign_submission', (object) [
            'id' => $submission->id,
            'status' => $status,
            'timemodified' => $timemodified,
        ]);
        return $DB->get_record('assign_submission', ['id' => $submission->id], '*', MUST_EXIST);
    }

    /**
     * Create an exceptional circumstances record.
     *
     * @param \stdClass $submission The submission.
     * @param array $record Field overrides (duedate defaults to the test due date).
     * @return \stdClass The inserted record.
     */
    protected function create_excircs(\stdClass $submission, array $record = []): \stdClass {
        return $this->getDataGenerator()->get_plugin_generator('local_strathpenalty')->create_excircs(array_merge([
            'submissionid' => $submission->id,
            'duedate' => self::$due,
        ], $record));
    }

    /**
     * The rows a download of a system report would contain, formatted as for the download.
     *
     * The download itself ends in exit(), so this runs the same report instance (built with the 'download' parameter,
     * as report builder's download.php does) through the table's query and row formatting only.
     *
     * @param string $class The system report class.
     * @param \context $context The report context.
     * @param array $parameters Report parameters.
     * @return array<int, array<string, string>> Formatted rows keyed by column unique identifier, HTML stripped as the
     *     export does.
     */
    protected function download_rows(string $class, \context $context, array $parameters = []): array {
        $parameters['download'] = 'csv';
        // The CSV writer prints a byte order mark when the table starts downloading.
        // Each real request builds the report afresh; within one test the report manager reuses its instance.
        \core_reportbuilder\manager::reset_caches();
        ob_start();
        try {
            $report = \core_reportbuilder\system_report_factory::create($class, $context, '', '', 0, $parameters);
            $table = \core_reportbuilder\table\system_report_table::create(
                (int) $report->get_report_persistent()->get('id'),
                $report->get_parameters()
            );
            // The report instance was built with the download parameter; read its rows without starting a file.
            $table->is_downloading('');
            $table->define_baseurl(new \moodle_url('/report/strathpenalty/index.php'));
            $table->setup();
            $table->query_db(0, false);
        } finally {
            ob_end_clean();
        }
        $columns = $report->get_active_columns_by_alias();
        $rows = [];
        foreach ($table->rawdata as $raw) {
            $row = [];
            foreach ($table->format_row($raw) as $alias => $cell) {
                if (isset($columns[$alias])) {
                    $row[$columns[$alias]->get_unique_identifier()] =
                        trim(strip_tags(html_entity_decode((string) $cell, ENT_COMPAT)));
                }
            }
            $rows[] = $row;
        }
        $table->close_recordset();
        return $rows;
    }
}
