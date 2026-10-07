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
 * Step 1 of a roster import: upload a OneRoster package and check it (dry run).
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_oneroster\local\importer;

admin_externalpage_setup('tool_oneroster_import');

$form = new \tool_oneroster\form\upload_form();
if ($data = $form->get_data()) {
    $filename = (string) $form->get_new_filename('package');
    $path = make_request_directory() . '/package.zip';
    if (!$form->save_file('package', $path, true)) {
        throw new moodle_exception('cannotsavefile', 'error');
    }
    $importer = new importer($path, $filename, $data->departaction);
    $importid = $importer->execute(false);
    if (!$importer->get_result()->is_fatal()) {
        // Keep the package until it is confirmed (import.php) or the purge task removes it.
        get_file_storage()->create_file_from_pathname([
            'contextid' => context_system::instance()->id,
            'component' => 'tool_oneroster',
            'filearea' => 'package',
            'itemid' => $importid,
            'filepath' => '/',
            'filename' => clean_filename($filename) ?: 'package.zip',
        ], $path);
    }
    redirect(new moodle_url('/admin/tool/oneroster/import.php', ['id' => $importid]));
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('importroster', 'tool_oneroster'));
$form->display();
if (has_capability('tool/oneroster:viewhistory', context_system::instance())) {
    echo html_writer::div(html_writer::link(
        new moodle_url('/admin/tool/oneroster/history.php'),
        get_string('history', 'tool_oneroster')
    ), 'mt-3');
}
echo $OUTPUT->footer();
