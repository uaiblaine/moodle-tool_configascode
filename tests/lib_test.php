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
 * Functional tests for tool_configascode lib functions.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

use basic_testcase;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\local\declared_policy;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/../lib.php');

/**
 * Functional tests for tool_configascode lib functions.
 */
#[CoversFunction('tool_configascode_status_checks')]
#[CoversFunction('tool_configascode_apply_policy')]
#[Group('tool')]
#[Group('tool_configascode')]
final class lib_test extends basic_testcase {
    /**
     * Backed-up CFG values for the policy test values.
     *
     * @var array<string, mixed>
     */
    private array $cfgbackup = [];

    /**
     * Config properties that the testing policy may set.
     *
     * @var string[]
     */
    private const CFG_PROPS = [
        'phpunit_tool_configascode_testvalue1',
        'phpunit_tool_configascode_testvalue2',
        'phpunit_tool_configascode_configonly',
    ];

    /** @var string|false The ENV value before the test. */
    private string|false $originalenv = false;

    /**
     * Saves the $CFG properties the testing policy sets; basic_testcase fails a test that leaves $CFG changed.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        global $CFG;

        foreach (self::CFG_PROPS as $prop) {
            $this->cfgbackup[$prop] = property_exists($CFG, $prop) ? $CFG->$prop : null;
        }
        $this->originalenv = getenv('ENV');
    }

    /**
     * Restores the $CFG properties saved by setUp(); a property saved as null is unset.
     *
     * @return void
     */
    protected function tearDown(): void {
        global $CFG;

        foreach (self::CFG_PROPS as $prop) {
            if ($this->cfgbackup[$prop] === null) {
                unset($CFG->$prop);
            } else {
                $CFG->$prop = $this->cfgbackup[$prop];
            }
        }
        putenv($this->originalenv === false ? 'ENV' : 'ENV=' . $this->originalenv);
        declared_policy::reset();

        parent::tearDown();
    }

    /**
     * Test the status checks hook returns the configascode check.
     */
    public function test_status_checks_returns_configascode_check(): void {
        $checks = \tool_configascode_status_checks();

        $this->assertCount(1, $checks);
        $this->assertInstanceOf(\tool_configascode\check\configascode_check::class, $checks[0]);
    }

    /**
     * Test apply_policy loads the resolved policy when it exists.
     */
    public function test_apply_policy_loads_resolved_policy_when_present(): void {
        global $CFG;

        $resolvedpath = '';

        $loadedpath = \tool_configascode_apply_policy(function (string $path) use (&$resolvedpath): bool {
            $resolvedpath = $path;
            return true;
        }, true);

        $this->assertNotNull($resolvedpath);
        $this->assertStringContainsString('/tests/fixtures/testingpolicy.php', str_replace('\\', '/', $resolvedpath));
        $this->assertSame(str_replace('\\', '/', $resolvedpath), str_replace('\\', '/', $loadedpath));
        $this->assertTrue(isset($CFG->phpunit_tool_configascode_testvalue1));
        $this->assertTrue(isset($CFG->phpunit_tool_configascode_testvalue2));
    }

    /**
     * Test apply_policy loads the resolved policy via require_once when force include is disabled.
     */
    public function test_apply_policy_loads_resolved_policy_with_require_once_when_present(): void {
        $loadedpath = \tool_configascode_apply_policy(function (): bool {
            return true;
        });

        $this->assertStringContainsString(
            '/tests/fixtures/testingpolicy.php',
            str_replace('\\', '/', $loadedpath)
        );
    }

    /**
     * Test apply_policy falls back to the default policy when the resolved policy is missing.
     */
    public function test_apply_policy_falls_back_to_default_policy_when_missing(): void {
        $loadedpath = \tool_configascode_apply_policy(function (): bool {
            return false;
        });

        $this->assertStringEndsWith(
            'admin/tool/configascode/policy/default.php',
            str_replace('\\', '/', $loadedpath)
        );
    }

    /**
     * Test apply_policy falls back to default policy via include when force include is enabled.
     */
    public function test_apply_policy_falls_back_to_default_policy_with_include_when_missing(): void {
        $loadedpath = \tool_configascode_apply_policy(function (): bool {
            return false;
        }, true);

        $this->assertStringEndsWith(
            'admin/tool/configascode/policy/default.php',
            str_replace('\\', '/', $loadedpath)
        );
    }

    /**
     * The policy's own settings are recorded with its values; what config.php set before it is not.
     */
    public function test_apply_policy_records_what_the_policy_declared(): void {
        global $CFG;

        putenv('ENV=prod');
        unset($CFG->phpunit_tool_configascode_testvalue1, $CFG->phpunit_tool_configascode_testvalue2);
        $CFG->phpunit_tool_configascode_configonly = 'configphp';

        \tool_configascode_apply_policy(fn(): bool => true, true);

        $declared = declared_policy::get_core_settings();
        $this->assertTrue(declared_policy::is_recorded());
        $this->assertSame(true, $declared['phpunit_tool_configascode_testvalue1']);
        $this->assertSame(false, $declared['phpunit_tool_configascode_testvalue2']);
        $this->assertArrayNotHasKey('phpunit_tool_configascode_configonly', $declared);
        $this->assertSame('prod', declared_policy::get_environment());
        $this->assertFalse(declared_policy::fell_back());
    }

    /**
     * A missing policy file and an invalid ENV value both record a fallback; a valid one does not.
     */
    public function test_apply_policy_records_a_fallback(): void {
        putenv('ENV=prod');
        \tool_configascode_apply_policy(fn(): bool => false, true);
        $this->assertTrue(declared_policy::fell_back());

        declared_policy::reset();
        putenv('ENV=prod;x');
        \tool_configascode_apply_policy(fn(): bool => true, true);
        $this->assertTrue(declared_policy::fell_back());
        $this->assertSame('default', declared_policy::get_environment());

        declared_policy::reset();
        putenv('ENV=prod');
        \tool_configascode_apply_policy(fn(): bool => true, true);
        $this->assertFalse(declared_policy::fell_back());
    }

    /**
     * A second application in one process keeps the first record, however empty the second change is, and counts it.
     */
    public function test_apply_policy_run_twice_keeps_the_first_record(): void {
        global $CFG;

        putenv('ENV=prod');
        unset($CFG->phpunit_tool_configascode_testvalue1, $CFG->phpunit_tool_configascode_testvalue2);
        \tool_configascode_apply_policy(fn(): bool => true, true);
        $first = declared_policy::get_core_settings();
        $this->assertNotEmpty($first);
        $this->assertSame(0, declared_policy::get_ignored_count());

        // The values are already set, so the second include changes nothing: it would record an empty change.
        \tool_configascode_apply_policy(fn(): bool => true, true);

        $this->assertSame($first, declared_policy::get_core_settings());
        $this->assertSame(1, declared_policy::get_ignored_count());
    }

    /**
     * The record says whether ENV was set: unset or empty is not (sudo drops ENV), any value is.
     */
    public function test_apply_policy_records_whether_env_was_set(): void {
        foreach (['ENV' => false, 'ENV=' => false, 'ENV=  ' => false, 'ENV=prod' => true, 'ENV=default' => true] as $env => $set) {
            declared_policy::reset();
            putenv($env);
            \tool_configascode_apply_policy(fn(): bool => true, true);
            $this->assertSame($set, declared_policy::environment_was_set(), $env);
        }
    }
}
