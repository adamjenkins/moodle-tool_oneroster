# Changes

## 0.1.0 (unreleased, alpha)

- First version, for Moodle 5.3.
- OneRoster 1.2 CSV (Japan Profile) package import with a dry-run check before committing:
  upload page, CLI and scheduled directory import.
- Validation of the manifest (1.2_JP and 1.2), required files, column names, UUIDs, grade
  codes, kana readings, school-code check digits and file names.
- Schools become course categories, classes become courses, users are matched on
  userMasterIdentifier, enrolments use manual enrolment with mapped roles.
- Annual rollover: departures (suspend, unenrol or none), archiving of previous-year courses,
  purge of departed users after a retention period.
- Soft integration with ltisource_eportal (UUID, profile values, school codes).
- Privacy provider.
- Security: a roster package can no longer change, suspend or unenrol a site administrator's
  account (a matching row is skipped with an error; departures skip admins).
- Packages: the files read from a package may add up to at most 300 MB uncompressed (new fatal
  issue "packagetoolarge"); demographics.csv and other files outside the rostering profile are
  no longer loaded into memory.
- Privacy: the provider declares the file area where an uploaded package waits for
  confirmation (removed after a day, or when everyone's data is deleted in the system context).
- Directory import: a committed package is deleted instead of being kept in processed/; a failed
  package is kept in failed/ for "Keep failed packages for (days)" (new setting, default 7) and
  then deleted by the purge task, which also clears old copies left in processed/. A package
  already imported is deleted without being imported again.
- Directory import: .ZIP names in any letter case are picked up; files changed in the last
  5 minutes are left for the next run; an import directory inside Moodle's code or data
  directory is refused; new folders use the site's directory permissions.
- Purge: departed users are deleted only while their account is still suspended and no import
  has changed it since the departure, so an account an administrator reactivated is kept
  (departures with "Remove them from the roster's courses" are never deleted).
- An import can be committed only once: a double submit or a second administrator gets an
  error instead of running it again (new status "Being imported" while it runs).
- A user the roster disables (enabledUser = false) is logged out as well as suspended.
- Over-long values: a username, email address (over 100 characters) or sourcedId (over 255) is
  a row error; names too long for Moodle are shortened with a warning. Previously such a row
  made the whole import fail.
- The "welcome message not sent" warning names the enrollments.csv row, not the user id.
- The import history is a sortable table (time, file, status, academic year, run by, users
  added, updated and departed, errors, warnings).
- Privacy: every stored column is declared, and failed packages of the directory import are
  declared as an external location.
