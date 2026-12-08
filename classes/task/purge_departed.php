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

use tool_oneroster\local\rollover;

/**
 * Deletes departed users after the retention period and removes roster packages kept too long:
 * uploaded packages never committed (after a day) and failed packages of the directory import
 * (after "failedpackagedays" days).
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class purge_departed extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_purgedeparted', 'tool_oneroster');
    }

    /**
     * Run the task.
     *
     * @return void
     */
    public function execute() {
        $days = (int) get_config('tool_oneroster', 'purgedepartedafterdays');
        $deleted = rollover::purge_departed($days);
        mtrace("tool_oneroster: deleted {$deleted} departed user(s).");
        $removed = self::purge_staged_packages();
        mtrace("tool_oneroster: removed {$removed} staged roster package(s).");
        $kept = import_from_directory::purge_kept_packages();
        mtrace("tool_oneroster: deleted {$kept} failed roster package(s) from the import directory.");
    }

    /**
     * Remove uploaded packages that were never committed within a day (they hold personal data).
     *
     * @param int|null $now current time (tests)
     * @return int packages removed
     */
    public static function purge_staged_packages(?int $now = null): int {
        global $DB;

        $now = $now ?? time();
        $fs = get_file_storage();
        $context = \context_system::instance();
        $count = 0;
        $files = $fs->get_area_files($context->id, 'tool_oneroster', 'package', false, 'itemid', false);
        foreach ($files as $file) {
            $import = $DB->get_record('tool_oneroster_import', ['id' => $file->get_itemid()]);
            $pending = $import && in_array($import->status, ['validated', 'committing'], true);
            if (!$pending || $import->timecreated < $now - DAYSECS) {
                $file->delete();
                $count++;
            }
        }
        return $count;
    }
}
