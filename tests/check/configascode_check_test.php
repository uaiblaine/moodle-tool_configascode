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
 * Functional tests for tool_configascode check class.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// We disable the warning for invalid tags in commments so we can add
// phpmd @SuppressWarnings tags to the docblocks without triggering a warning
// in the Moodle codebase which does not use those tags.
// phpcs:disable moodle.Commenting.ValidTags.Invalid

namespace tool_configascode\check;

use basic_testcase;
use core\check\result;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../fixtures/testable_configascode_check.php');

/**
 * Functional test for tool_configascode check class.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
#[CoversClass(\tool_configascode\check\configascode_check::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class configascode_check_test extends basic_testcase {
    /**
     * Builds a check test double with the desired state.
     *
     * @param ?string $env
     * @param bool $testing
     * @param bool $bootstrapincluded
     * @return testable_configascode_check
     */
    private function build_check(?string $env, bool $testing, bool $bootstrapincluded): testable_configascode_check {
        $check = new testable_configascode_check();
        $check->set_test_state($env, $testing, $bootstrapincluded);
        return $check;
    }

    /**
     * Test get_result in testing mode.
     */
    public function test_get_result_testing_mode(): void {
        $result = $this->build_check('prod001', true, true)->get_result();

        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertSame(get_string('policy:istesting', 'tool_configascode'), $result->get_summary());
        $details = $result->get_details();

        $expecteddetails = [
            'class="tool_configascode-check"',
            'data-env="prod001"',
            'data-normalisedenv="prod"',
            'data-testing="yes"',
            'data-config-bootstrap="yes"',
            'data-policy-file-exists="yes"',
            'data-policy-path="admin/tool/configascode/tests/fixtures/testingpolicy.php"',
            'data-synclogsurl="/admin/tasklogs.php?filter=%5Ctool_configascode%5Ctask%5Csync_policy_task"',
            'Testing environment',
        ];

        foreach ($expecteddetails as $expected) {
             $this->assertStringContainsString($expected, $details);
        }
    }

    /**
     * Test get_result when the default policy is active.
     */
    public function test_get_result_default_policy(): void {
        $result = $this->build_check('', false, true)->get_result();

        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertSame(get_string('policy:default', 'tool_configascode'), $result->get_summary());
        $details = $result->get_details();

        $expecteddetails = [
            'class="tool_configascode-check"',
            'data-env=""',
            'data-normalisedenv="default"',
            'data-testing="no"',
            'data-config-bootstrap="yes"',
            'data-policy-file-exists="yes"',
            'data-policy-path="admin/tool/configascode/policy/default.php"',
            'data-synclogsurl="/admin/tasklogs.php?filter=%5Ctool_configascode%5Ctask%5Csync_policy_task"',
        ];

        foreach ($expecteddetails as $expected) {
             $this->assertStringContainsString($expected, $details);
        }
    }

    /**
     * Test get_result when an explicit default-style environment ('default.' and a suffix) is supplied.
     */
    public function test_get_result_default_style_policy(): void {
        $result = $this->build_check('default.eu', false, true)->get_result();

        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertSame(get_string('policy:default', 'tool_configascode'), $result->get_summary());
        $details = $result->get_details();

        $expecteddetails = [
            'class="tool_configascode-check"',
            'data-env="default.eu"',
            'data-normalisedenv="default"',
            'data-testing="no"',
            'data-config-bootstrap="yes"',
            'data-policy-file-exists="yes"',
            'data-policy-path="admin/tool/configascode/policy/default.php"',
            'data-synclogsurl="/admin/tasklogs.php?filter=%5Ctool_configascode%5Ctask%5Csync_policy_task"',
        ];

        foreach ($expecteddetails as $expected) {
             $this->assertStringContainsString($expected, $details);
        }
    }

    /**
     * Test get_result when a production policy exists.
     */
    public function test_get_result_existing_policy(): void {
        $result = $this->build_check('prod001', false, true)->get_result();

        $this->assertSame(result::OK, $result->get_status());
        $this->assertSame(get_string('policy:ok', 'tool_configascode', 'prod'), $result->get_summary());
        $details = $result->get_details();

        $expecteddetails = [
            'class="tool_configascode-check"',
            'data-env="prod001"',
            'data-normalisedenv="prod"',
            'data-testing="no"',
            'data-config-bootstrap="yes"',
            'data-policy-file-exists="yes"',
            'data-policy-path="admin/tool/configascode/policy/prod.php"',
            'data-synclogsurl="/admin/tasklogs.php?filter=%5Ctool_configascode%5Ctask%5Csync_policy_task"',
        ];

        foreach ($expecteddetails as $expected) {
             $this->assertStringContainsString($expected, $details);
        }
    }

    /**
     * Test get_result for the other known environment prefixes that map to real policies.
     *
     * @param string $env The raw environment value.
     * @param string $expectedenv The normalised environment value.
     */
    #[DataProvider('existing_policy_provider')]
    public function test_get_result_existing_policy_prefixes(string $env, string $expectedenv): void {
        $result = $this->build_check($env, false, true)->get_result();

        $this->assertSame(result::OK, $result->get_status());
        $this->assertSame(get_string('policy:ok', 'tool_configascode', $expectedenv), $result->get_summary());
        $details = $result->get_details();

        $expecteddetails = [
            'class="tool_configascode-check"',
            'data-env="' . $env . '"',
            'data-normalisedenv="' . $expectedenv . '"',
            'data-testing="no"',
            'data-config-bootstrap="yes"',
            'data-policy-file-exists="yes"',
            'data-policy-path="admin/tool/configascode/policy/' . $expectedenv . '.php"',
            'data-synclogsurl="/admin/tasklogs.php?filter=%5Ctool_configascode%5Ctask%5Csync_policy_task"',
        ];

        foreach ($expecteddetails as $expected) {
             $this->assertStringContainsString($expected, $details);
        }
    }

    /**
     * Test get_result when the requested policy does not exist.
     */
    public function test_get_result_missing_policy(): void {
        $result = $this->build_check('unknownenv', false, true)->get_result();

        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertSame(get_string('policy:notfound', 'tool_configascode', 'unknownenv'), $result->get_summary());
        $details = $result->get_details();

        $expecteddetails = [
            'class="tool_configascode-check"',
            'data-env="unknownenv"',
            'data-normalisedenv="unknownenv"',
            'data-testing="no"',
            'data-config-bootstrap="yes"',
            'data-policy-file-exists="no"',
            'data-policy-path="admin/tool/configascode/policy/default.php"',
            'data-synclogsurl="/admin/tasklogs.php?filter=%5Ctool_configascode%5Ctask%5Csync_policy_task"',
        ];

        foreach ($expecteddetails as $expected) {
             $this->assertStringContainsString($expected, $details);
        }
    }

    /**
     * Test get_result when config.php is missing the bootstrap line.
     */
    public function test_get_result_missing_config_bootstrap(): void {
        $result = $this->build_check('prod001', false, false)->get_result();

        $this->assertSame(result::CRITICAL, $result->get_status());
        $this->assertSame(get_string('policy:bootstrapmissing', 'tool_configascode'), $result->get_summary());
        $details = $result->get_details();

        $expecteddetails = [
            'class="tool_configascode-check"',
            'data-env="prod001"',
            'data-normalisedenv="prod"',
            'data-testing="no"',
            'data-config-bootstrap="no"',
            'data-policy-file-exists="yes"',
            'data-policy-path="admin/tool/configascode/policy/prod.php"',
            'data-synclogsurl="/admin/tasklogs.php?filter=%5Ctool_configascode%5Ctask%5Csync_policy_task"',
        ];

        foreach ($expecteddetails as $expected) {
             $this->assertStringContainsString($expected, $details);
        }
    }

    /**
     * Test get_result includes the sync hash status when the policy DB is out of date.
     */
    public function test_get_result_hash_sync_pending(): void {
        $check = new testable_configascode_check();
        $check->set_test_state('prod001', false, true, 'stored-hash', 'current-hash', 1713350400);

        $result = $check->get_result();

        $this->assertSame(result::OK, $result->get_status());
        $details = $result->get_details();
        $this->assertStringContainsString('data-current-hash="current-hash"', $details);
        $this->assertStringContainsString('data-stored-hash="stored-hash"', $details);
        $this->assertStringContainsString('data-policy-sync-time="1713350400"', $details);
        $this->assertStringContainsString('data-hash-matches="no"', $details);
    }

    /**
     * Test get_result includes the sync hash status when the policy DB is up to date.
     */
    public function test_get_result_hash_sync_in_sync(): void {
        $check = new testable_configascode_check();
        $check->set_test_state('prod001', false, true, 'matched-hash', 'matched-hash', 1713350400);

        $result = $check->get_result();

        $this->assertSame(result::OK, $result->get_status());
        $details = $result->get_details();
        $this->assertStringContainsString('data-current-hash="matched-hash"', $details);
        $this->assertStringContainsString('data-stored-hash="matched-hash"', $details);
        $this->assertStringContainsString('data-policy-sync-time="1713350400"', $details);
        $this->assertStringContainsString('data-hash-matches="yes"', $details);
    }

    /**
     * Test get_result shows the timestamp fallback when no policy sync time is stored.
     */
    public function test_get_result_hash_sync_time_not_set(): void {
        $check = new testable_configascode_check();
        $check->set_test_state('prod001', false, true, 'matched-hash', 'matched-hash', null);

        $result = $check->get_result();

        $this->assertSame(result::OK, $result->get_status());
        $details = $result->get_details();
        $this->assertStringContainsString('data-policy-sync-time=""', $details);
        $this->assertStringContainsString(get_string('checkconfigascode_timenotset', 'tool_configascode'), $details);
        $this->assertStringContainsString('data-hash-matches="yes"', $details);
    }

    /**
     * Test the real protected environment helpers on the check class.
     */
    public function test_real_environment_helpers(): void {
        $check = new testable_configascode_check();
        $originalenv = getenv('ENV');

        try {
            putenv('ENV=stage-2');
            $this->assertSame('stage-2', $check->get_real_original_environment());
            $this->assertSame(
                'admin/tool/configascode/policy/stage.php',
                $check->get_real_policy_path_for_environment('stage-2', false)
            );
            $this->assertTrue($check->is_real_testing_environment());
        } finally {
            if ($originalenv === false) {
                putenv('ENV');
            } else {
                putenv('ENV=' . $originalenv);
            }
        }
    }

    /**
     * Provides environments that should resolve to existing policy files.
     *
     * @return array
     */
    public static function existing_policy_provider(): array {
        return [
            'production policy' => ['env' => 'prod001', 'expectedenv' => 'prod'],
            'stage policy' => ['env' => 'stage-2', 'expectedenv' => 'stage'],
            'dev policy' => ['env' => 'dev.local', 'expectedenv' => 'dev'],
            'local policy' => ['env' => 'local-dev', 'expectedenv' => 'local'],
        ];
    }

    /**
     * The bootstrap reading is true only for a constant defined as true, whatever the site's config.php does.
     */
    public function test_has_config_bootstrap(): void {
        if (!defined('TOOL_CONFIGASCODE_PHPUNIT_BOOTSTRAP_TRUE')) {
            define('TOOL_CONFIGASCODE_PHPUNIT_BOOTSTRAP_TRUE', true);
            define('TOOL_CONFIGASCODE_PHPUNIT_BOOTSTRAP_ONE', 1);
        }

        $this->assertTrue(\tool_configascode\helper::bootstrap_included('TOOL_CONFIGASCODE_PHPUNIT_BOOTSTRAP_TRUE'));
        $this->assertFalse(\tool_configascode\helper::bootstrap_included('TOOL_CONFIGASCODE_PHPUNIT_BOOTSTRAP_ONE'));
        $this->assertFalse(\tool_configascode\helper::bootstrap_included('TOOL_CONFIGASCODE_PHPUNIT_BOOTSTRAP_UNDEFINED'));
        $this->assertSame(
            \tool_configascode\helper::bootstrap_included(),
            (new testable_configascode_check())->has_real_config_bootstrap()
        );
    }

    /**
     * A node whose environment is not the one the database follows is an error that names both.
     */
    public function test_get_result_environment_mismatch(): void {
        $check = new testable_configascode_check();
        $check->set_test_state('prod001', false, true, null, null, null, 'stage');

        $result = $check->get_result();

        $this->assertSame(result::ERROR, $result->get_status());
        $this->assertSame(
            get_string('policy:environmentmismatch', 'tool_configascode', (object)['current' => 'prod', 'stored' => 'stage']),
            $result->get_summary()
        );
        $this->assertStringContainsString('data-stored-env="stage"', $result->get_details());
        $this->assertStringContainsString('data-env-matches="no"', $result->get_details());

        $check->set_test_state('prod001', false, true, null, null, null, 'prod');
        $result = $check->get_result();
        $this->assertSame(result::OK, $result->get_status());
        $this->assertStringContainsString('data-env-matches="yes"', $result->get_details());
    }

    /**
     * An invalid ENV value is a warning that the synchronisation writes nothing, not the default policy's OK.
     */
    public function test_get_result_invalid_environment(): void {
        $result = $this->build_check('prod;x', false, true)->get_result();

        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertSame(get_string('policy:invalidenvironment', 'tool_configascode'), $result->get_summary());
    }

    /**
     * While no environment has been accepted the check is an error that names the command, whatever the node's
     * environment; once one is stored it is the node's own state again.
     */
    public function test_get_result_environment_not_accepted(): void {
        foreach (['prod001', '', 'stage'] as $env) {
            $check = $this->build_check($env, false, true);
            $check->set_unaccepted();

            $result = $check->get_result();

            $this->assertSame(result::ERROR, $result->get_status(), $env);
            $this->assertSame(get_string('policy:environmentnotaccepted', 'tool_configascode'), $result->get_summary());
            $this->assertStringContainsString('acceptenvironment.php --run', $result->get_summary());
            $this->assertStringContainsString('data-env-matches="no"', $result->get_details());
        }

        $result = $this->build_check('prod001', false, true)->get_result();
        $this->assertSame(result::OK, $result->get_status());
    }
}
