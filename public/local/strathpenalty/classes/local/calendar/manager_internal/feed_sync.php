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

namespace local_strathpenalty\local\calendar\manager_internal;

use local_strathpenalty\event\calendar_feed_sync_failed;
use local_strathpenalty\local\calendar\alerts;
use local_strathpenalty\local\calendar\calendar_manager;
use local_strathpenalty\local\calendar\feed_config;
use local_strathpenalty\local\calendar\ical_parser;

/**
 * Synchronises the configured closure feeds into the calendar (ticket 12 decision 8, DESIGN 3.5, 6.6, decision I-20).
 *
 * A successful sync replaces only that feed's rows; a failure keeps the previous rows, records the error, triggers
 * calendar_feed_sync_failed and alerts the admins once per failure streak. Feeds removed from the setting lose their rows.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class feed_sync {
    /** @var string The feed state table. */
    private const TABLE = 'local_strathpenalty_feed';

    /** @var int HTTP timeout in seconds. */
    private const TIMEOUT = 60;

    /**
     * Sync every configured feed and remove the rows of feeds no longer configured.
     *
     * @return array<string, bool> Feed name => success, for configured feeds.
     */
    public static function sync_all(): array {
        global $DB;
        $feeds = feed_config::get_feeds();
        $results = [];
        foreach ($feeds as $name => $url) {
            $results[$name] = self::sync_feed($name, $url);
        }

        // Feeds removed from the setting: delete their rows and their state (decision I-20).
        $sources = $DB->get_fieldset_select(
            'local_strathpenalty_calendar',
            'DISTINCT source',
            $DB->sql_like('source', ':prefix'),
            ['prefix' => calendar_manager::SOURCE_FEED_PREFIX . '%'],
        );
        $names = $DB->get_fieldset_select(self::TABLE, 'name', '1 = 1');
        foreach ($sources as $source) {
            $names[] = substr($source, strlen(calendar_manager::SOURCE_FEED_PREFIX));
        }
        foreach (array_unique($names) as $name) {
            if (array_key_exists($name, $feeds)) {
                continue;
            }
            if (preg_match(calendar_manager::FEED_NAME_PATTERN, $name)) {
                $removed = calendar_manager::delete_feed_rows($name);
                mtrace("Removed feed '{$name}': " . count($removed) . ' date(s) deleted.');
            }
            $DB->delete_records(self::TABLE, ['name' => $name]);
        }
        return $results;
    }

    /**
     * Sync one feed. Never throws.
     *
     * @param string $name Feed name.
     * @param string $url Feed URL.
     * @return bool True on success.
     */
    public static function sync_feed(string $name, string $url): bool {
        $now = \core\di::get(\core\clock::class)->time();
        try {
            $content = self::fetch($url);
            $dates = ical_parser::parse($content);
            $changed = calendar_manager::replace_feed_rows($name, $dates);
        } catch (\Throwable $exception) {
            self::record_failure($name, $exception->getMessage(), $now);
            return false;
        }
        $state = self::get_state($name, $now);
        $state->lastattempt = $now;
        $state->lastsuccess = $now;
        $state->lasterror = null;
        $state->numdates = count($dates);
        $state->lastchanged = $changed ? implode(',', $changed) : null;
        $state->alerted = 0;
        $state->timemodified = $now;
        self::save_state($state);
        mtrace("Feed '{$name}': " . count($dates) . ' date(s), ' . count($changed) . ' changed.');
        return true;
    }

    /**
     * Download a feed.
     *
     * @param string $url The URL.
     * @return string The content.
     * @throws \moodle_exception On a transport or HTTP error.
     */
    private static function fetch(string $url): string {
        $curl = new \curl();
        $content = $curl->get($url, [], ['CURLOPT_TIMEOUT' => self::TIMEOUT, 'CURLOPT_CONNECTTIMEOUT' => 20]);
        if ($curl->get_errno()) {
            throw new \moodle_exception('feed_error_fetch', 'local_strathpenalty', '', $curl->error);
        }
        $info = $curl->get_info();
        $httpcode = (int) ($info['http_code'] ?? 0);
        if ($httpcode < 200 || $httpcode >= 300) {
            throw new \moodle_exception('feed_error_http', 'local_strathpenalty', '', $httpcode);
        }
        return (string) $content;
    }

    /**
     * Record a failed sync: keep the rows, store the error, trigger the event and alert once per streak.
     *
     * @param string $name Feed name.
     * @param string $error Error message.
     * @param int $now Current time.
     * @return void
     */
    private static function record_failure(string $name, string $error, int $now): void {
        mtrace("Feed '{$name}' failed: {$error}");
        try {
            $error = \core_text::substr($error, 0, 1000);
            $state = self::get_state($name, $now);
            $state->lastattempt = $now;
            $state->lasterror = $error;
            $state->timemodified = $now;
            $alert = empty($state->alerted);
            $state->alerted = 1;
            self::save_state($state);
            calendar_feed_sync_failed::create_for_feed($name, $error)->trigger();
            if ($alert) {
                alerts::send_feed_failure($name, $error);
            }
        } catch (\Throwable $exception) {
            mtrace("Feed '{$name}': could not record the failure: " . $exception->getMessage());
        }
    }

    /**
     * The state row of a feed (a new unsaved one when absent).
     *
     * @param string $name Feed name.
     * @param int $now Current time.
     * @return \stdClass
     */
    private static function get_state(string $name, int $now): \stdClass {
        global $DB;
        $state = $DB->get_record(self::TABLE, ['name' => $name]);
        if ($state) {
            return $state;
        }
        return (object) [
            'name' => $name,
            'lastattempt' => 0,
            'lastsuccess' => 0,
            'lasterror' => null,
            'numdates' => 0,
            'lastchanged' => null,
            'alerted' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
    }

    /**
     * Insert or update a state row.
     *
     * @param \stdClass $state The state.
     * @return void
     */
    private static function save_state(\stdClass $state): void {
        global $DB;
        if (empty($state->id)) {
            $state->id = $DB->insert_record(self::TABLE, $state);
        } else {
            $DB->update_record(self::TABLE, $state);
        }
    }
}
