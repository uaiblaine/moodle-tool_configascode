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
 * Plugin states per type and the plugins neither list may disable.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

use advanced_testcase;
use core_plugin_manager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testable_plugin_allowlist.php');
require_once(__DIR__ . '/fixtures/factor_aware_plugin_allowlist.php');

/**
 * Plugin states per type (real filters, repositories, log stores and authentication plugins) and protections.
 */
#[CoversClass(plugin_allowlist::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class plugin_allowlist_states_db_test extends advanced_testcase {
    /**
     * Resets the test double and the lists.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest(true);
        require_once($CFG->libdir . '/filterlib.php');
        testable_plugin_allowlist::reset();
        set_config(plugin_allowlist::ALLOWLIST_CONFIG_NAME, '', 'tool_configascode');
        set_config(plugin_allowlist::DENYLIST_CONFIG_NAME, '', 'tool_configascode');
    }

    /**
     * Filters are disabled with TEXTFILTER_DISABLED and enabled with TEXTFILTER_ON; one that is off but
     * available counts as enabled and is left alone.
     */
    public function test_filters_use_their_own_states(): void {
        filter_set_global_state('activitynames', TEXTFILTER_ON);
        filter_set_global_state('mathjaxloader', TEXTFILTER_OFF);
        filter_set_global_state('urltolink', TEXTFILTER_DISABLED);
        set_config(plugin_allowlist::ALLOWLIST_CONFIG_NAME, "filter_mathjaxloader\nfilter_urltolink", 'tool_configascode');

        $summary = plugin_allowlist::enforce();

        $filter = core_plugin_manager::resolve_plugininfo_class('filter');
        $this->assertSame(TEXTFILTER_DISABLED, $filter::get_enabled_plugin('activitynames'));
        $this->assertSame(TEXTFILTER_OFF, $filter::get_enabled_plugin('mathjaxloader'));
        $this->assertSame(TEXTFILTER_ON, $filter::get_enabled_plugin('urltolink'));
        $this->assertSame(0, $summary['errors']);
    }

    /**
     * Repositories are disabled with REPOSITORY_DISABLED, not hidden; an enabled but hidden one counts as enabled.
     */
    public function test_repositories_use_their_own_states(): void {
        $repository = core_plugin_manager::resolve_plugininfo_class('repository');
        $repository::enable_plugin('recent', $repository::REPOSITORY_ON);
        $repository::enable_plugin('url', $repository::REPOSITORY_OFF);
        $repository::enable_plugin('wikimedia', $repository::REPOSITORY_DISABLED);
        set_config(
            plugin_allowlist::ALLOWLIST_CONFIG_NAME,
            "repository_url\nrepository_wikimedia\nrepository_upload",
            'tool_configascode'
        );

        $summary = plugin_allowlist::enforce();

        $this->assertSame($repository::REPOSITORY_DISABLED, $repository::get_enabled_plugin('recent'));
        $this->assertSame($repository::REPOSITORY_OFF, $repository::get_enabled_plugin('url'));
        $this->assertSame($repository::REPOSITORY_ON, $repository::get_enabled_plugin('wikimedia'));
        $this->assertSame(0, $summary['errors']);
    }

    /**
     * An enabled log store is never disabled, even when denied; the read goes through tool_log's setting.
     */
    public function test_enabled_logstore_is_protected(): void {
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config(plugin_allowlist::DENYLIST_CONFIG_NAME, 'logstore_standard', 'tool_configascode');

        $summary = plugin_allowlist::enforce();

        $this->assertSame('logstore_standard', get_config('tool_log', 'enabled_stores'));
        $this->assertSame(1, $summary['protected']);
        $this->assertSame(0, $summary['disabled']);
    }

    /**
     * The authentication plugin a site administrator logs in with stays enabled; another one is disabled.
     */
    public function test_administrators_auth_plugin_is_protected(): void {
        global $DB;

        $DB->set_field('user', 'auth', 'email', ['id' => get_admin()->id]);
        set_config('auth', 'email,webservice');
        set_config(plugin_allowlist::ALLOWLIST_CONFIG_NAME, 'auth_manual', 'tool_configascode');

        $summary = plugin_allowlist::enforce();

        $this->assertSame('email', get_config('core', 'auth'));
        $this->assertGreaterThanOrEqual(1, $summary['protected']);
        $this->assertSame(1, $summary['disabled']);
    }

    /**
     * A wildcard for authentication plugins is an invalid entry and enables nothing.
     */
    public function test_auth_wildcard_is_refused(): void {
        set_config('auth', '');
        set_config(plugin_allowlist::ALLOWLIST_CONFIG_NAME, 'auth_*', 'tool_configascode');

        $summary = plugin_allowlist::enforce();

        $this->assertSame('', (string)get_config('core', 'auth'));
        $this->assertSame(1, $summary['invalid']);
    }

    /**
     * auth_manual is never disabled, even when no administrator uses it; the listed plugin stays enabled.
     */
    public function test_manual_auth_is_protected(): void {
        global $DB;

        $DB->set_field('user', 'auth', 'email', ['id' => get_admin()->id]);
        testable_plugin_allowlist::$support = ['auth' => true];
        testable_plugin_allowlist::$plugins = [
            'manual' => new testable_plugin_allowlist_plugin('/auth/manual'),
            'ldap' => new testable_plugin_allowlist_plugin('/auth/ldap'),
        ];
        testable_plugin_allowlist::$states = ['manual' => 1, 'ldap' => 1];
        set_config(plugin_allowlist::ALLOWLIST_CONFIG_NAME, 'auth_email', 'tool_configascode');

        $summary = testable_plugin_allowlist::enforce();

        $this->assertSame(1, testable_plugin_allowlist::$states['manual']);
        $this->assertSame(0, testable_plugin_allowlist::$states['ldap']);
        $this->assertSame(1, $summary['protected']);
    }

    /**
     * This plugin is never disabled, even when denied; another denied plugin of its type is.
     */
    public function test_this_plugin_is_protected(): void {
        testable_plugin_allowlist::$support = ['tool' => true];
        testable_plugin_allowlist::$plugins = [
            'configascode' => new testable_plugin_allowlist_plugin('/admin/tool/configascode'),
            'other' => new testable_plugin_allowlist_plugin('/admin/tool/other'),
        ];
        testable_plugin_allowlist::$states = ['configascode' => 1, 'other' => 1];
        set_config(plugin_allowlist::DENYLIST_CONFIG_NAME, "tool_configascode\ntool_other", 'tool_configascode');

        $summary = testable_plugin_allowlist::enforce();

        $this->assertSame(1, testable_plugin_allowlist::$states['configascode']);
        $this->assertSame(0, testable_plugin_allowlist::$states['other']);
        $this->assertSame(1, $summary['protected']);
    }

    /**
     * Sets the enabled factors of multi-factor authentication to exactly the given ones, with it switched on.
     *
     * @param string[] $names Factor names.
     * @return void
     */
    private function enable_only_factors(array $names): void {
        set_config('enabled', 1, 'tool_mfa');
        foreach (\tool_mfa\plugininfo\factor::get_factors() as $factor) {
            $enabled = (int)in_array($factor->name, $names, true);
            \tool_mfa\manager::set_factor_config(['enabled' => $enabled], 'factor_' . $factor->name);
        }
        core_plugin_manager::reset_caches();
    }

    /**
     * Names of the enabled factors now.
     *
     * @return string[]
     */
    private function enabled_factors(): array {
        core_plugin_manager::reset_caches();
        return array_map(fn($factor) => $factor->name, \tool_mfa\plugininfo\factor::get_enabled_factors());
    }

    /**
     * A denylist naming every enabled factor disables all but the last one while multi-factor authentication is
     * on, and all of them when it is off (the control).
     */
    public function test_last_mfa_factor_is_protected(): void {
        $this->enable_only_factors(['email', 'totp']);
        set_config(plugin_allowlist::DENYLIST_CONFIG_NAME, "factor_email\nfactor_totp", 'tool_configascode');

        $summary = factor_aware_plugin_allowlist::enforce();

        $this->assertCount(1, $this->enabled_factors());
        $this->assertSame(1, $summary['protected']);
        $this->assertSame(1, $summary['disabled']);

        $this->enable_only_factors(['email', 'totp']);
        set_config('enabled', 0, 'tool_mfa');

        $summary = factor_aware_plugin_allowlist::enforce();

        $this->assertSame([], $this->enabled_factors());
        $this->assertSame(0, $summary['protected']);
        $this->assertSame(2, $summary['disabled']);
    }

    /**
     * An allowlist that would replace the only enabled factor keeps it until the new one is on, then swaps.
     */
    public function test_allowlist_keeps_the_only_mfa_factor_until_its_replacement_is_on(): void {
        $this->enable_only_factors(['email']);
        set_config(plugin_allowlist::ALLOWLIST_CONFIG_NAME, 'factor_totp', 'tool_configascode');

        $first = factor_aware_plugin_allowlist::enforce();

        $this->assertContains('email', $this->enabled_factors());
        $this->assertSame(1, $first['protected']);

        factor_aware_plugin_allowlist::enforce();

        $this->assertSame(['totp'], $this->enabled_factors());
    }
}
