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
 * Counts of what an import does (dry run) or did (commit).
 *
 * The dry run and the commit run the same mapper code with writes switched off or on, so
 * the summary shown before committing is the summary of the commit.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plan {
    /** @var string[] entities counted, in display order */
    public const ENTITIES = ['category', 'course', 'user', 'enrolment'];
    /** @var string[] actions counted, in display order */
    public const ACTIONS = ['add', 'update', 'unchanged', 'reactivate', 'depart', 'remove', 'archive', 'error'];

    /** @var array<string, array<string, int>> entity => action => count */
    private array $counts = [];
    /** @var string[] notice lang string keys */
    private array $notices = [];
    /** @var string the departure action used */
    private string $departaction = '';

    /**
     * Constructor.
     */
    public function __construct() {
        foreach (self::ENTITIES as $entity) {
            $this->counts[$entity] = array_fill_keys(self::ACTIONS, 0);
        }
    }

    /**
     * Count one action.
     *
     * @param string $entity one of ENTITIES
     * @param string $action one of ACTIONS
     * @param int $n how many
     * @return void
     */
    public function record(string $entity, string $action, int $n = 1): void {
        $this->counts[$entity][$action] += $n;
    }

    /**
     * Count for an entity and action.
     *
     * @param string $entity
     * @param string $action
     * @return int
     */
    public function get(string $entity, string $action): int {
        return $this->counts[$entity][$action] ?? 0;
    }

    /**
     * Add a notice shown with the summary.
     *
     * @param string $key lang string key in tool_oneroster
     * @return void
     */
    public function add_notice(string $key): void {
        if (!in_array($key, $this->notices, true)) {
            $this->notices[] = $key;
        }
    }

    /**
     * Notices.
     *
     * @return string[]
     */
    public function get_notices(): array {
        return $this->notices;
    }

    /**
     * Record which departure action applies.
     *
     * @param string $action suspend | unenrol | none
     * @return void
     */
    public function set_departaction(string $action): void {
        $this->departaction = $action;
    }

    /**
     * Departure action.
     *
     * @return string
     */
    public function get_departaction(): string {
        return $this->departaction;
    }

    /**
     * Whether the import changes anything at all.
     *
     * @return bool
     */
    public function has_changes(): bool {
        foreach ($this->counts as $actions) {
            foreach ($actions as $action => $count) {
                if ($action !== 'unchanged' && $action !== 'error' && $count > 0) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Serialise for tool_oneroster_import.summary.
     *
     * @return string JSON
     */
    public function to_json(): string {
        return json_encode([
            'counts' => $this->counts,
            'notices' => $this->notices,
            'departaction' => $this->departaction,
        ]);
    }

    /**
     * Rebuild from tool_oneroster_import.summary.
     *
     * @param string|null $json
     * @return self
     */
    public static function from_json(?string $json): self {
        $plan = new self();
        $data = $json ? json_decode($json, true) : null;
        if (!is_array($data)) {
            return $plan;
        }
        foreach (self::ENTITIES as $entity) {
            foreach (self::ACTIONS as $action) {
                $plan->counts[$entity][$action] = (int) ($data['counts'][$entity][$action] ?? 0);
            }
        }
        $plan->notices = array_values(array_filter((array) ($data['notices'] ?? []), 'is_string'));
        $plan->departaction = (string) ($data['departaction'] ?? '');
        return $plan;
    }
}
