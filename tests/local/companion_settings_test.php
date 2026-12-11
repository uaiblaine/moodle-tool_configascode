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

/**
 * What is stored beside a setting: its minutes and its flags.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(companion_settings::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class companion_settings_test extends advanced_testcase {
    /**
     * A flag core draws is listed under its setting's name, a disabled one is not, and a time of day has both its
     * minutes and its flags.
     */
    public function test_lists_the_enabled_flags_and_the_minutes(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');

        $plain = new \admin_setting_configtext('tool_configascode/plain', 'Plain', '', '');
        $this->assertSame([], companion_settings::of($plain));

        $plain->set_locked_flag_options(\admin_setting_flag::ENABLED, true);
        $plain->set_advanced_flag_options(\admin_setting_flag::DISABLED, true);
        $this->assertSame(['plain_locked'], array_keys(companion_settings::of($plain)));
        $this->assertSame('1', companion_settings::of($plain)['plain_locked']['default']);

        $time = new \admin_setting_configtime('tool_configascode/hour', 'minute', 'Time', '', ['h' => 1, 'm' => 0]);
        $time->set_required_flag_options(\admin_setting_flag::ENABLED, false);
        $this->assertSame(['minute', 'hour_required'], array_keys(companion_settings::of($time)));
        $this->assertSame('0', companion_settings::of($time)['hour_required']['default']);
    }
}
