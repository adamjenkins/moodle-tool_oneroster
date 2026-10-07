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
 * Collected validation and import issues for one roster package.
 *
 * Issues never carry names, UUIDs or other personal values: only the file, the CSV row
 * number, a code and (for non-personal fields such as a grade code) the offending value.
 * The admin finds the row in the package. Students are children: privacy by default.
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class validation_result {
    /** @var string Blocks the row (or, when fatal, the whole package). */
    public const ERROR = 'error';
    /** @var string Imported anyway, the admin should look. */
    public const WARNING = 'warning';
    /** @var string Information only. */
    public const NOTICE = 'notice';
    /** @var int Issues kept in detail; the counts always cover every issue. */
    public const MAXSTORED = 1000;

    /** @var array[] issues, each ['severity', 'code', 'file', 'line', 'a'] */
    private array $issues = [];
    /** @var array<string, int> counts per severity */
    private array $counts = [self::ERROR => 0, self::WARNING => 0, self::NOTICE => 0];
    /** @var bool true once a package-level error was found */
    private bool $fatal = false;

    /**
     * Add an issue.
     *
     * @param string $severity one of the class constants
     * @param string $code issue code; the lang string is 'issue_<code>'
     * @param string $file CSV file name, '' for package-level issues
     * @param int $line CSV row number (header = 1), 0 when not row-specific
     * @param string|int|null $a non-personal value for the lang string
     * @return void
     */
    public function add(string $severity, string $code, string $file = '', int $line = 0, string|int|null $a = null): void {
        $this->counts[$severity]++;
        if (count($this->issues) < self::MAXSTORED) {
            $this->issues[] = [
                'severity' => $severity,
                'code' => $code,
                'file' => $file,
                'line' => $line,
                'a' => $a,
            ];
        }
    }

    /**
     * Add a row-level error (the row is skipped).
     *
     * @param string $code
     * @param string $file
     * @param int $line
     * @param string|int|null $a
     * @return void
     */
    public function error(string $code, string $file = '', int $line = 0, string|int|null $a = null): void {
        $this->add(self::ERROR, $code, $file, $line, $a);
    }

    /**
     * Add a package-level error: nothing in the package will be imported.
     *
     * @param string $code
     * @param string $file
     * @param int $line
     * @param string|int|null $a
     * @return void
     */
    public function fatal(string $code, string $file = '', int $line = 0, string|int|null $a = null): void {
        $this->fatal = true;
        $this->add(self::ERROR, $code, $file, $line, $a);
    }

    /**
     * Add a warning.
     *
     * @param string $code
     * @param string $file
     * @param int $line
     * @param string|int|null $a
     * @return void
     */
    public function warning(string $code, string $file = '', int $line = 0, string|int|null $a = null): void {
        $this->add(self::WARNING, $code, $file, $line, $a);
    }

    /**
     * Add a notice.
     *
     * @param string $code
     * @param string $file
     * @param int $line
     * @param string|int|null $a
     * @return void
     */
    public function notice(string $code, string $file = '', int $line = 0, string|int|null $a = null): void {
        $this->add(self::NOTICE, $code, $file, $line, $a);
    }

    /**
     * Whether a package-level error stops the import.
     *
     * @return bool
     */
    public function is_fatal(): bool {
        return $this->fatal;
    }

    /**
     * Number of issues of a severity.
     *
     * @param string $severity
     * @return int
     */
    public function count(string $severity): int {
        return $this->counts[$severity] ?? 0;
    }

    /**
     * The stored issues (at most MAXSTORED).
     *
     * @return array[]
     */
    public function get_issues(): array {
        return $this->issues;
    }

    /**
     * Whether an issue with this code was recorded (and stored).
     *
     * @param string $code
     * @return bool
     */
    public function has_code(string $code): bool {
        foreach ($this->issues as $issue) {
            if ($issue['code'] === $code) {
                return true;
            }
        }
        return false;
    }

    /**
     * Serialise for tool_oneroster_import.errors.
     *
     * @return string JSON
     */
    public function to_json(): string {
        return json_encode([
            'fatal' => $this->fatal,
            'counts' => $this->counts,
            'issues' => $this->issues,
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Rebuild from tool_oneroster_import.errors.
     *
     * @param string|null $json
     * @return self
     */
    public static function from_json(?string $json): self {
        $result = new self();
        $data = $json ? json_decode($json, true) : null;
        if (!is_array($data)) {
            return $result;
        }
        $result->fatal = !empty($data['fatal']);
        foreach ([self::ERROR, self::WARNING, self::NOTICE] as $severity) {
            $result->counts[$severity] = (int) ($data['counts'][$severity] ?? 0);
        }
        $result->issues = is_array($data['issues'] ?? null) ? $data['issues'] : [];
        return $result;
    }

    /**
     * Human-readable message for one issue (plain text; escape at the output sink).
     *
     * @param array $issue one element of get_issues()
     * @return string
     */
    public static function format_issue(array $issue): string {
        $key = 'issue_' . $issue['code'];
        if (!get_string_manager()->string_exists($key, 'tool_oneroster')) {
            return (string) $issue['code'];
        }
        return get_string($key, 'tool_oneroster', $issue['a'] ?? null);
    }
}
