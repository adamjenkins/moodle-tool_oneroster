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
use tool_oneroster\local\identity_bridge;
use tool_oneroster\tests\roster_builder;

/**
 * Tests for the soft dependency on ltisource_eportal (RELATIONS §3.1, §3.2).
 *
 * The absent path is simulated with identity_bridge::force_availability(false), because
 * PHPUnit cannot uninstall a plugin. The present path runs only where ltisource_eportal is
 * installed (the 5.3 test site in the final pass) and is skipped otherwise.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(identity_bridge::class)]
#[CoversClass(local\user_mapper::class)]
#[CoversClass(local\org_mapper::class)]
final class identity_bridge_test extends oneroster_testcase {
    /**
     * Skip unless ltisource_eportal is installed, and let the bridge see it.
     *
     * @return void
     */
    private function require_identity_layer(): void {
        identity_bridge::force_availability(null);
        if (!(new identity_bridge())->is_available()) {
            $this->markTestSkipped('ltisource_eportal is not installed on this site.');
        }
    }

    /**
     * Absent: the import works end to end, UUIDs only in tool_oneroster_user, one notice.
     *
     * @return void
     */
    public function test_absent_identity_layer(): void {
        global $DB;

        $bridge = new identity_bridge();
        $this->assertFalse($bridge->is_available());
        $this->assertNull($bridge->find_userid_by_uuid(roster_builder::person_uuid('s1')));
        $this->assertTrue($bridge->assign_uuid(2, roster_builder::person_uuid('s1')));
        $this->assertNull($bridge->update_profile(2, ['eportalgrade' => 'P5']));
        $this->assertFalse($bridge->update_org(1, roster_builder::SCHOOLCODE, 'x', null, true));

        $importer = $this->run_import('valid');
        $this->assertSame(['noidentitylayer'], $importer->get_plan()->get_notices());
        $this->assertSame(9, $importer->get_plan()->get('user', 'add'));
        $this->assertSame(
            roster_builder::person_uuid('s1'),
            $DB->get_field('tool_oneroster_user', 'uuid', ['userid' => $this->userid('s1')])
        );
        $this->assertSame(
            'ltisource_eportal is not installed: UUIDs are kept for matching only and are not sent to tools',
            get_string('noidentitylayer', 'tool_oneroster')
        );
        // No eportal* profile data is written anywhere.
        $fieldids = $DB->get_fieldset_select('user_info_field', 'id', $DB->sql_like('shortname', ':p'), ['p' => 'eportal%']);
        if ($fieldids) {
            [$insql, $params] = $DB->get_in_or_equal($fieldids);
            $this->assertEquals(0, $DB->count_records_select('user_info_data', "fieldid $insql", $params));
        }
    }

    /**
     * Present: UUID assigned with SOURCE_ROSTER, profile values and org codes written.
     *
     * @return void
     */
    public function test_present_identity_layer(): void {
        $this->require_identity_layer();

        $importer = $this->run_import('valid');
        $this->assertNotContains('noidentitylayer', $importer->get_plan()->get_notices());
        $s1 = $this->userid('s1');
        $this->assertSame(roster_builder::person_uuid('s1'), \ltisource_eportal\identity::get_uuid($s1));
        $this->assertSame($s1, \ltisource_eportal\identity::find_userid_by_uuid(roster_builder::person_uuid('s1')));

        $profile = \ltisource_eportal\identity::get_profile($s1);
        $this->assertSame('S', $profile->accounttype);
        $this->assertSame('student', $profile->role);
        $this->assertSame(roster_builder::SCHOOLCODE, $profile->schoolcode);
        $this->assertSame('P5', $profile->grade);
        $this->assertSame('5年1組', $profile->classname);
        $this->assertSame('1', $profile->shussekino);
        $this->assertSame('2026', $profile->schoolyear);
        $this->assertSame('鈴木', $profile->preferredfamily);
        $this->assertSame('一花', $profile->preferredgiven);

        $teacher = \ltisource_eportal\identity::get_profile($this->userid('t1'));
        $this->assertSame('teacher', $teacher->role);
        $this->assertNull($teacher->grade);
        $board = \ltisource_eportal\identity::get_profile($this->userid('b1'));
        $this->assertSame('B', $board->accounttype);
        $this->assertNull($board->schoolcode);

        global $DB;
        $categoryid = (int) $DB->get_field('course_categories', 'id', ['idnumber' => roster_builder::SCHOOLCODE]);
        $codes = \ltisource_eportal\org::get_for_category($categoryid);
        $this->assertSame(roster_builder::SCHOOLCODE, $codes->schoolcode);
        $this->assertSame(roster_builder::BOARDCODE, $codes->boardcode);

        // Idempotent in the identity layer too.
        $importer = $this->run_import('valid');
        $this->assertFalse($importer->get_plan()->has_changes());
    }

    /**
     * Present: an account pre-registered with a portal UUID (V6 p.97-98, OR-13 ②) is adopted.
     *
     * @return void
     */
    public function test_existing_uuid_is_adopted(): void {
        global $DB;
        $this->require_identity_layer();

        $existing = $this->getDataGenerator()->create_user(['username' => 'portal-made']);
        \ltisource_eportal\identity::assign_uuid($existing->id, roster_builder::person_uuid('s1'), 'portal');
        $importer = $this->run_import('valid');

        $this->assertSame(8, $importer->get_plan()->get('user', 'add'));
        $this->assertSame(1, $importer->get_plan()->get('user', 'update'));
        $this->assertSame(roster_builder::username('s1'), $DB->get_field('user', 'username', ['id' => $existing->id]));
        $this->assertEquals($existing->id, $DB->get_field(
            'tool_oneroster_user',
            'userid',
            ['uuid' => roster_builder::person_uuid('s1')]
        ));
    }

    /**
     * Present: a UUID conflict is a row error and nothing else of that user changes (D-8).
     *
     * @return void
     */
    public function test_uuid_conflict_is_row_error(): void {
        global $DB;
        $this->require_identity_layer();

        $this->run_import('valid');
        $s1 = $this->userid('s1');
        $replacement = '1a2b3c4d-0000-4000-8000-000000000001';
        \ltisource_eportal\identity::replace_uuid($s1, $replacement, 'test');
        $DB->set_field('user', 'firstname', 'changed', ['id' => $s1]);

        $importer = $this->run_import('valid');
        $this->assertContains('uuidconflict', $this->issue_codes($importer));
        $this->assertSame(1, $importer->get_plan()->get('user', 'error'));
        // The importer never overwrote the replacement, nor the other fields.
        $this->assertSame($replacement, \ltisource_eportal\identity::get_uuid($s1));
        $this->assertSame('changed', $DB->get_field('user', 'firstname', ['id' => $s1]));
        // Its enrolments were not removed either.
        $this->assertTrue(is_enrolled(\context_course::instance($this->courseid('2026年度 5年1組')), $s1, '', true));
    }
}
