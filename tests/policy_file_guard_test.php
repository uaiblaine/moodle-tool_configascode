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
 * The files config.php includes refuse to run when a web request reaches them directly.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

use basic_testcase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

/**
 * Direct access to applypolicy.php and the policies, each refusal beside the control that runs.
 *
 * The files run before lib/setup.php and end the process when refused, so each one is run in a PHP process of its
 * own, as a web server would run it: without config.php, $CFG or MOODLE_INTERNAL.
 */
#[CoversNothing]
#[Group('tool')]
#[Group('tool_configascode')]
final class policy_file_guard_test extends basic_testcase {
    /** The guard line every policy carries, or reaches through common.php. */
    private const GUARD = "defined('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED') || defined('MOODLE_INTERNAL') || die();";

    /** The first statement of a generated policy, which reaches the guard through common.php. */
    private const REQUIRE_COMMON = "require_once(__DIR__ . '/common.php');";

    /**
     * Every policy and policy fixture, from the tree.
     *
     * @return string[] Absolute paths.
     */
    private static function policy_files(): array {
        $root = dirname(__DIR__);
        return array_merge(
            glob($root . '/policy/*.php'),
            [$root . '/tests/fixtures/testingpolicy.php'],
            glob($root . '/tests/fixtures/policy_precedence/*.php')
        );
    }

    /**
     * The first statement of a PHP file, with its whitespace collapsed.
     *
     * @param string $path File path.
     * @return string
     */
    private static function first_statement(string $path): string {
        $statement = '';
        foreach (token_get_all(file_get_contents($path)) as $token) {
            $id = is_array($token) ? $token[0] : null;
            if (in_array($id, [T_OPEN_TAG, T_COMMENT, T_DOC_COMMENT], true) || ($id === T_WHITESPACE && $statement === '')) {
                continue;
            }
            $text = is_array($token) ? $token[1] : $token;
            $statement .= ($id === T_WHITESPACE) ? ' ' : $text;
            if ($text === ';') {
                break;
            }
        }
        return $statement;
    }

