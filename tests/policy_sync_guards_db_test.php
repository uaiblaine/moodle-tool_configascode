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
 * Refusal tests of the policy synchronisation: what it must never write, and when it must write nothing.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\local\declared_policy;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testable_policy_sync.php');
require_once(__DIR__ . '/fixtures/refusing_lock_factory.php');
require_once(__DIR__ . '/fixtures/constant_named_policy_sync.php');
require_once(__DIR__ . '/fixtures/recording_transaction.php');

/**
 * Refusal tests of the policy synchronisation, each beside the control that writes.
 */
#[CoversClass(policy_sync::class)]
#[CoversClass(declared_policy::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class policy_sync_guards_db_test extends advanced_testcase {
    /** A core setting the policy declares. */
    private const DECLARED = 'tool_configascode_test_declared';
    /** A core setting config.php forces outside the policy. */
    private const CONFIGONLY = 'tool_configascode_test_configonly';
    /** A core setting whose name looks secret. */
    private const SECRET = 'tool_configascode_test_smtppass';
    /** A core setting whose name is masked in the log but is not secret. */
    private const SENSITIVE = 'tool_configascode_test_licensecode';
    /** A plugin the tests write settings of. */
    private const PLUGIN = 'mod_forum';
    /** A plugin setting the policy declares. */
    private const PLUGINDECLARED = 'tool_configascode_test_plugindeclared';
    /** A plugin setting config.php forces outside the policy. */
    private const PLUGINCONFIGONLY = 'tool_configascode_test_pluginconfigonly';
    /** A plugin setting whose name looks secret. */
    private const PLUGINSECRET = 'tool_configascode_test_bind_pw';

    /** @var string[] Messages the synchronisation logged. */
    private array $messages = [];

    /**
     * Seeds a row for every setting, forgets any recorded policy and captures the log.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        declared_policy::reset();
        testable_policy_sync::reset();
        foreach ([self::DECLARED, self::CONFIGONLY, self::SECRET, self::SENSITIVE] as $name) {
            set_config($name, 'before');
        }
        foreach ([self::PLUGINDECLARED, self::PLUGINCONFIGONLY, self::PLUGINSECRET] as $name) {
            set_config($name, 'before', self::PLUGIN);
        }
        // An administrator accepted 'prod': the synchronisation never records the first environment itself.
        set_config('configenv', 'prod', 'tool_configascode');
        $this->messages = [];
        policy_sync::set_logger(function (string $message): void {
            $this->messages[] = $message;
        });
    }

    /**
     * Forgets the recorded policy and restores the silent logger.
     */
    protected function tearDown(): void {
        declared_policy::reset();
        testable_policy_sync::reset();
        policy_sync::set_logger(null);
        policy_sync::set_sync_write_hook(null);
        parent::tearDown();
    }

    /**
     * Records a policy that declared the given settings, as tool_configascode_apply_policy() would.
     *
     * @param array $core Core settings by name.
     * @param array $plugins Plugin settings by plugin and name.
     * @param string $environment Environment name.
     * @param bool $fellback Whether default.php stood in for the environment.
     * @return void
     */
    private function declare_policy(array $core, array $plugins, string $environment = 'prod', bool $fellback = false): void {
        declared_policy::reset();
        declared_policy::record(
            ['forced_plugin_settings' => []],
            $core + ['forced_plugin_settings' => $plugins],
            $environment,
            $fellback
        );
    }

    /**
     * Returns a core setting's stored value.
     *
     * @param string $name Setting name.
     * @return string|false
     */
    private function stored(string $name): string|false {
        global $DB;
        return $DB->get_field('config', 'value', ['name' => $name]);
    }

    /**
     * Returns a plugin setting's stored value.
     *
     * @param string $name Setting name.
     * @return string|false
     */
    private function stored_plugin(string $name): string|false {
        global $DB;
        return $DB->get_field('config_plugins', 'value', ['plugin' => self::PLUGIN, 'name' => $name]);
    }

    /**
     * A value config.php forces on its own is never written; the policy's own values are (S1, S2).
     */
    public function test_sync_writes_only_what_the_policy_declared(): void {
        global $CFG;

        $CFG->config_php_settings = [self::CONFIGONLY => 'configphp', self::DECLARED => 'policy'];
        $CFG->forced_plugin_settings = [self::PLUGIN => [
            self::PLUGINCONFIGONLY => 'configphp',
            self::PLUGINDECLARED => 'policy',
        ]];
        $this->declare_policy([self::DECLARED => 'policy'], [self::PLUGIN => [self::PLUGINDECLARED => 'policy']]);

        $this->assertTrue(testable_policy_sync::sync_if_needed());

        $this->assertSame('policy', $this->stored(self::DECLARED));
        $this->assertSame('policy', $this->stored_plugin(self::PLUGINDECLARED));
        $this->assertSame('before', $this->stored(self::CONFIGONLY));
        $this->assertSame('before', $this->stored_plugin(self::PLUGINCONFIGONLY));
    }

    /**
     * The hash covers only the declared settings: what config.php forces on its own does not change it.
     */
    public function test_hash_ignores_values_config_php_forces_on_its_own(): void {
        global $CFG;

        $this->declare_policy([self::DECLARED => 'policy'], []);
        $CFG->config_php_settings = [self::CONFIGONLY => 'one'];
        $hashone = policy_sync::get_policy_config_hash();
        $CFG->config_php_settings = [self::CONFIGONLY => 'two'];
        $this->assertSame($hashone, policy_sync::get_policy_config_hash());

        $this->declare_policy([self::DECLARED => 'changed'], []);
        $this->assertNotSame($hashone, policy_sync::get_policy_config_hash());
    }

    /**
     * A declared setting whose name looks secret is never written, core or plugin; the others are.
     */
    public function test_sync_never_writes_secret_names(): void {
        $this->declare_policy(
            [self::DECLARED => 'policy', self::SECRET => 'hunter2'],
            [self::PLUGIN => [self::PLUGINSECRET => 'hunter2']]
        );

        $this->assertTrue(testable_policy_sync::sync_if_needed());

        $this->assertSame('policy', $this->stored(self::DECLARED));
        $this->assertSame('before', $this->stored(self::SECRET));
        $this->assertSame('before', $this->stored_plugin(self::PLUGINSECRET));
    }

    /**
     * Every password-type admin setting of core and the standard plugins has a name the secret pattern matches.
     *
     * The synchronisation decides by name alone (the admin tree is not built in cron or the CLI); this keeps
     * the pattern in step with the settings core marks as passwords.
     */
    public function test_secret_pattern_covers_every_standard_password_setting(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');

        $this->setAdminUser();
        $names = [];
        $this->collect_password_settings(admin_get_root(true, false), $names);

        $this->assertNotEmpty($names);
        foreach ($names as $name) {
            $this->assertTrue(policy_sync::is_secret_name($name), "The secret pattern misses '{$name}'.");
        }
        $this->assertFalse(policy_sync::is_secret_name(self::DECLARED));
    }

    /**
     * Walks the admin tree and collects the names of password-type settings of core and standard plugins.
     *
     * @param mixed $node A tree node.
     * @param array $names Collected names.
     * @return void
     */
    private function collect_password_settings($node, array &$names): void {
        if (method_exists($node, 'get_children')) {
            foreach ($node->get_children() as $child) {
                $this->collect_password_settings($child, $names);
            }
        }
        if (!$node instanceof \admin_settingpage || !is_object($node->settings)) {
            return;
        }
        foreach ($node->settings as $setting) {
            $password = $setting instanceof \admin_setting_configpasswordunmask
                || $setting instanceof \admin_setting_encryptedpassword;
            if ($password && $this->is_standard($setting->plugin)) {
                $names[] = $setting->name;
            }
        }
    }

    /**
     * Whether a setting's plugin is core or a standard plugin.
     *
     * @param ?string $plugin The setting's plugin.
     * @return bool
     */
    private function is_standard(?string $plugin): bool {
        if (empty($plugin) || $plugin === 'moodle') {
            return true;
        }
        [$type, $name] = \core_component::normalize_component($plugin);
        if ($type === 'core') {
            return true;
        }
        return in_array($name, \core_plugin_manager::standard_plugins_list($type) ?: [], true);
    }

    /**
     * config_log masks both values of a sensitive name and keeps both of an ordinary one.
     */
    public function test_config_log_masks_sensitive_values(): void {
        global $DB;

        $this->declare_policy([self::DECLARED => 'policy', self::SENSITIVE => 'newkey'], []);
        $this->assertTrue(testable_policy_sync::sync_if_needed());

        $this->assertSame('newkey', $this->stored(self::SENSITIVE));
        $sensitive = $DB->get_record('config_log', ['name' => self::SENSITIVE], '*', MUST_EXIST);
        $this->assertSame('********', $sensitive->oldvalue);
        $this->assertSame('********', $sensitive->value);

        $ordinary = $DB->get_record('config_log', ['name' => self::DECLARED], '*', MUST_EXIST);
        $this->assertSame('before', $ordinary->oldvalue);
        $this->assertSame('policy', $ordinary->value);
    }

    /**
     * config_log keeps the value the row held, not the forced value get_config() returns (S8).
     */
    public function test_config_log_old_value_is_the_stored_one(): void {
        global $CFG, $DB;

        $CFG->config_php_settings = [self::DECLARED => 'policy'];
        $CFG->{self::DECLARED} = 'policy';
        $this->assertSame('policy', get_config('core', self::DECLARED));
        $this->declare_policy([self::DECLARED => 'policy'], []);

        $this->assertTrue(testable_policy_sync::sync_if_needed());

        $log = $DB->get_record('config_log', ['name' => self::DECLARED], '*', MUST_EXIST);
        $this->assertSame('before', $log->oldvalue);
        $this->assertSame('policy', $log->value);
    }

    /**
     * Without the bootstrap nothing is written; with it the same policy is.
     */
    public function test_sync_refuses_without_bootstrap(): void {
        $this->declare_policy([self::DECLARED => 'policy'], []);
        testable_policy_sync::$bootstrap = false;

        $this->assertFalse(testable_policy_sync::sync_if_needed());
        $this->assertSame('before', $this->stored(self::DECLARED));
        $this->assertFalse(get_config('tool_configascode', 'confighash'));
        $this->assertContains(get_string('syncrefused_bootstrap', 'tool_configascode'), $this->messages);

        testable_policy_sync::$bootstrap = true;
        $this->assertTrue(testable_policy_sync::sync_if_needed());
        $this->assertSame('policy', $this->stored(self::DECLARED));
    }

    /**
     * A process that applied no policy writes nothing, even with the bootstrap constant.
     */
    public function test_sync_refuses_when_no_policy_was_recorded(): void {
        $this->assertFalse(testable_policy_sync::sync_if_needed());
        $this->assertFalse(get_config('tool_configascode', 'confighash'));
        $this->assertContains(get_string('syncrefused_bootstrap', 'tool_configascode'), $this->messages);
    }

    /**
     * When default.php stood in for an environment without its own policy nothing is written.
     */
    public function test_sync_refuses_when_default_stood_in(): void {
        $this->declare_policy([self::DECLARED => 'policy'], [], 'qa', true);

        $this->assertFalse(testable_policy_sync::sync_if_needed());
        $this->assertSame('before', $this->stored(self::DECLARED));
        $this->assertContains(get_string('syncrefused_fallback', 'tool_configascode'), $this->messages);

        set_config('configenv', 'qa', 'tool_configascode');
        $this->declare_policy([self::DECLARED => 'policy'], [], 'qa', false);
        $this->assertTrue(testable_policy_sync::sync_if_needed());
        $this->assertSame('policy', $this->stored(self::DECLARED));
    }

    /**
     * A node whose environment is not the stored one writes nothing; the stored one writes.
     */
    public function test_sync_refuses_when_environment_differs(): void {
        set_config('configenv', 'stage', 'tool_configascode');
        $this->declare_policy([self::DECLARED => 'policy'], [], 'prod');

        $this->assertFalse(testable_policy_sync::sync_if_needed());
        $this->assertSame('before', $this->stored(self::DECLARED));
        $this->assertSame('stage', get_config('tool_configascode', 'configenv'));
        $this->assertContains(
            get_string('syncrefused_environment', 'tool_configascode', (object)['current' => 'prod', 'stored' => 'stage']),
            $this->messages
        );

        $this->declare_policy([self::DECLARED => 'policy'], [], 'stage');
        $this->assertTrue(testable_policy_sync::sync_if_needed());
        $this->assertSame('policy', $this->stored(self::DECLARED));
    }

    /**
     * The environment check reads the row, not a value a policy forces for the setting.
     */
    public function test_environment_check_ignores_a_forced_value(): void {
        global $CFG;

        set_config('configenv', 'stage', 'tool_configascode');
        $CFG->forced_plugin_settings = ['tool_configascode' => ['configenv' => 'prod']];
        $this->declare_policy([self::DECLARED => 'policy'], ['tool_configascode' => ['configenv' => 'prod']], 'prod');

        $this->assertFalse(testable_policy_sync::sync_if_needed());
        $this->assertSame('before', $this->stored(self::DECLARED));
    }

    /**
     * While no environment is stored the synchronisation writes nothing, whichever node runs first and however
     * the policy reads; accepting an environment is the one step that records it, and then the node writes.
     */
    public function test_sync_refuses_until_an_environment_is_accepted(): void {
        unset_config('configenv', 'tool_configascode');
        $this->declare_policy([self::DECLARED => 'policy'], [self::PLUGIN => [self::PLUGINDECLARED => 'policy']], 'prod');

        foreach (['prod', 'stage', 'default'] as $environment) {
            $this->declare_policy([self::DECLARED => 'policy'], [self::PLUGIN => [self::PLUGINDECLARED => 'policy']], $environment);
            $this->assertFalse(testable_policy_sync::sync_if_needed(), $environment);
        }

        $this->assertSame('before', $this->stored(self::DECLARED));
        $this->assertSame('before', $this->stored_plugin(self::PLUGINDECLARED));
        $this->assertFalse(get_config('tool_configascode', 'configenv'));
        $this->assertFalse(get_config('tool_configascode', 'confighash'));
        $this->assertContains(get_string('syncrefused_unaccepted', 'tool_configascode'), $this->messages);

        $this->declare_policy([self::DECLARED => 'policy'], [], 'prod');
        $this->assertSame('prod', testable_policy_sync::accept_environment());
        $this->assertTrue(testable_policy_sync::sync_if_needed());
        $this->assertSame('policy', $this->stored(self::DECLARED));
    }

    /**
     * A skipped synchronisation (nothing changed) does not record an environment either.
     */
    public function test_an_unchanged_policy_does_not_record_an_environment(): void {
        unset_config('configenv', 'tool_configascode');
        $this->declare_policy([self::DECLARED => 'before'], [], 'prod');
        set_config('confighash', policy_sync::get_policy_config_hash(), 'tool_configascode');

        $this->assertFalse(testable_policy_sync::sync_if_needed());

        $this->assertFalse(get_config('tool_configascode', 'configenv'));
    }

    /**
     * A successful write leaves the stored environment as the administrator accepted it.
     */
    public function test_a_write_does_not_change_the_stored_environment(): void {
        $this->declare_policy([self::DECLARED => 'policy'], [], 'prod');

        $this->assertTrue(testable_policy_sync::sync_if_needed());

        $this->assertSame('prod', get_config('tool_configascode', 'configenv'));
        $this->assertSame(0, $GLOBALS['DB']->count_records('config_log', ['plugin' => 'tool_configascode', 'name' => 'configenv']));
    }

    /**
     * The lock is free again after a synchronisation that throws, so the next run is not refused for good.
     */
    public function test_the_lock_is_released_when_the_sync_throws(): void {
        $this->declare_policy([self::DECLARED => 'policy'], []);
        testable_policy_sync::$transaction = new recording_transaction($GLOBALS['DB']);
        policy_sync::set_sync_write_hook(function (): void {
            throw new \RuntimeException('write failed');
        });

        try {
            testable_policy_sync::sync_if_needed();
            $this->fail('The failing write should have surfaced.');
        } catch (\RuntimeException $e) {
            $this->assertSame('write failed', $e->getMessage());
        }
        $this->assertSame('before', $this->stored(self::DECLARED));

        $lock = \core\lock\lock_config::get_lock_factory('tool_configascode')->get_lock('policysync', 0);
        $this->assertNotFalse($lock, 'The lock was still held after the exception.');
        $lock->release();

        policy_sync::set_sync_write_hook(null);
        testable_policy_sync::$transaction = null;
        $this->assertTrue(testable_policy_sync::sync_if_needed());
        $this->assertSame('policy', $this->stored(self::DECLARED));
    }

    /**
     * The real bootstrap question reads the constant applypolicy.php defines: a name that is not defined, or
     * not true, refuses; a name defined as true writes (the constant name is the seam, not the question).
     */
    public function test_sync_asks_the_bootstrap_constant(): void {
        $this->declare_policy([self::DECLARED => 'policy'], []);

        constant_named_policy_sync::$constant = 'TOOL_CONFIGASCODE_TEST_NEVER_DEFINED';
        $this->assertFalse(constant_named_policy_sync::sync_if_needed());
        $this->assertSame('before', $this->stored(self::DECLARED));
        $this->assertContains(get_string('syncrefused_bootstrap', 'tool_configascode'), $this->messages);

        if (!defined('TOOL_CONFIGASCODE_TEST_NOT_TRUE')) {
            define('TOOL_CONFIGASCODE_TEST_NOT_TRUE', 'yes');
        }
        constant_named_policy_sync::$constant = 'TOOL_CONFIGASCODE_TEST_NOT_TRUE';
        $this->assertFalse(constant_named_policy_sync::sync_if_needed());
        $this->assertSame('before', $this->stored(self::DECLARED));

        if (!defined('TOOL_CONFIGASCODE_TEST_INCLUDED')) {
            define('TOOL_CONFIGASCODE_TEST_INCLUDED', true);
        }
        constant_named_policy_sync::$constant = 'TOOL_CONFIGASCODE_TEST_INCLUDED';
        $this->assertTrue(constant_named_policy_sync::sync_if_needed());
        $this->assertSame('policy', $this->stored(self::DECLARED));
    }

    /**
     * A second application the process ignored is logged by the synchronisation, and the first record is what it writes.
     */
    public function test_sync_logs_an_ignored_second_application(): void {
        $this->declare_policy([self::DECLARED => 'policy'], []);
        $empty = ['forced_plugin_settings' => []];
        $this->assertFalse(declared_policy::record($empty, $empty, 'prod', false));

        $this->assertTrue(testable_policy_sync::sync_if_needed());

        $this->assertSame('policy', $this->stored(self::DECLARED));
        $this->assertContains(get_string('syncnote_reapplied', 'tool_configascode', 1), $this->messages);
    }

    /**
     * Core names config.php owns, or that decide who logs in or what code runs, are never written and are logged.
     */
    public function test_sync_never_writes_bootstrap_core_names(): void {
        $names = ['siteadmins', 'customscripts', 'themedir', 'pluginsdir', 'auth', 'registerauth', 'alternateloginurl',
            'allowedip', 'blockedip'];
        $declared = [self::DECLARED => 'policy'];
        foreach ($names as $name) {
            set_config($name, 'before');
            $declared[$name] = 'policy';
        }
        $this->declare_policy($declared, []);

        $this->assertTrue(testable_policy_sync::sync_if_needed());

        $this->assertSame('policy', $this->stored(self::DECLARED));
        foreach ($names as $name) {
            $this->assertSame('before', $this->stored($name), $name);
            $this->assertContains(get_string('syncrefused_corename', 'tool_configascode', $name), $this->messages);
        }
    }

    /**
     * Names that hold a key, a signing or encryption secret, a connection string or a token are secret too.
     *
     * @param string $name Setting name.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('key_style_secret_provider')]
    public function test_key_style_names_are_secret(string $name): void {
        $this->assertTrue(policy_sync::is_secret_name($name), $name);
    }

    /**
     * Key-style setting names the synchronisation must not copy.
     *
     * @return array
     */
    public static function key_style_secret_provider(): array {
        return [
            'authkey' => ['authkey'],
            'encryptionkey' => ['encryptionkey'],
            'signingkey' => ['signingkey'],
            'hmacsecret' => ['hmacsecret'],
            'hmac' => ['webhookhmac'],
            'dsn' => ['sentrydsn'],
            'jwt' => ['jwtissuer'],
            'bearer' => ['bearerheader'],
            'cert' => ['clientcert'],
            'encryption' => ['encryptionsalt2'],
            'signing' => ['signingalgorithm'],
        ];
    }

    /**
     * While another process holds the lock nothing is written; with the lock the same policy is.
     */
    public function test_sync_refuses_while_another_process_holds_the_lock(): void {
        global $CFG;

        $this->declare_policy([self::DECLARED => 'policy'], []);
        $CFG->lock_factory = '\\tool_configascode\\refusing_lock_factory';

        $this->assertFalse(testable_policy_sync::sync_if_needed());
        $this->assertSame('before', $this->stored(self::DECLARED));
        $this->assertContains(get_string('syncrefused_locked', 'tool_configascode'), $this->messages);

        unset($CFG->lock_factory);
        $this->assertTrue(testable_policy_sync::sync_if_needed());
        $this->assertSame('policy', $this->stored(self::DECLARED));
    }

    /**
     * Accepting an environment records it, clears the hash and logs the change; the next run writes.
     */
    public function test_accept_environment_records_this_node(): void {
        global $DB;

        set_config('configenv', 'stage', 'tool_configascode');
        set_config('confighash', 'old-hash', 'tool_configascode');
        $this->declare_policy([self::DECLARED => 'policy'], [], 'prod');

        $this->assertSame('prod', testable_policy_sync::accept_environment());

        $this->assertSame('prod', get_config('tool_configascode', 'configenv'));
        $this->assertFalse(get_config('tool_configascode', 'confighash'));
        $log = $DB->get_record('config_log', ['plugin' => 'tool_configascode', 'name' => 'configenv'], '*', MUST_EXIST);
        $this->assertSame('stage', $log->oldvalue);
        $this->assertSame('prod', $log->value);

        $this->assertTrue(testable_policy_sync::sync_if_needed());
        $this->assertSame('policy', $this->stored(self::DECLARED));
    }

    /**
     * Accepting refuses what the synchronisation refuses, and changes nothing.
     */
    public function test_accept_environment_refuses_without_a_policy_of_its_own(): void {
        global $CFG;

        set_config('configenv', 'stage', 'tool_configascode');

        testable_policy_sync::$bootstrap = false;
        $this->declare_policy([self::DECLARED => 'policy'], [], 'prod');
        $this->assert_accept_refused('syncrefused_bootstrap');

        testable_policy_sync::$bootstrap = true;
        $this->declare_policy([self::DECLARED => 'policy'], [], 'qa', true);
        $this->assert_accept_refused('syncrefused_fallback');

        $this->declare_policy([self::DECLARED => 'policy'], [], 'prod');
        $CFG->lock_factory = '\\tool_configascode\\refusing_lock_factory';
        $this->assert_accept_refused('syncrefused_locked');
    }

    /**
     * Asserts accept_environment() throws the given refusal and leaves the stored environment alone.
     *
     * @param string $errorcode Expected error code.
     * @param ?string $expected The environment passed as expected.
     * @return void
     */
    private function assert_accept_refused(string $errorcode, ?string $expected = null): void {
        try {
            testable_policy_sync::accept_environment($expected);
            $this->fail('accept_environment() should have refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
        $this->assertSame('stage', get_config('tool_configascode', 'configenv'));
    }

    /**
     * Core names with a prefix config.php owns, and the new download and deploy keys, are never written and are
     * logged; the declared ordinary setting is.
     */
    public function test_sync_never_writes_bootstrap_prefixed_names(): void {
        $names = ['dbsessions', 'session_handler_class', 'alternative_component_cache', 'xsendfile', 'xsendfilealiases',
            'disableupdateautodeploy'];
        $declared = [self::DECLARED => 'policy'];
        foreach ($names as $name) {
            set_config($name, 'before');
            $declared[$name] = 'policy';
        }
        $this->declare_policy($declared, []);

        $this->assertTrue(testable_policy_sync::sync_if_needed());

        $this->assertSame('policy', $this->stored(self::DECLARED));
        foreach ($names as $name) {
            $this->assertSame('before', $this->stored($name), $name);
            $this->assertContains(get_string('syncrefused_corename', 'tool_configascode', $name), $this->messages);
        }
    }

    /**
     * A forced plugin key that is not a plugin name ('', '0', 'Mod-X') is not recorded; a valid one is.
     */
    public function test_record_keeps_only_valid_plugin_keys(): void {
        declared_policy::reset();
        declared_policy::record(
            ['forced_plugin_settings' => []],
            ['forced_plugin_settings' => [
                '' => [self::DECLARED => 'evil'],
                '0' => [self::DECLARED => 'evil'],
                'Mod-X' => [self::DECLARED => 'evil'],
                self::PLUGIN => [self::PLUGINDECLARED => 'policy'],
            ]],
            'prod',
            false
        );

        $this->assertSame([self::PLUGIN => [self::PLUGINDECLARED => 'policy']], declared_policy::get_plugin_settings());
    }

    /**
     * A forced plugin key with a trailing newline is not a plugin name ('$' alone would accept it); the same name
     * without it is recorded.
     */
    public function test_record_refuses_a_plugin_key_with_a_trailing_newline(): void {
        declared_policy::reset();
        declared_policy::record(
            ['forced_plugin_settings' => []],
            ['forced_plugin_settings' => [
                "mod_forum\n" => [self::DECLARED => 'evil'],
                self::PLUGIN => [self::PLUGINDECLARED => 'policy'],
            ]],
            'prod',
            false
        );

        $this->assertSame([self::PLUGIN => [self::PLUGINDECLARED => 'policy']], declared_policy::get_plugin_settings());
    }

    /**
     * A plugin name of '' or '0' is never written, even where such a config_plugins row exists: core's set_config()
     * would put it in the core table.
     */
    public function test_an_empty_plugin_name_never_reaches_the_core_table(): void {
        global $DB;

        foreach (['', '0'] as $plugin) {
            $DB->insert_record('config_plugins', (object)['plugin' => $plugin, 'name' => self::DECLARED, 'value' => 'before']);
        }
        $method = new \ReflectionMethod(policy_sync::class, 'write_config_value');

        foreach (['', '0'] as $plugin) {
            $method->invoke(null, self::DECLARED, 'evil', $plugin);

            $this->assertSame('before', $this->stored(self::DECLARED), "'{$plugin}'");
            $this->assertSame('before', $DB->get_field('config_plugins', 'value', ['plugin' => $plugin, 'name' => self::DECLARED]));
        }

        $method->invoke(null, self::DECLARED, 'policy', null);
        $this->assertSame('policy', $this->stored(self::DECLARED));
    }

    /**
     * A value that holds a private key or a URL with a password is never written, whatever the setting's name, and
     * is logged by name; a URL without a password is written.
     */
    public function test_sync_never_writes_secret_values(): void {
        set_config(self::CONFIGONLY, 'before');
        $this->declare_policy(
            [
                self::DECLARED => 'https://example.com/hook',
                self::CONFIGONLY => "-----BEGIN RSA PRIVATE KEY-----\nMIIB\n-----END RSA PRIVATE KEY-----",
            ],
            [self::PLUGIN => [self::PLUGINDECLARED => 'https://user:hunter2@example.com/']]
        );

        $this->assertTrue(testable_policy_sync::sync_if_needed());

        $this->assertSame('https://example.com/hook', $this->stored(self::DECLARED));
        $this->assertSame('before', $this->stored(self::CONFIGONLY));
        $this->assertSame('before', $this->stored_plugin(self::PLUGINDECLARED));
        $this->assertContains(get_string('syncrefused_secretvalue', 'tool_configascode', self::CONFIGONLY), $this->messages);
        $this->assertContains(
            get_string('syncrefused_secretvalue', 'tool_configascode', self::PLUGIN . '/' . self::PLUGINDECLARED),
            $this->messages
        );
    }

    /**
     * A URL with a password is a secret value whether its user is empty (redis://:secret@host) or its password holds
     * a '/'; URLs without a password are not.
     */
    public function test_secret_value_shapes(): void {
        foreach (['redis://:secret@host', 'https://u:pa/ss@h', 'https://user:hunter2@example.com/'] as $value) {
            $this->assertTrue(policy_sync::is_secret_value($value), $value);
        }
        foreach (['https://example.com/hook', 'redis://host', 'mailto:someone@example.com'] as $value) {
            $this->assertFalse(policy_sync::is_secret_value($value), $value);
        }
    }

    /**
     * A private key whose label carries digits is a secret value; a long value with many colons and no at sign is
     * judged in linear time (the earlier pattern backtracked quadratically: about three seconds for this one).
     */
    public function test_secret_value_pattern_digits_and_linear_time(): void {
        $this->assertTrue(policy_sync::is_secret_value("-----BEGIN ED25519 PRIVATE KEY-----\nAAAA"));
        $this->assertTrue(policy_sync::is_secret_value("-----BEGIN PRIVATE KEY-----\nAAAA"));
        $this->assertFalse(policy_sync::is_secret_value('-----BEGIN PUBLIC KEY-----'));
        $long = 'redis://' . str_repeat('a:', 100000);

        $start = microtime(true);
        $secret = policy_sync::is_secret_value($long);
        $elapsed = microtime(true) - $start;

        $this->assertFalse($secret);
        $this->assertLessThan(1.0, $elapsed);
    }

    /**
     * A value the pattern cannot finish matching (the backtracking limit exhausted) counts as a secret, beside the
     * same value judged under the normal limit.
     */
    public function test_secret_value_matching_error_counts_as_secret(): void {
        $value = 'https://user:no-at-sign';
        $this->assertFalse(policy_sync::is_secret_value($value));

        $limit = ini_set('pcre.backtrack_limit', '1');
        try {
            $secret = policy_sync::is_secret_value($value);
        } finally {
            ini_set('pcre.backtrack_limit', (string)$limit);
        }

        $this->assertTrue($secret);
    }

    /**
     * An old value that holds a URL with a password is masked in config_log, whatever the setting's name.
     */
    public function test_config_log_masks_secret_values(): void {
        global $DB;

        set_config(self::DECLARED, 'https://user:hunter2@example.com/');
        $this->declare_policy([self::DECLARED => 'policy'], []);

        $this->assertTrue(testable_policy_sync::sync_if_needed());

        $log = $DB->get_record('config_log', ['plugin' => null, 'name' => self::DECLARED], '*', MUST_EXIST);
        $this->assertSame('********', $log->oldvalue);
        $this->assertSame('policy', $log->value);
    }

    /**
     * Names that hold a certificate, a pepper, a seed, a personal access token or a PIN are secret, as whole
     * words; names that only contain those letters are not.
     */
    public function test_anchored_secret_words(): void {
        foreach (['sp_pem', 'saml_x509', 'pepper', 'random_seed', 'github_pat', 'pin'] as $name) {
            $this->assertTrue(policy_sync::is_secret_name($name), $name);
        }
        foreach (['pathtophp', 'pinned', 'seeding', 'patterns', 'enablepem2'] as $name) {
            $this->assertFalse(policy_sync::is_secret_name($name), $name);
        }
    }

    /**
     * Without ENV the default policy applied: accepting it needs --expected-env naming it; another name, or none,
     * changes nothing. With ENV set a named environment must match too.
     */
    public function test_accept_environment_without_env_needs_the_expected_environment(): void {
        set_config('configenv', 'stage', 'tool_configascode');
        declared_policy::reset();
        declared_policy::record(['forced_plugin_settings' => []], ['forced_plugin_settings' => []], 'default', false, false);

        $this->assert_accept_refused('acceptrefused_noenv');
        $this->assert_accept_refused('acceptrefused_expected', 'prod');

        $this->assertSame('default', testable_policy_sync::accept_environment('default'));
        $this->assertSame('default', get_config('tool_configascode', 'configenv'));

        set_config('configenv', 'stage', 'tool_configascode');
        $this->declare_policy([self::DECLARED => 'policy'], [], 'prod');
        $this->assert_accept_refused('acceptrefused_expected', 'stage');
        $this->assertSame('prod', testable_policy_sync::accept_environment('PROD'));
    }

    /**
     * The refusal of --expected-env names both environments: the one asked for and the one this node resolved.
     */
    public function test_accept_refusal_names_the_resolved_environment(): void {
        set_config('configenv', 'stage', 'tool_configascode');
        $this->declare_policy([], [], 'prod');

        try {
            testable_policy_sync::accept_environment('stage');
            $this->fail('accept_environment() should have refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('acceptrefused_expected', $e->errorcode);
            $this->assertStringContainsString("'prod'", $e->getMessage());
            $this->assertStringContainsString("'stage'", $e->getMessage());
            $this->assertStringContainsString('resolved', $e->getMessage());
        }
    }

    /**
     * The allowlist's environment decision refuses what the synchronisation refuses, and answers null for the
     * accepted environment.
     */
    public function test_environment_refusal_reason(): void {
        $this->declare_policy([], [], 'prod');
        $this->assertNull(testable_policy_sync::environment_refusal_reason());

        set_config('configenv', 'stage', 'tool_configascode');
        $this->assertSame(
            get_string('syncrefused_environment', 'tool_configascode', (object)['current' => 'prod', 'stored' => 'stage']),
            testable_policy_sync::environment_refusal_reason()
        );
        unset_config('configenv', 'tool_configascode');
        $this->assertSame(get_string('syncrefused_unaccepted', 'tool_configascode'), $this->environment_refusal());
        set_config('configenv', 'prod', 'tool_configascode');
        $this->declare_policy([], [], 'prod', true);
        $this->assertSame(get_string('syncrefused_fallback', 'tool_configascode'), $this->environment_refusal());
        testable_policy_sync::$bootstrap = false;
        $this->assertSame(get_string('syncrefused_bootstrap', 'tool_configascode'), $this->environment_refusal());
    }

    /**
     * The synchronisation double's environment decision.
     *
     * @return ?string
     */
    private function environment_refusal(): ?string {
        return testable_policy_sync::environment_refusal_reason();
    }
}
