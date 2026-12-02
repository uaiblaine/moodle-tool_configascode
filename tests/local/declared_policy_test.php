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
 * Tests of what counts as declared by a policy include.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode\local;

use basic_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests of what counts as declared by a policy include.
 */
#[CoversClass(declared_policy::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class declared_policy_test extends basic_testcase {
    /**
     * Forgets the record.
     */
    protected function tearDown(): void {
        declared_policy::reset();
        parent::tearDown();
    }

    /**
     * Added and changed settings are declared, with the policy's values; unchanged ones and containers are not.
     */
    public function test_record_keeps_added_and_changed_settings_only(): void {
        $before = [
            'unchanged' => 'same',
            'changed' => 'old',
            'forced_plugin_settings' => [
                'mod_forum' => ['kept' => 1, 'altered' => 1],
                'mod_quiz' => 'not-an-array',
            ],
            'config_php_settings' => [],
        ];
        $after = [
            'unchanged' => 'same',
            'changed' => 'new',
            'added' => 0,
            'forced_plugin_settings' => [
                'mod_forum' => ['kept' => 1, 'altered' => 2, 'new' => 'x'],
                'mod_quiz' => 'still-not-an-array',
                'mod_assign' => ['fresh' => true],
            ],
            'config_php_settings' => ['whatever' => 1],
        ];

        declared_policy::record($before, $after, 'prod', false);

        $this->assertSame(['changed' => 'new', 'added' => 0], declared_policy::get_core_settings());
        $this->assertSame(
            ['mod_forum' => ['altered' => 2, 'new' => 'x'], 'mod_assign' => ['fresh' => true]],
            declared_policy::get_plugin_settings()
        );
        $this->assertSame('prod', declared_policy::get_environment());
        $this->assertFalse(declared_policy::fell_back());
    }

    /**
     * Before any record, and after reset(), nothing is declared and no environment is known.
     */
    public function test_reset_forgets_the_record(): void {
        $this->assertFalse(declared_policy::is_recorded());
        declared_policy::record([], ['a' => 1], 'qa', true);
        $this->assertTrue(declared_policy::is_recorded());
        $this->assertTrue(declared_policy::fell_back());

        declared_policy::reset();
        $this->assertFalse(declared_policy::is_recorded());
        $this->assertSame([], declared_policy::get_core_settings());
        $this->assertNull(declared_policy::get_environment());
        $this->assertFalse(declared_policy::fell_back());
    }
}
