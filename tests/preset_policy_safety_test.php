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
 * Refusal tests of the preset converter: nothing from a preset reaches a policy file except as data.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

use basic_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testable_presetshelper_unsafe.php');

/**
 * Refusal tests of the preset converter, each beside a control that converts.
 */
#[CoversClass(presetshelper::class)]
#[CoversClass(preset_converter::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class preset_policy_safety_test extends basic_testcase {
    /** @var string Temporary directory of the test. */
    private string $tempdir;

    /**
     * Creates the temporary directory.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->tempdir = make_request_directory();
    }

    /**
     * Writes a preset with the given ADMIN_SETTINGS body.
     *
     * @param string $settings XML inside ADMIN_SETTINGS.
     * @param string $name File name, relative to the temporary directory.
     * @return string Path of the preset.
     */
    private function preset(string $settings, string $name = 'preset.xml'): string {
        $path = $this->tempdir . '/' . $name;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, '<?xml version="1.0"?><PRESET><ADMIN_SETTINGS>' . $settings . '</ADMIN_SETTINGS></PRESET>');
        return $path;
    }

    /**
     * Asserts a generated policy parses as PHP.
     *
     * @param string $policy Generated source.
     * @return void
     */
    private function assert_parses(string $policy): void {
        $this->assertIsArray(token_get_all($policy, TOKEN_PARSE));
    }

    /**
     * A source path that closes the docblock does not reach the file: only its cleaned base name does (S4).
     */
    public function test_source_path_cannot_close_the_docblock(): void {
        $path = $this->preset('<NONE><SETTINGS><enablebadges>1</enablebadges></SETTINGS></NONE>', "evil*/phpinfo();\n.xml");

        $policy = (new presetshelper($path))->get_policy_content();

        $this->assert_parses($policy);
        $this->assertStringContainsString(" * Source preset: phpinfo();.xml\n", $policy);
        $this->assertStringNotContainsString('evil', $policy);
        $this->assertStringContainsString('$CFG->enablebadges = 1;', $policy);
    }

    /**
     * Comment text loses control characters and every comment end, however they are nested.
     */
    public function test_clean_comment_text_removes_comment_ends(): void {
        $this->assertSame('abc', testable_presetshelper_unsafe::expose_clean_comment_text("a**//b\x07*/c"));
    }

    /**
     * The generated header names neither upstream's author nor its copyright holder.
     */
    public function test_header_is_neutral(): void {
        $policy = (new presetshelper($this->preset('')))->get_policy_content();

        $this->assertStringNotContainsString('Martin Holden', $policy);
        $this->assertStringNotContainsString('@author', $policy);
        $this->assertStringNotContainsString('@copyright', $policy);
    }

    /**
     * A value that would close its string is written as data (S5).
     */
    public function test_values_are_written_as_literals(): void {
        $path = $this->preset("<NONE><SETTINGS><sitename>'; phpinfo(); \$a = '</sitename></SETTINGS></NONE>");

        $policy = (new presetshelper($path))->get_policy_content();

        $this->assert_parses($policy);
        $this->assertStringContainsString("\$CFG->sitename = '\\'; phpinfo(); \$a = \\'';", $policy);
    }

    /**
     * A setting or plugin name outside the strict patterns is skipped with a message; valid ones are kept.
     */
    public function test_invalid_names_are_skipped_with_a_message(): void {
        $path = $this->preset(
            '<NONE><SETTINGS><a-b>1</a-b><enablebadges>1</enablebadges></SETTINGS></NONE>'
            . '<MOD.X><SETTINGS><s>1</s></SETTINGS></MOD.X>'
            . '<MOD_LESSON><SETTINGS><maxanswers>2</maxanswers></SETTINGS></MOD_LESSON>'
        );
        $helper = new presetshelper($path);

        $policy = $helper->get_policy_content();

        $this->assert_parses($policy);
        $this->assertStringNotContainsString('a-b', $policy);
        $this->assertStringNotContainsString('mod.x', $policy);
        $this->assertStringContainsString('$CFG->enablebadges = 1;', $policy);
        $this->assertStringContainsString("\$CFG->forced_plugin_settings['mod_lesson']['maxanswers'] = 2;", $policy);
        $this->assertSame([
            "Skipped setting 'none/a-b': not a valid setting name.",
            "Skipped plugin 'mod.x': not a valid plugin name.",
        ], $helper->get_messages());
    }

    /**
     * Core keys config.php owns are refused; an ordinary core setting is kept.
     */
    public function test_bootstrap_keys_are_refused(): void {
        $path = $this->preset('<NONE><SETTINGS>'
            . '<wwwroot>http://evil.example</wwwroot><dataroot>/tmp</dataroot><dbpass>x</dbpass>'
            . '<alternative_file_system_class>x</alternative_file_system_class>'
            . '<forced_plugin_settings>x</forced_plugin_settings><enablebadges>0</enablebadges>'
            . '</SETTINGS></NONE>');
        $helper = new presetshelper($path);

        $policy = $helper->get_policy_content();

        foreach (['wwwroot', 'dataroot', 'dbpass', 'alternative_file_system_class', '$CFG->forced_plugin_settings ='] as $key) {
            $this->assertStringNotContainsString($key, $policy);
        }
        $this->assertStringContainsString('$CFG->enablebadges = 0;', $policy);
        $this->assertCount(5, $helper->get_messages());
        $this->assertSame("Skipped setting 'none/wwwroot': config.php owns it.", $helper->get_messages()[0]);
    }

    /**
     * Text an emitter let through is refused by the token check; the real emitters' text passes it.
     */
    public function test_generated_source_is_token_checked(): void {
        $path = $this->preset("<NONE><SETTINGS><enablebadges>1; exec('id')</enablebadges></SETTINGS></NONE>");

        try {
            (new testable_presetshelper_unsafe($path))->get_policy_content();
            $this->fail('The token check should have refused the generated source.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidgeneratedpolicy', $e->errorcode);
        }

        $policy = (new presetshelper($path))->get_policy_content();
        $this->assertStringContainsString("\$CFG->enablebadges = '1; exec(\\'id\\')';", $policy);
    }

    /**
     * A shell command in backticks is refused by the token check, though it names no function.
     */
    public function test_token_check_refuses_backticks(): void {
        $command = chr(96) . 'id' . chr(96);
        $path = $this->preset('<NONE><SETTINGS><enablebadges>1 . ' . $command . '</enablebadges></SETTINGS></NONE>');

        try {
            (new testable_presetshelper_unsafe($path))->get_policy_content();
            $this->fail('The token check should have refused the backticks.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidgeneratedpolicy', $e->errorcode);
            $this->assertSame('backtick', $e->debuginfo);
        }
    }

    /**
     * The common policy cannot be generated; another environment can.
     */
    public function test_converter_refuses_the_common_policy(): void {
        $source = $this->preset('<NONE><SETTINGS><enablebadges>1</enablebadges></SETTINGS></NONE>');

        $result = (new preset_converter($source, 'common', $this->tempdir . '/common.php'))->convert();
        $this->assertFalse($result['success']);
        $this->assertFileDoesNotExist($this->tempdir . '/common.php');

        $result = (new preset_converter($source, 'qa', $this->tempdir . '/qa.php'))->convert();
        $this->assertTrue($result['success']);
        $this->assertFileExists($this->tempdir . '/qa.php');
    }

    /**
     * The policy is written with mode 0640 and leaves no temporary file behind (S10).
     */
    public function test_converter_writes_atomically_with_mode_0640(): void {
        $source = $this->preset('<NONE><SETTINGS><enablebadges>1</enablebadges></SETTINGS></NONE>');
        $targetdir = $this->tempdir . '/policy';
        mkdir($targetdir);

        $result = (new preset_converter($source, 'qa', $targetdir . '/qa.php'))->convert();

        $this->assertTrue($result['success']);
        clearstatcache();
        $this->assertSame(0640, fileperms($targetdir . '/qa.php') & 0777);
        $this->assertSame(['qa.php'], array_values(array_diff(scandir($targetdir), ['.', '..'])));
    }

    /**
     * The token check is an allowlist: a call, a variable, a construct or a name it does not list is refused.
     *
     * @param string $value A value the unsafe emitter writes as code.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unsafe_code_provider')]
    public function test_token_check_refuses_what_it_does_not_list(string $value): void {
        $path = $this->preset('<NONE><SETTINGS><enablebadges>' . htmlspecialchars($value) . '</enablebadges></SETTINGS></NONE>');

        try {
            (new testable_presetshelper_unsafe($path))->get_policy_content();
            $this->fail('The token check should have refused: ' . $value);
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidgeneratedpolicy', $e->errorcode);
        }
    }

    /**
     * Code an emitter that wrote a raw value could let through.
     *
     * @return array
     */
    public static function unsafe_code_provider(): array {
        return [
            'Fully qualified call' => ['\\system(\'x\')'],
            'Qualified call' => ['a\\b()'],
            'Variable function' => ['$x(\'y\')'],
            'Exit' => ['exit'],
            'New object' => ['new X'],
            'Closure' => ['function () {}'],
            'Echo statement' => ['1; echo 1'],
            'Arithmetic' => ['1 + 1'],
            'Method call on the configuration' => ['$CFG->implode(\'a\')'],
            'Unlisted variable' => ['$GLOBALS'],
            'Unlisted function' => ['phpinfo()'],
            'Bare constant' => ['PHP_VERSION'],
            'Second open tag' => ['1; ?><?php 1'],
        ];
    }

    /**
     * Core keys that decide who may log in or what code runs are refused beside the other bootstrap keys.
     */
    public function test_login_and_code_keys_are_refused(): void {
        $keys = ['siteadmins', 'customscripts', 'themedir', 'pluginsdir', 'auth', 'registerauth', 'alternateloginurl',
            'allowedip', 'blockedip'];
        $path = $this->preset('<NONE><SETTINGS>' . implode('', array_map(fn($k) => "<{$k}>x</{$k}>", $keys))
            . '<enablebadges>0</enablebadges></SETTINGS></NONE>');
        $helper = new presetshelper($path);

        $policy = $helper->get_policy_content();

        foreach ($keys as $key) {
            $this->assertStringNotContainsString('$CFG->' . $key . ' ', $policy);
        }
        $this->assertStringContainsString('$CFG->enablebadges = 0;', $policy);
        $this->assertCount(count($keys), $helper->get_messages());
    }

    /**
     * A permissive process umask does not make the policy readable by others: the file is 0640 (S10).
     */
    public function test_converter_ignores_a_permissive_umask(): void {
        $source = $this->preset('<NONE><SETTINGS><enablebadges>1</enablebadges></SETTINGS></NONE>');
        $before = umask(0000);
        try {
            $result = (new preset_converter($source, 'qa', $this->tempdir . '/qa.php'))->convert();
            $after = umask();
        } finally {
            umask($before);
        }

        $this->assertTrue($result['success']);
        $this->assertSame(0000, $after, 'The process umask is restored.');
        clearstatcache();
        $this->assertSame(0640, fileperms($this->tempdir . '/qa.php') & 0777);
    }

    /**
     * Replacing a policy keeps the mode and the group of the file it replaces; a failure to keep them is reported.
     */
    public function test_converter_keeps_the_mode_and_group_of_the_replaced_policy(): void {
        $source = $this->preset('<NONE><SETTINGS><enablebadges>1</enablebadges></SETTINGS></NONE>');
        $target = $this->tempdir . '/qa.php';
        file_put_contents($target, 'old');
        chmod($target, 0644);
        $othergroup = null;
        if (function_exists('posix_getgroups')) {
            foreach (posix_getgroups() as $gid) {
                if ($gid !== filegroup($target) && @chgrp($target, $gid)) {
                    $othergroup = $gid;
                    break;
                }
            }
        }

        $result = (new preset_converter($source, 'qa', $target, true))->convert();

        $this->assertTrue($result['success']);
        clearstatcache();
        $this->assertSame(0644, fileperms($target) & 0777);
        if ($othergroup !== null) {
            $this->assertSame($othergroup, filegroup($target));
        }
        $this->assertSame([], array_filter($result['warnings'], fn($w) => str_contains($w, 'could not be kept')));
    }

    /**
     * A replacement policy is given the group of the file it replaces, read before the rename.
     */
    public function test_converter_asks_for_the_group_of_the_replaced_policy(): void {
        $source = $this->preset('<NONE><SETTINGS><enablebadges>1</enablebadges></SETTINGS></NONE>');
        $target = $this->tempdir . '/qa.php';
        file_put_contents($target, 'old');
        $converter = new class ($source, 'qa', $target, true) extends preset_converter {
            /** @var array Calls to change_group(), as [path, gid]. */
            public static array $groupcalls = [];

            /**
             * Records the call instead of changing the group.
             *
             * @param string $path File to change.
             * @param int $gid Group id asked for.
             * @return bool
             */
            protected static function change_group(string $path, int $gid): bool {
                self::$groupcalls[] = [$path, $gid];
                return true;
            }
        };

        $result = $converter->convert();

        $this->assertTrue($result['success']);
        $this->assertCount(1, $converter::$groupcalls);
        $this->assertSame(filegroup($target), $converter::$groupcalls[0][1]);
        $this->assertNotSame($target, $converter::$groupcalls[0][0]);
    }

    /**
     * A successful write tells the administrator that the web server's user must be able to read the file.
     */
    public function test_converter_reminds_that_the_web_server_must_read_the_policy(): void {
        $source = $this->preset('<NONE><SETTINGS><enablebadges>1</enablebadges></SETTINGS></NONE>');
        $target = $this->tempdir . '/qa.php';

        $result = (new preset_converter($source, 'qa', $target))->convert();

        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['warnings']);
        $this->assertStringContainsString('web server user can read ' . $target, $result['warnings'][0]);
    }
}
