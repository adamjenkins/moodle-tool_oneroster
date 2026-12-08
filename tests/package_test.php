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

namespace tool_oneroster;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/classes/roster_builder.php');

use PHPUnit\Framework\Attributes\CoversClass;
use tool_oneroster\local\package;
use tool_oneroster\local\validation_result;
use tool_oneroster\tests\roster_builder;

/**
 * Tests for package (ZIP + manifest) checks.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(package::class)]
final class package_test extends \advanced_testcase {
    /**
     * Open a fixture variant.
     *
     * @param string $variant
     * @param validation_result $result
     * @param string|null $name file name to report (default: the built name)
     * @return package|null
     */
    private function open(string $variant, validation_result $result, ?string $name = null): ?package {
        $path = roster_builder::build(make_request_directory(), $variant);
        return package::open($path, $name ?? basename($path), $result);
    }

    /**
     * A valid V6 package (1.2_JP) opens without issues.
     *
     * @return void
     */
    public function test_valid_package(): void {
        $result = new validation_result();
        $package = $this->open('valid', $result);
        $this->assertNotNull($package);
        $this->assertSame('1.2_JP', $package->get_manifest()['oneroster.version']);
        foreach (package::REQUIRED_FILES as $file) {
            $this->assertTrue($package->has_file($file), $file);
        }
        $this->assertFalse($package->has_file('demographics'));
        $this->assertSame([], $result->get_issues());
        $this->assertSame(40, strlen($package->get_contenthash()));
    }

    /**
     * The published Japan Profile's "1.2" is accepted with a notice (V6 p.92 expects 1.2_JP).
     *
     * @return void
     */
    public function test_version_12_accepted(): void {
        $result = new validation_result();
        $this->assertNotNull($this->open('manifest-12', $result));
        $this->assertTrue($result->has_code('version12'));
        $this->assertFalse($result->is_fatal());
    }

    /**
     * A delta manifest is rejected (V6 requires bulk; delta mode deferred).
     *
     * @return void
     */
    public function test_delta_rejected(): void {
        $result = new validation_result();
        $this->assertNull($this->open('delta-manifest', $result));
        $this->assertTrue($result->is_fatal());
        $this->assertTrue($result->has_code('deltanotsupported'));
    }

    /**
     * A required file declared bulk but missing is fatal.
     *
     * @return void
     */
    public function test_missing_file(): void {
        $result = new validation_result();
        $this->assertNull($this->open('missing-file', $result));
        $this->assertTrue($result->has_code('missingfile'));
    }

    /**
     * The RO_YYYYMMDD_<code>.zip name is a warning only (V6 p.89).
     *
     * @return void
     */
    public function test_zip_name_warning(): void {
        $result = new validation_result();
        $this->assertNotNull($this->open('valid', $result, 'roster.zip'));
        $this->assertTrue($result->has_code('zipname'));
        $this->assertFalse($result->is_fatal());
    }

    /**
     * Not a ZIP; no manifest; CSVs inside a folder.
     *
     * @return void
     */
    public function test_broken_packages(): void {
        $dir = make_request_directory();

        $result = new validation_result();
        file_put_contents($dir . '/plain.zip', 'not a zip');
        $this->assertNull(package::open($dir . '/plain.zip', 'RO_20260401_B113210000014.zip', $result));
        $this->assertTrue($result->has_code('notzip'));

        $zip = new \ZipArchive();
        $zip->open($dir . '/nested.zip', \ZipArchive::CREATE);
        foreach (roster_builder::files('valid') as $name => $content) {
            $zip->addFromString('export/' . $name, $content);
        }
        $zip->close();
        $result = new validation_result();
        $this->assertNull(package::open($dir . '/nested.zip', 'RO_20260401_B113210000014.zip', $result));
        $this->assertTrue($result->has_code('notatroot'));
        $this->assertTrue($result->has_code('nomanifest'));
    }

    /**
     * A file the manifest calls absent is warned about; non-rostering files are ignored.
     *
     * @return void
     */
    public function test_files_outside_manifest(): void {
        $dir = make_request_directory();
        $files = roster_builder::files('valid');
        $files['demographics.csv'] = "\"sourcedId\"\r\n\"x\"\r\n";
        $files['lineItems.csv'] = "\"sourcedId\"\r\n\"x\"\r\n";
        $zip = new \ZipArchive();
        $zip->open($dir . '/p.zip', \ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $result = new validation_result();
        $this->assertNotNull(package::open($dir . '/p.zip', 'RO_20260401_B113210000014.zip', $result));
        $this->assertTrue($result->has_code('filenotinmanifest'));
        $this->assertTrue($result->has_code('fileignored'));
        $this->assertFalse($result->is_fatal());
    }

    /**
     * Demographics and non-rostering files are noted as present but never read into memory.
     *
     * @return void
     */
    public function test_ignored_files_not_read(): void {
        $dir = make_request_directory();
        $files = roster_builder::files('valid');
        $files['demographics.csv'] = "\"sourcedId\"\r\n\"x\"\r\n";
        $files['lineItems.csv'] = "\"sourcedId\"\r\n\"x\"\r\n";
        $zip = new \ZipArchive();
        $zip->open($dir . '/p.zip', \ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $result = new validation_result();
        $package = package::open($dir . '/p.zip', 'RO_20260401_B113210000014.zip', $result);
        $this->assertNotNull($package);
        $this->assertTrue($package->has_file('demographics'));
        $this->assertTrue($package->has_file('lineItems'));
        $this->assertNull($package->get_reader('demographics', $result));
        $this->assertNull($package->get_reader('lineItems', $result));
        $this->assertNotNull($package->get_reader('users', $result));
    }

    /**
     * The files read are capped in total; ignored files do not count towards the cap.
     *
     * @return void
     */
    public function test_total_size_cap(): void {
        $dir = make_request_directory();
        $files = roster_builder::files('valid');
        $read = 0;
        foreach ($files as $name => $content) {
            $read += strlen($content);
        }
        $files['lineItems.csv'] = str_repeat('x', 100000);
        $zip = new \ZipArchive();
        $zip->open($dir . '/p.zip', \ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        $result = new validation_result();
        $this->assertNotNull(package::open($dir . '/p.zip', 'RO_20260401_B113210000014.zip', $result, $read));
        $this->assertFalse($result->has_code('packagetoolarge'));

        $result = new validation_result();
        $this->assertNull(package::open($dir . '/p.zip', 'RO_20260401_B113210000014.zip', $result, $read - 1));
        $this->assertTrue($result->is_fatal());
        $this->assertTrue($result->has_code('packagetoolarge'));
    }
}
