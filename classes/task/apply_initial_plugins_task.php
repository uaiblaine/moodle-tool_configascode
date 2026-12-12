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

namespace tool_configascode\task;

use tool_configascode\local\declared_policy;
use tool_configascode\local\initial_plugin_lists;
use tool_configascode\local\policy_reader;
use tool_configascode\plugin_allowlist;
use tool_configascode\presetshelper;

/**
 * Applies the initial plugin lists once, at the first cron after the site was installed.
 *
 * Queued only by {@see \xmldb_tool_configascode_install()} while the site itself is being installed: the plugin types
 * installed after this tool (themes, local plugins, cache stores, ...) do not exist yet when its install step runs, and
 * core writes the settings' defaults after every plugin is installed. The lists come from the initial files of the
 * accepted environment, read as text ({@see initial_plugin_lists}), and go through the allowlist's own engine
 * ({@see plugin_allowlist::apply_lists()}): the same parsing, protections and skipped types as the hourly task.
 *
 * Runs on any node, possibly a new cron container: the decision reads only shared state, the accepted environment and
 * the done flag {@see self::DONE_CONFIG_NAME} in the database, asked again under the synchronisation's lock, and a run
 * after the flag is set costs a query. A refusal (an environment the synchronisation refuses, the lock held elsewhere)
 * ends the run without throwing, says why in the task log and queues the next try {@see self::RETRY_DELAY} later: the
 * environment is usually accepted after the install, by cli/acceptenvironment.php, which brings the waiting run forward
 * ({@see self::bring_forward()}).
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class apply_initial_plugins_task extends \core\task\adhoc_task {
    /** The setting of this plugin that records when the initial lists were applied; set once, never cleared. */
    public const DONE_CONFIG_NAME = 'initialpluginsapplied';

    /** Seconds before a refused run is tried again. */
    public const RETRY_DELAY = 3600;

    /** Seconds to wait for the synchronisation's lock. */
    private const LOCK_TIMEOUT = 10;

    /**
     * Return the task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('apply_initial_plugins_task', 'tool_configascode');
    }

    /**
     * Applies the initial lists unless they were applied already, on a node whose environment is the accepted one.
     *
     * @return void
     */
    public function execute(): void {
        if ($this->is_testing_site()) {
            self::log('Initial plugin lists not applied: a test site loads no environment policy.');
            return;
        }
        if (self::is_done()) {
            self::log('Initial plugin lists already applied.');
            return;
        }
        $sync = $this->get_policy_sync_class();
        $refusal = $sync::environment_refusal_reason();
        if ($refusal !== null) {
            $this->wait($refusal);
            return;
        }
        $lock = $sync::get_sync_lock(self::LOCK_TIMEOUT);
        if (!$lock) {
            $this->wait(get_string('syncrefused_locked', 'tool_configascode'));
            return;
        }
        try {
            if (self::is_done()) {
                self::log('Initial plugin lists already applied.');
                return;
            }
            $refusal = $sync::environment_refusal_reason();
            if ($refusal !== null) {
                $this->wait($refusal);
                return;
            }
            $this->apply((string)declared_policy::get_environment());
            set_config(self::DONE_CONFIG_NAME, time(), 'tool_configascode');
        } finally {
            $lock->release();
        }
    }

    /**
     * Reads the lists of an environment and applies each one that could be read whole.
     *
     * @param string $environment The accepted environment.
     * @return void
     */
    private function apply(string $environment): void {
        $files = $this->get_policy_reader()->read($environment)['files'];
        $lists = initial_plugin_lists::resolve($files['commoninitial'], $files['envinitial']);
        foreach ($lists as $list => $resolved) {
            foreach ($resolved['unread'] as $line) {
                self::log(get_string('initialpluginsunread', 'tool_configascode', [
                    'list' => policy_reader::INITIAL_LISTS[$list],
                    'file' => $resolved['file'],
                    'line' => $line['line'],
                ]));
            }
        }
        $allow = $lists['allowlist']['entries'] ?? [];
        $deny = $lists['denylist']['entries'] ?? [];
        if ($allow === [] && $deny === []) {
            self::log('No initial plugin list to apply.');
            return;
        }
        plugin_allowlist::set_logger([self::class, 'log']);
        try {
            plugin_allowlist::apply_lists(implode("\n", $allow), implode("\n", $deny));
        } finally {
            plugin_allowlist::set_logger(null);
        }
    }

    /**
     * Moves a waiting run to now, so the lists follow the acceptance of the environment at the next cron instead of
     * {@see self::RETRY_DELAY} later.
     *
     * Only reschedules a run the install queued: a site installed before this task existed, or whose lists were applied,
     * gets none. Called by {@see \tool_configascode\policy_sync::accept_environment()}.
     *
     * @return int The number of waiting runs moved.
     */
    public static function bring_forward(): int {
        global $DB;
        if (self::is_done()) {
            return 0;
        }
        $now = time();
        $moved = 0;
        foreach (\core\task\manager::get_adhoc_tasks(self::class) as $task) {
            if ($task->get_next_run_time() > $now) {
                $DB->set_field('task_adhoc', 'nextruntime', $now, ['id' => $task->get_id()]);
                $moved++;
            }
        }
        return $moved;
    }

    /**
     * Whether the lists were applied, read from the table: a cached copy may predate another node's run.
     *
     * @return bool
     */
    private static function is_done(): bool {
        global $DB;
        return $DB->record_exists('config_plugins', ['plugin' => 'tool_configascode', 'name' => self::DONE_CONFIG_NAME]);
    }

    /**
     * Ends a refused run: says why and queues the next try.
     *
     * @param string $reason Why the run was refused, plain text.
     * @return void
     */
    private function wait(string $reason): void {
        self::log(get_string('initialpluginswait', 'tool_configascode', $reason));
        $next = new apply_initial_plugins_task();
        $next->set_next_run_time(time() + self::RETRY_DELAY);
        \core\task\manager::queue_adhoc_task($next);
    }

    /**
     * The synchronisation class whose environment decision and lock the task follows; a seam, since its bootstrap
     * reading depends on config.php.
     *
     * @return string A class name of policy_sync or a subclass.
     */
    protected function get_policy_sync_class(): string {
        return \tool_configascode\policy_sync::class;
    }

    /**
     * The reader of the initial files; a seam, so a test reads a directory of its own.
     *
     * @return policy_reader
     */
    protected function get_policy_reader(): policy_reader {
        return new policy_reader(new presetshelper(''));
    }

    /**
     * Whether this is a PHPUnit or Behat site, where no environment policy loads, as the initial settings' loader
     * decides it; a seam for the tests.
     *
     * @return bool
     */
    protected function is_testing_site(): bool {
        return \tool_configascode\helper::is_testing();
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
