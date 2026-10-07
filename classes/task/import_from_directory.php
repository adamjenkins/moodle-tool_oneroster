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

namespace tool_oneroster\task;

use tool_oneroster\local\importer;

/**
 * Imports roster packages dropped into the configured directory.
 *
 * Every *.zip in "importdir" is committed in file-name order (RO_YYYYMMDD_… sorts by date)
 * with the site's departure action, then moved to processed/ or failed/ inside that
 * directory. A package whose content was already committed is not imported again. The
 * transfer from the 校務支援システム (SFTP etc.) is done by the operating system.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_from_directory extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_importfromdirectory', 'tool_oneroster');
    }

    /**
     * Run the task.
     *
     * @return void
     */
    public function execute() {
        global $DB;

        $dir = rtrim(trim((string) get_config('tool_oneroster', 'importdir')), '/');
        if ($dir === '') {
            mtrace('tool_oneroster: no import directory configured.');
            return;
        }
        if (!is_dir($dir) || !is_readable($dir)) {
            mtrace('tool_oneroster: the import directory cannot be read.');
            return;
        }
        $files = glob($dir . '/*.zip') ?: [];
        sort($files, SORT_STRING);
        $adminid = (int) get_admin()->id;

        foreach ($files as $file) {
            $name = basename($file);
            $hash = sha1_file($file);
            if ($DB->record_exists('tool_oneroster_import', ['contenthash' => $hash, 'status' => 'committed'])) {
                mtrace("tool_oneroster: {$name} was already imported; moving it to processed/.");
                self::move($file, $dir . '/processed');
                continue;
            }
            mtrace("tool_oneroster: importing {$name}");
            $importer = new importer($file, $name);
            $importid = $importer->execute(true, null, $adminid);
            $result = $importer->get_result();
            mtrace("tool_oneroster: import {$importid}: " . ($result->is_fatal() ? 'failed' : 'committed') .
                ', errors ' . $result->count('error') . ', warnings ' . $result->count('warning'));
            self::move($file, $dir . ($result->is_fatal() ? '/failed' : '/processed'));
        }
    }

    /**
     * Move a processed package out of the pickup directory.
     *
     * @param string $file
     * @param string $targetdir
     * @return void
     */
    private static function move(string $file, string $targetdir): void {
        if (!is_dir($targetdir) && !@mkdir($targetdir, 0770, true)) {
            mtrace('tool_oneroster: cannot create ' . basename($targetdir) . '/; the package stays in place.');
            return;
        }
        $target = $targetdir . '/' . basename($file);
        if (file_exists($target)) {
            $target = $targetdir . '/' . time() . '-' . basename($file);
        }
        if (!@rename($file, $target)) {
            mtrace('tool_oneroster: cannot move ' . basename($file) . '; the package stays in place.');
        }
    }

    /**
     * Setting callback: enable the task when an import directory is set, disable it otherwise.
     *
     * @return void
     */
    public static function importdir_updated(): void {
        $task = \core\task\manager::get_scheduled_task(self::class);
        if (!$task) {
            return;
        }
        $enabled = trim((string) get_config('tool_oneroster', 'importdir')) !== '';
        if ($task->get_disabled() === $enabled) {
            $task->set_disabled(!$enabled);
            \core\task\manager::configure_scheduled_task($task);
        }
    }
}
