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

namespace report_strathpenalty\event;

/**
 * Event fired when a late submissions report is viewed.
 *
 * @package    report_strathpenalty
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - string view: the view shown (activity, course or user).
 * }
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_viewed extends \core\event\base {
    /** @var string The activity (assignment) view. */
    public const VIEW_ACTIVITY = 'activity';

    /** @var string The course view. */
    public const VIEW_COURSE = 'course';

    /** @var string The cross-course view of one user. */
    public const VIEW_USER = 'user';

    /**
     * Create the event for a report view.
     *
     * @param \context $context The report context (module, course or system).
     * @param string $view One of the VIEW_* constants.
     * @param int $viewerid The user viewing the report.
     * @param int|null $relateduserid The user shown by the cross-course view, else null.
     * @return self
     */
    public static function create_for_view(\context $context, string $view, int $viewerid, ?int $relateduserid = null): self {
        $data = [
            'context' => $context,
            'userid' => $viewerid,
            'other' => ['view' => $view],
        ];
        if ($relateduserid !== null) {
            $data['relateduserid'] = $relateduserid;
        }
        return self::create($data);
    }

    #[\Override]
    protected function init(): void {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    #[\Override]
    public static function get_name(): string {
        return get_string('event_report_viewed', 'report_strathpenalty');
    }

    #[\Override]
    public function get_description(): string {
        if ($this->other['view'] === self::VIEW_USER) {
            return "The user with id '$this->userid' viewed the late submissions report for the user with id " .
                "'$this->relateduserid'.";
        }
        return "The user with id '$this->userid' viewed the {$this->other['view']} late submissions report for the " .
            "context with id '$this->contextid'.";
    }

    #[\Override]
    public function get_url(): \moodle_url {
        if ($this->other['view'] === self::VIEW_USER) {
            return new \moodle_url('/report/strathpenalty/user.php', ['userid' => $this->relateduserid]);
        }
        return new \moodle_url('/report/strathpenalty/index.php', ['contextid' => $this->contextid]);
    }

    #[\Override]
    protected function validate_data(): void {
        parent::validate_data();
        if (!isset($this->other['view'])) {
            throw new \coding_exception("The 'view' value must be set in other.");
        }
        $view = $this->other['view'];
        if (!in_array($view, [self::VIEW_ACTIVITY, self::VIEW_COURSE, self::VIEW_USER], true)) {
            throw new \coding_exception("The 'view' value must be activity, course or user.");
        }
        if ($view === self::VIEW_USER && empty($this->relateduserid)) {
            throw new \coding_exception('The relateduserid must be set for the user view.');
        }
        if ($view === self::VIEW_ACTIVITY && $this->contextlevel != CONTEXT_MODULE) {
            throw new \coding_exception('Context level must be CONTEXT_MODULE for the activity view.');
        }
        if ($view === self::VIEW_COURSE && $this->contextlevel != CONTEXT_COURSE) {
            throw new \coding_exception('Context level must be CONTEXT_COURSE for the course view.');
        }
    }

    #[\Override]
    public static function get_other_mapping(): bool {
        return false;
    }
}
