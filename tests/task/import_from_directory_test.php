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
     * Make a file look older than the task's "still being written" window.
     *
     * @param string $path
     * @return void
     */
    private static function age(string $path): void {
        touch($path, time() - HOURSECS);
    }

    /**
     * Run a task and return what it printed.
     *
     * @param \core\task\scheduled_task $task
     * @return string
     */
    private static function run_task(\core\task\scheduled_task $task): string {
        ob_start();
        $task->execute();
        return (string) ob_get_clean();
    }

    /**
     * Packages are committed in name order; a committed package is deleted, a failed one kept in failed/.
     *
     * @return void
     */
    public function test_imports_and_removes_packages(): void {
        global $DB;

        $dir = make_request_directory();
        set_config('importdir', $dir, 'tool_oneroster');
        $valid = roster_builder::build($dir, 'valid');
        $keep = make_request_directory() . '/' . basename($valid);
        copy($valid, $keep);
        $broken = make_request_directory();
        $brokenzip = roster_builder::build($broken, 'delta-manifest');
        $failedname = 'RO_20260402_' . roster_builder::SCHOOLCODE . '.zip';
        rename($brokenzip, $dir . '/' . $failedname);
        self::age($valid);
        self::age($dir . '/' . $failedname);

        $task = new import_from_directory();
        $output = self::run_task($task);

        $this->assertStringContainsString('committed', $output);
        $this->assertStringContainsString('failed', $output);
        $this->assertSame([], glob($dir . '/*.zip'));
        // The pupils' data is not kept once it is in Moodle.
        $this->assertFileDoesNotExist($dir . '/processed/' . basename($valid));
        $this->assertFileExists($dir . '/failed/' . $failedname);
        $this->assertEquals(9, $DB->count_records('tool_oneroster_user'));
        $this->assertEquals(1, $DB->count_records('tool_oneroster_import', ['status' => 'committed']));
        $this->assertEquals(1, $DB->count_records('tool_oneroster_import', ['status' => 'failed']));

        // The same package dropped again is not imported twice, and is not kept either.
        copy($keep, $valid);
        self::age($valid);
        $output = self::run_task($task);
        $this->assertStringContainsString('already imported', $output);
        $this->assertEquals(1, $DB->count_records('tool_oneroster_import', ['status' => 'committed']));
        $this->assertFileDoesNotExist($valid);
        $this->assertFileDoesNotExist($dir . '/processed/' . basename($valid));
    }

    /**
     * Upper-case .ZIP names are picked up; a file modified in the last few minutes is left for the next run.
     *
     * @return void
     */
    public function test_upper_case_names_and_files_still_arriving(): void {
        global $DB;

        $dir = make_request_directory();
        set_config('importdir', $dir, 'tool_oneroster');
        $zip = roster_builder::build($dir, 'valid');
        $upper = $dir . '/RO_20260401_' . roster_builder::SCHOOLCODE . '.ZIP';
        rename($zip, $upper);
        self::age($upper);

        $output = self::run_task(new import_from_directory());
        $this->assertStringContainsString('committed', $output);
        $this->assertFileDoesNotExist($upper);
        $this->assertEquals(1, $DB->count_records('tool_oneroster_import', ['status' => 'committed']));

        // A package still being copied in (modified just now) is not read half-written.
        $fresh = roster_builder::build($dir, 'nextyear');
        $output = self::run_task(new import_from_directory());
        $this->assertFileExists($fresh);
        $this->assertEquals(1, $DB->count_records('tool_oneroster_import'));
        $this->assertFileDoesNotExist($dir . '/failed/' . basename($fresh));
    }

    /**
     * Failed packages (and copies left in processed/ by earlier versions) are removed after the retention period.
     *
     * @return void
     */
    public function test_kept_packages_are_purged(): void {
        $dir = make_request_directory();
        set_config('importdir', $dir, 'tool_oneroster');
        mkdir($dir . '/failed');
        mkdir($dir . '/processed');
        $old = $dir . '/failed/RO_20260401_' . roster_builder::SCHOOLCODE . '.zip';
        $recent = $dir . '/failed/RO_20260402_' . roster_builder::SCHOOLCODE . '.zip';
        $legacy = $dir . '/processed/RO_20260301_' . roster_builder::SCHOOLCODE . '.zip';
        foreach ([$old, $recent, $legacy] as $path) {
            file_put_contents($path, 'roster');
        }
        touch($old, time() - 8 * DAYSECS);
        touch($legacy, time() - 8 * DAYSECS);
        touch($recent, time() - 6 * DAYSECS);

        self::run_task(new purge_departed());

        $this->assertFileDoesNotExist($old);
        $this->assertFileDoesNotExist($legacy);
        $this->assertFileExists($recent);
    }

    /**
     * An import directory inside Moodle's code or data directory is refused.
     *
     * @return void
     */
    public function test_directory_inside_dataroot_is_refused(): void {
        global $CFG, $DB;

        $dir = $CFG->dataroot . '/oneroster-drop-test';
        if (!is_dir($dir)) {
            mkdir($dir, $CFG->directorypermissions, true);
        }
        set_config('importdir', $dir, 'tool_oneroster');
        $zip = roster_builder::build($dir, 'valid');
        self::age($zip);

        $output = self::run_task(new import_from_directory());

        $this->assertFileExists($zip);
        $this->assertEquals(0, $DB->count_records('tool_oneroster_import'));
        $this->assertStringNotContainsString('committed', $output);
        unlink($zip);
        rmdir($dir);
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
