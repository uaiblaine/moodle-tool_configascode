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
 * Database-backed tests for the policy synchronisation scheduled task.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode\task;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\local\declared_policy;
use tool_configascode\testable_policy_sync;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testable_policy_sync.php');

/**
 * Database-backed functional tests for the policy synchronisation scheduled task.
 */
#[CoversClass(\tool_configascode\task\sync_policy_task::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class sync_policy_task_db_test extends advanced_testcase {
    /** A core setting the testing policy declares. */
    private const KEY = 'phpunit_tool_configascode_taskvalue';

    /**
     * Records a policy that declares KEY = 'after', with the bootstrap present.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        testable_policy_sync::reset();
        declared_policy::record(['forced_plugin_settings' => []], [self::KEY => 'after'], 'prod', false);
        set_config(self::KEY, 'before');
        set_config('configenv', 'prod', 'tool_configascode');
        unset_config('confighash', 'tool_configascode');
    }

    /**
     * Forgets the recorded policy and the test seams.
     */
    protected function tearDown(): void {
        declared_policy::reset();
        testable_policy_sync::reset();
        \tool_configascode\policy_sync::set_sync_write_hook(null);
        \tool_configascode\policy_sync::set_logger(null);
        parent::tearDown();
    }

    /**
     * Builds the task with the synchronisation test double.
     *
     * @return sync_policy_task
     */
    private function build_task(): sync_policy_task {
        return new class extends sync_policy_task {
            /**
             * Runs the test double.
             *
             * @return string
             */
            protected function get_policy_sync_class(): string {
                return testable_policy_sync::class;
            }
        };
    }

    /**
     * Reads the logger the synchronisation would use now.
     *
     * @return mixed The callable as stored; the default is the private null logger.
     */
    private function current_logger(): mixed {
        $property = new \ReflectionProperty(\tool_configascode\policy_sync::class, 'logger');
        return $property->getValue();
    }

    /**
     * Test get_name returns the expected language string.
     */
    public function test_get_name(): void {
        $task = new sync_policy_task();

        $this->assertSame(
            get_string('sync_policy_task', 'tool_configascode'),
            $task->get_name()
        );
    }

    /**
     * The task runs the real synchronisation class unless a test replaces it.
     */
    public function test_runs_the_real_synchronisation(): void {
        $method = new \ReflectionMethod(sync_policy_task::class, 'get_policy_sync_class');
        $this->assertSame(\tool_configascode\policy_sync::class, $method->invoke(new sync_policy_task()));
    }

    /**
     * The scheduled task reconciles policy values, logs through mtrace() and then restores the silent logger.
     */
    public function test_execute_syncs_policy_values(): void {
        global $DB;

        set_config('sync_policy_task_enabled', 1, 'tool_configascode');

        ob_start();
        $this->build_task()->execute();
        $output = ob_get_clean();

        $this->assertSame('after', $DB->get_field('config', 'value', ['name' => self::KEY]));
        $this->assertStringContainsString('Starting policy sync check...', $output);
        $this->assertSame([\tool_configascode\policy_sync::class, 'null_logger'], $this->current_logger());
    }

    /**
     * The scheduled task syncs policy values when the enable setting is unset.
     */
    public function test_execute_syncs_when_task_enabled_setting_is_unset(): void {
        global $DB;

        unset_config('sync_policy_task_enabled', 'tool_configascode');

        ob_start();
        $this->build_task()->execute();
        $output = ob_get_clean();

        $this->assertSame('after', $DB->get_field('config', 'value', ['name' => self::KEY]));
        $this->assertStringContainsString('Starting policy sync check...', $output);
    }

    /**
     * The scheduled task leaves policy state and sync metadata unchanged when disabled.
     */
    public function test_execute_does_not_sync_when_task_disabled(): void {
        global $DB;

        set_config('sync_policy_task_enabled', 0, 'tool_configascode');
        set_config('confighash', 'existing-hash', 'tool_configascode');
        set_config('configtime', 1713350400, 'tool_configascode');

        ob_start();
        $this->build_task()->execute();
        $output = ob_get_clean();

        $this->assertSame('before', $DB->get_field('config', 'value', ['name' => self::KEY]));
        $this->assertSame('existing-hash', get_config('tool_configascode', 'confighash'));
        $this->assertSame('1713350400', get_config('tool_configascode', 'configtime'));
        $this->assertStringContainsString('Policy sync skipped:', $output);
    }

    /**
     * The task restores the default logger when policy synchronisation throws.
     *
     * Asserted on the logger itself: under PostgreSQL PHPUnit wraps each test in a transaction, so after the
     * failed synchronisation rolled back its own, no second synchronisation can commit in the same test.
     */
    public function test_execute_resets_logger_after_sync_exception(): void {
        set_config('sync_policy_task_enabled', 1, 'tool_configascode');
        \tool_configascode\policy_sync::set_sync_write_hook(static function (): void {
            throw new \Exception('forced task sync failure');
        });

        ob_start();
        try {
            $this->build_task()->execute();
            $this->fail('Expected forced task sync failure was not thrown.');
        } catch (\Exception $e) {
            $this->assertSame('forced task sync failure', $e->getMessage());
        } finally {
            $output = ob_get_clean();
        }

        $this->assertStringContainsString('Starting policy sync check...', $output);
        $this->assertSame([\tool_configascode\policy_sync::class, 'null_logger'], $this->current_logger());
    }
}
