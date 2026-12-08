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
 * Soft calls into the identity layer, ltisource_eportal.
 *
 * Per imported user the importer finds the account by UUID, assigns the UUID (never replacing
 * a different one), writes the eportal* profile values and, per school, the category's codes.
 * ltisource_eportal is an optional dependency: every call
 * is guarded with plugin_manager + class_exists; when the identity layer is absent the
 * importer keeps UUIDs only in tool_oneroster_user and writes no eportal* values.
 *
 * Writes compare with the stored values first, so re-importing the same roster changes
 * nothing in the identity layer either (idempotency).
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class identity_bridge {
    /** @var string ltisource_eportal identity::SOURCE_ROSTER (the source recorded with a UUID). */
    public const SOURCE_ROSTER = 'oneroster';

    /** @var string[] eportal* profile shortnames written by the importer (user_profile::FIELD_*). */
    public const PROFILE_FIELDS = [
        'eportalaccounttype' => 'accounttype',
        'eportalrole' => 'role',
        'eportalschoolcode' => 'schoolcode',
        'eportalgrade' => 'grade',
        'eportalclassname' => 'classname',
        'eportalshussekino' => 'shussekino',
        'eportalschoolyear' => 'schoolyear',
        'eportalpreferredfamily' => 'preferredfamily',
        'eportalpreferredgiven' => 'preferredgiven',
    ];

    /** @var bool|null test override: false simulates an absent identity layer */
    private static ?bool $forced = null;

    /** @var bool|null cached availability */
    private ?bool $available = null;

    /**
     * Simulate the identity layer being absent (false) or restore detection (null).
     *
     * PHPUnit cannot uninstall a plugin, so the "absent" path is tested through this flag
     * Forcing true never makes a missing plugin appear.
     *
     * @param bool|null $available
     * @return void
     */
    public static function force_availability(?bool $available): void {
        self::$forced = $available;
    }

    /**
     * Whether ltisource_eportal is installed and its API classes exist.
     *
     * @return bool
     */
    public function is_available(): bool {
        if ($this->available === null) {
            $info = \core\plugin_manager::instance()->get_plugin_info('ltisource_eportal');
            $this->available = $info !== null
                && $info->is_installed_and_upgraded()
                && class_exists('\ltisource_eportal\identity')
                && class_exists('\ltisource_eportal\org');
        }
        if (self::$forced === false) {
            return false;
        }
        return $this->available;
    }

    /**
     * User holding a UUID in the identity layer.
     *
     * @param string $uuid lower-case UUID
     * @return int|null
     */
    public function find_userid_by_uuid(string $uuid): ?int {
        if (!$this->is_available()) {
            return null;
        }
        return \ltisource_eportal\identity::find_userid_by_uuid($uuid);
    }

    /**
     * UUID the identity layer holds for a user.
     *
     * @param int $userid
     * @return string|null
     */
    public function get_uuid(int $userid): ?string {
        if (!$this->is_available()) {
            return null;
        }
        return \ltisource_eportal\identity::get_uuid($userid);
    }

    /**
     * Whether assigning this UUID would conflict (the user has another one, or the UUID is taken).
     *
     * Used by the dry run, which must not write.
     *
     * @param int $userid
     * @param string $uuid
     * @return bool
     */
    public function would_conflict(int $userid, string $uuid): bool {
        if (!$this->is_available()) {
            return false;
        }
        $current = \ltisource_eportal\identity::get_uuid($userid);
        if ($current !== null && $current !== $uuid) {
            return true;
        }
        $holder = \ltisource_eportal\identity::find_userid_by_uuid($uuid);
        return $holder !== null && $holder !== $userid;
    }

    /**
     * Assign a roster UUID; never replaces a different one (V6 p.79: rewriting UUIDs 「行わない方が良い」).
     *
     * @param int $userid
     * @param string $uuid
     * @return bool false on a UUID conflict (the caller records a row error)
     */
    public function assign_uuid(int $userid, string $uuid): bool {
        if (!$this->is_available()) {
            return true;
        }
        if (\ltisource_eportal\identity::get_uuid($userid) === $uuid) {
            return true;
        }
        try {
            \ltisource_eportal\identity::assign_uuid($userid, $uuid, self::SOURCE_ROSTER);
        } catch (\moodle_exception $e) {
            if ($e instanceof \ltisource_eportal\exception\uuid_conflict) {
                return false;
            }
            throw $e;
        }
        return true;
    }

    /**
     * Write eportal* profile values that differ from the stored ones.
     *
     * @param int $userid
     * @param array $values shortname => value (null = clear) (array<string,string|null>)
     * @return string|null issue code when the identity layer rejected a value, else null
     */
    public function update_profile(int $userid, array $values): ?string {
        if (!$this->is_available()) {
            return null;
        }
        $profile = \ltisource_eportal\identity::get_profile($userid);
        $changes = [];
        foreach ($values as $field => $value) {
            $property = self::PROFILE_FIELDS[$field];
            $current = $profile->$property;
            if ((string) ($current ?? '') !== (string) ($value ?? '')) {
                $changes[$field] = ($value === '' ? null : $value);
            }
        }
        if (!$changes) {
            return null;
        }
        try {
            \ltisource_eportal\identity::set_profile($userid, $changes);
        } catch (\invalid_parameter_exception $e) {
            return 'profilerejected';
        }
        return null;
    }

    /**
     * Whether update_profile() would change anything (for the dry run).
     *
     * @param int $userid
     * @param array $values (array<string,string|null>)
     * @return bool
     */
    public function profile_differs(int $userid, array $values): bool {
        if (!$this->is_available()) {
            return false;
        }
        $profile = \ltisource_eportal\identity::get_profile($userid);
        foreach ($values as $field => $value) {
            $property = self::PROFILE_FIELDS[$field];
            if ((string) ($profile->$property ?? '') !== (string) ($value ?? '')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Push a school's codes to the category's org row in ltisource_eportal, when they differ.
     *
     * @param int $categoryid
     * @param string $schoolcode the school org identifier
     * @param string $name school name
     * @param string|null $boardcode identifier of the parent district, if any
     * @param bool $commit false = only report whether a write would happen
     * @return bool true when the row was (or would be) written
     */
    public function update_org(int $categoryid, string $schoolcode, string $name, ?string $boardcode, bool $commit): bool {
        if (!$this->is_available() || $categoryid <= 0) {
            return false;
        }
        $current = \ltisource_eportal\org::get_for_category($categoryid);
        if (
            $current !== null
                && $current->schoolcode === $schoolcode
                && $current->name === $name
                && (string) ($current->boardcode ?? '') === (string) ($boardcode ?? '')
        ) {
            return false;
        }
        if ($commit) {
            \ltisource_eportal\org::set_for_category($categoryid, [
                'schoolcode' => $schoolcode,
                'name' => $name,
                'boardcode' => $boardcode ?? '',
            ], self::SOURCE_ROSTER);
        }
        return true;
    }
}
