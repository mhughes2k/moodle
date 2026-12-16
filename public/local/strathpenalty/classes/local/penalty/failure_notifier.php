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
 * Teacher notification when a late penalty calculation fails.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\local\penalty;

/**
 * Tells the markers of an assignment that a grade was released without its late penalty (amendment A3).
 *
 * At most one message per assignment per rolling 24 hours, throttled through `local_strathpenalty_failalert`.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class failure_notifier {
    /** @var string The throttle table. */
    private const TABLE = 'local_strathpenalty_failalert';

    /**
     * Record a failed calculation and notify the assignment's markers unless already notified in the current window.
     *
     * Never throws.
     *
     * @param int $assignid The assignment id.
     * @param int $userid The student whose grade was released without its penalty.
     * @param int $attemptnumber The graded attempt number (-1 if unknown).
     * @param \Throwable $exception The failure.
     * @return void
     */
    public static function notify(int $assignid, int $userid, int $attemptnumber, \Throwable $exception): void {
        try {
            if ($assignid <= 0) {
                return;
            }
            $cm = get_coursemodule_from_instance('assign', $assignid);
            if (!$cm) {
                return;
            }
            $now = \core\di::get(\core\clock::class)->time();
            $count = self::record_failure($assignid, $now);
            if ($count === null) {
                return;
            }
            self::send($cm, $userid, $count);
        } catch (\Throwable $notifyexception) {
            debugging('local_strathpenalty failure notification failed: ' . $notifyexception->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Update the throttle row for the assignment (check, then write).
     *
     * @param int $assignid The assignment id.
     * @param int $now The current time.
     * @return int|null The failure count of a newly opened window (a message is due), or null when the window is open.
     */
    private static function record_failure(int $assignid, int $now): ?int {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['assignid' => $assignid]);
        if ($record === false) {
            $DB->insert_record(self::TABLE, (object) [
                'assignid' => $assignid,
                'windowstart' => $now,
                'affectedcount' => 1,
                'timenotified' => $now,
            ]);
            return 1;
        }
        if ($now - (int) $record->windowstart >= DAYSECS) {
            $record->windowstart = $now;
            $record->affectedcount = 1;
            $record->timenotified = $now;
            $DB->update_record(self::TABLE, $record);
            return 1;
        }
        $record->affectedcount = (int) $record->affectedcount + 1;
        $DB->update_record(self::TABLE, $record);
        return null;
    }

    /**
     * Send the message to every user who can grade the assignment.
     *
     * @param \stdClass $cm The course module record.
     * @param int $userid The student.
     * @param int $count The failure count in the current window.
     * @return void
     */
    private static function send(\stdClass $cm, int $userid, int $count): void {
        $context = \context_module::instance($cm->id);
        $recipients = get_enrolled_users($context, 'mod/assign:grade');
        if (empty($recipients)) {
            return;
        }
        $student = \core_user::get_user($userid);
        $url = new \moodle_url('/report/strathpenalty/index.php', ['contextid' => $context->id]);
        $params = (object) [
            'student' => $student ? fullname($student) : (string) $userid,
            'assignment' => format_string($cm->name, true, ['context' => $context]),
            'url' => $url->out(false),
            'count' => $count,
        ];
        $subject = get_string('calculationfailed_subject', 'local_strathpenalty', $params);
        $body = get_string('calculationfailed_body', 'local_strathpenalty', $params);
        $noreply = \core_user::get_noreply_user();

        foreach ($recipients as $recipient) {
            $message = new \core\message\message();
            $message->component = 'local_strathpenalty';
            $message->name = 'calculationfailed';
            $message->userfrom = $noreply;
            $message->userto = $recipient;
            $message->subject = $subject;
            $message->fullmessage = $body;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = text_to_html(s($body), false, false, true);
            $message->smallmessage = $subject;
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = $params->assignment;
            $message->courseid = (int) $cm->course;
            message_send($message);
        }
    }
}
