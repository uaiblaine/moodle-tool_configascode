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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testable_dashboard_file.php');

/**
 * The Dashboard file: what the reader accepts, what it refuses, and that the renderer writes only what it accepts.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(dashboard_file::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class dashboard_file_test extends advanced_testcase {
    /** The guard a generated file starts with. */
    private const GUARD = "defined('MOODLE_INTERNAL') || die();";

    /**
     * A file's text from statements.
     *
     * @param string[] $statements PHP statements.
     * @return string
     */
    private static function text(array $statements): string {
        return "<?php\n// A comment the reader skips.\n" . self::GUARD . "\n" . implode("\n", $statements) . "\n";
    }

    /**
     * The grammar's statements read as pages: regions in order, optional keys filled, constants as their values, a page
     * written empty kept with no regions.
     */
    public function test_reads_the_grammar(): void {
        $text = self::text([
            "\$dashboard['__default']['content'] = [",
            "    ['block' => 'html', 'config' => ['title' => 'Welcome', 'text' => '<p>Hi</p>', 'format' => FORMAT_HTML]],",
            "    ['block' => 'myoverview'],",
            "];",
            "\$dashboard['__default']['side-post'] = [",
            "    ['block' => 'recentlyaccesseditems', 'visible' => false],",
            "];",
            "\$dashboard['__courses'] = [];",
        ]);

        $read = (new dashboard_file())->parse($text);

        $this->assertNull($read['error']);
        $this->assertSame([
            '__default' => [
                'content' => [
                    ['block' => 'html', 'visible' => true, 'config' => ['title' => 'Welcome', 'text' => '<p>Hi</p>',
                        'format' => FORMAT_HTML]],
                    ['block' => 'myoverview', 'visible' => true, 'config' => []],
                ],
                'side-post' => [
                    ['block' => 'recentlyaccesseditems', 'visible' => false, 'config' => []],
                ],
            ],
            '__courses' => [],
        ], $read['pages']);
    }

    /**
     * Each statement outside the grammar makes the whole file unreadable, naming its reason, and leaves no page; the same
     * file with the statement in its grammar form reads.
     *
     * @param string[] $bad The statements with the one outside the grammar.
     * @param string $reason The UNREAD_ constant expected.
     * @param string[] $good The control: the same statements, read.
     */
    #[DataProvider('refusal_provider')]
    public function test_refuses_what_is_outside_the_grammar(array $bad, string $reason, array $good): void {
        $file = new dashboard_file();

        $refused = $file->parse(self::text($bad));
        $read = $file->parse(self::text($good));

        $this->assertSame($reason, $refused['error']['reason'] ?? null);
        $this->assertSame([], $refused['pages']);
        $this->assertNull($read['error']);
        $this->assertNotSame([], $read['pages']);
    }

    /**
     * Statements outside the grammar, each beside its control.
     *
     * @return array
     */
    public static function refusal_provider(): array {
        $region = fn(string $entries, string $region = 'content', string $page = '__default'): string =>
            "\$dashboard['{$page}']['{$region}'] = [{$entries}];";
        $html = "['block' => 'html']";
        return [
            'unknown key' => [[$region("['block' => 'html', 'weight' => 1]")], dashboard_file::UNREAD_ENTRY, [$region($html)]],
            'uploaded file' => [
                [$region("['block' => 'html', 'config' => ['text' => '<img src=\"@@PLUGINFILE@@/a.png\">']]")],
                dashboard_file::UNREAD_PLUGINFILE,
                [$region("['block' => 'html', 'config' => ['text' => '<img src=\"a.png\">']]")],
            ],
            'region twice' => [[$region($html), $region($html)], dashboard_file::UNREAD_DUPLICATE,
                [$region($html), $region($html, 'side-post')]],
            'page emptied and filled' => [["\$dashboard['__courses'] = [];", $region($html, 'content', '__courses')],
                dashboard_file::UNREAD_DUPLICATE, [$region($html, 'content', '__courses')]],
            'region then page emptied' => [[$region($html), "\$dashboard['__default'] = [];"],
                dashboard_file::UNREAD_DUPLICATE, [$region($html)]],
            'key twice' => [[$region("['block' => 'html', 'block' => 'html']")], dashboard_file::UNREAD_DUPLICATE,
                [$region($html)]],
            'bad region' => [[$region($html, 'Side post')], dashboard_file::UNREAD_REGION, [$region($html, 'side-post')]],
            'unknown page' => [[$region($html, 'content', '__other')], dashboard_file::UNREAD_PAGE,
                [$region($html, 'content', '__courses')]],
            'code statement' => [[$region($html), "system('id');"], dashboard_file::UNREAD_STATEMENT, [$region($html)]],
            'call as a value' => [["\$dashboard['__default']['content'] = array_merge([], []);"],
                dashboard_file::UNREAD_STATEMENT, [$region('')]],
            'another variable' => [["\$defaults['__default']['content'] = [];"], dashboard_file::UNREAD_STATEMENT,
                [$region('')]],
            'whole page with blocks' => [["\$dashboard['__default'] = ['content' => []];"], dashboard_file::UNREAD_STATEMENT,
                ["\$dashboard['__default'] = [];"]],
            'bad block name' => [[$region("['block' => 'html block']")], dashboard_file::UNREAD_BLOCK, [$region($html)]],
            'block of another case' => [[$region("['block' => 'HTML']")], dashboard_file::UNREAD_BLOCK, [$region($html)]],
            'list entry' => [[$region("['html']")], dashboard_file::UNREAD_ENTRY, [$region($html)]],
            'visible not a boolean' => [[$region("['block' => 'html', 'visible' => 0]")], dashboard_file::UNREAD_ENTRY,
                [$region("['block' => 'html', 'visible' => false]")]],
            'arrays too deep' => [[$region("['block' => 'html', 'config' => ['a' => [[[1]]]]]")],
                dashboard_file::UNREAD_CONFIG, [$region("['block' => 'html', 'config' => ['a' => [[1]]]]")]],
            'numeric settings key' => [[$region("['block' => 'html', 'config' => [1 => 'a']]")],
                dashboard_file::UNREAD_CONFIG, [$region("['block' => 'html', 'config' => ['a1' => 'a']]")]],
            'setting not in UTF-8' => [[$region("['block' => 'html', 'config' => ['text' => 'a" . chr(255) . "']]")],
                dashboard_file::UNREAD_CONFIG, [$region("['block' => 'html', 'config' => ['text' => 'a']]")]],
            'settings key with a dash' => [[$region("['block' => 'html', 'config' => ['a-b' => 'a']]")],
                dashboard_file::UNREAD_CONFIG, [$region("['block' => 'html', 'config' => ['a_b' => 'a']]")]],
            'interpolated string' => [[$region("['block' => \"h{\$x}\"]")], dashboard_file::UNREAD_STATEMENT,
                [$region("['block' => \"html\"]")]],
            'concatenation' => [[$region("['block' => 'ht' . 'ml']")], dashboard_file::UNREAD_STATEMENT, [$region($html)]],
            'other constant' => [[$region("['block' => 'html', 'config' => ['format' => PHP_EOL]]")],
                dashboard_file::UNREAD_STATEMENT, [$region("['block' => 'html', 'config' => ['format' => FORMAT_PLAIN]]")]],
            'keys and no keys mixed' => [[$region("['block' => 'html', 'visible']")], dashboard_file::UNREAD_STATEMENT,
                [$region($html)]],
            'array() syntax' => [[$region("array('block' => 'html')")], dashboard_file::UNREAD_STATEMENT, [$region($html)]],
            'closing tag and text' => [[$region($html), "?>\n<b>text</b>"], dashboard_file::UNREAD_STATEMENT,
                [$region($html)]],
            'compound assignment' => [["\$dashboard['__default']['content'] += [];"], dashboard_file::UNREAD_STATEMENT,
                [$region('')]],
        ];
    }

    /**
     * The reader names the line of the statement it stopped at, and the line of a text naming an uploaded file.
     */
    public function test_names_the_line_it_stopped_at(): void {
        $text = "<?php\n" . self::GUARD . "\n\$dashboard['__courses'] = [];\n\n"
            . "\$dashboard['__default']['content'] = [\n    ['block' => 'html', 'colour' => 'red'],\n];\n";

        $read = (new dashboard_file())->parse($text);

        $this->assertSame(['line' => 5, 'reason' => dashboard_file::UNREAD_ENTRY], $read['error']);

        $text = "<?php\n" . self::GUARD . "\n\$dashboard['__default']['content'] = [\n    ['block' => 'html', 'config' => [\n"
            . "        'text' => '<img src=\"@@PLUGINFILE@@/a.png\">',\n    ]],\n];\n";

        $read = (new dashboard_file())->parse($text);

        $this->assertSame(['line' => 5, 'reason' => dashboard_file::UNREAD_PLUGINFILE], $read['error']);
    }

    /**
     * What the renderer writes reads back as the same pages, texts that could end a string, a comment or the PHP code
     * included; a page with no blocks is written empty.
     */
    public function test_rendered_text_reads_back_the_same(): void {
        $backslash = chr(92);
        $texts = ["it's", $backslash, $backslash . $backslash, $backslash . "'", "?>", "<?php echo 1; ?>", "*/ /* //",
            "two\nlines\r\n", '$x {$y} ${z}', 'end' . $backslash, "tab\there", "\"double\""];
        $config = [
            'title' => implode(' ', $texts),
            'text' => implode("\n", $texts),
            'format' => FORMAT_HTML,
            'count' => 3,
            'negative' => -4,
            'ratio' => 1.5,
            'flag' => true,
            'none' => null,
            'list' => [1, 'two', [3, $backslash]],
            'map' => ['a' => "'", 'c' => ['d' => $backslash . "'"]],
        ];
        $pages = [
            '__default' => [
                'content' => [
                    ['block' => 'html', 'visible' => true, 'config' => $config],
                    ['block' => 'myoverview', 'visible' => true, 'config' => []],
                ],
                'side-post' => [['block' => 'timeline', 'visible' => false, 'config' => []]],
            ],
            '__courses' => [],
        ];
        foreach ($texts as $text) {
            $pages['__default']['content'][] = ['block' => 'html', 'visible' => true, 'config' => ['text' => $text]];
        }

        $file = new dashboard_file();
        $text = $file->render('prod', $pages);
        $read = $file->parse($text);

        $this->assertNull($read['error']);
        $this->assertSame($pages, $read['pages']);
        $this->assertStringContainsString("'format' => FORMAT_HTML,", $text);
        $this->assertStringContainsString("\$dashboard['__courses'] = [];", $text);
        $this->assertStringContainsString(self::GUARD, $text);
    }

    /**
     * The renderer refuses pages the reader would refuse, so a generated file is never one the reader refuses; the same
     * pages in the grammar are written.
     *
     * @param mixed $bad A value of the html block's 'text' setting the file cannot carry.
     * @param mixed $good The control.
     */
    #[DataProvider('unwritable_provider')]
    public function test_renders_only_what_the_reader_reads(mixed $bad, mixed $good): void {
        $pages = fn(mixed $value): array => ['__default' => ['content' => [
            ['block' => 'html', 'config' => ['text' => $value]],
        ]]];
        $file = new dashboard_file();

        try {
            $file->render('prod', $pages($bad));
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('dashboardexport_unwritable', $e->errorcode);
        }

        $this->assertNull($file->parse($file->render('prod', $pages($good)))['error']);
    }

    /**
     * Values of a setting the file cannot carry, each with a control.
     *
     * @return array
     */
    public static function unwritable_provider(): array {
        return [
            'uploaded file' => ['<img src="@@PLUGINFILE@@/a.png">', '<img src="a.png">'],
            'object' => [new \stdClass(), []],
            'too deep' => [[[[1]]], [[1]]],
            'not finite' => [INF, 1.5],
            'too long a number' => [PHP_INT_MAX, 999999999999999999],
            'key with a dash' => [['a-b' => 1], ['a_b' => 1]],
        ];
    }

    /**
     * The renderer refuses a page, a region or an entry outside the grammar.
     */
    public function test_renders_only_known_pages_and_regions(): void {
        $file = new dashboard_file();
        $entry = ['block' => 'html'];
        $refused = [['__other' => []], ['__default' => ['Side post' => [$entry]]], ['__default' => ['content' => [['html']]]]];
        foreach ($refused as $pages) {
            try {
                $file->render('prod', $pages);
                $this->fail('Not refused');
            } catch (\moodle_exception $e) {
                $this->assertSame('dashboardexport_unwritable', $e->errorcode);
            }
        }
        $this->assertNull($file->parse($file->render('prod', ['__default' => ['side-post' => [$entry]]]))['error']);
    }

    /**
     * Only the plugin's policy directory is read: a missing file is no file, a file too large or a link out of the
     * directory is not read at all, and an environment name a policy cannot have is refused before any file is opened.
     */
    public function test_reads_only_the_policy_directory(): void {
        $directory = make_request_directory();
        $outside = make_request_directory();
        $file = new testable_dashboard_file();
        $file->directory = $directory;

        $this->assertFalse($file->read('prod')['exists']);

        file_put_contents($directory . '/prod.dashboard.php', self::text(["\$dashboard['__courses'] = [];"]));
        $this->assertSame(['__courses' => []], $file->read('prod')['pages']);

        file_put_contents($outside . '/stage.dashboard.php', self::text(["\$dashboard['__courses'] = [];"]));
        symlink($outside . '/stage.dashboard.php', $directory . '/stage.dashboard.php');
        $this->assertSame(['line' => 0, 'reason' => dashboard_file::UNREAD_FILE], $file->read('stage')['error']);

        file_put_contents($directory . '/dev.dashboard.php', self::text(["\$dashboard['__courses'] = [];"])
            . str_repeat('// Padding.' . "\n", (int)(policy_reader::MAX_FILE_SIZE / 12) + 1));
        $this->assertSame(['line' => 0, 'reason' => dashboard_file::UNREAD_FILE], $file->read('dev')['error']);

        $this->expectException(\moodle_exception::class);
        $file->read('../prod');
    }
}
