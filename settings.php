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
 * Admin pages and settings for tool_oneroster.
 *
 * The import and history pages are registered outside the $hassiteconfig check so that holders
 * of tool/oneroster:import or :viewhistory who are not site admins can reach them.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('accounts', new admin_category('tool_oneroster', new lang_string('pluginname', 'tool_oneroster')));
$ADMIN->add('tool_oneroster', new admin_externalpage(
    'tool_oneroster_import',
    new lang_string('importroster', 'tool_oneroster'),
    new moodle_url('/admin/tool/oneroster/index.php'),
    'tool/oneroster:import'
));
$ADMIN->add('tool_oneroster', new admin_externalpage(
    'tool_oneroster_history',
    new lang_string('history', 'tool_oneroster'),
    new moodle_url('/admin/tool/oneroster/history.php'),
    'tool/oneroster:viewhistory'
));

if ($hassiteconfig) {
    $settings = new admin_settingpage('tool_oneroster_settings', new lang_string('settings', 'tool_oneroster'));

    if ($ADMIN->fulltree) {
        // Accounts.
        $settings->add(new admin_setting_heading(
            'tool_oneroster/accountsheading',
            new lang_string('accountsheading', 'tool_oneroster'),
            ''
        ));
        $auths = [];
        foreach (core_component::get_plugin_list('auth') as $auth => $unused) {
            $auths[$auth] = get_string('pluginname', 'auth_' . $auth);
        }
        $settings->add(new admin_setting_configselect(
            'tool_oneroster/authmethod',
            new lang_string('authmethod', 'tool_oneroster'),
            new lang_string('authmethod_desc', 'tool_oneroster'),
            'manual',
            $auths
        ));
        $settings->add(new admin_setting_configselect(
            'tool_oneroster/districtaccounttype',
            new lang_string('districtaccounttype', 'tool_oneroster'),
            new lang_string('districtaccounttype_desc', 'tool_oneroster'),
            'B',
            [
                'B' => new lang_string('accounttype_b', 'tool_oneroster'),
                'P' => new lang_string('accounttype_p', 'tool_oneroster'),
            ]
        ));

        // Courses.
        $settings->add(new admin_setting_heading(
            'tool_oneroster/coursesheading',
            new lang_string('coursesheading', 'tool_oneroster'),
            ''
        ));
        $settings->add(new \tool_oneroster\local\admin_setting_category(
            'tool_oneroster/parentcategory',
            new lang_string('parentcategory', 'tool_oneroster'),
            new lang_string('parentcategory_desc', 'tool_oneroster'),
            0
        ));
        $settings->add(new admin_setting_configtext(
            'tool_oneroster/coursenametemplate',
            new lang_string('coursenametemplate', 'tool_oneroster'),
            new lang_string('coursenametemplate_desc', 'tool_oneroster'),
            \tool_oneroster\local\course_mapper::DEFAULT_FULLNAME,
            PARAM_TEXT
        ));
        $settings->add(new admin_setting_configtext(
            'tool_oneroster/courseshortnametemplate',
            new lang_string('courseshortnametemplate', 'tool_oneroster'),
            new lang_string('courseshortnametemplate_desc', 'tool_oneroster'),
            \tool_oneroster\local\course_mapper::DEFAULT_SHORTNAME,
            PARAM_TEXT
        ));
        $settings->add(new admin_setting_configcheckbox(
            'tool_oneroster/trustsourcedid',
            new lang_string('trustsourcedid', 'tool_oneroster'),
            new lang_string('trustsourcedid_desc', 'tool_oneroster'),
            0
        ));

        // Roles.
        $settings->add(new admin_setting_heading(
            'tool_oneroster/rolesheading',
            new lang_string('rolesheading', 'tool_oneroster'),
            ''
        ));
        $courseroles = [];
        $allroles = role_fix_names(get_all_roles(), null, ROLENAME_ORIGINAL);
        foreach (get_roles_for_contextlevels(CONTEXT_COURSE) as $roleid) {
            if (isset($allroles[$roleid])) {
                $courseroles[$roleid] = $allroles[$roleid]->localname;
            }
        }
        $archetypedefault = function (string $archetype): int {
            $roles = get_archetype_roles($archetype);
            return $roles ? (int) reset($roles)->id : 0;
        };
        foreach (
            [
            'studentrole' => 'student',
            'teacherrole' => 'editingteacher',
            'nonprimaryteacherrole' => 'teacher',
            'aiderole' => 'teacher',
            ] as $name => $archetype
        ) {
            $settings->add(new admin_setting_configselect(
                'tool_oneroster/' . $name,
                new lang_string($name, 'tool_oneroster'),
                new lang_string($name . '_desc', 'tool_oneroster'),
                $archetypedefault($archetype),
                $courseroles
            ));
        }

        // Annual rollover.
        $settings->add(new admin_setting_heading(
            'tool_oneroster/rolloverheading',
            new lang_string('rolloverheading', 'tool_oneroster'),
            ''
        ));
        $departactions = [];
        foreach (\tool_oneroster\local\rollover::DEPARTACTIONS as $action) {
            $departactions[$action] = new lang_string('departaction_' . $action, 'tool_oneroster');
        }
        $settings->add(new admin_setting_configselect(
            'tool_oneroster/departaction',
            new lang_string('departaction', 'tool_oneroster'),
            new lang_string('departaction_desc', 'tool_oneroster'),
            'suspend',
            $departactions
        ));
        $settings->add(new admin_setting_configtext(
            'tool_oneroster/purgedepartedafterdays',
            new lang_string('purgedepartedafterdays', 'tool_oneroster'),
            new lang_string('purgedepartedafterdays_desc', 'tool_oneroster'),
            0,
            PARAM_INT
        ));
        $archiveactions = [];
        foreach (\tool_oneroster\local\rollover::ARCHIVEACTIONS as $action) {
            $archiveactions[$action] = new lang_string('archiveaction_' . $action, 'tool_oneroster');
        }
        $settings->add(new admin_setting_configselect(
            'tool_oneroster/archiveaction',
            new lang_string('archiveaction', 'tool_oneroster'),
            new lang_string('archiveaction_desc', 'tool_oneroster'),
            'none',
            $archiveactions
        ));
        $settings->add(new \tool_oneroster\local\admin_setting_category(
            'tool_oneroster/archivecategory',
            new lang_string('archivecategory', 'tool_oneroster'),
            new lang_string('archivecategory_desc', 'tool_oneroster'),
            0
        ));

        // Scheduled import.
        $settings->add(new admin_setting_heading(
            'tool_oneroster/scheduleheading',
            new lang_string('scheduleheading', 'tool_oneroster'),
            ''
        ));
        $importdir = new admin_setting_configtext(
            'tool_oneroster/importdir',
            new lang_string('importdir', 'tool_oneroster'),
            new lang_string('importdir_desc', 'tool_oneroster'),
            '',
            PARAM_PATH
        );
        $importdir->set_updatedcallback('tool_oneroster\task\import_from_directory::importdir_updated');
        $settings->add($importdir);
        $settings->add(new admin_setting_configtext(
            'tool_oneroster/failedpackagedays',
            new lang_string('failedpackagedays', 'tool_oneroster'),
            new lang_string('failedpackagedays_desc', 'tool_oneroster'),
            \tool_oneroster\task\import_from_directory::DEFAULT_KEEPDAYS,
            PARAM_INT
        ));
    }

    $ADMIN->add('tool_oneroster', $settings);
}
