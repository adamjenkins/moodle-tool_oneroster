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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for kana normalisation (RELATIONS §3.3).
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(kana::class)]
final class kana_test extends \basic_testcase {
    /**
     * Inputs and expected outputs.
     *
     * @return array
     */
    public static function normalise_provider(): array {
        return [
            'katakana unchanged' => ['スズキ', 'スズキ', false],
            'hiragana' => ['すずき', 'スズキ', true],
            'half-width with voiced mark merged' => ['ｼﾞﾛｳ', 'ジロウ', true],
            'half-width handakuten' => ['ﾎﾟﾝ', 'ポン', true],
            'mixed hiragana and half-width' => ['いﾄｳ', 'イトウ', true],
            'ascii spaces trimmed' => [' タロウ ', 'タロウ', true],
            'ideographic spaces trimmed' => ["\u{3000}タロウ\u{3000}", 'タロウ', true],
            'inner space kept' => ['ヤマダ タロウ', 'ヤマダ タロウ', false],
            'prolonged sound mark' => ['ゆーま', 'ユーマ', true],
            'empty' => ['', '', false],
        ];
    }

    /**
     * Normalisation and change detection.
     *
     * @param string $input
     * @param string $expected
     * @param bool $changed
     * @return void
     */
    #[DataProvider('normalise_provider')]
    public function test_normalise(string $input, string $expected, bool $changed): void {
        $this->assertSame($expected, kana::normalise($input));
        $this->assertSame($changed, kana::needs_normalising($input));
    }

    /**
     * Katakana detection.
     *
     * @return void
     */
    public function test_is_katakana(): void {
        $this->assertTrue(kana::is_katakana('スズキ'));
        $this->assertTrue(kana::is_katakana('ヤマダ・タロウ'));
        $this->assertTrue(kana::is_katakana('ユーマ'));
        $this->assertTrue(kana::is_katakana(''));
        $this->assertFalse(kana::is_katakana('鈴木'));
        $this->assertFalse(kana::is_katakana('suzuki'));
        $this->assertFalse(kana::is_katakana('すずき'));
    }
}
