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
 * Maps OneRoster orgs: one course category per school (owner decision 7), codes pushed to
 * ltisource_eportal (RELATIONS §3.1 step 5), every org recorded in tool_oneroster_org.
 *
 * Categories are found by our org record, then adopted by idnumber (= school code), then
 * created under the configured parent. An admin's own renaming of a category is kept; the
 * name follows the roster only while it still equals the last roster name.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class org_mapper extends mapper {
    /**
     * Apply orgs.
     *
     * @return array<string, array> org sourcedId => ['identifier', 'type', 'name', 'categoryid' (0 = pending), 'boardcode']
     */
    public function apply(): array {
        global $DB;

        $parent = (int) self::config('parentcategory', 0);
        if ($parent > 0 && !$DB->record_exists('course_categories', ['id' => $parent])) {
            $this->result->warning('parentcategorymissing');
            $parent = 0;
        }

        $map = [];
        foreach ($this->roster->orgs as $sourcedid => $org) {
            $record = $DB->get_record('tool_oneroster_org', ['identifier' => $org['identifier']]);
            $parentorg = $org['parent'] !== null ? $this->roster->orgs[$org['parent']] : null;
            $parentidentifier = $parentorg['identifier'] ?? null;
            $boardcode = ($parentorg !== null && $parentorg['type'] === 'district') ? $parentorg['identifier'] : null;

            $categoryid = null;
            if ($org['type'] === 'school') {
                $categoryid = $this->ensure_category($org, $record ?: null, $parent);
                $this->bridge->update_org($categoryid, $org['identifier'], $org['name'], $boardcode, $this->commit);
            }
            if ($this->commit) {
                $this->save_record($org, $record ?: null, $categoryid, $parentidentifier);
            }
            $map[$sourcedid] = [
                'identifier' => $org['identifier'],
                'type' => $org['type'],
                'name' => $org['name'],
                'categoryid' => $categoryid ?? 0,
                'boardcode' => $boardcode,
            ];
        }
        return $map;
    }

    /**
     * Find, adopt or create the school's category.
     *
     * @param array $org roster org
     * @param \stdClass|null $record tool_oneroster_org row
     * @param int $parent parent category id (0 = top level)
     * @return int category id, 0 when it would be created (dry run)
     */
    private function ensure_category(array $org, ?\stdClass $record, int $parent): int {
        global $DB;

        if ($record && $record->categoryid) {
            $category = $DB->get_record('course_categories', ['id' => $record->categoryid]);
            if ($category) {
                if ($record->name !== $org['name'] && $category->name === $record->name) {
                    $this->plan->record('category', 'update');
                    if ($this->commit) {
                        \core_course_category::get($category->id, MUST_EXIST, true)->update(['name' => $org['name']]);
                    }
                } else {
                    $this->plan->record('category', 'unchanged');
                }
                return (int) $category->id;
            }
        }

        $existing = $DB->get_record('course_categories', ['idnumber' => $org['identifier']], 'id', IGNORE_MULTIPLE);
        if ($existing) {
            $this->plan->record('category', 'unchanged');
            $this->result->notice('categoryadopted', 'orgs.csv', $org['line'], $org['identifier']);
            return (int) $existing->id;
        }

        $this->plan->record('category', 'add');
        if (!$this->commit) {
            return 0;
        }
        $category = \core_course_category::create((object) [
            'name' => $org['name'],
            'idnumber' => $org['identifier'],
            'parent' => $parent,
        ]);
        return (int) $category->id;
    }

    /**
     * Insert or update the tool_oneroster_org row; timemodified moves only on a real change.
     *
     * @param array $org roster org
     * @param \stdClass|null $record existing row
     * @param int|null $categoryid
     * @param string|null $parentidentifier
     * @return void
     */
    private function save_record(array $org, ?\stdClass $record, ?int $categoryid, ?string $parentidentifier): void {
        global $DB;

        $values = [
            'type' => $org['type'],
            'name' => $org['name'],
            'categoryid' => $categoryid,
            'parentidentifier' => $parentidentifier,
        ];
        if (!$record) {
            $DB->insert_record('tool_oneroster_org', (object) ($values + [
                'identifier' => $org['identifier'],
                'lastimportid' => $this->importid,
                'timemodified' => time(),
            ]));
            return;
        }
        $changed = false;
        foreach ($values as $field => $value) {
            if ((string) ($record->$field ?? '') !== (string) ($value ?? '')) {
                $changed = true;
            }
        }
        if ($changed) {
            $DB->update_record('tool_oneroster_org', (object) ($values + [
                'id' => $record->id,
                'lastimportid' => $this->importid,
                'timemodified' => time(),
            ]));
        } else {
            $DB->set_field('tool_oneroster_org', 'lastimportid', $this->importid, ['id' => $record->id]);
        }
    }
}
