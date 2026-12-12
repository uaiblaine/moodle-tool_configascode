<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_configascode\local;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests of the custom defaults written as text, through the tree core builds and core's own writer.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(custom_defaults::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class custom_defaults_test extends advanced_testcase {
    /**
     * Loads the admin library, as an administrator, who sees every setting.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Drops the tree these tests gave custom defaults, so the next one builds its own.
     */
    protected function tearDown(): void {
        global $ADMIN;
        $ADMIN = null;
        parent::tearDown();
    }

    /**
     * Core writes nothing for a duration or a multiple choice written as text; once the plugin's settings.php has run
     * in a build of the tree, core's own writer stores the value the text names, for a core setting and for one of a
     * tool whose settings load after this plugin's ("Data privacy" sorts after "Configuration as Code").
     */
    public function test_core_writes_a_value_written_as_text(): void {
        set_config('sessiontimeout', '3600');
        set_config('userfiltersdefault', 'realname');
        set_config('privacyrequestexpiry', '604800', 'tool_dataprivacy');
        $written = [
            'moodle' => ['sessiontimeout' => '14400', 'userfiltersdefault' => 'realname,username'],
            'tool_dataprivacy' => ['privacyrequestexpiry' => '172800'],
        ];
        $pages = ['sessionhandling', 'usermanagement', 'privacysettings'];

        // The force: core drops each as it is written, without an error.
        $root = admin_get_root(true, true);
        $root->custom_defaults = $written;
        foreach ($pages as $page) {
            admin_apply_default_settings($root->locate($page), true);
        }
        $this->assertSame('3600', get_config('core', 'sessiontimeout'));
        $this->assertSame('realname', get_config('core', 'userfiltersdefault'));
        $this->assertSame('604800', get_config('tool_dataprivacy', 'privacyrequestexpiry'));

        $root = admin_get_root(true, true);

        $this->assertInstanceOf(custom_defaults::class, $root->custom_defaults);
        foreach ($pages as $page) {
            admin_apply_default_settings($root->locate($page), true);
        }
        $this->assertSame('14400', get_config('core', 'sessiontimeout'));
        $this->assertSame('realname,username', get_config('core', 'userfiltersdefault'));
        $this->assertSame('172800', get_config('tool_dataprivacy', 'privacyrequestexpiry'));
    }

    /**
     * Core reads the converted form, and a whole number converts as a string does, to the largest unit it fills.
     */
    public function test_core_reads_the_converted_form(): void {
        $root = admin_get_root(true, true);
        $root->custom_defaults = ['moodle' => ['sessiontimeout' => 172800, 'userfiltersdefault' => 'realname,username']];

        $root = admin_get_root(true, true);

        $timeout = $this->setting($root, 'sessionhandling', 'sessiontimeout');
        $filters = $this->setting($root, 'usermanagement', 'userfiltersdefault');
        $this->assertSame(['v' => 2, 'u' => 86400], $timeout->get_defaultsetting());
        $this->assertSame(['realname', 'username'], $filters->get_defaultsetting());
    }

    /**
     * A value its setting would not keep, a setting that takes text, a value of another type and one already in its
     * form stay as written, and a plugin's entry that is no list is handed as it is.
     */
    public function test_what_does_not_convert_stays_as_written(): void {
        $root = admin_get_root(true, true);
        $core = [
            'sessiontimeout' => 'four hours',
            'userfiltersdefault' => 'realname,nosuchfield',
            'sessioncookie' => '14400',
            'sessiontimeoutwarning' => ['v' => 20, 'u' => 60],
            'calendar_weekend' => 65.0,
        ];
        $root->custom_defaults = ['moodle' => $core, 'tool_dataprivacy' => 'privacyrequestexpiry'];

        $root = admin_get_root(true, true);

        $this->assertSame($core, $root->custom_defaults['moodle']);
        $this->assertSame('privacyrequestexpiry', $root->custom_defaults['tool_dataprivacy']);
        // The control: a value the setting keeps, set on the same object, converts.
        $root->custom_defaults['moodle'] = ['sessiontimeout' => '14400'];
        $this->assertSame(['sessiontimeout' => ['v' => 4, 'u' => 3600]], $root->custom_defaults['moodle']);
        unset($root->custom_defaults['tool_dataprivacy']);
        $this->assertFalse(isset($root->custom_defaults['tool_dataprivacy']));
    }

    /**
     * A tree with no custom defaults keeps none.
     */
    public function test_no_custom_defaults_stay_none(): void {
        $root = admin_get_root(true, true);
        $root->custom_defaults = null;

        $root = admin_get_root(true, true);

        $this->assertNull($root->custom_defaults);
    }

    /**
     * While the tree is being built, or holds no settings, a default is handed as written, and nothing is kept of it.
     */
    public function test_a_tree_not_built_gets_the_text(): void {
        $root = admin_get_root(true, true);
        $root->custom_defaults = ['moodle' => ['sessiontimeout' => '14400']];
        $root = admin_get_root(true, true);

        $root->loaded = false;
        $this->assertSame(['sessiontimeout' => '14400'], $root->custom_defaults['moodle']);
        $root->loaded = true;
        $root->fulltree = false;
        $this->assertSame(['sessiontimeout' => '14400'], $root->custom_defaults['moodle']);
        $root->fulltree = true;
        $this->assertSame(['sessiontimeout' => ['v' => 4, 'u' => 3600]], $root->custom_defaults['moodle']);
    }

    /**
     * A new build of the tree, which may hold other settings, decides the forms again.
     */
    public function test_a_new_build_decides_again(): void {
        $root = admin_get_root(true, true);
        $root->custom_defaults = ['moodle' => ['sessiontimeout' => '14400']];
        $root = admin_get_root(true, true);
        $this->assertSame(['sessiontimeout' => ['v' => 4, 'u' => 3600]], $root->custom_defaults['moodle']);

        unset($root->locate('sessionhandling')->settings->sessiontimeout);
        $this->assertSame(['sessiontimeout' => ['v' => 4, 'u' => 3600]], $root->custom_defaults['moodle']);
        custom_defaults::wrap($root);

        $this->assertSame(['sessiontimeout' => '14400'], $root->custom_defaults['moodle']);
    }

    /**
     * A setting of a page of the tree.
     *
     * @param \admin_root $root The tree.
     * @param string $page The page's name.
     * @param string $name The core setting's name.
     * @return \admin_setting
     */
    private function setting(\admin_root $root, string $page, string $name): \admin_setting {
        return $root->locate($page)->settings->{$name};
    }
}
