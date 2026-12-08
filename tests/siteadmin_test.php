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
use tool_oneroster\local\rollover;
use tool_oneroster\tests\roster_builder;

/**
 * Tests that a roster package can never change or depart a site administrator's account.
 *
 * A package UUID that resolves to an admin (through the identity layer or a tool_oneroster_user
 * link) must not let an importer rewrite the admin's email or username, or suspend the admin.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(local\user_mapper::class)]
#[CoversClass(rollover::class)]
#[CoversClass(identity_bridge::class)]
final class siteadmin_test extends oneroster_testcase {
    /**
     * Link the admin account to a UUID, as an identity-layer match would.
     *
     * @param string $uuid
     * @return \stdClass the admin's user row before the import
     */
    private function link_admin(string $uuid): \stdClass {
        global $DB;

        $admin = get_admin();
        $DB->insert_record('tool_oneroster_user', (object) [
            'userid' => $admin->id,
            'uuid' => $uuid,
            'status' => 'active',
            'schoolidentifier' => roster_builder::SCHOOLCODE,
            'lastimportid' => 0,
            'timedeparted' => null,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        return $DB->get_record('user', ['id' => $admin->id], '*', MUST_EXIST);
    }

    /**
     * A package row carrying an admin's UUID is a row error and leaves the account untouched.
     *
     * @return void
     */
    public function test_admin_uuid_in_package_is_skipped(): void {
        global $DB;

        $before = $this->link_admin(roster_builder::person_uuid('s1'));
        $importer = $this->run_import('valid');

        $this->assertContains('siteadminskipped', $this->issue_codes($importer));
        $after = $DB->get_record('user', ['id' => $before->id], '*', MUST_EXIST);
        $this->assertSame($before->username, $after->username);
        $this->assertSame($before->email, $after->email);
        $this->assertSame($before->firstname, $after->firstname);
        $this->assertSame($before->lastname, $after->lastname);
        $this->assertEquals(0, $after->suspended);
        $this->assertFalse($DB->record_exists('tool_oneroster_enrolment', ['userid' => $before->id]));
    }

    /**
     * An admin linked to a UUID that is missing from the package is never departed.
     *
     * @return void
     */
    public function test_admin_link_is_not_departed(): void {
        global $DB;

        $before = $this->link_admin(roster_builder::uuid(999));
        $this->run_import('valid', true, 'suspend');

        $this->assertEquals(0, $DB->get_field('user', 'suspended', ['id' => $before->id]));
        $this->assertSame('active', $DB->get_field('tool_oneroster_user', 'status', ['userid' => $before->id]));

        rollover::depart_user($DB->get_record('tool_oneroster_user', ['userid' => $before->id]), 'suspend');
        $this->assertEquals(0, $DB->get_field('user', 'suspended', ['id' => $before->id]));
    }

    /**
     * Identity layer present: a package UUID that ltisource_eportal resolves to an admin is skipped too.
     *
     * Runs only where ltisource_eportal is installed (CI adds it); skipped otherwise.
     *
     * @return void
     */
    public function test_admin_uuid_from_identity_layer_is_skipped(): void {
        global $DB;

        identity_bridge::force_availability(null);
        if (!(new identity_bridge())->is_available()) {
            $this->markTestSkipped('ltisource_eportal is not installed on this site.');
        }
        $admin = get_admin();
        \ltisource_eportal\identity::assign_uuid((int) $admin->id, roster_builder::person_uuid('s1'), 'portal');
        $before = $DB->get_record('user', ['id' => $admin->id], '*', MUST_EXIST);

        $importer = $this->run_import('valid');

        $this->assertContains('siteadminskipped', $this->issue_codes($importer));
        $after = $DB->get_record('user', ['id' => $admin->id], '*', MUST_EXIST);
        foreach (['username', 'email', 'firstname', 'lastname', 'suspended'] as $field) {
            $this->assertSame($before->$field, $after->$field, $field);
        }
        $this->assertFalse($DB->record_exists('tool_oneroster_user', ['userid' => $admin->id]));
        $this->assertFalse($DB->record_exists('tool_oneroster_enrolment', ['userid' => $admin->id]));
    }
}
