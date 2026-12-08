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
use PHPUnit\Framework\Attributes\DataProvider;
use tool_oneroster\local\package;
use tool_oneroster\local\roster;
use tool_oneroster\local\validation_result;
use tool_oneroster\local\validator;
use tool_oneroster\tests\roster_builder;

/**
 * Tests for the Japan Profile validator, one case per fixture variant.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(validator::class)]
#[CoversClass(roster::class)]
final class validator_test extends \advanced_testcase {
    /**
     * Validate a variant.
     *
     * @param string $variant
     * @param validation_result $result
     * @return roster|null
     */
    private function validate(string $variant, validation_result $result): ?roster {
        $path = roster_builder::build(make_request_directory(), $variant);
        $package = package::open($path, basename($path), $result);
        return $package ? (new validator($package, $result))->validate() : null;
    }

    /**
     * Variant → expected outcome.
     *
     * @return array [variant, fatal, error codes expected, warning/notice codes expected, users in roster]
     */
    public static function variant_provider(): array {
        return [
            'valid' => ['valid', false, [], [], 9],
            'kana-hiragana' => ['kana-hiragana', false, [], ['kananormalised'], 9],
            'kana-halfwidth' => ['kana-halfwidth', false, [], ['kananormalised'], 9],
            'missing-uuid' => ['missing-uuid', false, ['uuidmissing'], [], 8],
            'bad-checkdigit' => ['bad-checkdigit', false, [], ['schoolcodecheckdigit'], 9],
            'bool-uppercase' => ['bool-uppercase', false, [], [], 9],
            'duplicate-uuid' => ['duplicate-uuid', false, ['uuidduplicate'], [], 7],
            'delta-manifest' => ['delta-manifest', true, ['deltanotsupported'], [], null],
            'manifest-12' => ['manifest-12', false, [], ['version12'], 9],
            'missing-file' => ['missing-file', true, ['missingfile'], [], null],
            'bom' => ['bom', false, [], [], 9],
            'not-utf8' => ['not-utf8', true, ['notutf8'], [], null],
            'demographics' => ['demographics', false, [], ['demographicsignored'], 9],
            'userprofiles' => ['userprofiles', false, [], ['passwordignored'], 9],
            'uppercase-uuid' => ['uppercase-uuid', false, [], [], 9],
            'nextyear' => ['nextyear', false, [], [], 9],
        ];
    }

    /**
     * Each variant gives the expected issues.
     *
     * @param string $variant
     * @param bool $fatal
     * @param string[] $errors
     * @param string[] $others
     * @param int|null $users
     * @return void
     */
    #[DataProvider('variant_provider')]
    public function test_variants(string $variant, bool $fatal, array $errors, array $others, ?int $users): void {
        $this->resetAfterTest();
        $result = new validation_result();
        $roster = $this->validate($variant, $result);

        $this->assertSame($fatal, $result->is_fatal());
        $errorcodes = [];
        $othercodes = [];
        foreach ($result->get_issues() as $issue) {
            if ($issue['severity'] === validation_result::ERROR) {
                $errorcodes[] = $issue['code'];
            } else {
                $othercodes[] = $issue['code'];
            }
        }
        $this->assertEqualsCanonicalizing($errors, array_values(array_unique($errorcodes)));
        foreach ($others as $code) {
            $this->assertContains($code, $othercodes);
        }
        if ($users === null) {
            $this->assertNull($roster);
        } else {
            $this->assertCount($users, $roster->users);
        }
        if ($variant === 'valid' || $variant === 'bool-uppercase') {
            // No issue of any kind on a clean package (bool-uppercase: True/False accepted, as V6 prints them).
            $this->assertSame([], $result->get_issues());
        }
    }

    /**
     * Normalised values in the roster.
     *
     * @return void
     */
    public function test_roster_values(): void {
        $this->resetAfterTest();
        $result = new validation_result();
        $roster = $this->validate('kana-hiragana', $result);
        $this->assertSame('2026', $roster->schoolyear);
        $s1 = $roster->users['y26-u-s1'];
        $this->assertSame('スズキ', $s1['kanafamily']);
        $this->assertSame('イチカ', $s1['kanagiven']);
        $this->assertSame('P5', $s1['grade']);
        $this->assertSame('student', $s1['primaryrole']);
        $this->assertSame('y26-school', $s1['primaryorg']);
        $this->assertSame('teacher', $roster->users['y26-u-b1']['primaryrole']);
        $this->assertSame('homeroom', $roster->classes['y26-cls-1']['classtype']);
        $this->assertSame(['算数'], $roster->classes['y26-cls-1-ma']['subjects']);
        $this->assertSame([roster_builder::SCHOOLCODE], $roster->get_school_identifiers());
        $this->assertEqualsCanonicalizing(
            [roster_builder::SCHOOLCODE, roster_builder::BOARDCODE],
            $roster->get_org_identifiers()
        );

        $result = new validation_result();
        $roster = $this->validate('uppercase-uuid', $result);
        $this->assertSame(roster_builder::person_uuid('s1'), $roster->users['y26-u-s1']['uuid']);

        $result = new validation_result();
        $roster = $this->validate('missing-uuid', $result);
        $this->assertTrue($roster->incompleteusers);
        $this->assertArrayNotHasKey('y26-u-s3', $roster->users);
        // Enrolments of the skipped user are dropped quietly (no second error for them).
        $this->assertSame(1, $result->count(validation_result::ERROR));

        $result = new validation_result();
        $roster = $this->validate('duplicate-uuid', $result);
        $this->assertArrayHasKey(roster_builder::person_uuid('s3'), $roster->protecteduuids);
    }

    /**
     * 文科省学校コード check digit against the V6 samples (B148210000013 passes, C113210000010 does not).
     *
     * @return void
     */
    public function test_school_code_check_digit(): void {
        $this->assertSame(3, validator::school_code_check_digit('B14821000001'));
        $this->assertSame(2, validator::school_code_check_digit('C11321000001'));
        $this->assertSame(4, validator::school_code_check_digit('B11321000001'));
        $this->assertNull(validator::school_code_check_digit('Z11321000001'));
        $this->assertNull(validator::school_code_issue('B148210000013'));
        $this->assertSame('schoolcodecheckdigit', validator::school_code_issue('C113210000010'));
        $this->assertNull(validator::school_code_issue('B14821000001'));
        $this->assertSame('schoolcodeformat', validator::school_code_issue('1234567890123'));
        $this->assertSame('schoolcodeformat', validator::school_code_issue('B1482100000134'));
    }

    /**
     * Small parsers.
     *
     * @return void
     */
    public function test_parsers(): void {
        $this->assertTrue(validator::parse_bool('True'));
        $this->assertTrue(validator::parse_bool('true'));
        $this->assertFalse(validator::parse_bool('FALSE'));
        $this->assertNull(validator::parse_bool(''));
        $this->assertNull(validator::parse_bool('yes'));
        $this->assertSame(['国語', '算数'], validator::parse_list(' 国語, 算数 ,'));
        $this->assertSame([], validator::parse_list(''));
        $this->assertTrue(validator::is_valid_uuid('0F0E0D0C-0B0A-4908-8706-050403020001'));
        $this->assertTrue(validator::is_valid_uuid(roster_builder::uuid(1), true));
        $this->assertFalse(validator::is_valid_uuid('0f0e0d0c-0b0a-1908-8706-050403020001', true));
        $this->assertFalse(validator::is_valid_uuid('not-a-uuid'));
        $this->assertTrue(validator::is_valid_date('2027-03-31'));
        $this->assertFalse(validator::is_valid_date('2027-02-30'));
        $this->assertFalse(validator::is_valid_date('2027/03/31'));
    }
}
