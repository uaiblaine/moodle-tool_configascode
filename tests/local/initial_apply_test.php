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

namespace tool_configascode\local;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\late_refusing_policy_sync;
use tool_configascode\presetshelper;
use tool_configascode\refusing_lock_factory;
use tool_configascode\testable_policy_sync;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testable_policy_sync.php');
require_once(__DIR__ . '/../fixtures/late_refusing_policy_sync.php');
require_once(__DIR__ . '/../fixtures/refusing_lock_factory.php');
require_once(__DIR__ . '/../fixtures/testable_policy_reader.php');
require_once(__DIR__ . '/../fixtures/disabled_calls_policy_reader.php');

/**
 * Tests of applying the initial files to an installed site.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(initial_apply::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class initial_apply_test extends advanced_testcase {
    /** @var string The directory the test's policy files are in. */
    private string $directory;

    /**
     * An administrator on a node whose environment 'prod' the database accepted.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->libdir . '/adminlib.php');
        $this->setAdminUser();
        $this->directory = make_request_directory();
        declared_policy::reset();
        testable_policy_sync::reset();
        late_refusing_policy_sync::$asked = 0;
        declared_policy::record([], [], 'prod', false, true);
        set_config('configenv', 'prod', 'tool_configascode');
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
     * Writes a file of the test's policy directory.
     *
     * @param string $name Base name.
     * @param string[] $lines PHP statements.
     */
    private function file(string $name, array $lines): void {
        file_put_contents($this->directory . '/' . $name, "<?php\n" . implode("\n", $lines) . "\n");
    }

    /**
     * The apply reading the test's files.
     *
     * @param string $syncclass The policy synchronisation that decides the environment.
     * @return initial_apply
     */
    private function applier(string $syncclass = testable_policy_sync::class): initial_apply {
        $reader = new testable_policy_reader(new presetshelper(''));
        $reader->directory = $this->directory;
        return new initial_apply($reader, $syncclass);
    }

    /**
     * Whether a configuration row exists, and its value.
     *
     * @param string $name Setting name.
     * @param ?string $plugin Plugin, null for core.
     * @return ?string Null without a row.
     */
    private function row(string $name, ?string $plugin = null): ?string {
        global $DB;
        $value = ($plugin === null)
            ? $DB->get_field('config', 'value', ['name' => $name])
            : $DB->get_field('config_plugins', 'value', ['plugin' => $plugin, 'name' => $name]);
        return ($value === false) ? null : $value;
    }

    /**
     * How many entries config_log holds for a setting.
     *
     * @param string $name Setting name.
     * @return int
     */
    private function logged(string $name): int {
        global $DB;
        return $DB->count_records('config_log', ['name' => $name]);
    }

    /**
     * Without the right to configure the site there is no plan and nothing is written.
     */
    public function test_needs_the_right_to_configure_the_site(): void {
        $this->file('prod.initial.php', ["\$defaults['moodle']['forcelogin'] = 1;"]);
        set_config('forcelogin', '0');
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        foreach (['plan', 'apply'] as $method) {
            try {
                $this->applier()->$method(initial_apply::MODE_RESET);
                $this->fail($method . ' did not refuse');
            } catch (\required_capability_exception $e) {
                $this->assertSame('0', $this->row('forcelogin'));
            }
        }

        $this->setAdminUser();
        $this->applier()->apply(initial_apply::MODE_RESET);
        $this->assertSame('1', $this->row('forcelogin'));
    }

    /**
     * A mode that is neither of the two is refused.
     */
    public function test_refuses_an_unknown_mode(): void {
        $this->file('prod.initial.php', ["\$defaults['moodle']['forcelogin'] = 1;"]);
        set_config('forcelogin', '0');

        try {
            $this->applier()->apply('everything');
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused_mode', $e->errorcode);
        }
        $this->assertSame('0', $this->row('forcelogin'));
    }

    /**
     * What the synchronisation refuses, the apply refuses: no plan rows and no write.
     *
     * @param \Closure $break Makes this node's environment unacceptable.
     */
    #[DataProvider('environment_refusal_provider')]
    public function test_refuses_as_the_synchronisation_does(\Closure $break): void {
        $this->file('prod.initial.php', ["\$defaults['moodle']['forcelogin'] = 1;"]);
        set_config('forcelogin', '0');
        $break();

        $plan = $this->applier()->plan(initial_apply::MODE_RESET);
        $this->assertNotNull($plan['refusal']);
        $this->assertSame([], $plan['rows']);
        try {
            $this->applier()->apply(initial_apply::MODE_RESET);
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused', $e->errorcode);
        }
        $this->assertSame('0', $this->row('forcelogin'));

        declared_policy::reset();
        testable_policy_sync::reset();
        declared_policy::record([], [], 'prod', false, true);
        set_config('configenv', 'prod', 'tool_configascode');
        $this->applier()->apply(initial_apply::MODE_RESET);
        $this->assertSame('1', $this->row('forcelogin'));
    }

    /**
     * The four environments the synchronisation refuses.
     *
     * @return array
     */
    public static function environment_refusal_provider(): array {
        return [
            'no bootstrap' => [function (): void {
                testable_policy_sync::$bootstrap = false;
            }],
            'fallback policy' => [function (): void {
                declared_policy::reset();
                declared_policy::record([], [], 'prod', true, true);
            }],
            'no accepted environment' => [function (): void {
                unset_config('configenv', 'tool_configascode');
            }],
            'another environment' => [function (): void {
                set_config('configenv', 'staging', 'tool_configascode');
            }],
        ];
    }

    /**
     * While the synchronisation, or another apply, holds the lock, nothing is written.
     */
    public function test_refuses_while_the_lock_is_held(): void {
        global $CFG;
        $this->file('prod.initial.php', ["\$defaults['moodle']['forcelogin'] = 1;"]);
        set_config('forcelogin', '0');
        $factory = $CFG->lock_factory ?? null;
        $CFG->lock_factory = '\\' . refusing_lock_factory::class;

        try {
            $this->applier()->apply(initial_apply::MODE_RESET);
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('syncrefused_locked', $e->errorcode);
        }
        $this->assertSame('0', $this->row('forcelogin'));

        if ($factory === null) {
            unset($CFG->lock_factory);
        } else {
            $CFG->lock_factory = $factory;
        }
        $this->applier()->apply(initial_apply::MODE_RESET);
        $this->assertSame('1', $this->row('forcelogin'));
    }

    /**
     * The environment is asked again under the lock.
     */
    public function test_asks_the_environment_again_under_the_lock(): void {
        $this->file('prod.initial.php', ["\$defaults['moodle']['forcelogin'] = 1;"]);
        set_config('forcelogin', '0');

        try {
            $this->applier(late_refusing_policy_sync::class)->apply(initial_apply::MODE_RESET);
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused', $e->errorcode);
        }
        $this->assertSame('0', $this->row('forcelogin'));
    }

    /**
     * A plan that changed since the preview is refused: the same plan is accepted.
     */
    public function test_refuses_a_plan_that_changed_since_the_preview(): void {
        $this->file('prod.initial.php', ["\$defaults['moodle']['forcelogin'] = 1;"]);
        set_config('forcelogin', '0');
        $hash = $this->applier()->plan(initial_apply::MODE_RESET)['hash'];

        $this->file('prod.initial.php', [
            "\$defaults['moodle']['forcelogin'] = 1;",
            "\$defaults['moodle']['cachejs'] = 0;",
        ]);
        try {
            $this->applier()->apply(initial_apply::MODE_RESET, $hash);
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused_changed', $e->errorcode);
        }
        $this->assertSame('0', $this->row('forcelogin'));

        $hash = $this->applier()->plan(initial_apply::MODE_RESET)['hash'];
        $this->applier()->apply(initial_apply::MODE_RESET, $hash);
        $this->assertSame('1', $this->row('forcelogin'));
    }

    /**
     * Missing only writes the settings without a value and keeps the rest; both are logged only when written.
     */
    public function test_missing_only_keeps_what_has_a_value(): void {
        $this->file('prod.initial.php', [
            "\$defaults['moodle']['forcelogin'] = 1;",
            "\$defaults['moodle']['cachejs'] = 0;",
        ]);
        set_config('forcelogin', '0');
        unset_config('cachejs');
        $logged = [$this->logged('forcelogin'), $this->logged('cachejs')];

        $plan = $this->applier()->plan(initial_apply::MODE_MISSING);
        $this->assertSame(initial_apply::ACTION_KEEP, $plan['rows']['none/forcelogin']['action']);
        $this->assertSame(initial_apply::ACTION_CREATE, $plan['rows']['none/cachejs']['action']);
        $result = $this->applier()->apply(initial_apply::MODE_MISSING);

        $this->assertSame('0', $this->row('forcelogin'));
        $this->assertSame('0', $this->row('cachejs'));
        $this->assertSame(['none/cachejs'], array_keys($result['written']));
        $this->assertSame([], $result['rejected']);
        $this->assertSame([$logged[0], $logged[1] + 1], [$this->logged('forcelogin'), $this->logged('cachejs')]);
    }

    /**
     * Reset writes every declared setting, logs the ones that change and runs the setting's own callback.
     */
    public function test_reset_writes_every_declared_setting(): void {
        $this->file('prod.initial.php', [
            "\$defaults['moodle']['forcelogin'] = 1;",
            "\$defaults['moodle']['cachejs'] = 0;",
        ]);
        set_config('forcelogin', '1');
        set_config('cachejs', '1');
        set_config('jsrev', 1);
        $logged = [$this->logged('forcelogin'), $this->logged('cachejs')];

        $plan = $this->applier()->plan(initial_apply::MODE_RESET);
        $this->assertSame(initial_apply::ACTION_SAME, $plan['rows']['none/forcelogin']['action']);
        $this->assertSame(initial_apply::ACTION_CHANGE, $plan['rows']['none/cachejs']['action']);
        $this->assertSame('1', $plan['rows']['none/cachejs']['current']);
        $this->assertSame('0', $plan['rows']['none/cachejs']['initial']);
        $result = $this->applier()->apply(initial_apply::MODE_RESET);

        $this->assertSame('0', $this->row('cachejs'));
        $this->assertSame(['none/cachejs'], array_keys($result['written']));
        $this->assertSame([$logged[0], $logged[1] + 1], [$this->logged('forcelogin'), $this->logged('cachejs')]);
        $this->assertNotSame('1', $this->row('jsrev'));
    }

    /**
     * A setting config.php or the forced policy holds is left alone, since its row is not what the site reads.
     */
    public function test_leaves_forced_settings_alone(): void {
        global $CFG;
        $this->file('prod.initial.php', [
            "\$defaults['moodle']['forcelogin'] = 1;",
            "\$defaults['quiz']['timelimit'] = ['v' => 1, 'u' => 60];",
        ]);
        set_config('forcelogin', '0');
        set_config('timelimit', '0', 'quiz');
        $CFG->config_php_settings['forcelogin'] = '0';
        $CFG->forced_plugin_settings['quiz']['timelimit'] = '0';

        $plan = $this->applier()->plan(initial_apply::MODE_RESET);
        $this->assertSame(initial_apply::ACTION_FORCED, $plan['rows']['none/forcelogin']['action']);
        $this->assertSame(initial_apply::ACTION_FORCED, $plan['rows']['quiz/timelimit']['action']);
        $this->applier()->apply(initial_apply::MODE_RESET);
        $this->assertSame('0', $this->row('forcelogin'));
        $this->assertSame('0', $this->row('timelimit', 'quiz'));

        unset($CFG->config_php_settings['forcelogin'], $CFG->forced_plugin_settings['quiz']);
        $this->applier()->apply(initial_apply::MODE_RESET);
        $this->assertSame('1', $this->row('forcelogin'));
        $this->assertSame('60', $this->row('timelimit', 'quiz'));
    }

    /**
     * What the export refuses is never written, however it got into the file: a secret, a bootstrap key, a path,
     * this plugin's own settings, a theme.
     */
    public function test_never_writes_what_the_export_refuses(): void {
        $this->file('prod.initial.php', [
            "\$defaults['moodle']['smtppass'] = 'planted';",
            "\$defaults['moodle']['dataroot'] = '/tmp/x';",
            "\$defaults['moodle']['pathtodot'] = '/tmp/x';",
            "\$defaults['tool_configascode']['sync_policy_task_enabled'] = 1;",
            "\$defaults['theme_classic']['scss'] = 'a {}';",
            "\$defaults['moodle']['forcelogin'] = 1;",
        ]);
        set_config('smtppass', 'kept');
        set_config('forcelogin', '0');
        $before = $this->row('pathtodot');
        $task = $this->row('sync_policy_task_enabled', 'tool_configascode');

        $plan = $this->applier()->plan(initial_apply::MODE_RESET);
        $this->assertSame(['none/forcelogin'], array_keys($plan['rows']));
        $this->assertCount(5, $plan['unread']);
        $this->assertStringNotContainsString('planted', json_encode($plan));
        $this->applier()->apply(initial_apply::MODE_RESET);

        $this->assertSame('kept', $this->row('smtppass'));
        $this->assertSame($before, $this->row('pathtodot'));
        $this->assertSame($task, $this->row('sync_policy_task_enabled', 'tool_configascode'));
        $this->assertSame('1', $this->row('forcelogin'));
    }

    /**
     * A current value that looks like a secret is never shown.
     */
    public function test_never_shows_a_current_secret(): void {
        $this->file('prod.initial.php', ["\$defaults['moodle']['supportpage'] = 'https://example.com/help';"]);
        set_config('supportpage', 'https://user:hunter2@example.com/help');

        $row = $this->applier()->plan(initial_apply::MODE_RESET)['rows']['none/supportpage'];

        $this->assertTrue($row['hidden']);
        $this->assertNull($row['current']);
        $this->assertStringNotContainsString('hunter2', json_encode($row));
    }

    /**
     * A value the setting would drop, correct or reduce is not written at all.
     *
     * @param string $line The statement of the initial file.
     * @param string $key The setting.
     * @param string $current Its value before.
     */
    #[DataProvider('invalid_value_provider')]
    public function test_writes_no_value_the_setting_would_not_keep(string $line, string $key, string $current): void {
        [$plugin, $name] = explode('/', $key);
        $plugin = ($plugin === 'none') ? null : $plugin;
        $this->file('prod.initial.php', [$line]);
        set_config($name, $current, $plugin);

        $plan = $this->applier()->plan(initial_apply::MODE_RESET);
        $this->assertSame(initial_apply::ACTION_INVALID, $plan['rows'][$key]['action']);
        $this->applier()->apply(initial_apply::MODE_RESET);

        $this->assertSame($current, $this->row($name, $plugin));
    }

    /**
     * Values a setting does not keep as given.
     *
     * @return array
     */
    public static function invalid_value_provider(): array {
        return [
            'not a choice of a select' => ["\$defaults['moodle']['calendar_startwday'] = '9';", 'none/calendar_startwday', '1'],
            'not a value of a checkbox' => ["\$defaults['moodle']['forcelogin'] = 'yes';", 'none/forcelogin', '1'],
            'one item of a multiple select' => [
                "\$defaults['moodle']['userfiltersdefault'] = ['realname', 'nosuchfilter'];",
                'none/userfiltersdefault',
                'username',
            ],
            'not a number' => ["\$defaults['moodle']['gradepointdefault'] = 'soon';", 'none/gradepointdefault', '100'],
        ];
    }

    /**
     * A setting the administration does not list, and one whose value is not one initial value, are not written.
     */
    public function test_leaves_what_it_cannot_write(): void {
        $this->file('prod.initial.php', [
            "\$defaults['moodle']['nosuchsetting'] = 1;",
            "\$defaults['local_nosuchplugin']['enabled'] = 1;",
            "\$defaults['backup']['backup_auto_hour'] = 3;",
        ]);

        $plan = $this->applier()->plan(initial_apply::MODE_RESET);
        $this->assertSame(initial_apply::ACTION_UNKNOWN, $plan['rows']['none/nosuchsetting']['action']);
        $this->assertSame(initial_apply::ACTION_UNKNOWN, $plan['rows']['local_nosuchplugin/enabled']['action']);
        $this->assertSame(initial_apply::ACTION_UNSUPPORTED, $plan['rows']['backup/backup_auto_hour']['action']);
        $hour = $this->row('backup_auto_hour', 'backup');
        $this->applier()->apply(initial_apply::MODE_RESET);

        $this->assertNull($this->row('nosuchsetting'));
        $this->assertNull($this->row('enabled', 'local_nosuchplugin'));
        $this->assertSame($hour, $this->row('backup_auto_hour', 'backup'));
    }

    /**
     * Array settings are stored as the administration stores them, and a file that writes one as text is applied as the
     * value it names.
     */
    public function test_writes_array_settings(): void {
        $this->file('prod.initial.php', [
            "\$defaults['moodle']['showuseridentity'] = ['email' => 1, 'idnumber' => 1];",
            "\$defaults['moodle']['calendar_weekend'] = [0, 6];",
            "\$defaults['tool_dataprivacy']['privacyrequestexpiry'] = ['v' => 2, 'u' => 86400];",
            "\$defaults['moodle']['userfiltersdefault'] = 'realname,username';",
        ]);
        set_config('showuseridentity', 'email');
        set_config('calendar_weekend', '1');
        set_config('privacyrequestexpiry', '604800', 'tool_dataprivacy');
        set_config('userfiltersdefault', 'realname');

        $plan = $this->applier()->plan(initial_apply::MODE_RESET);
        $result = $this->applier()->apply(initial_apply::MODE_RESET);

        $this->assertSame([], $result['rejected']);
        $this->assertSame('email,idnumber', $this->row('showuseridentity'));
        $this->assertSame('65', $this->row('calendar_weekend'));
        $this->assertSame('172800', $this->row('privacyrequestexpiry', 'tool_dataprivacy'));
        $this->assertSame('realname,username', $this->row('userfiltersdefault'));
    }

    /**
     * The environment's file wins over the common one, as when core includes them; a line the reader cannot follow
     * takes its setting out of the plan, so a common value is not written where the environment may say another.
     */
    public function test_merges_the_files_as_core_includes_them(): void {
        $this->file('common.initial.php', [
            "\$defaults['moodle']['forcelogin'] = 1;",
            "\$defaults['moodle']['cachejs'] = 0;",
            "\$defaults['moodle']['langstringcache'] = 0;",
            "\$defaults['moodle']['debugdisplay'] = 1;",
            "\$defaults['moodle']['autologinguests'] = 1;",
            "\$defaults['moodle']['autologinguests'] = getenv('AUTOLOGIN');",
        ]);
        $this->file('prod.initial.php', [
            "\$defaults['moodle']['debugdisplay'] = 0;",
            "require(__DIR__ . '/common.initial.php');",
            "\$defaults['moodle']['forcelogin'] = 0;",
            "\$defaults['moodle']['cachejs'] = getenv('CACHEJS');",
        ]);

        $plan = $this->applier()->plan(initial_apply::MODE_RESET);

        $this->assertSame('0', $plan['rows']['none/forcelogin']['initial']);
        $this->assertSame('prod.initial.php', $plan['rows']['none/forcelogin']['file']);
        $this->assertSame('0', $plan['rows']['none/langstringcache']['initial']);
        $this->assertSame('common.initial.php', $plan['rows']['none/langstringcache']['file']);
        $this->assertSame('1', $plan['rows']['none/debugdisplay']['initial']);
        $this->assertArrayNotHasKey('none/cachejs', $plan['rows']);
        $this->assertArrayNotHasKey('none/autologinguests', $plan['rows']);
        $this->assertSame(['none/autologinguests', 'none/cachejs'], array_column($plan['unread'], 'name'));
    }

    /**
     * A file that cannot be read at all stops the run: the other file's values may be ones it overrides.
     */
    public function test_refuses_when_a_file_is_not_read(): void {
        $this->file('common.initial.php', ["\$defaults['moodle']['forcelogin'] = 1;"]);
        set_config('forcelogin', '0');
        $outside = make_request_directory() . '/elsewhere.php';
        file_put_contents($outside, "<?php\n");
        symlink($outside, $this->directory . '/prod.initial.php');
        $reason = get_string('applyrefused_unreadfile', 'tool_configascode', 'prod.initial.php');

        $this->assertSame($reason, $this->applier()->plan(initial_apply::MODE_RESET)['refusal']);
        try {
            $this->applier()->apply(initial_apply::MODE_RESET);
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused', $e->errorcode);
        }
        $this->assertSame('0', $this->row('forcelogin'));

        unlink($this->directory . '/prod.initial.php');
        $this->applier()->apply(initial_apply::MODE_RESET);
        $this->assertSame('1', $this->row('forcelogin'));
    }

    /**
     * A reset writes values only: the advanced and locked flags an administrator set stay. A setting that had no value
     * gets its flags' defaults, as at install.
     */
    public function test_keeps_the_flags_of_a_setting_that_has_a_value(): void {
        $this->file('prod.initial.php', ["\$defaults['quiz']['timelimit'] = ['v' => 1, 'u' => 60];"]);
        set_config('timelimit', '0', 'quiz');
        set_config('timelimit_locked', '1', 'quiz');

        $this->applier()->apply(initial_apply::MODE_RESET);
        $this->assertSame('60', $this->row('timelimit', 'quiz'));
        $this->assertSame('1', $this->row('timelimit_locked', 'quiz'));

        unset_config('timelimit', 'quiz');
        unset_config('timelimit_locked', 'quiz');
        $this->applier()->apply(initial_apply::MODE_MISSING);
        $this->assertSame('60', $this->row('timelimit', 'quiz'));
        $this->assertSame('', $this->row('timelimit_locked', 'quiz'));
    }

    /**
     * A setting that stores something other than what it was given is reported, not counted as written.
     */
    public function test_reports_a_setting_that_stored_another_value(): void {
        global $DB;
        $this->file('prod.initial.php', [
            "\$defaults['moodle']['fullname'] = '  Spaced name  ';",
            "\$defaults['moodle']['forcelogin'] = 1;",
        ]);
        set_config('forcelogin', '0');

        $result = $this->applier()->apply(initial_apply::MODE_RESET);

        $this->assertSame(['none/forcelogin'], array_keys($result['written']));
        $this->assertSame(['none/fullname'], array_keys($result['rejected']));
        $this->assertSame(get_string('apply_notkept', 'tool_configascode'), $result['rejected']['none/fullname']['error']);
        $this->assertSame('Spaced name', $DB->get_field('course', 'fullname', ['id' => SITEID]));
    }

    /**
     * A run writes what its preview showed and nothing that only appears with it: enabling analytics lists settings the
     * preview called unknown, one of them a directory the export refuses. They are in the next preview, judged afresh,
     * by the same object.
     */
    public function test_writes_only_what_the_preview_showed(): void {
        set_config('enableanalytics', '0');
        unset_config('percentonline', 'analytics');
        unset_config('modeloutputdir', 'analytics');
        $this->file('prod.initial.php', [
            "\$defaults['moodle']['enableanalytics'] = 1;",
            "\$defaults['analytics']['percentonline'] = '50';",
            "\$defaults['analytics']['modeloutputdir'] = '/tmp/models';",
        ]);
        $apply = $this->applier();

        $plan = $apply->plan(initial_apply::MODE_RESET);
        $this->assertSame(initial_apply::ACTION_UNKNOWN, $plan['rows']['analytics/percentonline']['action']);
        $this->assertSame(initial_apply::ACTION_UNKNOWN, $plan['rows']['analytics/modeloutputdir']['action']);
        $result = $apply->apply(initial_apply::MODE_RESET, $plan['hash']);

        $this->assertSame(['none/enableanalytics'], array_keys($result['written']));
        $this->assertSame(1, $result['pending']);
        $this->assertNull($this->row('percentonline', 'analytics'));
        $this->assertNull($this->row('modeloutputdir', 'analytics'));

        $second = $apply->plan(initial_apply::MODE_RESET);
        $this->assertSame(initial_apply::ACTION_CREATE, $second['rows']['analytics/percentonline']['action']);
        $this->assertArrayNotHasKey('analytics/modeloutputdir', $second['rows']);
        $this->assertSame(['analytics/modeloutputdir'], array_column($second['unread'], 'name'));
        $result = $apply->apply(initial_apply::MODE_RESET, $second['hash']);

        $this->assertSame(0, $result['pending']);
        $this->assertSame('50', $this->row('percentonline', 'analytics'));
        $this->assertNull($this->row('modeloutputdir', 'analytics'));
    }

    /**
     * A statement that names no setting may change any of them, so nothing is applied. Moodle's own guard is not one.
     */
    public function test_refuses_a_statement_it_cannot_follow(): void {
        $this->file('common.initial.php', ["\$defaults['moodle']['forcelogin'] = 1;"]);
        $this->file('prod.initial.php', [
            "defined('MOODLE_INTERNAL') || die();",
            "if (getenv('X')) {",
            "    \$defaults['moodle']['forcelogin'] = 0;",
            "}",
        ]);
        set_config('forcelogin', '0');

        $reason = get_string('applyrefused_unreadstatement', 'tool_configascode', ['file' => 'prod.initial.php', 'line' => 3]);
        $this->assertSame($reason, $this->applier()->plan(initial_apply::MODE_RESET)['refusal']);
        try {
            $this->applier()->apply(initial_apply::MODE_RESET);
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused', $e->errorcode);
        }
        $this->assertSame('0', $this->row('forcelogin'));

        $this->file('prod.initial.php', ["defined('MOODLE_INTERNAL') || die();"]);
        $this->assertSame([], $this->applier()->plan(initial_apply::MODE_RESET)['unread']);
        $this->applier()->apply(initial_apply::MODE_RESET);
        $this->assertSame('1', $this->row('forcelogin'));
    }

    /**
     * A save that throws is reported for its setting, and the run goes on to the ones after it.
     */
    public function test_a_save_that_throws_does_not_end_the_run(): void {
        $this->preventResetByRollback();
        $this->file('prod.initial.php', [
            "\$defaults['moodle']['forcelogin'] = 1;",
            "\$defaults['moodle']['fullname'] = '" . str_repeat('a', 2000) . "';",
            "\$defaults['quiz']['timelimit'] = ['v' => 1, 'u' => 60];",
        ]);
        set_config('forcelogin', '0');
        set_config('timelimit', '0', 'quiz');

        $result = $this->applier()->apply(initial_apply::MODE_RESET);

        $this->assertSame(['none/forcelogin', 'quiz/timelimit'], array_keys($result['written']));
        $this->assertSame(['none/fullname'], array_keys($result['rejected']));
        $this->assertSame('60', $this->row('timelimit', 'quiz'));
    }

    /**
     * A statement that names one setting but can change others stops the run, as one that names none does.
     *
     * @param string $statement A line of the environment's initial file.
     */
    #[DataProvider('spreading_statement_provider')]
    public function test_refuses_a_statement_that_changes_more_than_it_names(string $statement): void {
        $this->file('common.initial.php', ["\$defaults['moodle']['forcelogin'] = 1;"]);
        $this->file('prod.initial.php', [$statement]);
        set_config('forcelogin', '0');

        $reason = get_string('applyrefused_unreadstatement', 'tool_configascode', ['file' => 'prod.initial.php', 'line' => 2]);
        $this->assertSame($reason, $this->applier()->plan(initial_apply::MODE_RESET)['refusal']);
        $this->assertSame('0', $this->row('forcelogin'));
    }

    /**
     * Statements that reach past the setting on their left side.
     *
     * @return array
     */
    public static function spreading_statement_provider(): array {
        $other = "\$defaults['moodle']['forcelogin']";
        $named = "\$defaults['moodle']['cachejs']";
        return [
            'a chain' => ["{$named} = {$other} = 0;"],
            'a chain through another variable' => ["{$named} = \$value = 0;"],
            'a read of another setting' => ["{$named} = {$other};"],
            'a chain of the denylist variable' => ["\$denylist = {$other} = 0;"],
            'a reference' => ["{$named} = &{$other};"],
            'a compound assignment' => ["{$named} = ({$other} .= '0');"],
            'an increment' => ["{$named} = {$other}++;"],
            'an include' => ["{$named} = include(__DIR__ . '/other.php');"],
            'an exit' => ["{$named} = die();"],
            'a subscript below the setting' => ["{$named}['x'] = 1;"],
            'a call that takes the array' => ["{$named} = array_pop(\$defaults['moodle']);"],
            'another array of the same shape' => ["\$denylist['moodle']['forcelogin'] = 0;"],
            'a name that cannot be shown' => ["\$defaults['moodle']['force-login'] = getenv('X');"],
        ];
    }

    /**
     * A setting's line that reaches an initial plugin list, throws or runs a shell command is not contained: the settings'
     * run refuses the file and the initial lists are not applied. The control, the same line calling a plain function,
     * leaves only its own setting out and the lists apply.
     *
     * @param string $expression The right side of the setting's line.
     */
    #[DataProvider('uncontained_expression_provider')]
    public function test_a_line_that_reaches_the_lists_throws_or_runs_a_shell_is_not_contained(string $expression): void {
        $lines = fn(string $right): array => [
            '$initialdenylist = [];',
            "\$initialdenylist[] = 'mod_wiki';",
            "\$defaults['moodle']['cachejs'] = {$right};",
            "\$defaults['moodle']['forcelogin'] = 1;",
        ];
        set_config('forcelogin', '0');
        $reason = get_string('applyrefused_unreadstatement', 'tool_configascode', ['file' => 'prod.initial.php', 'line' => 4]);

        $lists = function (): array {
            $reader = new testable_policy_reader(new presetshelper(''));
            $reader->directory = $this->directory;
            $read = $reader->read('prod')['files'];
            return initial_plugin_lists::resolve($read['commoninitial'], $read['envinitial']);
        };

        $this->file('prod.initial.php', $lines($expression));
        $this->assertSame($reason, $this->applier()->plan(initial_apply::MODE_RESET)['refusal']);
        try {
            $this->applier()->apply(initial_apply::MODE_RESET);
            $this->fail('The file was applied.');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused', $e->errorcode);
        }
        $this->assertSame('0', $this->row('forcelogin'));
        $this->assertNull($lists()['denylist']['entries']);

        $this->file('prod.initial.php', $lines("getenv('X')"));
        $plan = $this->applier()->plan(initial_apply::MODE_RESET);
        $this->assertNull($plan['refusal']);
        $this->assertSame(['none/cachejs'], array_column($plan['unread'], 'name'));
        $this->assertSame(['mod_wiki'], $lists()['denylist']['entries']);
        $this->applier()->apply(initial_apply::MODE_RESET);
        $this->assertSame('1', $this->row('forcelogin'));
    }

    /**
     * Right sides of a setting's line that reach past it although they assign nothing.
     *
     * @return array
     */
    public static function uncontained_expression_provider(): array {
        return [
            'a push to the initial denylist' => ["array_push(\$initialdenylist, 'mod_forum')"],
            'a read of the initial allowlist' => ['$initialallowlist[0]'],
            'a throw' => ["getenv('X') ?: throw \$error"],
            'a shell command' => [chr(96) . 'id' . chr(96)],
            'an extract into the lists' => ["extract(['initialdenylist' => ['mod_forum']])"],
            'a qualified extract' => ["\\extract(['initialdenylist' => ['mod_forum']])"],
            'a call that writes' => ["set_config('x', 'y')"],
            'a method call' => ["getenv('X')->run()"],
            'a call on a string' => ["'set_config'('x', 'y')"],
            'a new object' => ['new \\stdClass'],
            'a class constant' => ['\\core\\output\\icon_system::FONTAWESOME'],
            'a filter with a callback' => ["filter_var('x', FILTER_CALLBACK, ['options' => 'phpinfo'])"],
            'a call on an interpolated string' => ['"$fn"(\'x\')'],
            'a call on a braced interpolation' => ['"{$fn}"(\'x\')'],
            'a constant read by name' => ["constant('\\\\core\\\\output\\\\icon_system::FONTAWESOME')"],
            'a constant tested by name' => ["defined('\\\\core\\\\output\\\\icon_system::FONTAWESOME')"],
            'a reference' => ['&$other'],
            'a clone' => ['clone $CFG'],
            'a print' => ["print 'x'"],
            'the globals' => ["\$GLOBALS['initialdenylist']"],
            'a count written by reference' => ["str_replace('a', 'b', 'c', \$CFG)"],
            'a division by zero' => ['1 % 0'],
            'a maximum of nothing' => ['max([])'],
            'a string function of a value that may be false' => ["trim(getenv('X'))"],
            'an object in a concatenation' => ["\$CFG->wwwroot . '/x'"],
            'a constant that may be undefined' => ['TOOL_CONFIGASCODE_UNDEFINED'],
            'a read call with a second argument' => ["intval(getenv('X'), 16)"],
            'getenv without its name' => ['getenv()'],
            'getenv of null' => ['getenv(null)'],
            'a minus on a string' => ["-'x'"],
            'a call on a grouped result' => ["(getenv('X'))('y')"],
            'an array' => ["[getenv('X')]"],
            'two unparenthesised ternaries' => ["getenv('X') ? 1 : (getenv('Y') ? 2 : 3) ? 4 : 5"],
            'arithmetic on a number' => ['1 - 1'],
            'a variable' => ['$value'],
            'a chain too long to compile everywhere' => [implode(' && ', array_fill(0, 50, "getenv('X')"))],
            'a named argument of a plain name' => ['intval(true: 1)'],
            'a null named argument' => ["strval(null: 'a')"],
            'a colon in a ternary branch' => ["getenv('X') ? boolval(false: 1) : 2"],
            'getenv of an expression that begins with a name' => ["getenv('X' ? null : null)"],
            'getenv of the array getenv returns' => ["getenv('' ? '' : getenv('X' ? null : null))"],
        ];
    }

    /**
     * A setting's line built only from forms that can neither write nor stop core's include is left out, and the rest of
     * the file applies: literals, getenv() of a name, intval(), boolval(), floatval() and strval() of one argument, a
     * cast, a comparison, a logical operator, a ternary, a null coalescing and a concatenation.
     *
     * @param string $expression The right side of the setting's line.
     */
    #[DataProvider('contained_expression_provider')]
    public function test_a_line_that_can_neither_write_nor_stop_is_left_out(string $expression): void {
        set_config('forcelogin', '0');
        $this->file('prod.initial.php', [
            "\$defaults['moodle']['cachejs'] = {$expression};",
            "\$defaults['moodle']['forcelogin'] = 1;",
        ]);

        $plan = $this->applier()->plan(initial_apply::MODE_RESET);

        $this->assertNull($plan['refusal']);
        $this->assertSame(['none/cachejs'], array_column($plan['unread'], 'name'));
        $this->applier()->apply(initial_apply::MODE_RESET);
        $this->assertSame('1', $this->row('forcelogin'));
    }

    /**
     * Right sides that can neither write nor end core's include of the file.
     *
     * @return array
     */
    public static function contained_expression_provider(): array {
        return [
            'getenv of a name' => ["getenv('X')"],
            'a qualified getenv' => ["\\getenv('X')"],
            'a default' => ["getenv('X') ?: 'a'"],
            'a coalescing' => ["getenv('X') ?? null"],
            'an integer of it' => ["intval(getenv('X'))"],
            'a cast' => ["(bool) getenv('X')"],
            'a comparison' => ["getenv('X') === 'yes'"],
            'a ternary' => ["getenv('X') ? 1 : -1"],
            'a negation' => ["!getenv('X')"],
            'a concatenation' => ["'a' . getenv('X')"],
            'a grouping' => ["(getenv('X') ?: 'a') . 'b'"],
            'a ternary in each branch' => ["getenv('X') ? (getenv('Y') ? 1 : 2) : (getenv('Z') ? 3 : 4)"],
            'a negative float' => ["getenv('X') ? -1.5 : 0"],
            'a plain name' => ["getenv('X') ? TRUE : null"],
            'a chain within the bound' => [implode(' && ', array_fill(0, 40, "getenv('X')"))],
            'a string of it' => ["strval(floatval(getenv('X')))"],
            'a ternary in a call' => ["intval(getenv('X') ? 1 : 2)"],
            'a short ternary in a call' => ["strval(getenv('X') ?: 'a')"],
        ];
    }

    /**
     * A call the server disables throws in core's include, so a line making one is not contained and the file is
     * refused; the control, the same file read on a server that runs the call, leaves the line out and applies the rest.
     *
     * @param string $expression The right side of the setting's line.
     */
    #[DataProvider('disabled_call_provider')]
    public function test_a_line_calling_a_disabled_function_is_not_contained(string $expression): void {
        set_config('forcelogin', '0');
        $this->file('prod.initial.php', [
            "\$defaults['moodle']['cachejs'] = {$expression};",
            "\$defaults['moodle']['forcelogin'] = 1;",
        ]);
        $reader = new disabled_calls_policy_reader(new presetshelper(''));
        $reader->directory = $this->directory;
        $disabled = new initial_apply($reader, testable_policy_sync::class);

        $reason = get_string('applyrefused_unreadstatement', 'tool_configascode', ['file' => 'prod.initial.php', 'line' => 2]);
        $this->assertSame($reason, $disabled->plan(initial_apply::MODE_RESET)['refusal']);
        try {
            $disabled->apply(initial_apply::MODE_RESET);
            $this->fail('The file was applied.');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused', $e->errorcode);
        }
        $this->assertSame('0', $this->row('forcelogin'));

        $plan = $this->applier()->plan(initial_apply::MODE_RESET);
        $this->assertNull($plan['refusal']);
        $this->assertSame(['none/cachejs'], array_column($plan['unread'], 'name'));
        $this->applier()->apply(initial_apply::MODE_RESET);
        $this->assertSame('1', $this->row('forcelogin'));
    }

    /**
     * Contained lines that call a function {@see disabled_calls_policy_reader} disables.
     *
     * @return array
     */
    public static function disabled_call_provider(): array {
        return [
            'getenv' => ["getenv('X')"],
            'a qualified getenv' => ["\\getenv('X')"],
            'intval inside a call that runs' => ["strval(intval('1'))"],
        ];
    }

    /**
     * A require_once of the common file does nothing, since core's loader has included it already; and a value the
     * common file writes in a way that cannot be read still overwrites a line above its require.
     */
    public function test_follows_the_include_of_the_common_file_as_core_runs_it(): void {
        $this->file('common.initial.php', [
            "\$defaults['moodle']['forcelogin'] = 0;",
            "\$defaults['moodle']['cachejs'] = getenv('CACHEJS');",
        ]);
        $this->file('prod.initial.php', [
            "\$defaults['moodle']['forcelogin'] = 1;",
            "require_once(__DIR__ . '/common.initial.php');",
        ]);
        $plan = $this->applier()->plan(initial_apply::MODE_RESET);
        $this->assertSame('1', $plan['rows']['none/forcelogin']['initial']);
        $this->assertSame('prod.initial.php', $plan['rows']['none/forcelogin']['file']);

        $this->file('prod.initial.php', [
            "\$defaults['moodle']['cachejs'] = 1;",
            "\$defaults['moodle']['langstringcache'] = 1;",
            "require(__DIR__ . '/common.initial.php');",
        ]);
        $plan = $this->applier()->plan(initial_apply::MODE_RESET);
        $this->assertArrayNotHasKey('none/cachejs', $plan['rows']);
        $this->assertSame('1', $plan['rows']['none/langstringcache']['initial']);
    }

    /**
     * An error raised after the value was stored says so, instead of reading as a setting that was not written.
     */
    public function test_a_value_stored_before_the_error_is_said_to_be_saved(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $setting = new class ('tool_configascode_test/value', 'Value', '', '', PARAM_RAW) extends \admin_setting_configtext {
            /**
             * Fails as a callback run after a save can.
             *
             * @param mixed $original The value before.
             * @return bool
             * @throws \coding_exception Always.
             */
            public function post_write_settings($original) {
                throw new \coding_exception('after the save');
            }
        };
        $write = new \ReflectionMethod(initial_apply::class, 'write_one');

        $error = $write->invoke($this->applier(), $setting, 'abc');

        $message = (new \coding_exception('after the save'))->getMessage();
        $this->assertSame(get_string('apply_savedthenfailed', 'tool_configascode', $message), $error);
        $this->assertSame('abc', $this->row('value', 'tool_configascode_test'));
    }
}
