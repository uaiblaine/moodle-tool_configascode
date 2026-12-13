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
 * Policy synchronisation test double that finishes another node's Dashboard run while the caller waits for the lock.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

/**
 * A policy synchronisation whose lock is granted only after the initial Dashboard was marked applied, as when another
 * node applied it while this one waited.
 */
class dashboard_flag_setting_policy_sync extends testable_policy_sync {
    /**
     * Marks the initial Dashboard applied, then grants the real lock.
     *
     * @param int $timeout Seconds to wait.
     * @return \core\lock\lock|false
     */
    public static function get_sync_lock(int $timeout): \core\lock\lock|false {
        set_config(\tool_configascode\task\apply_initial_dashboard_task::DONE_CONFIG_NAME, 1, 'tool_configascode');
        return parent::get_sync_lock($timeout);
    }
}
