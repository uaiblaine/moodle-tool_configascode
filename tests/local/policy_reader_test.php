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
use moodle_exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\presetshelper;
use tool_configascode\testable_presetshelper_tree;

/**
 * The reader of the deployed policy files: static, literal-only, and never handing out a value the rules refuse.
 *
 * Every policy is written by the test into a directory of its own request, read through {@see testable_policy_reader}.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(policy_reader::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class policy_reader_test extends advanced_testcase {
    /** The guard every policy starts with. */
    private const GUARD = "defined('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED') || defined('MOODLE_INTERNAL') || die();";

    /**
     * Loads the fixtures.
     */
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once(__DIR__ . '/../fixtures/testable_policy_reader.php');
        require_once(__DIR__ . '/../fixtures/testable_presetshelper_tree.php');
    }

    /**
     * A reader of a new directory, with the files given (name => PHP text).
     *
     * @param array $files File names and contents.
     * @param ?presetshelper $rules The rules, or the plain helper.
     * @return testable_policy_reader
     */
    private static function reader(array $files, ?presetshelper $rules = null): testable_policy_reader {
        $reader = new testable_policy_reader($rules ?? new presetshelper('unused.xml'));
        $reader->directory = make_request_directory();
        foreach ($files as $name => $text) {
            file_put_contents($reader->directory . '/' . $name, $text);
        }
        return $reader;
    }

    /**
     * The names of a file's unread lines, by line.
     *
     * @param array $file One file of the reader's result.
     * @return array<int, ?string>
     */
    private static function unread(array $file): array {
        return array_column($file['unread'], 'name', 'line');
    }

    /**
     * Secrets (by name, by admin setting class, by value), a theme, this plugin's own setting and a bootstrap key are
     * unread lines with their names and never their values; an ordinary line beside them is read with its value.
     */
    public function test_reader_never_returns_a_secret_literal(): void {
        $rules = new testable_presetshelper_tree('unused.xml');
        $rules->settingclassesoverride = ['mod_x/apitext' => \admin_setting_configpasswordunmask::class];
        $reader = self::reader(['prod.php' => implode("\n", [
            '<?php',
            self::GUARD,
            "require_once(__DIR__ . '/common.php');",
            '$CFG->forcelogin = 1;',
            "\$CFG->smtppass = 'Hunter2-name';",
            "\$CFG->forced_plugin_settings['auth_ldap']['bind_pw'] = 'Hunter2-ldap';",
            "\$CFG->supportpage = 'https://user:Hunter2-url@proxy.example';",
            "\$CFG->forced_plugin_settings['mod_x']['apitext'] = 'Hunter2-class';",
            "\$CFG->forced_plugin_settings['theme_classic']['brandcolor'] = 'Hunter2-theme';",
            "\$CFG->forced_plugin_settings['tool_configascode']['pluginallowlist'] = 'Hunter2-own';",
            "\$CFG->dbpass = 'Hunter2-db';",
            '',
        ])], $rules);

        $result = $reader->read('prod');

        $file = $result['files']['env'];
        $this->assertTrue($file['exists']);
        $this->assertSame(['none/forcelogin'], array_keys($file['entries']));
        $this->assertSame('1', $file['entries']['none/forcelogin']['value']);
        $this->assertSame(1, $file['entries']['none/forcelogin']['php']);
        $this->assertSame(4, $file['entries']['none/forcelogin']['line']);
        $this->assertSame([
            5 => 'none/smtppass',
            6 => 'auth_ldap/bind_pw',
            7 => 'none/supportpage',
            8 => 'mod_x/apitext',
            9 => 'theme_classic/brandcolor',
            10 => 'tool_configascode/pluginallowlist',
            11 => 'none/dbpass',
        ], self::unread($file));
        $this->assertStringNotContainsString('Hunter2', serialize($result));
    }

    /**
     * The reader tokenises a file and never runs it: a statement that sets a global when run stays unset and is an
     * unread line; the control includes the same file, which sets it.
     */
    public function test_reader_never_executes_the_file(): void {
        $reader = self::reader(['prod.php' => implode("\n", [
            '<?php',
            "\$GLOBALS['tool_configascode_reader_ran'] = true;",
            '$CFG->forcelogin = 1;',
            '',
        ])]);

        $result = $reader->read('prod');

        $this->assertArrayNotHasKey('tool_configascode_reader_ran', $GLOBALS);
        $this->assertSame([2 => null], self::unread($result['files']['env']));
        $this->assertSame(['none/forcelogin'], array_keys($result['files']['env']['entries']));

        $CFG = new \stdClass();
        include($reader->directory . '/prod.php');
        $this->assertTrue($GLOBALS['tool_configascode_reader_ran']);
        $this->assertSame(1, $CFG->forcelogin);
        unset($GLOBALS['tool_configascode_reader_ran']);
    }

    /**
     * Environment names that leave the directory, name the common file or are no environment are refused before any
     * file is opened; the control, a name that normalises to an environment, reads its file.
     *
     * @param string $environment The name asked for.
     */
    #[DataProvider('refused_environment_provider')]
    public function test_reader_refuses_traversal(string $environment): void {
        $reader = self::reader(['prod.php' => "<?php\n\$CFG->forcelogin = 1;\n"]);
        $this->assertSame(['none/forcelogin'], array_keys($reader->read('Production')['files']['env']['entries']));

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('export_invalidenvironment', 'tool_configascode'));
        $reader->read($environment);
    }

    /**
     * Names the reader refuses.
     *
     * @return array
     */
    public static function refused_environment_provider(): array {
        return [
            'parent' => ['../prod'],
            'nested' => ['prod/../../etc/passwd'],
            'absolute' => ['/etc/passwd'],
            'common' => ['common'],
            'empty' => [''],
            'dots' => ['..'],
            'initial suffix' => ['qa.initial'],
            'unsafe characters' => ['prod;x'],
        ];
    }

    /**
     * A policy that is a link to a file outside the directory is not read: the whole file is one unread line 0. The
     * control, the same text as a file of the directory, is read.
     */
    public function test_reader_reads_only_files_of_the_policy_directory(): void {
        $outside = make_request_directory() . '/outside.php';
        file_put_contents($outside, "<?php\n\$CFG->forcelogin = 1;\n");
        $reader = self::reader(['stage.php' => "<?php\n\$CFG->forcelogin = 1;\n"]);
        symlink($outside, $reader->directory . '/qa.php');

        $linked = $reader->read('qa')['files']['env'];
        $control = $reader->read('stage')['files']['env'];

        $this->assertTrue($linked['exists']);
        $this->assertSame([], $linked['entries']);
        $this->assertSame([0 => null], self::unread($linked));
        $this->assertSame(['none/forcelogin'], array_keys($control['entries']));
    }

    /**
     * A file over the size cap is not tokenised: one unread line 0; the control just under the cap is read.
     */
    public function test_reader_refuses_a_file_over_the_size_cap(): void {
        $text = "<?php\n\$CFG->forcelogin = 1;\n// ";
        $under = $text . str_repeat('x', policy_reader::MAX_FILE_SIZE - strlen($text)) . "\n";
        $over = $text . str_repeat('x', policy_reader::MAX_FILE_SIZE) . "\n";
        $reader = self::reader(['prod.php' => $over, 'stage.php' => substr($under, 0, policy_reader::MAX_FILE_SIZE)]);

        $refused = $reader->read('prod')['files']['env'];
        $control = $reader->read('stage')['files']['env'];

        $this->assertSame([], $refused['entries']);
        $this->assertSame([0 => null], self::unread($refused));
        $this->assertSame(['none/forcelogin'], array_keys($control['entries']));
    }

    /**
     * Exactly the literals a converter writes are read; any other expression is an unread line that keeps its name.
     *
     * @param string $literal The right-hand side of the assignment.
     * @param bool $read Whether the line is read.
     * @param ?string $value The value as the configuration table holds it, when read.
     * @param mixed $php The PHP value, when read.
     */
    #[DataProvider('literal_provider')]
    public function test_reader_understands_literals_only(string $literal, bool $read, ?string $value, mixed $php): void {
        $reader = self::reader(['prod.php' => "<?php\n\$CFG->forcelogin = 1;\n\$CFG->testsetting = " . $literal . ";\n"]);

        $file = $reader->read('prod')['files']['env'];

        $this->assertArrayHasKey('none/forcelogin', $file['entries']);
        if ($read) {
            $this->assertSame([], $file['unread']);
            $this->assertSame($value, $file['entries']['none/testsetting']['value']);
            $this->assertSame($php, $file['entries']['none/testsetting']['php']);
        } else {
            $this->assertArrayNotHasKey('none/testsetting', $file['entries']);
            $this->assertSame([3 => 'none/testsetting'], self::unread($file));
        }
    }

    /**
     * Right-hand sides, read or not.
     *
     * @return array
     */
    public static function literal_provider(): array {
        $backslash = chr(92);
        return [
            'single-quoted' => ["'x y'", true, 'x y', 'x y'],
            'escaped quote' => ["'it" . $backslash . "'s'", true, "it's", "it's"],
            'escaped backslash' => ["'a" . $backslash . $backslash . "b'", true, 'a' . $backslash . 'b', 'a' . $backslash . 'b'],
            'other backslash kept' => ["'a" . $backslash . "nb'", true, 'a' . $backslash . 'nb', 'a' . $backslash . 'nb'],
            'plain double-quoted' => ['"plain"', true, 'plain', 'plain'],
            'interpolation' => ['"with $var"', false, null, null],
            'double-quoted escape' => ['"a' . $backslash . 'n"', false, null, null],
            'int' => ['42', true, '42', 42],
            'zero' => ['0', true, '0', 0],
            'negative int' => ['-3', true, '-3', -3],
            'float' => ['1.5', true, '1.5', 1.5],
            'negative float' => ['-0.25', true, '-0.25', -0.25],
            'true' => ['true', true, '1', true],
            'false' => ['FALSE', true, '0', false],
            'null' => ['null', true, '', null],
            'octal' => ['010', false, null, null],
            'hexadecimal' => ['0x1F', false, null, null],
            'exponent' => ['1e3', false, null, null],
            'separator' => ['1_000', false, null, null],
            'concatenation' => ["'a' . 'b'", false, null, null],
            'call' => ['getenv(\'X\')', false, null, null],
            'constant' => ['PHP_INT_MAX', false, null, null],
            'array' => ['[1]', false, null, null],
            'variable' => ['$x', false, null, null],
        ];
    }

    /**
     * The boilerplate of a generated policy and its denylist block are read as such; the denylist counts only with the
     * implode line that hands it to this plugin, and an entry that is no component is unread.
     */
    public function test_reader_reads_boilerplate_and_the_denylist_block(): void {
        $implode = "\$CFG->forced_plugin_settings['tool_configascode']['plugindenylist'] = "
            . 'implode("' . chr(92) . 'n", $denylist);';
        $reader = self::reader([
            'prod.php' => implode("\n", [
                '<?php',
                self::GUARD,
                "require_once(__DIR__ . '/common.php');",
                '$denylist = [];',
                "\$denylist[] = 'mod_forum';",
                "\$denylist[] = 'Mod-X';",
                "\$denylist[] = 'block_html';",
                $implode,
                '',
            ]),
            'stage.php' => implode("\n", ['<?php', '$denylist = [];', "\$denylist[] = 'mod_forum';", '']),
        ]);

        $prod = $reader->read('prod')['files']['env'];
        $stage = $reader->read('stage')['files']['env'];

        $this->assertSame(['mod_forum', 'block_html'], array_keys($prod['denylist']));
        $this->assertSame([6 => 'denylist'], self::unread($prod));
        $this->assertSame([], $stage['denylist']);
        $this->assertSame([3 => 'denylist'], self::unread($stage));
    }

    /**
     * The blocks of the initial plugin lists are read in an initial file: an entry counts once its list has started; an
     * entry before the start, or one that is no literal component or type wildcard, is an unread line of its list that
     * changes nothing else, and a statement of a list that can change more is not contained. A forced file reads none
     * of it.
     */
    public function test_reader_reads_the_initial_plugin_lists(): void {
        $block = implode("\n", [
            "\$initialdenylist[] = 'mod_wiki';",
            '$initialdenylist = [];',
            "\$initialdenylist[] = 'mod_forum';",
            "\$initialdenylist[] = 'Mod-X';",
            '$initialallowlist = [];',
            "\$initialallowlist[] = 'mod_*';",
            "\$initialallowlist[] = strval('MOD_X');",
            '$initialallowlist[] = $initialallowlist = 1;',
        ]);
        $reader = self::reader([
            'prod.initial.php' => "<?php\n" . self::GUARD . "\n" . $block . "\n",
            'prod.php' => "<?php\n" . self::GUARD . "\n" . $block . "\n",
        ]);

        $files = $reader->read('prod')['files'];

        $initial = $files['envinitial'];
        $this->assertSame(['mod_forum' => 5], $initial['denylist']);
        $this->assertTrue($initial['haslist']);
        $this->assertSame(['mod_*' => 8], $initial['allowlist']);
        $this->assertTrue($initial['hasallowlist']);
        $this->assertSame([], $initial['entries']);
        $this->assertSame(
            [3 => 'initialdenylist', 6 => 'initialdenylist', 9 => 'initialallowlist', 10 => 'initialallowlist'],
            self::unread($initial)
        );
        $this->assertSame([3 => true, 6 => true, 9 => true, 10 => false], array_column($initial['unread'], 'contained', 'line'));

        $forced = $files['env'];
        $this->assertSame([], $forced['denylist']);
        $this->assertSame([], $forced['allowlist']);
        $this->assertFalse($forced['haslist']);
        $this->assertSame(range(3, 10), array_keys(self::unread($forced)));
    }

    /**
     * A type wildcard is an entry of the initial allowlist only: in the initial denylist it is an unread line of that list,
     * which blocks the list, while the same entry in the allowlist beside it is read.
     */
    public function test_a_wildcard_is_read_in_the_initial_allowlist_only(): void {
        $reader = self::reader(['prod.initial.php' => implode("\n", [
            '<?php',
            '$initialdenylist = [];',
            "\$initialdenylist[] = 'mod_*';",
            "\$initialdenylist[] = 'mod_wiki';",
            '$initialallowlist = [];',
            "\$initialallowlist[] = 'mod_*';",
            '',
        ])]);

        $file = $reader->read('prod')['files']['envinitial'];

        $this->assertSame(['mod_wiki' => 4], $file['denylist']);
        $this->assertSame(['mod_*' => 6], $file['allowlist']);
        $this->assertSame([3 => 'initialdenylist'], self::unread($file));
    }

    /**
     * A second start of a list drops the entries above it, which become unread lines of the list.
     */
    public function test_a_second_start_drops_the_entries_above_it(): void {
        $reader = self::reader(['prod.initial.php' => implode("\n", [
            '<?php',
            '$initialdenylist = [];',
            "\$initialdenylist[] = 'mod_forum';",
            '$initialdenylist = [];',
            "\$initialdenylist[] = 'mod_wiki';",
            '',
        ])]);

        $file = $reader->read('prod')['files']['envinitial'];

        $this->assertSame(['mod_wiki' => 5], $file['denylist']);
        $this->assertSame([3 => 'initialdenylist'], self::unread($file));
    }

    /**
     * Each layer reads its own syntax: $defaults is unread in a forced file and $CFG in an initial file; the four files
     * are read apart, the initial file's require of its common file is boilerplate, and core's settings sit under
     * $defaults['moodle'].
     */
    public function test_reader_keeps_the_layers_apart(): void {
        $reader = self::reader([
            'prod.php' => "<?php\n\$defaults['moodle']['forcelogin'] = 1;\n\$CFG->enablebadges = 0;\n",
            'common.php' => "<?php\n" . self::GUARD . "\n\$CFG->enableblogs = 0;\n",
            'prod.initial.php' => implode("\n", [
                '<?php',
                self::GUARD,
                "require(__DIR__ . '/common.initial.php');",
                '$CFG->forcelogin = 1;',
                "\$defaults['moodle']['forcelogin'] = 1;",
                "\$defaults['none']['enablebadges'] = 1;",
                "\$defaults['mod_lesson']['maxanswers'] = 2;",
                "require_once(__DIR__ . '/common.php');",
                '',
            ]),
            'common.initial.php' => "<?php\n\$defaults['moodle']['enablebadges'] = 1;\n",
        ]);

        $files = $reader->read('prod')['files'];

        $this->assertSame(['none/enablebadges'], array_keys($files['env']['entries']));
        $this->assertSame([2 => 'none/forcelogin'], self::unread($files['env']));
        $this->assertSame(['none/enableblogs'], array_keys($files['common']['entries']));
        $this->assertSame(['none/forcelogin', 'mod_lesson/maxanswers'], array_keys($files['envinitial']['entries']));
        $this->assertSame([4 => 'none/forcelogin', 6 => 'none/enablebadges', 8 => null], self::unread($files['envinitial']));
        $this->assertSame(['none/enablebadges'], array_keys($files['commoninitial']['entries']));
        $this->assertSame('prod.initial.php', $files['envinitial']['file']);
    }

    /**
     * A missing file is reported as missing, with nothing read and nothing unread.
     */
    public function test_reader_reports_a_missing_file(): void {
        $reader = self::reader([]);

        $files = $reader->read('qa')['files'];

        foreach (['env' => 'qa.php', 'common' => 'common.php', 'envinitial' => 'qa.initial.php'] as $id => $name) {
            $this->assertSame($name, $files[$id]['file']);
            $this->assertFalse($files[$id]['exists']);
            $this->assertSame([], $files[$id]['entries']);
            $this->assertSame([], $files[$id]['unread']);
        }
    }

    /**
     * The plugin's own policy directory holds the stubs: every one is read with nothing unread, so a stub carries only
     * the boilerplate the reader knows.
     */
    public function test_the_shipped_stubs_read_cleanly(): void {
        $reader = new policy_reader(new presetshelper('unused.xml'));

        foreach (['prod', 'stage', 'dev', 'local', 'default'] as $environment) {
            $files = $reader->read($environment)['files'];
            foreach ($files as $id => $file) {
                $this->assertTrue($file['exists'], $environment . ' ' . $id);
                $this->assertSame([], $file['unread'], $environment . ' ' . $id);
                $this->assertSame([], $file['entries'], $environment . ' ' . $id);
            }
        }
    }

    /**
     * After a statement that can end the file or open a block the reader cannot follow, every later line is unread,
     * never an entry; what came before is still read.
     *
     * @param string $statement The statement, on line 3 of the file.
     * @param string $closer What closes its block after line 5, so that the file parses.
     */
    #[DataProvider('stopping_statement_provider')]
    public function test_reader_stops_after_flow_it_cannot_follow(string $statement, string $closer = ''): void {
        $reader = self::reader([
            'prod.php' => "<?php\n\$CFG->forcelogin = 1;\n" . $statement . "\n\$CFG->enablebadges = 0;\n"
                . "\$CFG->enableblogs = 0;\n" . $closer . "\n",
        ]);

        $file = $reader->read('prod')['files']['env'];

        $this->assertSame(['none/forcelogin'], array_keys($file['entries']));
        // A block's colon joins line 4 to the statement, so line 5 is the one that shows what follows.
        $this->assertSame('none/enableblogs', self::unread($file)[5]);
        $this->assertStringNotContainsString("'value'", var_export($file['unread'], true));
    }

    /**
     * Statements after which nothing is read.
     *
     * @return array
     */
    public static function stopping_statement_provider(): array {
        return [
            'return' => ['return;'],
            'return a value' => ['return 1;'],
            'return in a block' => ['if (getenv(\'X\')) { return; }'],
            'return without a block' => ['if (getenv(\'X\')) return;'],
            'exit' => ['exit;'],
            'die' => ['die();'],
            'another guard' => ["defined('MOODLE_INTERNAL') || die();"],
            'die in a function' => ['function stop_here() { die(); }'],
            'goto' => ['goto end;'],
            'throw' => ["throw new \\Exception('x');"],
            'throw in a block' => ["if (getenv('X')) { throw new \\Exception('x'); }"],
            'a close tag in a block' => ["if (getenv('X')) { ?><?php", '}'],
            'a close tag after a condition' => ["if (getenv('X')) ?><?php"],
            'a close tag after a statement in a block' => ["if (getenv('X')) { \$a = 1; ?><?php", '}'],
            'a close tag in a loop' => ["while (getenv('X')) { ?><?php", 'break; }'],
            'if with a colon' => ['if (false):', 'endif;'],
            'while with a colon' => ['while (false):', 'endwhile;'],
            'for with a colon' => ['for ($i = 0; $i < 0; $i++):', 'endfor;'],
            'foreach with a colon' => ['foreach ([] as $x):', 'endforeach;'],
            'switch with a colon' => ['switch (1): case 2: break;', 'endswitch;'],
            'declare with a colon' => ['declare(ticks=1):', 'enddeclare;'],
        ];
    }

    /**
     * The reader asks whether a contained line's call runs from the fact PHP gives: in a process whose disable_functions
     * lists a function, that function is undefined. The control is the same process without the setting.
     */
    public function test_a_disabled_function_does_not_run(): void {
        $probe = make_request_directory() . '/probe.php';
        file_put_contents($probe, implode("\n", [
            '<?php',
            'require($argv[1]);',
            "\$runs = new ReflectionMethod(\\tool_configascode\\local\\policy_reader::class, 'function_runs');",
            "echo var_export(\$runs->invoke(null, 'intval'), true);",
        ]));
        $run = function (string $settings) use ($probe): string {
            $command = escapeshellarg(PHP_BINARY) . ' -n ' . $settings . ' ' . escapeshellarg($probe) . ' '
                . escapeshellarg(__DIR__ . '/../../classes/local/policy_reader.php') . ' 2>&1';
            return (string) shell_exec($command);
        };

        $this->assertSame('false', $run('-d disable_functions=intval'));
        $this->assertSame('true', $run(''));
    }

    /**
     * A file that does not parse never runs, since core's include of it throws before its first line: it is unread
     * whole, the line before the error included. The control is the same file without the error.
     */
    public function test_a_file_that_does_not_parse_is_unread(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $text = fn(string $broken): string => "<?php\n\$defaults['moodle']['forcelogin'] = 1;\n{$broken}\n";
        $reader = self::reader(['prod.initial.php' => $text("\$defaults['moodle']['cachejs'] = 1);")]);

        $file = $reader->read('prod')['files']['envinitial'];

        $this->assertSame([], $file['entries']);
        $this->assertSame([['line' => 0, 'name' => null]], $file['unread']);

        $file = self::reader(['prod.initial.php' => $text("\$defaults['moodle']['cachejs'] = 1;")])
            ->read('prod')['files']['envinitial'];
        $this->assertSame(['none/forcelogin', 'none/cachejs'], array_keys($file['entries']));
    }

    /**
     * Every function a contained line may call reads its arguments and writes none: a parameter taken by reference
     * writes the variable passed to it (str_replace()'s count), which the reader never follows. The control is a core
     * function that does, which the same check finds.
     */
    public function test_no_pure_call_writes_an_argument(): void {
        $writes = fn(string $function): array => array_values(array_map(
            fn(\ReflectionParameter $parameter): string => $parameter->getName(),
            array_filter(
                (new \ReflectionFunction($function))->getParameters(),
                fn(\ReflectionParameter $parameter): bool => $parameter->isPassedByReference(),
            ),
        ));
        $calls = array_merge(['getenv'], (new \ReflectionClassConstant(policy_reader::class, 'READ_CALLS'))->getValue());

        $this->assertNotEmpty($calls);
        foreach ($calls as $function) {
            $this->assertSame([], $writes($function), $function);
        }
        $this->assertSame(['count'], $writes('str_ireplace'));
    }

    /**
     * The statements that stop nothing: the guard, a return inside a function or a closure, a braced block, a
     * ternary and a close tag between two whole statements. In an initial file Moodle's own guard stops nothing
     * either, since core includes the file.
     */
    public function test_reader_reads_on_after_flow_that_ends_nothing(): void {
        $reader = self::reader([
            'prod.php' => implode("\n", [
                '<?php',
                self::GUARD,
                'function helper_value(): int { return 1; }',
                '$closure = function () { return 2; };',
                'class helper_class { public function value(): int { return 3; } }',
                'if (getenv(\'X\')) { $other = true ? 1 : 2; }',
                '?><?php',
                '$CFG->enablebadges = 0;',
                '',
            ]),
            'prod.initial.php' => "<?php\ndefined('MOODLE_INTERNAL') || die();\n\$defaults['moodle']['forcelogin'] = 1;\n",
        ]);

        $files = $reader->read('prod')['files'];

        $this->assertSame(['none/enablebadges'], array_keys($files['env']['entries']));
        $this->assertSame(['none/forcelogin'], array_keys($files['envinitial']['entries']));
    }

    /**
     * An initial file's arrays are read in the form of the setting they name, with the value the table would hold; a
     * forced file's arrays are not. An array that is nested, holds anything but literals, is of the wrong form, names a
     * setting the administration does not list or holds a secret is an unread line, never a value.
     */
    public function test_arrays_of_an_initial_file(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $reader = self::reader([
            'prod.php' => "<?php\n" . self::GUARD . "\n\$CFG->userfiltersdefault = ['realname'];\n",
            'prod.initial.php' => implode("\n", [
                '<?php',
                "\$defaults['moodle']['userfiltersdefault'] = ['realname', 'username',];",
                "\$defaults['moodle']['showuseridentity'] = ['email' => 1, 'idnumber' => 0];",
                "\$defaults['tool_dataprivacy']['privacyrequestexpiry'] = ['v' => 2, 'u' => 86400];",
                "\$defaults['moodle']['calendar_weekend'] = [];",
                "\$defaults['moodle']['courserequestnotify'] = [['nested']];",
                "\$defaults['moodle']['frontpage'] = [FRONTPAGE];",
                "\$defaults['local_nosuchplugin']['list'] = ['a'];",
                "\$defaults['moodle']['frontpageloggedin'] = ['https://user:Hunter2@host'];",
                "\$defaults['moodle']['forcelogin'] = ['1'];",
                "\$defaults['moodle']['profileroles'] = ['https://user:Hunter2@host' => 0];",
                '',
            ]),
        ]);

        $files = $reader->read('prod')['files'];

        $initial = $files['envinitial'];
        $this->assertSame(
            [
                'none/userfiltersdefault' => 'realname,username',
                'none/showuseridentity' => 'email',
                'tool_dataprivacy/privacyrequestexpiry' => '172800',
                'none/calendar_weekend' => '0',
            ],
            array_map(fn(array $entry): string => $entry['value'], $initial['entries'])
        );
        $this->assertSame(['v' => 2, 'u' => 86400], $initial['entries']['tool_dataprivacy/privacyrequestexpiry']['php']);
        $this->assertSame([6, 7, 8, 9, 10, 11], array_keys(self::unread($initial)));
        $this->assertStringNotContainsString('Hunter2', serialize($files));
        $this->assertSame([], $files['env']['entries']);
        $this->assertSame([3 => 'none/userfiltersdefault'], self::unread($files['env']));
    }

    /**
     * The entries above the require of the common file are named: that file then overwrites them.
     */
    public function test_names_the_entries_the_common_file_overwrites(): void {
        $reader = self::reader(['prod.initial.php' => implode("\n", [
            '<?php',
            "\$defaults['moodle']['forcelogin'] = 1;",
            "require(__DIR__ . '/common.initial.php');",
            "\$defaults['moodle']['cachejs'] = 0;",
            '',
        ])]);

        $file = $reader->read('prod')['files']['envinitial'];

        $this->assertSame(['none/forcelogin'], $file['beforecommon']);
        $this->assertSame(['none/forcelogin', 'none/cachejs'], array_keys($file['entries']));
    }
}
