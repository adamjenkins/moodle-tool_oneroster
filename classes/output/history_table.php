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

use tool_oneroster\local\plan;
use tool_oneroster\local\validation_result;

/**
 * The import history: one row per roster package checked or imported, sortable on every data column.
 *
 * Time, file, status, academic year and "run by" sort in SQL. The counts live in the JSON columns
 * summary and errors, so sorting by a count reads only those two columns of every row, sorts the
 * ids in PHP and then loads the rows of the requested page.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class history_table extends \core_table\sql_table {
    /** @var string[] columns computed from the JSON columns */
    public const COUNTCOLUMNS = ['useradd', 'userupdate', 'userdepart', 'errorcount', 'warningcount'];

    /** @var array<string, string> SQL parts set in the constructor */
    private array $parts;

    /**
     * Constructor.
     *
     * @param \moodle_url $baseurl
     */
    public function __construct(\moodle_url $baseurl) {
        parent::__construct('tool_oneroster-history');

        $columns = ['timecreated', 'filename', 'status', 'schoolyear', 'fullname'];
        $headers = [
            get_string('timecreated', 'tool_oneroster'),
            get_string('file', 'tool_oneroster'),
            get_string('status', 'tool_oneroster'),
            get_string('schoolyear', 'tool_oneroster'),
            get_string('importedby', 'tool_oneroster'),
        ];
        foreach (self::COUNTCOLUMNS as $column) {
            $columns[] = $column;
            $headers[] = get_string('history_' . $column, 'tool_oneroster');
        }
        $columns[] = 'actions';
        $headers[] = get_string('actions');
        $this->define_columns($columns);
        $this->define_headers($headers);
        $this->define_baseurl($baseurl);
        $this->sortable(true, 'timecreated', SORT_DESC);
        $this->no_sorting('actions');
        $this->collapsible(false);
        $this->useridfield = 'userid';
        $this->set_attribute('class', 'generaltable table-sm');

        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', true)->selects;
        $this->parts = [
            'fields' => 'i.id, i.filename, i.status, i.schoolyear, i.summary, i.errors, i.userid, i.timecreated' . $namefields,
            'from' => '{tool_oneroster_import} i LEFT JOIN {user} u ON u.id = i.userid',
            'where' => '1 = 1',
        ];
        $this->set_sql($this->parts['fields'], $this->parts['from'], $this->parts['where']);
    }

    /**
     * Load the page of rows; counts are sorted in PHP because they are not SQL columns.
     *
     * @param int $pagesize
     * @param bool $useinitialsbar
     * @return void
     */
    public function query_db($pagesize, $useinitialsbar = true) {
        global $DB;

        $sortcolumns = $this->get_sort_columns();
        $first = array_key_first($sortcolumns);
        if ($first === null || !in_array($first, self::COUNTCOLUMNS, true)) {
            parent::query_db($pagesize, false);
            return;
        }

        $total = $DB->count_records('tool_oneroster_import');
        $this->pagesize($pagesize, $total);
        $keys = [];
        $rs = $DB->get_recordset('tool_oneroster_import', null, 'id DESC', 'id, summary, errors');
        foreach ($rs as $row) {
            $keys[(int) $row->id] = self::counts($row)[$first];
        }
        $rs->close();
        $direction = (int) $sortcolumns[$first] === SORT_DESC ? -1 : 1;
        $ids = array_keys($keys);
        usort($ids, fn(int $a, int $b) => ($direction * ($keys[$a] <=> $keys[$b])) ?: ($b <=> $a));
        $ids = array_slice($ids, (int) $this->get_page_start(), (int) $this->get_page_size() ?: null);

        $this->rawdata = [];
        if (!$ids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql(
            "SELECT {$this->parts['fields']} FROM {$this->parts['from']} WHERE i.id $insql",
            $params
        );
        foreach ($ids as $id) {
            if (isset($rows[$id])) {
                $this->rawdata[$id] = $rows[$id];
            }
        }
    }

    /**
     * User and issue counts of one import row.
     *
     * @param \stdClass $row with summary and errors
     * @return array<string, int> keyed by the count column names
     */
    public static function counts(\stdClass $row): array {
        $plan = plan::from_json($row->summary);
        $result = validation_result::from_json($row->errors);
        return [
            'useradd' => $plan->get('user', 'add'),
            'userupdate' => $plan->get('user', 'update'),
            'userdepart' => $plan->get('user', 'depart'),
            'errorcount' => $result->count(validation_result::ERROR),
            'warningcount' => $result->count(validation_result::WARNING),
        ];
    }

    /**
     * Time column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_timecreated($row) {
        return s(userdate($row->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')));
    }

    /**
     * File column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_filename($row) {
        return s($row->filename);
    }

    /**
     * Status column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_status($row) {
        $key = 'status_' . $row->status;
        if (!get_string_manager()->string_exists($key, 'tool_oneroster')) {
            return s($row->status);
        }
        return s(get_string($key, 'tool_oneroster'));
    }

    /**
     * Academic year column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_schoolyear($row) {
        return s((string) ($row->schoolyear ?? ''));
    }

    /**
     * Who ran the import ('-' when anonymised or deleted).
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_fullname($row) {
        if (empty($row->userid) || !isset($row->firstname)) {
            return '-';
        }
        return s(fullname($row, has_capability('moodle/site:viewfullnames', $this->get_context())));
    }

    /**
     * Count columns.
     *
     * @param string $column
     * @param \stdClass $row
     * @return string|null
     */
    public function other_cols($column, $row) {
        if (in_array($column, self::COUNTCOLUMNS, true)) {
            return (string) self::counts($row)[$column];
        }
        return null;
    }

    /**
     * Link to the import report.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_actions($row) {
        return \html_writer::link(
            new \moodle_url('/admin/tool/oneroster/history.php', ['id' => $row->id]),
            get_string('view', 'tool_oneroster')
        );
    }
}
