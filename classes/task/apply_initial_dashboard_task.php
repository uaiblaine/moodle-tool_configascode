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

use tool_configascode\local\dashboard_file;
use tool_configascode\local\dashboard_text;
use tool_configascode\local\initial_dashboard;

/**
 * Applies the initial Dashboard file once, at the first cron after the site was installed, in "missing only" mode.
 *
 * Queued only by {@see \xmldb_tool_configascode_install()} while the site itself is being installed. A task, not the
 * install step itself: the file is the accepted environment's, and a new site has no accepted environment until
 * cli/acceptenvironment.php runs after the install, so the install step cannot know which file is the right one. The
 * blocks core seeds are there by then (the block plugins install before this tool), and "missing only" writes a page
 * only while it still holds them (see below for what that compares).
 *
 * Runs on any node, possibly a new cron container, as {@see apply_initial_plugins_task} does: the decision reads only
 * shared state, the accepted environment and the done flag {@see self::DONE_CONFIG_NAME} in the database, asked again
 * under the synchronisation's lock. A refusal (an environment the synchronisation refuses, the lock held elsewhere) ends
 * the run without throwing, says why in the task log and queues the next try {@see self::RETRY_DELAY} later; accepting
 * the environment brings the waiting run forward ({@see self::bring_forward()}). The run that reads the file sets the
 * flag whatever it holds: pages, none, or a line it cannot read (then nothing is written and the log says why); with no
 * file deployed the flag is set too, and the file then applies only through the apply page or the command.
 *
 * The file itself is read from the node's own code (a policy directory deployed with the plugin), so every node must
 * carry the same file: the shared flag decides whether to run, not which file. "Core's own" compares the blocks' names,
 * regions and order only (owner decision 4): a Dashboard whose seeded blocks were only hidden or reconfigured before the
 * first run is replaced, and one whose blocks were added, removed or moved is kept.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class apply_initial_dashboard_task extends \core\task\adhoc_task {
    /** The setting of this plugin that records when the initial Dashboard was applied; set once, never cleared. */
    public const DONE_CONFIG_NAME = 'initialdashboardapplied';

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
        return get_string('apply_initial_dashboard_task', 'tool_configascode');
    }

    /**
     * Applies the initial Dashboard unless it was applied already, on a node whose environment is the accepted one.
     *
     * @return void
     */
    public function execute(): void {
        if ($this->is_testing_site()) {
            self::log('Initial Dashboard not applied: a test site loads no environment policy.');
            return;
        }
        if (self::is_done()) {
            self::log('Initial Dashboard already applied.');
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
                self::log('Initial Dashboard already applied.');
                return;
            }
            $refusal = $sync::environment_refusal_reason();
            if ($refusal !== null) {
                $this->wait($refusal);
                return;
            }
            $this->apply();
            set_config(self::DONE_CONFIG_NAME, time(), 'tool_configascode');
        } finally {
            $lock->release();
        }
    }

    /**
     * Applies the file and says what was done.
     *
     * @return void
     */
    private function apply(): void {
        $run = (new initial_dashboard($this->get_dashboard_file(), $this->get_policy_sync_class()))->apply_at_install();
        if ($run['refusal'] !== null) {
            self::log(get_string('dashboardinitial_unread', 'tool_configascode', $run['refusal']));
            return;
        }
        if (!$run['plan']['file']['exists']) {
            self::log('No initial Dashboard file to apply.');
            return;
        }
        foreach ($run['plan']['pages'] as $page => $pageplan) {
            self::log(get_string('dashboard_pageline', 'tool_configascode', [
                'name' => dashboard_text::page_name($page),
                'page' => $page,
                'action' => dashboard_text::action_label($pageplan['action']),
            ]));
        }
        foreach (dashboard_text::result_lines($run['result']) as $line) {
            self::log($line);
        }
    }

    /**
     * Moves a waiting run to now, so the Dashboard follows the acceptance of the environment at the next cron instead of
     * {@see self::RETRY_DELAY} later.
     *
     * Only reschedules a run the install queued; called by {@see \tool_configascode\policy_sync::accept_environment()}.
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
     * Whether the Dashboard was applied, read from the table: a cached copy may predate another node's run.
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
        self::log(get_string('dashboardinitial_wait', 'tool_configascode', $reason));
        $next = new apply_initial_dashboard_task();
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
     * The reader of the Dashboard file; a seam, so a test reads a directory of its own.
     *
     * @return dashboard_file
     */
    protected function get_dashboard_file(): dashboard_file {
        return new dashboard_file();
    }

    /**
     * Whether this is a PHPUnit or Behat site, where no environment policy loads; a seam for the tests.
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
