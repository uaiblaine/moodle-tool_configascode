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
 * A Dashboard file reader whose policy directory a test sets.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode\local;

/**
 * Reads the Dashboard file of a directory the test wrote, instead of the plugin's policy/ directory.
 */
final class testable_dashboard_file extends dashboard_file {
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
}
