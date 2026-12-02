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
 * The real policy synchronisation with only the name of the bootstrap constant replaced.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

/**
 * Reads the bootstrap question through the real code, from a constant the test names.
 */
class constant_named_policy_sync extends policy_sync {
    /** @var string The constant name the bootstrap question reads. */
    public static string $constant = '';

    /**
     * Answers the constant name from the test.
     *
     * @return string
     */
    protected static function bootstrap_constant(): string {
        return self::$constant;
    }
}
