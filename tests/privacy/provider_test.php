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

namespace tool_oneroster\privacy;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../classes/roster_builder.php');

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use tool_oneroster\local\identity_bridge;
use tool_oneroster\local\importer;
use tool_oneroster\tests\roster_builder;

/**
 * Privacy provider tests, backed by a real import.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /** @var int[] user ids by fixture key */
    private array $users = [];
    /** @var int admin who ran the import */
    private int $adminid;

    /**
     * Import the fixture roster.
     *
     * @return void
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        identity_bridge::force_availability(false);
        $this->adminid = (int) get_admin()->id;
        $path = roster_builder::build(make_request_directory(), 'valid');
        (new importer($path, basename($path)))->execute(true);
        foreach (['s1', 's2', 't1'] as $key) {
            $this->users[$key] = (int) $DB->get_field('user', 'id', ['username' => roster_builder::username($key)]);
        }
    }

    /**
     * Restore detection.
     *
     * @return void
     */
    public function tearDown(): void {
        identity_bridge::force_availability(null);
        parent::tearDown();
    }

    /**
     * Metadata names every table and link.
     *
     * @return void
     */
    public function test_get_metadata(): void {
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('tool_oneroster'));
        $names = array_map(fn($item) => $item->get_name(), $collection->get_collection());
        foreach (
            ['tool_oneroster_user', 'tool_oneroster_enrolment', 'tool_oneroster_import', 'core_files', 'core_user',
                'core_role', 'ltisource'] as $name
        ) {
            $this->assertContains($name, $names);
        }
    }

    /**
     * Contexts and users.
     *
     * @return void
     */
    public function test_contexts_and_users(): void {
        $system = \context_system::instance();
        $ids = provider::get_contexts_for_userid($this->users['s1'])->get_contextids();
        $this->assertSame([$system->id], array_map('intval', $ids));
        $this->assertSame([$system->id], array_map('intval', provider::get_contexts_for_userid($this->adminid)->get_contextids()));
        $other = $this->getDataGenerator()->create_user();
        $this->assertSame([], array_map('intval', provider::get_contexts_for_userid($other->id)->get_contextids()));

        $userlist = new userlist($system, 'tool_oneroster');
        provider::get_users_in_context($userlist);
        $ids = $userlist->get_userids();
        $this->assertContains($this->users['s1'], $ids);
        $this->assertContains($this->adminid, $ids);
        $this->assertNotContains((int) $other->id, $ids);

        $userlist = new userlist(\context_user::instance($other->id), 'tool_oneroster');
        provider::get_users_in_context($userlist);
        $this->assertSame([], $userlist->get_userids());
    }

    /**
     * Export holds the UUID link and enrolments, and the imports for the admin.
     *
     * @return void
     */
    public function test_export_user_data(): void {
        $system = \context_system::instance();
        $this->export_context_data_for_user($this->users['s1'], $system, 'tool_oneroster');
        $data = writer::with_context($system)->get_data([get_string('pluginname', 'tool_oneroster')]);
        $this->assertSame(roster_builder::person_uuid('s1'), $data->link->uuid);
        $this->assertCount(2, $data->enrolments);
        $this->assertSame('1', $data->enrolments[0]->shussekino);

        writer::reset();
        $this->export_context_data_for_user($this->adminid, $system, 'tool_oneroster');
        $data = writer::with_context($system)->get_data([get_string('pluginname', 'tool_oneroster')]);
        $this->assertCount(1, $data->imports);
    }

    /**
     * Delete for one user, for a list, and for everyone.
     *
     * @return void
     */
    public function test_delete(): void {
        global $DB;

        $system = \context_system::instance();
        provider::delete_data_for_user(new approved_contextlist(
            \core_user::get_user($this->users['s1']),
            'tool_oneroster',
            [$system->id]
        ));
        $this->assertFalse($DB->record_exists('tool_oneroster_user', ['userid' => $this->users['s1']]));
        $this->assertFalse($DB->record_exists('tool_oneroster_enrolment', ['userid' => $this->users['s1']]));
        $this->assertTrue($DB->record_exists('tool_oneroster_user', ['userid' => $this->users['s2']]));

        provider::delete_data_for_users(new approved_userlist(
            $system,
            'tool_oneroster',
            [$this->users['s2'], $this->adminid]
        ));
        $this->assertFalse($DB->record_exists('tool_oneroster_user', ['userid' => $this->users['s2']]));
        $this->assertFalse($DB->record_exists('tool_oneroster_import', ['userid' => $this->adminid]));
        $this->assertEquals(1, $DB->count_records('tool_oneroster_import', ['userid' => 0]));
        $this->assertTrue($DB->record_exists('tool_oneroster_user', ['userid' => $this->users['t1']]));

        provider::delete_data_for_all_users_in_context($system);
        $this->assertEquals(0, $DB->count_records('tool_oneroster_user'));
        $this->assertEquals(0, $DB->count_records('tool_oneroster_enrolment'));
    }

    /**
     * A staged package survives a per-user delete and is removed when everyone's data is deleted.
     *
     * @return void
     */
    public function test_delete_all_removes_staged_packages(): void {
        $system = \context_system::instance();
        $fs = get_file_storage();
        $importid = $this->get_import_id();
        $fs->create_file_from_string([
            'contextid' => $system->id,
            'component' => 'tool_oneroster',
            'filearea' => 'package',
            'itemid' => $importid,
            'filepath' => '/',
            'filename' => 'RO_20260401_B113210000014.zip',
        ], 'staged');
        $other = \context_coursecat::instance(\core_course_category::get_default()->id);
        $fs->create_file_from_string([
            'contextid' => $other->id,
            'component' => 'tool_oneroster',
            'filearea' => 'package',
            'itemid' => $importid,
            'filepath' => '/',
            'filename' => 'elsewhere.zip',
        ], 'other');

        provider::delete_data_for_users(new approved_userlist($system, 'tool_oneroster', [$this->users['s1']]));
        $this->assertCount(1, $fs->get_area_files($system->id, 'tool_oneroster', 'package', false, 'id', false));

        provider::delete_data_for_all_users_in_context($other);
        $this->assertCount(1, $fs->get_area_files($system->id, 'tool_oneroster', 'package', false, 'id', false));

        provider::delete_data_for_all_users_in_context($system);
        $this->assertCount(0, $fs->get_area_files($system->id, 'tool_oneroster', 'package', false, 'id', false));
        $this->assertCount(1, $fs->get_area_files($other->id, 'tool_oneroster', 'package', false, 'id', false));
    }

    /**
     * Id of the import run in setUp().
     *
     * @return int
     */
    private function get_import_id(): int {
        global $DB;
        return (int) $DB->get_field('tool_oneroster_import', 'id', ['userid' => $this->adminid], MUST_EXIST);
    }
}
