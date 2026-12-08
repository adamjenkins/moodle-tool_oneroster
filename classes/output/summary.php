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

namespace tool_oneroster\output;

use renderable;
use renderer_base;
use templatable;
use tool_oneroster\local\plan;
use tool_oneroster\local\validation_result;

/**
 * Summary of one import (dry run or commit): counts, notices and issues.
 *
 * The two tables rendered from this data are deliberately not sortable: the counts table is a
 * fixed matrix (what kind of record × what happens to it), and the issues table lists issues in
 * file and row order, which is the order the administrator works through the package in. The
 * import history (history_table) is sortable.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class summary implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param \stdClass $import tool_oneroster_import row
     */
    public function __construct(
        /** @var \stdClass tool_oneroster_import row */
        protected \stdClass $import,
    ) {
    }

    /**
     * Data for templates tool_oneroster/summary and tool_oneroster/errors.
     *
     * Every string is plain text; Mustache escapes it.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $plan = plan::from_json($this->import->summary);
        $result = validation_result::from_json($this->import->errors);

        $rows = [];
        foreach (plan::ENTITIES as $entity) {
            $cells = [];
            foreach (plan::ACTIONS as $action) {
                $cells[] = ['value' => $plan->get($entity, $action)];
            }
            $rows[] = ['label' => get_string('entity_' . $entity, 'tool_oneroster'), 'cells' => $cells];
        }
        $headers = [];
        foreach (plan::ACTIONS as $action) {
            $headers[] = ['label' => get_string('action_' . $action, 'tool_oneroster')];
        }

        $notices = [];
        foreach ($plan->get_notices() as $key) {
            $notices[] = ['text' => get_string($key, 'tool_oneroster')];
        }

        $issues = [];
        foreach ($result->get_issues() as $issue) {
            $issues[] = [
                'severity' => get_string('severity_' . $issue['severity'], 'tool_oneroster'),
                'iserror' => $issue['severity'] === validation_result::ERROR,
                'iswarning' => $issue['severity'] === validation_result::WARNING,
                'file' => $issue['file'],
                'line' => $issue['line'] ?: '',
                'message' => validation_result::format_issue($issue),
            ];
        }
        $total = $result->count(validation_result::ERROR) + $result->count(validation_result::WARNING)
            + $result->count(validation_result::NOTICE);

        $departaction = $plan->get_departaction();
        return [
            'id' => (int) $this->import->id,
            'filename' => $this->import->filename,
            'status' => get_string('status_' . $this->import->status, 'tool_oneroster'),
            'iscommitted' => $this->import->status === 'committed',
            'isfailed' => $this->import->status === 'failed',
            'isvalidated' => $this->import->status === 'validated',
            'schoolyear' => (string) ($this->import->schoolyear ?? ''),
            'timecreated' => userdate($this->import->timecreated),
            'departaction' => $departaction !== '' ? get_string('departaction_' . $departaction, 'tool_oneroster') : '',
            'headers' => $headers,
            'rows' => $rows,
            'notices' => $notices,
            'hasnotices' => !empty($notices),
            'errorcount' => $result->count(validation_result::ERROR),
            'warningcount' => $result->count(validation_result::WARNING),
            'noticecount' => $result->count(validation_result::NOTICE),
            'issues' => $issues,
            'hasissues' => !empty($issues),
            'truncated' => $total > count($issues),
            'shown' => count($issues),
            'total' => $total,
        ];
    }
}
