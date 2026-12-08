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
 * Public PHP API of the OneRoster importer for sibling plugins.
 *
 * Used by ltisource_eportal, report_eportal and block_eportal_home, always through a guarded
 * soft call. Raw data access only: callers check capabilities and context themselves.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class api {
    /**
     * UUIDs (userMasterIdentifier) of the users this importer manages.
     *
     * @param int[] $userids restrict to these users; [] means all managed users
     * @return array<int, string> [userid => uuid]
     */
    public static function get_user_links(array $userids = []): array {
        global $DB;

        if ($userids) {
            $userids = array_values(array_unique(array_map('intval', $userids)));
            [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $select = "userid $insql";
        } else {
            $select = '';
            $params = [];
        }
        $links = $DB->get_records_select_menu('tool_oneroster_user', $select, $params, 'userid ASC', 'userid, uuid');
        $result = [];
        foreach ($links as $userid => $uuid) {
            $result[(int) $userid] = (string) $uuid;
        }
        return $result;
    }

    /**
     * Facts about a course created from a OneRoster class.
     *
     * @param int $courseid Moodle course id
     * @return course_info|null null when the course is not managed by the importer
     */
    public static function get_course_info(int $courseid): ?course_info {
        global $DB;

        $record = $DB->get_record('tool_oneroster_class', ['courseid' => $courseid]);
        if (!$record) {
            return null;
        }
        return new course_info(
            courseid: (int) $record->courseid,
            classtype: (string) $record->classtype,
            schoolyear: (string) $record->schoolyear,
            classcode: ($record->classcode === null || $record->classcode === '') ? null : (string) $record->classcode,
            subjects: self::decode_list($record->subjects),
            subjectcodes: self::decode_list($record->subjectcodes),
            schoolcode: ($record->schoolidentifier === '') ? null : (string) $record->schoolidentifier,
        );
    }

    /**
     * Decode a JSON list column.
     *
     * @param string|null $json
     * @return string[]
     */
    private static function decode_list(?string $json): array {
        if ($json === null || $json === '') {
            return [];
        }
        $list = json_decode($json, true);
        if (!is_array($list)) {
            return [];
        }
        return array_values(array_map('strval', $list));
    }
}
