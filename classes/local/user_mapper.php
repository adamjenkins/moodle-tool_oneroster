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
 * Maps OneRoster users to Moodle users, keyed on userMasterIdentifier (UUID).
 *
 * Order per user:
 * 1. match: identity::find_userid_by_uuid(), then this plugin's own tool_oneroster_user;
 *    never sourcedId (not persistent in the Japan Profile) and never username;
 * 2. create or update with \core\user::create_user()/update_user(), kana readings
 *    normalised into lastnamephonetic/firstnamephonetic (see \tool_oneroster\kana);
 * 3. identity::assign_uuid(..., SOURCE_ROSTER); a uuid_conflict is a row error and the user's
 *    other updates are skipped; the importer never replaces a UUID (V6 p.79). For an existing
 *    user the UUID is checked BEFORE the other updates so that "skip" really skips them;
 *    for a new user it is assigned right after creation;
 * 4. identity::set_profile() with the eportal* values;
 * when ltisource_eportal is absent the UUID lives only in tool_oneroster_user.
 *
 * Passwords are never imported. New accounts use the configured authentication method.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class user_mapper extends mapper {
    /** @var array<string, bool> usernames claimed in this run */
    private array $plannedusernames = [];
    /** @var int[] user ids that are in the roster but could not be updated (protected from removals) */
    private array $protecteduserids = [];

    /**
     * Apply users.
     *
     * @param array $orgmap result of org_mapper::apply()
     * @return array<string, int> user sourcedId => Moodle user id (0 = would be created)
     */
    public function apply(array $orgmap): array {
        global $DB;

        if (!$this->bridge->is_available()) {
            $this->plan->add_notice('noidentitylayer');
        }
        $auth = (string) self::config('authmethod', 'manual');
        if (!is_enabled_auth($auth)) {
            $this->result->warning('authnotenabled', '', 0, $auth);
        }

        $links = [];
        foreach ($DB->get_records('tool_oneroster_user') as $link) {
            $links[$link->uuid] = $link;
        }
        $linksbyuser = [];
        foreach ($links as $link) {
            $linksbyuser[(int) $link->userid] = $link;
        }
        $homerooms = $this->homerooms();

        $map = [];
        foreach ($this->roster->users as $sourcedid => $user) {
            $uuid = $user['uuid'];
            $line = $user['line'];
            $link = $links[$uuid] ?? null;
            $identityuserid = $this->bridge->find_userid_by_uuid($uuid);
            if ($identityuserid !== null && $link && (int) $link->userid !== $identityuserid) {
                $this->row_error('uuidmismatch', $line, (int) $link->userid);
                continue;
            }
            $userid = $identityuserid ?? ($link ? (int) $link->userid : null);
            if ($userid !== null && !$link && isset($linksbyuser[$userid])) {
                // The identity layer says this UUID is user X, but we linked X to another UUID.
                $this->row_error('uuidmismatch', $line, $userid);
                continue;
            }
            $profile = $this->profile_values($sourcedid, $user, $orgmap, $homerooms);
            $schoolidentifier = $this->primary_identifier($user, $orgmap);

            if ($userid !== null) {
                $existing = $DB->get_record('user', ['id' => $userid, 'deleted' => 0]);
                if (!$existing) {
                    $this->row_error('userdeleted', $line, null);
                    continue;
                }
                if (is_siteadmin($existing)) {
                    // A roster never manages a site administrator: rewriting the email or
                    // username would let an importer take the account over (core's
                    // tool_uploaduser skips admins too). No link is saved, so no departure.
                    $this->row_error('siteadminskipped', $line, $userid);
                    continue;
                }
                if ($this->update_user($existing, $user, $link, $profile, $schoolidentifier)) {
                    $map[$sourcedid] = $userid;
                }
                continue;
            }
            $newid = $this->create_user($user, $auth, $profile, $schoolidentifier);
            if ($newid !== null) {
                $map[$sourcedid] = $newid;
            }
        }
        return $map;
    }

    /**
     * User ids in the roster whose rows failed: their existing enrolments must not be removed.
     *
     * @return int[]
     */
    public function get_protected_userids(): array {
        return array_values(array_unique($this->protecteduserids));
    }

    /**
     * Update an existing user.
     *
     * @param \stdClass $existing user row
     * @param array $user roster user
     * @param \stdClass|null $link tool_oneroster_user row
     * @param array $profile eportal* values
     * @param string|null $schoolidentifier
     * @return bool false when the row failed
     */
    private function update_user(
        \stdClass $existing,
        array $user,
        ?\stdClass $link,
        array $profile,
        ?string $schoolidentifier
    ): bool {
        global $DB;

        $userid = (int) $existing->id;
        $line = $user['line'];

        // Step 3 first for existing users: a conflict must skip every other update.
        $ok = $this->commit ? $this->bridge->assign_uuid($userid, $user['uuid'])
            : !$this->bridge->would_conflict($userid, $user['uuid']);
        if (!$ok) {
            $this->row_error('uuidconflict', $line, $userid);
            return false;
        }

        $returning = $link && $link->status === 'departed';
        $changes = [];
        $wanted = [
            'firstname' => $user['firstname'],
            'lastname' => $user['lastname'],
            'middlename' => $user['middlename'],
            'firstnamephonetic' => $user['kanagiven'],
            'lastnamephonetic' => $user['kanafamily'],
            'suspended' => ($user['enabled'] ? 0 : 1),
        ];
        if ($user['email'] !== '') {
            $wanted['email'] = $user['email'];
        }
        if ($user['username'] !== $existing->username) {
            if ($this->username_taken($user['username'], $userid)) {
                $this->result->warning('usernamenotchanged', 'users.csv', $line);
            } else {
                $wanted['username'] = $user['username'];
                $this->plannedusernames[$user['username']] = true;
            }
        }
        foreach ($wanted as $field => $value) {
            if ((string) ($existing->$field ?? '') !== (string) $value) {
                $changes[$field] = $value;
            }
        }
        $profilechanged = $this->bridge->profile_differs($userid, $profile);
        $linkchanged = !$link || $returning || (string) ($link->schoolidentifier ?? '') !== (string) ($schoolidentifier ?? '');

        if ($returning) {
            $this->plan->record('user', 'reactivate');
        } else if ($changes || $profilechanged || !$link) {
            $this->plan->record('user', 'update');
        } else {
            $this->plan->record('user', 'unchanged');
        }
        if (!$this->commit) {
            return true;
        }

        if ($changes) {
            \core\user::update_user((object) (['id' => $userid] + $changes), false);
            if (($changes['suspended'] ?? null) === 1) {
                // Disabled in the roster (enabledUser = false): end the open sessions too, as departures do.
                \core\session\manager::destroy_user_sessions($userid);
            }
        }
        $this->save_link($userid, $user['uuid'], $link, $schoolidentifier, $linkchanged);
        $issue = $this->bridge->update_profile($userid, $profile);
        if ($issue !== null) {
            $this->result->warning($issue, 'users.csv', $line);
        }
        return true;
    }

    /**
     * Create a new user.
     *
     * @param array $user roster user
     * @param string $auth authentication plugin
     * @param array $profile eportal* values
     * @param string|null $schoolidentifier
     * @return int|null new id (0 in a dry run), null when the row failed
     */
    private function create_user(array $user, string $auth, array $profile, ?string $schoolidentifier): ?int {
        global $CFG;

        if ($this->username_taken($user['username'], null)) {
            $this->row_error('usernametaken', $user['line'], null);
            return null;
        }
        $this->plannedusernames[$user['username']] = true;
        $this->plan->record('user', 'add');
        if (!$this->commit) {
            return 0;
        }

        $record = (object) [
            'auth' => $auth,
            'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
            'username' => $user['username'],
            'firstname' => $user['firstname'],
            'lastname' => $user['lastname'],
            'middlename' => $user['middlename'],
            'firstnamephonetic' => $user['kanagiven'],
            'lastnamephonetic' => $user['kanafamily'],
            'alternatename' => '',
            'email' => $user['email'],
            'suspended' => $user['enabled'] ? 0 : 1,
        ];
        $userid = \core\user::create_user($record, false);

        if (!$this->bridge->assign_uuid($userid, $user['uuid'])) {
            // Cannot normally happen: find_userid_by_uuid() returned null for this UUID.
            $this->row_error('uuidconflict', $user['line'], $userid);
        }
        $this->save_link($userid, $user['uuid'], null, $schoolidentifier, true);
        $issue = $this->bridge->update_profile($userid, $profile);
        if ($issue !== null) {
            $this->result->warning($issue, 'users.csv', $user['line']);
        }
        return $userid;
    }

    /**
     * Insert or update the tool_oneroster_user link.
     *
     * @param int $userid
     * @param string $uuid
     * @param \stdClass|null $link existing row
     * @param string|null $schoolidentifier
     * @param bool $changed whether status or school changed
     * @return void
     */
    private function save_link(int $userid, string $uuid, ?\stdClass $link, ?string $schoolidentifier, bool $changed): void {
        global $DB;

        $now = time();
        if (!$link) {
            $DB->insert_record('tool_oneroster_user', (object) [
                'userid' => $userid,
                'uuid' => $uuid,
                'status' => 'active',
                'schoolidentifier' => $schoolidentifier,
                'lastimportid' => $this->importid,
                'timedeparted' => null,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
            return;
        }
        if ($changed) {
            $DB->update_record('tool_oneroster_user', (object) [
                'id' => $link->id,
                'status' => 'active',
                'schoolidentifier' => $schoolidentifier,
                'timedeparted' => null,
                'lastimportid' => $this->importid,
                'timemodified' => $now,
            ]);
        } else {
            $DB->set_field('tool_oneroster_user', 'lastimportid', $this->importid, ['id' => $link->id]);
        }
    }

    /**
     * Whether a username belongs to another account (or was claimed earlier in this run).
     *
     * @param string $username
     * @param int|null $exceptuserid
     * @return bool
     */
    private function username_taken(string $username, ?int $exceptuserid): bool {
        global $CFG, $DB;

        if (isset($this->plannedusernames[$username])) {
            return true;
        }
        $owner = $DB->get_field('user', 'id', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]);
        return $owner !== false && (int) $owner !== $exceptuserid;
    }

    /**
     * Record a row error for a user.
     *
     * @param string $code
     * @param int $line
     * @param int|null $userid Moodle user, protected from enrolment removal
     * @return void
     */
    private function row_error(string $code, int $line, ?int $userid): void {
        $this->result->error($code, 'users.csv', $line);
        $this->plan->record('user', 'error');
        if ($userid) {
            $this->protecteduserids[] = $userid;
        }
    }

    /**
     * Each student's homeroom: metadata.jp.homeClass, else their homeroom student enrolment.
     *
     * @return array<string, array> user sourcedId => ['class' => sourcedId, 'shussekino' => ?string]
     */
    private function homerooms(): array {
        $byuser = [];
        foreach ($this->roster->enrolments as $enrolment) {
            if ($enrolment['role'] !== 'student') {
                continue;
            }
            $byuser[$enrolment['user']][$enrolment['class']] = $enrolment['shussekino'];
        }
        $homerooms = [];
        foreach ($this->roster->users as $sourcedid => $user) {
            $classes = $byuser[$sourcedid] ?? [];
            $home = null;
            if ($user['homeclass'] !== null && isset($this->roster->classes[$user['homeclass']])) {
                $home = $user['homeclass'];
            } else {
                foreach (array_keys($classes) as $class) {
                    if ($this->roster->classes[$class]['classtype'] === 'homeroom') {
                        $home = $class;
                        break;
                    }
                }
            }
            if ($home !== null) {
                $homerooms[$sourcedid] = ['class' => $home, 'shussekino' => $classes[$home] ?? null];
            }
        }
        return $homerooms;
    }

    /**
     * Identifier of the user's primary org (scopes departures to the orgs in a package).
     *
     * @param array $user roster user
     * @param array $orgmap
     * @return string|null
     */
    private function primary_identifier(array $user, array $orgmap): ?string {
        return $user['primaryorg'] !== null ? ($orgmap[$user['primaryorg']]['identifier'] ?? null) : null;
    }

    /**
     * eportal* profile values for a user (written to ltisource_eportal).
     *
     * @param string $sourcedid
     * @param array $user roster user
     * @param array $orgmap
     * @param array $homerooms
     * @return array<string, string|null> profile shortname => value
     */
    private function profile_values(string $sourcedid, array $user, array $orgmap, array $homerooms): array {
        $schoolcode = null;
        $hasschool = false;
        $primaryorg = $user['primaryorg'] !== null ? ($orgmap[$user['primaryorg']] ?? null) : null;
        if ($primaryorg && $primaryorg['type'] === 'school') {
            $schoolcode = $primaryorg['identifier'];
        }
        foreach ($this->roster->roles[$sourcedid] ?? [] as $role) {
            $org = $orgmap[$role['org']] ?? null;
            if ($org && $org['type'] === 'school') {
                $hasschool = true;
                $schoolcode = $schoolcode ?? $org['identifier'];
            }
        }
        $accounttype = 'S';
        if (!$hasschool && $primaryorg && $primaryorg['type'] === 'district') {
            $accounttype = (string) self::config('districtaccounttype', 'B');
        }

        $isstudent = $user['primaryrole'] === 'student';
        $home = $isstudent ? ($homerooms[$sourcedid] ?? null) : null;
        $homeclass = $home ? $this->roster->classes[$home['class']] : null;

        return [
            'eportalaccounttype' => $accounttype,
            'eportalrole' => $user['primaryrole'],
            'eportalschoolcode' => $accounttype === 'S' ? $schoolcode : null,
            'eportalgrade' => $isstudent ? $user['grade'] : null,
            'eportalclassname' => $homeclass ? $homeclass['title'] : null,
            'eportalshussekino' => $home ? $home['shussekino'] : null,
            'eportalschoolyear' => $homeclass ? $homeclass['schoolyear'] : $this->roster->schoolyear,
            'eportalpreferredfamily' => $user['preferredfamily'],
            'eportalpreferredgiven' => $user['preferredgiven'],
        ];
    }
}
