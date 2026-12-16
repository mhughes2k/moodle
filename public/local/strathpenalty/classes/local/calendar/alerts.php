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

use local_strathpenalty\local\scheme\scheme;

/**
 * Admin alerting for working-day calendar problems: the calendaralert message to site admins (DESIGN 6.6, decision I-4).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class alerts {
    /** @var int The site-wide calendar is stale when it has no closure in the next this many days. */
    public const STALE_DAYS = 183;

    /**
     * Whether the site-wide calendar is stale (no closure in the next STALE_DAYS days).
     *
     * @return bool
     */
    public static function is_stale(): bool {
        return !calendar_manager::has_upcoming_closures(self::STALE_DAYS);
    }

    /**
     * Send the stale-calendar alert at most once per stale period; clear the marker when no longer stale.
     *
     * @return bool True when an alert was sent.
     */
    public static function check_staleness(): bool {
        if (!self::is_stale()) {
            unset_config('stalealertsent', 'local_strathpenalty');
            return false;
        }
        if ((string) get_config('local_strathpenalty', 'stalealertsent') !== '') {
            return false;
        }
        $now = \core\di::get(\core\clock::class)->time();
        $params = (object) [
            'days' => self::STALE_DAYS,
            'url' => (new \moodle_url('/local/strathpenalty/calendar.php'))->out(false),
        ];
        self::send(
            get_string('alert_stale_subject', 'local_strathpenalty'),
            get_string('alert_stale_body', 'local_strathpenalty', $params),
        );
        set_config('stalealertsent', scheme::local_date($now), 'local_strathpenalty');
        return true;
    }

    /**
     * Alert admins that a feed failed to sync.
     *
     * @param string $feedname Feed name.
     * @param string $error The error message.
     * @return void
     */
    public static function send_feed_failure(string $feedname, string $error): void {
        $params = (object) [
            'feed' => $feedname,
            'error' => $error,
            'url' => (new \moodle_url('/local/strathpenalty/calendar.php'))->out(false),
        ];
        self::send(
            get_string('alert_feed_subject', 'local_strathpenalty', $params),
            get_string('alert_feed_body', 'local_strathpenalty', $params),
        );
    }

    /**
     * Send a calendaralert message to every site admin.
     *
     * @param string $subject Subject.
     * @param string $body Plain text body.
     * @return void
     */
    private static function send(string $subject, string $body): void {
        $noreply = \core_user::get_noreply_user();
        $url = new \moodle_url('/local/strathpenalty/calendar.php');
        foreach (get_admins() as $admin) {
            $message = new \core\message\message();
            $message->component = 'local_strathpenalty';
            $message->name = 'calendaralert';
            $message->userfrom = $noreply;
            $message->userto = $admin;
            $message->subject = $subject;
            $message->fullmessage = $body;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = text_to_html(s($body), false, false, true);
            $message->smallmessage = $subject;
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = get_string('calendar_heading', 'local_strathpenalty');
            $message->courseid = SITEID;
            message_send($message);
        }
    }
}
