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

/**
 * Version metadata for tool_oneroster.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'tool_oneroster';
$plugin->version   = 2026100700;
$plugin->requires  = 2026100500; // Moodle 5.3.
$plugin->supported = [503, 503];
$plugin->maturity  = MATURITY_ALPHA;
$plugin->release   = '0.1.0';
// Soft dependency only on ltisource_eportal (dev-docs/gakushu-e-portal/RELATIONS.md §3.2): no $plugin->dependencies.
