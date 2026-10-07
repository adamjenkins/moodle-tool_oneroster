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
 * Rebuild the committed fixture ZIPs used by Behat (PHPUnit builds its own at run time).
 *
 * Standalone, no Moodle bootstrap: php tests/fixtures/build.php
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing
// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once(__DIR__ . '/../classes/roster_builder.php');

foreach (['valid', 'nextyear', 'kana-hiragana', 'duplicate-uuid', 'delta-manifest'] as $variant) {
    $dir = __DIR__ . '/' . $variant;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    foreach (glob($dir . '/*.zip') ?: [] as $old) {
        unlink($old);
    }
    echo \tool_oneroster\tests\roster_builder::build($dir, $variant) . PHP_EOL;
}
