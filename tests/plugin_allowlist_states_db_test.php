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
     * on, and all of them when it is off (the control); the real class reads the factors' own state.
     */
    public function test_last_mfa_factor_is_protected(): void {
        $this->enable_only_factors(['email', 'totp']);
        set_config(plugin_allowlist::DENYLIST_CONFIG_NAME, "factor_email\nfactor_totp", 'tool_configascode');

        $summary = plugin_allowlist::enforce();

        $this->assertCount(1, $this->enabled_factors());
        $this->assertSame(1, $summary['protected']);
        $this->assertSame(1, $summary['disabled']);

        $this->enable_only_factors(['email', 'totp']);
        set_config('enabled', 0, 'tool_mfa');

        $summary = plugin_allowlist::enforce();

        $this->assertSame([], $this->enabled_factors());
        $this->assertSame(0, $summary['protected']);
        $this->assertSame(2, $summary['disabled']);
    }

    /**
     * The log line of a kept factor says the weight check is site-wide and counts conditional factors in full; a
     * kept plugin that is not a factor carries no such note.
     */
    public function test_kept_factor_log_states_what_the_check_cannot_know(): void {
        $this->enable_only_factors(['email', 'totp']);
        set_config(plugin_allowlist::DENYLIST_CONFIG_NAME, "factor_email\nfactor_totp\nauth_manual", 'tool_configascode');
        $messages = [];
        plugin_allowlist::set_logger(function (string $message) use (&$messages): void {
            $messages[] = $message;
        });
        try {
            plugin_allowlist::enforce();
        } finally {
            plugin_allowlist::set_logger(null);
        }

        $factor = array_values(array_filter($messages, fn($m) => str_starts_with($m, "Not disabling protected plugin 'factor_")));
        $this->assertCount(1, $factor);
        $this->assertStringContainsString('site-wide', $factor[0]);
        $this->assertStringContainsString('conditional factors at full weight', $factor[0]);
        $manual = array_values(array_filter($messages, fn($m) => str_contains($m, "'auth_manual'")));
        $this->assertCount(1, $manual);
        $this->assertStringNotContainsString('site-wide', $manual[0]);
    }

    /**
     * An allowlist that would replace the only enabled factor keeps it until the new one is on, then swaps.
     */
    public function test_allowlist_keeps_the_only_mfa_factor_until_its_replacement_is_on(): void {
        $this->enable_only_factors(['email']);
        set_config(plugin_allowlist::ALLOWLIST_CONFIG_NAME, 'factor_totp', 'tool_configascode');

        $first = plugin_allowlist::enforce();

        $this->assertContains('email', $this->enabled_factors());
        $this->assertSame(1, $first['protected']);

        plugin_allowlist::enforce();

        $this->assertSame(['totp'], $this->enabled_factors());
    }

    /**
     * A denied factor is disabled by the real class, which reads the factor's own enabled setting: core's
     * per-plugin state reads every factor as disabled (the convenient fact), so before it nothing changed.
     */
    public function test_denied_factor_is_disabled_by_the_real_class(): void {
        $this->enable_only_factors(['nosetup', 'email']);
        set_config('enabled', 0, 'tool_mfa');
        $factor = core_plugin_manager::resolve_plugininfo_class('factor');
        $this->assertSame(0, (int)$factor::get_enabled_plugin('nosetup'), 'Core reads an enabled factor as disabled.');
        set_config(plugin_allowlist::DENYLIST_CONFIG_NAME, 'factor_nosetup', 'tool_configascode');

        $summary = plugin_allowlist::enforce();

        $this->assertSame(['email'], $this->enabled_factors());
        $this->assertSame(1, $summary['disabled']);
    }

    /**
     * A wildcard for factors is an invalid entry and enables nothing (nosetup and grace let users through).
     */
    public function test_factor_wildcard_is_refused(): void {
        $this->enable_only_factors(['email']);
        set_config(plugin_allowlist::ALLOWLIST_CONFIG_NAME, 'factor_*', 'tool_configascode');

        $summary = plugin_allowlist::enforce();

        $this->assertSame(['email'], $this->enabled_factors());
        $this->assertSame(1, $summary['invalid']);
        $this->assertSame(0, $summary['enabled']);

        set_config(plugin_allowlist::ALLOWLIST_CONFIG_NAME, "factor_email\nfactor_totp", 'tool_configascode');
        plugin_allowlist::enforce();
        $this->assertEqualsCanonicalizing(['email', 'totp'], $this->enabled_factors());
    }

    /**
     * A factor is not disabled when the factors left would weigh less than a login needs: factor_admin does not
     * count (an administrator never gets its weight), nor does the weight the factor gives; enough weight left
     * lets the same factor go.
     */
    public function test_mfa_factor_is_kept_when_too_little_weight_would_remain(): void {
        $this->enable_only_factors(['email', 'admin']);
        set_config('weight', 100, 'factor_admin');
        set_config(plugin_allowlist::DENYLIST_CONFIG_NAME, 'factor_email', 'tool_configascode');

        $summary = plugin_allowlist::enforce();

        $this->assertContains('email', $this->enabled_factors());
        $this->assertSame(1, $summary['protected']);

        $this->enable_only_factors(['email', 'admin', 'totp']);
        set_config('weight', 50, 'factor_totp');
        $summary = plugin_allowlist::enforce();
        $this->assertContains('email', $this->enabled_factors(), 'A factor of weight 50 is not enough.');
        $this->assertSame(1, $summary['protected']);

        set_config('weight', 100, 'factor_totp');
        $summary = plugin_allowlist::enforce();
        $this->assertNotContains('email', $this->enabled_factors());
        $this->assertSame(1, $summary['disabled']);
    }

    /**
     * A suspended administrator's authentication plugin is not protected, so auth_none can be denied; while that
     * administrator is active it is protected.
     */
    public function test_suspended_administrator_does_not_protect_their_auth_plugin(): void {
        global $CFG, $DB;

        $user = $this->getDataGenerator()->create_user(['auth' => 'none']);
        set_config('siteadmins', $CFG->siteadmins . ',' . $user->id);
        set_config('auth', 'none');
        set_config(plugin_allowlist::DENYLIST_CONFIG_NAME, 'auth_none', 'tool_configascode');

        $summary = plugin_allowlist::enforce();

        $this->assertSame('none', get_config('core', 'auth'), 'An active administrator keeps auth_none.');
        $this->assertSame(1, $summary['protected']);

        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);
        $summary = plugin_allowlist::enforce();

        $this->assertSame('', (string)get_config('core', 'auth'));
        $this->assertSame(0, $summary['protected']);
        $this->assertSame(1, $summary['disabled']);
    }

    /**
     * One byte that is not UTF-8 makes one invalid entry; the rest of the list still applies (M3). Such a byte comes
     * from a policy file (the database refuses it), so the list is forced, as a Latin-1 policy would force it.
     */
    public function test_a_stray_byte_does_not_empty_the_list(): void {
        global $CFG;
        $mod = core_plugin_manager::resolve_plugininfo_class('mod');
        $mod::enable_plugin('forum', 1);
        $forcedbefore = $CFG->forced_plugin_settings ?? null;
        $CFG->forced_plugin_settings['tool_configascode'][plugin_allowlist::DENYLIST_CONFIG_NAME] = "mod_forum\n\xff";

        try {
            $summary = plugin_allowlist::enforce();
        } finally {
            $CFG->forced_plugin_settings = $forcedbefore ?? [];
        }

        $this->assertSame(0, $mod::get_enabled_plugin('forum'));
        $this->assertSame(1, $summary['invaliddeny']);
        $this->assertSame(1, $summary['disabled']);
    }

    /**
     * A denied plugin of a type that cannot be disabled is logged and counted as a skipped type (B3.4).
     */
    public function test_denylist_type_that_cannot_be_disabled_is_counted(): void {
        $messages = [];
        testable_plugin_allowlist::set_logger(function (string $message) use (&$messages): void {
            $messages[] = $message;
        });
        testable_plugin_allowlist::$support = ['local' => false];
        set_config(plugin_allowlist::DENYLIST_CONFIG_NAME, 'local_other', 'tool_configascode');

        try {
            $summary = testable_plugin_allowlist::enforce();
        } finally {
            testable_plugin_allowlist::set_logger(null);
        }

        $this->assertSame(1, $summary['skippedtypes']);
        $this->assertContains("Skipping denied plugins of type 'local' because it does not support disabling.", $messages);
    }

    /**
     * A denied plugin of a type the allowlist names is handled once: protected once, not again by the denylist pass.
     */
    public function test_denied_plugin_of_an_allowlisted_type_is_counted_once(): void {
        testable_plugin_allowlist::$support = ['tool' => true];
        testable_plugin_allowlist::$plugins = [
            'configascode' => new testable_plugin_allowlist_plugin('/admin/tool/configascode'),
            'other' => new testable_plugin_allowlist_plugin('/admin/tool/other'),
        ];
        testable_plugin_allowlist::$states = ['configascode' => 1, 'other' => 0];
        set_config(plugin_allowlist::ALLOWLIST_CONFIG_NAME, 'tool_other', 'tool_configascode');
        set_config(plugin_allowlist::DENYLIST_CONFIG_NAME, "tool_configascode\ntool_missing", 'tool_configascode');

        $summary = testable_plugin_allowlist::enforce();

        $this->assertSame(1, testable_plugin_allowlist::$states['configascode']);
        $this->assertSame(1, testable_plugin_allowlist::$states['other']);
        $this->assertSame(1, $summary['protected']);
        $this->assertSame(1, $summary['unknownplugins'], 'A denied name that is not installed is still reported.');
    }
}
