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
 * Maps OneRoster enrollments to manual enrolments plus course roles, tracked in
 * tool_oneroster_enrolment (enrollments.csv roles and primary flag: V6 p.95).
 *
 * Roles are assigned with component 'tool_oneroster', so teachers cannot remove them by
 * mistake and the importer only ever removes roles it granted. Role mapping:
 * student → studentrole; teacher with primary=true (担任・主たる教科担任) → teacherrole;
 * other teachers → nonprimaryteacherrole; administrator, aide, proctor → aiderole.
 *
 * Bulk semantics (OneRoster 1.2 CSV Binding §2.4): for every course in the package, a tracked role the
 * package no longer lists is removed and, when it was the user's last tracked role there, the
 * manual enrolment is SUSPENDED (not deleted), so a pupil's work in a class survives a
 * mid-year class change. Courses not in the package (previous years) are not touched here.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class enrolment_mapper extends mapper {
    /** @var array<int, \stdClass|null> manual enrolment instance per course id */
    private array $instances = [];
    /** @var \enrol_plugin|null */
    private ?\enrol_plugin $manual = null;

    /**
     * Apply enrolments.
     *
     * @param array $classmap class sourcedId => course id (0 = pending) (array<string,int>)
     * @param array $usermap user sourcedId => user id (0 = pending) (array<string,int>)
     * @param int[] $protecteduserids users whose roster rows failed: never remove their roles
     * @return void
     */
    public function apply(array $classmap, array $usermap, array $protecteduserids): void {
        global $DB;

        $this->manual = enrol_get_plugin('manual');
        if (!$this->manual) {
            $this->result->warning('nomanualenrol');
            return;
        }
        $roles = self::role_ids();

        $tracked = [];
        $courseids = array_values(array_filter(array_unique($classmap)));
        if ($courseids) {
            [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
            foreach ($DB->get_records_select('tool_oneroster_enrolment', "courseid $insql", $params) as $row) {
                $tracked[$row->courseid . '|' . $row->userid . '|' . $row->role] = $row;
            }
        }

        $seen = [];
        foreach ($this->roster->enrolments as $enrolment) {
            if (!array_key_exists($enrolment['class'], $classmap) || !array_key_exists($enrolment['user'], $usermap)) {
                // The class or user row failed; already reported.
                continue;
            }
            $courseid = $classmap[$enrolment['class']];
            $userid = $usermap[$enrolment['user']];
            if ($courseid === 0 || $userid === 0) {
                $this->plan->record('enrolment', 'add');
                continue;
            }
            $roleid = self::map_role($enrolment['role'], $enrolment['primary'], $roles);
            $key = $courseid . '|' . $userid . '|' . $enrolment['role'];
            $values = [
                'roleid' => $roleid,
                'isprimary' => $enrolment['primary'] ? 1 : 0,
                'shussekino' => $enrolment['shussekino'],
                'publicflag' => $enrolment['publicflag'],
            ];

            if (isset($tracked[$key])) {
                $row = $tracked[$key];
                $seen[$row->id] = true;
                $changed = false;
                foreach ($values as $field => $value) {
                    if ((string) ($row->$field ?? '') !== (string) ($value ?? '')) {
                        $changed = true;
                    }
                }
                $enrolchanged = $this->enrolment_needs_activation($courseid, $userid);
                $this->plan->record('enrolment', ($changed || $enrolchanged) ? 'update' : 'unchanged');
                if (!$this->commit) {
                    continue;
                }
                $context = \context_course::instance($courseid);
                if ($enrolchanged) {
                    $this->ensure_enrolled($courseid, $userid, (int) $enrolment['line']);
                }
                if ((int) $row->roleid !== $roleid) {
                    role_unassign((int) $row->roleid, $userid, $context->id, 'tool_oneroster');
                }
                role_assign($roleid, $userid, $context->id, 'tool_oneroster');
                if ($changed) {
                    $DB->update_record('tool_oneroster_enrolment', (object) ($values + [
                        'id' => $row->id,
                        'lastimportid' => $this->importid,
                        'timemodified' => time(),
                    ]));
                } else {
                    $DB->set_field('tool_oneroster_enrolment', 'lastimportid', $this->importid, ['id' => $row->id]);
                }
                continue;
            }

            $this->plan->record('enrolment', 'add');
            if (!$this->commit) {
                continue;
            }
            $this->ensure_enrolled($courseid, $userid, (int) $enrolment['line']);
            role_assign($roleid, $userid, \context_course::instance($courseid)->id, 'tool_oneroster');
            $id = $DB->insert_record('tool_oneroster_enrolment', (object) ($values + [
                'courseid' => $courseid,
                'userid' => $userid,
                'role' => $enrolment['role'],
                'lastimportid' => $this->importid,
                'timemodified' => time(),
            ]));
            $seen[$id] = true;
            $tracked[$key] = (object) ['id' => $id, 'courseid' => $courseid, 'userid' => $userid];
        }

        // Bulk: tracked roles in these courses that the package no longer lists. A users.csv row
        // without a usable UUID could be anyone's, so then nothing is removed.
        if ($this->roster->incompleteusers) {
            $this->plan->add_notice('enrolmentremovalsskipped');
            return;
        }
        $protected = array_flip($protecteduserids);
        foreach ($tracked as $row) {
            if (isset($seen[$row->id]) || isset($protected[(int) $row->userid])) {
                continue;
            }
            $this->plan->record('enrolment', 'remove');
            if ($this->commit) {
                self::remove_tracked($row, false);
            }
        }
    }

    /**
     * Remove one tracked role; suspend (or delete) the manual enrolment when no tracked role is left.
     *
     * @param \stdClass $row tool_oneroster_enrolment row
     * @param bool $unenrol true deletes the enrolment instead of suspending it
     * @return void
     */
    public static function remove_tracked(\stdClass $row, bool $unenrol): void {
        global $DB;

        $context = \context_course::instance($row->courseid, IGNORE_MISSING);
        if ($context) {
            role_unassign((int) $row->roleid, (int) $row->userid, $context->id, 'tool_oneroster');
        }
        $DB->delete_records('tool_oneroster_enrolment', ['id' => $row->id]);
        if (!$context || $DB->record_exists('tool_oneroster_enrolment', ['courseid' => $row->courseid, 'userid' => $row->userid])) {
            return;
        }
        $manual = enrol_get_plugin('manual');
        $instance = $DB->get_record('enrol', ['courseid' => $row->courseid, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
        if (
            !$manual || !$instance
                || !$DB->record_exists('user_enrolments', ['enrolid' => $instance->id, 'userid' => $row->userid])
        ) {
            return;
        }
        if ($unenrol) {
            $manual->unenrol_user($instance, (int) $row->userid);
        } else {
            $manual->update_user_enrol($instance, (int) $row->userid, ENROL_USER_SUSPENDED);
        }
    }

    /**
     * Whether the user lacks an active manual enrolment in the course.
     *
     * @param int $courseid
     * @param int $userid
     * @return bool
     */
    private function enrolment_needs_activation(int $courseid, int $userid): bool {
        global $DB;

        $instance = $this->get_instance($courseid, false);
        if (!$instance) {
            return true;
        }
        $status = $DB->get_field('user_enrolments', 'status', ['enrolid' => $instance->id, 'userid' => $userid]);
        return $status === false || (int) $status !== ENROL_USER_ACTIVE;
    }

    /**
     * Enrol the user (or reactivate a suspended enrolment) through the manual plugin.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $line enrollments.csv row, for the report (issues never name the user)
     * @return void
     */
    private function ensure_enrolled(int $courseid, int $userid, int $line): void {
        global $DB;

        $instance = $this->get_instance($courseid, true);
        $status = $DB->get_field('user_enrolments', 'status', ['enrolid' => $instance->id, 'userid' => $userid]);
        if ($status === false) {
            try {
                $this->manual->enrol_user($instance, $userid, null, 0, 0, ENROL_USER_ACTIVE);
            } catch (\moodle_exception $e) {
                // The enrolment is saved before core sends the course welcome message; only a failed
                // message reaches here (e.g. a pupil without an email address). Anything else is rethrown.
                if (!$DB->record_exists('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid])) {
                    throw $e;
                }
                $this->result->warning('welcomenotsent', 'enrollments.csv', $line);
            }
        } else if ((int) $status !== ENROL_USER_ACTIVE) {
            $this->manual->update_user_enrol($instance, $userid, ENROL_USER_ACTIVE);
        }
    }

    /**
     * The course's manual enrolment instance, created when missing (commit only).
     *
     * @param int $courseid
     * @param bool $create
     * @return \stdClass|null
     */
    private function get_instance(int $courseid, bool $create): ?\stdClass {
        global $DB;

        if (!array_key_exists($courseid, $this->instances) || ($create && $this->instances[$courseid] === null)) {
            $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
            if (!$instance && $create) {
                $course = get_course($courseid);
                $id = $this->manual->add_instance($course);
                $instance = $DB->get_record('enrol', ['id' => $id], '*', MUST_EXIST);
            }
            $this->instances[$courseid] = $instance ?: null;
        }
        return $this->instances[$courseid];
    }

    /**
     * Configured Moodle role ids, with archetype fallbacks.
     *
     * @return array<string, int> keys student, teacher, nonprimaryteacher, aide
     */
    public static function role_ids(): array {
        global $DB;

        $settings = [
            'student' => ['studentrole', 'student'],
            'teacher' => ['teacherrole', 'editingteacher'],
            'nonprimaryteacher' => ['nonprimaryteacherrole', 'teacher'],
            'aide' => ['aiderole', 'teacher'],
        ];
        $ids = [];
        foreach ($settings as $key => [$setting, $archetype]) {
            $id = (int) self::config($setting, 0);
            if (!$id || !$DB->record_exists('role', ['id' => $id])) {
                $archetyperoles = get_archetype_roles($archetype);
                $id = $archetyperoles ? (int) reset($archetyperoles)->id : 0;
            }
            $ids[$key] = $id;
        }
        return $ids;
    }

    /**
     * Moodle role for a OneRoster enrolment role.
     *
     * @param string $role student | teacher | administrator | aide | proctor
     * @param bool $primary
     * @param array $roles result of role_ids() (array<string,int>)
     * @return int
     */
    public static function map_role(string $role, bool $primary, array $roles): int {
        return match ($role) {
            'student' => $roles['student'],
            'teacher' => $primary ? $roles['teacher'] : $roles['nonprimaryteacher'],
            default => $roles['aide'],
        };
    }
}
