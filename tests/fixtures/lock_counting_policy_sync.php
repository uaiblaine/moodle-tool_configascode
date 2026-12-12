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
 * Policy synchronisation test double that counts the requests for its lock.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

/**
 * A policy synchronisation that counts the requests for its lock, so a test can show a run that never asked for it.
 */
class lock_counting_policy_sync extends testable_policy_sync {
    /** @var int How many times the lock was asked for. */
    public static int $locks = 0;

    /**
     * Counts the request, then takes the lock as the synchronisation does.
     *
     * @param int $timeout Seconds to wait for the lock.
     * @return \core\lock\lock|false
     */
    public static function get_sync_lock(int $timeout): \core\lock\lock|false {
        self::$locks++;
        return parent::get_sync_lock($timeout);
    }
}
