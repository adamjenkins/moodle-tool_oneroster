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
 * Read-only facts about a course created by the importer.
 *
 * Returned by api::get_course_info(); part of the public API for sibling plugins.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_info {
    /**
     * Constructor.
     *
     * @param int $courseid Moodle course id
     * @param string $classtype 'homeroom' | 'scheduled'
     * @param string $schoolyear academic year (nendo), 'YYYY'
     * @param string|null $classcode OneRoster classCode, e.g. '0601'
     * @param string[] $subjects subjects, raw from the CSV
     * @param string[] $subjectcodes subject codes, raw from the CSV
     * @param string|null $schoolcode identifier of the school org (school code)
     */
    public function __construct(
        /** @var int Moodle course id */
        public readonly int $courseid,
        /** @var string 'homeroom' | 'scheduled' */
        public readonly string $classtype,
        /** @var string academic year 'YYYY' */
        public readonly string $schoolyear,
        /** @var string|null class code */
        public readonly ?string $classcode,
        /** @var string[] subjects */
        public readonly array $subjects,
        /** @var string[] subject codes */
        public readonly array $subjectcodes,
        /** @var string|null school code */
        public readonly ?string $schoolcode,
    ) {
    }
}
