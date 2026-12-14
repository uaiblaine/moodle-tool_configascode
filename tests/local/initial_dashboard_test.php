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
use tool_configascode\late_refusing_policy_sync;
use tool_configascode\lock_counting_policy_sync;
use tool_configascode\refusing_lock_factory;
use tool_configascode\testable_policy_sync;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testable_policy_sync.php');
require_once(__DIR__ . '/../fixtures/late_refusing_policy_sync.php');
require_once(__DIR__ . '/../fixtures/lock_counting_policy_sync.php');
require_once(__DIR__ . '/../fixtures/refusing_lock_factory.php');
require_once(__DIR__ . '/../fixtures/testable_dashboard_file.php');

/**
 * Applying the initial Dashboard file to the default Dashboard and My courses page, and exporting them.
 *
 * Every run goes through the engine's public methods with core's block functions and the test site's own default
 * pages, which core seeded at install; the seams are the synchronisation class (the environment and the lock) and the
 * policy directory.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(initial_dashboard::class)]
#[CoversClass(dashboard_text::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class initial_dashboard_test extends advanced_testcase {
    /** The default Dashboard core seeds, by region. */
    private const CORE_DEFAULT = [
        'content' => ['myoverview', 'timeline'],
        'side-post' => ['calendar_month', 'recentlyaccesseditems'],
    ];

    /** The default Dashboard of the test's file, by region. */
    private const FILE_DEFAULT = [
        'content' => ['html', 'myoverview'],
        'side-post' => ['calendar_upcoming', 'recentlyaccesseditems (hidden)'],
    ];

    /** The test's file's default Dashboard. */
    private const DEFAULT_PAGE = [
        "\$dashboard['__default']['content'] = [",
        "    ['block' => 'html', 'config' => ['title' => 'Welcome', 'text' => '<p>Start here.</p>', 'format' => FORMAT_HTML]],",
        "    ['block' => 'myoverview'],",
        "];",
        "\$dashboard['__default']['side-post'] = [",
        "    ['block' => 'calendar_upcoming'],",
        "    ['block' => 'recentlyaccesseditems', 'visible' => false],",
        "];",
    ];

    /** @var string The directory the test's policy files are in. */
    private string $directory;

    /**
     * An administrator on a node whose environment 'prod' the database accepted.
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
        late_refusing_policy_sync::$asked = 0;
        declared_policy::record([], [], 'prod', false, true);
        set_config('configenv', 'prod', 'tool_configascode');
    }

    /**
     * Forgets the policy record the test made.
     */
    protected function tearDown(): void {
        declared_policy::reset();
        testable_policy_sync::reset();
        parent::tearDown();
    }

    /**
     * Writes prod.dashboard.php.
     *
     * @param string[] $statements PHP statements after the guard.
     */
    private function file(array $statements): void {
        file_put_contents(
            $this->directory . '/prod.dashboard.php',
            "<?php\ndefined('MOODLE_INTERNAL') || die();\n" . implode("\n", $statements) . "\n"
        );
    }

    /**
     * The engine reading the test's file.
     *
     * @param string $sync The policy synchronisation that decides the environment.
     * @return initial_dashboard
     */
    private function engine(string $sync = testable_policy_sync::class): initial_dashboard {
        $file = new testable_dashboard_file();
        $file->directory = $this->directory;
        return new initial_dashboard($file, $sync);
    }

    /**
     * The id of a default page.
     *
     * @param string $page '__default' or '__courses'.
     * @return int
     */
    private static function page_id(string $page): int {
        global $DB;
        return (int)$DB->get_field('my_pages', 'id', ['userid' => null, 'name' => $page,
            'private' => dashboard_file::PAGES[$page]], MUST_EXIST);
    }

    /**
     * A moodle_page of a default page, as the administration edits it.
     *
     * @param string $page '__default' or '__courses'.
     * @return \moodle_page
     */
    private static function moodle_page(string $page): \moodle_page {
        $moodlepage = new \moodle_page();
        $moodlepage->set_context(\context_system::instance());
        $moodlepage->set_pagetype('my-index');
        $moodlepage->set_subpage((string)self::page_id($page));
        return $moodlepage;
    }

    /**
     * A default page's blocks as a person sees them: by region, in order, a hidden one marked; the theme's left out.
     *
     * @param string $page '__default' or '__courses'.
     * @return array
     */
    private static function layout(string $page): array {
        global $DB;
        $pageid = (string)self::page_id($page);
        $system = \context_system::instance()->id;
        $sql = "SELECT bi.id, bi.blockname, COALESCE(bp.region, bi.defaultregion) AS region, COALESCE(bp.visible, 1) AS visible
                  FROM {block_instances} bi
             LEFT JOIN {block_positions} bp ON bp.blockinstanceid = bi.id AND bp.contextid = :ctx
                                           AND bp.pagetype = :pagetype AND bp.subpage = :subpage
                 WHERE bi.parentcontextid = :parentctx AND bi.pagetypepattern = :pattern AND bi.subpagepattern = :subpattern
                       AND bi.requiredbytheme = 0
              ORDER BY COALESCE(bp.region, bi.defaultregion), COALESCE(bp.weight, bi.defaultweight), bi.id";
        $layout = [];
        $params = ['ctx' => $system, 'pagetype' => 'my-index', 'subpage' => $pageid, 'parentctx' => $system,
            'pattern' => 'my-index', 'subpattern' => $pageid];
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $layout[$row->region][] = $row->blockname . ($row->visible ? '' : ' (hidden)');
        }
        return $layout;
    }

    /**
     * The id of the first block of a name on a default page.
     *
     * @param string $page '__default' or '__courses'.
     * @param string $name The block's name.
     * @return int
     */
    private static function block_id(string $page, string $name): int {
        global $DB;
        $ids = $DB->get_fieldset_select('block_instances', 'id', 'parentcontextid = :ctx AND pagetypepattern = :pattern
            AND subpagepattern = :sub AND blockname = :name', ['ctx' => \context_system::instance()->id,
            'pattern' => 'my-index', 'sub' => (string)self::page_id($page), 'name' => $name]);
        return (int)min($ids);
    }

    /**
     * Adds a block to a default page as the administration does, with settings stored as the base class stores them.
     *
     * @param string $page '__default' or '__courses'.
     * @param string $name The block's name.
     * @param string $region The region.
     * @param int $weight The weight.
     * @param ?array $config Settings.
     * @return int The block instance's id.
     */
    private static function add_block(string $page, string $name, string $region, int $weight, ?array $config = null): int {
        global $DB;
        $moodlepage = self::moodle_page($page);
        $moodlepage->blocks->add_regions([$region], false);
        $block = $moodlepage->blocks->add_block($name, $region, $weight, false, 'my-index', (string)self::page_id($page));
        if ($config !== null) {
            $DB->set_field(
                'block_instances',
                'configdata',
                base64_encode(serialize((object)$config)),
                ['id' => $block->instance->id]
            );
        }
        return (int)$block->instance->id;
    }

    /**
     * Hides a block on its default page, as the administration does.
     *
     * @param string $page '__default' or '__courses'.
     * @param int $id The block instance.
     */
    private static function hide(string $page, int $id): void {
        global $DB;
        blocks_set_visibility($DB->get_record('block_instances', ['id' => $id]), self::moodle_page($page), 0);
    }

    /**
     * Gives a user a Dashboard of their own, as their first edit of it does.
     *
     * @return int The user's id.
     */
    private function user_with_own_dashboard(): int {
        $user = $this->getDataGenerator()->create_user();
        my_copy_page((int)$user->id);
        return (int)$user->id;
    }

    /**
     * Whether a user has a Dashboard of their own.
     *
     * @param int $userid The user.
     * @return bool
     */
    private static function has_own_dashboard(int $userid): bool {
        global $DB;
        return $DB->record_exists('my_pages', ['userid' => $userid, 'private' => 1]);
    }

    /**
     * Without moodle/site:config nothing is planned, applied or exported, even for a manager who may edit the default
     * Dashboard through core; the administrator applies the same file.
     */
    public function test_needs_the_right_to_configure_the_site(): void {
        $this->file(self::DEFAULT_PAGE);
        $manager = $this->getDataGenerator()->create_user();
        global $DB;
        $managerrole = (int)$DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($managerrole, $manager->id, \context_system::instance());
        $this->setUser($manager);
        $this->assertTrue(has_capability('moodle/my:configsyspages', \context_system::instance()));
        $this->assertFalse(has_capability('moodle/site:config', \context_system::instance()));

        $doors = [
            'plan' => fn() => $this->engine()->plan(initial_dashboard::MODE_RESET),
            'apply' => fn() => $this->engine()->apply(initial_dashboard::MODE_RESET, false, null),
            'export' => fn() => $this->engine()->export('prod'),
            'render' => fn() => $this->engine()->render('prod', ['pages' => ['__default' => true]]),
        ];
        foreach ($doors as $door => $call) {
            try {
                $call();
                $this->fail($door . ' did not refuse');
            } catch (\required_capability_exception $e) {
                $this->assertSame(self::CORE_DEFAULT, self::layout('__default'), $door);
            }
        }

        $this->setAdminUser();
        $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
    }

    /**
     * A mode that is neither of the two is refused by the plan and the apply.
     */
    public function test_refuses_an_unknown_mode(): void {
        $this->file(self::DEFAULT_PAGE);

        foreach (['plan', 'apply'] as $method) {
            try {
                ($method === 'plan') ? $this->engine()->plan('everything')
                    : $this->engine()->apply('everything', false, null);
                $this->fail($method . ' did not refuse');
            } catch (\moodle_exception $e) {
                $this->assertSame('applyrefused_mode', $e->errorcode);
            }
        }
        $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));

        $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
    }

    /**
     * Every user's Dashboard is reset only in reset mode: asked in missing mode, the plan and the apply refuse and no
     * page or user copy changes; in reset mode the copies go.
     */
    public function test_resets_users_dashboards_only_in_reset_mode(): void {
        $this->file(self::DEFAULT_PAGE);
        $userid = $this->user_with_own_dashboard();

        foreach (['plan', 'apply'] as $method) {
            try {
                ($method === 'plan') ? $this->engine()->plan(initial_dashboard::MODE_MISSING, true)
                    : $this->engine()->apply(initial_dashboard::MODE_MISSING, true, null);
                $this->fail($method . ' did not refuse');
            } catch (\moodle_exception $e) {
                $this->assertSame('applyrefused_resetusers', $e->errorcode);
            }
        }
        $this->assertTrue(self::has_own_dashboard($userid));
        $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));

        $result = $this->engine()->apply(initial_dashboard::MODE_RESET, true, null);

        $this->assertFalse(self::has_own_dashboard($userid));
        $this->assertSame(1, $result['usersreset']);
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
    }

    /**
     * Users' Dashboards are reset only to a default Dashboard the file holds: a file with My courses only refuses the
     * reset of users, writing nothing; without the reset the same file is applied.
     */
    public function test_resets_users_dashboards_only_to_a_page_of_the_file(): void {
        $this->file(["\$dashboard['__courses'] = [];"]);
        $userid = $this->user_with_own_dashboard();

        $plan = $this->engine()->plan(initial_dashboard::MODE_RESET, true);
        $this->assertNotNull($plan['refusal']);
        try {
            $this->engine()->apply(initial_dashboard::MODE_RESET, true, null);
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused', $e->errorcode);
        }
        $this->assertTrue(self::has_own_dashboard($userid));
        $this->assertSame(['content' => ['myoverview']], self::layout('__courses'));

        $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);
        $this->assertSame([], self::layout('__courses'));
        $this->assertTrue(self::has_own_dashboard($userid));
    }

    /**
     * What the synchronisation refuses, the Dashboard apply refuses: no plan pages and no write.
     *
     * @param \Closure $break Makes this node's environment unacceptable.
     */
    #[DataProvider('environment_refusal_provider')]
    public function test_refuses_as_the_synchronisation_does(\Closure $break): void {
        $this->file(self::DEFAULT_PAGE);
        $break();

        $plan = $this->engine()->plan(initial_dashboard::MODE_RESET);
        $this->assertNotNull($plan['refusal']);
        $this->assertSame([], $plan['pages']);
        try {
            $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused', $e->errorcode);
        }
        $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));

        declared_policy::reset();
        testable_policy_sync::reset();
        declared_policy::record([], [], 'prod', false, true);
        set_config('configenv', 'prod', 'tool_configascode');
        $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
    }

    /**
     * The four environments the synchronisation refuses.
     *
     * @return array
     */
    public static function environment_refusal_provider(): array {
        return [
            'no bootstrap' => [function (): void {
                testable_policy_sync::$bootstrap = false;
            }],
            'fallback policy' => [function (): void {
                declared_policy::reset();
                declared_policy::record([], [], 'prod', true, true);
            }],
            'no accepted environment' => [function (): void {
                unset_config('configenv', 'tool_configascode');
            }],
            'another environment' => [function (): void {
                set_config('configenv', 'staging', 'tool_configascode');
            }],
        ];
    }

    /**
     * While the synchronisation, or another apply, holds the lock, nothing is written.
     */
    public function test_refuses_while_the_lock_is_held(): void {
        global $CFG;
        $this->file(self::DEFAULT_PAGE);
        $factory = $CFG->lock_factory ?? null;
        $CFG->lock_factory = '\\' . refusing_lock_factory::class;

        try {
            $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('syncrefused_locked', $e->errorcode);
        } finally {
            if ($factory === null) {
                unset($CFG->lock_factory);
            } else {
                $CFG->lock_factory = $factory;
            }
        }
        $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));

        $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
    }

    /**
     * A run the environment refuses ends before it asks for the synchronisation's lock, which every node shares; the
     * control is the same run once the environment is accepted, which asks for it once.
     */
    public function test_a_refused_run_never_asks_for_the_lock(): void {
        $this->file(self::DEFAULT_PAGE);
        unset_config('configenv', 'tool_configascode');
        lock_counting_policy_sync::$locks = 0;

        try {
            $this->engine(lock_counting_policy_sync::class)->apply(initial_dashboard::MODE_RESET, false, null);
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused', $e->errorcode);
        }
        $this->assertSame(0, lock_counting_policy_sync::$locks);

        set_config('configenv', 'prod', 'tool_configascode');
        $this->engine(lock_counting_policy_sync::class)->apply(initial_dashboard::MODE_RESET, false, null);
        $this->assertSame(1, lock_counting_policy_sync::$locks);
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
    }

    /**
     * The environment is asked again under the lock: one that stops being accepted while the run waits writes nothing.
     */
    public function test_asks_the_environment_again_under_the_lock(): void {
        $this->file(self::DEFAULT_PAGE);

        try {
            $this->engine(late_refusing_policy_sync::class)->apply(initial_dashboard::MODE_RESET, false, null);
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused', $e->errorcode);
        }
        $this->assertSame(2, late_refusing_policy_sync::$asked);
        $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));
    }

    /**
     * A file the reader cannot read whole writes no page, the readable one included, and the refusal names the file and
     * the line; the same file without the line is applied.
     *
     * @param string $statement The statement outside the grammar, on line 3 of the file.
     * @param int $line The line the refusal names: 3, or 4 where the statement is read and the next one repeats it.
     */
    #[DataProvider('unreadable_provider')]
    public function test_an_unreadable_file_writes_no_page(string $statement, int $line): void {
        $courses = "\$dashboard['__courses'] = [];";
        $this->file(array_merge([$statement, $courses], self::DEFAULT_PAGE));

        $plan = $this->engine()->plan(initial_dashboard::MODE_RESET);
        $this->assertStringContainsString('prod.dashboard.php, line ' . $line . ',', (string)$plan['refusal']);
        $this->assertSame([], $plan['pages']);
        try {
            $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused', $e->errorcode);
        }
        $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));
        $this->assertSame(['content' => ['myoverview']], self::layout('__courses'));

        $this->file(array_merge([$courses], self::DEFAULT_PAGE));
        $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);
        $this->assertSame([], self::layout('__courses'));
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
    }

    /**
     * Statements that make the file unreadable.
     *
     * @return array
     */
    public static function unreadable_provider(): array {
        return [
            'unknown key' => ["\$dashboard['__courses']['content'] = [['block' => 'myoverview', 'weight' => 2]];", 3],
            'uploaded file' => ["\$dashboard['__courses']['content'] = [['block' => 'html', 'config' => "
                . "['text' => '<img src=\"@@PLUGINFILE@@/a.png\">']]];", 3],
            'page twice' => ["\$dashboard['__courses'] = [];", 4],
            'bad region' => ["\$dashboard['__courses']['Side'] = [['block' => 'myoverview']];", 3],
            'code statement' => ["file_put_contents('/tmp/x', 'y');", 3],
        ];
    }

    /**
     * A plan that changed since the preview is refused, whether the file, a page or the number of users' own Dashboards
     * changed; the plan as it stands is accepted.
     */
    public function test_refuses_a_plan_that_changed_since_the_preview(): void {
        $this->file(self::DEFAULT_PAGE);
        $changes = [
            'the file' => fn() => $this->file(array_merge(self::DEFAULT_PAGE, ["\$dashboard['__courses'] = [];"])),
            'a page' => fn() => self::add_block('__default', 'calendar_upcoming', 'content', 9),
            'users\' Dashboards' => fn() => $this->user_with_own_dashboard(),
        ];
        foreach ($changes as $change => $make) {
            $hash = $this->engine()->plan(initial_dashboard::MODE_RESET, true)['hash'];
            $make();
            $after = [self::layout('__default'), self::layout('__courses')];
            try {
                $this->engine()->apply(initial_dashboard::MODE_RESET, true, $hash);
                $this->fail('Not refused: ' . $change);
            } catch (\moodle_exception $e) {
                $this->assertSame('applyrefused_changed', $e->errorcode, $change);
            }
            $this->assertSame($after, [self::layout('__default'), self::layout('__courses')], $change);
        }

        $hash = $this->engine()->plan(initial_dashboard::MODE_RESET, true)['hash'];
        $this->engine()->apply(initial_dashboard::MODE_RESET, true, $hash);
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
    }

    /**
     * Missing only writes over a page that still holds core's own blocks by name, region and order, even with one of
     * them hidden and another given settings (owner decision 4).
     */
    public function test_missing_writes_over_core_own_page_even_hidden_or_reconfigured(): void {
        global $DB;
        $this->file(self::DEFAULT_PAGE);
        self::hide('__default', self::block_id('__default', 'calendar_month'));
        $DB->set_field(
            'block_instances',
            'configdata',
            base64_encode(serialize((object)['title' => 'Mine'])),
            ['id' => self::block_id('__default', 'timeline')]
        );

        $plan = $this->engine()->plan(initial_dashboard::MODE_MISSING);

        $this->assertTrue($plan['pages']['__default']['coreown']);
        $this->assertSame(initial_dashboard::ACTION_CREATE, $plan['pages']['__default']['action']);
        $result = $this->engine()->apply(initial_dashboard::MODE_MISSING, false, null);
        $this->assertSame(['__default' => initial_dashboard::ACTION_CREATE], $result['written']);
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
    }

    /**
     * Missing only keeps a page edited since core seeded it: a block added, moved or removed.
     *
     * @param \Closure $edit Edits the default Dashboard.
     */
    #[DataProvider('edit_provider')]
    public function test_missing_keeps_an_edited_page(\Closure $edit): void {
        $this->file(self::DEFAULT_PAGE);
        $edit();
        $edited = self::layout('__default');
        $this->assertNotSame(self::CORE_DEFAULT, $edited);

        $plan = $this->engine()->plan(initial_dashboard::MODE_MISSING);
        $this->assertFalse($plan['pages']['__default']['coreown']);
        $this->assertSame(initial_dashboard::ACTION_KEEP, $plan['pages']['__default']['action']);
        $result = $this->engine()->apply(initial_dashboard::MODE_MISSING, false, null);

        $this->assertSame([], $result['written']);
        $this->assertSame($edited, self::layout('__default'));
    }

    /**
     * Edits of the default Dashboard that make it the administrator's.
     *
     * @return array
     */
    public static function edit_provider(): array {
        return [
            'added' => [function (): void {
                self::add_block('__default', 'calendar_upcoming', 'content', 5);
            }],
            'moved' => [function (): void {
                global $DB;
                $DB->set_field('block_instances', 'defaultweight', 5, ['id' => self::block_id('__default', 'myoverview')]);
            }],
            'removed' => [function (): void {
                global $DB;
                blocks_delete_instance($DB->get_record('block_instances', ['id' => self::block_id('__default', 'timeline')]));
            }],
        ];
    }

    /**
     * Reset replaces an edited page, and a second run finds it the file's: nothing written.
     */
    public function test_reset_replaces_and_a_second_run_is_the_same(): void {
        $this->file(array_merge(self::DEFAULT_PAGE, ["\$dashboard['__courses']['content'] = [['block' => 'myoverview']];"]));
        self::add_block('__default', 'calendar_upcoming', 'content', 5);

        $plan = $this->engine()->plan(initial_dashboard::MODE_RESET);
        $this->assertSame(initial_dashboard::ACTION_REPLACE, $plan['pages']['__default']['action']);
        $this->assertSame(initial_dashboard::ACTION_SAME, $plan['pages']['__courses']['action']);
        $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));

        $again = $this->engine()->plan(initial_dashboard::MODE_RESET);
        $this->assertSame(initial_dashboard::ACTION_SAME, $again['pages']['__default']['action']);
        $this->assertSame([], $this->engine()->apply(initial_dashboard::MODE_RESET, false, null)['written']);
    }

    /**
     * A page the file does not hold is left as it is in both modes, and the plan does not list it.
     */
    public function test_a_page_absent_from_the_file_is_left_alone(): void {
        $this->file(self::DEFAULT_PAGE);
        $courses = self::layout('__courses');

        foreach (initial_dashboard::modes() as $mode) {
            $this->assertSame(['__default'], array_keys($this->engine()->plan($mode)['pages']));
            $this->engine()->apply($mode, false, null);
            $this->assertSame($courses, self::layout('__courses'));
        }
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
    }

    /**
     * A page written as [] is emptied, in missing mode while it is core's own.
     */
    public function test_a_page_written_empty_is_emptied(): void {
        $this->file(["\$dashboard['__courses'] = [];"]);

        $plan = $this->engine()->plan(initial_dashboard::MODE_MISSING);
        $this->assertSame(initial_dashboard::ACTION_CREATE, $plan['pages']['__courses']['action']);
        $this->engine()->apply(initial_dashboard::MODE_MISSING, false, null);

        $this->assertSame([], self::layout('__courses'));
        $this->assertSame(
            initial_dashboard::ACTION_SAME,
            $this->engine()->plan(initial_dashboard::MODE_RESET)['pages']['__courses']['action']
        );
    }

    /**
     * Blocks this site cannot add are skipped and listed with their reason, and the rest of the page is written.
     */
    public function test_skips_blocks_this_site_cannot_add(): void {
        global $DB;
        $DB->set_field('block', 'visible', 0, ['name' => 'rss_client']);
        $this->file([
            "\$dashboard['__default']['content'] = [",
            "    ['block' => 'nosuchblock'],",
            "    ['block' => 'rss_client'],",
            "    ['block' => 'login'],",
            "    ['block' => 'activity_results', 'config' => ['showbest' => 3]],",
            "    ['block' => 'myoverview'],",
            "    ['block' => 'myoverview'],",
            "    ['block' => 'html'],",
            "    ['block' => 'html'],",
            "];",
        ]);

        $plan = $this->engine()->plan(initial_dashboard::MODE_RESET);
        $result = $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);

        $skipped = array_map(fn(array $skip): array => [$skip['block'], $skip['reason']], $plan['pages']['__default']['skipped']);
        $this->assertSame([
            ['nosuchblock', initial_dashboard::SKIP_NOTINSTALLED],
            ['rss_client', initial_dashboard::SKIP_DISABLED],
            ['login', initial_dashboard::SKIP_NOTALLOWED],
            ['activity_results', initial_dashboard::SKIP_CONFIGSAVE],
            ['myoverview', initial_dashboard::SKIP_MULTIPLE],
        ], $skipped);
        $this->assertSame($plan['pages']['__default']['skipped'], $result['skipped']['__default']);
        $this->assertSame(['content' => ['myoverview', 'html', 'html']], self::layout('__default'));
        $this->assertSame(
            initial_dashboard::ACTION_SAME,
            $this->engine()->plan(initial_dashboard::MODE_RESET)['pages']['__default']['action']
        );
    }

    /**
     * A block of a kind that allows one per page but is not on it yet is written, and a block the file shows is not
     * hidden: the controls of the skips above.
     */
    public function test_a_hidden_block_is_written_as_its_position_on_the_page(): void {
        global $DB;
        $this->file(self::DEFAULT_PAGE);

        $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);

        $hidden = self::block_id('__default', 'recentlyaccesseditems');
        $shown = self::block_id('__default', 'calendar_upcoming');
        $position = $DB->get_record('block_positions', ['blockinstanceid' => $hidden], '*', MUST_EXIST);
        $this->assertSame(
            [(int)\context_system::instance()->id, 'my-index', (string)self::page_id('__default'), 'side-post', 0],
            [(int)$position->contextid, $position->pagetype, $position->subpage, $position->region, (int)$position->visible]
        );
        $this->assertFalse($DB->record_exists('block_positions', ['blockinstanceid' => $shown]));
    }

    /**
     * A Text block's settings are stored as the administration stores them, and the block shows them.
     */
    public function test_text_block_settings_are_stored_and_shown(): void {
        global $DB;
        $this->file(self::DEFAULT_PAGE);

        $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);

        $record = $DB->get_record('block_instances', ['id' => self::block_id('__default', 'html')]);
        $this->assertEquals(
            (object)['title' => 'Welcome', 'text' => '<p>Start here.</p>', 'format' => FORMAT_HTML],
            unserialize_object(base64_decode($record->configdata))
        );
        $block = block_instance('html', $record);
        $this->assertSame('Welcome', $block->get_title());
        $this->assertStringContainsString('Start here.', $block->get_content()->text);
    }

    /**
     * Users' own Dashboards are kept unless the reset is asked, which deletes every user's copy after the default page
     * is written; the plan counts them as core's reset selects them.
     */
    public function test_users_dashboards_are_reset_only_when_asked(): void {
        $this->file(self::DEFAULT_PAGE);
        $first = $this->user_with_own_dashboard();
        $second = $this->user_with_own_dashboard();

        $this->assertSame(2, $this->engine()->plan(initial_dashboard::MODE_RESET)['usercopies']);
        $result = $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);
        $this->assertSame(0, $result['usersreset']);
        $this->assertTrue(self::has_own_dashboard($first));

        $result = $this->engine()->apply(initial_dashboard::MODE_RESET, true, null);
        $this->assertSame(2, $result['usersreset']);
        $this->assertFalse(self::has_own_dashboard($first));
        $this->assertFalse(self::has_own_dashboard($second));
    }

    /**
     * A block the theme requires is never the page's: it is not read as one of its blocks and a run leaves it.
     */
    public function test_blocks_the_theme_requires_are_left_alone(): void {
        global $DB;
        $this->file(self::DEFAULT_PAGE);
        $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);
        $theme = $DB->insert_record('block_instances', ['blockname' => 'calendar_month',
            'parentcontextid' => \context_system::instance()->id, 'showinsubcontexts' => 0, 'requiredbytheme' => 1,
            'pagetypepattern' => 'my-index', 'subpagepattern' => (string)self::page_id('__default'),
            'defaultregion' => 'side-post', 'defaultweight' => -10, 'configdata' => '', 'timecreated' => time(),
            'timemodified' => time()]);

        $plan = $this->engine()->plan(initial_dashboard::MODE_RESET);
        $this->assertSame(initial_dashboard::ACTION_SAME, $plan['pages']['__default']['action']);
        self::add_block('__default', 'timeline', 'content', 9);
        $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);

        $this->assertTrue($DB->record_exists('block_instances', ['id' => $theme]));
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
    }

    /**
     * A Text block whose text holds an upload marker is listed by the plan, the result and the command's lines.
     */
    public function test_text_blocks_holding_markers_are_listed(): void {
        $this->file([
            "\$dashboard['__default']['content'] = [",
            "    ['block' => 'html', 'config' => ['title' => 'Welcome', 'text' => '<p>[Image to upload: banner.png]</p>']],",
            "];",
        ]);

        $plan = $this->engine()->plan(initial_dashboard::MODE_RESET);
        $result = $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);

        $this->assertSame(['[Image to upload: banner.png]'], $plan['pages']['__default']['regions']['content'][0]['markers']);
        $this->assertSame([['page' => '__default', 'region' => 'content', 'title' => 'Welcome',
            'markers' => ['[Image to upload: banner.png]']]], $result['markers']);
        $this->assertStringContainsString('Welcome', implode("\n", dashboard_text::result_lines($result)));
        $this->assertStringContainsString('[Image to upload: banner.png]', implode("\n", dashboard_text::plan_lines($plan)));
    }

    /**
     * Without a file there is nothing to do: the plan says so and a run writes nothing.
     */
    public function test_without_a_file_nothing_is_done(): void {
        $plan = $this->engine()->plan(initial_dashboard::MODE_RESET);

        $this->assertNull($plan['refusal']);
        $this->assertFalse($plan['file']['exists']);
        $this->assertSame([], $plan['pages']);
        $this->assertSame([], $this->engine()->apply(initial_dashboard::MODE_RESET, false, null)['written']);
        $this->assertSame(self::CORE_DEFAULT, self::layout('__default'));
    }

    /**
     * The command's lines of a plan: each page's action, its regions with moved and hidden blocks noted, what goes and
     * the users' copies.
     */
    public function test_plan_lines(): void {
        $this->file(self::DEFAULT_PAGE);

        $lines = implode("\n", dashboard_text::plan_lines($this->engine()->plan(initial_dashboard::MODE_RESET)));

        $this->assertStringContainsString('Default Dashboard (__default): Replace', $lines);
        $this->assertStringContainsString('content: Welcome (new), Course overview (moved)', $lines);
        $this->assertStringContainsString('Recently accessed items (hidden)', $lines);
        $this->assertStringContainsString('removed: Timeline, Calendar', $lines);
        $this->assertStringContainsString("Users' own Dashboards: kept (0 changed", $lines);
    }

    /**
     * The export classifies each block: carried whole, carried with its files replaced by markers, not carried and
     * why, or required by the theme.
     */
    public function test_export_classifies_each_block(): void {
        global $DB;
        $ids = [
            'html' => self::add_block(
                '__default',
                'html',
                'content',
                3,
                ['title' => 'Welcome', 'text' => '<p>Hi <img src="@@PLUGINFILE@@/banner.png"></p>', 'format' => FORMAT_HTML]
            ),
            'htmltitle' => self::add_block(
                '__default',
                'html',
                'content',
                4,
                ['title' => '@@PLUGINFILE@@/x.png', 'text' => 'x']
            ),
            'rss' => self::add_block('__default', 'rss_client', 'side-post', 3, ['rssid' => [3, 7], 'title' => 'News']),
            'glossary' => self::add_block('__default', 'glossary_random', 'side-post', 4, ['glossary' => 4]),
            'tags' => self::add_block('__default', 'tags', 'side-post', 5, ['tagcoll' => 1, 'numberoftags' => 80]),
            'idkey' => self::add_block('__default', 'calendar_upcoming', 'side-post', 6, ['courseid' => 2]),
            'nested' => self::add_block('__courses', 'calendar_upcoming', 'content', 3, ['nested' => new \stdClass()]),
            'results' => self::add_block('__courses', 'activity_results', 'content', 4, ['showbest' => 3]),
            'files' => self::add_block('__courses', 'calendar_month', 'content', 5),
            'plain' => self::add_block('__courses', 'calendar_month', 'content', 6, ['title' => 'Month', 'n' => [1, 2]]),
        ];
        $filerecord = ['contextid' => \context_block::instance($ids['files'])->id, 'component' => 'block_calendar_month',
            'filearea' => 'content', 'itemid' => 0, 'filepath' => '/', 'filename' => 'a.txt'];
        get_file_storage()->create_file_from_string($filerecord, 'x');
        $DB->set_field('block_instances', 'configdata', 'not base64 at all', ['id' => $ids['plain']]);
        $ids['undecodable'] = $ids['plain'];
        $ids['notsettings'] = self::add_block('__courses', 'calendar_month', 'content', 8);
        $DB->set_field('block_instances', 'configdata', base64_encode(serialize('abc')), ['id' => $ids['notsettings']]);
        $ids['plain'] = self::add_block('__courses', 'calendar_month', 'content', 7, ['title' => 'Month', 'n' => [1, 2]]);
        $ids['theme'] = $DB->insert_record('block_instances', ['blockname' => 'timeline',
            'parentcontextid' => \context_system::instance()->id, 'showinsubcontexts' => 0, 'requiredbytheme' => 1,
            'pagetypepattern' => 'my-index', 'subpagepattern' => (string)self::page_id('__courses'),
            'defaultregion' => 'content', 'defaultweight' => 9, 'configdata' => '', 'timecreated' => time(),
            'timemodified' => time()]);

        $export = $this->engine()->export('prod');
        $blocks = [];
        foreach ($export['pages'] as $page) {
            foreach ($page['blocks'] as $block) {
                $blocks[$block['id']] = $block;
            }
        }
        $class = fn(string $key): array => [$blocks[$ids[$key]]['class'], $blocks[$ids[$key]]['reason']];

        $this->assertSame([initial_dashboard::CLASS_MARKERS, null], $class('html'));
        $this->assertSame('<p>Hi [Image to upload: banner.png]</p>', $blocks[$ids['html']]['config']['text']);
        $this->assertSame([[dashboard_markers::KIND_IMAGE, 'banner.png']], array_map(fn(array $m): array => [$m['kind'],
            $m['name']], $blocks[$ids['html']]['markers']));
        $this->assertSame([initial_dashboard::CLASS_NOT_EXPORTABLE, initial_dashboard::REASON_FILES], $class('htmltitle'));
        $this->assertSame([initial_dashboard::CLASS_NOT_EXPORTABLE, initial_dashboard::REASON_RECORDS], $class('rss'));
        $this->assertSame([initial_dashboard::CLASS_NOT_EXPORTABLE, initial_dashboard::REASON_RECORDS], $class('glossary'));
        $this->assertSame([initial_dashboard::CLASS_NOT_EXPORTABLE, initial_dashboard::REASON_RECORDS], $class('tags'));
        $this->assertSame([initial_dashboard::CLASS_NOT_EXPORTABLE, initial_dashboard::REASON_RECORDS], $class('idkey'));
        $this->assertSame([initial_dashboard::CLASS_NOT_EXPORTABLE, initial_dashboard::REASON_CONFIG], $class('nested'));
        $this->assertSame([initial_dashboard::CLASS_NOT_EXPORTABLE, initial_dashboard::REASON_CONFIGSAVE], $class('results'));
        $this->assertSame([initial_dashboard::CLASS_NOT_EXPORTABLE, initial_dashboard::REASON_FILES], $class('files'));
        $this->assertSame(
            [initial_dashboard::CLASS_NOT_EXPORTABLE, initial_dashboard::REASON_UNDECODABLE],
            $class('undecodable')
        );
        $this->assertSame(
            [initial_dashboard::CLASS_NOT_EXPORTABLE, initial_dashboard::REASON_UNDECODABLE],
            $class('notsettings')
        );
        $this->assertSame([initial_dashboard::CLASS_EXPORTABLE, null], $class('plain'));
        $this->assertSame(['title' => 'Month', 'n' => [1, 2]], $blocks[$ids['plain']]['config']);
        $this->assertSame(initial_dashboard::CLASS_THEME, $blocks[$ids['theme']]['class']);
        $this->assertSame(initial_dashboard::CLASS_EXPORTABLE, $blocks[self::block_id('__default', 'myoverview')]['class']);

        $chosen = array_keys(array_filter($export['choices']['blocks']));
        sort($chosen);
        $expected = [$ids['html'], $ids['plain']];
        foreach (['myoverview', 'timeline', 'calendar_month', 'recentlyaccesseditems'] as $name) {
            $expected[] = self::block_id('__default', $name);
        }
        $expected[] = self::block_id('__courses', 'myoverview');
        sort($expected);
        $this->assertSame($expected, $chosen);
    }

    /**
     * The export compares the live pages with the deployed file: blocks added and moved, blocks removed, and a page the
     * file leaves out starts left out.
     */
    public function test_export_compares_with_the_deployed_file(): void {
        $this->file([
            "\$dashboard['__default']['content'] = [['block' => 'timeline'], ['block' => 'myoverview'], ['block' => 'html']];",
            "\$dashboard['__default']['side-post'] = [['block' => 'calendar_month']];",
        ]);

        $export = $this->engine()->export('prod');

        $compare = [];
        foreach ($export['pages']['__default']['blocks'] as $block) {
            $compare[$block['block']] = $block['compare'];
        }
        $this->assertSame([
            'myoverview' => initial_dashboard::COMPARE_MOVED,
            'timeline' => initial_dashboard::COMPARE_MOVED,
            'calendar_month' => initial_dashboard::COMPARE_SAME,
            'recentlyaccesseditems' => initial_dashboard::COMPARE_ADDED,
        ], $compare);
        $this->assertSame(
            [['block' => 'html', 'title' => 'Text', 'region' => 'content']],
            $export['pages']['__default']['removed']
        );
        $this->assertSame(['__default' => true, '__courses' => false], $export['choices']['pages']);
        $this->assertNull($export['pages']['__courses']['blocks'][0]['compare']);
    }

    /**
     * The file the export renders is the pages as they are: deployed, a reset run finds both pages the file's.
     */
    public function test_export_round_trip(): void {
        $hidden = self::add_block('__default', 'html', 'side-post', 3, ['title' => "It's \\ <b>", 'text' => "<p>?> */\n\$x</p>",
            'format' => FORMAT_HTML]);
        self::hide('__default', $hidden);
        $export = $this->engine()->export('prod');

        $text = $this->engine()->render('prod', $export['choices']);
        file_put_contents($this->directory . '/prod.dashboard.php', $text);

        $plan = $this->engine()->plan(initial_dashboard::MODE_RESET);
        $this->assertNull($plan['refusal']);
        $this->assertSame(initial_dashboard::ACTION_SAME, $plan['pages']['__default']['action']);
        $this->assertSame(initial_dashboard::ACTION_SAME, $plan['pages']['__courses']['action']);
    }

    /**
     * The choices name only what the export offers: a block of another page, a block that cannot be exported, a page
     * that is not one of the two, a value that is no yes or no, or another key refuses the whole file; the offered
     * choices render, a page left out is not written and a page with every block left out is written empty.
     */
    public function test_render_takes_only_the_offered_choices(): void {
        global $DB;
        $userid = $this->user_with_own_dashboard();
        $usercontext = \context_user::instance($userid);
        $userblock = (int)$DB->get_field_select(
            'block_instances',
            'MIN(id)',
            'parentcontextid = :ctx',
            ['ctx' => $usercontext->id]
        );
        $rss = self::add_block('__default', 'rss_client', 'side-post', 3, ['rssid' => [3]]);
        $engine = $this->engine();
        $choices = $engine->export('prod')['choices'];
        $myoverview = self::block_id('__default', 'myoverview');

        $refused = [
            'block of a user\'s page' => ['pages' => ['__default' => true], 'blocks' => [$userblock => true]],
            'block that cannot be exported' => ['pages' => ['__default' => true], 'blocks' => [$rss => true]],
            'unknown page' => ['pages' => ['__other' => true], 'blocks' => []],
            'not a yes or no' => ['pages' => ['__default' => 'yes'], 'blocks' => []],
            'block not a yes or no' => ['pages' => ['__default' => true], 'blocks' => [$myoverview => 2]],
            'another key' => ['pages' => [], 'blocks' => [], 'files' => []],
        ];
        foreach ($refused as $case => $bad) {
            try {
                $engine->render('prod', $bad);
                $this->fail('Not refused: ' . $case);
            } catch (\moodle_exception $e) {
                $this->assertSame('dashboardexport_badchoice', $e->errorcode, $case);
            }
        }

        $read = (new dashboard_file())->parse($engine->render('prod', $choices));
        $this->assertSame(['content', 'side-post'], array_keys($read['pages']['__default']));
        $this->assertSame(['content'], array_keys($read['pages']['__courses']));

        $choices['pages']['__courses'] = false;
        $choices['blocks'] = array_map(fn(bool $in): bool => false, $choices['blocks']);
        $read = (new dashboard_file())->parse($engine->render('prod', $choices));
        $this->assertSame(['__default' => []], $read['pages']);
    }

    /**
     * A block whose settings hold a secret (a key named like one or a value that is one, at any depth) or name records of
     * this site by a whole name is not exportable, is not a default choice and is refused when posted; an ordinary block
     * of the same kind, in the same export, is exportable and renders.
     */
    public function test_export_refuses_secrets_and_records_by_name(): void {
        $bad = [
            'apikey' => self::add_block('__default', 'calendar_month', 'content', 3, ['title' => 'A', 'apikey' => 'abc']),
            'nested secret' => self::add_block('__default', 'calendar_month', 'content', 4, ['n' => ['deep' => ['token' => 'x']]]),
            'secret value' => self::add_block('__default', 'calendar_month', 'content', 5, ['title' => 'https://u:pw@host.test/x']),
            'private key' => self::add_block('__default', 'calendar_month', 'content', 6, ['t' => '-----BEGIN PRIVATE KEY-----']),
            'courses' => self::add_block('__default', 'calendar_month', 'content', 7, ['courses' => [2, 3]]),
            'nested category' => self::add_block('__default', 'calendar_month', 'content', 8, ['n' => ['Category' => 'x']]),
            'instance' => self::add_block('__default', 'calendar_month', 'content', 9, ['instance' => 1]),
        ];
        $good = self::add_block('__default', 'calendar_month', 'content', 10, ['title' => 'Month', 'n' => ['a' => 'b']]);

        $engine = $this->engine();
        $export = $engine->export('prod');
        $blocks = [];
        foreach ($export['pages'] as $page) {
            foreach ($page['blocks'] as $block) {
                $blocks[$block['id']] = $block;
            }
        }
        $expected = ['apikey' => initial_dashboard::REASON_SECRET, 'nested secret' => initial_dashboard::REASON_SECRET,
            'secret value' => initial_dashboard::REASON_SECRET, 'private key' => initial_dashboard::REASON_SECRET,
            'courses' => initial_dashboard::REASON_RECORDS, 'nested category' => initial_dashboard::REASON_RECORDS,
            'instance' => initial_dashboard::REASON_RECORDS];
        $choices = $export['choices'];
        foreach ($bad as $case => $id) {
            $this->assertSame(initial_dashboard::CLASS_NOT_EXPORTABLE, $blocks[$id]['class'], $case);
            $this->assertSame($expected[$case], $blocks[$id]['reason'], $case);
            $this->assertArrayNotHasKey($id, $choices['blocks'], $case);
            $posted = $choices;
            $posted['blocks'][$id] = true;
            try {
                $engine->render('prod', $posted);
                $this->fail('Not refused: ' . $case);
            } catch (\moodle_exception $e) {
                $this->assertSame('dashboardexport_badchoice', $e->errorcode, $case);
            }
        }
        $this->assertSame(get_string('pluginname', 'block_calendar_month'), $blocks[$bad['secret value']]['title']);
        $this->assertStringNotContainsString('u:pw@', var_export($export, true));
        $this->assertSame('Month', $blocks[$good]['title']);
        $this->assertSame(initial_dashboard::CLASS_EXPORTABLE, $blocks[$good]['class']);
        $this->assertTrue($choices['blocks'][$good]);
        $text = $engine->render('prod', $choices);
        $this->assertStringContainsString("'Month'", $text);
        $this->assertStringNotContainsString('apikey', $text);
        $this->assertStringNotContainsString('pw@host', $text);
        $this->assertSame(
            get_string('dashboardexport_reason_secret', 'tool_configascode'),
            dashboard_text::export_reason_label(initial_dashboard::REASON_SECRET)
        );
    }

    /**
     * A settings key the file's grammar reads back as a number ('1e3') makes that block not exportable instead of failing
     * the whole export; the rest of the page still exports.
     */
    public function test_export_a_numeric_config_key_leaves_only_its_block_out(): void {
        $numeric = self::add_block('__default', 'calendar_month', 'content', 3, ['1e3' => 'x']);
        $plain = self::add_block('__default', 'calendar_month', 'content', 4, ['title' => 'Month']);

        $engine = $this->engine();
        $export = $engine->export('prod');
        $blocks = [];
        foreach ($export['pages'] as $page) {
            foreach ($page['blocks'] as $block) {
                $blocks[$block['id']] = $block;
            }
        }
        $this->assertSame(initial_dashboard::CLASS_NOT_EXPORTABLE, $blocks[$numeric]['class']);
        $this->assertSame(initial_dashboard::REASON_CONFIG, $blocks[$numeric]['reason']);
        $this->assertSame(initial_dashboard::CLASS_EXPORTABLE, $blocks[$plain]['class']);
        $read = (new dashboard_file())->parse($engine->render('prod', $export['choices']));
        $this->assertArrayHasKey('__default', $read['pages']);
        $this->assertTrue(dashboard_file::config_error(['1e3' => 'x']) !== null);
        $this->assertNull(dashboard_file::config_error(['e3' => 'x']));
    }

    /**
     * The plan's hash covers what the run will skip: disabling a block type the file names after the preview refuses the
     * apply, and nothing is written; the control, with no such change, applies.
     */
    public function test_the_plan_hash_covers_the_skipped_blocks(): void {
        global $DB;
        $this->file(self::DEFAULT_PAGE);
        $hash = $this->engine()->plan(initial_dashboard::MODE_RESET)['hash'];
        $DB->set_field('block', 'visible', 0, ['name' => 'calendar_upcoming']);
        $before = [self::layout('__default'), self::layout('__courses')];
        try {
            $this->engine()->apply(initial_dashboard::MODE_RESET, false, $hash);
            $this->fail('Not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('applyrefused_changed', $e->errorcode);
        }
        $this->assertSame($before, [self::layout('__default'), self::layout('__courses')]);

        $DB->set_field('block', 'visible', 1, ['name' => 'calendar_upcoming']);
        $hash = $this->engine()->plan(initial_dashboard::MODE_RESET)['hash'];
        $this->engine()->apply(initial_dashboard::MODE_RESET, false, $hash);
        $this->assertSame(self::FILE_DEFAULT, self::layout('__default'));
    }

    /**
     * A run skips, with a reason of its own, a block whose settings hold a secret (a key named like one, or a value that
     * is one), a Text block whose settings are not the ones its form stores (another key, a text that is no string, a
     * format that is not a text format, classes that are no CSS class names) and a block that names records of a site (a
     * course id, the random glossary entry block), as the export refuses them; nothing of theirs reaches block_instances.
     * The control, a Text block with exactly its form's settings, is written.
     */
    public function test_apply_skips_a_secret_and_a_text_block_outside_its_settings(): void {
        global $DB;
        $this->file([
            "\$dashboard['__default']['content'] = [",
            "    ['block' => 'html', 'config' => ['text' => 'x', 'token' => 'Hunter2-key']],",
            "    ['block' => 'html', 'config' => ['title' => 'https://u:Hunter2-title@host.test/x', 'text' => 'x']],",
            "    ['block' => 'html', 'config' => ['text' => 'https://u:Hunter2-pw@host.test/x']],",
            "    ['block' => 'html', 'config' => ['text' => 'x', 'colour' => 'red']],",
            "    ['block' => 'html', 'config' => ['text' => ['x']]],",
            "    ['block' => 'html', 'config' => ['text' => 'x', 'format' => '9']],",
            "    ['block' => 'html', 'config' => ['text' => 'x', 'classes' => 'a\" onclick=\"x']],",
            "    ['block' => 'html', 'config' => ['text' => 'x', 'courseid' => '2']],",
            "    ['block' => 'glossary_random'],",
            "    ['block' => 'html', 'config' => ['title' => 'Fine', 'text' => '<p>ok</p>', 'format' => FORMAT_HTML,"
                . " 'classes' => 'note warn']],",
            "];",
        ]);

        $plan = $this->engine()->plan(initial_dashboard::MODE_RESET);
        $result = $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);

        $this->assertSame([
            initial_dashboard::SKIP_SECRET,
            initial_dashboard::SKIP_SECRET,
            initial_dashboard::SKIP_SECRET,
            initial_dashboard::SKIP_CONFIG,
            initial_dashboard::SKIP_CONFIG,
            initial_dashboard::SKIP_CONFIG,
            initial_dashboard::SKIP_CONFIG,
            initial_dashboard::SKIP_RECORDS,
            initial_dashboard::SKIP_RECORDS,
        ], array_column($plan['pages']['__default']['skipped'], 'reason'));
        $this->assertSame($plan['pages']['__default']['skipped'], $result['skipped']['__default']);
        $this->assertSame(['content' => ['html']], self::layout('__default'));
        $stored = unserialize_object(base64_decode(
            $DB->get_field('block_instances', 'configdata', ['id' => self::block_id('__default', 'html')])
        ));
        $expected = (object)['title' => 'Fine', 'text' => '<p>ok</p>', 'format' => FORMAT_HTML, 'classes' => 'note warn'];
        $this->assertEquals($expected, $stored);
        $configs = $DB->get_fieldset_select('block_instances', 'configdata', '1 = 1');
        $everything = implode('', array_map('base64_decode', $configs));
        $this->assertStringNotContainsString('Hunter2', $everything);
        $lines = implode("\n", dashboard_text::plan_lines($plan));
        $this->assertStringContainsString(dashboard_text::skip_label(initial_dashboard::SKIP_SECRET), $lines);
        $this->assertStringContainsString(dashboard_text::skip_label(initial_dashboard::SKIP_CONFIG), $lines);
        $this->assertStringContainsString(dashboard_text::skip_label(initial_dashboard::SKIP_RECORDS), $lines);
        $this->assertStringNotContainsString('Hunter2', $lines);
        $this->assertStringNotContainsString('Hunter2', var_export($plan, true));
    }

    /**
     * The export agrees with the run: a Text block whose settings are not the ones its form stores is not exportable, is
     * not a default choice and is refused when posted; the control, a Text block with its form's settings, renders.
     */
    public function test_export_refuses_a_text_block_outside_its_settings(): void {
        $bad = [
            'other key' => self::add_block('__default', 'html', 'content', 3, ['text' => 'x', 'colour' => 'red']),
            'text not a string' => self::add_block('__default', 'html', 'content', 4, ['text' => 5]),
            'unknown format' => self::add_block('__default', 'html', 'content', 5, ['text' => 'x', 'format' => '9']),
            'classes not names' => self::add_block('__default', 'html', 'content', 6, ['text' => 'x', 'classes' => 'a"b']),
        ];
        $good = self::add_block('__default', 'html', 'content', 7, ['title' => 'Fine', 'text' => 'x', 'format' => 1,
            'classes' => 'note']);

        $engine = $this->engine();
        $export = $engine->export('prod');
        $blocks = array_column(array_merge(...array_column($export['pages'], 'blocks')), null, 'id');
        foreach ($bad as $case => $id) {
            $this->assertSame(initial_dashboard::CLASS_NOT_EXPORTABLE, $blocks[$id]['class'], $case);
            $this->assertSame(initial_dashboard::REASON_CONFIG, $blocks[$id]['reason'], $case);
            $posted = $export['choices'];
            $posted['blocks'][$id] = true;
            try {
                $engine->render('prod', $posted);
                $this->fail('Not refused: ' . $case);
            } catch (\moodle_exception $e) {
                $this->assertSame('dashboardexport_badchoice', $e->errorcode, $case);
            }
        }
        $this->assertSame(initial_dashboard::CLASS_EXPORTABLE, $blocks[$good]['class']);
        $this->assertStringContainsString("'Fine'", $engine->render('prod', $export['choices']));
    }

    /**
     * A Text block whose text holds markup is noted for review in the plan's lines, with an excerpt of its text without
     * control characters, whose excerpt survives a byte that is no UTF-8. Markdown counts its attribute blocks, its
     * reference definitions with a space before the colon or after a lone carriage return, and its abbreviations. The
     * control, a Text block of plain words, gets no note.
     */
    public function test_markup_in_a_text_block_is_noted_for_review(): void {
        $this->file([
            "\$dashboard['__default']['content'] = [",
            "    ['block' => 'html', 'config' => ['title' => 'Script', 'text' => '<script>alert(1)</script>" . chr(27) . "[2J']],",
            "    ['block' => 'html', 'config' => ['title' => 'Words', 'text' => 'Plain words only.']],",
            "    ['block' => 'html', 'config' => ['title' => 'Ref', 'text' => 'Go [here][1].\n\n[1]: javascript:x',"
                . " 'format' => FORMAT_MARKDOWN]],",
            "    ['block' => 'html', 'config' => ['title' => 'Attr', 'text' => '## Hi {onclick=alert(2)}',"
                . " 'format' => FORMAT_MARKDOWN]],",
            "    ['block' => 'html', 'config' => ['title' => 'Spaced', 'text' => 'Go [x][1].\n\n[1] : javascript:y',"
                . " 'format' => FORMAT_MARKDOWN]],",
            "    ['block' => 'html', 'config' => ['title' => 'Return', 'text' => 'Go [x][1]." . chr(13) . chr(13)
                . "[1]: javascript:y', 'format' => FORMAT_MARKDOWN]],",
            "    ['block' => 'html', 'config' => ['title' => 'Abbr', 'text' => 'An HTML word.\n\n*[HTML]: Hyper',"
                . " 'format' => FORMAT_MARKDOWN]],",
            "];",
        ]);

        $plan = $this->engine()->plan(initial_dashboard::MODE_RESET);
        $blocks = $plan['pages']['__default']['regions']['content'];
        $this->assertTrue($blocks[2]['markup']);
        $this->assertTrue($blocks[3]['markup']);
        $this->assertTrue($blocks[4]['markup']);
        $this->assertTrue($blocks[5]['markup']);
        $this->assertTrue($blocks[6]['markup']);
        $lines = dashboard_text::plan_lines($plan);
        $reviews = array_values(array_filter($lines, fn(string $line): bool => str_contains($line, 'alert(1)')));

        $this->assertTrue($blocks[0]['markup']);
        $this->assertFalse($blocks[1]['markup']);
        $this->assertCount(1, $reviews);
        $this->assertStringContainsString('Script', $reviews[0]);
        $this->assertStringContainsString('<script>alert(1)</script>', $reviews[0]);
        $this->assertStringNotContainsString(chr(27), implode("\n", $lines));
        $this->assertStringNotContainsString('Plain words only.', implode("\n", $lines));
        // A file refuses a text that is no UTF-8; a review line of one still shows its words.
        $this->assertStringContainsString('keep-this', dashboard_text::review_line('Bytes', '<b>x</b>' . chr(255) . ' keep-this'));
        $this->assertStringContainsString('keep-this', dashboard_text::review_line('Bytes', '<b>x</b> keep-this'));
    }

    /**
     * The class names of a Text block are refused in one way however long the text: a refused text answers no match
     * under a backtrack limit the old nested pattern ran out of, and names parted by spaces still match.
     */
    public function test_text_block_classes_are_matched_without_backtracking(): void {
        $limit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.backtrack_limit', '10000');
        try {
            $this->assertSame(0, preg_match(dashboard_file::HTML_CLASSES, str_repeat('a', 254) . '!'));
            $this->assertSame(1, preg_match(dashboard_file::HTML_CLASSES, ' note  warn-1 _x '));
            $this->assertSame(1, preg_match(dashboard_file::HTML_CLASSES, ''));
            $this->assertSame(0, preg_match(dashboard_file::HTML_CLASSES, 'a"b'));
        } finally {
            ini_set('pcre.backtrack_limit', $limit);
        }
    }

    /**
     * Block titles reach the command's lines without control or text direction characters, from the file and from the
     * page's own blocks: an escape sequence, a carriage return and a right-to-left override are gone and the words stay.
     */
    public function test_plan_and_result_lines_hold_no_control_characters(): void {
        $evil = 'A' . chr(27) . '[31mB' . "\r" . 'C' . "\u{202E}" . 'D';
        self::add_block('__default', 'calendar_upcoming', 'content', 9, ['title' => $evil]);
        $this->file([
            "\$dashboard['__default']['content'] = [",
            "    ['block' => 'html', 'config' => ['title' => '{$evil}', 'text' => '<p>[Image to upload: a.png]</p>']],",
            "    ['block' => 'nosuchblock', 'config' => ['title' => '{$evil}']],",
            "];",
        ]);

        $plan = $this->engine()->plan(initial_dashboard::MODE_RESET);
        $this->assertSame($evil, $plan['pages']['__default']['skipped'][0]['title']);
        $this->assertContains($evil, array_column($plan['pages']['__default']['removed'], 'title'));
        $result = $this->engine()->apply(initial_dashboard::MODE_RESET, false, null);

        $printed = ['plan' => dashboard_text::plan_lines($plan), 'result' => dashboard_text::result_lines($result)];
        foreach ($printed as $case => $lines) {
            $text = implode("\n", $lines);
            $this->assertDoesNotMatchRegularExpression('/[\x{1B}\r\x{202E}]/u', $text, $case);
            $this->assertStringContainsString('A [31mB C D', $text, $case);
        }
    }
}
