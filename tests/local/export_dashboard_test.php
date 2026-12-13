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
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\form\export_form;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testable_dashboard_file.php');
require_once(__DIR__ . '/../fixtures/dashboard_pages.php');

/**
 * The Dashboard source of the export page: its steps through {@see export_request::handle()} with $_POST and the session
 * key, the choices the engine judges, the download and its event, and what the blocks step and the preview show.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(export_request::class)]
#[CoversClass(export_page::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class export_dashboard_test extends advanced_testcase {
    use dashboard_pages;

    /** @var string The directory the test's policy files are in. */
    private string $directory;

    /**
     * An administrator, and a policy directory with no Dashboard file.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/my/lib.php');
        $this->setAdminUser();
        $this->directory = make_request_directory();
        $_POST = [];
        $_GET = [];
    }

    /**
     * Forgets the posted fields.
     */
    protected function tearDown(): void {
        $_POST = [];
        $_GET = [];
        parent::tearDown();
    }

    /**
     * The engine reading the test's directory.
     *
     * @return initial_dashboard
     */
    private function engine(): initial_dashboard {
        $file = new testable_dashboard_file();
        $file->directory = $this->directory;
        return new initial_dashboard($file);
    }

    /**
     * Posts a step of the Dashboard source.
     *
     * @param string $step The step.
     * @param array $fields More fields: the choices.
     * @param ?string $sesskey The session key, the user's own by default.
     * @return array The state, {@see export_request::handle()}.
     */
    private function post(string $step, array $fields = [], ?string $sesskey = null): array {
        $_POST = $fields + ['sesskey' => $sesskey ?? sesskey(), 'source' => export_form::SOURCE_DASHBOARD,
            'environment' => 'prod', 'step' => $step];
        return export_request::handle($step, $this->engine());
    }

    /**
     * The choices the engine starts from, as posted fields.
     *
     * @return array
     */
    private function default_fields(): array {
        $fields = [];
        foreach ($this->engine()->export('prod')['choices'] as $field => $choices) {
            foreach ($choices as $key => $in) {
                $fields[$field][$key] = $in ? '1' : '0';
            }
        }
        return $fields;
    }

    /**
     * Every later step needs the session key: without it nothing is read or rendered and the source form is shown
     * again; the control, with it, previews the file.
     */
    public function test_steps_need_the_session_key(): void {
        $state = $this->post(export_request::STEP_PREVIEW, $this->default_fields(), 'wrong');
        $this->assertNull($state['request']);
        $this->assertNull($state['dashboard']);
        $this->assertNull($state['result']);
        $this->assertNotNull($state['error']);

        $state = $this->post(export_request::STEP_PREVIEW, $this->default_fields());
        $this->assertNull($state['error']);
        $this->assertSame(['environment' => 'prod'], $state['result']);
        $this->assertStringContainsString("['block' => 'myoverview']", $state['dashboard']['text']);
        $this->assertNull($state['file']);
    }

    /**
     * The engine judges the posted choices: a block of a user's own Dashboard, a block that cannot be exported, a page
     * that is not one of the two, a value that is no yes or no and a nested array each show the engine's message and no
     * file, the blocks step from the engine's own choices; other fields are ignored; the control renders.
     */
    public function test_posted_choices_are_judged_by_the_engine(): void {
        global $DB;
        $userid = $this->user_with_own_dashboard();
        $userblock = (int)$DB->get_field_select(
            'block_instances',
            'MIN(id)',
            'parentcontextid = :ctx',
            ['ctx' => \context_user::instance($userid)->id]
        );
        $rss = self::add_block('__default', 'rss_client', 'side-post', 3, ['rssid' => [3]]);
        $fields = $this->default_fields();
        $badchoice = get_string('dashboardexport_badchoice', 'tool_configascode');

        $refused = [
            'block of a user\'s page' => ['blocks' => [$userblock => '1']],
            'block that cannot be exported' => ['blocks' => [$rss => '1']],
            'unknown page' => ['pages' => ['__other' => '1']],
            'not a yes or no' => ['pages' => ['__default' => 'yes']],
            'nested array' => ['blocks' => [self::block_id('__default', 'timeline') => ['1']]],
        ];
        foreach ($refused as $case => $bad) {
            $state = $this->post(export_request::STEP_PREVIEW, array_replace_recursive($fields, $bad));
            $this->assertSame($badchoice, $state['error'], $case);
            $this->assertNull($state['result'], $case);
            $this->assertNull($state['dashboard']['text'], $case);
            $this->assertSame($this->engine()->export('prod')['choices']['pages'], $state['dashboard']['choices']['pages'], $case);
        }

        $fields['blocks'][self::block_id('__default', 'timeline')] = '0';
        $state = $this->post(export_request::STEP_PREVIEW, $fields + ['config' => ['x' => '1'], 'file' => 'forced']);
        $this->assertNull($state['error']);
        $this->assertStringNotContainsString("'timeline'", $state['dashboard']['text']);
        $this->assertStringNotContainsString("'rss_client'", $state['dashboard']['text']);
        $this->assertFalse($state['dashboard']['choices']['blocks'][self::block_id('__default', 'timeline')]);
    }

    /**
     * The download sends the file the choices render, named after the environment, and the event says it was the
     * Dashboard file; an unknown step is refused.
     */
    public function test_download_and_its_event(): void {
        $state = $this->post('everything', $this->default_fields());
        $this->assertSame(get_string('export_invalidchoice', 'tool_configascode'), $state['error']);
        $this->assertNull($state['result']);

        $state = $this->post(export_request::STEP_DOWNLOAD, $this->default_fields());
        $this->assertSame(export_request::FILE_DASHBOARD, $state['file']);
        $this->assertSame('prod.dashboard.php', $state['dashboard']['export']['file']['file']);
        // The header's time is the second each text was rendered in, which two renders may not share.
        $untimed = fn(string $text): string => preg_replace('/^ \* Generated at: .*$/m', '', $text);
        $this->assertSame(
            $untimed($this->engine()->render('prod', $this->engine()->export('prod')['choices'])),
            $untimed($state['dashboard']['text'])
        );

        $sink = $this->redirectEvents();
        \tool_configascode\event\policy_exported::create([
            'context' => \context_system::instance(),
            'other' => $state['request']->event_other('prod', $state['file']),
        ])->trigger();
        $event = $sink->get_events()[0];
        $this->assertSame(['source' => 'dashboard', 'presetid' => null, 'environment' => 'prod', 'download' => true,
            'file' => 'dashboard'], $event->other);
        $this->assertStringContainsString('downloaded the Dashboard file', $event->get_description());
    }

    /**
     * The source form starts the blocks step from the engine's choices, the environment checked first; a back step
     * restores the posted choices.
     */
    public function test_the_source_form_and_the_way_back(): void {
        $state = export_request::start(
            (object)['source' => export_form::SOURCE_DASHBOARD, 'environment' => '../x'],
            $this->engine()
        );
        $this->assertSame(get_string('export_invalidenvironment', 'tool_configascode'), $state['error']);
        $this->assertNull($state['dashboard']);

        $state = export_request::start(
            (object)['source' => export_form::SOURCE_DASHBOARD, 'environment' => 'prod'],
            $this->engine()
        );
        $this->assertNull($state['error']);
        $this->assertNull($state['result']);
        $this->assertTrue($state['dashboard']['choices']['pages']['__default']);

        $fields = $this->default_fields();
        $fields['pages']['__courses'] = '0';
        $state = $this->post(export_request::STEP_TABLE, $fields);
        $this->assertNull($state['result']);
        $this->assertFalse($state['dashboard']['choices']['pages']['__courses']);
    }

    /**
     * The blocks step warns before the export exactly when a block cannot be exported or a Text block is in the export:
     * not for core's own pages, for a news feed block, for a Text block, and not once that Text block is left out.
     */
    public function test_the_warning_before_the_export(): void {
        global $DB;
        $request = new export_request(export_form::SOURCE_DASHBOARD, 0, 0, 'prod');
        $context = function (array $leftout = []) use ($request): array {
            $export = $this->engine()->export('prod');
            $choices = $export['choices'];
            foreach ($leftout as $id) {
                $choices['blocks'][$id] = false;
            }
            return export_page::dashboard_context($request, $export, $choices);
        };

        $this->assertFalse($context()['haswarning']);

        $rss = self::add_block('__default', 'rss_client', 'side-post', 3, ['rssid' => [3], 'title' => 'News']);
        $warned = $context();
        $this->assertTrue($warned['haswarning']);
        $this->assertSame(['News'], array_column($warned['cannot'], 'title'));
        $this->assertFalse($warned['hastext']);
        blocks_delete_instance($DB->get_record('block_instances', ['id' => $rss]));
        $this->assertFalse($context()['haswarning']);

        $html = self::add_block('__courses', 'html', 'content', 3, ['title' => 'Welcome',
            'text' => '<p><img src="@@PLUGINFILE@@/banner.png"></p>', 'format' => FORMAT_HTML]);
        $warned = $context();
        $this->assertTrue($warned['haswarning']);
        $this->assertTrue($warned['hastext']);
        $this->assertSame([], $warned['cannot']);
        $this->assertSame(get_string('export_dashboard_warning', 'tool_configascode', 1), $warned['warningheading']);
        $this->assertFalse($context([$html])['haswarning']);
    }

    /**
     * A block title is printed as text on the blocks step and in the preview: a script and an ampersand reach the page
     * escaped, in the block, the warning and the left-out list.
     */
    public function test_block_titles_are_escaped(): void {
        global $OUTPUT;
        $title = '<script>alert(1)</script>&';
        self::add_block('__default', 'html', 'content', 3, ['title' => $title, 'text' => 'x']);
        self::add_block('__default', 'rss_client', 'side-post', 3, ['rssid' => [3], 'title' => $title]);
        $request = new export_request(export_form::SOURCE_DASHBOARD, 0, 0, 'prod');
        $export = $this->engine()->export('prod');

        $html = $OUTPUT->render_from_template(
            'tool_configascode/export_dashboard',
            export_page::dashboard_context($request, $export, $export['choices'])
        );
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;&amp;', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);

        $text = $this->engine()->render('prod', $export['choices']);
        $html = $OUTPUT->render_from_template(
            'tool_configascode/export_dashboard_file',
            export_page::dashboard_file_context($request, $export, $export['choices'], $text)
        );
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;&amp;', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
    }

    /**
     * The preview compares the new file with the deployed one, page by page, and lists what was left out and what does
     * not travel whole; the download and the way back post the choices again.
     */
    public function test_preview_context(): void {
        file_put_contents($this->directory . '/prod.dashboard.php', implode("\n", [
            '<?php',
            "defined('MOODLE_INTERNAL') || die();",
            "\$dashboard['__default']['content'] = [['block' => 'timeline'], ['block' => 'myoverview'], ['block' => 'html']];",
            "\$dashboard['__default']['side-post'] = [['block' => 'calendar_month']];",
            '',
        ]));
        $request = new export_request(export_form::SOURCE_DASHBOARD, 0, 0, 'prod');
        $export = $this->engine()->export('prod');
        $choices = $export['choices'];
        $choices['pages']['__courses'] = true;
        $choices['blocks'][self::block_id('__default', 'recentlyaccesseditems')] = false;

        $context = export_page::dashboard_file_context($request, $export, $choices, 'text');
        $this->assertSame(
            get_string('export_dashboard_compare_added', 'tool_configascode', 1),
            $context['comparison']['added']['text']
        );
        $this->assertSame(
            get_string('export_dashboard_compare_moved', 'tool_configascode', 2),
            $context['comparison']['moved']['text']
        );
        $this->assertSame(
            get_string('export_dashboard_compare_removed', 'tool_configascode', 1),
            $context['comparison']['removed']['text']
        );
        $this->assertCount(1, $context['leftout']);
        $this->assertSame('prod.dashboard.php', $context['filename']);
        $download = array_column($context['download'], 'value', 'name');
        $this->assertSame('download', $download['step']);
        $this->assertSame('0', $download['blocks[' . self::block_id('__default', 'recentlyaccesseditems') . ']']);
        $this->assertSame('1', $download['pages[__courses]']);
        $back = array_column($context['back'], 'value', 'name');
        $this->assertSame('table', $back['step']);
    }

    /**
     * A refused step shows the blocks again with the posted choices that are still valid (a strict 0 or 1 for a block or
     * page the export offers), the engine's choice for the rest, and the error; the control, the same post without the bad
     * field, previews.
     */
    public function test_a_refused_step_restores_the_valid_posted_choices(): void {
        $timeline = self::block_id('__default', 'timeline');
        $overview = self::block_id('__default', 'myoverview');
        $fields = $this->default_fields();
        $fields['blocks'][$timeline] = '0';
        $fields['blocks'][$overview] = 'yes';
        $fields['blocks'][999999] = '1';
        $fields['pages']['__courses'] = '0';

        $state = $this->post(export_request::STEP_PREVIEW, $fields);
        $this->assertSame(get_string('dashboardexport_badchoice', 'tool_configascode'), $state['error']);
        $this->assertNull($state['dashboard']['text']);
        $choices = $state['dashboard']['choices'];
        $this->assertFalse($choices['blocks'][$timeline]);
        $this->assertTrue($choices['blocks'][$overview]);
        $this->assertArrayNotHasKey(999999, $choices['blocks']);
        $this->assertFalse($choices['pages']['__courses']);
        $this->assertTrue($choices['pages']['__default']);

        $fields['blocks'][$overview] = '1';
        unset($fields['blocks'][999999]);
        $state = $this->post(export_request::STEP_PREVIEW, $fields);
        $this->assertNull($state['error']);
        $this->assertStringNotContainsString("'timeline'", $state['dashboard']['text']);
    }
}
