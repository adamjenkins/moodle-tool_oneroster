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
 * English strings for tool_oneroster.
 *
 * @package    tool_oneroster
 * @category   string
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['accountsheading'] = 'Accounts';
$string['accounttype_b'] = 'B: municipality (board of education)';
$string['accounttype_p'] = 'P: prefecture';
$string['action_add'] = 'Add';
$string['action_archive'] = 'Archived';
$string['action_depart'] = 'Departed';
$string['action_error'] = 'Errors';
$string['action_reactivate'] = 'Returning';
$string['action_remove'] = 'Removed';
$string['action_unchanged'] = 'Unchanged';
$string['action_update'] = 'Update';
$string['aiderole'] = 'Role for administrators, aides and proctors';
$string['aiderole_desc'] = 'Course role given for enrolments with the OneRoster role administrator, aide or proctor.';
$string['archiveaction'] = 'Previous-year courses';
$string['archiveaction_desc'] = 'What happens to courses of the same school from earlier academic years when a roster for a new year is imported.';
$string['archiveaction_hide'] = 'Hide them';
$string['archiveaction_move'] = 'Move them to the archive category';
$string['archiveaction_none'] = 'Leave them as they are';
$string['archivecategory'] = 'Archive category';
$string['archivecategory_desc'] = 'Category that previous-year courses are moved to when "Move them to the archive category" is chosen.';
$string['authmethod'] = 'Authentication for new accounts';
$string['authmethod_desc'] = 'Authentication method given to accounts the importer creates. Passwords are never imported, so choose the single sign-on method pupils and teachers use (for example OAuth 2).';
$string['backtohistory'] = 'Back to the import history';
$string['checkpackage'] = 'Check the package';
$string['clichecked'] = 'Package checked (import {$a}); nothing was changed';
$string['cliimported'] = 'Package imported (import {$a})';
$string['commitimport'] = 'Import now';
$string['coursenametemplate'] = 'Course full name';
$string['coursenametemplate_desc'] = 'Template for the full name of each course created from a class. Placeholders: {schoolyear}, {title} (class title), {coursetitle}, {classcode}, {classtype}, {schoolcode}, {schoolname}, {subjects}, {grades}. Example result: 2026年度 6年1組.';
$string['coursesheading'] = 'Courses';
$string['courseshortnametemplate'] = 'Course short name';
$string['courseshortnametemplate_desc'] = 'Template for the short name, which must be unique on the site; -2, -3 … is added when needed. When a class has no class code, a short code derived from the class is used.';
$string['departaction'] = 'Users missing from the roster';
$string['departaction_desc'] = 'What happens to users this importer manages who are no longer in a bulk roster for their school (for example graduates and pupils who moved away). Departed users can be deleted later with the retention setting below.';
$string['departaction_help'] = 'Users this importer created or linked earlier who are not in this roster. Suspending keeps their account and work but stops log-in; removing from courses takes them out of the roster\'s courses; leaving them changes nothing. A user who appears in a later roster is restored.';
$string['departaction_none'] = 'Leave them as they are';
$string['departaction_suspend'] = 'Suspend the account';
$string['departaction_unenrol'] = 'Remove them from the roster\'s courses';
$string['departuresleftalone'] = 'Some users this importer manages are missing from this roster; they were left as they are.';
$string['departuresskipped'] = 'No users were treated as departed, because some rows in users.csv have no usable userMasterIdentifier.';
$string['districtaccounttype'] = 'Account type for board of education staff';
$string['districtaccounttype_desc'] = 'Account type recorded for users whose only organisation in the roster is a board of education (district). It decides the deployment_id prefix sent to MEXCBT.';
$string['dryrunnotice'] = 'This was a check only: nothing has been changed yet. Review the counts and the issues, then select Import now.';
$string['enrolmentremovalsskipped'] = 'No course enrolments were removed, because some rows in users.csv have no usable userMasterIdentifier.';
$string['entity_category'] = 'Categories (schools)';
$string['entity_course'] = 'Courses (classes)';
$string['entity_enrolment'] = 'Enrolments';
$string['entity_user'] = 'Users';
$string['error:notconfirmable'] = 'This import cannot be confirmed: it has already been run, or the package was rejected.';
$string['error:packagegone'] = 'The uploaded package is no longer available. Upload it again.';
$string['event_importcompleted'] = 'Roster import completed';
$string['event_importfailed'] = 'Roster import failed';
$string['event_importstarted'] = 'Roster import started';
$string['failedpackagedays'] = 'Keep failed packages for (days)';
$string['failedpackagedays_desc'] = 'A package from the import directory that cannot be imported is moved to failed/ so you can read its report and fix it. It holds pupils\' personal data, so the purge task deletes it this many days later. 0 deletes it at the next run of the task.';
$string['file'] = 'File';
$string['history'] = 'Import history';
$string['history_errorcount'] = 'Errors';
$string['history_useradd'] = 'Users added';
$string['history_userdepart'] = 'Users departed';
$string['history_userupdate'] = 'Users updated';
$string['history_warningcount'] = 'Warnings';
$string['importcommitted'] = 'The roster was imported.';
$string['importdir'] = 'Import directory';
$string['importdir_desc'] = 'Server directory where the school administration system (or an SFTP transfer) places RO_YYYYMMDD_<code>.zip files. A scheduled task imports them every night, in file-name order. A package that is imported is deleted, because it holds pupils\' personal data. A package that fails is moved to failed/ and deleted after the number of days set below. Files changed in the last 5 minutes are left for the next run. The directory must be outside Moodle\'s code and data directories; you can lock this setting in config.php with $CFG->forced_plugin_settings. Leave empty to turn the scheduled import off.';
$string['importedby'] = 'Run by';
$string['importfailed'] = 'The roster import failed. Nothing was changed.';
$string['importreport'] = 'Roster import report';
$string['importroster'] = 'Import roster (OneRoster)';
$string['issue_archivecategorymissing'] = 'Previous-year courses were not moved: the archive category does not exist.';
$string['issue_authnotenabled'] = 'The authentication method "{$a}" set for new accounts is not enabled. New users cannot log in until it is enabled.';
$string['issue_boardcodeformat'] = 'The board of education code {$a} is not 6 digits.';
$string['issue_boolinvalid'] = 'The value in {$a} is not true or false; it was ignored.';
$string['issue_bulkstatusset'] = 'The status and dateLastModified columns must be empty in a bulk file; their values were ignored.';
$string['issue_categoryadopted'] = 'An existing category with the ID number {$a} is used for this school.';
$string['issue_classcodetoolong'] = 'The class code is longer than 20 characters and was shortened.';
$string['issue_classduplicate'] = 'This class matches an earlier class in the file (same year, school, class type, class code and subject codes); it was skipped.';
$string['issue_classtypeinvalid'] = 'The classType "{$a}" is not homeroom or scheduled; the class was skipped.';
$string['issue_columncase'] = 'The column {$a} is written with different capital letters. Column names are case-sensitive.';
$string['issue_columncount'] = 'This row has a different number of fields from the header row; it was skipped.';
$string['issue_columnorder'] = 'The columns are not in the order of the OneRoster CSV binding. They were read by name.';
$string['issue_dateinvalid'] = 'The date in {$a} is not in YYYY-MM-DD form.';
$string['issue_deltanotsupported'] = 'The manifest declares {$a} as delta. Only bulk packages are accepted (相互運用標準モデル requires bulk).';
$string['issue_demographicsignored'] = 'demographics.csv is never imported (privacy).';
$string['issue_districtidentifiermissing'] = 'This board of education has no identifier; it was skipped.';
$string['issue_duplicateheader'] = 'The header row repeats a column name.';
$string['issue_emailinvalid'] = 'The email address is not valid and was not imported.';
$string['issue_emailtoolong'] = 'The email address is longer than {$a} characters; the row was skipped.';
$string['issue_emptyfile'] = 'The file is empty.';
$string['issue_enrolmentduplicate'] = 'This enrolment repeats an earlier row; it was skipped.';
$string['issue_exception'] = 'The import stopped because of an unexpected error ({$a}). Nothing was changed.';
$string['issue_fileignored'] = '{$a} is not part of the rostering profile and was ignored.';
$string['issue_filenotinmanifest'] = '{$a} is in the package but the manifest says absent; it was ignored.';
$string['issue_filetoolarge'] = 'The file is too large.';
$string['issue_grademissing'] = 'This student has no grade code.';
$string['issue_gradeunknown'] = 'The grade code {$a} is not in the 学年コード list (P1–P6, J1–J3, H1–H3, E1–E3); it was not recorded.';
$string['issue_homeroomnoteacher'] = 'This homeroom class has no teacher enrolment. Every homeroom class should have one.';
$string['issue_identifierduplicate'] = 'The identifier {$a} is used by an earlier organisation; this one was skipped.';
$string['issue_identifiertoolong'] = 'The identifier {$a} is longer than 13 characters; the organisation was skipped.';
$string['issue_kanamissing'] = 'The kana reading {$a} is empty.';
$string['issue_kananormalised'] = 'The kana reading in {$a} was converted to full-width katakana.';
$string['issue_kananotkatakana'] = 'The kana reading in {$a} contains characters other than katakana.';
$string['issue_manifestheader'] = 'manifest.csv must have the columns propertyName and value.';
$string['issue_manifestversion'] = 'manifest.version is "{$a}"; 1.0 was expected.';
$string['issue_missingcolumn'] = 'The required column {$a} is missing.';
$string['issue_missingfile'] = 'The required file {$a} is missing.';
$string['issue_missingvalue'] = 'The required value {$a} is empty.';
$string['issue_nametruncated'] = 'The value in {$a} was too long for Moodle and was shortened.';
$string['issue_nomanifest'] = 'The package has no manifest.csv at the top level of the ZIP.';
$string['issue_nomanualenrol'] = 'The manual enrolments plugin is not available, so no enrolments were made.';
$string['issue_norole'] = 'This user has no row in roles.csv.';
$string['issue_noschoolyear'] = 'academicSessions.csv has no schoolYear session, so the academic year is unknown.';
$string['issue_notatroot'] = '{$a} is inside a folder in the ZIP and was ignored. CSV files must be at the top level.';
$string['issue_notutf8'] = 'The file is not UTF-8 encoded. Save it as UTF-8 (not Shift_JIS).';
$string['issue_notzip'] = 'The file is not a ZIP archive.';
$string['issue_onerosterversion'] = 'oneroster.version is "{$a}". Accepted values are 1.2_JP and 1.2.';
$string['issue_orgtypeignored'] = 'The organisation type "{$a}" is not school or district; the row was ignored.';
$string['issue_packagetoolarge'] = 'The roster files in the package add up to more than {$a} MB uncompressed.';
$string['issue_parentcategorymissing'] = 'The configured parent category does not exist; school categories are created at the top level.';
$string['issue_passwordignored'] = 'Passwords in this file are never stored.';
$string['issue_preferrednamemissing'] = 'The display name (preferredFamilyName / preferredGivenName) is empty.';
$string['issue_profilerejected'] = 'ltisource_eportal rejected this user\'s learning e-portal profile values.';
$string['issue_requiredbulk'] = 'The manifest must declare file.{$a} as bulk.';
$string['issue_roleforbidden'] = 'The role "{$a}" must not be exported (use guardian); the row was ignored.';
$string['issue_roletypeinvalid'] = 'The roleType "{$a}" is not primary or secondary; it was read as secondary.';
$string['issue_roleunknown'] = 'The role "{$a}" is not recognised; the row was ignored.';
$string['issue_schoolcodecheckdigit'] = 'The check digit of the school code {$a} is wrong. Check the code; it was imported as written.';
$string['issue_schoolcodeformat'] = 'The school code {$a} is not in the 13-character form of the MEXT school code.';
$string['issue_schoolidentifiermissing'] = 'This school has no identifier (school code); it was skipped.';
$string['issue_schoolyearinvalid'] = 'The schoolYear "{$a}" is not a four-digit year; the row was skipped.';
$string['issue_sessiontitle'] = 'The title of a school-year session should be the year followed by 年度, for example 2026年度.';
$string['issue_sessiontypeignored'] = 'The session type "{$a}" is not schoolYear; it is not used for the academic year.';
$string['issue_shussekinoinvalid'] = 'The attendance number (ShussekiNo) is not 1 to 4 digits and was not recorded.';
$string['issue_siteadminskipped'] = 'This UUID belongs to a site administrator. An import never changes an administrator\'s account; the row was skipped.';
$string['issue_sourcedidduplicate'] = 'This sourcedId repeats an earlier row; the row was skipped.';
$string['issue_sourcedidtoolong'] = 'The sourcedId is longer than {$a} characters; the row was skipped.';
$string['issue_unknownparent'] = 'The parent organisation is not in orgs.csv.';
$string['issue_unknownref'] = '{$a} refers to a record that is not in the package.';
$string['issue_unreadable'] = 'The file could not be read from the ZIP.';
$string['issue_userdeleted'] = 'This user\'s account was deleted on this site; the row was skipped.';
$string['issue_usernameinvalid'] = 'The username contains characters Moodle does not allow; the row was skipped.';
$string['issue_usernamenotchanged'] = 'The new username is used by another account, so the username was not changed.';
$string['issue_usernametaken'] = 'The username is used by an account this importer does not manage. Link or rename that account first; the row was skipped.';
$string['issue_usernametoolong'] = 'The username is longer than {$a} characters; the row was skipped.';
$string['issue_uuidconflict'] = 'The user identifier (UUID) differs from the one stored for this account. An import never overwrites a UUID; the row was skipped. A site administrator can replace it with the identity layer\'s tool.';
$string['issue_uuidduplicate'] = 'The same userMasterIdentifier appears on more than one row; these rows were skipped.';
$string['issue_uuidinvalid'] = 'userMasterIdentifier is not a UUID; the row was skipped.';
$string['issue_uuidmismatch'] = 'This UUID is linked to different accounts by the importer and by the identity layer; the row was skipped.';
$string['issue_uuidmissing'] = 'userMasterIdentifier is empty; the row was skipped.';
$string['issue_uuidnotv4'] = 'userMasterIdentifier is a UUID but not version 4.';
$string['issue_version12'] = 'The manifest says oneroster.version 1.2 (the published Japan Profile); 相互運用標準モデル Ver. 6.00 expects 1.2_JP. The package was read anyway.';
$string['issue_welcomenotsent'] = 'This user was enrolled, but the course welcome message could not be sent (no email address?). Turn off the welcome message in the course\'s manual enrolments.';
$string['issue_zipname'] = 'The file name "{$a}" does not follow RO_YYYYMMDD_<code>.zip.';
$string['issuecounts'] = '{$a->errors} errors, {$a->warnings} warnings, {$a->notices} notices';
$string['issuecountsvalue'] = '{$a->errors} errors, {$a->warnings} warnings';
$string['issues'] = 'Issues';
$string['issuestruncated'] = 'Showing the first {$a->shown} of {$a->total} issues.';
$string['message'] = 'Message';
$string['nohistory'] = 'No roster has been checked or imported yet.';
$string['noidentitylayer'] = 'ltisource_eportal is not installed: UUIDs are kept for matching only and are not sent to tools';
$string['noissues'] = 'No issues.';
$string['nonprimaryteacherrole'] = 'Role for other teachers';
$string['nonprimaryteacherrole_desc'] = 'Course role for teachers enrolled with primary = false (not the homeroom or main subject teacher).';
$string['oneroster:import'] = 'Import OneRoster rosters';
$string['oneroster:viewhistory'] = 'View the OneRoster import history';
$string['package'] = 'Roster package (ZIP)';
$string['package_help'] = 'The OneRoster 1.2 CSV (Japan Profile) ZIP exported by the school administration system, normally named RO_YYYYMMDD_<school code or board of education code>.zip, with manifest.csv and the CSV files at the top level.';
$string['packagerejected'] = 'The package cannot be imported. Correct the errors below and upload it again.';
$string['parentcategory'] = 'Parent category for schools';
$string['parentcategory_desc'] = 'One course category is created for each school (named after the school, ID number = school code) inside this category.';
$string['pluginname'] = 'OneRoster roster import';
$string['privacy:metadata:core_files'] = 'An uploaded roster package (ZIP), which holds the names, email addresses and user identifiers of the people in the roster, is kept in the file area until the import is confirmed. A package that is not confirmed is removed by the scheduled task after one day.';
$string['privacy:metadata:core_role'] = 'The importer assigns course roles to imported users.';
$string['privacy:metadata:core_user'] = 'The importer creates and updates user accounts (names, kana readings, username, email) from the roster.';
$string['privacy:metadata:importdirectory'] = 'Roster packages (ZIP) that the scheduled import could not import are kept on the server, in the failed/ folder of the import directory, so an administrator can fix them. They hold the names, email addresses and user identifiers of the people in the roster and are deleted after the configured number of days (7 by default). Packages that are imported are deleted at once.';
$string['privacy:metadata:importdirectory:package'] = 'The roster package as exported by the school administration system.';
$string['privacy:metadata:ltisource'] = 'When ltisource_eportal is installed, the importer passes it the user identifier (UUID) and learning e-portal profile values (school code, grade code, main class, attendance number, display name).';
$string['privacy:metadata:tool_oneroster_enrolment'] = 'Course enrolments made from the roster.';
$string['privacy:metadata:tool_oneroster_enrolment:courseid'] = 'The course.';
$string['privacy:metadata:tool_oneroster_enrolment:isprimary'] = 'Whether the teacher is the homeroom or main subject teacher.';
$string['privacy:metadata:tool_oneroster_enrolment:lastimportid'] = 'The import that last confirmed the enrolment.';
$string['privacy:metadata:tool_oneroster_enrolment:publicflag'] = 'The PublicFlg value from the roster.';
$string['privacy:metadata:tool_oneroster_enrolment:role'] = 'The role in the roster.';
$string['privacy:metadata:tool_oneroster_enrolment:roleid'] = 'The course role assigned.';
$string['privacy:metadata:tool_oneroster_enrolment:shussekino'] = 'The attendance number.';
$string['privacy:metadata:tool_oneroster_enrolment:timemodified'] = 'When the record last changed.';
$string['privacy:metadata:tool_oneroster_enrolment:userid'] = 'The enrolled user.';
$string['privacy:metadata:tool_oneroster_import'] = 'History of roster imports.';
$string['privacy:metadata:tool_oneroster_import:contenthash'] = 'A checksum of the roster file, used to avoid importing it twice.';
$string['privacy:metadata:tool_oneroster_import:errors'] = 'The issues found, as a file name, row number and issue code (never a person\'s name or identifier).';
$string['privacy:metadata:tool_oneroster_import:filename'] = 'The name of the roster file.';
$string['privacy:metadata:tool_oneroster_import:schoolyear'] = 'The academic year of the roster.';
$string['privacy:metadata:tool_oneroster_import:status'] = 'Whether the import was checked, imported or failed.';
$string['privacy:metadata:tool_oneroster_import:summary'] = 'The numbers of records added, updated and removed.';
$string['privacy:metadata:tool_oneroster_import:timecompleted'] = 'When the import finished.';
$string['privacy:metadata:tool_oneroster_import:timecreated'] = 'When the import was run.';
$string['privacy:metadata:tool_oneroster_import:userid'] = 'The user who ran the import.';
$string['privacy:metadata:tool_oneroster_user'] = 'Users managed by the importer and their user identifier.';
$string['privacy:metadata:tool_oneroster_user:lastimportid'] = 'The import that last included the user.';
$string['privacy:metadata:tool_oneroster_user:schoolidentifier'] = 'The school code or board of education code of the user\'s organisation.';
$string['privacy:metadata:tool_oneroster_user:status'] = 'Whether the user is active or has departed.';
$string['privacy:metadata:tool_oneroster_user:timecreated'] = 'When the user was first imported.';
$string['privacy:metadata:tool_oneroster_user:timedeparted'] = 'When the user was treated as departed.';
$string['privacy:metadata:tool_oneroster_user:timemodified'] = 'When the record last changed.';
$string['privacy:metadata:tool_oneroster_user:userid'] = 'The user.';
$string['privacy:metadata:tool_oneroster_user:uuid'] = 'The user identifier (UUID, userMasterIdentifier) from the roster.';
$string['purgedepartedafterdays'] = 'Delete departed users after (days)';
$string['purgedepartedafterdays_desc'] = 'Users treated as departed are deleted, with their personal data, this many days later. 0 means never. Only accounts that are still suspended, and that no import has changed since they departed, are deleted: an account an administrator reactivated is kept. With "Remove them from the roster\'s courses" departed accounts stay active, so they are never deleted.';
$string['reviewimport'] = 'Review the roster import';
$string['rolesheading'] = 'Roles';
$string['rolloverheading'] = 'Annual rollover';
$string['row'] = 'Row';
$string['scheduleheading'] = 'Scheduled import';
$string['schoolyear'] = 'Academic year';
$string['settings'] = 'Settings';
$string['severity'] = 'Severity';
$string['severity_error'] = 'Error';
$string['severity_notice'] = 'Notice';
$string['severity_warning'] = 'Warning';
$string['status'] = 'Status';
$string['status_committed'] = 'Imported';
$string['status_committing'] = 'Being imported';
$string['status_failed'] = 'Failed';
$string['status_validated'] = 'Checked (not imported yet)';
$string['studentrole'] = 'Role for students';
$string['studentrole_desc'] = 'Course role for enrolments with the OneRoster role student.';
$string['summarycaption'] = 'What the import changes';
$string['task_importfromdirectory'] = 'Import roster files from the import directory';
$string['task_purgedeparted'] = 'Delete departed users after the retention period';
$string['teacherrole'] = 'Role for homeroom and main subject teachers';
$string['teacherrole_desc'] = 'Course role for teachers enrolled with primary = true (the homeroom teacher or main subject teacher).';
$string['timecreated'] = 'Time';
$string['trustsourcedid'] = 'Recognise classes by sourcedId';
$string['trustsourcedid_desc'] = 'Turn this on only if your school administration system keeps the same sourcedId for a class across exports. Otherwise classes are recognised by year, school, class type, class code (or title) and subject codes, because the Japan Profile does not require sourcedIds to persist. Users are always recognised by their user identifier (UUID).';
$string['uploadintro'] = 'Upload the OneRoster ZIP (RO_YYYYMMDD_<code>.zip) exported by the school administration system. The file is checked first: nothing changes until you confirm the import.';
$string['view'] = 'View';
