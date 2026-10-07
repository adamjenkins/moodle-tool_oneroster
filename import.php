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
 * Step 2 of a roster import: review the dry-run summary and commit.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_oneroster\local\importer;
use tool_oneroster\local\plan;
use tool_oneroster\local\validation_result;

$id = required_param('id', PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

admin_externalpage_setup('tool_oneroster_import', '', ['id' => $id], new moodle_url('/admin/tool/oneroster/import.php'));

$import = $DB->get_record('tool_oneroster_import', ['id' => $id], '*', MUST_EXIST);
$context = context_system::instance();
$fs = get_file_storage();
$files = $fs->get_area_files($context->id, 'tool_oneroster', 'package', $id, 'id', false);
$file = $files ? reset($files) : null;
$fatal = validation_result::from_json($import->errors)->is_fatal();

if ($confirm && confirm_sesskey()) {
    if ($import->status !== 'validated' || $fatal) {
        throw new moodle_exception('error:notconfirmable', 'tool_oneroster');
    }
    if (!$file || $file->get_contenthash() !== $import->contenthash) {
        throw new moodle_exception('error:packagegone', 'tool_oneroster');
    }
    $path = $file->copy_content_to_temp('tool_oneroster');
    $departaction = plan::from_json($import->summary)->get_departaction();
    $importer = new importer($path, $import->filename, $departaction !== '' ? $departaction : null);
    $importer->execute(true, $id);
    // The package holds pupils' personal data: keep it no longer than needed.
    $file->delete();
    @unlink($path);
    $failed = $importer->get_result()->is_fatal();
    redirect(
        new moodle_url('/admin/tool/oneroster/history.php', ['id' => $id]),
        get_string($failed ? 'importfailed' : 'importcommitted', 'tool_oneroster'),
        null,
        $failed ? \core\output\notification::NOTIFY_ERROR : \core\output\notification::NOTIFY_SUCCESS
    );
}

$summary = new \tool_oneroster\output\summary($import);
$data = $summary->export_for_template($OUTPUT);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('reviewimport', 'tool_oneroster'));
echo $OUTPUT->render_from_template('tool_oneroster/summary', $data);

if ($import->status === 'validated' && !$fatal && $file) {
    echo $OUTPUT->notification(get_string('dryrunnotice', 'tool_oneroster'), \core\output\notification::NOTIFY_INFO);
    echo html_writer::start_div('d-flex gap-2 mb-4');
    echo $OUTPUT->single_button(
        new moodle_url('/admin/tool/oneroster/import.php', ['id' => $id, 'confirm' => 1]),
        get_string('commitimport', 'tool_oneroster'),
        'post',
        ['type' => \core\output\single_button::BUTTON_PRIMARY]
    );
    echo $OUTPUT->single_button(new moodle_url('/admin/tool/oneroster/index.php'), get_string('cancel'), 'get');
    echo html_writer::end_div();
} else if ($fatal) {
    echo $OUTPUT->notification(get_string('packagerejected', 'tool_oneroster'), \core\output\notification::NOTIFY_ERROR);
}

echo $OUTPUT->render_from_template('tool_oneroster/errors', $data);
echo $OUTPUT->footer();
