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

namespace tool_oneroster\tests;

/**
 * Builds small OneRoster Japan Profile packages for the tests.
 *
 * Self-contained (no Moodle API; lives in tests/classes so it autoloads), so tests do not depend on the eportal-fixtures repo
 * (RELATIONS §7.5 rule for Moodle repos) and the committed Behat ZIPs can be rebuilt with
 * tests/fixtures/build.php. The format follows RELATIONS §7.5: CSV files at the ZIP root,
 * UTF-8 without BOM, every value double-quoted, header row, binding column order with the
 * metadata.jp.* columns to the right. All names are fictional.
 *
 * Variants: valid, kana-hiragana, kana-halfwidth, missing-uuid, bad-checkdigit,
 * bool-uppercase, duplicate-uuid, delta-manifest, manifest-12, missing-file, bom, not-utf8,
 * demographics, userprofiles, uppercase-uuid, disabled-user, long-values, nextyear,
 * perf (option 'students').
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class roster_builder {
    /** @var string fictional 文科省学校コード with a valid check digit (B1 小学校, 13 東京都, 2 公立). */
    public const SCHOOLCODE = 'B113210000014';
    /** @var string the same code with a wrong check digit. */
    public const BADSCHOOLCODE = 'B113210000019';
    /** @var string fictional 教育委員会コード. */
    public const BOARDCODE = '132123';

    /** @var string[] column order per file (OneRoster 1.2 CSV binding + Japan Profile). */
    private const COLUMNS = [
        'academicSessions' => ['sourcedId', 'status', 'dateLastModified', 'title', 'type', 'startDate', 'endDate',
            'parentSourcedId', 'schoolYear'],
        'orgs' => ['sourcedId', 'status', 'dateLastModified', 'name', 'type', 'identifier', 'parentSourcedId'],
        'courses' => ['sourcedId', 'status', 'dateLastModified', 'schoolYearSourcedId', 'title', 'courseCode', 'grades',
            'orgSourcedId', 'subjects', 'subjectCodes'],
        'classes' => ['sourcedId', 'status', 'dateLastModified', 'title', 'grades', 'courseSourcedId', 'classCode',
            'classType', 'location', 'schoolSourcedId', 'termSourcedIds', 'subjects', 'subjectCodes', 'periods',
            'metadata.jp.specialNeeds'],
        'users' => ['sourcedId', 'status', 'dateLastModified', 'enabledUser', 'username', 'userIds', 'givenName',
            'familyName', 'middleName', 'identifier', 'email', 'sms', 'phone', 'agentSourcedIds', 'grades', 'password',
            'userMasterIdentifier', 'preferredGivenName', 'preferredMiddleName', 'preferredFamilyName',
            'primaryOrgSourcedId', 'pronouns', 'metadata.jp.kanaGivenName', 'metadata.jp.kanaFamilyName',
            'metadata.jp.kanaMiddleName', 'metadata.jp.homeClass', 'metadata.jp.kanaPreferredFamilyName',
            'metadata.jp.kanaPreferredGivenName', 'metadata.jp.kanaPreferredMiddleName'],
        'roles' => ['sourcedId', 'status', 'dateLastModified', 'userSourcedId', 'roleType', 'role', 'beginDate', 'endDate',
            'orgSourcedId', 'userProfileSourcedId'],
        'enrollments' => ['sourcedId', 'status', 'dateLastModified', 'classSourcedId', 'schoolSourcedId', 'userSourcedId',
            'role', 'primary', 'beginDate', 'endDate', 'metadata.jp.ShussekiNo', 'metadata.jp.PublicFlg'],
        'userProfiles' => ['sourcedId', 'status', 'dateLastModified', 'userSourcedId', 'profileType', 'vendorId',
            'applicationId', 'description', 'credentialType', 'username', 'password'],
        'demographics' => ['sourcedId', 'status', 'dateLastModified', 'birthDate', 'sex'],
    ];

    /** @var array[] fictional people: key => [family, given, kana family, kana given, role] */
    private const PEOPLE = [
        't1' => ['山田', '太郎', 'ヤマダ', 'タロウ', 'teacher'],
        't2' => ['佐藤', '花子', 'サトウ', 'ハナコ', 'teacher'],
        't3' => ['高橋', '誠', 'タカハシ', 'マコト', 'teacher'],
        'b1' => ['田中', '一郎', 'タナカ', 'イチロウ', 'board'],
        's1' => ['鈴木', '一花', 'スズキ', 'イチカ', 'student'],
        's2' => ['伊藤', '次郎', 'イトウ', 'ジロウ', 'student'],
        's3' => ['渡辺', '美咲', 'ワタナベ', 'ミサキ', 'student'],
        's4' => ['中村', '大翔', 'ナカムラ', 'ヒロト', 'student'],
        's5' => ['小林', '結衣', 'コバヤシ', 'ユイ', 'student'],
        's6' => ['加藤', '蓮', 'カトウ', 'レン', 'student'],
        's7' => ['吉田', '陽菜', 'ヨシダ', 'ヒナ', 'student'],
    ];

    /** @var int[] stable UUID index per person */
    private const UUIDINDEX = ['t1' => 1, 't2' => 2, 't3' => 3, 'b1' => 4, 's1' => 11, 's2' => 12, 's3' => 13,
        's4' => 14, 's5' => 15, 's6' => 16, 's7' => 17];

    /**
     * Deterministic v4-form UUID (test data only, NOT from a CSPRNG).
     *
     * @param int $n
     * @return string
     */
    public static function uuid(int $n): string {
        return sprintf('0f0e0d0c-0b0a-4908-8706-%012x', 0x050403020000 + $n);
    }

    /**
     * UUID of a fixture person.
     *
     * @param string $key e.g. 's1'
     * @return string
     */
    public static function person_uuid(string $key): string {
        return self::uuid(self::UUIDINDEX[$key]);
    }

    /**
     * Username of a fixture person (stable across years, as 校務支援システム accounts are).
     *
     * @param string $key
     * @return string
     */
    public static function username(string $key): string {
        return 'sakura-' . $key;
    }

    /**
     * Write a package ZIP.
     *
     * @param string $outdir existing directory
     * @param string $variant
     * @param array $options 'students' => int for the perf variant
     * @return string path of the ZIP
     */
    public static function build(string $outdir, string $variant = 'valid', array $options = []): string {
        $year = $variant === 'nextyear' ? '2027' : '2026';
        $code = $variant === 'bad-checkdigit' ? self::BADSCHOOLCODE : self::SCHOOLCODE;
        $path = rtrim($outdir, '/') . "/RO_{$year}0401_{$code}.zip";
        if (file_exists($path)) {
            unlink($path);
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE) !== true) {
            throw new \RuntimeException('Cannot create ' . $path);
        }
        foreach (self::files($variant, $options) as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        return $path;
    }

    /**
     * CSV files of a variant.
     *
     * @param string $variant
     * @param array $options
     * @return array<string, string> file name => content
     */
    public static function files(string $variant = 'valid', array $options = []): array {
        $data = $variant === 'perf' ? self::perf_data((int) ($options['students'] ?? 5000)) : self::data($variant);
        $data = self::apply_variant($variant, $data);

        $manifest = [
            ['manifest.version', '1.0'],
            ['oneroster.version', $variant === 'manifest-12' ? '1.2' : '1.2_JP'],
        ];
        $all = ['academicSessions', 'categories', 'classes', 'classResources', 'courses', 'courseResources',
            'demographics', 'enrollments', 'lineItemLearningObjectiveIds', 'lineItems', 'lineItemScoreScales', 'orgs',
            'resources', 'resultLearningObjectiveIds', 'results', 'resultScoreScales', 'roles', 'scoreScales',
            'userProfiles', 'userResources', 'users'];
        foreach ($all as $file) {
            if (isset($data[$file])) {
                $mode = ($variant === 'delta-manifest' && $file === 'users') ? 'delta' : 'bulk';
            } else if ($variant === 'missing-file' && $file === 'roles') {
                $mode = 'bulk';
            } else {
                $mode = 'absent';
            }
            $manifest[] = ['file.' . $file, $mode];
        }
        $manifest[] = ['source.systemName', 'Fictional Koumu System'];
        $manifest[] = ['source.systemCode', 'TEST'];

        $files = ['manifest.csv' => self::csv(['propertyName', 'value'], $manifest)];
        foreach ($data as $file => $rows) {
            $content = self::csv(self::COLUMNS[$file], array_map(
                fn($row) => array_map(fn($c) => $row[$c] ?? '', self::COLUMNS[$file]),
                $rows
            ));
            if ($variant === 'bom' && $file === 'users') {
                $content = "\xEF\xBB\xBF" . $content;
            }
            if ($variant === 'not-utf8' && $file === 'users') {
                $content = mb_convert_encoding($content, 'SJIS-win', 'UTF-8');
            }
            $files[$file . '.csv'] = $content;
        }
        return $files;
    }

    /**
     * Base data for 2026 (5th grade) or 2027 (the same pupils in 6th grade).
     *
     * @param string $variant
     * @return array<string, array[]>
     */
    private static function data(string $variant): array {
        $next = $variant === 'nextyear';
        $year = $next ? '2027' : '2026';
        // SourcedIds change every year on purpose: they need not persist (OR-14).
        $p = $next ? 'y27-' : 'y26-';
        $grade = $next ? 'P6' : 'P5';
        $g = $next ? '6' : '5';

        $data = [];
        $data['academicSessions'] = [[
            'sourcedId' => $p . 'as', 'title' => $year . '年度', 'type' => 'schoolYear',
            'startDate' => $year . '-04-01', 'endDate' => ($year + 1) . '-03-31', 'schoolYear' => $year,
        ]];
        $data['orgs'] = [
            ['sourcedId' => $p . 'board', 'name' => '架空市教育委員会', 'type' => 'district', 'identifier' => self::BOARDCODE],
            ['sourcedId' => $p . 'school', 'name' => '架空市立さくら小学校', 'type' => 'school',
                'identifier' => self::SCHOOLCODE, 'parentSourcedId' => $p . 'board'],
        ];
        $data['courses'] = [
            ['sourcedId' => $p . 'crs-hr', 'schoolYearSourcedId' => $p . 'as', 'title' => $year . '年度ホームルーム',
                'grades' => $grade, 'orgSourcedId' => $p . 'school'],
            ['sourcedId' => $p . 'crs-ma', 'schoolYearSourcedId' => $p . 'as', 'title' => $year . '年度算数',
                'grades' => $grade, 'orgSourcedId' => $p . 'school', 'subjects' => '算数', 'subjectCodes' => 'P02'],
        ];
        $class = fn($id, $title, $course, $code, $type, $subjects = '', $codes = '') => [
            'sourcedId' => $p . $id, 'title' => $title, 'grades' => $grade, 'courseSourcedId' => $p . $course,
            'classCode' => $code, 'classType' => $type, 'schoolSourcedId' => $p . 'school', 'termSourcedIds' => $p . 'as',
            'subjects' => $subjects, 'subjectCodes' => $codes, 'metadata.jp.specialNeeds' => 'false',
        ];
        $data['classes'] = [
            $class('cls-1', "{$g}年1組", 'crs-hr', "0{$g}01", 'homeroom'),
            $class('cls-2', "{$g}年2組", 'crs-hr', "0{$g}02", 'homeroom'),
            $class('cls-1-ma', "{$g}年1組 算数", 'crs-ma', "0{$g}01", 'scheduled', '算数', 'P02'),
        ];

        // Who is on the roster this year, and in which homeroom.
        $teachers = $next ? ['t1' => 'cls-1', 't3' => 'cls-2'] : ['t1' => 'cls-1', 't2' => 'cls-2'];
        $students = $next
            ? ['s1' => 'cls-1', 's2' => 'cls-1', 's3' => 'cls-1', 's4' => 'cls-2', 's5' => 'cls-2', 's7' => 'cls-2']
            : ['s1' => 'cls-1', 's2' => 'cls-1', 's3' => 'cls-1', 's4' => 'cls-2', 's5' => 'cls-2', 's6' => 'cls-2'];

        $data['users'] = [];
        $data['roles'] = [];
        $data['enrollments'] = [];
        foreach (array_merge(array_keys($teachers), ['b1'], array_keys($students)) as $key) {
            [$family, $given, $kanafamily, $kanagiven, $kind] = self::PEOPLE[$key];
            $data['users'][] = [
                'sourcedId' => $p . 'u-' . $key, 'enabledUser' => 'true', 'username' => self::username($key),
                'givenName' => $given, 'familyName' => $family,
                'grades' => $kind === 'student' ? $grade : '',
                'userMasterIdentifier' => self::person_uuid($key),
                'preferredGivenName' => $given, 'preferredFamilyName' => $family,
                'primaryOrgSourcedId' => $p . ($kind === 'board' ? 'board' : 'school'),
                'metadata.jp.kanaGivenName' => $kanagiven, 'metadata.jp.kanaFamilyName' => $kanafamily,
            ];
            $data['roles'][] = [
                'sourcedId' => $p . 'r-' . $key, 'userSourcedId' => $p . 'u-' . $key, 'roleType' => 'primary',
                'role' => $kind === 'student' ? 'student' : 'teacher',
                'orgSourcedId' => $p . ($kind === 'board' ? 'board' : 'school'),
            ];
        }
        $n = 0;
        foreach ($teachers as $key => $homeroom) {
            $data['enrollments'][] = self::enrolment($p, ++$n, $homeroom, $key, 'teacher', 'true', '', '');
            if ($key === 't1') {
                $data['enrollments'][] = self::enrolment($p, ++$n, 'cls-1-ma', $key, 'teacher', 'true', '', '');
            }
        }
        $numbers = [];
        foreach ($students as $key => $homeroom) {
            $numbers[$homeroom] = ($numbers[$homeroom] ?? 0) + 1;
            $data['enrollments'][] = self::enrolment(
                $p,
                ++$n,
                $homeroom,
                $key,
                'student',
                'false',
                (string) $numbers[$homeroom],
                'true'
            );
            if ($homeroom === 'cls-1') {
                $data['enrollments'][] = self::enrolment(
                    $p,
                    ++$n,
                    'cls-1-ma',
                    $key,
                    'student',
                    'false',
                    (string) $numbers[$homeroom],
                    'true'
                );
            }
        }
        return $data;
    }

    /**
     * One enrollments.csv row.
     *
     * @param string $p sourcedId prefix
     * @param int $n row number
     * @param string $class class key
     * @param string $user person key
     * @param string $role
     * @param string $primary
     * @param string $shussekino
     * @param string $publicflag
     * @return array
     */
    private static function enrolment(
        string $p,
        int $n,
        string $class,
        string $user,
        string $role,
        string $primary,
        string $shussekino,
        string $publicflag
    ): array {
        return [
            'sourcedId' => $p . 'e-' . $n, 'classSourcedId' => $p . $class, 'schoolSourcedId' => $p . 'school',
            'userSourcedId' => $p . 'u-' . $user, 'role' => $role, 'primary' => $primary,
            'metadata.jp.ShussekiNo' => $shussekino, 'metadata.jp.PublicFlg' => $publicflag,
        ];
    }

    /**
     * Large roster for the performance test: $students pupils in classes of 40, one teacher each.
     *
     * @param int $students
     * @return array<string, array[]>
     */
    private static function perf_data(int $students): array {
        $data = self::data('valid');
        $p = 'y26-';
        $data['classes'] = [];
        $data['users'] = [];
        $data['roles'] = [];
        $data['enrollments'] = [];
        $classes = (int) ceil($students / 40);
        $e = 0;
        for ($c = 1; $c <= $classes; $c++) {
            $data['classes'][] = [
                'sourcedId' => "{$p}cls-{$c}", 'title' => "5年{$c}組", 'grades' => 'P5', 'courseSourcedId' => $p . 'crs-hr',
                'classCode' => sprintf('05%03d', $c), 'classType' => 'homeroom', 'schoolSourcedId' => $p . 'school',
                'termSourcedIds' => $p . 'as',
            ];
            $tid = 100000 + $c;
            $data['users'][] = self::perf_user($p, $tid, 'teacher', '');
            $data['roles'][] = ['sourcedId' => "{$p}r-{$tid}", 'userSourcedId' => "{$p}u-{$tid}", 'roleType' => 'primary',
                'role' => 'teacher', 'orgSourcedId' => $p . 'school'];
            $data['enrollments'][] = ['sourcedId' => $p . 'e-' . (++$e), 'classSourcedId' => "{$p}cls-{$c}",
                'schoolSourcedId' => $p . 'school', 'userSourcedId' => "{$p}u-{$tid}", 'role' => 'teacher', 'primary' => 'true'];
        }
        for ($s = 1; $s <= $students; $s++) {
            $c = (int) ceil($s / 40);
            $data['users'][] = self::perf_user($p, $s, 'student', 'P5');
            $data['roles'][] = ['sourcedId' => "{$p}r-{$s}", 'userSourcedId' => "{$p}u-{$s}", 'roleType' => 'primary',
                'role' => 'student', 'orgSourcedId' => $p . 'school'];
            $data['enrollments'][] = ['sourcedId' => $p . 'e-' . (++$e), 'classSourcedId' => "{$p}cls-{$c}",
                'schoolSourcedId' => $p . 'school', 'userSourcedId' => "{$p}u-{$s}", 'role' => 'student', 'primary' => 'false',
                'metadata.jp.ShussekiNo' => (string) ((($s - 1) % 40) + 1), 'metadata.jp.PublicFlg' => 'true'];
        }
        return $data;
    }

    /**
     * One perf user row.
     *
     * @param string $p
     * @param int $n
     * @param string $role
     * @param string $grade
     * @return array
     */
    private static function perf_user(string $p, int $n, string $role, string $grade): array {
        return [
            'sourcedId' => "{$p}u-{$n}", 'enabledUser' => 'true', 'username' => "perf{$n}",
            'givenName' => '太郎' . $n, 'familyName' => '試験', 'grades' => $grade,
            'userMasterIdentifier' => self::uuid(1000 + $n),
            'preferredGivenName' => '太郎' . $n, 'preferredFamilyName' => '試験', 'primaryOrgSourcedId' => $p . 'school',
            'metadata.jp.kanaGivenName' => 'タロウ', 'metadata.jp.kanaFamilyName' => 'シケン',
        ];
    }

    /**
     * Apply a variant's change to the base data.
     *
     * @param string $variant
     * @param array $data
     * @return array
     */
    private static function apply_variant(string $variant, array $data): array {
        $userindex = [];
        foreach ($data['users'] as $i => $row) {
            $userindex[substr($row['sourcedId'], strlen('y26-u-'))] = $i;
        }
        switch ($variant) {
            case 'kana-hiragana':
                $data['users'][$userindex['s1']]['metadata.jp.kanaFamilyName'] = 'すずき';
                $data['users'][$userindex['s1']]['metadata.jp.kanaGivenName'] = 'いちか';
                break;
            case 'kana-halfwidth':
                $data['users'][$userindex['s2']]['metadata.jp.kanaFamilyName'] = 'ｲﾄｳ';
                $data['users'][$userindex['s2']]['metadata.jp.kanaGivenName'] = 'ｼﾞﾛｳ';
                break;
            case 'missing-uuid':
                $data['users'][$userindex['s3']]['userMasterIdentifier'] = '';
                break;
            case 'uppercase-uuid':
                $data['users'][$userindex['s1']]['userMasterIdentifier'] = strtoupper(self::person_uuid('s1'));
                break;
            case 'bad-checkdigit':
                $data['orgs'][1]['identifier'] = self::BADSCHOOLCODE;
                break;
            case 'bool-uppercase':
                foreach ($data['users'] as $i => $row) {
                    $data['users'][$i]['enabledUser'] = 'True';
                }
                foreach ($data['enrollments'] as $i => $row) {
                    $data['enrollments'][$i]['primary'] = ucfirst($row['primary']);
                    if ($row['metadata.jp.PublicFlg'] !== '') {
                        $data['enrollments'][$i]['metadata.jp.PublicFlg'] = 'True';
                    }
                }
                break;
            case 'duplicate-uuid':
                $data['users'][$userindex['s4']]['userMasterIdentifier'] = self::person_uuid('s3');
                break;
            case 'disabled-user':
                $data['users'][$userindex['s1']]['enabledUser'] = 'false';
                break;
            case 'long-values':
                // Longer than Moodle's columns: user.lastname, username and email are 100 characters,
                // sourcedIds are stored in 255-character columns (the OneRoster binding allows up to 255).
                $data['users'][$userindex['s1']]['familyName'] = str_repeat('長', 101);
                $data['users'][$userindex['s2']]['username'] = str_repeat('a', 101);
                $data['users'][$userindex['s3']]['email'] = str_repeat('e', 50) . '@' . str_repeat('d', 39) . '.example.jp';
                $long = str_repeat('x', 256);
                $data['users'][$userindex['s4']]['sourcedId'] = $long;
                foreach (['roles', 'enrollments'] as $file) {
                    foreach ($data[$file] as $i => $row) {
                        if ($row['userSourcedId'] === 'y26-u-s4') {
                            $data[$file][$i]['userSourcedId'] = $long;
                        }
                    }
                }
                break;
            case 'missing-file':
                unset($data['roles']);
                break;
            case 'demographics':
                $data['demographics'] = [['sourcedId' => 'y26-u-s1', 'birthDate' => '2015-05-05', 'sex' => 'female']];
                break;
            case 'userprofiles':
                $data['userProfiles'] = [['sourcedId' => 'y26-up-s1', 'userSourcedId' => 'y26-u-s1',
                    'profileType' => 'portal', 'vendorId' => 'fictional-vendor', 'credentialType' => 'password',
                    'username' => self::username('s1'), 'password' => 'NeverStoreThis1!']];
                break;
        }
        return $data;
    }

    /**
     * RFC 4180 CSV with every value quoted and CRLF line ends.
     *
     * @param string[] $header
     * @param array[] $rows lists of values
     * @return string
     */
    private static function csv(array $header, array $rows): string {
        $line = fn(array $values) => implode(',', array_map(
            fn($v) => '"' . str_replace('"', '""', (string) $v) . '"',
            $values
        )) . "\r\n";
        $out = $line($header);
        foreach ($rows as $row) {
            $out .= $line($row);
        }
        return $out;
    }
}
