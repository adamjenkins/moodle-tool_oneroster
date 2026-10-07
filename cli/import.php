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
 * CLI: check or import a OneRoster Japan Profile package.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use tool_oneroster\local\importer;
use tool_oneroster\local\plan;
use tool_oneroster\local\rollover;
use tool_oneroster\local\validation_result;

[$options, $unrecognised] = cli_get_params([
    'file' => '',
    'dry-run' => false,
    'commit' => false,
    'departaction' => '',
    'verbose' => false,
    'help' => false,
], [
    'f' => 'file',
    'n' => 'dry-run',
    'c' => 'commit',
    'v' => 'verbose',
    'h' => 'help',
]);

if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognised)));
}

$help = <<<HELP
Check or import a OneRoster 1.2 CSV (Japan Profile) roster package.

Without --commit the package is only checked (dry run) and nothing changes.

Options:
-f, --file=PATH          RO_YYYYMMDD_<code>.zip to process (required)
-n, --dry-run            Check only and show what would change (the default)
-c, --commit             Import the package
    --departaction=X     Users missing from the roster: suspend | unenrol | none
                         (default: the site setting)
-v, --verbose            List every issue
-h, --help               Print this help

Example:
\$ sudo -u www-data /usr/bin/php admin/tool/oneroster/cli/import.php --file=/path/RO_20260401_B113210000014.zip --commit

HELP;

if ($options['help'] || $options['file'] === '') {
    echo $help;
    exit($options['help'] ? 0 : 1);
}
if ($options['commit'] && $options['dry-run']) {
    cli_error('Choose either --dry-run or --commit.');
}
$path = $options['file'];
if (!is_file($path) || !is_readable($path)) {
    cli_error('Cannot read the file: ' . $path);
}
$departaction = $options['departaction'] !== '' ? $options['departaction'] : null;
if ($departaction !== null && !in_array($departaction, rollover::DEPARTACTIONS, true)) {
    cli_error('--departaction must be one of: ' . implode(', ', rollover::DEPARTACTIONS));
}

\core\session\manager::set_user(get_admin());

$commit = (bool) $options['commit'];
$importer = new importer($path, basename($path), $departaction);
$importid = $importer->execute($commit);
$result = $importer->get_result();
$plan = $importer->get_plan();

cli_heading(get_string($commit ? 'cliimported' : 'clichecked', 'tool_oneroster', $importid));
foreach (plan::ENTITIES as $entity) {
    $parts = [];
    foreach (plan::ACTIONS as $action) {
        $count = $plan->get($entity, $action);
        if ($count) {
            $parts[] = get_string('action_' . $action, 'tool_oneroster') . ' ' . $count;
        }
    }
    mtrace(str_pad(get_string('entity_' . $entity, 'tool_oneroster'), 16) . ': ' . ($parts ? implode(', ', $parts) : '-'));
}
foreach ($plan->get_notices() as $notice) {
    mtrace('! ' . get_string($notice, 'tool_oneroster'));
}
mtrace(get_string('issuecountsvalue', 'tool_oneroster', (object) [
    'errors' => $result->count(validation_result::ERROR),
    'warnings' => $result->count(validation_result::WARNING),
]));
foreach ($result->get_issues() as $issue) {
    if (!$options['verbose'] && $issue['severity'] !== validation_result::ERROR) {
        continue;
    }
    $where = $issue['file'] . ($issue['line'] ? ':' . $issue['line'] : '');
    mtrace(sprintf('[%s] %s %s', $issue['severity'], $where, validation_result::format_issue($issue)));
}

exit($result->is_fatal() ? 2 : 0);
