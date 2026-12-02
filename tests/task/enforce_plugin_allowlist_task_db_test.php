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
 * Functional tests for tool_configascode scheduled task.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode\task;

use advanced_testcase;
use core_plugin_manager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\local\declared_policy;
use tool_configascode\testable_policy_sync;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testable_policy_sync.php');

/**
 * Database-backed functional tests for tool_configascode scheduled task.
 */
#[CoversClass(\tool_configascode\task\enforce_plugin_allowlist_task::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class enforce_plugin_allowlist_task_db_test extends advanced_testcase {
    /** @var mixed The forced plugin settings before the test. */
    private mixed $forcedbefore = null;

    /**
     * Saves the forced plugin settings and forgets any recorded policy.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->forcedbefore = $CFG->forced_plugin_settings ?? null;
        declared_policy::reset();
        testable_policy_sync::reset();
    }

    /**
     * Restores the forced plugin settings and forgets the recorded policy.
     */
    protected function tearDown(): void {
        global $CFG;
        $CFG->forced_plugin_settings = $this->forcedbefore ?? [];
        declared_policy::reset();
        testable_policy_sync::reset();
        parent::tearDown();
    }

    /**
     * Runs the task with the synchronisation double, whose bootstrap reading the test sets, and returns its log.
     *
     * @return string
     */
    private function run_task_with_sync_double(): string {
        $task = new class extends enforce_plugin_allowlist_task {
            /**
             * The synchronisation double.
             *
             * @return string
             */
            protected function get_policy_sync_class(): string {
                return testable_policy_sync::class;
            }
        };
        ob_start();
        $task->execute();
        return ob_get_clean();
    }

    /**
     * Forces the allowlist on this node as a policy does, with mod_forum disabled in the database.
     *
     * @return string The plugin-info class of mod.
     */
    private function force_allowlist_with_forum_disabled(): string {
        global $CFG;
        $plugininfoclass = core_plugin_manager::resolve_plugininfo_class('mod');
        $plugininfoclass::enable_plugin('forum', 0);
        set_config('pluginallowlist', '', 'tool_configascode');
        set_config('enforce_plugin_allowlist_task_enabled', 1, 'tool_configascode');
        $CFG->forced_plugin_settings['tool_configascode']['pluginallowlist'] = 'mod_forum';
        return $plugininfoclass;
    }

    /**
     * Records the policy a node applied, as tool_configascode_apply_policy() would.
     *
     * @param string $environment Environment name.
     * @param bool $fellback Whether default.php stood in for it.
     * @return void
     */
    private function record_policy(string $environment, bool $fellback = false): void {
        declared_policy::reset();
        declared_policy::record(['forced_plugin_settings' => []], ['forced_plugin_settings' => []], $environment, $fellback);
    }

    /**
     * A list this node forces is not applied when the node's policy is not the accepted one: another environment,
     * none accepted, a fallback, or no policy applied at all; the same node with the accepted environment applies it.
     */
    public function test_forced_lists_follow_the_synchronisation_refusals(): void {
        $this->resetAfterTest(true);
        $plugininfoclass = $this->force_allowlist_with_forum_disabled();
        $this->assertSame('mod_forum', get_config('tool_configascode', 'pluginallowlist'), 'get_config() reads the forced list.');

        $cases = [
            'other environment' => ['stage', 'prod', false, true],
            'none accepted' => [null, 'prod', false, true],
            'fallback' => ['prod', 'prod', true, true],
            'no bootstrap' => ['prod', 'prod', false, false],
        ];
        foreach ($cases as $label => [$stored, $environment, $fellback, $bootstrap]) {
            if ($stored === null) {
                unset_config('configenv', 'tool_configascode');
            } else {
                set_config('configenv', $stored, 'tool_configascode');
            }
            $this->record_policy($environment, $fellback);
            testable_policy_sync::$bootstrap = $bootstrap;

            $output = $this->run_task_with_sync_double();

            $this->assertSame(0, $plugininfoclass::get_enabled_plugin('forum'), $label);
            $this->assertStringContainsString('Allowlist enforcement skipped: this node forces', $output, $label);
            $this->assertStringNotContainsString("Enabled plugin 'mod_forum'.", $output, $label);
        }

        set_config('configenv', 'prod', 'tool_configascode');
        $this->record_policy('prod');
        testable_policy_sync::$bootstrap = true;

        $output = $this->run_task_with_sync_double();

        $this->assertSame(1, $plugininfoclass::get_enabled_plugin('forum'));
        $this->assertStringContainsString("Enabled plugin 'mod_forum'.", $output);
    }

    /**
     * A forced list counts whatever its value: one equal to the database row, or one config.php forces outside the
     * policy (so the policy record does not list it), is refused on a node without an accepted environment.
     */
    public function test_a_forced_list_is_recognised_by_its_key(): void {
        global $CFG;
        $this->resetAfterTest(true);
        $plugininfoclass = $this->force_allowlist_with_forum_disabled();
        set_config('pluginallowlist', 'mod_forum', 'tool_configascode');
        unset($CFG->forced_plugin_settings['tool_configascode']['pluginallowlist']);
        $CFG->forced_plugin_settings['tool_configascode']['plugindenylist'] = '';
        unset_config('configenv', 'tool_configascode');
        $this->record_policy('prod');

        $output = $this->run_task_with_sync_double();

        $this->assertSame(0, $plugininfoclass::get_enabled_plugin('forum'));
        $this->assertStringContainsString(get_string('syncrefused_unaccepted', 'tool_configascode'), $output);
    }

    /**
     * Lists kept only in the database are applied on any node, with or without a policy: nothing to compare.
     */
    public function test_database_lists_need_no_accepted_environment(): void {
        global $CFG;
        $this->resetAfterTest(true);
        $plugininfoclass = $this->force_allowlist_with_forum_disabled();
        unset($CFG->forced_plugin_settings['tool_configascode']);
        set_config('pluginallowlist', 'mod_forum', 'tool_configascode');
        unset_config('configenv', 'tool_configascode');
        testable_policy_sync::$bootstrap = false;

        $output = $this->run_task_with_sync_double();

        $this->assertSame(1, $plugininfoclass::get_enabled_plugin('forum'));
        $this->assertStringContainsString("Enabled plugin 'mod_forum'.", $output);
    }

    /**
     * The task asks the real synchronisation class by default.
     */
    public function test_task_asks_the_real_synchronisation(): void {
        $method = new \ReflectionMethod(enforce_plugin_allowlist_task::class, 'get_policy_sync_class');
        $this->assertSame(\tool_configascode\policy_sync::class, $method->invoke(new enforce_plugin_allowlist_task()));
    }

    /**
     * Test get_name returns the expected language string.
     */
    public function test_get_name(): void {
        $task = new enforce_plugin_allowlist_task();

        $this->assertSame(
            get_string('enforce_plugin_allowlist_task', 'tool_configascode'),
            $task->get_name()
        );
    }

    /**
     * Test execute enforces the configured plugin allowlist, logs through mtrace() and then restores the silent logger.
     */
    public function test_execute_enforces_plugin_allowlist(): void {
        $this->resetAfterTest(true);

        $plugininfoclass = core_plugin_manager::resolve_plugininfo_class('mod');
        $plugininfoclass::enable_plugin('forum', 0);
        set_config('pluginallowlist', 'mod_forum', 'tool_configascode');
        set_config('enforce_plugin_allowlist_task_enabled', 1, 'tool_configascode');

        ob_start();
        $task = new enforce_plugin_allowlist_task();
        $task->execute();
        $output = ob_get_clean();

        $this->assertSame(1, $plugininfoclass::get_enabled_plugin('forum'));
        $this->assertStringContainsString("Enabled plugin 'mod_forum'.", $output);

        ob_start();
        \tool_configascode\plugin_allowlist::enforce();
        $directoutput = ob_get_clean();
        $this->assertSame('', $directoutput);
    }

    /**
     * An unset task-enabled setting does not prevent enforcement.
     */
    public function test_execute_enforces_when_task_enabled_setting_is_unset(): void {
        $this->resetAfterTest(true);

        $plugininfoclass = core_plugin_manager::resolve_plugininfo_class('mod');
        $plugininfoclass::enable_plugin('forum', 0);
        set_config('pluginallowlist', 'mod_forum', 'tool_configascode');
        unset_config('enforce_plugin_allowlist_task_enabled', 'tool_configascode');

        ob_start();
        $task = new enforce_plugin_allowlist_task();
        $task->execute();
        $output = ob_get_clean();

        $this->assertSame(1, $plugininfoclass::get_enabled_plugin('forum'));
        $this->assertStringContainsString("Enabled plugin 'mod_forum'.", $output);
    }

    /**
     * The scheduled task leaves plugin state unchanged when enforcement is disabled.
     */
    public function test_execute_does_not_enforce_when_task_disabled(): void {
        $this->resetAfterTest(true);

        $plugininfoclass = core_plugin_manager::resolve_plugininfo_class('mod');
        $plugininfoclass::enable_plugin('forum', 0);
        set_config('pluginallowlist', 'mod_forum', 'tool_configascode');
        set_config('enforce_plugin_allowlist_task_enabled', 0, 'tool_configascode');

        ob_start();
        $task = new enforce_plugin_allowlist_task();
        $task->execute();
        $output = ob_get_clean();

        $this->assertSame(0, $plugininfoclass::get_enabled_plugin('forum'));
        $this->assertStringContainsString('Allowlist enforcement skipped:', $output);
    }
}
