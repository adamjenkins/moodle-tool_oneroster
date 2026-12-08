<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Import history and the report of one import.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = optional_param('id', 0, PARAM_INT);
$perpage = 50;

admin_externalpage_setup(
    'tool_oneroster_history',
    '',
    ['id' => $id],
    new moodle_url('/admin/tool/oneroster/history.php')
);

if ($id) {
    $import = $DB->get_record('tool_oneroster_import', ['id' => $id], '*', MUST_EXIST);
    $data = (new \tool_oneroster\output\summary($import))->export_for_template($OUTPUT);
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('importreport', 'tool_oneroster'));
    echo $OUTPUT->render_from_template('tool_oneroster/summary', $data);
    echo $OUTPUT->render_from_template('tool_oneroster/errors', $data);
    echo html_writer::link(new moodle_url('/admin/tool/oneroster/history.php'), get_string('backtohistory', 'tool_oneroster'));
    echo $OUTPUT->footer();
    die();
}

$baseurl = new moodle_url('/admin/tool/oneroster/history.php');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('history', 'tool_oneroster'));
if (!$DB->record_exists('tool_oneroster_import', [])) {
    echo $OUTPUT->notification(get_string('nohistory', 'tool_oneroster'), \core\output\notification::NOTIFY_INFO);
} else {
    $table = new \tool_oneroster\output\history_table($baseurl);
    $table->out($perpage, false);
}
echo $OUTPUT->footer();
