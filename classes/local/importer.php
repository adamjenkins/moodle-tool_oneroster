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

use tool_oneroster\event\import_completed;
use tool_oneroster\event\import_failed;
use tool_oneroster\event\import_started;

/**
 * Runs one roster package: validate, then dry run or commit.
 *
 * Order: academicSessions → orgs (categories) → classes (courses) → users → enrollments →
 * departures → archiving (each file after the files it refers to). A commit runs in one
 * database transaction: a package-level failure or exception leaves the site unchanged. Row
 * errors skip the row and are reported; they do not abort the commit.
 *
 * Used by the upload page (index.php → import.php), the CLI and the directory task.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class importer {
    /** @var string path of the ZIP */
    private string $path;
    /** @var string original file name */
    private string $filename;
    /** @var string departure action for this run */
    private string $departaction;
    /** @var validation_result */
    private validation_result $result;
    /** @var plan */
    private plan $plan;

    /**
     * Constructor.
     *
     * @param string $path path of the ZIP on disk
     * @param string $filename original file name
     * @param string|null $departaction suspend | unenrol | none; null = the site setting
     */
    public function __construct(string $path, string $filename, ?string $departaction = null) {
        $this->path = $path;
        $this->filename = $filename;
        $departaction = $departaction ?? (string) get_config('tool_oneroster', 'departaction');
        $this->departaction = in_array($departaction, rollover::DEPARTACTIONS, true) ? $departaction : 'suspend';
        $this->result = new validation_result();
        $this->plan = new plan();
    }

    /**
     * Validate and run the package.
     *
     * @param bool $commit false = dry run (nothing is written except the history row)
     * @param int|null $importid existing tool_oneroster_import row to update (the confirmed dry run)
     * @param int|null $userid who runs it (default: current user)
     * @return int tool_oneroster_import.id
     */
    public function execute(bool $commit, ?int $importid = null, ?int $userid = null): int {
        global $DB, $USER;

        \core_php_time_limit::raise();
        raise_memory_limit(MEMORY_EXTRA);

        $this->result = new validation_result();
        $this->plan = new plan();
        $this->plan->set_departaction($this->departaction);
        $contenthash = (string) sha1_file($this->path);

        if ($importid) {
            if ($commit) {
                self::claim_for_commit($importid);
            }
            $record = $DB->get_record('tool_oneroster_import', ['id' => $importid], '*', MUST_EXIST);
        } else {
            $record = (object) [
                'filename' => \core_text::substr($this->filename, 0, 255),
                'contenthash' => $contenthash,
                'status' => 'validated',
                'userid' => $userid ?? (int) $USER->id,
                'timecreated' => time(),
            ];
            $record->id = $DB->insert_record('tool_oneroster_import', $record);
        }
        $importid = (int) $record->id;
        if ($commit) {
            import_started::create_from_import($importid, $this->filename)->trigger();
        }

        $package = package::open($this->path, $this->filename, $this->result);
        $roster = $package ? (new validator($package, $this->result))->validate() : null;

        if ($roster !== null) {
            $record->schoolyear = $roster->schoolyear;
            $transaction = $commit ? $DB->start_delegated_transaction() : null;
            try {
                $this->run($roster, $commit, $importid);
                if ($transaction) {
                    $transaction->allow_commit();
                }
            } catch (\Throwable $e) {
                if ($transaction) {
                    try {
                        $transaction->rollback($e);
                    } catch (\Throwable $rethrown) {
                        // Rollback rethrows the exception; it is recorded below.
                        unset($rethrown);
                    }
                }
                debugging('tool_oneroster import failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
                $code = ($e instanceof \moodle_exception) ? $e->errorcode : get_class($e);
                $this->result->fatal('exception', '', 0, $code);
                // Counts from a rolled-back run would describe changes that did not happen.
                $this->plan = new plan();
                $this->plan->set_departaction($this->departaction);
            }
        }

        $failed = $this->result->is_fatal();
        $record->status = $failed ? 'failed' : ($commit ? 'committed' : 'validated');
        $record->summary = $this->plan->to_json();
        $record->errors = $this->result->to_json();
        $record->contenthash = $contenthash;
        if ($commit || $failed) {
            $record->timecompleted = time();
        }
        $DB->update_record('tool_oneroster_import', $record);

        if ($commit) {
            if ($failed) {
                import_failed::create_from_import($importid, $this->filename)->trigger();
            } else {
                import_completed::create_from_import($importid, $this->filename)->trigger();
            }
        }
        return $importid;
    }

    /**
     * Mark a checked import as being committed, so a double submit or a second administrator
     * cannot commit it again at the same time.
     *
     * Under a lock, the row must still be 'validated'; it becomes 'committing' until execute()
     * writes the outcome ('committed' or 'failed').
     *
     * @param int $importid
     * @return void
     * @throws \moodle_exception error:notconfirmable when it was already committed, failed or is running
     */
    private static function claim_for_commit(int $importid): void {
        global $DB;

        $factory = \core\lock\lock_config::get_lock_factory('tool_oneroster');
        $lock = $factory->get_lock('import' . $importid, 10);
        if (!$lock) {
            throw new \moodle_exception('error:notconfirmable', 'tool_oneroster');
        }
        try {
            $status = $DB->get_field('tool_oneroster_import', 'status', ['id' => $importid], MUST_EXIST);
            if ($status !== 'validated') {
                throw new \moodle_exception('error:notconfirmable', 'tool_oneroster');
            }
            $DB->set_field('tool_oneroster_import', 'status', 'committing', ['id' => $importid]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Run the mappers.
     *
     * @param roster $roster
     * @param bool $commit
     * @param int $importid
     * @return void
     */
    private function run(roster $roster, bool $commit, int $importid): void {
        $bridge = new identity_bridge();
        $args = [$roster, $this->plan, $this->result, $bridge, $commit, $importid];

        $orgmap = (new org_mapper(...$args))->apply();
        $classmap = (new course_mapper(...$args))->apply($orgmap);
        $usermapper = new user_mapper(...$args);
        $usermap = $usermapper->apply($orgmap);
        (new enrolment_mapper(...$args))->apply($classmap, $usermap, $usermapper->get_protected_userids());
        $rollover = new rollover(...$args);
        $rollover->apply_departures($usermap, $this->departaction);
        $rollover->archive_previous_years();
    }

    /**
     * Issues of the last run.
     *
     * @return validation_result
     */
    public function get_result(): validation_result {
        return $this->result;
    }

    /**
     * Counts of the last run.
     *
     * @return plan
     */
    public function get_plan(): plan {
        return $this->plan;
    }
}
