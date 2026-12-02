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
 * Unit tests for plugin allowlist parsing.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

use basic_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testable_plugin_allowlist.php');

/**
 * Unit tests for plugin allowlist parsing.
 */
#[CoversClass(\tool_configascode\plugin_allowlist::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class plugin_allowlist_test extends basic_testcase {
    /**
     * Test allowlist entries are grouped by plugin type and deduplicated.
     */
    public function test_parse_groups_and_deduplicates_components(): void {
        $allowlist = plugin_allowlist::parse(" mod_scorm\nmod_quiz\nfilter_activitynames\nmod_scorm\n");

        $this->assertSame([
            'mod' => [
                'scorm' => true,
                'quiz' => true,
            ],
            'filter' => [
                'activitynames' => true,
            ],
        ], $allowlist);
    }

    /**
     * Test invalid entries are not included in the parsed allowlist.
     */
    public function test_parse_ignores_invalid_entries(): void {
        $allowlist = plugin_allowlist::parse("quiz\nnotatype_example\nmod_invalid_name\nmod_forum");

        $this->assertSame([
            'mod' => [
                'forum' => true,
            ],
        ], $allowlist);
    }

    /**
     * Test plugin type wildcards are grouped and deduplicated.
     */
    public function test_parse_accepts_plugin_type_wildcards(): void {
        $allowlist = plugin_allowlist::parse(" mod_*\nmod_forum\nmod_*\n\nfilter_*");

        $this->assertSame([
            'mod' => [
                '*' => true,
                'forum' => true,
            ],
            'filter' => [
                '*' => true,
            ],
        ], $allowlist);
    }

    /**
     * Test malformed and unknown plugin type wildcards are ignored.
     */
    public function test_parse_ignores_invalid_plugin_type_wildcards(): void {
        $allowlist = plugin_allowlist::parse("*_forum\nmod_*_extra\n*\nunknown_*");

        $this->assertSame([], $allowlist);
    }

    /**
     * Test the helper that decides the final state prefers denylist entries over allowlist entries.
     */
    public function test_resolve_desired_plugin_state_prefers_denylist_over_allowlist(): void {
        $this->assertSame(0, testable_plugin_allowlist::expose_resolve_desired_plugin_state(
            'mod',
            'forum',
            ['*' => true],
            ['mod' => ['forum' => true]]
        ));
        $this->assertSame(1, testable_plugin_allowlist::expose_resolve_desired_plugin_state(
            'mod',
            'assign',
            ['assign' => true],
            []
        ));
        $this->assertSame(0, testable_plugin_allowlist::expose_resolve_desired_plugin_state(
            'mod',
            'quiz',
            [],
            []
        ));
    }

    /**
     * Test denylist entries reject wildcards while allowing exact plugin names.
     */
    public function test_parse_denylist_rejects_wildcards(): void {
        $denylist = plugin_allowlist::parse_denylist(" mod_scorm\nmod_*\nmod_quiz\nfilter_activitynames\nmod_scorm\n");

        $this->assertSame([
            'mod' => [
                'scorm' => true,
                'quiz' => true,
            ],
            'filter' => [
                'activitynames' => true,
            ],
        ], $denylist);
    }

    /**
     * A wildcard for a type that decides who can log in or call the site is refused; other types keep theirs.
     */
    public function test_parse_refuses_wildcards_for_auth_and_webservice(): void {
        $this->assertSame(
            ['mod' => ['*' => true], 'auth' => ['manual' => true]],
            plugin_allowlist::parse("auth_*\nwebservice_*\nmod_*\nauth_manual")
        );
    }
}
