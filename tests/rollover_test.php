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
use tool_oneroster\local\rollover;
use tool_oneroster\tests\roster_builder;

/**
 * Tests for the annual rollover (年次更新): next-year roster, departures, archiving, purge.
 *
 * Fixture: 2026 has 5年1組/5年2組 with t1, t2, s1–s6; 2027 has 6年1組/6年2組 with t1, t3,
 * s1–s5 and the newcomer s7 (s6 and t2 left). Every sourcedId changes between the years.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(rollover::class)]
#[CoversClass(local\user_mapper::class)]
final class rollover_test extends oneroster_testcase {
    /**
     * Next year: same UUIDs keep the same accounts; leavers are suspended; newcomers added.
     *
     * @return void
     */
    public function test_next_year_suspends_departed_and_keeps_uuids(): void {
        global $DB;

        $this->run_import('valid');
        $before = [];
        foreach (['t1', 'b1', 's1', 's2', 's3', 's4', 's5'] as $key) {
            $before[$key] = $this->userid($key);
        }
        $oldcourse = $this->courseid('2026年度 5年1組');

        $importer = $this->run_import('nextyear');
        $plan = $importer->get_plan();

        $this->assertSame(2, $plan->get('user', 'add'));
        $this->assertSame(2, $plan->get('user', 'depart'));
        $this->assertSame(7, $plan->get('user', 'unchanged'));
        $this->assertSame(3, $plan->get('course', 'add'));
        $this->assertSame(12, $plan->get('enrolment', 'add'));
        $this->assertSame(0, $plan->get('enrolment', 'remove'));
        foreach ($before as $key => $userid) {
            $this->assertSame($userid, $this->userid($key), $key);
        }
        foreach (['s6', 't2'] as $key) {
            $userid = $this->userid($key);
            $this->assertEquals(1, $DB->get_field('user', 'suspended', ['id' => $userid]));
            $link = $DB->get_record('tool_oneroster_user', ['userid' => $userid]);
            $this->assertSame('departed', $link->status);
            $this->assertNotEmpty($link->timedeparted);
            $this->assertSame(roster_builder::person_uuid($key), $link->uuid);
        }
        $this->assertEquals(0, $DB->get_field('user', 'suspended', ['id' => $this->userid('s7')]));
        // Last year's courses keep their enrolments (archiving is off by default).
        $this->assertTrue(is_enrolled(\context_course::instance($oldcourse), $before['s1'], '', true));
        $this->assertEquals(1, $DB->get_field('course', 'visible', ['id' => $oldcourse]));
        $this->assertTrue($DB->record_exists('course', ['fullname' => '2027年度 6年1組']));
    }

    /**
     * Archiving hides the previous year's courses; moving puts them in the archive category.
     *
     * @return void
     */
    public function test_archive_previous_year(): void {
        global $DB;

        $this->run_import('valid');
        set_config('archiveaction', 'hide', 'tool_oneroster');
        $importer = $this->run_import('nextyear');
        $this->assertSame(3, $importer->get_plan()->get('course', 'archive'));
        $this->assertEquals(0, $DB->get_field('course', 'visible', ['id' => $this->courseid('2026年度 5年1組')]));
        $this->assertEquals(1, $DB->get_field('course', 'visible', ['id' => $this->courseid('2027年度 6年1組')]));

        $archive = $this->getDataGenerator()->create_category(['name' => 'Archive']);
        set_config('archiveaction', 'move', 'tool_oneroster');
        set_config('archivecategory', $archive->id, 'tool_oneroster');
        $importer = $this->run_import('nextyear');
        $this->assertSame(3, $importer->get_plan()->get('course', 'archive'));
        $this->assertEquals($archive->id, $DB->get_field('course', 'category', ['id' => $this->courseid('2026年度 5年1組')]));
    }

    /**
     * Departure action "unenrol" removes the importer's enrolments instead of suspending.
     *
     * @return void
     */
    public function test_depart_unenrol(): void {
        global $DB;

        $this->run_import('valid');
        $s6 = $this->userid('s6');
        $course = $this->courseid('2026年度 5年2組');
        $this->run_import('nextyear', true, 'unenrol');

        $this->assertEquals(0, $DB->get_field('user', 'suspended', ['id' => $s6]));
        $this->assertSame('departed', $DB->get_field('tool_oneroster_user', 'status', ['userid' => $s6]));
        $this->assertFalse($DB->record_exists('tool_oneroster_enrolment', ['userid' => $s6]));
        $this->assertFalse(is_enrolled(\context_course::instance($course), $s6));
    }

    /**
     * Departure action "none" leaves leavers alone and says so.
     *
     * @return void
     */
    public function test_depart_none(): void {
        global $DB;

        $this->run_import('valid');
        $importer = $this->run_import('nextyear', true, 'none');
        $this->assertSame(0, $importer->get_plan()->get('user', 'depart'));
        $this->assertContains('departuresleftalone', $importer->get_plan()->get_notices());
        $this->assertSame('active', $DB->get_field('tool_oneroster_user', 'status', ['userid' => $this->userid('s6')]));
        $this->assertEquals(0, $DB->get_field('user', 'suspended', ['id' => $this->userid('s6')]));
    }

    /**
     * When a users.csv row has no usable UUID, no one is departed and no enrolment is removed.
     *
     * @return void
     */
    public function test_incomplete_roster_departs_no_one(): void {
        global $DB;

        $this->run_import('valid');
        $s3 = $this->userid('s3');
        $importer = $this->run_import('missing-uuid');
        $plan = $importer->get_plan();

        $this->assertSame(0, $plan->get('user', 'depart'));
        $this->assertSame(0, $plan->get('enrolment', 'remove'));
        $this->assertContains('departuresskipped', $plan->get_notices());
        $this->assertContains('enrolmentremovalsskipped', $plan->get_notices());
        $this->assertSame('active', $DB->get_field('tool_oneroster_user', 'status', ['userid' => $s3]));
        $this->assertTrue(is_enrolled(\context_course::instance($this->courseid('2026年度 5年1組')), $s3, '', true));
    }

    /**
     * A departed user who appears again is reactivated.
     *
     * @return void
     */
    public function test_returning_user_is_reactivated(): void {
        global $DB;

        $this->run_import('valid');
        $this->run_import('nextyear');
        $s6 = $this->userid('s6');
        $this->assertEquals(1, $DB->get_field('user', 'suspended', ['id' => $s6]));

        $importer = $this->run_import('valid');
        $this->assertSame(2, $importer->get_plan()->get('user', 'reactivate'));
        $this->assertEquals(0, $DB->get_field('user', 'suspended', ['id' => $s6]));
        $link = $DB->get_record('tool_oneroster_user', ['userid' => $s6]);
        $this->assertSame('active', $link->status);
        $this->assertNull($link->timedeparted);
    }

    /**
     * Departed users are deleted after the retention period, never before; 0 = never.
     *
     * @return void
     */
    public function test_purge_departed(): void {
        global $DB;

        $this->run_import('valid');
        $this->run_import('nextyear');
        $s6 = $this->userid('s6');
        $t2 = $this->userid('t2');
        $s1 = $this->userid('s1');
        $now = time();

        $this->assertSame(0, rollover::purge_departed(0, $now + 365 * DAYSECS));
        $this->assertSame(0, rollover::purge_departed(30, $now + 29 * DAYSECS));
        $this->assertSame(2, rollover::purge_departed(30, $now + 31 * DAYSECS));

        $this->assertEquals(1, $DB->get_field('user', 'deleted', ['id' => $s6]));
        $this->assertEquals(1, $DB->get_field('user', 'deleted', ['id' => $t2]));
        $this->assertEquals(0, $DB->get_field('user', 'deleted', ['id' => $s1]));
        $this->assertFalse($DB->record_exists('tool_oneroster_user', ['userid' => $s6]));
        $this->assertFalse($DB->record_exists('tool_oneroster_enrolment', ['userid' => $s6]));
    }

    /**
     * A departed account that was reactivated by hand, or whose link changed after it departed, is not purged.
     *
     * @return void
     */
    public function test_purge_skips_reactivated_and_changed_accounts(): void {
        global $DB;

        $this->run_import('valid');
        $this->run_import('nextyear');
        $s6 = $this->userid('s6');
        $t2 = $this->userid('t2');
        $now = time();

        // An administrator lets s6 log in again.
        \core\user::update_user((object) ['id' => $s6, 'suspended' => 0], false);

        $this->assertSame(1, rollover::purge_departed(30, $now + 31 * DAYSECS));
        $this->assertEquals(0, $DB->get_field('user', 'deleted', ['id' => $s6]));
        $this->assertEquals(1, $DB->get_field('user', 'deleted', ['id' => $t2]));
        $this->assertTrue($DB->record_exists('tool_oneroster_user', ['userid' => $s6]));

        // Suspended again, but its link was changed after the departure: still kept.
        \core\user::update_user((object) ['id' => $s6, 'suspended' => 1], false);
        $link = $DB->get_record('tool_oneroster_user', ['userid' => $s6], '*', MUST_EXIST);
        $DB->set_field('tool_oneroster_user', 'timemodified', $link->timedeparted + 10, ['id' => $link->id]);
        $this->assertSame(0, rollover::purge_departed(30, $now + 31 * DAYSECS));
        $this->assertEquals(0, $DB->get_field('user', 'deleted', ['id' => $s6]));
    }

    /**
     * With the "remove from courses" departure action accounts stay active, so they are never purged.
     *
     * @return void
     */
    public function test_purge_skips_unenrolled_active_accounts(): void {
        global $DB;

        $this->run_import('valid');
        $this->run_import('nextyear', true, 'unenrol');
        $s6 = $this->userid('s6');

        $this->assertSame(0, rollover::purge_departed(30, time() + 31 * DAYSECS));
        $this->assertEquals(0, $DB->get_field('user', 'deleted', ['id' => $s6]));
    }
}
