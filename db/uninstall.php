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

/**
 * Uninstall steps for tool_oneroster.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Keep pupils' and teachers' course access when the importer is removed.
 *
 * Core's uninstall does not touch role assignments owned by a component, so the course roles
 * this importer granted (component 'tool_oneroster') are handed over to manual management
 * instead of being left locked to a plugin that no longer exists. Users, courses, categories
 * and enrolments stay; only this plugin's own tables are dropped by core.
 *
 * @return bool
 */
function xmldb_tool_oneroster_uninstall() {
    global $DB;

    $DB->set_field('role_assignments', 'itemid', 0, ['component' => 'tool_oneroster']);
    $DB->set_field('role_assignments', 'component', '', ['component' => 'tool_oneroster']);
    accesslib_clear_all_caches(true);

    return true;
}
