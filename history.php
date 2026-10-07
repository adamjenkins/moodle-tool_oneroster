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

use tool_oneroster\local\plan;
use tool_oneroster\local\validation_result;

$id = optional_param('id', 0, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
$perpage = 50;

admin_externalpage_setup(
    'tool_oneroster_history',
    '',
    ['id' => $id, 'page' => $page],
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

$total = $DB->count_records('tool_oneroster_import');
$imports = $DB->get_records('tool_oneroster_import', null, 'timecreated DESC, id DESC', '*', $page * $perpage, $perpage);
$userids = array_filter(array_unique(array_map(fn($r) => (int) $r->userid, $imports)));
$users = $userids ? \core\user::get_users_by_id($userids) : [];

$table = new html_table();
$table->head = [
    get_string('timecreated', 'tool_oneroster'),
    get_string('file', 'tool_oneroster'),
    get_string('status', 'tool_oneroster'),
    get_string('schoolyear', 'tool_oneroster'),
    get_string('importedby', 'tool_oneroster'),
    get_string('usercounts', 'tool_oneroster'),
    get_string('issuecountsshort', 'tool_oneroster'),
    '',
];
$table->attributes['class'] = 'generaltable table-sm';
foreach ($imports as $import) {
    $plan = plan::from_json($import->summary);
    $result = validation_result::from_json($import->errors);
    $by = isset($users[$import->userid]) ? fullname($users[$import->userid]) : '-';
    $table->data[] = [
        s(userdate($import->timecreated, get_string('strftimedatetimeshort', 'core_langconfig'))),
        s($import->filename),
        s(get_string('status_' . $import->status, 'tool_oneroster')),
        s((string) ($import->schoolyear ?? '')),
        s($by),
        s(get_string('usercountsvalue', 'tool_oneroster', (object) [
            'add' => $plan->get('user', 'add'),
            'update' => $plan->get('user', 'update'),
            'depart' => $plan->get('user', 'depart'),
        ])),
        s(get_string('issuecountsvalue', 'tool_oneroster', (object) [
            'errors' => $result->count(validation_result::ERROR),
            'warnings' => $result->count(validation_result::WARNING),
        ])),
        html_writer::link(
            new moodle_url('/admin/tool/oneroster/history.php', ['id' => $import->id]),
            get_string('view', 'tool_oneroster')
        ),
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('history', 'tool_oneroster'));
if (!$imports) {
    echo $OUTPUT->notification(get_string('nohistory', 'tool_oneroster'), \core\output\notification::NOTIFY_INFO);
} else {
    echo html_writer::table($table);
    echo $OUTPUT->paging_bar($total, $page, $perpage, new moodle_url('/admin/tool/oneroster/history.php'));
}
echo $OUTPUT->footer();
