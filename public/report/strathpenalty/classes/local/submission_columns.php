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

namespace report_strathpenalty\local;

use core\lang_string;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use report_strathpenalty\output\due_date;
use report_strathpenalty\output\excircs_history;
use report_strathpenalty\output\line_list;

/**
 * Column builders shared by the activity and user system reports (rows from assign_submission).
 *
 * Computed columns (effective due date, band, marks deducted, exceptional circumstances) are not sortable and have no
 * filter (decision I-9).
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class submission_columns {
    /**
     * Constructor.
     *
     * @param string $entityname The (annotated) entity name the columns belong to.
     * @param string $submissionalias Alias of the assign_submission table.
     * @param submission_rows $rows Per-render computed values.
     */
    public function __construct(
        /** @var string The entity name the columns belong to. */
        private readonly string $entityname,
        /** @var string Alias of the assign_submission table. */
        private readonly string $submissionalias,
        /** @var submission_rows Per-render computed values. */
        private readonly submission_rows $rows,
    ) {
    }

    /**
     * Attempt number column (shown from 1).
     *
     * @return column
     */
    public function attempt(): column {
        return (new column('attempt', new lang_string('col_attempt', 'report_strathpenalty'), $this->entityname))
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$this->submissionalias}.attemptnumber")
            ->set_is_sortable(true)
            ->add_callback(static function (?int $attemptnumber): string {
                return $attemptnumber === null ? '' : (string) ($attemptnumber + 1);
            });
    }

    /**
     * Submission time column (sortable).
     *
     * @return column
     */
    public function submission_time(): column {
        return (new column('submissiontime', new lang_string('col_submissiontime', 'report_strathpenalty'), $this->entityname))
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$this->submissionalias}.timemodified")
            ->set_is_sortable(true)
            ->add_callback([format::class, 'userdate'], get_string('strftimedatetime', 'langconfig'));
    }

    /**
     * Group column: the group of a team row, or the submitter's groups in the course for an individual row.
     *
     * @return column
     */
    public function group(): column {
        $rows = $this->rows;
        return (new column('group', new lang_string('group'), $this->entityname))
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$this->submissionalias}.id", 'submissionid')
            ->add_callback(static function (?int $submissionid) use ($rows): string {
                $submission = $submissionid ? $rows->get_submission($submissionid) : null;
                if ($submission === null) {
                    return '';
                }
                $assign = $rows->get_assign((int) $submission->assignment);
                $context = $assign->get_context();
                if ((int) $submission->userid === 0) {
                    $group = (int) $submission->groupid > 0 ? groups_get_group((int) $submission->groupid) : false;
                    return $group ? format_string($group->name, true, ['context' => $context]) : '';
                }
                $groups = groups_get_all_groups((int) $assign->get_course()->id, (int) $submission->userid);
                $names = array_map(
                    static fn(\stdClass $group): string => format_string($group->name, true, ['context' => $context]),
                    $groups
                );
                return implode(', ', $names);
            });
    }

    /**
     * Effective due date column with the not-accurate flag.
     *
     * @return column
     */
    public function due_date(): column {
        $rows = $this->rows;
        return (new column(
            'effectiveduedate',
            new lang_string('col_effectiveduedate', 'report_strathpenalty'),
            $this->entityname
        ))
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$this->submissionalias}.id", 'submissionid')
            ->add_callback(static function (?int $submissionid) use ($rows): string {
                global $OUTPUT;
                $duedate = $submissionid ? $rows->get_due_date($submissionid) : null;
                if ($duedate === null) {
                    return '';
                }
                return $OUTPUT->render(new due_date($rows->format_date($duedate->duedate), $duedate->accurate));
            });
    }

    /**
     * Band column (shared status wording through status_text).
     *
     * @return column
     */
    public function band(): column {
        $rows = $this->rows;
        return (new column('band', new lang_string('col_band', 'report_strathpenalty'), $this->entityname))
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$this->submissionalias}.id", 'submissionid')
            ->add_callback(static function (?int $submissionid) use ($rows): string {
                return $submissionid ? s($rows->band_text($submissionid)) : '';
            });
    }

    /**
     * Marks deducted column (D17): the penalty core applied, from the gradebook (latest attempt) or the attempt's grade.
     *
     * @param int|null $userid Restrict to this user (cross-course view); null lists every team member as "Name: X".
     * @return column
     */
    public function marks_deducted(?int $userid = null): column {
        $rows = $this->rows;
        return (new column('marksdeducted', new lang_string('col_marksdeducted', 'report_strathpenalty'), $this->entityname))
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$this->submissionalias}.id", 'submissionid')
            ->add_callback(static function (?int $submissionid) use ($rows, $userid): string {
                global $OUTPUT;
                $submission = $submissionid ? $rows->get_submission($submissionid) : null;
                if ($submission === null) {
                    return '';
                }
                $assignid = (int) $submission->assignment;
                $deductions = $rows->get_deductions($submissionid, $userid);
                if ($userid !== null || (int) $submission->userid > 0) {
                    $deducted = reset($deductions);
                    return $deducted ? $rows->format_mark($assignid, $deducted) : '';
                }
                $list = new line_list('strathpenalty-deductions');
                foreach ($deductions as $memberid => $deducted) {
                    $list->add(get_string('memberdeduction', 'report_strathpenalty', (object) [
                        'name' => $rows->student_name($assignid, $memberid) ?? '',
                        'deducted' => $deducted ? $rows->format_mark($assignid, $deducted) : get_string('none'),
                    ]));
                }
                return $list->is_empty() ? '' : $OUTPUT->render($list);
            });
    }

    /**
     * Exceptional circumstances column: one line per record with its state (T13, D9).
     *
     * @return column
     */
    public function excircs(): column {
        $rows = $this->rows;
        return (new column('excircs', new lang_string('col_excircs', 'report_strathpenalty'), $this->entityname))
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$this->submissionalias}.id", 'submissionid')
            ->add_callback(static function (?int $submissionid) use ($rows): string {
                global $OUTPUT;
                if (!$submissionid) {
                    return '';
                }
                return $OUTPUT->render(new excircs_history($rows->get_history($submissionid)));
            });
    }
}
