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

use tool_oneroster\local\identity_bridge;
use tool_oneroster\local\importer;
use tool_oneroster\tests\roster_builder;

/**
 * Shared helpers for tool_oneroster tests.
 *
 * The identity layer is forced absent by default so these tests give the same result whether
 * or not ltisource_eportal is installed; identity_bridge_test covers the present path.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class oneroster_testcase extends \advanced_testcase {
    /**
     * Reset and force the identity layer absent.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        identity_bridge::force_availability(false);
    }

    /**
     * Restore identity-layer detection.
     *
     * @return void
     */
    protected function tearDown(): void {
        identity_bridge::force_availability(null);
        parent::tearDown();
    }

    /**
     * Build a fixture package.
     *
     * @param string $variant
     * @param array $options
     * @return string path
     */
    protected function build_package(string $variant = 'valid', array $options = []): string {
        return roster_builder::build(make_request_directory(), $variant, $options);
    }

    /**
     * Build and run a package.
     *
     * @param string $variant
     * @param bool $commit
     * @param string|null $departaction
     * @return importer
     */
    protected function run_import(string $variant = 'valid', bool $commit = true, ?string $departaction = null): importer {
        $path = $this->build_package($variant);
        $importer = new importer($path, basename($path), $departaction);
        $importer->execute($commit);
        return $importer;
    }

    /**
     * Moodle user id of a fixture person.
     *
     * @param string $key e.g. 's1'
     * @return int
     */
    protected function userid(string $key): int {
        global $DB;
        return (int) $DB->get_field('user', 'id', ['username' => roster_builder::username($key), 'deleted' => 0], MUST_EXIST);
    }

    /**
     * Course id by full name.
     *
     * @param string $fullname
     * @return int
     */
    protected function courseid(string $fullname): int {
        global $DB;
        return (int) $DB->get_field('course', 'id', ['fullname' => $fullname], MUST_EXIST);
    }

    /**
     * Issue codes of a result.
     *
     * @param importer $importer
     * @return string[]
     */
    protected function issue_codes(importer $importer): array {
        return array_values(array_unique(array_column($importer->get_result()->get_issues(), 'code')));
    }
}
