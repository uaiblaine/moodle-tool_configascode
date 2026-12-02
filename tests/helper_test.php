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
 * Functional tests for tool_configascode helper class.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// We disable the warning for invalid tags in comments so we can add
// phpmd @SuppressWarnings tags to the docblocks without triggering a warning
// in the Moodle codebase which does not use those tags.
// phpcs:disable moodle.Commenting.ValidTags.Invalid

namespace tool_configascode;

use basic_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional test for tool_configascode helper class.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
#[CoversClass(\tool_configascode\helper::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class helper_test extends basic_testcase {
    /**
     * Stores the original environment variable value.
     *
     * @var string|null
     */
    private ?string $originalenv = null;

    /**
     * Saves the process ENV value and sets it to a known value for each test.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $value = getenv('ENV');
        $this->originalenv = ($value === false) ? null : $value;

        // Set the ENV variable to a known value for testing purposes.
        putenv('ENV=testingenv');
    }

    /**
     * Restores the process ENV value saved by setUp(), or unsets ENV when it was unset.
     *
     * @return void
     */
    protected function tearDown(): void {
        if ($this->originalenv === null) {
            putenv('ENV');
        } else {
            putenv('ENV=' . $this->originalenv);
        }
        parent::tearDown();
    }

    /**
     * Helper to temporarily replace the ENV process value within a test.
     *
     * @param ?string $value The value to set. Null unsets ENV.
     * @param callable $callback The test callback.
     * @return mixed
     */
    private function with_env_value(?string $value, callable $callback): mixed {
        $previous = getenv('ENV');

        if ($value === null) {
            putenv('ENV');
        } else {
            putenv('ENV=' . $value);
        }

        try {
            return $callback();
        } finally {
            if ($previous === false) {
                putenv('ENV');
            } else {
                putenv('ENV=' . $previous);
            }
        }
    }

    /**
     * Test whether an environment name part contains only safe characters.
     *
     * @param string $value The environment name part to test.
     * @param bool $expected Whether the value is safe.
     */
    #[DataProvider('safe_environment_part_provider')]
    public function test_is_safe_environment_part(string $value, bool $expected): void {
        $method = new \ReflectionMethod(\tool_configascode\helper::class, 'is_safe_environment_part');
        $method->setAccessible(true);

        $this->assertSame($expected, $method->invoke(null, $value));
    }

    /**
     * Provides safe and unsafe environment name parts.
     *
     * @return array List of data sets - (string) data set name => (array) data
     */
    public static function safe_environment_part_provider(): array {
        return [
            'Empty value' => ['value' => '', 'expected' => true],
            'Alphanumeric with underscore and hyphen' => ['value' => 'qa_2-west', 'expected' => true],
            'Dot is unsafe' => ['value' => 'qa.west', 'expected' => false],
            'Whitespace is unsafe' => ['value' => 'qa west', 'expected' => false],
            'Path separator is unsafe' => ['value' => 'qa/west', 'expected' => false],
        ];
    }

    /**
     * Test normalise_environment trims, lower-cases and collapses built-in prefixes, returning 'default' for unsafe names.
     *
     * @param ?string $env The environment string to test.
     * @param string $expected The expected normalized environment result.
     */
    #[DataProvider('normalise_environment_provider')]
    public function test_normalise_environment(?string $env, string $expected): void {
        $result = \tool_configascode\helper::normalise_environment($env);
        $this->assertIsString($result);
        $this->assertEquals($expected, $result);
    }

    /**
     * Provides test data for environment normalization tests.
     *
     * {@see self::test_normalise_environment()}.
     *
     * @return array List of data sets - (string) data set name => (array) data
     */
    public static function normalise_environment_provider(): array {
        return [
            'Empty string' => ['env' => '', 'expected' => 'default'],
            'Whitespace only' => ['env' => '   ', 'expected' => 'default'],
            'Null value' => ['env' => null, 'expected' => 'default'],
            'Lowercase - prod' => ['env' => 'prod', 'expected' => 'prod'],
            'Uppercase - PROD' => ['env' => 'PROD', 'expected' => 'prod'],
            'With suffix - prod001' => ['env' => 'prod001', 'expected' => 'prod'],
            'With suffix - prod.local' => ['env' => 'prod.local', 'expected' => 'prod'],
            'Lowercase - stage' => ['env' => 'stage', 'expected' => 'stage'],
            'Uppercase - STAGE' => ['env' => 'STAGE', 'expected' => 'stage'],
            'With suffix - stage-2' => ['env' => 'stage-2', 'expected' => 'stage'],
            'With suffix - stage.local' => ['env' => 'stage.local', 'expected' => 'stage'],
            'Mixed case prefix - DeVeLoPmEnT' => ['env' => 'DeVeLoPmEnT', 'expected' => 'dev'],
            'Mixed case hyphenated suffix - StAgE-US-East' => ['env' => 'StAgE-US-East', 'expected' => 'stage'],
            'Lowercase - dev' => ['env' => 'dev', 'expected' => 'dev'],
            'Uppercase - DEV' => ['env' => 'DEV', 'expected' => 'dev'],
            'With suffix - dev.local' => ['env' => 'dev.local', 'expected' => 'dev'],
            'With single dotted suffix - dev.testing' => ['env' => 'dev.testing', 'expected' => 'dev'],
            'With multiple dotted suffixes' => ['env' => 'dev.local.extra', 'expected' => 'default'],
            'With empty dotted suffix' => ['env' => 'dev.', 'expected' => 'default'],
            'Lowercase - local' => ['env' => 'local', 'expected' => 'local'],
            'Uppercase - LOCAL' => ['env' => 'LOCAL', 'expected' => 'local'],
            'With suffix - local001' => ['env' => 'local001', 'expected' => 'local'],
            'With suffix - local.local' => ['env' => 'local.local', 'expected' => 'local'],
            'Mixed case dotted suffix - LoCaL.OVERRIDE' => ['env' => 'LoCaL.OVERRIDE', 'expected' => 'local'],
            'Lowercase - default' => ['env' => 'default', 'expected' => 'default'],
            'Uppercase - DEFAULT' => ['env' => 'DEFAULT', 'expected' => 'default'],
            'With suffix - default001' => ['env' => 'default001', 'expected' => 'default'],
            'With suffix - default.local' => ['env' => 'default.local', 'expected' => 'default'],
            'Lowercase - unknownenv' => ['env' => 'unknownenv', 'expected' => 'unknownenv'],
            'Uppercase - UNKNOWNENV' => ['env' => 'UNKNOWNENV', 'expected' => 'unknownenv'],
            'With suffix not removed - unknownenv001' => ['env' => 'unknownenv001', 'expected' => 'unknownenv001'],
            'Mixed case with suffix - ProD001' => ['env' => 'ProD001', 'expected' => 'prod'],
            'With padding - "  prod  "' => ['env' => '  prod  ', 'expected' => 'prod'],
            'Safe custom name with hyphen' => ['env' => 'qa-test', 'expected' => 'qa-test'],
            'Safe custom name with underscore' => ['env' => 'qa_test', 'expected' => 'qa_test'],
            'Custom name with dot' => ['env' => 'qa.test', 'expected' => 'default'],
            'Forward slash traversal' => ['env' => '../../martin', 'expected' => 'default'],
            'Traversal after custom prefix' => ['env' => 'qa/../../martin', 'expected' => 'default'],
            'Traversal after built-in prefix' => ['env' => 'prod/../../foo', 'expected' => 'default'],
            'Backslash traversal' => ['env' => '..\\..\\martin', 'expected' => 'default'],
            'Drive-qualified path' => ['env' => 'C:\\martin', 'expected' => 'default'],
            'Null bytes or control characters' => ['env' => "prod\0admin", 'expected' => 'default'],
            'Shell injection characters' => ['env' => 'prod; rm -rf /', 'expected' => 'default'],
            'SQL injection style quotes' => ['env' => "prod' OR '1'='1", 'expected' => 'default'],
            'HTML / XSS tags' => ['env' => '<script>alert(1)</script>', 'expected' => 'default'],
            'Extremely long environment name' => ['env' => str_repeat('a', 300), 'expected' => str_repeat('a', 300)],
        ];
    }

    /**
     * Test get_environment works as expected.
     *
     * @param ?string $env The raw environment string to test.
     * @param string $expected The expected normalized environment result.
     */
    #[DataProvider('get_environment_provider')]
    public function test_get_environment(?string $env, string $expected): void {
        $result = \tool_configascode\helper::get_environment($env);
        $this->assertIsString($result);
        $this->assertSame($expected, $result);
    }

    /**
     * Test get_environment falls back to the process ENV value when no argument is supplied.
     */
    public function test_get_environment_uses_process_env_when_missing_argument(): void {
        $result = $this->with_env_value('stage-2', function (): string {
            return \tool_configascode\helper::get_environment();
        });

        $this->assertSame('stage', $result);
    }

    /**
     * Test get_environment normalises a dotted built-in process environment.
     */
    public function test_get_environment_normalises_dotted_process_env(): void {
        $result = $this->with_env_value('DEV.local', function (): string {
            return \tool_configascode\helper::get_environment();
        });

        $this->assertSame('dev', $result);
    }

    /**
     * Test get_environment defaults to "default" when ENV is not set.
     */
    public function test_get_environment_defaults_when_process_env_unset(): void {
        $result = $this->with_env_value(null, function (): string {
            return \tool_configascode\helper::get_environment();
        });

        $this->assertSame('default', $result);
    }

    /**
     * Test get_policy_path falls back to the process ENV value when the environment argument is missing.
     */
    public function test_get_policy_path_uses_process_env_when_env_missing_and_not_testing(): void {
        $result = $this->with_env_value('stage-2', function (): string {
            return \tool_configascode\helper::get_policy_path(null, false, false);
        });

        $this->assertSame('admin/tool/configascode/policy/stage.php', $result);
    }

    /**
     * Test get_policy_path does not allow traversal in the environment name.
     */
    public function test_get_policy_path_rejects_traversal_environment(): void {
        $environments = ['../../martin', 'qa/../../martin', '..\\..\\martin'];

        foreach ($environments as $environment) {
            $this->assertSame(
                'admin/tool/configascode/policy/default.php',
                \tool_configascode\helper::get_policy_path($environment, false, false)
            );
            $this->assertSame(
                dirname(__DIR__) . '/classes/../policy/default.php',
                \tool_configascode\helper::get_policy_path($environment, false, true)
            );
        }
    }

    /**
     * Provides test data for environment retrieval tests.
     *
     * @return array List of data sets - (string) data set name => (array) data
     */
    public static function get_environment_provider(): array {
        return [
            'Empty string - return default' => ['env' => '', 'expected' => 'default'],
            'Whitespace only - return default' => ['env' => '   ', 'expected' => 'default'],
            'Lowercase - prod' => ['env' => 'prod', 'expected' => 'prod'],
            'Lowercase - stage' => ['env' => 'stage', 'expected' => 'stage'],
            'Lowercase - dev' => ['env' => 'dev', 'expected' => 'dev'],
            'Lowercase - local' => ['env' => 'local', 'expected' => 'local'],
            'Lowercase - default' => ['env' => 'default', 'expected' => 'default'],
        ];
    }

    /**
     * Test is_testing works as expected.
     *
     * @param ?bool $behat Whether Behat is considered active.
     * @param ?bool $phpunit Whether PHPUnit is considered active.
     * @param bool $expected The expected result.
     */
    #[DataProvider('is_testing_provider')]
    public function test_is_testing(?bool $behat, ?bool $phpunit, bool $expected): void {
        $result = \tool_configascode\helper::is_testing($behat, $phpunit);
        $this->assertSame($expected, $result);
    }

    /**
     * Test is_testing uses the real PHPUnit constant when the argument is omitted.
     */
    public function test_is_testing_uses_real_phpunit_constant_when_missing_argument(): void {
        $this->assertTrue(\tool_configascode\helper::is_testing(false, null));
    }

    /**
     * Test is_testing uses the real Behat constant when the argument is omitted.
     */
    public function test_is_testing_uses_real_behat_constant_when_missing_argument(): void {
        $expected = defined('BEHAT_SITE_RUNNING');

        $this->assertSame($expected, \tool_configascode\helper::is_testing(null, false));
    }

    /**
     * Provides test data for testing-environment detection.
     *
     * @return array List of data sets - (string) data set name => (array) data
     */
    public static function is_testing_provider(): array {
        return [
            'Neither flag set' => ['behat' => false, 'phpunit' => false, 'expected' => false],
            'Behat only' => ['behat' => true, 'phpunit' => false, 'expected' => true],
            'PHPUnit only' => ['behat' => false, 'phpunit' => true, 'expected' => true],
            'Both flags set' => ['behat' => true, 'phpunit' => true, 'expected' => true],
        ];
    }

    /**
     * Test get_policy_path works as expected.
     *
     * @param ?string $env The raw environment string to test.
     * @param ?bool $testing Whether testing mode is active.
     * @param bool $absolute Whether to return an absolute path.
     * @param string $expected The expected path or path suffix.
     */
    #[DataProvider('policy_path_provider')]
    public function test_get_policy_path(?string $env, ?bool $testing, bool $absolute, string $expected): void {
        $result = \tool_configascode\helper::get_policy_path($env, $testing, $absolute);
        $result = str_replace('\\', '/', $result);

        if ($absolute) {
            $this->assertStringEndsWith($expected, $result);
        } else {
            $this->assertSame($expected, $result);
        }
    }

    /**
     * Test get_policy_path uses runtime testing detection when the flag is omitted.
     */
    public function test_get_policy_path_uses_runtime_testing_detection(): void {
        $result = \tool_configascode\helper::get_policy_path('prod001', null, false);

        $this->assertSame('admin/tool/configascode/tests/fixtures/testingpolicy.php', $result);
    }

    /**
     * Provides test data for policy path resolution tests.
     *
     * @return array List of data sets - (string) data set name => (array) data
     */
    public static function policy_path_provider(): array {
        return [
            'Default relative path' => [
                'env' => '',
                'testing' => false,
                'absolute' => false,
                'expected' => 'admin/tool/configascode/policy/default.php',
            ],
            'Production relative path' => [
                'env' => 'PROD001',
                'testing' => false,
                'absolute' => false,
                'expected' => 'admin/tool/configascode/policy/prod.php',
            ],
            'Testing relative path' => [
                'env' => 'PROD001',
                'testing' => true,
                'absolute' => false,
                'expected' => 'admin/tool/configascode/tests/fixtures/testingpolicy.php',
            ],
            'Production absolute suffix' => [
                'env' => 'stage-2',
                'testing' => false,
                'absolute' => true,
                'expected' => 'admin/tool/configascode/classes/../policy/stage.php',
            ],
            'Testing absolute suffix' => [
                'env' => 'dev',
                'testing' => true,
                'absolute' => true,
                'expected' => 'admin/tool/configascode/classes/../tests/fixtures/testingpolicy.php',
            ],
        ];
    }

    /**
     * Only a raw ENV that is exactly 'default' (or 'default.' and one safe suffix) is exempt from the fallback.
     *
     * @param ?string $env Raw ENV value.
     * @param bool $expected Whether it counts as a fallback.
     */
    #[DataProvider('fallback_environment_provider')]
    public function test_is_fallback_environment(?string $env, bool $expected): void {
        $this->assertSame($expected, helper::is_fallback_environment($env));
    }

    /**
     * Raw ENV values and whether they stand in for an environment they cannot have.
     *
     * @return array
     */
    public static function fallback_environment_provider(): array {
        return [
            'Unset' => [null, false],
            'Empty' => ['', false],
            'Whitespace' => ['  ', false],
            'Exactly default' => ['default', false],
            'Default upper case, trimmed' => [' DEFAULT ', false],
            'Default with a safe suffix' => ['default.eu', false],
            'Default with a safe suffix, upper case' => ['DEFAULT.x_1-b', false],
            'Valid environment' => ['prod', false],
            'Valid dotted environment' => ['prod.eu', false],
            'Unsafe character after default' => ['default;x', true],
            'Two suffixes after default' => ['default.a.b', true],
            'Empty suffix after default' => ['default.', true],
            'Suffix without a dot' => ['defaultx', true],
            'Unsafe suffix after default' => ['default.a;b', true],
            'Unsafe built-in name' => ['prod;x', true],
            'Two suffixes after a built-in name' => ['dev.a.b', true],
        ];
    }

    /**
     * The keys that decide who logs in or what code runs are bootstrap keys, whatever their case.
     */
    public function test_bootstrap_keys_include_the_login_and_code_keys(): void {
        $names = ['siteadmins', 'customscripts', 'themedir', 'pluginsdir', 'auth', 'registerauth', 'alternateloginurl',
            'allowedip', 'blockedip', 'wwwroot', 'AUTH'];
        foreach ($names as $name) {
            $this->assertTrue(helper::is_bootstrap_key($name), $name);
        }
        $this->assertFalse(helper::is_bootstrap_key('sitename'));
        $this->assertTrue(helper::has_bootstrap_prefix('dbhost'));
        $this->assertFalse(helper::has_bootstrap_prefix('sitename'));
    }

    /**
     * One rule names config.php's settings: a key or a prefix; the download and deploy keys are among them.
     */
    public function test_is_bootstrap_name(): void {
        $names = ['wwwroot', 'dbsessions', 'session_handler_class', 'alternative_file_system_class', 'xsendfile',
            'XSENDFILEALIASES', 'disableupdateautodeploy', 'phpunit_dataroot', 'behat_wwwroot'];
        foreach ($names as $name) {
            $this->assertTrue(helper::is_bootstrap_name($name), $name);
        }
        $this->assertFalse(helper::is_bootstrap_name('sitename'));
        $this->assertFalse(helper::is_bootstrap_name('enablebadges'));
    }

    /**
     * The shared policy is not an environment: 'common' is the default policy and a fallback, as an invalid name
     * is; a name that only starts with it is an environment of its own.
     */
    public function test_common_is_not_an_environment(): void {
        $this->assertSame('default', helper::normalise_environment('common'));
        $this->assertSame('default', helper::normalise_environment(' COMMON '));
        $this->assertTrue(helper::is_fallback_environment('common'));
        $this->assertSame('commons', helper::normalise_environment('commons'));
        $this->assertFalse(helper::is_fallback_environment('commons'));
    }

    /**
     * Before lib/setup.php a request to the Behat site is recognised as lib/setup.php will recognise it: host, port
     * and path of $CFG->behat_wwwroot; another host, port or path, a site without Behat and a CLI process are not.
     */
    public function test_is_behat_site_before_setup(): void {
        $cfg = (object)['behat_wwwroot' => 'http://behat.example:8080/m', 'behat_dataroot' => '/d', 'behat_prefix' => 'b_'];
        $request = ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_HOST' => 'behat.example:8080', 'SERVER_PORT' => '8080',
            'SCRIPT_NAME' => '/m/login/index.php'];

        $this->assertTrue(helper::is_behat_site($cfg, $request));
        $this->assertFalse(helper::is_behat_site($cfg, ['HTTP_HOST' => 'www.example:8080'] + $request));
        $this->assertFalse(helper::is_behat_site($cfg, ['SERVER_PORT' => '80'] + $request));
        $this->assertFalse(helper::is_behat_site($cfg, ['SCRIPT_NAME' => '/other/index.php'] + $request));
        $this->assertFalse(helper::is_behat_site($cfg, array_diff_key($request, ['REMOTE_ADDR' => true])));
        $this->assertFalse(helper::is_behat_site((object)[], $request));

        $https = (object)['behat_wwwroot' => 'https://behat.example'];
        $this->assertTrue(helper::is_behat_site($https, ['HTTP_HOST' => 'behat.example', 'SERVER_PORT' => '443'] + $request));
    }

    /**
     * The request's answer is core's own, compared with behat_is_requested_url() on the same server variables,
     * including core's leniencies an audit asked to tighten: a path prefix without a segment boundary, a port in
     * HTTP_HOST that is not SERVER_PORT, a host in other case. A stricter answer here would load the environment's
     * policy on a request core then serves as the Behat site.
     *
     * @param array $server The request's server variables, besides REMOTE_ADDR.
     * @param bool $expected Whether the request is to the Behat site.
     */
    #[DataProvider('behat_request_provider')]
    public function test_is_behat_site_answers_as_core(array $server, bool $expected): void {
        global $CFG;
        require_once($CFG->libdir . '/behat/lib.php');
        $cfg = (object)['behat_wwwroot' => 'http://behat.example:8080/m', 'behat_prefix' => 'b_'];
        $server += ['REMOTE_ADDR' => '10.0.0.1', 'SCRIPT_NAME' => '/m/index.php'];
        $saved = $_SERVER;
        try {
            $_SERVER = $server + $_SERVER;
            $core = behat_is_requested_url($cfg->behat_wwwroot);
        } finally {
            $_SERVER = $saved;
        }

        $this->assertSame($expected, $core, 'core');
        $this->assertSame($core, helper::is_behat_site($cfg, $server));
    }

    /**
     * Requests to compare with core: the site itself, and each leniency of core's beside a request it refuses.
     *
     * @return array
     */
    public static function behat_request_provider(): array {
        $site = ['HTTP_HOST' => 'behat.example:8080', 'SERVER_PORT' => '8080'];
        return [
            'the behat site' => [$site, true],
            'path prefix without a boundary' => [['SCRIPT_NAME' => '/moodle/login/index.php'] + $site, true],
            'another path' => [['SCRIPT_NAME' => '/other/index.php'] + $site, false],
            'port in HTTP_HOST other than SERVER_PORT' => [['HTTP_HOST' => 'behat.example:9999'] + $site, true],
            'another SERVER_PORT' => [['SERVER_PORT' => '80'] + $site, false],
            'host in other case' => [['HTTP_HOST' => 'BEHAT.example:8080'] + $site, false],
            'another host' => [['HTTP_HOST' => 'www.example:8080'] + $site, false],
        ];
    }

    /**
     * A request to the address of a parallel run ($CFG->behat_parallel_run) is the Behat site, as
     * behat_get_run_process() makes it one; without that entry the same request is not.
     */
    public function test_is_behat_site_reads_parallel_run_addresses(): void {
        $cfg = (object)['behat_wwwroot' => 'http://behat.example', 'behat_prefix' => 'b_',
            'behat_parallel_run' => [['behat_wwwroot' => 'http://run1.example:8001']]];
        $request = ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_HOST' => 'run1.example:8001', 'SERVER_PORT' => '8001',
            'SCRIPT_NAME' => '/index.php'];

        $this->assertTrue(helper::is_behat_site($cfg, $request));
        unset($cfg->behat_parallel_run);
        $this->assertFalse(helper::is_behat_site($cfg, $request));
    }

    /**
     * is_testing() asks the Behat detection that works before lib/setup.php: a request to $CFG->behat_wwwroot is a
     * test, the same request to another host is not.
     */
    public function test_is_testing_recognises_a_behat_request_before_setup(): void {
        global $CFG;
        $cfgbefore = $CFG->behat_wwwroot ?? null;
        $serverbefore = $_SERVER;
        $CFG->behat_wwwroot = 'http://behat.example:8080';
        $_SERVER = ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_HOST' => 'behat.example:8080', 'SERVER_PORT' => '8080',
            'SCRIPT_NAME' => '/index.php'] + $_SERVER;

        try {
            $behat = helper::is_testing(null, false);
            $_SERVER['HTTP_HOST'] = 'www.example:8080';
            $other = helper::is_testing(null, false);
        } finally {
            $_SERVER = $serverbefore;
            if ($cfgbefore === null) {
                unset($CFG->behat_wwwroot);
            } else {
                $CFG->behat_wwwroot = $cfgbefore;
            }
        }

        $this->assertTrue($behat);
        $this->assertFalse($other);
    }
}
