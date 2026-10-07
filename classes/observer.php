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

/**
 * Event observers: keep the importer's tables consistent when core deletes things.
 *
 * The importer's course data is a site-level mapping (class key → course), not course
 * content, so it is not carried through course backup/restore: a restored copy is a new
 * course that the roster does not manage. A deleted course or user simply loses its rows.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * A user was deleted: drop the UUID link and tracked enrolments.
     *
     * @param \core\event\user_deleted $event
     * @return void
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        $DB->delete_records('tool_oneroster_user', ['userid' => $event->objectid]);
        $DB->delete_records('tool_oneroster_enrolment', ['userid' => $event->objectid]);
        $DB->set_field('tool_oneroster_import', 'userid', 0, ['userid' => $event->objectid]);
    }

    /**
     * A course was deleted: drop its class mapping and tracked enrolments.
     *
     * @param \core\event\course_deleted $event
     * @return void
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $DB->delete_records('tool_oneroster_class', ['courseid' => $event->objectid]);
        $DB->delete_records('tool_oneroster_enrolment', ['courseid' => $event->objectid]);
    }

    /**
     * A category was deleted: forget it as a school's category (the next import recreates it).
     *
     * @param \core\event\course_category_deleted $event
     * @return void
     */
    public static function course_category_deleted(\core\event\course_category_deleted $event): void {
        global $DB;
        $DB->set_field('tool_oneroster_org', 'categoryid', null, ['categoryid' => $event->objectid]);
    }
}
