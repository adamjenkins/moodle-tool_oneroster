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
 * Maps OneRoster classes to Moodle courses (one course per class).
 *
 * A class is recognised across imports by its class key, never by its sourcedId, because
 * sourcedIds need not persist (OneRoster Japan Profile v1.2.1: 「sourcedIDの永続性は任意とする」): sha1 of
 * schoolyear|school identifier|classType|(classCode or title)|subjectCodes. With the
 * "trustsourcedid" setting the sourcedId is used instead, for 校務支援システム that keep them.
 *
 * Course names come from templates; the default full name is "{schoolyear}年度 {title}",
 * e.g. 「2026年度 6年1組」 (course titles: V6 p.94). Teachers may rename a course: the importer
 * renames it again only when the class title in the roster changes.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_mapper extends mapper {
    /** @var string default full name template */
    public const DEFAULT_FULLNAME = '{schoolyear}年度 {title}';
    /** @var string default short name template */
    public const DEFAULT_SHORTNAME = '{schoolcode}-{schoolyear}-{classcode}';

    /** @var array<string, bool> short names planned in this run */
    private array $plannedshortnames = [];

    /**
     * Apply classes.
     *
     * @param array $orgmap result of org_mapper::apply()
     * @return array<string, int> class sourcedId => course id (0 = would be created)
     */
    public function apply(array $orgmap): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');

        $trustsourcedid = (bool) self::config('trustsourcedid', 0);
        $map = [];
        $keys = [];
        foreach ($this->roster->classes as $sourcedid => $class) {
            $school = $orgmap[$class['school']];
            $classkey = self::class_key($class, $school['identifier'], $trustsourcedid ? $sourcedid : null);
            if (isset($keys[$classkey])) {
                $this->result->error('classduplicate', 'classes.csv', $class['line']);
                $this->plan->record('course', 'error');
                continue;
            }
            $keys[$classkey] = true;

            $vars = $this->template_vars($class, $school);
            $record = $DB->get_record('tool_oneroster_class', ['classkey' => $classkey]);
            if ($record && !$DB->record_exists('course', ['id' => $record->courseid])) {
                if ($this->commit) {
                    $DB->delete_records('tool_oneroster_class', ['id' => $record->id]);
                }
                $record = false;
            }

            if ($record) {
                $map[$sourcedid] = (int) $record->courseid;
                $this->update_existing($record, $class, $vars, $sourcedid);
                continue;
            }

            $this->plan->record('course', 'add');
            if (!$this->commit) {
                $map[$sourcedid] = 0;
                $this->unique_shortname($this->fill(
                    self::config('courseshortnametemplate', self::DEFAULT_SHORTNAME),
                    $vars,
                    $classkey
                ));
                continue;
            }
            $courseid = $this->create_course($class, $school, $vars, $classkey);
            $DB->insert_record('tool_oneroster_class', (object) [
                'classkey' => $classkey,
                'courseid' => $courseid,
                'schoolyear' => $class['schoolyear'],
                'schoolidentifier' => $school['identifier'],
                'classtype' => $class['classtype'],
                'classcode' => $class['classcode'] === '' ? null : $class['classcode'],
                'title' => $class['title'],
                'subjects' => $class['subjects'] ? json_encode($class['subjects'], JSON_UNESCAPED_UNICODE) : null,
                'subjectcodes' => $class['subjectcodes'] ? json_encode($class['subjectcodes'], JSON_UNESCAPED_UNICODE) : null,
                'lastsourcedid' => $sourcedid,
                'lastimportid' => $this->importid,
                'timemodified' => time(),
            ]);
            $map[$sourcedid] = $courseid;
        }
        return $map;
    }

    /**
     * Update a known class: rename the course when the roster title changed, refresh the row.
     *
     * @param \stdClass $record tool_oneroster_class row
     * @param array $class roster class
     * @param array $vars template variables
     * @param string $sourcedid the class sourcedId in this package
     * @return void
     */
    private function update_existing(\stdClass $record, array $class, array $vars, string $sourcedid): void {
        global $DB;

        $values = [
            'classtype' => $class['classtype'],
            'classcode' => $class['classcode'] === '' ? null : $class['classcode'],
            'title' => $class['title'],
            'subjects' => $class['subjects'] ? json_encode($class['subjects'], JSON_UNESCAPED_UNICODE) : null,
            'subjectcodes' => $class['subjectcodes'] ? json_encode($class['subjectcodes'], JSON_UNESCAPED_UNICODE) : null,
        ];
        $changed = false;
        foreach ($values as $field => $value) {
            if ((string) ($record->$field ?? '') !== (string) ($value ?? '')) {
                $changed = true;
            }
        }
        $this->plan->record('course', $changed ? 'update' : 'unchanged');
        if (!$this->commit) {
            return;
        }
        if ($changed) {
            if ($record->title !== $class['title']) {
                $fullname = $this->fill(self::config('coursenametemplate', self::DEFAULT_FULLNAME), $vars, $record->classkey);
                update_course((object) ['id' => $record->courseid, 'fullname' => \core_text::substr($fullname, 0, 254)]);
            }
            $DB->update_record('tool_oneroster_class', (object) ($values + [
                'id' => $record->id,
                'lastsourcedid' => $sourcedid,
                'lastimportid' => $this->importid,
                'timemodified' => time(),
            ]));
            return;
        }
        // Bookkeeping only: the sourcedId of this package and the import that saw the class.
        $DB->update_record('tool_oneroster_class', (object) [
            'id' => $record->id,
            'lastsourcedid' => $sourcedid,
            'lastimportid' => $this->importid,
        ]);
    }

    /**
     * Create the Moodle course for a class.
     *
     * @param array $class roster class
     * @param array $school org map entry
     * @param array $vars template variables
     * @param string $classkey
     * @return int course id
     */
    private function create_course(array $class, array $school, array $vars, string $classkey): int {
        $courseconfig = get_config('moodlecourse');
        $fullname = $this->fill(self::config('coursenametemplate', self::DEFAULT_FULLNAME), $vars, $classkey);
        $shortname = $this->unique_shortname(
            $this->fill(self::config('courseshortnametemplate', self::DEFAULT_SHORTNAME), $vars, $classkey)
        );

        $data = (object) [
            'category' => $school['categoryid'],
            'fullname' => \core_text::substr($fullname, 0, 254),
            'shortname' => $shortname,
            'summary' => '',
            'summaryformat' => FORMAT_HTML,
            'format' => $courseconfig->format ?? 'topics',
            'numsections' => $courseconfig->numsections ?? 4,
            'visible' => $courseconfig->visible ?? 1,
        ];
        $session = $class['session'] !== null ? $this->roster->sessions[$class['session']] : null;
        if ($session && $session['startdate'] !== '') {
            $data->startdate = self::date_to_timestamp($session['startdate'], false);
            if ($session['enddate'] !== '') {
                $enddate = self::date_to_timestamp($session['enddate'], true);
                if ($enddate > $data->startdate) {
                    $data->enddate = $enddate;
                }
            }
        }
        global $DB;

        $course = create_course($data);
        // Rostered pupils usually have no email address, and a welcome message that cannot be sent
        // throws in core (message manager), so courses this importer creates never send one.
        $DB->set_field('enrol', 'customint1', ENROL_DO_NOT_SEND_EMAIL, ['courseid' => $course->id, 'enrol' => 'manual']);
        return (int) $course->id;
    }

    /**
     * Class key: identity of a class across imports (sourcedIds need not persist).
     *
     * @param array $class roster class
     * @param string $schoolidentifier
     * @param string|null $sourcedid set when the sourcedId is trusted to persist
     * @return string sha1
     */
    public static function class_key(array $class, string $schoolidentifier, ?string $sourcedid = null): string {
        if ($sourcedid !== null) {
            return sha1('sourcedid|' . $schoolidentifier . '|' . $sourcedid);
        }
        return sha1(implode('|', [
            $class['schoolyear'],
            $schoolidentifier,
            $class['classtype'],
            $class['classcode'] !== '' ? $class['classcode'] : $class['title'],
            implode(',', $class['subjectcodes']),
        ]));
    }

    /**
     * Variables available to the name templates.
     *
     * @param array $class roster class
     * @param array $school org map entry
     * @return array<string, string>
     */
    private function template_vars(array $class, array $school): array {
        return [
            'schoolyear' => $class['schoolyear'],
            'title' => $class['title'],
            'classcode' => $class['classcode'],
            'classtype' => $class['classtype'],
            'coursetitle' => $this->roster->courses[$class['course']]['title'] ?? '',
            'schoolcode' => $school['identifier'],
            'schoolname' => $school['name'],
            'subjects' => implode(' ', $class['subjects']),
            'grades' => implode(' ', $class['grades']),
        ];
    }

    /**
     * Fill a template. An empty {classcode} becomes the first 8 characters of the class key so
     * short names stay distinct.
     *
     * @param string $template
     * @param array $vars (array<string,string>)
     * @param string $classkey
     * @return string
     */
    private function fill(string $template, array $vars, string $classkey): string {
        if ($vars['classcode'] === '') {
            $vars['classcode'] = substr($classkey, 0, 8);
        }
        $out = $template;
        foreach ($vars as $name => $value) {
            $out = str_replace('{' . $name . '}', $value, $out);
        }
        $out = trim(preg_replace('/\s+/u', ' ', $out));
        return $out === '' ? substr($classkey, 0, 8) : $out;
    }

    /**
     * Make a short name unique on the site and in this run by appending -2, -3…
     *
     * @param string $shortname
     * @return string
     */
    private function unique_shortname(string $shortname): string {
        global $DB;

        $shortname = \core_text::substr($shortname, 0, 240);
        $candidate = $shortname;
        $n = 1;
        while (isset($this->plannedshortnames[$candidate]) || $DB->record_exists('course', ['shortname' => $candidate])) {
            $n++;
            $candidate = $shortname . '-' . $n;
        }
        $this->plannedshortnames[$candidate] = true;
        return $candidate;
    }

    /**
     * Midnight (or 23:59) of a YYYY-MM-DD date in the server timezone.
     *
     * @param string $date
     * @param bool $endofday
     * @return int
     */
    private static function date_to_timestamp(string $date, bool $endofday): int {
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        $tz = \core_date::get_server_timezone();
        return $endofday ? make_timestamp($y, $m, $d, 23, 59, 0, $tz) : make_timestamp($y, $m, $d, 0, 0, 0, $tz);
    }
}
