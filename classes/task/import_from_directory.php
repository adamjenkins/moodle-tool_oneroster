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
 * Every *.zip (any case) in "importdir" is committed in file-name order (RO_YYYYMMDD_… sorts by
 * date) with the site's departure action. A committed package is deleted: it holds pupils'
 * personal data and is no longer needed. A package that fails is moved to failed/ so the
 * administrator can read the report and fix it; the purge_departed task deletes it after
 * "failedpackagedays" days. A package whose content was already committed is deleted without
 * being imported again. Files modified in the last few minutes are left for the next run,
 * because they may still be arriving. The transfer from the 校務支援システム (SFTP etc.) is done
 * by the operating system. A directory inside Moodle's code or data directory is refused.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_from_directory extends \core\task\scheduled_task {
    /** @var int seconds a file must be unchanged before it is read (it may still be copied in) */
    public const MINAGE = 300;
    /** @var int default days a failed package is kept */
    public const DEFAULT_KEEPDAYS = 7;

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

        $dir = self::get_directory();
        if ($dir === null) {
            return;
        }
        clearstatcache();
        $files = self::list_packages($dir);
        $adminid = (int) get_admin()->id;

        foreach ($files as $file) {
            $name = basename($file);
            $mtime = @filemtime($file);
            if ($mtime === false || $mtime > time() - self::MINAGE) {
                mtrace("tool_oneroster: {$name} was modified in the last few minutes; it is left for the next run.");
                continue;
            }
            $hash = sha1_file($file);
            if ($DB->record_exists('tool_oneroster_import', ['contenthash' => $hash, 'status' => 'committed'])) {
                mtrace("tool_oneroster: {$name} was already imported; deleting it.");
                self::delete($file);
                continue;
            }
            mtrace("tool_oneroster: importing {$name}");
            $importer = new importer($file, $name);
            $importid = $importer->execute(true, null, $adminid);
            $result = $importer->get_result();
            mtrace("tool_oneroster: import {$importid}: " . ($result->is_fatal() ? 'failed' : 'committed') .
                ', errors ' . $result->count('error') . ', warnings ' . $result->count('warning'));
            if ($result->is_fatal()) {
                self::move($file, $dir . '/failed');
            } else {
                self::delete($file);
            }
        }
    }

    /**
     * The configured import directory, or null when it is unset or unusable.
     *
     * @param bool $verbose print why the directory cannot be used
     * @return string|null
     */
    private static function get_directory(bool $verbose = true): ?string {
        global $CFG;

        $dir = rtrim(trim((string) get_config('tool_oneroster', 'importdir')), '/');
        $problem = null;
        if ($dir === '') {
            $problem = 'no import directory configured.';
        } else if (!is_dir($dir) || !is_readable($dir)) {
            $problem = 'the import directory cannot be read.';
        } else {
            // Moving and deleting files inside Moodle's own code or data would be dangerous.
            $real = realpath($dir);
            if ($real === false || self::is_inside($real, $CFG->dirroot) || self::is_inside($real, $CFG->dataroot)) {
                $problem = 'the import directory must not be inside Moodle\'s code or data directory; nothing was imported.';
            }
        }
        if ($problem !== null) {
            if ($verbose) {
                mtrace('tool_oneroster: ' . $problem);
            }
            return null;
        }
        return $dir;
    }

    /**
     * Whether a resolved path is a directory or inside it.
     *
     * @param string $path resolved path
     * @param string $dir directory
     * @return bool
     */
    private static function is_inside(string $path, string $dir): bool {
        $dir = realpath($dir);
        if ($dir === false) {
            return false;
        }
        $dir = rtrim($dir, '/');
        return $path === $dir || str_starts_with($path, $dir . '/');
    }

    /**
     * Roster packages in a directory: *.zip in any letter case, sorted by name.
     *
     * @param string $dir
     * @return string[] paths
     */
    private static function list_packages(string $dir): array {
        $files = [];
        foreach (scandir($dir) ?: [] as $entry) {
            if (preg_match('/\.zip$/i', $entry) && is_file($dir . '/' . $entry)) {
                $files[] = $dir . '/' . $entry;
            }
        }
        sort($files, SORT_STRING);
        return $files;
    }

    /**
     * Delete a package that is no longer needed.
     *
     * @param string $file
     * @return void
     */
    private static function delete(string $file): void {
        if (!@unlink($file)) {
            mtrace('tool_oneroster: cannot delete ' . basename($file) . '; remove it by hand.');
        }
    }

    /**
     * Move a failed package out of the pickup directory.
     *
     * @param string $file
     * @param string $targetdir
     * @return void
     */
    private static function move(string $file, string $targetdir): void {
        global $CFG;

        if (!is_dir($targetdir) && !@mkdir($targetdir, $CFG->directorypermissions, true)) {
            mtrace('tool_oneroster: cannot create ' . basename($targetdir) . '/; the package stays in place.');
            return;
        }
        $target = $targetdir . '/' . basename($file);
        if (file_exists($target)) {
            $target = $targetdir . '/' . time() . '-' . basename($file);
        }
        if (!@rename($file, $target)) {
            mtrace('tool_oneroster: cannot move ' . basename($file) . '; the package stays in place.');
            return;
        }
        // Start the retention period now, not at the file's original modification time.
        @touch($target);
    }

    /**
     * Delete packages kept in failed/ (and processed/, used by earlier versions) after the retention period.
     *
     * Called by the purge_departed task.
     *
     * @param int|null $now current time (tests)
     * @return int packages deleted
     */
    public static function purge_kept_packages(?int $now = null): int {
        $dir = self::get_directory(false);
        if ($dir === null) {
            return 0;
        }
        $days = get_config('tool_oneroster', 'failedpackagedays');
        $days = ($days === false || $days === '') ? self::DEFAULT_KEEPDAYS : max(0, (int) $days);
        $cutoff = ($now ?? time()) - $days * DAYSECS;
        clearstatcache();
        $count = 0;
        foreach (['failed', 'processed'] as $sub) {
            if (!is_dir($dir . '/' . $sub)) {
                continue;
            }
            foreach (self::list_packages($dir . '/' . $sub) as $file) {
                $mtime = @filemtime($file);
                if ($mtime !== false && $mtime <= $cutoff && @unlink($file)) {
                    $count++;
                }
            }
        }
        return $count;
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
