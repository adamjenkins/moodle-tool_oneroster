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

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for tool_oneroster.
 *
 * All rows are site-level and live in the system context. demographics.csv is never read and
 * userProfiles.csv passwords are never stored, so neither appears here. An uploaded package is
 * staged in the 'package' file area (system context, itemid = import id) until it is committed
 * or the purge_departed task removes it (after a day); it is declared through core_files. A ZIP
 * cannot be split per user, so staged packages are removed only when everyone's data is deleted.
 * The nightly directory import deletes each package once it is committed; a package that fails
 * is kept in the import directory's failed/ folder for "failedpackagedays" days (default 7) and
 * then deleted by the purge_departed task. That folder is outside Moodle's data stores, so it is
 * declared as an external location.
 *
 * Issues stored in tool_oneroster_import.errors name the file, the row and a code, never a
 * person, and the summary column holds counts only.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the stored personal data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('tool_oneroster_user', [
            'userid' => 'privacy:metadata:tool_oneroster_user:userid',
            'uuid' => 'privacy:metadata:tool_oneroster_user:uuid',
            'status' => 'privacy:metadata:tool_oneroster_user:status',
            'schoolidentifier' => 'privacy:metadata:tool_oneroster_user:schoolidentifier',
            'timedeparted' => 'privacy:metadata:tool_oneroster_user:timedeparted',
            'lastimportid' => 'privacy:metadata:tool_oneroster_user:lastimportid',
            'timecreated' => 'privacy:metadata:tool_oneroster_user:timecreated',
            'timemodified' => 'privacy:metadata:tool_oneroster_user:timemodified',
        ], 'privacy:metadata:tool_oneroster_user');
        $collection->add_database_table('tool_oneroster_enrolment', [
            'userid' => 'privacy:metadata:tool_oneroster_enrolment:userid',
            'courseid' => 'privacy:metadata:tool_oneroster_enrolment:courseid',
            'role' => 'privacy:metadata:tool_oneroster_enrolment:role',
            'roleid' => 'privacy:metadata:tool_oneroster_enrolment:roleid',
            'isprimary' => 'privacy:metadata:tool_oneroster_enrolment:isprimary',
            'shussekino' => 'privacy:metadata:tool_oneroster_enrolment:shussekino',
            'publicflag' => 'privacy:metadata:tool_oneroster_enrolment:publicflag',
            'lastimportid' => 'privacy:metadata:tool_oneroster_enrolment:lastimportid',
            'timemodified' => 'privacy:metadata:tool_oneroster_enrolment:timemodified',
        ], 'privacy:metadata:tool_oneroster_enrolment');
        $collection->add_database_table('tool_oneroster_import', [
            'userid' => 'privacy:metadata:tool_oneroster_import:userid',
            'filename' => 'privacy:metadata:tool_oneroster_import:filename',
            'contenthash' => 'privacy:metadata:tool_oneroster_import:contenthash',
            'status' => 'privacy:metadata:tool_oneroster_import:status',
            'schoolyear' => 'privacy:metadata:tool_oneroster_import:schoolyear',
            'summary' => 'privacy:metadata:tool_oneroster_import:summary',
            'errors' => 'privacy:metadata:tool_oneroster_import:errors',
            'timecreated' => 'privacy:metadata:tool_oneroster_import:timecreated',
            'timecompleted' => 'privacy:metadata:tool_oneroster_import:timecompleted',
        ], 'privacy:metadata:tool_oneroster_import');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        $collection->add_external_location_link('importdirectory', [
            'package' => 'privacy:metadata:importdirectory:package',
        ], 'privacy:metadata:importdirectory');
        $collection->add_subsystem_link('core_user', [], 'privacy:metadata:core_user');
        $collection->add_subsystem_link('core_role', [], 'privacy:metadata:core_role');
        $collection->add_plugintype_link('ltisource', [], 'privacy:metadata:ltisource');
        return $collection;
    }

    /**
     * Contexts holding data about a user (the system context, when any row exists).
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;

        $contextlist = new contextlist();
        if (
            $DB->record_exists('tool_oneroster_user', ['userid' => $userid])
                || $DB->record_exists('tool_oneroster_enrolment', ['userid' => $userid])
                || $DB->record_exists('tool_oneroster_import', ['userid' => $userid])
        ) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     * @return void
     */
    public static function get_users_in_context(userlist $userlist) {
        if (!$userlist->get_context() instanceof \context_system) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {tool_oneroster_user}', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {tool_oneroster_enrolment}', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {tool_oneroster_import} WHERE userid > 0', []);
    }

    /**
     * Export a user's data.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_system) {
                continue;
            }
            $subcontext = [get_string('pluginname', 'tool_oneroster')];
            $data = (object) [];

            $link = $DB->get_record('tool_oneroster_user', ['userid' => $userid]);
            if ($link) {
                $data->link = (object) [
                    'uuid' => $link->uuid,
                    'status' => $link->status,
                    'schoolidentifier' => $link->schoolidentifier,
                    'timedeparted' => $link->timedeparted ? transform::datetime($link->timedeparted) : null,
                    'timecreated' => transform::datetime($link->timecreated),
                ];
            }
            $sql = "SELECT e.*, c.fullname
                      FROM {tool_oneroster_enrolment} e
                 LEFT JOIN {course} c ON c.id = e.courseid
                     WHERE e.userid = :userid
                  ORDER BY e.id";
            $enrolments = [];
            foreach ($DB->get_records_sql($sql, ['userid' => $userid]) as $row) {
                $enrolments[] = (object) [
                    'course' => $row->fullname !== null ? format_string($row->fullname, true) : (int) $row->courseid,
                    'role' => $row->role,
                    'isprimary' => transform::yesno($row->isprimary),
                    'shussekino' => $row->shussekino,
                    'publicflag' => $row->publicflag === null ? null : transform::yesno($row->publicflag),
                ];
            }
            if ($enrolments) {
                $data->enrolments = $enrolments;
            }
            $imports = [];
            foreach ($DB->get_records('tool_oneroster_import', ['userid' => $userid], 'id') as $row) {
                $imports[] = (object) [
                    'filename' => $row->filename,
                    'status' => $row->status,
                    'schoolyear' => $row->schoolyear,
                    'timecreated' => transform::datetime($row->timecreated),
                    'timecompleted' => $row->timecompleted ? transform::datetime($row->timecompleted) : null,
                ];
            }
            if ($imports) {
                $data->imports = $imports;
            }
            if ((array) $data) {
                writer::with_context($context)->export_data($subcontext, $data);
            }
        }
    }

    /**
     * Delete everyone's data in a context.
     *
     * @param \context $context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;

        if (!$context instanceof \context_system) {
            return;
        }
        $DB->delete_records('tool_oneroster_user');
        $DB->delete_records('tool_oneroster_enrolment');
        $DB->set_field('tool_oneroster_import', 'userid', 0);
        get_file_storage()->delete_area_files($context->id, 'tool_oneroster', 'package');
    }

    /**
     * Delete one user's data.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_system) {
                self::delete_users([(int) $contextlist->get_user()->id]);
            }
        }
    }

    /**
     * Delete several users' data in a context.
     *
     * @param approved_userlist $userlist
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        if ($userlist->get_context() instanceof \context_system) {
            self::delete_users($userlist->get_userids());
        }
    }

    /**
     * Delete rows for users; import history rows are kept but anonymised.
     *
     * @param int[] $userids
     * @return void
     */
    private static function delete_users(array $userids): void {
        global $DB;

        if (!$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->delete_records_select('tool_oneroster_user', "userid $insql", $params);
        $DB->delete_records_select('tool_oneroster_enrolment', "userid $insql", $params);
        $DB->set_field_select('tool_oneroster_import', 'userid', 0, "userid $insql", $params);
    }
}
