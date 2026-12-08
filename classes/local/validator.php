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

use tool_oneroster\kana;

/**
 * Validates a OneRoster Japan Profile package and builds the normalised roster.
 *
 * Rules and their sources:
 * - columns by name, case-sensitive, binding order (OneRoster 1.2 CSV Binding §3, §4);
 * - bulk files carry empty status/dateLastModified (OneRoster 1.2 CSV Binding §2.4);
 * - userMasterIdentifier is the user key and must be an RFC 4122 UUID (V6 p.96-98);
 * - kana columns are normalised to full-width katakana with a warning (V6 p.97);
 * - grade codes from V6 資料3 (p.138); a wrong school-code check digit is a warning only,
 *   because V6's own sample code C113210000010 fails it;
 * - True/true and False/false are both accepted (V6 prints True/False, the Japan Profile lower case);
 * - parent/relative roles MUST NOT be exported (V6 p.90) and are ignored;
 * - every homeroom class should have a staff enrolment (V6 p.91), warning only;
 * - values longer than Moodle's columns are row errors (username, email, sourcedId) or are
 *   shortened with a warning (names);
 * - demographics.csv is never read (privacy default); userProfiles.csv is validated but its
 *   passwords are never stored.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class validator {
    /** @var array<string, string[]> binding column order per file (metadata.jp.* to the right). */
    public const COLUMNS = [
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
    ];

    /** @var array<string, string[]> columns that must be in the header. */
    public const REQUIRED_COLUMNS = [
        'academicSessions' => ['sourcedId', 'title', 'type', 'startDate', 'endDate', 'schoolYear'],
        'orgs' => ['sourcedId', 'name', 'type', 'identifier'],
        'courses' => ['sourcedId', 'title', 'orgSourcedId'],
        'classes' => ['sourcedId', 'title', 'courseSourcedId', 'classType', 'schoolSourcedId', 'termSourcedIds'],
        'users' => ['sourcedId', 'enabledUser', 'username', 'givenName', 'familyName', 'userMasterIdentifier'],
        'roles' => ['sourcedId', 'userSourcedId', 'roleType', 'role', 'orgSourcedId'],
        'enrollments' => ['sourcedId', 'classSourcedId', 'schoolSourcedId', 'userSourcedId', 'role'],
        'userProfiles' => ['sourcedId', 'userSourcedId', 'profileType', 'vendorId', 'credentialType', 'username'],
    ];

    /** @var string[] 学年コード (V6 資料3 p.138). */
    public const GRADES = ['P1', 'P2', 'P3', 'P4', 'P5', 'P6', 'J1', 'J2', 'J3', 'H1', 'H2', 'H3', 'E1', 'E2', 'E3'];

    /** @var int longest sourcedId stored (OneRoster 1.2 CSV binding §3: identifiers are under 256 characters). */
    public const MAXSOURCEDID = 255;
    /** @var int length of Moodle's user.username, firstname, lastname and email columns. */
    public const MAXUSERFIELD = 100;
    /** @var int length of Moodle's user.middlename and phonetic name columns. */
    public const MAXLONGFIELD = 255;

    /** @var string[] OneRoster 1.2 role vocabulary (roles.csv). */
    private const ROLES = ['aide', 'counselor', 'districtAdministrator', 'guardian', 'parent', 'principal', 'proctor',
        'relative', 'siteAdministrator', 'student', 'systemAdministrator', 'teacher'];

    /** @var string[] enrolment roles the importer maps to Moodle roles. */
    public const ENROLMENT_ROLES = ['student', 'teacher', 'administrator', 'aide', 'proctor'];

    /** @var package */
    private package $package;
    /** @var validation_result */
    private validation_result $result;
    /** @var roster */
    private roster $roster;
    /** @var array<string, array<string, bool>> sourcedIds of rows skipped because of errors, per file */
    private array $skipped = [];

    /**
     * Constructor.
     *
     * @param package $package opened package
     * @param validation_result $result issues are added here
     */
    public function __construct(package $package, validation_result $result) {
        $this->package = $package;
        $this->result = $result;
        $this->roster = new roster();
    }

    /**
     * Validate every file and build the roster.
     *
     * @return roster|null null when a package-level error makes the import impossible
     */
    public function validate(): ?roster {
        $readers = [];
        foreach (array_merge(package::REQUIRED_FILES, ['userProfiles']) as $file) {
            if (!$this->package->has_file($file)) {
                continue;
            }
            $reader = $this->package->get_reader($file, $this->result);
            if ($reader && $this->check_header($file, $reader)) {
                $readers[$file] = $reader;
            }
        }
        if ($this->result->is_fatal()) {
            return null;
        }
        if ($this->package->has_file('demographics')) {
            $this->result->notice('demographicsignored', 'demographics.csv');
        }

        $this->read_sessions($readers['academicSessions']);
        if ($this->result->is_fatal()) {
            return null;
        }
        $this->read_orgs($readers['orgs']);
        $this->read_courses($readers['courses']);
        $this->read_classes($readers['classes']);
        $this->read_users($readers['users']);
        $this->read_roles($readers['roles']);
        $this->finish_users();
        $this->read_enrolments($readers['enrollments']);
        if (isset($readers['userProfiles'])) {
            $this->read_user_profiles($readers['userProfiles']);
        }
        $this->check_homerooms();

        return $this->result->is_fatal() ? null : $this->roster;
    }

    /**
     * Header checks: required columns present (case-sensitive), binding order, bulk columns empty.
     *
     * @param string $file base name
     * @param csv_reader $reader
     * @return bool false when a required column is missing (fatal)
     */
    private function check_header(string $file, csv_reader $reader): bool {
        $csv = $file . '.csv';
        $ok = true;
        foreach (self::REQUIRED_COLUMNS[$file] as $column) {
            if ($reader->has_column($column)) {
                continue;
            }
            $wrongcase = $reader->find_column_ignoring_case($column);
            if ($wrongcase !== null) {
                $this->result->fatal('columncase', $csv, 1, $column);
            } else {
                $this->result->fatal('missingcolumn', $csv, 1, $column);
            }
            $ok = false;
        }
        $known = array_values(array_filter($reader->get_header(), fn($h) => in_array($h, self::COLUMNS[$file], true)));
        $expected = array_values(array_filter(self::COLUMNS[$file], fn($h) => in_array($h, $known, true)));
        if ($known !== $expected) {
            $this->result->notice('columnorder', $csv, 1);
        }
        foreach ($reader->get_rows() as $line => $row) {
            if (($row['status'] ?? '') !== '' || ($row['dateLastModified'] ?? '') !== '') {
                $this->result->warning('bulkstatusset', $csv, $line);
                break;
            }
        }
        return $ok;
    }

    /**
     * Read academicSessions.csv; the roster year is the latest schoolYear session.
     *
     * @param csv_reader $reader
     * @return void
     */
    private function read_sessions(csv_reader $reader): void {
        $csv = 'academicSessions.csv';
        foreach ($this->unique_rows($reader, 'academicSessions') as $line => $row) {
            $id = $row['sourcedId'];
            $type = trim($row['type']);
            $year = trim($row['schoolYear']);
            if (!preg_match('/^\d{4}$/', $year)) {
                $this->result->error('schoolyearinvalid', $csv, $line, $year);
                $this->skip('academicSessions', $id);
                continue;
            }
            foreach (['startDate', 'endDate'] as $column) {
                if (!self::is_valid_date($row[$column])) {
                    $this->result->warning('dateinvalid', $csv, $line, $column);
                }
            }
            if ($type !== 'schoolYear') {
                // V6 p.93: the Japan Profile exports school-year sessions only.
                $this->result->notice('sessiontypeignored', $csv, $line, $type);
            } else if (!preg_match('/^\d{4}年度$/u', trim($row['title']))) {
                $this->result->warning('sessiontitle', $csv, $line);
            }
            $this->roster->sessions[$id] = [
                'title' => trim($row['title']),
                'type' => $type,
                'startdate' => self::is_valid_date($row['startDate']) ? trim($row['startDate']) : '',
                'enddate' => self::is_valid_date($row['endDate']) ? trim($row['endDate']) : '',
                'schoolyear' => $year,
            ];
            if ($type === 'schoolYear' && $year > $this->roster->schoolyear) {
                $this->roster->schoolyear = $year;
            }
        }
        if ($this->roster->schoolyear === '') {
            $this->result->fatal('noschoolyear', $csv);
        }
    }

    /**
     * Read orgs.csv: schools and boards of education.
     *
     * @param csv_reader $reader
     * @return void
     */
    private function read_orgs(csv_reader $reader): void {
        $csv = 'orgs.csv';
        $identifiers = [];
        $rows = $this->unique_rows($reader, 'orgs');
        foreach ($rows as $line => $row) {
            $id = $row['sourcedId'];
            $type = trim($row['type']);
            $identifier = trim($row['identifier']);
            $name = \core_text::substr(trim($row['name']), 0, 255);
            if ($type !== 'school' && $type !== 'district') {
                $this->result->notice('orgtypeignored', $csv, $line, $type);
                $this->skip('orgs', $id);
                continue;
            }
            if ($name === '') {
                $this->result->error('missingvalue', $csv, $line, 'name');
                $this->skip('orgs', $id);
                continue;
            }
            if ($identifier === '') {
                $this->result->error(
                    $type === 'school' ? 'schoolidentifiermissing' : 'districtidentifiermissing',
                    $csv,
                    $line
                );
                $this->skip('orgs', $id);
                continue;
            }
            if (\core_text::strlen($identifier) > 13) {
                $this->result->error('identifiertoolong', $csv, $line, $identifier);
                $this->skip('orgs', $id);
                continue;
            }
            if (isset($identifiers[$identifier])) {
                $this->result->error('identifierduplicate', $csv, $line, $identifier);
                $this->skip('orgs', $id);
                continue;
            }
            if ($type === 'school') {
                $issue = self::school_code_issue($identifier);
                if ($issue !== null) {
                    $this->result->warning($issue, $csv, $line, $identifier);
                }
            } else if (!preg_match('/^\d{6}$/', $identifier)) {
                $this->result->warning('boardcodeformat', $csv, $line, $identifier);
            }
            $identifiers[$identifier] = true;
            $this->roster->orgs[$id] = [
                'name' => $name,
                'type' => $type,
                'identifier' => $identifier,
                'parent' => trim($row['parentSourcedId'] ?? '') ?: null,
                'line' => $line,
            ];
        }
        foreach ($this->roster->orgs as $id => $org) {
            if ($org['parent'] !== null && !isset($this->roster->orgs[$org['parent']])) {
                $this->result->warning('unknownparent', $csv, $org['line']);
                $this->roster->orgs[$id]['parent'] = null;
            }
        }
    }

    /**
     * Read courses.csv (catalogue entries; used for subjects when a class has none).
     *
     * @param csv_reader $reader
     * @return void
     */
    private function read_courses(csv_reader $reader): void {
        $csv = 'courses.csv';
        foreach ($this->unique_rows($reader, 'courses') as $line => $row) {
            $org = trim($row['orgSourcedId']);
            if (!isset($this->roster->orgs[$org]) && !$this->is_skipped('orgs', $org)) {
                $this->result->warning('unknownref', $csv, $line, 'orgSourcedId');
            }
            $this->roster->courses[$row['sourcedId']] = [
                'title' => trim($row['title']),
                'org' => $org,
                'subjects' => self::parse_list($row['subjects'] ?? ''),
                'subjectcodes' => self::parse_list($row['subjectCodes'] ?? ''),
            ];
        }
    }

    /**
     * Read classes.csv: each valid class becomes one Moodle course.
     *
     * @param csv_reader $reader
     * @return void
     */
    private function read_classes(csv_reader $reader): void {
        $csv = 'classes.csv';
        foreach ($this->unique_rows($reader, 'classes') as $line => $row) {
            $id = $row['sourcedId'];
            $title = \core_text::substr(trim($row['title']), 0, 255);
            $classtype = trim($row['classType']);
            $courseid = trim($row['courseSourcedId']);
            $schoolid = trim($row['schoolSourcedId']);
            if ($title === '') {
                $this->result->error('missingvalue', $csv, $line, 'title');
                $this->skip('classes', $id);
                continue;
            }
            if ($classtype !== 'homeroom' && $classtype !== 'scheduled') {
                $this->result->error('classtypeinvalid', $csv, $line, $classtype);
                $this->skip('classes', $id);
                continue;
            }
            if (!isset($this->roster->courses[$courseid])) {
                if (!$this->is_skipped('courses', $courseid)) {
                    $this->result->error('unknownref', $csv, $line, 'courseSourcedId');
                }
                $this->skip('classes', $id);
                continue;
            }
            if (!isset($this->roster->orgs[$schoolid]) || $this->roster->orgs[$schoolid]['type'] !== 'school') {
                if (!$this->is_skipped('orgs', $schoolid)) {
                    $this->result->error('unknownref', $csv, $line, 'schoolSourcedId');
                }
                $this->skip('classes', $id);
                continue;
            }
            $session = null;
            foreach (self::parse_list($row['termSourcedIds']) as $term) {
                if (!isset($this->roster->sessions[$term])) {
                    $this->result->warning('unknownref', $csv, $line, 'termSourcedIds');
                    continue;
                }
                if ($session === null || $this->roster->sessions[$term]['type'] === 'schoolYear') {
                    $session = $term;
                }
            }
            $classcode = trim($row['classCode'] ?? '');
            if (\core_text::strlen($classcode) > 20) {
                $this->result->warning('classcodetoolong', $csv, $line);
                $classcode = \core_text::substr($classcode, 0, 20);
            }
            $subjects = self::parse_list($row['subjects'] ?? '');
            $subjectcodes = self::parse_list($row['subjectCodes'] ?? '');
            if (!$subjects && !$subjectcodes) {
                $subjects = $this->roster->courses[$courseid]['subjects'];
                $subjectcodes = $this->roster->courses[$courseid]['subjectcodes'];
            }
            $specialneeds = self::parse_bool($row['metadata.jp.specialNeeds'] ?? '');
            $this->roster->classes[$id] = [
                'title' => $title,
                'course' => $courseid,
                'classcode' => $classcode,
                'classtype' => $classtype,
                'school' => $schoolid,
                'session' => $session,
                'schoolyear' => $session !== null ? $this->roster->sessions[$session]['schoolyear'] : $this->roster->schoolyear,
                'subjects' => $subjects,
                'subjectcodes' => $subjectcodes,
                'grades' => self::parse_list($row['grades'] ?? ''),
                'specialneeds' => $specialneeds === true,
                'line' => $line,
            ];
        }
    }

    /**
     * Read users.csv (first pass: per-row checks; duplicates of userMasterIdentifier removed).
     *
     * @param csv_reader $reader
     * @return void
     */
    private function read_users(csv_reader $reader): void {
        $csv = 'users.csv';
        $byuuid = [];
        $passwordseen = false;
        foreach ($this->unique_rows($reader, 'users') as $line => $row) {
            $id = $row['sourcedId'];
            $uuid = \core_text::strtolower(trim($row['userMasterIdentifier']));
            if ($uuid === '') {
                $this->result->error('uuidmissing', $csv, $line);
                $this->roster->incompleteusers = true;
                $this->skip('users', $id);
                continue;
            }
            if (!self::is_valid_uuid($uuid)) {
                $this->result->error('uuidinvalid', $csv, $line);
                $this->roster->incompleteusers = true;
                $this->skip('users', $id);
                continue;
            }
            $this->roster->protecteduuids[$uuid] = true;
            if (!self::is_valid_uuid($uuid, true)) {
                $this->result->notice('uuidnotv4', $csv, $line);
            }
            $byuuid[$uuid][] = $id;

            $username = \core_text::strtolower(trim($row['username']));
            if ($username === '') {
                $this->result->error('missingvalue', $csv, $line, 'username');
                $this->skip('users', $id);
                continue;
            }
            if (\core_text::strlen($username) > self::MAXUSERFIELD) {
                $this->result->error('usernametoolong', $csv, $line, self::MAXUSERFIELD);
                $this->skip('users', $id);
                continue;
            }
            if ($username !== \core\user::clean_field($username, 'username')) {
                $this->result->error('usernameinvalid', $csv, $line);
                $this->skip('users', $id);
                continue;
            }
            $firstname = trim($row['givenName']);
            $lastname = trim($row['familyName']);
            if ($firstname === '' || $lastname === '') {
                $this->result->error('missingvalue', $csv, $line, $firstname === '' ? 'givenName' : 'familyName');
                $this->skip('users', $id);
                continue;
            }
            $email = trim($row['email'] ?? '');
            if (\core_text::strlen($email) > self::MAXUSERFIELD) {
                $this->result->error('emailtoolong', $csv, $line, self::MAXUSERFIELD);
                $this->skip('users', $id);
                continue;
            }
            $firstname = $this->clamp($firstname, self::MAXUSERFIELD, 'givenName', $line);
            $lastname = $this->clamp($lastname, self::MAXUSERFIELD, 'familyName', $line);
            $enabled = self::parse_bool($row['enabledUser']);
            if ($enabled === null) {
                $this->result->warning('boolinvalid', $csv, $line, 'enabledUser');
                $enabled = true;
            }
            if ($email !== '' && !validate_email($email)) {
                $this->result->warning('emailinvalid', $csv, $line);
                $email = '';
            }
            if (!$passwordseen && trim($row['password'] ?? '') !== '') {
                $this->result->notice('passwordignored', $csv, $line);
                $passwordseen = true;
            }

            $kana = [];
            foreach (
                ['kanafamily' => 'metadata.jp.kanaFamilyName', 'kanagiven' => 'metadata.jp.kanaGivenName',
                    'kanamiddle' => 'metadata.jp.kanaMiddleName'] as $key => $column
            ) {
                $raw = $row[$column] ?? '';
                if (trim($raw) === '') {
                    if ($key !== 'kanamiddle') {
                        $this->result->warning('kanamissing', $csv, $line, $column);
                    }
                    $kana[$key] = '';
                    continue;
                }
                $normalised = kana::normalise($raw);
                if ($normalised !== $raw) {
                    $this->result->warning('kananormalised', $csv, $line, $column);
                }
                if (!kana::is_katakana($normalised)) {
                    $this->result->warning('kananotkatakana', $csv, $line, $column);
                }
                $kana[$key] = $this->clamp($normalised, self::MAXLONGFIELD, $column, $line);
            }

            $preferredfamily = trim($row['preferredFamilyName'] ?? '');
            $preferredgiven = trim($row['preferredGivenName'] ?? '');
            if ($preferredfamily === '' || $preferredgiven === '') {
                $this->result->warning('preferrednamemissing', $csv, $line);
            }

            $this->roster->users[$id] = [
                'uuid' => $uuid,
                'username' => $username,
                'firstname' => $firstname,
                'lastname' => $lastname,
                'middlename' => $this->clamp(trim($row['middleName'] ?? ''), self::MAXLONGFIELD, 'middleName', $line),
                'email' => $email,
                'enabled' => $enabled,
                'grades' => self::parse_list($row['grades'] ?? ''),
                'grade' => null,
                'kanafamily' => $kana['kanafamily'],
                'kanagiven' => $kana['kanagiven'],
                'kanamiddle' => $kana['kanamiddle'],
                'preferredfamily' => $preferredfamily === '' ? null : $preferredfamily,
                'preferredgiven' => $preferredgiven === '' ? null : $preferredgiven,
                'homeclass' => trim($row['metadata.jp.homeClass'] ?? '') ?: null,
                'primaryorg' => trim($row['primaryOrgSourcedId'] ?? '') ?: null,
                'primaryrole' => null,
                'line' => $line,
            ];
        }

        foreach ($byuuid as $ids) {
            if (count($ids) < 2) {
                continue;
            }
            foreach ($ids as $id) {
                if (isset($this->roster->users[$id])) {
                    $this->result->error('uuidduplicate', $csv, $this->roster->users[$id]['line']);
                    unset($this->roster->users[$id]);
                }
                $this->skip('users', $id);
            }
        }
    }

    /**
     * Read roles.csv (OneRoster 1.2 moved the user's role and org here).
     *
     * @param csv_reader $reader
     * @return void
     */
    private function read_roles(csv_reader $reader): void {
        $csv = 'roles.csv';
        foreach ($this->unique_rows($reader, 'roles') as $line => $row) {
            $user = trim($row['userSourcedId']);
            $org = trim($row['orgSourcedId']);
            $role = trim($row['role']);
            $roletype = trim($row['roleType']);
            if (!isset($this->roster->users[$user])) {
                if (!$this->is_skipped('users', $user)) {
                    $this->result->warning('unknownref', $csv, $line, 'userSourcedId');
                }
                continue;
            }
            if (!in_array($role, self::ROLES, true)) {
                $this->result->warning('roleunknown', $csv, $line, $role);
                continue;
            }
            if ($role === 'parent' || $role === 'relative') {
                $this->result->warning('roleforbidden', $csv, $line, $role);
                continue;
            }
            if ($roletype !== 'primary' && $roletype !== 'secondary') {
                $this->result->warning('roletypeinvalid', $csv, $line, $roletype);
                $roletype = 'secondary';
            }
            if (!isset($this->roster->orgs[$org])) {
                if (!$this->is_skipped('orgs', $org)) {
                    $this->result->warning('unknownref', $csv, $line, 'orgSourcedId');
                }
                continue;
            }
            $this->roster->roles[$user][] = ['role' => $role, 'roletype' => $roletype, 'org' => $org];
        }
    }

    /**
     * Second pass over users: primary role and org, grade code.
     *
     * @return void
     */
    private function finish_users(): void {
        $csv = 'users.csv';
        foreach ($this->roster->users as $id => $user) {
            $roles = $this->roster->roles[$id] ?? [];
            if (!$roles) {
                $this->result->warning('norole', $csv, $user['line']);
            }
            $primary = null;
            foreach ($roles as $role) {
                if ($role['roletype'] === 'primary') {
                    $primary = $role;
                    break;
                }
            }
            $primary = $primary ?? ($roles[0] ?? null);
            if ($primary) {
                $user['primaryrole'] = $primary['role'] === 'student' ? 'student' : 'teacher';
            }
            if ($user['primaryorg'] === null || !isset($this->roster->orgs[$user['primaryorg']])) {
                $user['primaryorg'] = $primary['org'] ?? null;
            }
            if ($user['primaryrole'] === 'student') {
                $first = $user['grades'][0] ?? '';
                if ($first === '') {
                    $this->result->warning('grademissing', $csv, $user['line']);
                } else if (!in_array($first, self::GRADES, true)) {
                    $this->result->warning('gradeunknown', $csv, $user['line'], $first);
                } else {
                    $user['grade'] = $first;
                }
            }
            $this->roster->users[$id] = $user;
        }
    }

    /**
     * Read enrollments.csv.
     *
     * @param csv_reader $reader
     * @return void
     */
    private function read_enrolments(csv_reader $reader): void {
        $csv = 'enrollments.csv';
        $seen = [];
        foreach ($this->unique_rows($reader, 'enrollments') as $line => $row) {
            $class = trim($row['classSourcedId']);
            $user = trim($row['userSourcedId']);
            $role = trim($row['role']);
            if (!isset($this->roster->classes[$class])) {
                if (!$this->is_skipped('classes', $class)) {
                    $this->result->error('unknownref', $csv, $line, 'classSourcedId');
                }
                continue;
            }
            if (!isset($this->roster->users[$user])) {
                if (!$this->is_skipped('users', $user)) {
                    $this->result->error('unknownref', $csv, $line, 'userSourcedId');
                }
                continue;
            }
            if (!in_array($role, self::ENROLMENT_ROLES, true)) {
                $this->result->warning('roleunknown', $csv, $line, $role);
                continue;
            }
            $key = $class . '|' . $user . '|' . $role;
            if (isset($seen[$key])) {
                $this->result->warning('enrolmentduplicate', $csv, $line);
                continue;
            }
            $seen[$key] = true;

            $primary = self::parse_bool($row['primary'] ?? '');
            if ($primary === null && trim($row['primary'] ?? '') !== '') {
                $this->result->warning('boolinvalid', $csv, $line, 'primary');
            }
            $shussekino = trim($row['metadata.jp.ShussekiNo'] ?? '');
            if ($shussekino !== '' && !preg_match('/^\d{1,4}$/', $shussekino)) {
                $this->result->warning('shussekinoinvalid', $csv, $line);
                $shussekino = '';
            }
            $publicflag = self::parse_bool($row['metadata.jp.PublicFlg'] ?? '');
            if ($publicflag === null && trim($row['metadata.jp.PublicFlg'] ?? '') !== '') {
                $this->result->warning('boolinvalid', $csv, $line, 'metadata.jp.PublicFlg');
            }
            $this->roster->enrolments[] = [
                'class' => $class,
                'school' => trim($row['schoolSourcedId']),
                'user' => $user,
                'role' => $role,
                'primary' => $primary === true,
                'shussekino' => $shussekino === '' ? null : $shussekino,
                'publicflag' => $publicflag === null ? null : (int) $publicflag,
                'line' => $line,
            ];
        }
    }

    /**
     * Validate userProfiles.csv. Nothing from it is stored, passwords least of all.
     *
     * @param csv_reader $reader
     * @return void
     */
    private function read_user_profiles(csv_reader $reader): void {
        $csv = 'userProfiles.csv';
        $passwordseen = false;
        foreach ($this->unique_rows($reader, 'userProfiles') as $line => $row) {
            $user = trim($row['userSourcedId']);
            if (!isset($this->roster->users[$user]) && !$this->is_skipped('users', $user)) {
                $this->result->warning('unknownref', $csv, $line, 'userSourcedId');
            }
            if (trim($row['vendorId']) === '') {
                $this->result->warning('missingvalue', $csv, $line, 'vendorId');
            }
            if (!$passwordseen && trim($row['password'] ?? '') !== '') {
                $this->result->notice('passwordignored', $csv, $line);
                $passwordseen = true;
            }
        }
    }

    /**
     * V6 p.91: every homeroom class has a staff enrolment.
     *
     * @return void
     */
    private function check_homerooms(): void {
        $staffed = [];
        foreach ($this->roster->enrolments as $enrolment) {
            if ($enrolment['role'] !== 'student') {
                $staffed[$enrolment['class']] = true;
            }
        }
        foreach ($this->roster->classes as $id => $class) {
            if ($class['classtype'] === 'homeroom' && !isset($staffed[$id])) {
                $this->result->warning('homeroomnoteacher', 'classes.csv', $class['line']);
            }
        }
    }

    /**
     * Rows with a non-empty, unique sourcedId; duplicates and blanks are reported and skipped.
     *
     * @param csv_reader $reader
     * @param string $file base name
     * @return array<int, array<string, string>>
     */
    private function unique_rows(csv_reader $reader, string $file): array {
        $rows = [];
        $seen = [];
        foreach ($reader->get_rows() as $line => $row) {
            $id = trim($row['sourcedId']);
            if ($id === '') {
                $this->result->error('missingvalue', $file . '.csv', $line, 'sourcedId');
                continue;
            }
            if (\core_text::strlen($id) > self::MAXSOURCEDID) {
                $this->result->error('sourcedidtoolong', $file . '.csv', $line, self::MAXSOURCEDID);
                $this->skip($file, $id);
                if ($file === 'users') {
                    // The person is still in the roster: never treat them as departed.
                    $uuid = \core_text::strtolower(trim($row['userMasterIdentifier'] ?? ''));
                    if (self::is_valid_uuid($uuid)) {
                        $this->roster->protecteduuids[$uuid] = true;
                    } else {
                        $this->roster->incompleteusers = true;
                    }
                }
                continue;
            }
            if (isset($seen[$id])) {
                $this->result->error('sourcedidduplicate', $file . '.csv', $line);
                $this->skip($file, $id);
                continue;
            }
            $seen[$id] = true;
            $row['sourcedId'] = $id;
            $rows[$line] = $row;
        }
        return $rows;
    }

    /**
     * Shorten a name to fit its Moodle column, with a warning naming the column.
     *
     * @param string $value
     * @param int $max characters
     * @param string $column CSV column, for the warning
     * @param int $line CSV row
     * @return string
     */
    private function clamp(string $value, int $max, string $column, int $line): string {
        if (\core_text::strlen($value) <= $max) {
            return $value;
        }
        $this->result->warning('nametruncated', 'users.csv', $line, $column);
        return \core_text::substr($value, 0, $max);
    }

    /**
     * Remember a skipped row so dependent rows are skipped quietly instead of reported twice.
     *
     * @param string $file
     * @param string $id
     * @return void
     */
    private function skip(string $file, string $id): void {
        $this->skipped[$file][$id] = true;
    }

    /**
     * Whether a sourcedId belongs to a row skipped because of an earlier error.
     *
     * @param string $file
     * @param string $id
     * @return bool
     */
    private function is_skipped(string $file, string $id): bool {
        return isset($this->skipped[$file][$id]);
    }

    /**
     * RFC 4122 textual form; $v4only also checks the version and variant nibbles.
     *
     * Same rule as \ltisource_eportal\identity::is_valid_uuid(), kept here so
     * the importer validates without the identity layer.
     *
     * @param string $uuid
     * @param bool $v4only
     * @return bool
     */
    public static function is_valid_uuid(string $uuid, bool $v4only = false): bool {
        if ($v4only) {
            return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid);
        }
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid);
    }

    /**
     * Check digit of a 文科省学校コード (MEXT 「学校コードの取り扱いについて」, 2020-12-22, rev. 2021-01-27).
     *
     * The leading letter A-H maps to 01-08; the resulting 13 digits are weighted 1, 2, 1, 2…
     * from the left; two-digit products contribute their digit sum; the check digit is
     * (10 - sum mod 10) mod 10. Checked against the V6 samples: B148210000013 passes and
     * C113210000010 fails with expected digit 2.
     *
     * @param string $code12 the first 12 characters of the school code
     * @return int|null null when the 12 characters are not well-formed
     */
    public static function school_code_check_digit(string $code12): ?int {
        if (!preg_match('/^[A-H]\d{11}$/', $code12)) {
            return null;
        }
        $digits = sprintf('%02d', ord($code12[0]) - ord('A') + 1) . substr($code12, 1);
        $sum = 0;
        for ($i = 0; $i < strlen($digits); $i++) {
            $product = (int) $digits[$i] * (($i % 2 === 0) ? 1 : 2);
            $sum += intdiv($product, 10) + ($product % 10);
        }
        return (10 - ($sum % 10)) % 10;
    }

    /**
     * Problem with a school code, as an issue code, or null when it is well-formed and valid.
     *
     * 12 characters (no check digit) are allowed (MEXT allows omitting it); a wrong check digit
     * is a warning, never a rejection (V6's own sample code fails it).
     *
     * @param string $code
     * @return string|null 'schoolcodeformat' | 'schoolcodecheckdigit' | null
     */
    public static function school_code_issue(string $code): ?string {
        if (!preg_match('/^[A-H]\d{11,12}$/', $code)) {
            return 'schoolcodeformat';
        }
        if (strlen($code) === 12) {
            return null;
        }
        $expected = self::school_code_check_digit(substr($code, 0, 12));
        return ($expected === (int) $code[12]) ? null : 'schoolcodecheckdigit';
    }

    /**
     * OneRoster boolean: 'true'/'false' in any case (V6 prints True/False, the Japan Profile
     * lower case).
     *
     * @param string $value
     * @return bool|null null for blank or unrecognised values
     */
    public static function parse_bool(string $value): ?bool {
        $value = strtolower(trim($value));
        if ($value === 'true') {
            return true;
        }
        if ($value === 'false') {
            return false;
        }
        return null;
    }

    /**
     * OneRoster list: comma-separated, items trimmed, blanks dropped.
     *
     * @param string $value
     * @return string[]
     */
    public static function parse_list(string $value): array {
        if (trim($value) === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn($v) => $v !== ''));
    }

    /**
     * Whether a value is a YYYY-MM-DD calendar date.
     *
     * @param string $value
     * @return bool
     */
    public static function is_valid_date(string $value): bool {
        $value = trim($value);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
