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
 * Shared state for the mappers of one import run.
 *
 * Every mapper runs in two modes on the same code path: $commit = false (dry run, no writes;
 * new entities get id 0) and $commit = true. Counting is identical in both modes.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class mapper {
    /**
     * Constructor.
     *
     * @param roster $roster validated roster
     * @param plan $plan counts
     * @param validation_result $result issues
     * @param identity_bridge $bridge soft calls to ltisource_eportal
     * @param bool $commit false for a dry run
     * @param int $importid tool_oneroster_import.id of this run
     */
    public function __construct(
        /** @var roster validated roster */
        protected roster $roster,
        /** @var plan counts */
        protected plan $plan,
        /** @var validation_result issues */
        protected validation_result $result,
        /** @var identity_bridge soft calls */
        protected identity_bridge $bridge,
        /** @var bool false for a dry run */
        protected bool $commit,
        /** @var int import id */
        protected int $importid,
    ) {
    }

    /**
     * Plugin setting with a default.
     *
     * @param string $name
     * @param mixed $default
     * @return mixed
     */
    protected static function config(string $name, mixed $default = null): mixed {
        $value = get_config('tool_oneroster', $name);
        return ($value === false || $value === null) ? $default : $value;
    }
}
