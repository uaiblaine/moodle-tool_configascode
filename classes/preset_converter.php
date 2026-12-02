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
 * Preset converter to transform Moodle admin presets to configascode policy files.
 *
 * Handles file validation, path normalization, and orchestration of the conversion
 * process by delegating XML parsing to presetshelper.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// We disable the warning for invalid tags in commments so we can add
// phpmd @SuppressWarnings tags to the docblocks without triggering a warning
// in the Moodle codebase which does not use those tags.
// phpcs:disable moodle.Commenting.ValidTags.Invalid

namespace tool_configascode;

/**
 * Preset converter class.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preset_converter {
    /** @var string Path to source preset file. */
    private string $sourcefile;

    /** @var string Target environment name. */
    private string $environment;

    /** @var string Path to target policy file. */
    private string $targetfile;

    /** @var bool Whether to replace existing policy file. */
    private bool $replace;

    /**
     * Constructor.
     *
     * @param string $sourcefile Path to source preset file (absolute or relative to Moodle root).
     * @param string $environment Environment name (e.g., 'PROD', 'DEV').
     * @param string $targetfile Path to target policy file.
     * @param bool $replace Whether to replace existing policy file.
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
     */
    public function __construct(
        string $sourcefile,
        string $environment,
        string $targetfile,
        bool $replace = false
    ) {
        $this->sourcefile = $sourcefile;
        $this->environment = $environment;
        $this->targetfile = $targetfile;
        $this->replace = $replace;
    }

    /**
     * Normalize source file path.
     *
     * A path readable as given (absolute, or relative to the current directory) is returned with its separators
     * normalised; any other relative path is resolved against $moodleroot. The result may still be unreadable:
     * validate() reports that.
     *
     * @param string $sourceinput Raw source file path from CLI argument.
     * @param string $moodleroot Moodle root directory path.
     * @return string Path to read the preset from.
     */
    public static function normalize_source_path(string $sourceinput, string $moodleroot): string {
        $sourcefile = $sourceinput;

        // Normalize directory separators for current OS.
        $sourcefile = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $sourcefile);

        // Collapse doubled separators.
        $sourcefile = str_replace(DIRECTORY_SEPARATOR . DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR, $sourcefile);

        if (is_readable($sourcefile)) {
            return $sourcefile;
        }

        // If the path is absolute (starts with separator), we already tried it and it failed.
        if (strpos($sourcefile, DIRECTORY_SEPARATOR) === 0) {
            return $sourcefile;
        }

        $sourcefile = ltrim($sourceinput, DIRECTORY_SEPARATOR);
        $sourcefile = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $sourcefile);
        $sourcefile = $moodleroot . DIRECTORY_SEPARATOR . $sourcefile;

        return $sourcefile;
    }

    /**
     * Why an --env value cannot name the policy to generate, or null when it can.
     *
     * An empty value, and one that only normalises to 'default' because it is malformed or unsafe ('qa.eu',
     * 'prod;x', 'common'), would otherwise write policy/default.php without saying so.
     *
     * @param string $env The raw --env value.
     * @return ?string The error to print, or null.
     */
    public static function environment_option_error(string $env): ?string {
        if (trim($env) === '') {
            return 'The --env option must not be empty.';
        }
        if (helper::is_fallback_environment($env)) {
            return "The --env value '" . preg_replace('/[^\x20-\x7E]/', '?', $env) . "' is not a valid environment name, "
                . "so it would replace policy/default.php. Use a name of letters, digits, '_' and '-', or 'default'.";
        }
        return null;
    }

    /**
     * Validate the conversion parameters.
     *
     * @return array Associative array with 'valid' (bool) and 'error' (string|null).
     */
    public function validate(): array {
        if (!is_readable($this->sourcefile)) {
            return [
                'valid' => false,
                'error' => "The source preset file is not readable: {$this->sourcefile}",
            ];
        }

        if (empty($this->environment)) {
            return [
                'valid' => false,
                'error' => 'The environment must not be empty.',
            ];
        }

        // Every policy includes common.php: generating it would replace what all of them share.
        if (strtolower($this->environment) === 'common' || basename($this->targetfile) === 'common.php') {
            return [
                'valid' => false,
                'error' => 'The common policy is shared by every environment and cannot be generated from a preset.',
            ];
        }

        if (file_exists($this->targetfile) && !$this->replace) {
            return [
                'valid' => false,
                'error' => "The policy file for the environment '{$this->environment}' already exists at: {$this->targetfile}",
            ];
        }

        return ['valid' => true, 'error' => null];
    }

    /**
     * Execute the conversion.
     *
     * The policy is written to a temporary file beside the target, readable by owner and group only
     * (the target's own group and mode, without execute or world-write bits, when it exists), and renamed over
     * the target, so a request never includes a half-written policy.
     *
     * @return array Associative array with 'success' (bool), 'message' (string), 'file' (string|null),
     *     'skipped' (string[], what the preset held that the policy does not) and 'warnings' (string[], what
     *     the administrator should check about the file's ownership).
     */
    public function convert(): array {
        $validation = $this->validate();
        if (!$validation['valid']) {
            return [
                'success' => false,
                'message' => $validation['error'],
                'file' => null,
                'skipped' => [],
                'warnings' => [],
            ];
        }

        try {
            $helper = new presetshelper($this->sourcefile);
            $policy = $helper->get_policy_content();

            $warnings = self::write_atomically($this->targetfile, $policy);
            if ($warnings === null) {
                return [
                    'success' => false,
                    'message' => "Failed to write the policy file to: {$this->targetfile}",
                    'file' => null,
                    'skipped' => $helper->get_messages(),
                    'warnings' => [],
                ];
            }

            $action = $this->replace ? 'replaced' : 'created';
            return [
                'success' => true,
                'message' => "The policy file has been {$action} at: {$this->targetfile}",
                'file' => $this->targetfile,
                'skipped' => $helper->get_messages(),
                'warnings' => $warnings,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Conversion error: ' . $e->getMessage(),
                'file' => null,
                'skipped' => [],
                'warnings' => [],
            ];
        }
    }

    /**
     * Writes a file through a temporary file in the same directory and a rename.
     *
     * The temporary file is created under umask 0137, so it is never readable by others, even for an instant.
     * When the target exists its group and permission bits are copied onto the temporary file before the
     * rename (the web server's group must keep reading the policy), masked with 0664: a policy is never
     * executable or writable by every user; otherwise the file is 0640. A failure of the copy does not stop
     * the write: it is reported in the warnings, as is the mode the file ended with.
     *
     * @param string $target Target path.
     * @param string $content File content.
     * @return ?string[] Null when the write failed (the temporary file is removed), else the warnings:
     *     what could not be carried over, and a reminder that the web server's user must read the file.
     */
    private static function write_atomically(string $target, string $content): ?array {
        $temporary = dirname($target) . DIRECTORY_SEPARATOR . '.' . basename($target) . '.' . bin2hex(random_bytes(6)) . '.tmp';
        $warnings = [];
        $previousumask = umask(0137);
        try {
            $written = file_put_contents($temporary, $content, LOCK_EX) === strlen($content);
            if ($written) {
                $warnings = static::copy_target_ownership($target, $temporary);
                $written = rename($temporary, $target);
            }
        } finally {
            umask($previousumask);
        }
        if (!$written) {
            if (file_exists($temporary)) {
                unlink($temporary);
            }
            return null;
        }
        if (!is_readable($target)) {
            $warnings[] = "The process cannot read {$target} itself.";
        }
        clearstatcache(true, $target);
        $mode = fileperms($target) & 0777;
        $warnings[] = "Check that the web server user can read {$target}: its mode is " . sprintf('%04o', $mode)
            . (($mode & 0004) ? ', so every local user can read it.' : ', readable by its owner and group only.');
        return $warnings;
    }

    /**
     * Gives the temporary file the group and permission bits of the file it will replace.
     *
     * @param string $target The file about to be replaced.
     * @param string $temporary The temporary file.
     * @return string[] Warnings for what could not be copied; none when the target does not exist yet.
     */
    protected static function copy_target_ownership(string $target, string $temporary): array {
        $warnings = [];
        $stat = @stat($target);
        if ($stat === false) {
            return $warnings;
        }
        if (!static::change_group($temporary, $stat['gid'])) {
            $warnings[] = "The group of {$target} could not be kept.";
        }
        if (!@chmod($temporary, $stat['mode'] & 0664)) {
            $warnings[] = "The permissions of {$target} could not be kept.";
        }
        return $warnings;
    }

    /**
     * Gives a file another group; a seam so a test can see the group asked for without a second group.
     *
     * @param string $path File to change.
     * @param int $gid Group id to give it.
     * @return bool Whether the group was changed.
     */
    protected static function change_group(string $path, int $gid): bool {
        return @chgrp($path, $gid);
    }
}
