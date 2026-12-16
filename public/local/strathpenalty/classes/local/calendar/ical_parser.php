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
 * Minimal iCalendar (RFC 5545) reader turning closure feed events into local dates (DESIGN 6.6, ticket 12 decision 8).
 *
 * Every non-cancelled VEVENT contributes each local date (site time zone) it covers: all-day events cover DTSTART up
 * to but excluding DTEND; timed events cover every local date they touch, excluding an end exactly at midnight.
 * Recurrence rules are not expanded (only the first occurrence counts).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ical_parser {
    /** @var int Longest event span accepted, in days (longer events are clipped). */
    public const MAX_EVENT_DAYS = 366;

    /**
     * Parse feed content into dates.
     *
     * @param string $content The iCalendar text.
     * @param \DateTimeZone|null $timezone Local time zone; default the site time zone.
     * @return array<string, ?string> 'Y-m-d' => label (the first non-empty event summary for that date) or null, sorted.
     * @throws \moodle_exception When the content is not an iCalendar file or has no usable event.
     */
    public static function parse(string $content, ?\DateTimeZone $timezone = null): array {
        $timezone = $timezone ?? \core_date::get_server_timezone_object();
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        // Unfold continuation lines (RFC 5545 3.1).
        $content = preg_replace('/\r\n[ \t]|\n[ \t]|\r[ \t]/', '', $content);
        $lines = preg_split('/\r\n|\r|\n/', $content);
        $first = '';
        foreach ($lines as $line) {
            if (trim($line) !== '') {
                $first = strtoupper(trim($line));
                break;
            }
        }
        if ($first !== 'BEGIN:VCALENDAR') {
            throw new \moodle_exception('feed_error_notical', 'local_strathpenalty');
        }

        $dates = [];
        $event = null;
        $eventsfound = 0;
        foreach ($lines as $line) {
            $line = rtrim($line);
            $upper = strtoupper($line);
            if ($upper === 'BEGIN:VEVENT') {
                $event = [];
                continue;
            }
            if ($upper === 'END:VEVENT') {
                if ($event !== null) {
                    $eventdates = self::event_dates($event, $timezone);
                    if ($eventdates !== null) {
                        $eventsfound++;
                        foreach ($eventdates as $date) {
                            $label = $event['SUMMARY']['value'] ?? null;
                            if (!isset($dates[$date]) || $dates[$date] === null) {
                                $dates[$date] = $label;
                            }
                        }
                    }
                }
                $event = null;
                continue;
            }
            if ($event === null) {
                continue;
            }
            $property = self::parse_property($line);
            if ($property !== null && !isset($event[$property['name']])) {
                $event[$property['name']] = $property;
            }
        }
        if ($eventsfound === 0) {
            throw new \moodle_exception('feed_error_noevents', 'local_strathpenalty');
        }
        ksort($dates);
        return $dates;
    }

    /**
     * Split a content line into name, parameters and value.
     *
     * @param string $line The unfolded line.
     * @return array{name: string, params: array<string, string>, value: string}|null Null when not a property line.
     */
    private static function parse_property(string $line): ?array {
        if (!preg_match('/^([A-Za-z0-9-]+)((?:;[^:]*)?):(.*)$/', $line, $matches)) {
            return null;
        }
        $params = [];
        if ($matches[2] !== '') {
            foreach (explode(';', substr($matches[2], 1)) as $param) {
                $parts = explode('=', $param, 2);
                if (count($parts) === 2) {
                    $params[strtoupper(trim($parts[0]))] = trim($parts[1], " \"");
                }
            }
        }
        $name = strtoupper($matches[1]);
        $value = $matches[3];
        if ($name === 'SUMMARY') {
            $value = trim(str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], [' ', ' ', ',', ';', '\\'], $value));
            $value = $value === '' ? null : clean_param($value, PARAM_TEXT);
        }
        return ['name' => $name, 'params' => $params, 'value' => $value];
    }

    /**
     * The local dates an event covers.
     *
     * @param array $event Properties by name.
     * @param \DateTimeZone $timezone Local time zone.
     * @return string[]|null Dates, or null when the event is cancelled or has no usable start.
     */
    private static function event_dates(array $event, \DateTimeZone $timezone): ?array {
        if (strtoupper(trim($event['STATUS']['value'] ?? '')) === 'CANCELLED' || !isset($event['DTSTART'])) {
            return null;
        }
        $start = self::parse_datetime($event['DTSTART'], $timezone);
        if ($start === null) {
            return null;
        }
        [$startmoment, $allday] = $start;
        $end = isset($event['DTEND']) ? self::parse_datetime($event['DTEND'], $timezone) : null;
        $endmoment = $end ? $end[0] : null;
        if ($endmoment === null && isset($event['DURATION'])) {
            try {
                $interval = new \DateInterval(ltrim(strtoupper(trim($event['DURATION']['value'])), '+'));
                $endmoment = $startmoment->add($interval);
            } catch (\Exception $exception) {
                $endmoment = null;
            }
        }

        if ($allday) {
            // All-day: DTEND is exclusive; no end means one day.
            $first = $startmoment;
            $last = ($endmoment !== null && $endmoment > $startmoment) ? $endmoment->modify('-1 day') : $startmoment;
        } else {
            $first = $startmoment->setTimezone($timezone);
            if ($endmoment === null || $endmoment <= $startmoment) {
                $last = $first;
            } else {
                $last = $endmoment->setTimezone($timezone);
                if ($last->format('H:i:s') === '00:00:00') {
                    $last = $last->modify('-1 day');
                }
            }
        }
        $firstdate = new \DateTimeImmutable($first->format('Y-m-d'), $timezone);
        $lastdate = $last->format('Y-m-d');
        $dates = [];
        $current = $firstdate;
        for ($i = 0; $i < self::MAX_EVENT_DAYS; $i++) {
            $date = $current->format('Y-m-d');
            if ($date > $lastdate && $dates) {
                break;
            }
            $dates[] = $date;
            if ($date >= $lastdate) {
                break;
            }
            $current = $current->modify('+1 day');
        }
        return $dates;
    }

    /**
     * Parse a DTSTART or DTEND property.
     *
     * @param array $property The property.
     * @param \DateTimeZone $timezone Local time zone (used for floating times and all-day dates).
     * @return array{0: \DateTimeImmutable, 1: bool}|null The moment and whether it is a date (all-day), or null if invalid.
     */
    private static function parse_datetime(array $property, \DateTimeZone $timezone): ?array {
        $value = strtoupper(trim($property['value']));
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $matches)) {
            if (!checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
                return null;
            }
            return [new \DateTimeImmutable("{$matches[1]}-{$matches[2]}-{$matches[3]}", $timezone), true];
        }
        if (!preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})(Z?)$/', $value, $matches)) {
            return null;
        }
        if (!checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
            return null;
        }
        $eventzone = $timezone;
        if ($matches[7] === 'Z') {
            $eventzone = new \DateTimeZone('UTC');
        } else if (!empty($property['params']['TZID'])) {
            try {
                $eventzone = new \DateTimeZone($property['params']['TZID']);
            } catch (\Exception $exception) {
                $eventzone = $timezone;
            }
        }
        $text = "{$matches[1]}-{$matches[2]}-{$matches[3]} {$matches[4]}:{$matches[5]}:{$matches[6]}";
        return [new \DateTimeImmutable($text, $eventzone), false];
    }
}