    /**
     * Runs PHP code in a new process with the environment cleared, and returns its output and exit status.
     *
     * @param string $code PHP code, without the opening tag.
     * @param array $env Environment variables to give the process besides PATH.
     * @return array{0: string, 1: int}
     */
    private static function run_php(string $code, array $env = []): array {
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            ['PATH' => getenv('PATH') ?: '/usr/bin:/bin'] + $env
        );
        // A startup warning (an extension php.ini enables but the image lacks) is the binary's, not the code's output;
        // it goes to stderr while php.ini loads, before any -d option applies, so it is removed there, and nothing else is.
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        $stderr = preg_replace('/^(?:PHP )?(?:Warning|Notice|Deprecated): +PHP Startup: .*\R?/m', '', $stderr);
        $output = $stdout . $stderr;
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [$output, proc_close($process)];
    }

    /**
     * Every policy starts with the guard, or with the include of common.php, which does; the list comes from the
     * tree, so a new policy file is held to the rule as soon as it exists.
     */
    public function test_every_policy_file_starts_with_the_guard(): void {
        $common = dirname(__DIR__) . '/policy/common.php';
        $this->assertSame(self::GUARD, self::first_statement($common));

        $files = self::policy_files();
        $this->assertGreaterThanOrEqual(9, count($files));
        foreach ($files as $path) {
            $this->assertContains(self::first_statement($path), [self::GUARD, self::REQUIRE_COMMON], $path);
        }
    }

    /**
     * Requested directly, applypolicy.php ends before it reads $CFG: no error, no path, nothing recorded. Included
     * with a $CFG object, as config.php includes it, it applies the policy.
     */
    public function test_applypolicy_refuses_without_cfg(): void {
        $file = var_export(dirname(__DIR__) . '/applypolicy.php', true);
        $recorded = 'echo \\tool_configascode\\local\\declared_policy::is_recorded() ? "recorded" : "none";';

        [$output, $status] = self::run_php('include ' . $file . '; ' . $recorded);

        $this->assertSame('', $output);
        $this->assertSame(0, $status);

        [$output, $status] = self::run_php('$CFG = new stdClass(); include ' . $file . '; ' . $recorded);

        $this->assertSame('recorded', $output);
        $this->assertSame(0, $status);
    }

    /**
     * Requested directly, applydefaults.php ends before it loads anything: no output, no path; so it does without the
     * $defaults core's admin tree puts in scope. Included as core includes local/defaults.php ($CFG, $defaults and
     * MOODLE_INTERNAL), it runs and keeps the defaults it was given (the shipped initial files declare nothing).
     */
    public function test_applydefaults_refuses_a_direct_request(): void {
        $file = var_export(dirname(__DIR__) . '/applydefaults.php', true);
        $show = 'echo json_encode($defaults ?? "none");';

        [$output, $status] = self::run_php('include ' . $file . '; ' . $show);
        $this->assertSame('', $output);
        $this->assertSame(0, $status);

        [$output, $status] = self::run_php('$CFG = new stdClass(); include ' . $file . '; ' . $show);
        $this->assertSame('', $output);
        $this->assertSame(0, $status);

        [$output, $status] = self::run_php("define('MOODLE_INTERNAL', true); \$CFG = new stdClass(); "
            . '$defaults = ["moodle" => ["forcelogin" => 0]]; include ' . $file . '; ' . $show);
        $this->assertSame('{"moodle":{"forcelogin":0}}', $output);
        $this->assertSame(0, $status);
    }

    /**
     * A $CFG that is not an object (a string, here) is no configuration either: applypolicy.php ends before using it.
     */
    public function test_applypolicy_refuses_a_cfg_that_is_not_an_object(): void {
        $file = var_export(dirname(__DIR__) . '/applypolicy.php', true);
        $recorded = 'echo \\tool_configascode\\local\\declared_policy::is_recorded() ? "recorded" : "none";';

        [$output, $status] = self::run_php('$CFG = "x"; include ' . $file . '; ' . $recorded);

        $this->assertSame('', $output);
        $this->assertSame(0, $status);
    }

    /**
     * Before lib/setup.php the Behat site is recognised by the constants Behat's own scripts define and by BEHAT_CLI
     * in a CLI process, each in a process of its own (a constant cannot be undefined); without any of them, on a
     * server that names a Behat site, it is not. Without a Behat site configured, none of them counts.
     */
    public function test_is_behat_site_reads_the_behat_constants(): void {
        $helper = var_export(dirname(__DIR__) . '/classes/helper.php', true);
        $configured = '(object)["behat_wwwroot" => "http://behat.example", "behat_prefix" => "b_"]';
        $ask = static fn(string $define, array $env = [], ?string $cfg = null): array => self::run_php(
            $define . ' require ' . $helper . '; echo \\tool_configascode\\helper::is_behat_site('
                . ($cfg ?? $configured) . ', []) ? "yes" : "no";',
            $env
        );

        $this->assertSame(['no', 0], $ask('define("CLI_SCRIPT", true);'));
        $this->assertSame(['yes', 0], $ask('define("BEHAT_UTIL", true);'));
        $this->assertSame(['yes', 0], $ask('define("BEHAT_TEST", true);'));
        $this->assertSame(['yes', 0], $ask('define("CLI_SCRIPT", true);', ['BEHAT_CLI' => '1']));
        $this->assertSame(['no', 0], $ask('define("BEHAT_UTIL", true);', [], '(object)[]'));
    }

    /**
     * Requested directly, a policy ends before its first statement; included by applypolicy.php it runs.
     */
    public function test_policy_refuses_a_direct_request(): void {
        $file = var_export(dirname(__DIR__) . '/tests/fixtures/policy_precedence/common.php', true);
        $value = 'echo $CFG->phpunit_tool_configascode_precedence_value ?? "unset";';

        [$output, $status] = self::run_php('include ' . $file . '; echo "ran";');

        $this->assertSame('', $output);
        $this->assertSame(0, $status);

        [$output, $status] = self::run_php("define('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED', true); "
            . '$CFG = new stdClass(); include ' . $file . '; ' . $value);

        $this->assertSame('common', $output);
        $this->assertSame(0, $status);
    }
}
