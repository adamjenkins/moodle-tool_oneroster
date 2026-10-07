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

namespace tool_oneroster\event;

/**
 * Event: a OneRoster package import completed.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_completed extends \core\event\base {
    /**
     * Create the event for an import row.
     *
     * @param int $importid tool_oneroster_import.id
     * @param string $filename package file name
     * @return self
     */
    public static function create_from_import(int $importid, string $filename): self {
        $event = self::create([
            'objectid' => $importid,
            'context' => \context_system::instance(),
            'other' => ['filename' => $filename],
        ]);
        return $event;
    }

    /**
     * Init method.
     *
     * @return void
     */
    protected function init() {
        $this->data['objecttable'] = 'tool_oneroster_import';
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_importcompleted', 'tool_oneroster');
    }

    /**
     * Description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' completed importing the roster package with import id '$this->objectid'.";
    }

    /**
     * URL of the import report.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/admin/tool/oneroster/history.php', ['id' => $this->objectid]);
    }

    /**
     * Validate custom data.
     *
     * @return void
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['filename'])) {
            throw new \coding_exception('The \'filename\' value must be set in other.');
        }
    }

    /**
     * Mapping for backup/restore of logs.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'tool_oneroster_import', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * Mapping of other data.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
