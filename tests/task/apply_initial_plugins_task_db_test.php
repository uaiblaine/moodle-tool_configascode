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

use advanced_testcase;
use core_plugin_manager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\flag_setting_policy_sync;
use tool_configascode\late_refusing_policy_sync;
use tool_configascode\lock_counting_policy_sync;
use tool_configascode\local\declared_policy;
use tool_configascode\local\initial_plugin_lists;
use tool_configascode\local\policy_reader;
use tool_configascode\local\testable_policy_reader;
use tool_configascode\presetshelper;
use tool_configascode\refusing_lock_factory;
use tool_configascode\testable_policy_sync;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testable_policy_sync.php');
require_once(__DIR__ . '/../fixtures/late_refusing_policy_sync.php');
require_once(__DIR__ . '/../fixtures/flag_setting_policy_sync.php');
require_once(__DIR__ . '/../fixtures/lock_counting_policy_sync.php');
require_once(__DIR__ . '/../fixtures/refusing_lock_factory.php');
require_once(__DIR__ . '/../fixtures/testable_policy_reader.php');

/**
 * The initial plugin lists: applied once, at the first cron after the install, from the initial files read as text.
 *
 * Every run goes through the task's execute(), with the real allowlist engine and real plugins; the seams are the
 * synchronisation class (the environment and the lock), the policy directory and the test-site check.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(apply_initial_plugins_task::class)]
#[CoversClass(initial_plugin_lists::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class apply_initial_plugins_task_db_test extends advanced_testcase {
    /** The guard every policy starts with. */
    private const GUARD = "defined('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED') || defined('MOODLE_INTERNAL') || die();";

    /** @var string The directory the test's policy files are in. */
    private string $directory;

    /** @var mixed The forced plugin settings before the test. */
    private mixed $forcedbefore = null;

    /**
     * A node whose environment 'prod' the database accepted, with no task queued yet.
     */
    protected function setUp(): void {
        global $CFG, $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->forcedbefore = $CFG->forced_plugin_settings ?? null;
        $this->directory = make_request_directory();
        declared_policy::reset();
        testable_policy_sync::reset();
        late_refusing_policy_sync::$asked = 0;
        declared_policy::record([], [], 'prod', false, true);
        set_config('configenv', 'prod', 'tool_configascode');
        // The test site was installed with the plugin, which queued a task of its own.
        $DB->delete_records('task_adhoc', ['classname' => '\\' . apply_initial_plugins_task::class]);
        $this->set_module('forum', 1);
        $this->set_module('glossary', 1);
    }

    /**
     * Restores the forced plugin settings and forgets the policy record.
     */
    protected function tearDown(): void {
        global $CFG;
        $CFG->forced_plugin_settings = $this->forcedbefore ?? [];
        declared_policy::reset();
        testable_policy_sync::reset();
        parent::tearDown();
    }

    /**
     * Writes a file of the test's policy directory.
     *
     * @param string $name Base name.
     * @param string[] $lines PHP statements.
     */
    private function file(string $name, array $lines): void {
        file_put_contents($this->directory . '/' . $name, "<?php\n" . implode("\n", $lines) . "\n");
    }

    /**
     * Writes prod.initial.php with the given lines after the guard and the require of the common file.
     *
     * @param string[] $lines PHP statements.
     */
    private function prod(array $lines): void {
        $this->file('prod.initial.php', array_merge([self::GUARD, "require(__DIR__ . '/common.initial.php');"], $lines));
    }

    /**
     * Runs the task as cron would, through execute(), and returns its log.
     *
     * @param string $sync The policy synchronisation class that decides the environment and owns the lock.
     * @param bool $testing What the test-site check answers.
     * @return string
     */
    private function run_task(string $sync = testable_policy_sync::class, bool $testing = false): string {
        $reader = new testable_policy_reader(new presetshelper(''));
        $reader->directory = $this->directory;
        $task = new class extends apply_initial_plugins_task {
            /** @var string The synchronisation class. */
            public string $sync;

            /** @var policy_reader The reader of the test's files. */
            public policy_reader $reader;

            /** @var bool What the test-site check answers. */
            public bool $testing;

            /**
             * The test's synchronisation class.
             *
             * @return string
             */
            protected function get_policy_sync_class(): string {
                return $this->sync;
            }

            /**
             * The reader of the test's directory.
             *
             * @return policy_reader
             */
            protected function get_policy_reader(): policy_reader {
                return $this->reader;
            }

            /**
             * The test's answer.
             *
             * @return bool
             */
            protected function is_testing_site(): bool {
                return $this->testing;
            }
        };
        $task->sync = $sync;
        $task->reader = $reader;
        $task->testing = $testing;
        ob_start();
        $task->execute();
        return ob_get_clean();
    }

    /**
     * Shows or hides an activity module.
     *
     * @param string $name Module name.
     * @param int $visible 1 or 0.
     */
    private function set_module(string $name, int $visible): void {
        global $DB;
        $DB->set_field('modules', 'visible', $visible, ['name' => $name]);
        core_plugin_manager::reset_caches();
    }

    /**
     * Whether an activity module is enabled.
     *
     * @param string $name Module name.
     * @return bool
     */
    private function module_enabled(string $name): bool {
        global $DB;
        return (bool)$DB->get_field('modules', 'visible', ['name' => $name]);
    }

    /**
     * Whether the initial lists are marked applied.
     *
     * @return bool
     */
    private function done(): bool {
        global $DB;
        return $DB->record_exists('config_plugins', [
            'plugin' => 'tool_configascode',
            'name' => apply_initial_plugins_task::DONE_CONFIG_NAME,
        ]);
    }

    /**
     * Forgets that the lists were applied, as on a site that was never installed with them.
     */
    private function forget_done(): void {
        unset_config(apply_initial_plugins_task::DONE_CONFIG_NAME, 'tool_configascode');
    }

    /**
     * The queued runs of the task.
     *
     * @return \core\task\adhoc_task[]
     */
    private static function queued(): array {
        return \core\task\manager::get_adhoc_tasks(apply_initial_plugins_task::class);
    }

    /**
     * The environment's list replaces the common one, the allowlist manages its type whole, and the run marks the lists
     * applied; a second run changes nothing, even when an administrator changed a plugin since.
     */
    public function test_applies_the_initial_lists_once(): void {
        $this->file('common.initial.php', [self::GUARD, '$initialdenylist = [];', "\$initialdenylist[] = 'mod_glossary';"]);
        $this->prod([
            "\$defaults['moodle']['forcelogin'] = 1;",
            '$initialallowlist = [];',
            "\$initialallowlist[] = 'dataformat_csv';",
            "\$initialallowlist[] = 'dataformat_json';",
            '$initialdenylist = [];',
            "\$initialdenylist[] = 'mod_forum';",
        ]);
        set_config('disabled', 1, 'dataformat_csv');
        set_config('disabled', 0, 'dataformat_excel');

        $log = $this->run_task();

        $this->assertFalse($this->module_enabled('forum'));
        $this->assertTrue($this->module_enabled('glossary'), 'The environment\'s list replaces the common one.');
        $this->assertEmpty(get_config('dataformat_csv', 'disabled'), 'Enabling a data format clears its flag.');
        $this->assertSame('1', (string)get_config('dataformat_excel', 'disabled'));
        $this->assertTrue($this->done());
        $this->assertStringContainsString("Disabled plugin 'mod_forum'", $log);
        $this->assertSame([], self::queued());

        $this->set_module('forum', 1);
        $log = $this->run_task();

        $this->assertTrue($this->module_enabled('forum'));
        $this->assertStringContainsString('already applied', $log);
    }

    /**
     * Without a list of its own in the environment's file, the common file's list stands.
     */
    public function test_the_common_list_stands_without_one_of_the_environment(): void {
        $this->file('common.initial.php', [self::GUARD, '$initialdenylist = [];', "\$initialdenylist[] = 'mod_glossary';"]);
        $this->prod(["\$defaults['moodle']['forcelogin'] = 1;"]);

        $this->run_task();

        $this->assertFalse($this->module_enabled('glossary'));
        $this->assertTrue($this->module_enabled('forum'));
    }

    /**
     * The done flag is read again under the lock: when another node applied the lists while this one waited for it,
     * nothing changes. The control: the same files without the other node apply.
     */
    public function test_the_done_flag_is_read_again_under_the_lock(): void {
        $this->prod(['$initialdenylist = [];', "\$initialdenylist[] = 'mod_forum';"]);
        $this->assertFalse($this->done());

        $log = $this->run_task(flag_setting_policy_sync::class);

        $this->assertTrue($this->module_enabled('forum'));
        $this->assertStringContainsString('already applied', $log);

        $this->forget_done();
        $this->run_task();

        $this->assertFalse($this->module_enabled('forum'));
        $this->assertTrue($this->done());
    }

    /**
     * While another process holds the lock nothing is applied, nothing is marked, nothing is thrown, and the next try is
     * queued for later. The control: with the lock free, the lists apply.
     */
    public function test_a_held_lock_applies_nothing_and_tries_again(): void {
        global $CFG;
        $this->prod(['$initialdenylist = [];', "\$initialdenylist[] = 'mod_forum';"]);
        $factory = $CFG->lock_factory ?? null;
        $CFG->lock_factory = '\\' . refusing_lock_factory::class;
        try {
            $log = $this->run_task();
        } finally {
            if ($factory === null) {
                unset($CFG->lock_factory);
            } else {
                $CFG->lock_factory = $factory;
            }
        }

        $this->assertTrue($this->module_enabled('forum'));
        $this->assertFalse($this->done());
        $this->assertStringContainsString(get_string('syncrefused_locked', 'tool_configascode'), $log);
        $queued = self::queued();
        $this->assertCount(1, $queued);
        $this->assertGreaterThan(time() + apply_initial_plugins_task::RETRY_DELAY - 60, reset($queued)->get_next_run_time());

        $this->run_task();

        $this->assertFalse($this->module_enabled('forum'));
    }

    /**
     * An environment the synchronisation does not accept applies nothing and throws nothing: the run says why and
     * queues the next try. The control: once the environment is accepted, the lists apply.
     */
    public function test_an_unaccepted_environment_applies_nothing(): void {
        $this->prod(['$initialdenylist = [];', "\$initialdenylist[] = 'mod_forum';"]);
        unset_config('configenv', 'tool_configascode');

        $log = $this->run_task();

        $this->assertTrue($this->module_enabled('forum'));
        $this->assertFalse($this->done());
        $this->assertStringContainsString(get_string('syncrefused_unaccepted', 'tool_configascode'), $log);
        $this->assertCount(1, self::queued());

        set_config('configenv', 'prod', 'tool_configascode');
        $this->run_task();

        $this->assertFalse($this->module_enabled('forum'));
        $this->assertTrue($this->done());
    }

    /**
     * A run the environment refuses ends before it asks for the synchronisation's lock, which every node shares; the
     * control is the same run once the environment is accepted, which asks for it once.
     */
    public function test_a_refused_run_never_asks_for_the_lock(): void {
        $this->prod(['$initialdenylist = [];', "\$initialdenylist[] = 'mod_forum';"]);
        unset_config('configenv', 'tool_configascode');
        lock_counting_policy_sync::$locks = 0;

        $log = $this->run_task(lock_counting_policy_sync::class);

        $this->assertStringContainsString(get_string('syncrefused_unaccepted', 'tool_configascode'), $log);
        $this->assertSame(0, lock_counting_policy_sync::$locks);

        set_config('configenv', 'prod', 'tool_configascode');
        $this->run_task(lock_counting_policy_sync::class);

        $this->assertSame(1, lock_counting_policy_sync::$locks);
        $this->assertFalse($this->module_enabled('forum'));
    }

    /**
     * The environment is asked again under the lock: one that stops being accepted while the run waits applies
     * nothing.
     */
    public function test_the_environment_is_asked_again_under_the_lock(): void {
        $this->prod(['$initialdenylist = [];', "\$initialdenylist[] = 'mod_forum';"]);

        $log = $this->run_task(late_refusing_policy_sync::class);

        $this->assertTrue($this->module_enabled('forum'));
        $this->assertFalse($this->done());
        $this->assertStringContainsString('The environment changed.', $log);
        $this->assertSame(2, late_refusing_policy_sync::$asked);
    }

    /**
     * A list with a line that cannot be read is not applied at all, and the run names the line; the other list of the
     * same file, read whole, is applied.
     */
    public function test_an_unreadable_list_is_not_applied(): void {
        $this->prod([
            '$initialdenylist = [];',
            "\$initialdenylist[] = 'mod_forum';",
            "\$initialdenylist[] = strtolower('MOD_GLOSSARY');",
            '$initialallowlist = [];',
            "\$initialallowlist[] = 'dataformat_csv';",
            "\$initialallowlist[] = 'dataformat_excel';",
        ]);
        set_config('disabled', 1, 'dataformat_csv');

        $log = $this->run_task();

        $this->assertTrue($this->module_enabled('forum'));
        $this->assertTrue($this->module_enabled('glossary'));
        $this->assertStringContainsString(get_string('initialpluginsunread', 'tool_configascode', [
            'list' => '$initialdenylist',
            'file' => 'prod.initial.php',
            'line' => 6,
        ]), $log);
        $this->assertEmpty(get_config('dataformat_csv', 'disabled'), 'Enabling a data format clears its flag.');
        $this->assertTrue($this->done());
    }

    /**
     * A statement that may change any list (it names neither) leaves both lists out.
     */
    public function test_a_statement_that_may_change_any_list_leaves_both_out(): void {
        $this->prod([
            '$initialdenylist = [];',
            "\$initialdenylist[] = 'mod_forum';",
            '$initialallowlist = [];',
            "\$initialallowlist[] = 'dataformat_csv';",
            'array_pop($initialdenylist);',
        ]);
        set_config('disabled', 1, 'dataformat_csv');

        $log = $this->run_task();

        $this->assertTrue($this->module_enabled('forum'));
        $this->assertSame('1', (string)get_config('dataformat_csv', 'disabled'));
        $this->assertStringContainsString('No initial plugin list to apply.', $log);
    }

    /**
     * A statement of one list that can change more than that list (a second assignment) leaves the other list out too;
     * the control, the same file without it, applies the other list.
     */
    public function test_a_statement_of_one_list_that_changes_more_leaves_the_other_out(): void {
        $lines = ['$initialdenylist = [];', "\$initialdenylist[] = 'mod_forum';"];
        $this->prod(array_merge($lines, ["\$initialallowlist[] = \$initialdenylist = 'mod_glossary';"]));

        $this->run_task();

        $this->assertTrue($this->module_enabled('forum'));

        $this->forget_done();
        $this->prod($lines);
        $this->run_task();

        $this->assertFalse($this->module_enabled('forum'));
    }

    /**
     * An entry of the environment's file before its list starts cannot be read, so that list is not applied, and the
     * common file's list does not stand in for it; the control, the same entry after the start, is applied instead of
     * the common list.
     */
    public function test_an_environment_list_that_cannot_be_read_keeps_the_common_one_out(): void {
        $this->file('common.initial.php', [self::GUARD, '$initialdenylist = [];', "\$initialdenylist[] = 'mod_glossary';"]);
        $this->prod(["\$initialdenylist[] = 'mod_forum';"]);

        $log = $this->run_task();

        $this->assertTrue($this->module_enabled('forum'));
        $this->assertTrue($this->module_enabled('glossary'));
        $this->assertStringContainsString(get_string('initialpluginsunread', 'tool_configascode', [
            'list' => '$initialdenylist',
            'file' => 'prod.initial.php',
            'line' => 4,
        ]), $log);

        $this->forget_done();
        $this->prod(['$initialdenylist = [];', "\$initialdenylist[] = 'mod_forum';"]);
        $this->run_task();

        $this->assertFalse($this->module_enabled('forum'));
        $this->assertTrue($this->module_enabled('glossary'));
    }

    /**
     * The initial denylist disables nothing the forced lists protect: auth_manual and an enabled log store stay
     * enabled; the control, a plugin beside them, is disabled.
     */
    public function test_protected_plugins_stay_enabled(): void {
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        $this->prod([
            '$initialdenylist = [];',
            "\$initialdenylist[] = 'auth_manual';",
            "\$initialdenylist[] = 'logstore_standard';",
            "\$initialdenylist[] = 'mod_forum';",
        ]);

        $log = $this->run_task();

        $this->assertSame('logstore_standard', get_config('tool_log', 'enabled_stores'));
        $this->assertStringContainsString("Not disabling protected plugin 'logstore_standard'", $log);
        $this->assertFalse($this->module_enabled('forum'));
    }

    /**
     * The authentication plugin of an administrator stays enabled under an initial allowlist of another one, which is
     * enabled.
     */
    public function test_an_administrators_auth_plugin_stays_enabled(): void {
        global $DB;
        $DB->set_field('user', 'auth', 'email', ['id' => get_admin()->id]);
        set_config('auth', 'email,webservice');
        $this->prod(['$initialallowlist = [];', "\$initialallowlist[] = 'auth_manual';"]);

        $log = $this->run_task();

        $this->assertSame('email', get_config('core', 'auth'));
        $this->assertStringContainsString("Not disabling protected plugin 'auth_email'", $log);
        $this->assertStringContainsString("Disabled plugin 'auth_webservice'", $log);
    }

    /**
     * A wildcard for authentication plugins is an invalid entry of the initial allowlist and enables nothing; the
     * control, a named plugin, is enabled.
     */
    public function test_the_auth_wildcard_is_refused(): void {
        set_config('auth', '');
        $this->prod(['$initialallowlist = [];', "\$initialallowlist[] = 'auth_*';"]);

        $log = $this->run_task();

        $this->assertSame('', (string)get_config('core', 'auth'));
        $this->assertStringContainsString("Ignoring invalid plugin allowlist entry 'auth_*'", $log);

        $this->forget_done();
        $this->prod(['$initialallowlist = [];', "\$initialallowlist[] = 'auth_email';"]);
        $this->run_task();

        $this->assertSame('email', get_config('core', 'auth'));
    }

    /**
     * Sets the enabled factors of multi-factor authentication to exactly the given ones, with it switched on.
     *
     * @param string[] $names Factor names.
     */
    private function enable_only_factors(array $names): void {
        set_config('enabled', 1, 'tool_mfa');
        foreach (\tool_mfa\plugininfo\factor::get_factors() as $factor) {
            $enabled = (int)in_array($factor->name, $names, true);
            \tool_mfa\manager::set_factor_config(['enabled' => $enabled], 'factor_' . $factor->name);
        }
        core_plugin_manager::reset_caches();
    }

    /**
     * Names of the enabled factors now.
     *
     * @return string[]
     */
    private function enabled_factors(): array {
        core_plugin_manager::reset_caches();
        return array_map(fn($factor) => $factor->name, \tool_mfa\plugininfo\factor::get_enabled_factors());
    }

    /**
     * An initial denylist of every enabled factor keeps the last one while multi-factor authentication is on; the
     * control, with it off, disables both.
     */
    public function test_the_last_mfa_factor_stays_enabled(): void {
        $this->prod(['$initialdenylist = [];', "\$initialdenylist[] = 'factor_email';", "\$initialdenylist[] = 'factor_totp';"]);
        $this->enable_only_factors(['email', 'totp']);

        $this->run_task();

        $this->assertCount(1, $this->enabled_factors());

        $this->forget_done();
        $this->enable_only_factors(['email', 'totp']);
        set_config('enabled', 0, 'tool_mfa');
        $this->run_task();

        $this->assertSame([], $this->enabled_factors());
    }

    /**
     * On a test site, where no environment policy loads, nothing is applied; the control, the same run past the check,
     * applies.
     */
    public function test_nothing_is_applied_on_a_test_site(): void {
        $this->prod(['$initialdenylist = [];', "\$initialdenylist[] = 'mod_forum';"]);

        $this->run_task(testable_policy_sync::class, true);

        $this->assertTrue($this->module_enabled('forum'));
        $this->assertFalse($this->done());
        $this->assertSame([], self::queued());

        $this->run_task();

        $this->assertFalse($this->module_enabled('forum'));
    }

    /**
     * Where this node's policy forces a list, the initial lists are still applied once; the hourly task then does what
     * the forced lists say.
     */
    public function test_forced_lists_do_not_stop_the_initial_lists(): void {
        global $CFG;
        $CFG->forced_plugin_settings['tool_configascode']['plugindenylist'] = 'mod_glossary';
        $this->assertTrue(\tool_configascode\plugin_allowlist::lists_forced_here());
        $this->prod(['$initialdenylist = [];', "\$initialdenylist[] = 'mod_forum';"]);

        $this->run_task();

        $this->assertFalse($this->module_enabled('forum'));
        $this->assertTrue($this->module_enabled('glossary'));
    }

    /**
     * The install step queues the task once, and only while the site itself is being installed: the plugin installed
     * on a running site queues nothing.
     */
    public function test_the_install_step_queues_the_task_once_on_a_new_site(): void {
        global $CFG;
        require_once($CFG->dirroot . '/admin/tool/configascode/db/install.php');
        $rolesactive = $CFG->rolesactive;

        xmldb_tool_configascode_install();
        $this->assertSame([], self::queued());

        $CFG->rolesactive = 0;
        try {
            xmldb_tool_configascode_install();
            xmldb_tool_configascode_install();
        } finally {
            $CFG->rolesactive = $rolesactive;
        }
        $this->assertCount(1, self::queued());
    }

    /**
     * Accepting the environment moves a waiting run to now, so a new site's lists follow the acceptance at the next cron
     * and not an hour later. Accepting queues no run of its own, and a site whose lists were applied keeps its runs as
     * they are.
     */
    public function test_accepting_the_environment_brings_a_waiting_run_forward(): void {
        unset_config('configenv', 'tool_configascode');
        testable_policy_sync::accept_environment('prod');
        $this->assertSame([], self::queued());

        unset_config('configenv', 'tool_configascode');
        $waiting = new apply_initial_plugins_task();
        $waiting->set_next_run_time(time() + apply_initial_plugins_task::RETRY_DELAY);
        \core\task\manager::queue_adhoc_task($waiting);
        set_config(apply_initial_plugins_task::DONE_CONFIG_NAME, time(), 'tool_configascode');
        testable_policy_sync::accept_environment('prod');
        $this->assertGreaterThan(time(), array_values(self::queued())[0]->get_next_run_time());

        unset_config('configenv', 'tool_configascode');
        $this->forget_done();
        testable_policy_sync::accept_environment('prod');

        $this->assertCount(1, self::queued());
        $this->assertLessThanOrEqual(time(), array_values(self::queued())[0]->get_next_run_time());
    }

    /**
     * An upgrade of a site to this version queues nothing.
     */
    public function test_an_upgrade_queues_nothing(): void {
        global $CFG;
        require_once($CFG->dirroot . '/admin/tool/configascode/db/upgrade.php');

        $this->assertTrue(xmldb_tool_configascode_upgrade(2026121102));

        $this->assertSame([], self::queued());
    }
}
