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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../oneroster_testcase.php');

use PHPUnit\Framework\Attributes\CoversClass;
use tool_oneroster\oneroster_testcase;
use tool_oneroster\tests\roster_builder;

/**
 * Tests for the scheduled directory import and the purge task.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(import_from_directory::class)]
#[CoversClass(purge_departed::class)]
final class import_from_directory_test extends oneroster_testcase {
    /**
     * Packages in the directory are committed in name order and moved to processed/ or failed/.
     *
     * @return void
     */
    public function test_imports_and_moves_packages(): void {
        global $DB;

        $dir = make_request_directory();
        set_config('importdir', $dir, 'tool_oneroster');
        roster_builder::build($dir, 'valid');
        $broken = make_request_directory();
        $brokenzip = roster_builder::build($broken, 'delta-manifest');
        rename($brokenzip, $dir . '/RO_20260402_' . roster_builder::SCHOOLCODE . '.zip');

        $task = new import_from_directory();
        ob_start();
        $task->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString('committed', $output);
        $this->assertStringContainsString('failed', $output);
        $this->assertSame([], glob($dir . '/*.zip'));
        $this->assertFileExists($dir . '/processed/RO_20260401_' . roster_builder::SCHOOLCODE . '.zip');
        $this->assertFileExists($dir . '/failed/RO_20260402_' . roster_builder::SCHOOLCODE . '.zip');
        $this->assertEquals(9, $DB->count_records('tool_oneroster_user'));
        $this->assertEquals(1, $DB->count_records('tool_oneroster_import', ['status' => 'committed']));
        $this->assertEquals(1, $DB->count_records('tool_oneroster_import', ['status' => 'failed']));

        // The same package dropped again is not imported twice.
        $name = 'RO_20260401_' . roster_builder::SCHOOLCODE . '.zip';
        copy($dir . '/processed/' . $name, $dir . '/' . $name);
        ob_start();
        $task->execute();
        $output = ob_get_clean();
        $this->assertStringContainsString('already imported', $output);
        $this->assertEquals(1, $DB->count_records('tool_oneroster_import', ['status' => 'committed']));
    }

    /**
     * Without a directory the task does nothing; setting one enables the task.
     *
     * @return void
     */
    public function test_directory_setting_enables_task(): void {
        $task = new import_from_directory();
        ob_start();
        $task->execute();
        $this->assertStringContainsString('no import directory', ob_get_clean());

        $this->assertTrue(\core\task\manager::get_scheduled_task(import_from_directory::class)->get_disabled());
        set_config('importdir', make_request_directory(), 'tool_oneroster');
        import_from_directory::importdir_updated();
        $this->assertFalse(\core\task\manager::get_scheduled_task(import_from_directory::class)->get_disabled());
        set_config('importdir', '', 'tool_oneroster');
        import_from_directory::importdir_updated();
        $this->assertTrue(\core\task\manager::get_scheduled_task(import_from_directory::class)->get_disabled());
    }

    /**
     * Staged (uploaded, unconfirmed) packages older than a day are removed.
     *
     * @return void
     */
    public function test_purge_staged_packages(): void {
        global $DB;

        $path = $this->build_package('valid');
        $importer = new \tool_oneroster\local\importer($path, basename($path));
        $importid = $importer->execute(false);
        $fs = get_file_storage();
        $fs->create_file_from_pathname([
            'contextid' => \context_system::instance()->id, 'component' => 'tool_oneroster', 'filearea' => 'package',
            'itemid' => $importid, 'filepath' => '/', 'filename' => basename($path),
        ], $path);
        $created = (int) $DB->get_field('tool_oneroster_import', 'timecreated', ['id' => $importid]);

        $this->assertSame(0, purge_departed::purge_staged_packages($created + 3600));
        $this->assertSame(1, purge_departed::purge_staged_packages($created + 2 * DAYSECS));
        $this->assertSame([], $fs->get_area_files(
            \context_system::instance()->id,
            'tool_oneroster',
            'package',
            $importid,
            'id',
            false
        ));
    }
}
