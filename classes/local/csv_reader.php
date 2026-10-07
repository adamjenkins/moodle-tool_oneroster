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

namespace tool_oneroster\local;

/**
 * RFC 4180 CSV reader for OneRoster 1.2 CSV files.
 *
 * - UTF-8 only; a leading byte-order mark is tolerated and ignored (OneRoster CSV binding §3).
 * - Header names are kept exactly as written: lookups are case-sensitive.
 * - Quoted fields may contain commas, doubled quotes and line breaks; there is no backslash
 *   escape character (PHP's fgetcsv default would treat \" specially, so '' is passed).
 * - Rows whose field count differs from the header are reported and skipped.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class csv_reader {
    /** @var string UTF-8 byte-order mark. */
    private const BOM = "\xEF\xBB\xBF";

    /** @var string[] header names in file order */
    private array $header = [];
    /** @var array<int, array<string, string>> data rows keyed by row number (header = 1) */
    private array $rows = [];
    /** @var bool whether the content had a byte-order mark */
    private bool $hadbom = false;

    /**
     * Parse CSV content.
     *
     * @param string $content raw file bytes
     * @param string $filename name used in issues
     * @param validation_result $result issues are added here
     * @return self|null null when the file cannot be read at all (a fatal issue was added)
     */
    public static function parse(string $content, string $filename, validation_result $result): ?self {
        $reader = new self();
        if (str_starts_with($content, self::BOM)) {
            $content = substr($content, 3);
            $reader->hadbom = true;
        }
        if (!mb_check_encoding($content, 'UTF-8')) {
            $result->fatal('notutf8', $filename);
            return null;
        }
        if (trim($content) === '') {
            $result->fatal('emptyfile', $filename);
            return null;
        }

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $content);
        rewind($fh);

        $rownumber = 0;
        while (($fields = fgetcsv($fh, null, ',', '"', '')) !== false) {
            $rownumber++;
            if ($fields === [null] || $fields === ['']) {
                // A blank line.
                continue;
            }
            if (!$reader->header) {
                $reader->header = array_map(fn($h) => trim((string) $h), $fields);
                if (count(array_unique($reader->header)) !== count($reader->header)) {
                    $result->fatal('duplicateheader', $filename, $rownumber);
                    fclose($fh);
                    return null;
                }
                continue;
            }
            if (count($fields) !== count($reader->header)) {
                $result->error('columncount', $filename, $rownumber);
                continue;
            }
            $reader->rows[$rownumber] = array_combine($reader->header, array_map('strval', $fields));
        }
        fclose($fh);

        if (!$reader->header) {
            $result->fatal('emptyfile', $filename);
            return null;
        }
        return $reader;
    }

    /**
     * Header names in file order.
     *
     * @return string[]
     */
    public function get_header(): array {
        return $this->header;
    }

    /**
     * Whether a column exists (case-sensitive).
     *
     * @param string $name
     * @return bool
     */
    public function has_column(string $name): bool {
        return in_array($name, $this->header, true);
    }

    /**
     * A header name that matches $name only when case is ignored, for a helpful message.
     *
     * @param string $name
     * @return string|null
     */
    public function find_column_ignoring_case(string $name): ?string {
        foreach ($this->header as $h) {
            if (strcasecmp($h, $name) === 0 && $h !== $name) {
                return $h;
            }
        }
        return null;
    }

    /**
     * Data rows keyed by row number (the header is row 1).
     *
     * @return array<int, array<string, string>>
     */
    public function get_rows(): array {
        return $this->rows;
    }

    /**
     * Whether the file started with a byte-order mark.
     *
     * @return bool
     */
    public function had_bom(): bool {
        return $this->hadbom;
    }
}
