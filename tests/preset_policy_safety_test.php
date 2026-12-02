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
require_once(__DIR__ . '/fixtures/testable_presetshelper_tree.php');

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

    /**
     * The tool_configascode section of a preset is refused whole: its lists and task switches would otherwise be
     * forced from an untrusted file; another plugin's section is converted.
     */
    public function test_own_section_is_refused(): void {
        $path = $this->preset('<TOOL_CONFIGASCODE><SETTINGS><pluginallowlist>auth_none</pluginallowlist>'
            . '<sync_policy_task_enabled>0</sync_policy_task_enabled></SETTINGS></TOOL_CONFIGASCODE>'
            . '<MOD_LESSON><SETTINGS><maxanswers>2</maxanswers></SETTINGS></MOD_LESSON>');
        $helper = new presetshelper($path);

        $policy = $helper->get_policy_content();

        $this->assertStringNotContainsString('tool_configascode', substr($policy, strpos($policy, 'phpcs:disable')));
        $this->assertStringNotContainsString('auth_none', $policy);
        $this->assertStringContainsString("\$CFG->forced_plugin_settings['mod_lesson']['maxanswers'] = 2;", $policy);
        $this->assertSame(
            ["Skipped plugin 'tool_configascode': set its lists and tasks by hand in the policy."],
            $helper->get_messages()
        );
    }

    /**
     * Settings that name a program or a file are refused by name when the admin tree does not list them: core's
     * pathto*, aspellpath and geoip2file, and the plugin names of clamav, unoconv, tex, algebra and flatfile.
     */
    public function test_path_settings_outside_the_tree_are_refused_by_name(): void {
        $path = $this->preset('<NONE><SETTINGS><pathtophp>/bin/sh</pathtophp><aspellpath>/bin/sh</aspellpath>'
            . '<geoip2file>/etc/passwd</geoip2file><pathtosassc>/bin/sh</pathtosassc><enablebadges>1</enablebadges>'
            . '</SETTINGS></NONE>'
            . '<ANTIVIRUS_CLAMAV><SETTINGS><pathtoclam>/bin/sh</pathtoclam></SETTINGS></ANTIVIRUS_CLAMAV>'
            . '<FILEFORMAT_X><SETTINGS><pathtounoconv>/bin/sh</pathtounoconv></SETTINGS></FILEFORMAT_X>'
            . '<FILTER_TEX><SETTINGS><pathlatex>/bin/sh</pathlatex><density>120</density></SETTINGS></FILTER_TEX>'
            . '<FILTER_ALGEBRA><SETTINGS><pathconvert>/bin/sh</pathconvert></SETTINGS></FILTER_ALGEBRA>'
            . '<ENROL_FLATFILE><SETTINGS><location>/etc/passwd</location></SETTINGS></ENROL_FLATFILE>');
        $helper = new testable_presetshelper_tree($path);
        $helper->settingclassesoverride = [];

        $policy = $helper->get_policy_content();

        $this->assertStringNotContainsString('/bin/sh', $policy);
        $this->assertStringNotContainsString('/etc/passwd', $policy);
        $this->assertStringContainsString('$CFG->enablebadges = 1;', $policy);
        $this->assertStringContainsString("\$CFG->forced_plugin_settings['filter_tex']['density'] = 120;", $policy);
        $this->assertCount(9, $helper->get_messages());
        $this->assertStringContainsString('names a file or program on the server', $helper->get_messages()[0]);
    }

    /**
     * The admin tree's file class makes a setting a path setting whatever its name; a text setting with an ordinary
     * name is kept.
     */
    public function test_admin_tree_decides_for_the_settings_it_lists(): void {
        $path = $this->preset('<NONE><SETTINGS><somefile>/etc/passwd</somefile><sometext>x</sometext>'
            . '</SETTINGS></NONE>');
        $helper = new testable_presetshelper_tree($path);
        $helper->settingclassesoverride = [
            'none/somefile' => \admin_setting_configexecutable::class,
            'none/sometext' => \admin_setting_configtext::class,
        ];

        $policy = $helper->get_policy_content();

        $this->assertStringNotContainsString('/etc/passwd', $policy);
        $this->assertStringContainsString("\$CFG->sometext = 'x';", $policy);
    }

    /**
     * A path-like name is refused although the admin tree lists the setting with a text class (the clamav socket
     * and the solr TLS files are configtext); the settings beside them, listed the same way, convert.
     */
    public function test_path_like_names_are_refused_though_the_tree_lists_them_as_text(): void {
        $path = $this->preset('<NONE><SETTINGS><pathtonothing>/bin/sh</pathtonothing><enablebadges>1</enablebadges>'
            . '</SETTINGS></NONE>'
            . '<ANTIVIRUS_CLAMAV><SETTINGS><pathtounixsocket>/var/run/x.sock</pathtounixsocket></SETTINGS></ANTIVIRUS_CLAMAV>'
            . '<SEARCH_SOLR><SETTINGS><ssl_cert>/etc/c</ssl_cert><ssl_key>/etc/k</ssl_key><ssl_cainfo>/etc/ca</ssl_cainfo>'
            . '<ssl_capath>/etc/cap</ssl_capath><alternatessl_capath>/etc/acap</alternatessl_capath>'
            . '<alternatessl_cert>/etc/ac</alternatessl_cert><server_timeout>30</server_timeout></SETTINGS></SEARCH_SOLR>');
        $helper = new testable_presetshelper_tree($path);
        $helper->settingclassesoverride = [
            'none/pathtonothing' => \admin_setting_configtext::class,
            'antivirus_clamav/pathtounixsocket' => \admin_setting_configtext::class,
            'search_solr/ssl_cert' => \admin_setting_configtext::class,
            'search_solr/ssl_key' => \admin_setting_configtext::class,
            'search_solr/ssl_cainfo' => \admin_setting_configtext::class,
            'search_solr/ssl_capath' => \admin_setting_configtext::class,
            'search_solr/alternatessl_capath' => \admin_setting_configtext::class,
            'search_solr/alternatessl_cert' => \admin_setting_configtext::class,
            'search_solr/server_timeout' => \admin_setting_configtext::class,
        ];

        $policy = $helper->get_policy_content();

        foreach (['/bin/sh', '/var/run', '/etc/'] as $text) {
            $this->assertStringNotContainsString($text, $policy);
        }
        $this->assertStringContainsString('$CFG->enablebadges = 1;', $policy);
        $this->assertStringContainsString("['search_solr']['server_timeout'] = 30;", $policy);
        $this->assertCount(8, array_filter($helper->get_messages(), fn($m) => str_contains($m, 'names a file or program')));
    }

    /**
     * Secrets never reach a generated policy: the names in core's sensiblesettings list and the narrow secret
     * names; settings whose names only mention passwords (passwordpolicy, minpasswordlength) are kept.
     */
    public function test_secrets_are_skipped(): void {
        $path = $this->preset('<NONE><SETTINGS><smtppass>hunter2</smtppass><smtpuser>u</smtpuser>'
            . '<recaptchaprivatekey>k</recaptchaprivatekey><passwordpolicy>1</passwordpolicy>'
            . '<minpasswordlength>8</minpasswordlength></SETTINGS></NONE>'
            . '<AUTH_LDAP><SETTINGS><bind_pw>hunter2</bind_pw></SETTINGS></AUTH_LDAP>'
            . '<LOCAL_X><SETTINGS><api_secret>s</api_secret><webhook_token>t</webhook_token>'
            . '<accesspassword>p</accesspassword><signing_salt>s</signing_salt></SETTINGS></LOCAL_X>');
        $helper = new presetshelper($path);

        $policy = $helper->get_policy_content();

        $secrets = ['hunter2', 'smtpuser', 'recaptchaprivatekey', 'api_secret', 'webhook_token', 'accesspassword', 'signing_salt'];
        foreach ($secrets as $text) {
            $this->assertStringNotContainsString($text, substr($policy, strpos($policy, 'phpcs:disable')), $text);
        }
        $this->assertStringContainsString('$CFG->passwordpolicy = 1;', $policy);
        $this->assertStringContainsString('$CFG->minpasswordlength = 8;', $policy);
        $this->assertCount(8, array_filter($helper->get_messages(), fn($m) => str_contains($m, 'it holds a secret')));
    }

    /**
     * A secret is left out when only its admin setting class, its value or one of the wider secret names says so:
     * a password setting with a neutral name, a URL with a password, a private key, and api_key, client_pwd,
     * privatekey, webhook_hmac, sentry_dsn, signingkey, pushaccesskey; the text setting and the timeout beside them convert.
     */
    public function test_secrets_by_class_value_and_wider_names_are_skipped(): void {
        $path = $this->preset('<LOCAL_X><SETTINGS><clientcode>hunter2</clientcode><vaultvalue>hunter3</vaultvalue>'
            . '<cachestore>redis://:hunter4@cache</cachestore>'
            . '<tlsmaterial>-----BEGIN ED25519 PRIVATE KEY-----hunter5</tlsmaterial>'
            . '<api_key>hunter6</api_key><client_pwd>hunter7</client_pwd><privatekey>hunter8</privatekey>'
            . '<webhook_hmac>hunter9</webhook_hmac><sentry_dsn>hunter0</sentry_dsn>'
            . '<signingkey>hunterA</signingkey><pushaccesskey>hunterB</pushaccesskey>'
            . '<label>x</label><timeout>30</timeout></SETTINGS></LOCAL_X>');
        $helper = new testable_presetshelper_tree($path);
        $helper->settingclassesoverride = [
            'local_x/clientcode' => \admin_setting_configpasswordunmask::class,
            'local_x/vaultvalue' => \admin_setting_encryptedpassword::class,
            'local_x/label' => \admin_setting_configtext::class,
        ];

        $policy = $helper->get_policy_content();

        $this->assertStringNotContainsString('hunter', $policy);
        $this->assertStringContainsString("['local_x']['label'] = 'x';", $policy);
        $this->assertStringContainsString("['local_x']['timeout'] = 30;", $policy);
        $this->assertCount(11, array_filter($helper->get_messages(), fn($m) => str_contains($m, 'it holds a secret')));
    }

    /**
     * Settings that open or close a way into the site (web services, enrolment methods, cron from the web) are
     * converted with a message to review them; enablebadges beside them converts without one.
     */
    public function test_access_settings_are_listed_for_review(): void {
        $path = $this->preset('<NONE><SETTINGS><enablewebservices>1</enablewebservices>'
            . '<enablemobilewebservice>1</enablemobilewebservice><webserviceprotocols>rest</webserviceprotocols>'
            . '<enrol_plugins_enabled>manual,guest</enrol_plugins_enabled><cronclionly>0</cronclionly>'
            . '<enablebadges>1</enablebadges></SETTINGS></NONE>');
        $helper = new presetshelper($path);

        $policy = $helper->get_policy_content();

        $this->assertStringContainsString("\$CFG->enrol_plugins_enabled = 'manual,guest';", $policy);
        $this->assertStringContainsString('$CFG->enablebadges = 1;', $policy);
        $this->assertCount(5, $helper->get_messages());
        $this->assertContains(
            "Review setting 'none/cronclionly' before deploying the policy: it opens or closes a way into the site.",
            $helper->get_messages()
        );
    }

    /**
     * Settings that put markup on every page or steer outbound requests are converted with a message to review them.
     */
    public function test_risky_core_settings_are_listed_for_review(): void {
        $path = $this->preset('<NONE><SETTINGS><additionalhtmlhead>&lt;script&gt;</additionalhtmlhead>'
            . '<curlsecurityblockedhosts></curlsecurityblockedhosts><proxyhost>p</proxyhost>'
            . '<getremoteaddrconf>0</getremoteaddrconf><enabletrusttext>1</enabletrusttext>'
            . '<allowobjectembed>1</allowobjectembed><enablebadges>1</enablebadges></SETTINGS></NONE>');
        $helper = new presetshelper($path);

        $policy = $helper->get_policy_content();

        $this->assertStringContainsString("\$CFG->additionalhtmlhead = '<script>';", $policy);
        $this->assertCount(6, $helper->get_messages());
        $this->assertSame(
            "Review setting 'none/additionalhtmlhead' before deploying the policy: it puts markup on every page or steers "
                . "outbound requests or client addresses.",
            $helper->get_messages()[0]
        );
    }

    /**
     * Plugin settings that steer an outbound or logging destination convert with a message to review them: the
     * log store's database settings and names ending in host, url, server, endpoint or socket; the settings beside
     * them, and the log store's password (a secret), do not.
     */
    public function test_outbound_plugin_settings_are_listed_for_review(): void {
        $path = $this->preset('<LOGSTORE_DATABASE><SETTINGS><dbhost>h</dbhost><dbsocket>s</dbsocket><dbname>n</dbname>'
            . '<dbtable>t</dbtable><dbdriver>d</dbdriver><dbuser>u</dbuser><dbpass>hunter2</dbpass></SETTINGS></LOGSTORE_DATABASE>'
            . '<LOCAL_X><SETTINGS><apiurl>u</apiurl><mailserver>m</mailserver><endpoint>e</endpoint><unixsocket>k</unixsocket>'
            . '<webhost>w</webhost><timeout>30</timeout></SETTINGS></LOCAL_X>');
        $helper = new presetshelper($path);

        $policy = $helper->get_policy_content();

        $reviewed = array_filter($helper->get_messages(), fn($m) => str_starts_with($m, 'Review setting '));
        $this->assertCount(11, $reviewed);
        $this->assertContains(
            "Review setting 'logstore_database/dbhost' before deploying the policy: it steers an outbound connection or a "
                . "logging destination.",
            $reviewed
        );
        $this->assertStringContainsString("['local_x']['timeout'] = 30;", $policy);
        $this->assertStringNotContainsString('hunter2', $policy);
        $this->assertCount(1, array_filter($helper->get_messages(), fn($m) => str_contains($m, 'it holds a secret')));
    }

    /**
     * Element names reach the CLI without C1 or bidirectional controls, and text that is not UTF-8 keeps only
     * printable ASCII.
     */
    public function test_clean_comment_text_removes_c1_and_bidi_controls(): void {
        $this->assertSame(
            'abcdefg',
            testable_presetshelper_unsafe::expose_clean_comment_text("a\u{009B}b\u{202E}c\u{2066}d\u{200F}e\u{061C}f\x1Bg")
        );
        $this->assertSame('ab', testable_presetshelper_unsafe::expose_clean_comment_text("a\x9Bb"));
        $this->assertSame('café', testable_presetshelper_unsafe::expose_clean_comment_text('café'));
    }

    /**
     * An --env value that would silently become the default policy is refused; a valid one and 'default' are not.
     */
    public function test_environment_option_refuses_a_fallback(): void {
        foreach (['', '  ', 'qa.eu', 'prod;x', 'common', 'default.a.b'] as $env) {
            $this->assertNotNull(preset_converter::environment_option_error($env), $env);
        }
        foreach (['qa', 'PROD', 'default', 'dev.local'] as $env) {
            $this->assertNull(preset_converter::environment_option_error($env), $env);
        }
    }

    /**
     * Replacing an executable, world-writable policy keeps its group and read bits only, and the reminder states
     * the mode the file ended with.
     */
    public function test_converter_drops_execute_and_world_write_bits(): void {
        $source = $this->preset('<NONE><SETTINGS><enablebadges>1</enablebadges></SETTINGS></NONE>');
        $target = $this->tempdir . '/qa.php';
        file_put_contents($target, 'old');
        chmod($target, 0777);

        $result = (new preset_converter($source, 'qa', $target, true))->convert();

        $this->assertTrue($result['success']);
        clearstatcache();
        $this->assertSame(0664, fileperms($target) & 0777);
        $this->assertStringContainsString('its mode is 0664, so every local user can read it.', end($result['warnings']));

        $result = (new preset_converter($source, 'qa', $this->tempdir . '/new.php'))->convert();
        $this->assertStringContainsString('its mode is 0640, readable by its owner and group only.', end($result['warnings']));
    }
}
