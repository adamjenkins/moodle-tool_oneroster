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
 * Validated, normalised roster data from one package, ready for the mappers.
 *
 * Only rows that passed validation are here. Keys are the package's sourcedIds, which are
 * unique within this package only (their persistence is optional in the Japan Profile): nothing is persisted under them.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class roster {
    /** @var string academic year (nendo) of the package, 'YYYY' */
    public string $schoolyear = '';
    /** @var array<string, array> academicSessions: title, type, startdate, enddate, schoolyear */
    public array $sessions = [];
    /** @var array<string, array> orgs: name, type, identifier, parent (sourcedId or null) */
    public array $orgs = [];
    /** @var array<string, array> courses: title, org, subjects, subjectcodes */
    public array $courses = [];
    /** @var array<string, array> classes: title, course, classcode, classtype, school, schoolyear, session,
     *       subjects, subjectcodes, grades, specialneeds */
    public array $classes = [];
    /** @var array<string, array> users: uuid, username, firstname, lastname, middlename, email, enabled,
     *       grades, grade, kanafamily, kanagiven, kanamiddle, preferredfamily, preferredgiven, homeclass,
     *       primaryrole, primaryorg, line */
    public array $users = [];
    /** @var array<string, array[]> roles by user sourcedId: role, roletype, org */
    public array $roles = [];
    /** @var array[] enrollments: class, school, user, role, primary, shussekino, publicflag, line */
    public array $enrolments = [];
    /** @var array<string, bool> every well-formed UUID seen in users.csv, even on rows with errors */
    public array $protecteduuids = [];
    /** @var bool a users.csv row had no usable UUID, so departures cannot be decided safely */
    public bool $incompleteusers = false;

    /**
     * Identifiers (school and board codes) of every org in the package: the departure scope.
     *
     * @return string[]
     */
    public function get_org_identifiers(): array {
        $ids = [];
        foreach ($this->orgs as $org) {
            if ($org['identifier'] !== '') {
                $ids[] = $org['identifier'];
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Identifiers of the school orgs in the package.
     *
     * @return string[]
     */
    public function get_school_identifiers(): array {
        $ids = [];
        foreach ($this->orgs as $org) {
            if ($org['type'] === 'school') {
                $ids[] = $org['identifier'];
            }
        }
        return array_values(array_unique($ids));
    }
}
