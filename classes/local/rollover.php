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

/**
 * Annual rollover (年次更新): departures, archiving of previous-year courses, purging.
 *
 * - Departures: managed users whose primary org is in the package but who are missing from
 *   it are suspended (default), unenrolled from the importer's courses, or left alone
 *   ("departaction"). Users present but with failed rows are never departed, and when any
 *   users.csv row lacks a usable UUID no one is departed (the package cannot prove absence).
 * - Archiving: courses of the package's schools from earlier school years are hidden or moved
 *   to an archive category ("archiveaction").
 * - Purge: departed users are deleted after "purgedepartedafterdays" days (0 = never), by the
 *   purge_departed task, but only while the account is still suspended and its link has not
 *   changed since the departure. UUIDs are kept by the identity layer across years until then.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rollover extends mapper {
    /** @var string[] valid departure actions */
    public const DEPARTACTIONS = ['suspend', 'unenrol', 'none'];
    /** @var string[] valid archive actions */
    public const ARCHIVEACTIONS = ['none', 'hide', 'move'];

    /**
     * Depart managed users missing from the package.
     *
     * @param array $usermap user sourcedId => user id (array<string,int>)
     * @param string $departaction suspend | unenrol | none
     * @return void
     */
    public function apply_departures(array $usermap, string $departaction): void {
        global $DB;

        if ($this->roster->incompleteusers) {
            $this->plan->add_notice('departuresskipped');
            return;
        }
        $scope = $this->roster->get_org_identifiers();
        if (!$scope) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($scope, SQL_PARAMS_NAMED);
        $params['active'] = 'active';
        $candidates = $DB->get_records_select('tool_oneroster_user', "status = :active AND schoolidentifier $insql", $params);
        $present = array_flip(array_map('intval', $usermap));

        $count = 0;
        foreach ($candidates as $link) {
            if (isset($present[(int) $link->userid]) || isset($this->roster->protecteduuids[$link->uuid])) {
                continue;
            }
            if (is_siteadmin((int) $link->userid)) {
                // A stale or planted link must never suspend or unenrol a site administrator.
                continue;
            }
            $count++;
            if ($departaction === 'none') {
                continue;
            }
            $this->plan->record('user', 'depart');
            if ($this->commit) {
                self::depart_user($link, $departaction);
            }
        }
        if ($departaction === 'none' && $count) {
            $this->plan->add_notice('departuresleftalone');
        }
    }

    /**
     * Depart one user.
     *
     * @param \stdClass $link tool_oneroster_user row
     * @param string $departaction suspend | unenrol
     * @return void
     */
    public static function depart_user(\stdClass $link, string $departaction): void {
        global $DB;

        if (is_siteadmin((int) $link->userid)) {
            return;
        }
        if ($departaction === 'suspend') {
            $suspended = $DB->get_field('user', 'suspended', ['id' => $link->userid, 'deleted' => 0]);
            if ($suspended !== false && (int) $suspended === 0) {
                \core\user::update_user((object) ['id' => $link->userid, 'suspended' => 1], false);
                \core\session\manager::destroy_user_sessions($link->userid);
            }
        } else if ($departaction === 'unenrol') {
            foreach ($DB->get_records('tool_oneroster_enrolment', ['userid' => $link->userid]) as $row) {
                enrolment_mapper::remove_tracked($row, true);
            }
        }
        $now = time();
        $DB->update_record('tool_oneroster_user', (object) [
            'id' => $link->id,
            'status' => 'departed',
            'timedeparted' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Hide or move courses of the package's schools from earlier school years.
     *
     * @return void
     */
    public function archive_previous_years(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');

        $action = (string) self::config('archiveaction', 'none');
        $schools = $this->roster->get_school_identifiers();
        if ($action === 'none' || !$schools || $this->roster->schoolyear === '') {
            return;
        }
        $archivecategory = (int) self::config('archivecategory', 0);
        if ($action === 'move' && !$DB->record_exists('course_categories', ['id' => $archivecategory])) {
            $this->result->warning('archivecategorymissing');
            return;
        }

        [$insql, $params] = $DB->get_in_or_equal($schools, SQL_PARAMS_NAMED);
        $params['year'] = $this->roster->schoolyear;
        $sql = "SELECT c.id, c.visible, c.category
                  FROM {tool_oneroster_class} oc
                  JOIN {course} c ON c.id = oc.courseid
                 WHERE oc.schoolidentifier $insql
                   AND oc.schoolyear < :year";
        $tomove = [];
        foreach ($DB->get_records_sql($sql, $params) as $course) {
            if ($action === 'hide' && (int) $course->visible === 1) {
                $this->plan->record('course', 'archive');
                if ($this->commit) {
                    course_change_visibility($course->id, false);
                }
            } else if ($action === 'move' && (int) $course->category !== $archivecategory) {
                $this->plan->record('course', 'archive');
                $tomove[] = (int) $course->id;
            }
        }
        if ($this->commit && $tomove) {
            move_courses($tomove, $archivecategory);
        }
    }

    /**
     * Delete departed users after the retention period (purge_departed task).
     *
     * Deleting the account removes the child's personal data through core's delete_user()
     * and, by observer, this plugin's rows. Only accounts that are still in the state the
     * departure left them in are deleted: the account is still suspended, and the link was not
     * changed after timedeparted (depart_user() writes both times together). An account an
     * administrator reactivated, or one departed with "unenrol" (which stays active), is kept.
     *
     * @param int $days retention in days; 0 = never purge
     * @param int|null $now current time (tests)
     * @return int users deleted
     */
    public static function purge_departed(int $days, ?int $now = null): int {
        global $DB;

        if ($days <= 0) {
            return 0;
        }
        $now = $now ?? time();
        $cutoff = $now - ($days * DAYSECS);
        $links = $DB->get_records_select(
            'tool_oneroster_user',
            'status = :departed AND timedeparted IS NOT NULL AND timedeparted <= :cutoff AND timemodified <= timedeparted',
            ['departed' => 'departed', 'cutoff' => $cutoff]
        );
        $count = 0;
        foreach ($links as $link) {
            $user = $DB->get_record('user', ['id' => $link->userid]);
            if ($user && !$user->deleted && (int) $user->suspended !== 1) {
                // Reactivated (or never suspended): keep the account and its link.
                continue;
            }
            if ($user && !$user->deleted && !is_siteadmin($user)) {
                \core\user::delete_user($user);
                $count++;
            }
            $DB->delete_records('tool_oneroster_enrolment', ['userid' => $link->userid]);
            $DB->delete_records('tool_oneroster_user', ['id' => $link->id]);
        }
        return $count;
    }
}
