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

/**
 * Tests of the form an initial value takes, held over every setting of the administration.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(initial_value::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class initial_value_test extends advanced_testcase {
    /**
     * Loads the admin library.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/adminlib.php');
    }

    /**
     * For every setting of this site that holds a value, an initial value built from it does not make core fail: core
     * reads it back as the setting's default, renders the page and writes it, as an install and an upgrade do. And the
     * form handed to write_setting() stores the very value again, which is what the apply does. A setting this class
     * cannot express is one of the kinds listed here.
     */
    public function test_every_setting_takes_its_initial_value(): void {
        global $ADMIN;
        $this->resetAfterTest();
        $this->setAdminUser();
        $settings = initial_value::settings(true);

        $unsupported = [];
        $failures = [];
        $notaccepted = [];
        $checked = 0;
        $arrays = 0;
        foreach ($settings as $key => $setting) {
            [$plugin] = explode('/', $key);
            $stored = get_config(($plugin === 'none') ? 'core' : $plugin, $setting->name);
            if ($stored === false) {
                continue;
            }
            $stored = (string)$stored;
            [$supported, $default] = initial_value::from_stored($setting, $stored);
            if (!$supported) {
                $unsupported[get_class($setting)] = true;
                continue;
            }
            $checked++;
            // What the site itself holds is never called invalid by the apply.
            if (!initial_value::accepts($setting, $stored)) {
                $notaccepted[$key] = $stored;
            }
            $arrays += is_array($default) ? 1 : 0;
            if (!initial_value::same($setting, (string)initial_value::to_stored($setting, $default), $stored)) {
                $failures[$key] = 'form ' . var_export($default, true) . ' of ' . var_export($stored, true);
                continue;
            }
            $saved = $ADMIN->custom_defaults;
            $ADMIN->custom_defaults = [($plugin === 'none') ? 'moodle' : $plugin => [$setting->name => $default]];
            try {
                $setting->output_html($setting->get_setting());
                $setting->write_setting($setting->get_defaultsetting());
                $setting->write_setting(initial_value::write_form($setting, $stored));
                $after = get_config(($plugin === 'none') ? 'core' : $plugin, $setting->name);
                if ($after !== false && !initial_value::same($setting, (string)$after, $stored)) {
                    $failures[$key] = 'wrote ' . var_export($after, true) . ' for ' . var_export($stored, true);
                }
            } catch (\Throwable $e) {
                $failures[$key] = get_class($e) . ': ' . $e->getMessage();
            } finally {
                $ADMIN->custom_defaults = $saved;
            }
        }
        $this->resetDebugging();

        $this->assertSame([], $failures);
        $this->assertSame([], $notaccepted);
        $this->assertGreaterThan(1000, $checked);
        $this->assertGreaterThan(50, $arrays);
        $unsupported = array_keys($unsupported);
        sort($unsupported);
        $expected = [
            \core_admin\setting\setting\configtime::class,
            \core_admin\setting\setting\emoticons::class,
            \core_admin\setting\setting\gradecat_combo::class,
        ];
        sort($expected);
        $this->assertSame([], array_values(array_diff($unsupported, $expected)));
    }

    /**
     * The forms core's settings take, and back.
     *
     * @param string $key The setting, 'plugin/name'.
     * @param string $stored A stored value.
     * @param mixed $form The expected custom default.
     */
    #[DataProvider('form_provider')]
    public function test_forms(string $key, string $stored, mixed $form): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $setting = initial_value::settings(true)[$key];

        [$supported, $default] = initial_value::from_stored($setting, $stored);

        $this->assertTrue($supported);
        $this->assertSame($form, $default);
        $this->assertSame($stored, initial_value::to_stored($setting, $default));
    }

    /**
     * Settings of each array form.
     *
     * @return array
     */
    public static function form_provider(): array {
        return [
            'multiple select' => ['none/userfiltersdefault', 'realname,username', ['realname', 'username']],
            'empty multiple select' => ['none/userfiltersdefault', '', []],
            'multiple checkbox' => ['none/showuseridentity', 'email,idnumber', ['email' => 1, 'idnumber' => 1]],
            'checkbox bits' => ['backup/backup_auto_weekdays', '0100000', ['monday' => 1]],
            'weekend' => ['none/calendar_weekend', '65', [0, 6]],
            'duration in weeks' => ['tool_dataprivacy/privacyrequestexpiry', '604800', ['v' => 1, 'u' => 604800]],
            'duration in seconds' => ['tool_dataprivacy/privacyrequestexpiry', '61', ['v' => 61, 'u' => 1]],
            'file size' => ['none/maxsizeperdownloadcoursefile', '52428800', ['v' => 50, 'u' => 1048576]],
            'one chosen value' => ['none/userfiltersdefault', 'realname', ['realname']],
        ];
    }

    /**
     * A list of users with a capability is an initial value only when empty: core fails on any other custom default.
     */
    public function test_users_with_capability_only_when_empty(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $setting = initial_value::settings(true)['none/courserequestnotify'];

        $this->assertSame([true, ''], initial_value::from_stored($setting, ''));
        $this->assertSame([false, null], initial_value::from_stored($setting, '$@ALL@$'));
        $this->assertSame(['$@NONE@$'], initial_value::write_form($setting, ''));
    }

    /**
     * Without the setting, a string stays a string and an array cannot be read.
     */
    public function test_a_setting_the_administration_does_not_list(): void {
        $this->assertSame([true, 'a,b'], initial_value::from_stored(null, 'a,b'));
        $this->assertSame('1', initial_value::to_stored(null, true));
        $this->assertNull(initial_value::to_stored(null, ['a']));
    }

    /**
     * An array that is not the setting's form is no value.
     */
    public function test_an_array_of_the_wrong_form_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $settings = initial_value::settings(true);

        $this->assertNull(initial_value::to_stored($settings['tool_dataprivacy/privacyrequestexpiry'], ['v' => 1]));
        $this->assertNull(initial_value::to_stored($settings['none/calendar_weekend'], [7]));
        $this->assertNull(initial_value::to_stored($settings['none/userfiltersdefault'], ['a' => 'b']));
        $this->assertNull(initial_value::to_stored($settings['none/userfiltersdefault'], [['nested']]));
        $this->assertNull(initial_value::to_stored($settings['none/forcelogin'], ['1']));
        $this->assertSame('1', initial_value::to_stored($settings['none/forcelogin'], 1));

        // A key that is no choice of checkboxes stored as bits would be dropped without a word.
        $weekdays = $settings['backup/backup_auto_weekdays'];
        $this->assertNull(initial_value::to_stored($weekdays, ['funday' => 1]));
        $this->assertSame('0100000', initial_value::to_stored($weekdays, ['monday' => 1, 'funday' => 0]));
    }
}
