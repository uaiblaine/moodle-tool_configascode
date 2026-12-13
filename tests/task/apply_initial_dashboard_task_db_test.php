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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\dashboard_flag_setting_policy_sync;
use tool_configascode\late_refusing_policy_sync;
use tool_configascode\local\dashboard_file;
use tool_configascode\local\declared_policy;
use tool_configascode\local\testable_dashboard_file;
use tool_configascode\lock_counting_policy_sync;
use tool_configascode\refusing_lock_factory;
use tool_configascode\testable_policy_sync;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testable_policy_sync.php');
require_once(__DIR__ . '/../fixtures/late_refusing_policy_sync.php');
require_once(__DIR__ . '/../fixtures/dashboard_flag_setting_policy_sync.php');
require_once(__DIR__ . '/../fixtures/lock_counting_policy_sync.php');
require_once(__DIR__ . '/../fixtures/refusing_lock_factory.php');
require_once(__DIR__ . '/../fixtures/testable_dashboard_file.php');

/**
 * The initial Dashboard: applied once, in missing mode, at the first cron after the environment is accepted.
 *
 * Every run goes through the task's execute() with the real engine and core's block functions; the seams are the
 * synchronisation class (the environment and the lock), the policy directory and the test-site check.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(apply_initial_dashboard_task::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class apply_initial_dashboard_task_db_test extends advanced_testcase {
    /** @var string The directory the test's policy files are in. */
    private string $directory;

    /**
     * A node whose environment 'prod' the database accepted, with no run queued yet.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->directory = make_request_directory();
        declared_policy::reset();
        testable_policy_sync::reset();
        late_refusing_policy_sync::$asked = 0;
        declared_policy::record([], [], 'prod', false, true);
        set_config('configenv', 'prod', 'tool_configascode');
        // The test site was installed with the plugin, which queued a run of its own.
        $DB->delete_records('task_adhoc', ['classname' => '\\' . apply_initial_dashboard_task::class]);
        file_put_contents($this->directory . '/prod.dashboard.php', "<?php\ndefined('MOODLE_INTERNAL') || die();\n"
            . "\$dashboard['__courses'] = [];\n");
    }

    /**
     * Forgets the policy record the test made.
     */
    protected function tearDown(): void {
        declared_policy::reset();
        testable_policy_sync::reset();
        parent::tearDown();
    }

    /**
     * Runs the task as cron would, through execute(), and returns its log.
     *
     * @param string $sync The policy synchronisation class that decides the environment and owns the lock.
     * @param bool $testing What the test-site check answers.
     * @return string
     */
    private function run_task(string $sync = testable_policy_sync::class, bool $testing = false): string {
        $file = new testable_dashboard_file();
        $file->directory = $this->directory;
        $task = new class extends apply_initial_dashboard_task {
            /** @var string The synchronisation class. */
            public string $sync;

            /** @var dashboard_file The reader of the test's file. */
            public dashboard_file $file;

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
             * @return dashboard_file
             */
            protected function get_dashboard_file(): dashboard_file {
                return $this->file;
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
        $task->file = $file;
        $task->testing = $testing;
        ob_start();
        $task->execute();
        return ob_get_clean();
    }

    /**
     * The blocks of My courses, by name.
     *
     * @return string[]
     */
    private static function courses_blocks(): array {
        global $DB;
        $pageid = $DB->get_field('my_pages', 'id', ['userid' => null, 'name' => '__courses', 'private' => 0], MUST_EXIST);
        return array_values($DB->get_fieldset_select(
            'block_instances',
            'blockname',
            'parentcontextid = :ctx
            AND pagetypepattern = :pattern AND subpagepattern = :sub AND requiredbytheme = 0',
            ['ctx' => \context_system::instance()->id, 'pattern' => 'my-index', 'sub' => (string)$pageid]
        ));
    }

    /**
     * Whether the initial Dashboard is marked applied.
     *
     * @return bool
     */
    private function done(): bool {
        global $DB;
        return $DB->record_exists('config_plugins', ['plugin' => 'tool_configascode',
            'name' => apply_initial_dashboard_task::DONE_CONFIG_NAME]);
    }

    /**
     * The queued runs of the task.
     *
     * @return \core\task\adhoc_task[]
     */
    private static function queued(): array {
        return \core\task\manager::get_adhoc_tasks(apply_initial_dashboard_task::class);
    }

    /**
     * The file is applied in missing mode and the run marked done; a second run changes nothing, even when an
     * administrator changed the page since.
     */
    public function test_applies_the_initial_dashboard_once(): void {
        global $DB;
        $this->assertSame(['myoverview'], self::courses_blocks());

        $log = $this->run_task();

        $this->assertSame([], self::courses_blocks());
        $this->assertTrue($this->done());
        $this->assertStringContainsString('My courses (__courses)', $log);

        $moodlepage = new \moodle_page();
        $moodlepage->set_context(\context_system::instance());
        $moodlepage->set_pagetype('my-index');
        $moodlepage->blocks->add_region('content', false);
        $pageid = (string)$DB->get_field(
            'my_pages',
            'id',
            ['userid' => null, 'name' => '__courses', 'private' => 0]
        );
        $moodlepage->blocks->add_block('myoverview', 'content', 0, false, 'my-index', $pageid);
        $log = $this->run_task();

        $this->assertSame(['myoverview'], self::courses_blocks());
        $this->assertStringContainsString('already applied', $log);
    }

    /**
     * At install the mode is missing: a page edited since core seeded it is kept, without any capability asked (cron
     * runs as no user); the control, the page as core seeded it, is written above.
     */
    public function test_runs_in_missing_mode_without_a_capability(): void {
        global $DB;
        $this->setUser(null);
        $pageid = $DB->get_field('my_pages', 'id', ['userid' => null, 'name' => '__courses', 'private' => 0]);
        $DB->set_field('block_instances', 'defaultregion', 'side-post', ['blockname' => 'myoverview',
            'subpagepattern' => (string)$pageid]);

        $log = $this->run_task();

        $this->assertSame(['myoverview'], self::courses_blocks());
        $this->assertStringContainsString(get_string('dashboard_action_keep', 'tool_configascode'), $log);
        $this->assertTrue($this->done());
    }

    /**
     * The done flag is read again under the lock: when another node applied the Dashboard while this one waited for it,
     * nothing changes. The control: the same file without the other node applies.
     */
    public function test_the_done_flag_is_read_again_under_the_lock(): void {
        $log = $this->run_task(dashboard_flag_setting_policy_sync::class);

        $this->assertSame(['myoverview'], self::courses_blocks());
        $this->assertStringContainsString('already applied', $log);

        unset_config(apply_initial_dashboard_task::DONE_CONFIG_NAME, 'tool_configascode');
        $this->run_task();

        $this->assertSame([], self::courses_blocks());
    }

    /**
     * While another process holds the lock nothing is written or marked, nothing is thrown, and the next try is queued
     * for later; the control, with the lock free, applies.
     */
    public function test_a_held_lock_applies_nothing_and_tries_again(): void {
        global $CFG;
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

        $this->assertSame(['myoverview'], self::courses_blocks());
        $this->assertFalse($this->done());
        $this->assertStringContainsString(get_string('syncrefused_locked', 'tool_configascode'), $log);
        $queued = self::queued();
        $this->assertCount(1, $queued);
        $this->assertGreaterThan(time() + apply_initial_dashboard_task::RETRY_DELAY - 60, reset($queued)->get_next_run_time());

        $this->run_task();

        $this->assertSame([], self::courses_blocks());
    }

    /**
     * An environment the synchronisation does not accept writes nothing and never asks for the lock: the run says why
     * and queues the next try. The control: once the environment is accepted, the run asks for the lock once and
     * applies.
     */
    public function test_an_unaccepted_environment_waits(): void {
        unset_config('configenv', 'tool_configascode');
        lock_counting_policy_sync::$locks = 0;

        $log = $this->run_task(lock_counting_policy_sync::class);

        $this->assertSame(['myoverview'], self::courses_blocks());
        $this->assertFalse($this->done());
        $this->assertSame(0, lock_counting_policy_sync::$locks);
        $this->assertStringContainsString(get_string('syncrefused_unaccepted', 'tool_configascode'), $log);
        $this->assertCount(1, self::queued());

        set_config('configenv', 'prod', 'tool_configascode');
        $this->run_task(lock_counting_policy_sync::class);

        $this->assertSame(1, lock_counting_policy_sync::$locks);
        $this->assertSame([], self::courses_blocks());
        $this->assertTrue($this->done());
    }

    /**
     * The environment is asked again under the lock: one that stops being accepted while the run waits writes nothing.
     */
    public function test_the_environment_is_asked_again_under_the_lock(): void {
        $log = $this->run_task(late_refusing_policy_sync::class);

        $this->assertSame(['myoverview'], self::courses_blocks());
        $this->assertFalse($this->done());
        $this->assertStringContainsString('The environment changed.', $log);
        $this->assertSame(2, late_refusing_policy_sync::$asked);
    }

    /**
     * A file that cannot be read whole writes nothing and the run names its line; the control, the readable file, is
     * written above.
     */
    public function test_an_unreadable_file_writes_nothing(): void {
        file_put_contents($this->directory . '/prod.dashboard.php', "<?php\ndefined('MOODLE_INTERNAL') || die();\n"
            . "\$dashboard['__courses'] = [];\n\$dashboard['__default']['content'] = [['block' => 'html', 'x' => 1]];\n");

        $log = $this->run_task();

        $this->assertSame(['myoverview'], self::courses_blocks());
        $this->assertStringContainsString('prod.dashboard.php, line 4', $log);
    }

    /**
     * Without a file there is nothing to apply, and the run is marked done.
     */
    public function test_without_a_file_nothing_is_applied(): void {
        unlink($this->directory . '/prod.dashboard.php');

        $log = $this->run_task();

        $this->assertSame(['myoverview'], self::courses_blocks());
        $this->assertStringContainsString('No initial Dashboard file to apply.', $log);
        $this->assertTrue($this->done());
    }

    /**
     * On a test site, where no environment policy loads, nothing is applied; the control, the same run past the check,
     * applies.
     */
    public function test_nothing_is_applied_on_a_test_site(): void {
        $this->run_task(testable_policy_sync::class, true);

        $this->assertSame(['myoverview'], self::courses_blocks());
        $this->assertFalse($this->done());
        $this->assertSame([], self::queued());

        $this->run_task();

        $this->assertSame([], self::courses_blocks());
    }

    /**
     * The install step queues the task once, and only while the site itself is being installed.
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
     * Accepting the environment moves a waiting run to now; a site whose Dashboard was applied keeps its runs as they are.
     */
    public function test_accepting_the_environment_brings_a_waiting_run_forward(): void {
        unset_config('configenv', 'tool_configascode');
        $waiting = new apply_initial_dashboard_task();
        $waiting->set_next_run_time(time() + apply_initial_dashboard_task::RETRY_DELAY);
        \core\task\manager::queue_adhoc_task($waiting);
        set_config(apply_initial_dashboard_task::DONE_CONFIG_NAME, time(), 'tool_configascode');
        testable_policy_sync::accept_environment('prod');
        $this->assertGreaterThan(time(), array_values(self::queued())[0]->get_next_run_time());

        unset_config('configenv', 'tool_configascode');
        unset_config(apply_initial_dashboard_task::DONE_CONFIG_NAME, 'tool_configascode');
        testable_policy_sync::accept_environment('prod');

        $this->assertCount(1, self::queued());
        $this->assertLessThanOrEqual(time(), array_values(self::queued())[0]->get_next_run_time());
    }

    /**
     * The task's mode is the engine's missing mode: the reset of users' Dashboards is never part of it.
     */
    public function test_never_resets_users_dashboards(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/my/lib.php');
        $user = $this->getDataGenerator()->create_user();
        my_copy_page((int)$user->id);
        file_put_contents($this->directory . '/prod.dashboard.php', "<?php\ndefined('MOODLE_INTERNAL') || die();\n"
            . "\$dashboard['__default'] = [];\n");

        $this->run_task();

        $this->assertTrue($this->done());
        $this->assertTrue($DB->record_exists('my_pages', ['userid' => $user->id, 'private' => 1]));
    }

    /**
     * The task's log prints block titles without control or text direction characters: an escape sequence, a carriage
     * return and a right-to-left override in a skipped block's title and in a Text block's marker line are gone, and the
     * words stay.
     */
    public function test_the_log_holds_no_control_characters(): void {
        $evil = 'A' . chr(27) . '[31mB' . "\r" . 'C' . "\u{202E}" . 'D';
        file_put_contents($this->directory . '/prod.dashboard.php', "<?php\ndefined('MOODLE_INTERNAL') || die();\n"
            . "\$dashboard['__default']['content'] = [\n"
            . "    ['block' => 'nosuchblock', 'config' => ['title' => '{$evil}']],\n"
            . "    ['block' => 'html', 'config' => ['title' => '{$evil}', 'text' => '<p>[Image to upload: a.png]</p>']],\n"
            . "];\n");

        $log = $this->run_task();

        $this->assertTrue($this->done());
        $this->assertDoesNotMatchRegularExpression('/[\x{1B}\r\x{202E}]/u', $log);
        $this->assertSame(2, substr_count($log, 'A [31mB C D'));
    }
}
