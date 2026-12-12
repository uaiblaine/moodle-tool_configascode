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

namespace tool_configascode;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\local\policy_export;

/**
 * The initial layer: generated initial files reach core as custom defaults, through the same lookup core makes for
 * local/defaults.php, and the loader resolves the environment as the forced layer does.
 *
 * Core includes local/defaults.php only in the admin tree's constructor and the test site has none, so the tests hand
 * what the loader returns to the tree as that constructor would ($ADMIN->custom_defaults), restoring it afterwards.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('tool_configascode_apply_defaults')]
#[Group('tool')]
#[Group('tool_configascode')]
final class initial_defaults_test extends advanced_testcase {
    /** @var string|false The ENV value before the test. */
    private string|false $env = false;

    /**
     * Loads lib.php and keeps ENV.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/admin/tool/configascode/lib.php');
        require_once($CFG->libdir . '/adminlib.php');
        $this->env = getenv('ENV');
    }

    /**
     * Restores ENV.
     */
    protected function tearDown(): void {
        putenv(($this->env === false) ? 'ENV' : 'ENV=' . $this->env);
        parent::tearDown();
    }

    /**
     * A directory holding the given initial files.
     *
     * @param array $files File names and contents.
     * @return string
     */
    private static function directory(array $files): string {
        $directory = make_request_directory();
        foreach ($files as $name => $text) {
            file_put_contents($directory . '/' . $name, $text);
        }
        return $directory;
    }

    /**
     * Initial files the converter generates reach core: admin_setting::get_defaultsetting() returns their values, for
     * core's settings and a plugin's, and admin_apply_default_settings() writes them; a setting of the same page
     * the files do not name keeps core's default, and core's own default is unchanged underneath.
     */
    public function test_generated_initial_files_load_through_core(): void {
        global $ADMIN;
        $this->resetAfterTest();
        $this->setAdminUser();
        $helper = new presetshelper('unused.xml');
        $common = $helper->render_initial_policy([['plugin' => 'none', 'name' => 'enablebadges', 'value' => '0']]);
        $prod = $helper->render_initial_policy([
            ['plugin' => 'none', 'name' => 'forcelogin', 'value' => '0'],
            ['plugin' => 'mod_lesson', 'name' => 'maxanswers', 'value' => '7'],
        ]);
        // The common file a generated one requires is a common file itself: it requires nothing.
        $common = str_replace("require(__DIR__ . '/common.initial.php');\n", '', $common);
        $directory = self::directory(['common.initial.php' => $common, 'prod.initial.php' => $prod]);
        putenv('ENV=PROD01');

        $defaults = tool_configascode_apply_defaults([], false, $directory);

        $this->assertSame(['moodle' => ['enablebadges' => 0, 'forcelogin' => 0], 'mod_lesson' => ['maxanswers' => 7]], $defaults);
        $root = admin_get_root(false, true);
        $saved = $ADMIN->custom_defaults;
        $ADMIN->custom_defaults = $defaults;
        try {
            $page = $root->locate('loginsettings');
            $this->assertSame(1, $page->settings->forcelogin->defaultsetting);
            $this->assertSame(0, $page->settings->forcelogin->get_defaultsetting());
            $this->assertSame(0, $root->locate('optionalsubsystems')->settings->enablebadges->get_defaultsetting());
            $this->assertSame(7, $root->locate('modsettinglesson')->settings->mod_lessonmaxanswers->get_defaultsetting());
            set_config('forcelogin', 1);
            set_config('authloginviaemail', 1);

            admin_apply_default_settings($page, true);

            $this->assertSame('0', get_config('core', 'forcelogin'));
            $this->assertSame((string)$page->settings->authloginviaemail->defaultsetting, get_config('core', 'authloginviaemail'));
        } finally {
            $ADMIN->custom_defaults = $saved;
        }
    }

    /**
     * The array settings of a generated initial file reach the database through core's own install step: a multiple
     * choice, a duration and a multiple select, none of which core writes when the file holds the stored string.
     */
    public function test_generated_array_values_are_applied_by_core(): void {
        global $ADMIN;
        $this->resetAfterTest();
        $this->setAdminUser();
        $prod = (new presetshelper('unused.xml'))->render_initial_policy([
            ['plugin' => 'none', 'name' => 'showuseridentity', 'value' => ['email' => 1, 'idnumber' => 1]],
            ['plugin' => 'none', 'name' => 'userfiltersdefault', 'value' => ['realname', 'username']],
            ['plugin' => 'tool_dataprivacy', 'name' => 'privacyrequestexpiry', 'value' => ['v' => 2, 'u' => 86400]],
        ]);
        $directory = self::directory(['common.initial.php' => "<?php\n", 'prod.initial.php' => $prod]);
        putenv('ENV=PROD01');
        $defaults = tool_configascode_apply_defaults([], false, $directory);
        $settings = \tool_configascode\local\initial_value::settings(true);
        $saved = $ADMIN->custom_defaults;
        $ADMIN->custom_defaults = $defaults;
        try {
            $expected = [
                'none/showuseridentity' => 'email,idnumber',
                'none/userfiltersdefault' => 'realname,username',
                'tool_dataprivacy/privacyrequestexpiry' => '172800',
            ];
            foreach ($expected as $key => $stored) {
                [$plugin, $name] = explode('/', $key);
                $plugin = ($plugin === 'none') ? 'core' : $plugin;
                unset_config($name, $plugin);
                $this->assertSame('', $settings[$key]->write_setting($settings[$key]->get_defaultsetting()));
                $this->assertSame($stored, get_config($plugin, $name), $key);
                $this->assertNotEmpty($settings[$key]->output_html($settings[$key]->get_setting()));
            }
        } finally {
            $ADMIN->custom_defaults = $saved;
        }
    }

    /**
     * Initial files holding the blocks of the initial plugin lists load as before: the lists stay local variables of
     * the include, so the defaults hold only the settings and $CFG is left as it was.
     */
    public function test_the_initial_plugin_lists_load_inertly(): void {
        global $CFG;
        $prod = (new presetshelper('unused.xml'))->render_initial_policy(
            [['plugin' => 'none', 'name' => 'forcelogin', 'value' => '0']],
            ['mod_forum']
        );
        $this->assertStringContainsString("\$initialdenylist[] = 'mod_forum';", $prod);
        $common = "<?php\n\$initialallowlist = [];\n\$initialallowlist[] = 'mod_*';\n";
        $directory = self::directory(['common.initial.php' => $common, 'prod.initial.php' => $prod]);
        putenv('ENV=PROD01');
        $before = get_object_vars($CFG);

        $defaults = tool_configascode_apply_defaults([], false, $directory);

        $this->assertSame(['moodle' => ['forcelogin' => 0]], $defaults);
        $this->assertEquals($before, get_object_vars($CFG));
        $this->assertArrayNotHasKey('initialdenylist', $GLOBALS);
        $this->assertArrayNotHasKey('initialallowlist', $GLOBALS);
    }

    /**
     * Under PHPUnit and Behat nothing is loaded; the control, the same directory with the seam, loads.
     */
    public function test_nothing_loads_on_a_test_site(): void {
        $directory = self::directory(['default.initial.php' => "<?php\n\$defaults['moodle']['forcelogin'] = 0;\n"]);
        putenv('ENV');
        $given = ['moodle' => ['enablebadges' => 1]];

        $this->assertSame($given, tool_configascode_apply_defaults($given, null, $directory));
        $this->assertSame(['moodle' => ['enablebadges' => 1, 'forcelogin' => 0]], tool_configascode_apply_defaults(
            $given,
            false,
            $directory
        ));
    }

    /**
     * The environment resolves as the forced layer resolves it: its own initial file; default.initial.php when ENV is
     * invalid, or when the environment has neither an initial file nor a forced policy; nothing but the common file when
     * it has a forced policy and no initial file. A missing common file or default file is skipped, not fatal.
     *
     * @param string $env The ENV value.
     * @param array $files File names and contents.
     * @param array $expected The defaults expected.
     */
    #[DataProvider('environment_provider')]
    public function test_environment_resolution_and_missing_files(string $env, array $files, array $expected): void {
        putenv('ENV=' . $env);

        $this->assertSame($expected, tool_configascode_apply_defaults([], false, self::directory($files)));
    }

    /**
     * ENV values, files and the defaults they give.
     *
     * @return array
     */
    public static function environment_provider(): array {
        $common = ['common.initial.php' => "<?php\n\$defaults['moodle']['a'] = 'common';\n"];
        $default = ['default.initial.php' => "<?php\n\$defaults['moodle']['b'] = 'default';\n"];
        $prod = ['prod.initial.php' => "<?php\n\$defaults['moodle']['b'] = 'prod';\n"];
        return [
            'own file' => ['prod', $common + $default + $prod, ['moodle' => ['a' => 'common', 'b' => 'prod']]],
            'no file of its own' => ['qa', $common + $default + $prod, ['moodle' => ['a' => 'common', 'b' => 'default']]],
            'a forced policy and no initial file' => [
                'qa',
                $common + $default + ['qa.php' => "<?php\n"],
                ['moodle' => ['a' => 'common']],
            ],
            'an initial file and no forced policy' => ['prod', $default + $prod, ['moodle' => ['b' => 'prod']]],
            'invalid ENV' => ['prod;x', $common + $default + $prod, ['moodle' => ['a' => 'common', 'b' => 'default']]],
            'no common file' => ['prod', $default + $prod, ['moodle' => ['b' => 'prod']]],
            'no file at all' => ['qa', [], []],
            'a file that leaves no array' => ['prod', ['prod.initial.php' => "<?php\n\$defaults = 'x';\n"], []],
        ];
    }

    /**
     * No environment name reaches an initial file: a normalised name never has a dot, so the forced layer never names
     * x.initial.php, and a name with an initial suffix is invalid or maps to a built-in environment.
     */
    public function test_an_initial_file_is_never_an_environment(): void {
        foreach (['common.initial', 'prod.initial', 'qa.initial', 'default.initial', 'x.initial.php', 'initial'] as $name) {
            $this->assertStringNotContainsString('.', helper::normalise_environment($name), $name);
            $this->assertStringEndsNotWith(helper::INITIAL_SUFFIX, helper::get_policy_path($name, false), $name);
        }
        $this->assertFalse(policy_export::is_valid_environment('qa.initial'));
        $this->assertFalse(policy_export::is_valid_environment('common.initial'));
        $this->assertSame('prod', helper::normalise_environment('prod.initial'));
    }
}
