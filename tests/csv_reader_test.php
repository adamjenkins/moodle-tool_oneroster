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

use PHPUnit\Framework\Attributes\CoversClass;
use tool_oneroster\local\csv_reader;
use tool_oneroster\local\validation_result;

/**
 * Tests for the RFC 4180 CSV reader.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(csv_reader::class)]
#[CoversClass(validation_result::class)]
final class csv_reader_test extends \advanced_testcase {
    /**
     * A byte-order mark is ignored and does not end up in the first column name.
     *
     * @return void
     */
    public function test_bom_is_ignored(): void {
        $result = new validation_result();
        $reader = csv_reader::parse("\xEF\xBB\xBF\"sourcedId\",\"title\"\r\n\"a\",\"b\"\r\n", 'x.csv', $result);
        $this->assertNotNull($reader);
        $this->assertTrue($reader->had_bom());
        $this->assertSame(['sourcedId', 'title'], $reader->get_header());
        $this->assertSame([2 => ['sourcedId' => 'a', 'title' => 'b']], $reader->get_rows());
        $this->assertSame(0, $result->count(validation_result::ERROR));
    }

    /**
     * Quoting: embedded comma, doubled quote, embedded line break, backslash kept literally.
     *
     * @return void
     */
    public function test_quoting(): void {
        $result = new validation_result();
        $csv = "\"sourcedId\",\"title\",\"subjects\"\r\n" .
            "\"c1\",\"6年1組 \"\"A\"\"\",\"国語,算数\"\r\n" .
            "\"c2\",\"line\nbreak\",\"C:\\\\path\\\\\"\r\n";
        $reader = csv_reader::parse($csv, 'classes.csv', $result);
        $rows = array_values($reader->get_rows());
        $this->assertSame('6年1組 "A"', $rows[0]['title']);
        $this->assertSame('国語,算数', $rows[0]['subjects']);
        $this->assertSame("line\nbreak", $rows[1]['title']);
        $this->assertSame('C:\\\\path\\\\', $rows[1]['subjects']);
    }

    /**
     * Header names are case-sensitive; a wrong-case column can still be found for the message.
     *
     * @return void
     */
    public function test_headers_are_case_sensitive(): void {
        $result = new validation_result();
        $reader = csv_reader::parse("\"SourcedId\",\"title\"\n\"a\",\"b\"\n", 'x.csv', $result);
        $this->assertFalse($reader->has_column('sourcedId'));
        $this->assertTrue($reader->has_column('SourcedId'));
        $this->assertSame('SourcedId', $reader->find_column_ignoring_case('sourcedId'));
        $this->assertNull($reader->find_column_ignoring_case('title'));
    }

    /**
     * A row with the wrong number of fields is reported and skipped; blank lines are ignored.
     *
     * @return void
     */
    public function test_column_count_mismatch(): void {
        $result = new validation_result();
        $reader = csv_reader::parse("\"a\",\"b\"\n\"1\",\"2\"\n\n\"3\"\n\"4\",\"5\"\n", 'x.csv', $result);
        $this->assertSame([2, 5], array_keys($reader->get_rows()));
        $this->assertSame(1, $result->count(validation_result::ERROR));
        $this->assertSame('columncount', $result->get_issues()[0]['code']);
        $this->assertSame(4, $result->get_issues()[0]['line']);
        $this->assertFalse($result->is_fatal());
    }

    /**
     * Non-UTF-8 content (Shift_JIS) and duplicate headers are fatal.
     *
     * @return void
     */
    public function test_fatal_problems(): void {
        $result = new validation_result();
        $sjis = mb_convert_encoding("\"title\"\n\"鈴木\"\n", 'SJIS-win', 'UTF-8');
        $this->assertNull(csv_reader::parse($sjis, 'users.csv', $result));
        $this->assertTrue($result->is_fatal());
        $this->assertTrue($result->has_code('notutf8'));

        $result = new validation_result();
        $this->assertNull(csv_reader::parse("\"a\",\"a\"\n\"1\",\"2\"\n", 'x.csv', $result));
        $this->assertTrue($result->has_code('duplicateheader'));

        $result = new validation_result();
        $this->assertNull(csv_reader::parse("  \n", 'x.csv', $result));
        $this->assertTrue($result->has_code('emptyfile'));
    }
}
