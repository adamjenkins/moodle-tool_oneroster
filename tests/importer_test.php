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
use tool_oneroster\local\importer;
use tool_oneroster\local\plan;
use tool_oneroster\tests\roster_builder;

/**
 * Tests for the importer: first import, dry run, idempotency, mapping details.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(local\importer::class)]
#[CoversClass(local\org_mapper::class)]
#[CoversClass(local\course_mapper::class)]
#[CoversClass(local\user_mapper::class)]
#[CoversClass(local\enrolment_mapper::class)]
#[CoversClass(local\plan::class)]
#[CoversClass(api::class)]
#[CoversClass(observer::class)]
final class importer_test extends oneroster_testcase {
    /**
     * Expected counts of the valid fixture on an empty site.
     *
     * @param plan $plan
     * @return void
     */
    private function assert_first_import_counts(plan $plan): void {
        $this->assertSame(1, $plan->get('category', 'add'));
        $this->assertSame(3, $plan->get('course', 'add'));
        $this->assertSame(9, $plan->get('user', 'add'));
        $this->assertSame(12, $plan->get('enrolment', 'add'));
        $this->assertSame(0, $plan->get('user', 'error'));
        $this->assertSame(0, $plan->get('user', 'depart'));
    }

    /**
     * First import creates the category, courses, users and enrolments.
     *
     * @return void
     */
    public function test_first_import(): void {
        global $DB;

        $sink = $this->redirectEvents();
        $importer = $this->run_import('valid');
        $events = array_map(fn($e) => get_class($e), $sink->get_events());
        $sink->close();

        $this->assertFalse($importer->get_result()->is_fatal());
        $this->assert_first_import_counts($importer->get_plan());
        $this->assertContains('noidentitylayer', $importer->get_plan()->get_notices());
        $this->assertContains(event\import_started::class, $events);
        $this->assertContains(event\import_completed::class, $events);

        // Category per school, keyed by school code.
        $category = $DB->get_record('course_categories', ['idnumber' => roster_builder::SCHOOLCODE], '*', MUST_EXIST);
        $this->assertSame('架空市立さくら小学校', $category->name);
        $org = $DB->get_record('tool_oneroster_org', ['identifier' => roster_builder::SCHOOLCODE], '*', MUST_EXIST);
        $this->assertEquals($category->id, $org->categoryid);
        $this->assertSame(roster_builder::BOARDCODE, $org->parentidentifier);
        $this->assertTrue($DB->record_exists('tool_oneroster_org', ['identifier' => roster_builder::BOARDCODE,
            'type' => 'district']));

        // Courses named from the template; short names unique.
        $homeroom = $DB->get_record('course', ['fullname' => '2026年度 5年1組'], '*', MUST_EXIST);
        $this->assertEquals($category->id, $homeroom->category);
        $this->assertSame(roster_builder::SCHOOLCODE . '-2026-0501', $homeroom->shortname);
        $maths = $DB->get_record('course', ['fullname' => '2026年度 5年1組 算数'], '*', MUST_EXIST);
        $this->assertSame(roster_builder::SCHOOLCODE . '-2026-0501-2', $maths->shortname);
        $this->assertTrue($DB->record_exists('course', ['fullname' => '2026年度 5年2組']));
        $this->assertEquals(make_timestamp(2026, 4, 1, 0, 0, 0, \core_date::get_server_timezone()), $homeroom->startdate);

        // Users: names, kana readings, no password, manual auth by default; UUID link.
        $s1 = $DB->get_record('user', ['id' => $this->userid('s1')]);
        $this->assertSame('一花', $s1->firstname);
        $this->assertSame('鈴木', $s1->lastname);
        $this->assertSame('イチカ', $s1->firstnamephonetic);
        $this->assertSame('スズキ', $s1->lastnamephonetic);
        $this->assertSame('manual', $s1->auth);
        $this->assertSame('', $s1->password);
        $this->assertSame('', $s1->idnumber);
        $link = $DB->get_record('tool_oneroster_user', ['userid' => $s1->id], '*', MUST_EXIST);
        $this->assertSame(roster_builder::person_uuid('s1'), $link->uuid);
        $this->assertSame('active', $link->status);
        $this->assertSame(roster_builder::SCHOOLCODE, $link->schoolidentifier);
        $this->assertSame(
            roster_builder::BOARDCODE,
            $DB->get_field('tool_oneroster_user', 'schoolidentifier', ['userid' => $this->userid('b1')])
        );
        $this->assertEquals(9, $DB->count_records('tool_oneroster_user'));

        // Enrolments: manual, roles owned by this plugin, attendance number kept.
        $context = \context_course::instance($homeroom->id);
        $editingteacher = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $student = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $this->assertTrue($DB->record_exists('role_assignments', ['userid' => $this->userid('t1'),
            'contextid' => $context->id, 'roleid' => $editingteacher, 'component' => 'tool_oneroster']));
        $this->assertTrue($DB->record_exists('role_assignments', ['userid' => $s1->id,
            'contextid' => $context->id, 'roleid' => $student, 'component' => 'tool_oneroster']));
        $this->assertTrue(is_enrolled($context, $s1->id, '', true));
        $tracked = $DB->get_record('tool_oneroster_enrolment', ['courseid' => $homeroom->id, 'userid' => $s1->id,
            'role' => 'student'], '*', MUST_EXIST);
        $this->assertSame('1', $tracked->shussekino);
        $this->assertEquals(1, $tracked->publicflag);
        $this->assertEquals(0, $tracked->isprimary);
        $this->assertEquals(12, $DB->count_records('tool_oneroster_enrolment'));

        // History row.
        $record = $DB->get_record('tool_oneroster_import', [], '*', MUST_EXIST);
        $this->assertSame('committed', $record->status);
        $this->assertSame('2026', $record->schoolyear);
        $this->assertNotEmpty($record->timecompleted);

        // Public API (RELATIONS §3.4).
        $info = api::get_course_info((int) $homeroom->id);
        $this->assertSame('homeroom', $info->classtype);
        $this->assertSame('2026', $info->schoolyear);
        $this->assertSame('0501', $info->classcode);
        $this->assertSame(roster_builder::SCHOOLCODE, $info->schoolcode);
        $this->assertSame(['算数'], api::get_course_info((int) $maths->id)->subjects);
        $this->assertSame(['P02'], api::get_course_info((int) $maths->id)->subjectcodes);
        $this->assertNull(api::get_course_info((int) $this->getDataGenerator()->create_course()->id));
        $links = api::get_user_links();
        $this->assertCount(9, $links);
        $this->assertSame([$s1->id => roster_builder::person_uuid('s1')], api::get_user_links([$s1->id]));
    }

    /**
     * A dry run writes nothing but the history row, and predicts the commit's counts.
     *
     * @return void
     */
    public function test_dry_run_writes_nothing(): void {
        global $DB;

        $users = $DB->count_records('user');
        $courses = $DB->count_records('course');
        $categories = $DB->count_records('course_categories');
        $importer = $this->run_import('valid', false);

        $this->assert_first_import_counts($importer->get_plan());
        $this->assertEquals($users, $DB->count_records('user'));
        $this->assertEquals($courses, $DB->count_records('course'));
        $this->assertEquals($categories, $DB->count_records('course_categories'));
        foreach (['tool_oneroster_user', 'tool_oneroster_org', 'tool_oneroster_class', 'tool_oneroster_enrolment'] as $table) {
            $this->assertEquals(0, $DB->count_records($table), $table);
        }
        $this->assertSame('validated', $DB->get_field('tool_oneroster_import', 'status', []));
    }

    /**
     * Re-importing the same package changes nothing (TASKLIST "idempotency").
     *
     * @return void
     */
    public function test_reimport_is_idempotent(): void {
        global $DB;

        $path = $this->build_package('valid');
        (new importer($path, basename($path)))->execute(true);

        // Push every timestamp into the past so that any write would be visible.
        foreach (['tool_oneroster_user', 'tool_oneroster_org', 'tool_oneroster_class', 'tool_oneroster_enrolment'] as $table) {
            $DB->set_field($table, 'timemodified', 1);
        }
        $userids = array_keys(api::get_user_links());
        [$insql, $params] = $DB->get_in_or_equal($userids);
        $DB->set_field_select('user', 'timemodified', 1, "id $insql", $params);
        $counts = [];
        foreach (
            ['user', 'course', 'course_categories', 'role_assignments', 'user_enrolments', 'tool_oneroster_user',
                'tool_oneroster_org', 'tool_oneroster_class', 'tool_oneroster_enrolment'] as $table
        ) {
            $counts[$table] = $DB->count_records($table);
        }

        $importer = new importer($path, basename($path));
        $importer->execute(true);
        $plan = $importer->get_plan();

        $this->assertFalse($plan->has_changes());
        $this->assertSame(1, $plan->get('category', 'unchanged'));
        $this->assertSame(3, $plan->get('course', 'unchanged'));
        $this->assertSame(9, $plan->get('user', 'unchanged'));
        $this->assertSame(12, $plan->get('enrolment', 'unchanged'));
        foreach ($counts as $table => $count) {
            $this->assertEquals($count, $DB->count_records($table), $table);
        }
        foreach (['tool_oneroster_user', 'tool_oneroster_org', 'tool_oneroster_class', 'tool_oneroster_enrolment'] as $table) {
            $this->assertEquals(0, $DB->count_records_select($table, 'timemodified <> 1'), $table);
        }
        $this->assertEquals(0, $DB->count_records_select('user', "timemodified <> 1 AND id $insql", $params));
    }

    /**
     * Kana in hiragana is stored as katakana with a warning.
     *
     * @return void
     */
    public function test_kana_normalised_on_import(): void {
        global $DB;

        $importer = $this->run_import('kana-hiragana');
        $this->assertContains('kananormalised', $this->issue_codes($importer));
        $user = $DB->get_record('user', ['id' => $this->userid('s1')]);
        $this->assertSame('スズキ', $user->lastnamephonetic);
        $this->assertSame('イチカ', $user->firstnamephonetic);
    }

    /**
     * Passwords from userProfiles.csv are never stored; demographics are never read.
     *
     * @return void
     */
    public function test_passwords_and_demographics_ignored(): void {
        global $DB;

        $importer = $this->run_import('userprofiles');
        $this->assertContains('passwordignored', $this->issue_codes($importer));
        $this->assertSame('', $DB->get_field('user', 'password', ['id' => $this->userid('s1')]));

        $importer = $this->run_import('demographics');
        $this->assertContains('demographicsignored', $this->issue_codes($importer));
    }

    /**
     * A username used by an account the importer does not manage is a row error, never a match.
     *
     * @return void
     */
    public function test_username_taken_is_not_matched(): void {
        global $DB;

        $other = $this->getDataGenerator()->create_user(['username' => roster_builder::username('s1')]);
        $importer = $this->run_import('valid');

        $this->assertContains('usernametaken', $this->issue_codes($importer));
        $this->assertSame(8, $importer->get_plan()->get('user', 'add'));
        $this->assertSame(1, $importer->get_plan()->get('user', 'error'));
        $this->assertSame(10, $importer->get_plan()->get('enrolment', 'add'));
        $this->assertFalse($DB->record_exists('tool_oneroster_user', ['userid' => $other->id]));
    }

    /**
     * A pupil moved to another class: the old class enrolment is suspended, not deleted.
     *
     * @return void
     */
    public function test_class_change_suspends_old_enrolment(): void {
        global $DB;

        $this->run_import('valid');
        $s3 = $this->userid('s3');
        $old = $this->courseid('2026年度 5年1組');
        $new = $this->courseid('2026年度 5年2組');

        $files = roster_builder::files('valid');
        $files['enrollments.csv'] = str_replace(
            '"y26-cls-1","y26-school","y26-u-s3"',
            '"y26-cls-2","y26-school","y26-u-s3"',
            $files['enrollments.csv']
        );
        $path = make_request_directory() . '/RO_20260402_' . roster_builder::SCHOOLCODE . '.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $importer = new importer($path, basename($path));
        $importer->execute(true);

        $this->assertSame(1, $importer->get_plan()->get('enrolment', 'remove'));
        $this->assertSame(1, $importer->get_plan()->get('enrolment', 'add'));
        $this->assertFalse($DB->record_exists('tool_oneroster_enrolment', ['courseid' => $old, 'userid' => $s3]));
        $this->assertFalse(is_enrolled(\context_course::instance($old), $s3, '', true));
        $this->assertTrue(is_enrolled(\context_course::instance($old), $s3));
        $this->assertTrue(is_enrolled(\context_course::instance($new), $s3, '', true));
        $this->assertFalse($DB->record_exists('role_assignments', ['userid' => $s3,
            'contextid' => \context_course::instance($old)->id, 'component' => 'tool_oneroster']));
    }

    /**
     * A rejected package changes nothing and is recorded as failed.
     *
     * @return void
     */
    public function test_rejected_package(): void {
        global $DB;

        $sink = $this->redirectEvents();
        $importer = $this->run_import('delta-manifest');
        $events = array_map(fn($e) => get_class($e), $sink->get_events());
        $sink->close();

        $this->assertTrue($importer->get_result()->is_fatal());
        $this->assertSame('failed', $DB->get_field('tool_oneroster_import', 'status', []));
        $this->assertEquals(0, $DB->count_records('tool_oneroster_user'));
        $this->assertContains(event\import_failed::class, $events);
    }

    /**
     * Deleting a course or a user removes the importer's rows (observer).
     *
     * @return void
     */
    public function test_observers_clean_up(): void {
        global $DB;

        $this->run_import('valid');
        $courseid = $this->courseid('2026年度 5年2組');
        delete_course($courseid, false);
        $this->assertFalse($DB->record_exists('tool_oneroster_class', ['courseid' => $courseid]));
        $this->assertFalse($DB->record_exists('tool_oneroster_enrolment', ['courseid' => $courseid]));

        $userid = $this->userid('s1');
        delete_user($DB->get_record('user', ['id' => $userid]));
        $this->assertFalse($DB->record_exists('tool_oneroster_user', ['userid' => $userid]));
        $this->assertFalse($DB->record_exists('tool_oneroster_enrolment', ['userid' => $userid]));
    }

    /**
     * Upper-case UUIDs are matched case-insensitively (stored lower case).
     *
     * @return void
     */
    public function test_uppercase_uuid_matches(): void {
        $this->run_import('valid');
        $s1 = $this->userid('s1');
        $importer = $this->run_import('uppercase-uuid');
        $this->assertSame(0, $importer->get_plan()->get('user', 'add'));
        $this->assertSame([$s1 => roster_builder::person_uuid('s1')], api::get_user_links([$s1]));
    }

    /**
     * A validated import is committed once; a second commit of the same import is refused.
     *
     * @return void
     */
    public function test_import_is_committed_only_once(): void {
        global $DB;

        $path = $this->build_package('valid');
        $importid = (new importer($path, basename($path)))->execute(false);
        (new importer($path, basename($path)))->execute(true, $importid);
        $this->assertSame('committed', $DB->get_field('tool_oneroster_import', 'status', ['id' => $importid]));

        try {
            (new importer($path, basename($path)))->execute(true, $importid);
            $this->fail('A second commit of the same import must be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:notconfirmable', $e->errorcode);
        }
        $this->assertSame('committed', $DB->get_field('tool_oneroster_import', 'status', ['id' => $importid]));
        $this->assertEquals(1, $DB->count_records('tool_oneroster_import'));
    }

    /**
     * Pupils without an email address are enrolled, and the importer's courses send no welcome message.
     *
     * @return void
     */
    public function test_pupils_without_email_are_enrolled(): void {
        global $DB;

        $importer = $this->run_import('valid');
        $this->assertFalse($importer->get_result()->is_fatal());
        $this->assertNotContains('exception', $this->issue_codes($importer));
        $s1 = $this->userid('s1');
        $this->assertSame('', $DB->get_field('user', 'email', ['id' => $s1]));
        $courseid = $this->courseid('2026年度 5年1組');
        $this->assertTrue(is_enrolled(\context_course::instance($courseid), $s1, '', true));
        foreach ($DB->get_records('tool_oneroster_class') as $class) {
            $this->assertEquals(
                ENROL_DO_NOT_SEND_EMAIL,
                $DB->get_field('enrol', 'customint1', ['courseid' => $class->courseid, 'enrol' => 'manual'])
            );
        }
    }

    /**
     * A user the roster disables (enabledUser = false) is suspended and logged out.
     *
     * @return void
     */
    public function test_disabled_user_is_logged_out(): void {
        global $DB;

        $this->run_import('valid');
        $s1 = $this->userid('s1');
        $handler = new \core\tests\session\mock_handler();
        $handler->add_test_session((object) ['sid' => md5('tool_oneroster-s1'), 'userid' => $s1]);
        $this->assertEquals(1, $DB->count_records('sessions', ['userid' => $s1]));

        $this->run_import('disabled-user');

        $this->assertEquals(1, $DB->get_field('user', 'suspended', ['id' => $s1]));
        $this->assertEquals(0, $DB->count_records('sessions', ['userid' => $s1]));
    }

    /**
     * Values longer than Moodle's columns are row errors (username, email, sourcedId) or shortened (names),
     * never a failed import.
     *
     * @return void
     */
    public function test_overlong_values(): void {
        global $DB;

        $importer = $this->run_import('long-values');
        $codes = $this->issue_codes($importer);

        $this->assertFalse($importer->get_result()->is_fatal());
        $this->assertNotContains('exception', $codes);
        foreach (['nametruncated', 'usernametoolong', 'emailtoolong', 'sourcedidtoolong'] as $code) {
            $this->assertContains($code, $codes);
        }
        $this->assertSame(
            \core_text::substr(str_repeat('長', 101), 0, 100),
            $DB->get_field('user', 'lastname', ['id' => $this->userid('s1')])
        );
        // s2, s3 and s4 were skipped; the other six people were imported.
        $this->assertEquals(6, $DB->count_records('tool_oneroster_user'));
        $this->assertFalse($DB->record_exists('user', ['username' => roster_builder::username('s4'), 'deleted' => 0]));
    }
}
