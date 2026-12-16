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

/**
 * Working-day calendar (read side; DESIGN 4.3). reset_cache() is foundation-implemented.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class working_day_calendar {
    /** @var array<string, ?string> Resolved closure dates ('Y-m-d' => label or null). */
    private array $closures;

    /** @var bool Whether Saturday and Sunday are non-working. */
    private bool $weekendsnonworking;

    /** @var \DateTimeZone The time zone of the calendar's local dates. */
    private \DateTimeZone $timezone;

    /**
     * Constructor.
     *
     * @param array<string, ?string> $closures Resolved closure dates ('Y-m-d' => label or null) after precedence rules.
     * @param bool $weekendsnonworking Whether Saturday and Sunday are non-working (false only in parity tests).
     * @param \DateTimeZone|null $timezone Time zone; default the site time zone.
     */
    public function __construct(array $closures = [], bool $weekendsnonworking = true, ?\DateTimeZone $timezone = null) {
        $this->closures = $closures;
        $this->weekendsnonworking = $weekendsnonworking;
        $this->timezone = $timezone ?? \core_date::get_server_timezone_object();
    }

    /**
     * Effective calendar for a context (module, course, category or system); cached through calendar_cache.
     *
     * @param \context|null $context The context; null or system = site-wide rows only.
     * @return self
     */
    public static function for_context(?\context $context = null): self {
        global $DB;
        if ($context !== null && $context->contextlevel == CONTEXT_SYSTEM) {
            $context = null;
        }
        $cachekey = $context ? (int) $context->id : 0;
        $cache = \core\di::get(calendar_cache::class);
        $cached = $cache->get($cachekey);
        if ($cached !== null) {
            return $cached;
        }

        $where = 'cal.contextid IS NULL';
        $params = [];
        if ($context !== null) {
            [$insql, $params] = $DB->get_in_or_equal($context->get_parent_context_ids(true), SQL_PARAMS_NAMED, 'ctx');
            $where .= " OR cal.contextid {$insql}";
        }
        $sql = "SELECT cal.id, cal.contextid, cal.calendardate, cal.kind, cal.label, ctx.depth
                  FROM {local_strathpenalty_calendar} cal
             LEFT JOIN {context} ctx ON ctx.id = cal.contextid
                 WHERE {$where}
              ORDER BY cal.id ASC";
        $records = $DB->get_records_sql($sql, $params);

        $calendar = new self(internal\precedence_resolver::resolve($records));
        $cache->set($cachekey, $calendar);
        return $calendar;
    }

    /**
     * Invalidate every cached calendar, in this process and in others.
     *
     * Foundation-implemented: the owning WP must not change this body. Called after every write to the calendar table.
     *
     * @return void
     */
    public static function reset_cache(): void {
        $revision = (int) get_config('local_strathpenalty', 'calendarrevision');
        set_config('calendarrevision', $revision + 1, 'local_strathpenalty');
        \core\di::get(calendar_cache::class)->reset();
    }

    /**
     * The calendar's time zone.
     *
     * @return \DateTimeZone
     */
    public function get_timezone(): \DateTimeZone {
        return $this->timezone;
    }

    /**
     * Whether a local date is a working date.
     *
     * @param string $ymd Local date, Y-m-d.
     * @return bool False for weekends (when enabled) and resolved closures.
     */
    public function is_working_date(string $ymd): bool {
        if ($this->weekendsnonworking && self::is_weekend($ymd)) {
            return false;
        }
        return !array_key_exists($ymd, $this->closures);
    }

    /**
     * Whether the local date of a timestamp is a working date.
     *
     * @param int $timestamp The timestamp.
     * @return bool
     */
    public function is_working_day(int $timestamp): bool {
        return $this->is_working_date($this->local_date($timestamp));
    }

    /**
     * Label of a closure date.
     *
     * @param string $ymd Local date, Y-m-d.
     * @return string|null Null when not a closure or unlabelled.
     */
    public function closure_label(string $ymd): ?string {
        return $this->closures[$ymd] ?? null;
    }

    /**
     * Non-working dates d with date($from) < d <= date($to), ascending.
     *
     * @param int $from Start timestamp (exclusive by local date).
     * @param int $to End timestamp (inclusive by local date).
     * @return non_working_date[]
     */
    public function non_working_dates_between(int $from, int $to): array {
        $dates = [];
        $day = (new \DateTimeImmutable('@' . $from))->setTimezone($this->timezone)->setTime(0, 0, 0);
        $last = $this->local_date($to);
        while (true) {
            $day = $day->modify('+1 day');
            $ymd = $day->format('Y-m-d');
            if (strcmp($ymd, $last) > 0) {
                break;
            }
            if (array_key_exists($ymd, $this->closures)) {
                $dates[] = new non_working_date($ymd, $day->getTimestamp(), non_working_date::KIND_CLOSURE, $this->closures[$ymd]);
            } else if ($this->weekendsnonworking && self::is_weekend($ymd)) {
                $dates[] = new non_working_date($ymd, $day->getTimestamp(), non_working_date::KIND_WEEKEND);
            }
        }
        return $dates;
    }

    /**
     * Local Y-m-d date of a timestamp in this calendar's time zone.
     *
     * @param int $timestamp The timestamp.
     * @return string
     */
    private function local_date(int $timestamp): string {
        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone($this->timezone)->format('Y-m-d');
    }

    /**
     * Whether a Y-m-d date is a Saturday or Sunday.
     *
     * @param string $ymd The date.
     * @return bool
     * @throws \coding_exception When the date is not a valid Y-m-d string.
     */
    private static function is_weekend(string $ymd): bool {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $ymd) {
            throw new \coding_exception('Invalid calendar date: ' . $ymd);
        }
        return (int) $date->format('N') >= 6;
    }
}
