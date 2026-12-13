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
use tool_configascode\presetshelper;
use tool_configascode\testable_policy_sync;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testable_policy_sync.php');
require_once(__DIR__ . '/../fixtures/testable_policy_reader.php');
require_once(__DIR__ . '/../fixtures/testable_dashboard_file.php');
require_once(__DIR__ . '/../fixtures/dashboard_pages.php');

/**
 * The Dashboard section of the apply page: its own POST, the confirmation step before every user's Dashboard is reset,
 * the refusals of each posted step, and what the section shows.
 *
 * Every posted step goes through {@see initial_apply_page::handle_dashboard()} with $_POST and the session key, as
 * applyinitial.php calls it; the engine reads the test's policy directory.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(initial_apply_page::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class initial_apply_page_dashboard_test extends advanced_testcase {
    use dashboard_pages;

    /** The default Dashboard core seeds, by region. */
    private const CORE_DEFAULT = [
        'content' => ['myoverview', 'timeline'],
        'side-post' => ['calendar_month', 'recentlyaccesseditems'],
    ];

    /** The default Dashboard of the test's file, by region. */
    private const FILE_DEFAULT = [
        'content' => ['html', 'myoverview'],
        'side-post' => ['calendar_upcoming'],
    ];

    /** @var string The directory the test's policy files are in. */
    private string $directory;

    /**
     * An administrator on a node whose environment 'prod' the database accepted, a Dashboard file and an initial file.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/my/lib.php');
        $this->setAdminUser();
        $this->directory = make_request_directory();
        declared_policy::reset();
        testable_policy_sync::reset();
        declared_policy::record([], [], 'prod', false, true);
        set_config('configenv', 'prod', 'tool_configascode');
        $this->file("['block' => 'html', 'config' => ['title' => 'Welcome', 'text' => '<p>Hi [Image to upload: a.png]</p>']]");
        file_put_contents($this->directory . '/prod.initial.php', "<?php\n\$defaults['moodle']['forcelogin'] = 1;\n");
        set_config('forcelogin', '0');
        $_POST = [];
        $_GET = [];
    }

    /**
     * Forgets the policy record and the posted fields.
     */
    protected function tearDown(): void {
        $_POST = [];
        $_GET = [];
        declared_policy::reset();
        testable_policy_sync::reset();
        parent::tearDown();
    }

    /**
     * Writes prod.dashboard.php with a default Dashboard whose content region starts with the given block.
     *
     * @param string $first The first entry of the content region, PHP.
     */
    private function file(string $first): void {
        file_put_contents($this->directory . '/prod.dashboard.php', implode("\n", [
            '<?php',
            "defined('MOODLE_INTERNAL') || die();",
            "\$dashboard['__default']['content'] = [",
            "    {$first},",
            "    ['block' => 'myoverview'],",
            '];',
            "\$dashboard['__default']['side-post'] = [['block' => 'calendar_upcoming']];",
            '',
        ]));
    }

    /**
     * The engine reading the test's file.
     *
     * @return initial_dashboard
     */
    private function engine(): initial_dashboard {
        $file = new testable_dashboard_file();
        $file->directory = $this->directory;
        return new initial_dashboard($file, testable_policy_sync::class);
    }

    /**
     * The settings' apply reading the test's files.
     *
     * @return initial_apply
     */
    private function applier(): initial_apply {
        $reader = new testable_policy_reader(new presetshelper(''));
        $reader->directory = $this->directory;
        return new initial_apply($reader, testable_policy_sync::class);
    }

    /**
     * The hash of the plan the section previews.
     *
     * @param string $mode The mode.
     * @param bool $resetusers Whether the plan resets users' Dashboards.
     * @return string
     */
    private function hash(string $mode, bool $resetusers = false): string {
        return $this->engine()->plan($mode, $resetusers)['hash'];
    }

    /**
     * The stored value of forcelogin.
     *
     * @return string
     */
    private function forcelogin(): string {
        global $DB;
        return $DB->get_field('config', 'value', ['name' => 'forcelogin']);
    }

    /**
     * Only a POST of the Dashboard action with the session key writes: the same fields in a link, a wrong session key,
     * the settings' own post and another action reach no page; the control writes.
     */
    public function test_only_a_posted_dashboard_action_with_the_session_key_writes(): void {
        $fields = ['action' => 'dashboard', 'mode' => initial_dashboard::MODE_RESET,
            'hash' => $this->hash(initial_dashboard::MODE_RESET)];

        $_GET = $fields + ['sesskey' => sesskey()];
        $state = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET);
        $this->assertNull($state['result']);
        $this->assertNull($state['error']);
        $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));
        $_GET = [];

        $_POST = $fields + ['sesskey' => 'wrong'];
        $state = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET);
        $this->assertSame(get_string('invalidsesskey', 'error'), $state['error']);
        $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));

        foreach ([['apply' => '1'], ['action' => 'settings']] as $other) {
            $_POST = $other + array_diff_key($fields, ['action' => true]) + ['sesskey' => sesskey()];
            $state = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET);
            $this->assertNull($state['result']);
            $this->assertNull($state['error']);
            $this->assertNull($state['confirm']);
            $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));
        }

        $_POST = $fields + ['sesskey' => sesskey()];
        $state = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET);
        $this->assertNull($state['error']);
        $this->assertSame(['__default' => initial_dashboard::ACTION_REPLACE], $state['result']['written']);
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
        $this->assertSame(initial_dashboard::ACTION_SAME, $state['plan']['pages']['__default']['action']);
    }

    /**
     * A mode outside the vocabulary, and a reset of users' Dashboards outside reset mode, confirmed or not, write
     * nothing and say why; the control, reset mode, writes.
     */
    public function test_refuses_an_unknown_mode_and_users_reset_outside_reset_mode(): void {
        $userid = $this->user_with_own_dashboard();
        $hash = $this->hash(initial_dashboard::MODE_MISSING);
        $refused = [
            'unknown mode' => [['mode' => 'everything'], 'applyrefused_mode'],
            'users in missing mode' => [
                ['mode' => initial_dashboard::MODE_MISSING, 'resetusers' => '1'],
                'applyrefused_resetusers',
            ],
            'users in missing mode, confirmed' => [
                ['mode' => initial_dashboard::MODE_MISSING, 'resetusers' => '1', 'confirm' => '1'],
                'applyrefused_resetusers',
            ],
        ];
        foreach ($refused as $case => [$fields, $code]) {
            $_POST = $fields + ['action' => 'dashboard', 'hash' => $hash, 'sesskey' => sesskey()];
            $state = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_MISSING);
            $this->assertSame(get_string($code, 'tool_configascode'), $state['error'], $case);
            $this->assertNull($state['result'], $case);
            $this->assertNull($state['confirm'], $case);
            $this->assertSame(self::CORE_DEFAULT, self::layout('__default'), $case);
            $this->assertTrue(self::has_own_dashboard($userid), $case);
        }

        $_POST = ['action' => 'dashboard', 'mode' => initial_dashboard::MODE_MISSING, 'hash' => $hash,
            'sesskey' => sesskey()];
        $state = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_MISSING);
        $this->assertNull($state['error']);
        $this->assertSame(['__default' => initial_dashboard::ACTION_CREATE], $state['result']['written']);
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
        $this->assertTrue(self::has_own_dashboard($userid));
    }

    /**
     * Resetting every user's Dashboard asks on its own step: the first post writes nothing and answers with the
     * confirmation; a confirmation carrying the preview's hash instead of the confirmation's is refused; the
     * confirmation as the page sends it writes the page and resets the user's Dashboard.
     */
    public function test_resetting_users_dashboards_asks_a_confirmation_first(): void {
        $userid = $this->user_with_own_dashboard();
        $preview = $this->hash(initial_dashboard::MODE_RESET);
        $fields = ['action' => 'dashboard', 'mode' => initial_dashboard::MODE_RESET, 'resetusers' => '1',
            'sesskey' => sesskey()];

        $_POST = $fields + ['hash' => $preview];
        $state = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET);
        $this->assertNull($state['error']);
        $this->assertNull($state['result']);
        $this->assertSame(1, $state['confirm']['usercopies']);
        $this->assertSame($this->hash(initial_dashboard::MODE_RESET, true), $state['confirm']['hash']);
        $this->assertNotSame($preview, $state['confirm']['hash']);
        $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));
        $this->assertTrue(self::has_own_dashboard($userid));

        $url = new \moodle_url('/admin/tool/configascode/applyinitial.php');
        $confirm = initial_apply_page::confirm_context($state['confirm'], $url);
        $posted = array_column($confirm['hidden'], 'value', 'name');
        $this->assertSame(['sesskey', 'action', 'mode', 'resetusers', 'hash', 'confirm'], array_keys($posted));
        $this->assertSame(get_string('dashboard_confirm_title', 'tool_configascode', 1), $confirm['title']);

        $_POST = ['hash' => $preview, 'confirm' => '1'] + $fields;
        $state = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET);
        $this->assertSame(get_string('applyrefused_changed', 'tool_configascode'), $state['error']);
        $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));
        $this->assertTrue(self::has_own_dashboard($userid));

        $_POST = $posted;
        $state = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET);
        $this->assertNull($state['error']);
        $this->assertSame(1, $state['result']['usersreset']);
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
        $this->assertFalse(self::has_own_dashboard($userid));
    }

    /**
     * The confirmation step is refused when the page or the number of users' Dashboards changed since the preview, and
     * a confirmed run when they changed since the confirmation; the control, a fresh preview, confirms.
     */
    public function test_a_changed_plan_is_refused_at_each_step(): void {
        $userid = $this->user_with_own_dashboard();
        $fields = ['action' => 'dashboard', 'mode' => initial_dashboard::MODE_RESET, 'resetusers' => '1',
            'sesskey' => sesskey()];

        $preview = $this->hash(initial_dashboard::MODE_RESET);
        $this->user_with_own_dashboard();
        $_POST = $fields + ['hash' => $preview];
        $state = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET);
        $this->assertSame(get_string('applyrefused_changed', 'tool_configascode'), $state['error']);
        $this->assertNull($state['confirm']);

        $_POST = $fields + ['hash' => $this->hash(initial_dashboard::MODE_RESET)];
        $state = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET);
        $this->assertSame(2, $state['confirm']['usercopies']);

        self::add_block('__default', 'calendar_upcoming', 'content', 9);
        $_POST = ['hash' => $state['confirm']['hash'], 'confirm' => '1'] + $fields;
        $state = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET);
        $this->assertSame(get_string('applyrefused_changed', 'tool_configascode'), $state['error']);
        $this->assertTrue(self::has_own_dashboard($userid));
        $this->assertSame(['myoverview', 'timeline', 'calendar_upcoming'], self::layout('__default')['content']);
    }

    /**
     * The settings' post never writes a page, and the Dashboard's post never writes a setting; each control writes its
     * own.
     */
    public function test_the_two_sections_post_apart(): void {
        $_POST = ['apply' => '1', 'mode' => initial_apply::MODE_RESET, 'sesskey' => sesskey(),
            'hash' => $this->applier()->plan(initial_apply::MODE_RESET)['hash']];
        $dashboard = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET);
        $settings = initial_apply_page::handle($this->applier());
        $this->assertNull($dashboard['result']);
        $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));
        $this->assertSame('1', $this->forcelogin());
        $this->assertNotNull($settings['result']);

        set_config('forcelogin', '0');
        $_POST = ['action' => 'dashboard', 'mode' => initial_dashboard::MODE_RESET, 'sesskey' => sesskey(),
            'hash' => $this->hash(initial_dashboard::MODE_RESET)];
        $settings = initial_apply_page::handle($this->applier());
        $dashboard = initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET);
        $this->assertNull($settings['result']);
        $this->assertSame('0', $this->forcelogin());
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
    }

    /**
     * Without the right to configure the site nothing is planned or written, posted or not.
     */
    public function test_needs_the_right_to_configure_the_site(): void {
        $hash = $this->hash(initial_dashboard::MODE_RESET);
        $this->setUser($this->getDataGenerator()->create_user());
        $_POST = ['action' => 'dashboard', 'mode' => initial_dashboard::MODE_RESET, 'hash' => $hash, 'sesskey' => sesskey()];

        try {
            initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET);
            $this->fail('Not refused');
        } catch (\required_capability_exception $e) {
            $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));
        }
    }

    /**
     * Missing mode lists the pages as a table; reset mode draws each page now and after, offers the reset of users'
     * Dashboards with their number, and says which Text blocks hold markers.
     */
    public function test_section_context_per_mode(): void {
        $this->user_with_own_dashboard();
        self::add_block('__default', 'calendar_upcoming', 'content', 9);
        $url = new \moodle_url('/admin/tool/configascode/applyinitial.php');

        $missing = initial_apply_page::dashboard_context(
            initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_MISSING),
            $url
        );
        $this->assertTrue($missing['missing']);
        $this->assertFalse($missing['reset']);
        $this->assertFalse($missing['canresetusers']);
        $this->assertSame(get_string('dashboard_badge_keep', 'tool_configascode'), $missing['rows'][0]['badge']['text']);
        $this->assertSame(get_string('dashboard_note_keep', 'tool_configascode'), $missing['rows'][0]['notes'][0]['text']);
        $this->assertTrue($missing['nothing']);
        $this->assertFalse($missing['canapply']);

        $reset = initial_apply_page::dashboard_context(
            initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET),
            $url
        );
        $this->assertTrue($reset['reset']);
        $this->assertTrue($reset['canresetusers']);
        $this->assertSame(get_string('dashboard_resetusers_desc', 'tool_configascode', 1), $reset['usercopiestext']);
        $this->assertSame(get_string('dashboard_run_reset', 'tool_configascode', 1), $reset['applylabel']);
        $card = $reset['cards'][0];
        $now = array_merge(...array_column($card['now'], 'chips'));
        $removed = array_column(array_filter($now, fn(array $chip): bool => $chip['classes'] !== ''), 'title');
        sort($removed);
        $this->assertSame(['Calendar', 'Recently accessed items', 'Timeline'], $removed);
        $this->assertCount(1, $reset['markers']);
        $this->assertStringContainsString('[Image to upload: a.png]', $reset['markers'][0]['text']);
    }

    /**
     * A block title is printed as text: a script and an ampersand in it reach the page escaped, in the table, the
     * cards and the result.
     */
    public function test_block_titles_are_escaped(): void {
        global $OUTPUT;
        $this->file("['block' => 'html', 'config' => ['title' => '<script>alert(1)</script>&', 'text' => 'x']]");
        $url = new \moodle_url('/admin/tool/configascode/applyinitial.php');

        $context = initial_apply_page::context(initial_apply_page::handle($this->applier()), $url);
        $context['dashboard'] = initial_apply_page::dashboard_context(
            initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET),
            $url
        );
        $html = $OUTPUT->render_from_template('tool_configascode/applyinitial', $context);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;&amp;', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringContainsString(get_string('dashboard_heading', 'tool_configascode'), $html);
    }

    /**
     * A Text block whose text holds markup gets a review note on the preview, its excerpt printed as text; the control, a
     * Text block of plain words, gets none.
     */
    public function test_markup_in_a_text_block_is_noted_for_review_and_escaped(): void {
        global $OUTPUT;
        $url = new \moodle_url('/admin/tool/configascode/applyinitial.php');
        $section = function () use ($url): array {
            return initial_apply_page::dashboard_context(
                initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET),
                $url
            );
        };

        $this->file("['block' => 'html', 'config' => ['title' => 'Plain', 'text' => 'Plain words only.']]");
        $this->assertSame([], $section()['reviews']);

        $this->file("['block' => 'html', 'config' => ['title' => 'Script', 'text' => '<script>alert(1)</script>']]");
        $context = $section();
        $this->assertCount(1, $context['reviews']);
        $html = $OUTPUT->render_from_template('tool_configascode/applyinitial_dashboard', $context);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
    }

    /**
     * A node that may not apply says why in the section, as the settings part does, and offers no button; the control,
     * an accepted node, offers it.
     */
    public function test_a_refused_environment_shows_its_reason(): void {
        $url = new \moodle_url('/admin/tool/configascode/applyinitial.php');
        testable_policy_sync::$bootstrap = false;
        $context = initial_apply_page::dashboard_context(
            initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET),
            $url
        );
        $this->assertNotFalse($context['refusal']);
        $this->assertFalse($context['canapply']);

        testable_policy_sync::$bootstrap = true;
        $context = initial_apply_page::dashboard_context(
            initial_apply_page::handle_dashboard($this->engine(), initial_dashboard::MODE_RESET),
            $url
        );
        $this->assertFalse($context['refusal']);
        $this->assertTrue($context['canapply']);
    }
}
