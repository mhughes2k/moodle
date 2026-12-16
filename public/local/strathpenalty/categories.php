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
 * Exceptional circumstances categories admin page (DESIGN 8.6).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use local_strathpenalty\form\category_form;
use local_strathpenalty\local\category\category_api;
use local_strathpenalty\output\categories_table;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$action = optional_param('action', '', PARAM_ALPHA);

admin_externalpage_setup('local_strathpenalty_categories');
require_capability('moodle/site:config', context_system::instance());

$baseurl = new moodle_url('/local/strathpenalty/categories.php');
$heading = get_string('categories_heading', 'local_strathpenalty');

$category = null;
if ($action !== '' && $action !== 'add') {
    $id = required_param('id', PARAM_INT);
    $category = category_api::get($id);
    if ($category === null) {
        throw new moodle_exception('categories_error_notfound', 'local_strathpenalty');
    }
}

if (in_array($action, ['moveup', 'movedown', 'hide', 'show'], true)) {
    require_sesskey();
    if ($action === 'moveup' || $action === 'movedown') {
        category_api::move($category->id, $action === 'moveup' ? -1 : 1);
    } else {
        category_api::set_visible($category->id, $action === 'show');
    }
    redirect($baseurl);
}

if ($action === 'delete' && optional_param('confirm', 0, PARAM_BOOL)) {
    require_sesskey();
    if (category_api::delete($category->id)) {
        redirect($baseurl, get_string('categories_deleted', 'local_strathpenalty'), null, notification::NOTIFY_SUCCESS);
    }
    redirect($baseurl, get_string('categories_error_inuse', 'local_strathpenalty'), null, notification::NOTIFY_ERROR);
}

$form = null;
if ($action === 'add' || $action === 'edit') {
    $form = new category_form(new moodle_url($baseurl, ['action' => $action]));
    $form->set_data(['id' => $category ? $category->id : 0, 'action' => $action, 'name' => $category ? $category->name : '']);
    if ($form->is_cancelled()) {
        redirect($baseurl);
    }
    if ($data = $form->get_data()) {
        if ($category) {
            category_api::update($category->id, $data->name);
        } else {
            category_api::create($data->name);
        }
        redirect($baseurl, get_string('categories_saved', 'local_strathpenalty'), null, notification::NOTIFY_SUCCESS);
    }
}

echo $OUTPUT->header();
if ($action === 'delete') {
    echo $OUTPUT->heading($heading);
    $confirmurl = new moodle_url($baseurl, ['action' => 'delete', 'id' => $category->id, 'confirm' => 1]);
    echo $OUTPUT->confirm(
        get_string('categories_deleteconfirm', 'local_strathpenalty', $category->get_display_name()),
        new single_button($confirmurl, get_string('delete'), 'post', single_button::BUTTON_DANGER),
        $baseurl,
    );
} else if ($form !== null) {
    echo $OUTPUT->heading(get_string($category ? 'categories_edit' : 'categories_add', 'local_strathpenalty'));
    $form->display();
} else {
    $categories = category_api::get_all();
    $inuse = [];
    foreach ($categories as $record) {
        $inuse[$record->id] = category_api::is_in_use($record->id);
    }
    echo $OUTPUT->heading($heading);
    echo html_writer::tag('p', get_string('categories_intro', 'local_strathpenalty'));
    if (!category_api::has_visible()) {
        echo $OUTPUT->notification(get_string('categories_novisible', 'local_strathpenalty'), notification::NOTIFY_INFO);
    }
    echo $OUTPUT->render(new categories_table($categories, $inuse));
}
echo $OUTPUT->footer();
