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
 * Scheduled plugin allowlist enforcement task.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode\task;

/**
 * Enforces the configured plugin allowlist and denylist.
 */
class enforce_plugin_allowlist_task extends \core\task\scheduled_task {
    /**
     * Return the task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('enforce_plugin_allowlist_task', 'tool_configascode');
    }

    /**
     * Enforce the plugin allowlist and denylist, unless the task is disabled in the plugin settings.
     *
     * When this node's policy forces either list, the lists come from the node, not the database: the task then
     * changes plugins only where the policy synchronisation would write
     * ({@see \tool_configascode\policy_sync::environment_refusal_reason()}), so a node with a missing, invalid or
     * other ENV than the accepted one changes nothing. Lists kept only in the database are the same on every node
     * and need no such guard.
     *
     * @return void
     */
    public function execute(): void {
        if ((string)get_config('tool_configascode', 'enforce_plugin_allowlist_task_enabled') === '0') {
            self::log('Allowlist enforcement skipped: the scheduled task is disabled in plugin settings.');
            return;
        }
        if (\tool_configascode\plugin_allowlist::lists_forced_here()) {
            $sync = $this->get_policy_sync_class();
            $refusal = $sync::environment_refusal_reason();
            if ($refusal !== null) {
                self::log(get_string('allowlistrefused', 'tool_configascode', $refusal));
                return;
            }
        }

        \tool_configascode\plugin_allowlist::set_logger([self::class, 'log']);
        try {
            \tool_configascode\plugin_allowlist::enforce();
        } finally {
            \tool_configascode\plugin_allowlist::set_logger(null);
        }
    }

    /**
     * The synchronisation class whose environment decision the task follows; a seam, since its bootstrap reading
     * depends on config.php.
     *
     * @return string A class name of policy_sync or a subclass.
     */
    protected function get_policy_sync_class(): string {
        return \tool_configascode\policy_sync::class;
    }

    /**
     * Write a timestamped task log message.
     *
     * @param string $message The message to write.
     * @return void
     */
    public static function log(string $message): void {
        mtrace(date("H:i:s") . ' ' . $message);
    }
}
