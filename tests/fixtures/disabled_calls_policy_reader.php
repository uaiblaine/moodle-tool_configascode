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
 * A policy reader on a server whose disable_functions lists getenv and intval.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode\local;

/**
 * Reads the policy files of a directory the test wrote, as a server that disables two of the calls a contained line
 * may make. PHP_INI_SYSTEM keeps a test from disabling a function itself; that a disabled one is undefined is
 * {@see \tool_configascode\local\policy_reader_test::test_a_disabled_function_does_not_run()}.
 */
final class disabled_calls_policy_reader extends policy_reader {
    /** @var string[] The functions this server disables. */
    public const DISABLED = ['getenv', 'intval'];

    /** @var string The directory to read. */
    public string $directory = '';

    /**
     * Returns the test's directory.
     *
     * @return string
     */
    protected function policy_directory(): string {
        return $this->directory;
    }

    /**
     * Whether a function runs, on a server that disables those of DISABLED.
     *
     * @param string $name Function name, lower case.
     * @return bool
     */
    protected static function function_runs(string $name): bool {
        return !in_array($name, self::DISABLED, true) && parent::function_runs($name);
    }
}
