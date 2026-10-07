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

/**
 * Kana normalisation for OneRoster Japan Profile name readings.
 *
 * Shared rule, owned by this plugin: dev-docs/gakushu-e-portal/RELATIONS.md §3.3.
 * The Japan Profile tolerates hiragana and half-width kana in the kana columns, while
 * 相互運用標準モデル Ver. 6.00 requires full-width katakana (SPEC-NOTES OR-12, OR-15).
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class kana {
    /**
     * Normalise a kana reading to full-width katakana.
     *
     * 1. half-width katakana to full-width, voiced marks merged (mb_convert_kana 'KV');
     * 2. hiragana to katakana (mb_convert_kana 'C');
     * 3. trim (ASCII whitespace and the ideographic space U+3000).
     *
     * Callers that must report a change compare with {@see self::needs_normalising()}.
     *
     * @param string $s the raw value
     * @return string the normalised value
     */
    public static function normalise(string $s): string {
        $s = mb_convert_kana($s, 'KV', 'UTF-8');
        $s = mb_convert_kana($s, 'C', 'UTF-8');
        return self::trim($s);
    }

    /**
     * Whether normalisation changes the value (the importer then adds a warning).
     *
     * @param string $s the raw value
     * @return bool
     */
    public static function needs_normalising(string $s): bool {
        return self::normalise($s) !== $s;
    }

    /**
     * Whether a (normalised) value is made only of full-width katakana and the usual separators.
     *
     * Allowed: katakana U+30A1–U+30FA, the prolonged sound mark ー, the middle dot ・, the
     * iteration marks ヽヾ, and ASCII or ideographic spaces between names.
     *
     * @param string $s the value to check
     * @return bool true for an empty string too
     */
    public static function is_katakana(string $s): bool {
        return (bool) preg_match('/^[\x{30A1}-\x{30FA}\x{30FB}\x{30FC}\x{30FD}\x{30FE} \x{3000}]*$/u', $s);
    }

    /**
     * Trim ASCII whitespace and ideographic spaces from both ends.
     *
     * @param string $s
     * @return string
     */
    private static function trim(string $s): string {
        return (string) preg_replace('/^[\s\x{3000}]+|[\s\x{3000}]+$/u', '', $s);
    }
}
