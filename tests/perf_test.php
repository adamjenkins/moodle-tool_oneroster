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

require_once(__DIR__ . '/oneroster_testcase.php');

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Performance test: a 5,000-pupil roster (TASKLIST "performance test with 5,000+ users").
 *
 * Long-running: runs only with PHPUNIT_LONGTEST enabled and is grouped tool_oneroster_perf,
 * e.g. vendor/bin/phpunit --group tool_oneroster_perf (with PHPUNIT_LONGTEST in config.php).
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(local\importer::class)]
#[Group('tool_oneroster_perf')]
final class perf_test extends oneroster_testcase {
    /**
     * Import 5,000 pupils in 125 classes, then re-import with no changes.
     *
     * @return void
     */
    public function test_five_thousand_users(): void {
        global $DB;

        if (!PHPUNIT_LONGTEST) {
            $this->markTestSkipped('Set PHPUNIT_LONGTEST to run the 5,000-user import.');
        }
        $path = $this->build_package('perf', ['students' => 5000]);

        $start = microtime(true);
        $importer = new local\importer($path, basename($path));
        $importer->execute(true);
        $first = microtime(true) - $start;

        $this->assertFalse($importer->get_result()->is_fatal());
        $this->assertSame(5125, $importer->get_plan()->get('user', 'add'));
        $this->assertSame(125, $importer->get_plan()->get('course', 'add'));
        $this->assertEquals(5125, $DB->count_records('tool_oneroster_user'));

        $start = microtime(true);
        $importer = new local\importer($path, basename($path));
        $importer->execute(true);
        $second = microtime(true) - $start;
        $this->assertFalse($importer->get_plan()->has_changes());

        fwrite(STDERR, sprintf("\ntool_oneroster perf: first import %.1fs, re-import %.1fs\n", $first, $second));
    }
}
