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

/**
 * Functional test for tool_configascode helper class.
 *
 * PHP UNIT GROUPS:
 *
 * @group tool
 * @group tool_configascode
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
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
     * @covers \tool_configascode\helper::is_safe_environment_part
     * @param string $value The environment name part to test.
     * @param bool $expected Whether the value is safe.
     * @dataProvider safe_environment_part_provider
     */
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
     * @covers \tool_configascode\helper::normalise_environment
     * @param ?string $env The environment string to test.
     * @param string $expected The expected normalized environment result.
     * @dataProvider normalise_environment_provider
     */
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
     * @covers \tool_configascode\helper::get_environment
     * @param ?string $env The raw environment string to test.
     * @param string $expected The expected normalized environment result.
     * @dataProvider get_environment_provider
     */
    public function test_get_environment(?string $env, string $expected): void {
        $result = \tool_configascode\helper::get_environment($env);
        $this->assertIsString($result);
        $this->assertSame($expected, $result);
    }

    /**
     * Test get_environment falls back to the process ENV value when no argument is supplied.
     *
     * @covers \tool_configascode\helper::get_environment
     */
    public function test_get_environment_uses_process_env_when_missing_argument(): void {
        $result = $this->with_env_value('stage-2', function (): string {
            return \tool_configascode\helper::get_environment();
        });

        $this->assertSame('stage', $result);
    }

    /**
     * Test get_environment normalises a dotted built-in process environment.
     *
     * @covers \tool_configascode\helper::get_environment
     */
    public function test_get_environment_normalises_dotted_process_env(): void {
        $result = $this->with_env_value('DEV.local', function (): string {
            return \tool_configascode\helper::get_environment();
        });

        $this->assertSame('dev', $result);
    }

    /**
     * Test get_environment defaults to "default" when ENV is not set.
     *
     * @covers \tool_configascode\helper::get_environment
     */
    public function test_get_environment_defaults_when_process_env_unset(): void {
        $result = $this->with_env_value(null, function (): string {
            return \tool_configascode\helper::get_environment();
        });

        $this->assertSame('default', $result);
    }

    /**
     * Test get_policy_path falls back to the process ENV value when the environment argument is missing.
     *
     * @covers \tool_configascode\helper::get_policy_path
     */
    public function test_get_policy_path_uses_process_env_when_env_missing_and_not_testing(): void {
        $result = $this->with_env_value('stage-2', function (): string {
            return \tool_configascode\helper::get_policy_path(null, false, false);
        });

        $this->assertSame('admin/tool/configascode/policy/stage.php', $result);
    }

    /**
     * Test get_policy_path does not allow traversal in the environment name.
     *
     * @covers \tool_configascode\helper::get_policy_path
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
     * @covers \tool_configascode\helper::is_testing
     * @param ?bool $behat Whether Behat is considered active.
     * @param ?bool $phpunit Whether PHPUnit is considered active.
     * @param bool $expected The expected result.
     * @dataProvider is_testing_provider
     */
    public function test_is_testing(?bool $behat, ?bool $phpunit, bool $expected): void {
        $result = \tool_configascode\helper::is_testing($behat, $phpunit);
        $this->assertSame($expected, $result);
    }

    /**
     * Test is_testing uses the real PHPUnit constant when the argument is omitted.
     *
     * @covers \tool_configascode\helper::is_testing
     */
    public function test_is_testing_uses_real_phpunit_constant_when_missing_argument(): void {
        $this->assertTrue(\tool_configascode\helper::is_testing(false, null));
    }

    /**
     * Test is_testing uses the real Behat constant when the argument is omitted.
     *
     * @covers \tool_configascode\helper::is_testing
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
     * @covers \tool_configascode\helper::get_policy_path
     * @param ?string $env The raw environment string to test.
     * @param ?bool $testing Whether testing mode is active.
     * @param bool $absolute Whether to return an absolute path.
     * @param string $expected The expected path or path suffix.
     * @dataProvider policy_path_provider
     */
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
     *
     * @covers \tool_configascode\helper::get_policy_path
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
}
