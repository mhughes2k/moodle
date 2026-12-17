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
 * Admin settings and pages for the University late penalty scheme (DESIGN 5.2).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Under Grades > Grade penalties, next to the core penalty plugins' own pages (ticket 30). Core's grades.php creates
// the 'gradepenalty' category before plugin settings load.
$ADMIN->add('gradepenalty', new admin_category('local_strathpenalty', get_string('pluginname', 'local_strathpenalty')));

$settings = new admin_settingpage('local_strathpenalty_settings', get_string('settings_heading', 'local_strathpenalty'));
if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configtext(
        'local_strathpenalty/policyurl',
        get_string('settings_policyurl', 'local_strathpenalty'),
        get_string('settings_policyurl_desc', 'local_strathpenalty'),
        '',
        PARAM_URL,
    ));
    $settings->add(new \local_strathpenalty\admin\feeds_setting(
        'local_strathpenalty/feeds',
        get_string('settings_feeds', 'local_strathpenalty'),
        get_string('settings_feeds_desc', 'local_strathpenalty'),
    ));
    $settings->add(new \local_strathpenalty\admin\bulkclosures_setting(
        'local_strathpenalty/bulkclosures',
        get_string('settings_bulkclosures', 'local_strathpenalty'),
        get_string('settings_bulkclosures_desc', 'local_strathpenalty'),
    ));
}
$ADMIN->add('local_strathpenalty', $settings);

$ADMIN->add('local_strathpenalty', new admin_externalpage(
    'local_strathpenalty_categories',
    get_string('categories_heading', 'local_strathpenalty'),
    new moodle_url('/local/strathpenalty/categories.php'),
    'moodle/site:config',
));

$ADMIN->add('local_strathpenalty', new admin_externalpage(
    'local_strathpenalty_calendar',
    get_string('calendar_heading', 'local_strathpenalty'),
    new moodle_url('/local/strathpenalty/calendar.php'),
    'local/strathpenalty:manageworkingdaycalendar',
));
