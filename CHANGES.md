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
