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
 * A OneRoster 1.2 CSV package (ZIP) and its manifest.
 *
 * Package rules (OneRoster 1.2 CSV Binding §2-§3.1; V6 p.89 file name, p.92-93 manifest;
 * OneRoster Japan Profile v1.2.1 manifest):
 * - CSV files sit at the ZIP root; manifest.csv is mandatory.
 * - manifest.version 1.0; oneroster.version 1.2_JP (V6) or 1.2 (published Japan Profile).
 * - academicSessions, classes, courses, enrollments, orgs, roles, users must be 'bulk'.
 *   demographics and userProfiles are 'bulk' or 'absent'. A delta package is rejected:
 *   V6 requires bulk for every file it uses (V6 p.92-93), and delta mode is deferred.
 * - The ZIP name RO_YYYYMMDD_<code>.zip is checked as a warning only.
 *
 * Entries are read with ZipArchive::getFromIndex() and never extracted to disk, so a hostile
 * entry name cannot write outside a temporary directory. Only manifest.csv, the required files
 * and userProfiles.csv are read into memory; demographics.csv and files outside the rostering
 * profile are only noted as present. The files read are capped at MAXFILESIZE each and
 * MAXTOTALSIZE together (uncompressed).
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class package {
    /** @var string[] files V6 requires, in import order. */
    public const REQUIRED_FILES = ['academicSessions', 'orgs', 'courses', 'classes', 'users', 'roles', 'enrollments'];
    /** @var string[] files V6 allows as bulk or absent. */
    public const OPTIONAL_FILES = ['userProfiles', 'demographics'];
    /** @var string[] accepted oneroster.version values. */
    public const VERSIONS = ['1.2_JP', '1.2'];
    /** @var int largest uncompressed CSV accepted (bytes); a 5,000-user roster is far below this. */
    public const MAXFILESIZE = 200 * 1024 * 1024;
    /** @var int largest total uncompressed size of the CSV files read from one package (bytes). */
    public const MAXTOTALSIZE = 300 * 1024 * 1024;

    /** @var array<string, string> manifest propertyName => value */
    private array $manifest = [];
    /** @var array<string, string> CSV base name (without .csv) => raw content, for the files that are read */
    private array $contents = [];
    /** @var array<string, bool> CSV base name (without .csv) => true, for every CSV at the ZIP root */
    private array $present = [];
    /** @var array<string, csv_reader|null> parsed readers cache */
    private array $readers = [];
    /** @var string display name of the ZIP */
    private string $filename;
    /** @var string sha1 of the ZIP */
    private string $contenthash;

    /**
     * Open and check a package.
     *
     * @param string $path path of the ZIP on disk
     * @param string $filename original file name (used for the name check and in reports)
     * @param validation_result $result issues are added here
     * @param int $maxtotalsize total uncompressed size cap for the files read (bytes; tests pass a smaller one)
     * @return self|null null when the package cannot be used (a fatal issue was added)
     */
    public static function open(
        string $path,
        string $filename,
        validation_result $result,
        int $maxtotalsize = self::MAXTOTALSIZE
    ): ?self {
        $package = new self();
        $package->filename = $filename;
        $package->contenthash = (string) sha1_file($path);

        if (!preg_match('/^RO_\d{8}_[0-9A-Za-z]+\.zip$/', $filename)) {
            $result->warning('zipname', '', 0, $filename);
        }

        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            $result->fatal('notzip');
            return null;
        }
        $totalsize = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = (string) $stat['name'];
            if (str_ends_with($name, '/')) {
                continue;
            }
            if (str_contains($name, '/') || str_contains($name, '\\')) {
                if (!str_starts_with($name, '__MACOSX/')) {
                    $result->warning('notatroot', '', 0, basename($name));
                }
                continue;
            }
            if (!str_ends_with($name, '.csv')) {
                continue;
            }
            $base = substr($name, 0, -4);
            $package->present[$base] = true;
            if (!in_array($base, self::files_to_read(), true)) {
                // Demographics and non-rostering files are never loaded, only reported as present.
                continue;
            }
            if ($stat['size'] > self::MAXFILESIZE) {
                $result->fatal('filetoolarge', $name);
                $zip->close();
                return null;
            }
            $totalsize += (int) $stat['size'];
            if ($totalsize > $maxtotalsize) {
                $result->fatal('packagetoolarge', '', 0, (int) ceil($maxtotalsize / (1024 * 1024)));
                $zip->close();
                return null;
            }
            $content = $zip->getFromIndex($i);
            if ($content === false) {
                $result->fatal('unreadable', $name);
                $zip->close();
                return null;
            }
            $package->contents[$base] = $content;
        }
        $zip->close();

        if (!isset($package->contents['manifest'])) {
            $result->fatal('nomanifest');
            return null;
        }
        if (!$package->check_manifest($result)) {
            return null;
        }
        return $package;
    }

    /**
     * Base names of the CSV files whose content is read.
     *
     * @return string[]
     */
    private static function files_to_read(): array {
        return array_merge(['manifest', 'userProfiles'], self::REQUIRED_FILES);
    }

    /**
     * Parse and check manifest.csv.
     *
     * @param validation_result $result
     * @return bool false when the package must be rejected
     */
    private function check_manifest(validation_result $result): bool {
        $reader = csv_reader::parse($this->contents['manifest'], 'manifest.csv', $result);
        if (!$reader) {
            return false;
        }
        if (!$reader->has_column('propertyName') || !$reader->has_column('value')) {
            $result->fatal('manifestheader', 'manifest.csv');
            return false;
        }
        foreach ($reader->get_rows() as $row) {
            $this->manifest[trim($row['propertyName'])] = trim($row['value']);
        }

        $ok = true;
        if (($this->manifest['manifest.version'] ?? '') !== '1.0') {
            $result->warning('manifestversion', 'manifest.csv', 0, $this->manifest['manifest.version'] ?? '');
        }
        $version = $this->manifest['oneroster.version'] ?? '';
        if (!in_array($version, self::VERSIONS, true)) {
            $result->fatal('onerosterversion', 'manifest.csv', 0, $version);
            $ok = false;
        } else if ($version === '1.2') {
            $result->notice('version12', 'manifest.csv');
        }

        foreach ($this->manifest as $property => $mode) {
            if (str_starts_with($property, 'file.') && $mode === 'delta') {
                $result->fatal('deltanotsupported', 'manifest.csv', 0, substr($property, 5));
                $ok = false;
            }
        }
        foreach (self::REQUIRED_FILES as $file) {
            $mode = $this->manifest['file.' . $file] ?? '';
            if ($mode === 'delta') {
                continue;
            }
            if ($mode !== 'bulk') {
                $result->fatal('requiredbulk', 'manifest.csv', 0, $file);
                $ok = false;
            } else if (!isset($this->present[$file])) {
                $result->fatal('missingfile', $file . '.csv', 0, $file . '.csv');
                $ok = false;
            }
        }
        foreach (self::OPTIONAL_FILES as $file) {
            $mode = $this->manifest['file.' . $file] ?? 'absent';
            if ($mode === 'bulk' && !isset($this->present[$file])) {
                $result->fatal('missingfile', $file . '.csv', 0, $file . '.csv');
                $ok = false;
            } else if ($mode === 'absent' && isset($this->present[$file])) {
                $result->warning('filenotinmanifest', $file . '.csv', 0, $file . '.csv');
            }
        }
        foreach (array_keys($this->present) as $file) {
            if (
                $file === 'manifest' || in_array($file, self::REQUIRED_FILES, true)
                    || in_array($file, self::OPTIONAL_FILES, true)
            ) {
                continue;
            }
            // Gradebook and resource files are outside the V6 rostering profile.
            $result->notice('fileignored', $file . '.csv', 0, $file . '.csv');
        }
        return $ok;
    }

    /**
     * Manifest properties.
     *
     * @return array<string, string>
     */
    public function get_manifest(): array {
        return $this->manifest;
    }

    /**
     * Whether a data file is in the package.
     *
     * @param string $name base name without .csv, e.g. 'users'
     * @return bool
     */
    public function has_file(string $name): bool {
        return isset($this->present[$name]);
    }

    /**
     * Parsed reader for a data file (cached).
     *
     * @param string $name base name without .csv
     * @param validation_result $result
     * @return csv_reader|null null when absent, unreadable or never read (demographics, non-rostering files)
     */
    public function get_reader(string $name, validation_result $result): ?csv_reader {
        if (!array_key_exists($name, $this->readers)) {
            $this->readers[$name] = isset($this->contents[$name])
                ? csv_reader::parse($this->contents[$name], $name . '.csv', $result)
                : null;
        }
        return $this->readers[$name];
    }

    /**
     * Original file name.
     *
     * @return string
     */
    public function get_filename(): string {
        return $this->filename;
    }

    /**
     * sha1 of the ZIP.
     *
     * @return string
     */
    public function get_contenthash(): string {
        return $this->contenthash;
    }
}
