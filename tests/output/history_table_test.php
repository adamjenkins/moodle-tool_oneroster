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

use PHPUnit\Framework\Attributes\CoversClass;
use tool_oneroster\local\plan;
use tool_oneroster\local\validation_result;

/**
 * Tests for the sortable import history table.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(history_table::class)]
final class history_table_test extends \advanced_testcase {
    /**
     * Insert an import row.
     *
     * @param string $filename
     * @param int $added users added
     * @param int $errors errors
     * @param int $time timecreated
     * @param int $userid who ran it
     * @return void
     */
    private function add_import(string $filename, int $added, int $errors, int $time, int $userid): void {
        global $DB;

        $plan = new plan();
        $plan->record('user', 'add', $added);
        $result = new validation_result();
        for ($i = 0; $i < $errors; $i++) {
            $result->error('uuidmissing', 'users.csv', $i + 2);
        }
        $DB->insert_record('tool_oneroster_import', (object) [
            'filename' => $filename,
            'contenthash' => sha1($filename),
            'status' => 'committed',
            'schoolyear' => '2026',
            'summary' => $plan->to_json(),
            'errors' => $result->to_json(),
            'userid' => $userid,
            'timecreated' => $time,
            'timecompleted' => $time,
        ]);
    }

    /**
     * Render the table sorted by one column.
     *
     * @param string $column
     * @param int $order SORT_ASC or SORT_DESC
     * @return string HTML
     */
    private function render_sorted(string $column, int $order): string {
        global $PAGE, $SESSION;

        // Start from no saved preference, then "click" the column header.
        unset($SESSION->flextable['tool_oneroster-history']);
        unset_user_preference('flextable_tool_oneroster-history');
        $_GET['tsort'] = $column;
        $_GET['tdir'] = $order;

        $url = new \moodle_url('/admin/tool/oneroster/history.php');
        $PAGE->set_url($url);
        $PAGE->set_context(\context_system::instance());
        $table = new history_table($url);
        ob_start();
        $table->out(50, false);
        $html = (string) ob_get_clean();
        unset($_GET['tsort'], $_GET['tdir']);
        return $html;
    }

    /**
     * Rows sort by time (default), by a count column and by name; no missing strings.
     *
     * @return void
     */
    public function test_sorting(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $runner = $this->getDataGenerator()->create_user(['firstname' => 'Zoe', 'lastname' => 'Zed']);
        $now = time();
        $this->add_import('RO_A.zip', 5, 0, $now - 300, $runner->id);
        $this->add_import('RO_B.zip', 50, 2, $now - 200, get_admin()->id);
        $this->add_import('RO_C.zip', 1, 7, $now - 100, 0);

        $order = function (string $html): array {
            preg_match_all('/RO_[ABC]\.zip/', $html, $m);
            return $m[0];
        };

        $html = $this->render_sorted('timecreated', SORT_DESC);
        $this->assertSame(['RO_C.zip', 'RO_B.zip', 'RO_A.zip'], $order($html));
        $this->assertStringNotContainsString('[[', $html);
        $this->assertStringContainsString('Zoe Zed', $html);

        $this->assertSame(['RO_B.zip', 'RO_A.zip', 'RO_C.zip'], $order($this->render_sorted('useradd', SORT_DESC)));
        $this->assertSame(['RO_C.zip', 'RO_A.zip', 'RO_B.zip'], $order($this->render_sorted('useradd', SORT_ASC)));
        $this->assertSame(['RO_C.zip', 'RO_B.zip', 'RO_A.zip'], $order($this->render_sorted('errorcount', SORT_DESC)));
        $this->assertSame(['RO_A.zip', 'RO_B.zip', 'RO_C.zip'], $order($this->render_sorted('filename', SORT_ASC)));
    }
}
