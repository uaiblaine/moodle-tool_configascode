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
 * The disabled plugins a preset becomes a denylist of, read per type as core stores each type's state.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_configascode\local\export_table;
use tool_configascode\local\policy_export;

/**
 * Factors, log stores, filters and repositories: the four types whose state core does not keep as 1 or 0.
 *
 * Each case first asserts the core fact the fixture relies on, so a change of core reddens the test instead of turning it
 * into another case.
 */
#[CoversClass(presetshelper::class)]
#[CoversClass(policy_export::class)]
#[CoversClass(plugin_allowlist::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class plugin_states_export_db_test extends advanced_testcase {
    /**
     * A preset holding only the given PLUGINS body.
     *
     * @param string $plugins The children of PLUGINS.
     * @return string
     */
    private static function preset(string $plugins): string {
        return '<?xml version="1.0"?><PRESET><NAME>current site settings</NAME><ADMIN_SETTINGS><NONE><SETTINGS>'
            . '<FORCELOGIN>1</FORCELOGIN></SETTINGS></NONE></ADMIN_SETTINGS><PLUGINS>' . $plugins . '</PLUGINS></PRESET>';
    }

    /**
     * The site's own export writes the real state of factors and log stores, which core's per-plugin state reads as 0 for
     * every one of them: an enabled factor and an enabled log store stay out of the denylist, a disabled one of each is in.
     */
    public function test_site_source_denies_only_disabled_factors_and_log_stores(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enabled', 1, 'factor_totp');
        set_config('enabled', 0, 'factor_email');
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        // Core reads every factor and every log store as disabled, enabled or not.
        $this->assertTrue(\tool_mfa\plugininfo\factor::get_factor('totp')->is_enabled());
        $this->assertSame(0, \tool_mfa\plugininfo\factor::get_enabled_plugin('totp'));
        $this->assertSame(0, \tool_log\plugininfo\logstore::get_enabled_plugin('standard'));

        $source = policy_export::site_settings_source();
        $denylist = $source->get_denylist();

        $this->assertNotContains('factor_totp', $denylist);
        $this->assertContains('factor_email', $denylist);
        $this->assertNotContains('logstore_standard', $denylist);
        $this->assertContains('logstore_database', $denylist);
        $this->assertSame([], $source->get_plugin_state_notices());

        $policy = policy_export::generate_from($source, 'stage')['content'];
        $this->assertStringNotContainsString("\$denylist[] = 'factor_totp';", $policy);
        $this->assertStringContainsString("\$denylist[] = 'factor_email';", $policy);
    }

    /**
     * A filter is disabled only at TEXTFILTER_DISABLED, a repository only at REPOSITORY_DISABLED: a filter that is off but
     * available and a repository that is enabled but hidden stay out of the denylist, from the site and from a preset.
     */
    public function test_filters_and_repositories_are_denied_by_their_own_disabled_state(): void {
        global $CFG;
        require_once($CFG->libdir . '/filterlib.php');
        require_once($CFG->dirroot . '/repository/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        filter_set_global_state('multilang', TEXTFILTER_OFF);
        filter_set_global_state('emoticon', TEXTFILTER_DISABLED);
        \core\plugininfo\repository::enable_plugin('wikimedia', \core\plugininfo\repository::REPOSITORY_OFF);
        \core\plugininfo\repository::enable_plugin('url', \core\plugininfo\repository::REPOSITORY_DISABLED);
        $this->assertSame(TEXTFILTER_OFF, \core\plugininfo\filter::get_enabled_plugin('multilang'));
        $this->assertSame(TEXTFILTER_DISABLED, \core\plugininfo\filter::get_enabled_plugin('emoticon'));
        $this->assertSame(0, \core\plugininfo\repository::get_enabled_plugin('wikimedia'));
        $this->assertSame(-1, \core\plugininfo\repository::get_enabled_plugin('url'));

        $site = policy_export::site_settings_source()->get_denylist();
        $preset = presetshelper::from_xml(self::preset('<FILTER><MULTILANG>-1</MULTILANG><EMOTICON>-9999</EMOTICON>'
            . '<URLTOLINK>0</URLTOLINK></FILTER><REPOSITORY><WIKIMEDIA>0</WIKIMEDIA><URL>-1</URL></REPOSITORY>'), 'x.xml')
            ->get_denylist();

        foreach (['site' => $site, 'preset' => $preset] as $case => $denylist) {
            $this->assertContains('filter_emoticon', $denylist, $case);
            $this->assertNotContains('filter_multilang', $denylist, $case);
            $this->assertContains('repository_url', $denylist, $case);
            $this->assertNotContains('repository_wikimedia', $denylist, $case);
        }
        $this->assertNotContains('filter_urltolink', $preset);
    }

    /**
     * A preset core made (stored, uploaded or converted on the command line) writes 0 for every factor and log store, so
     * those two types are left out of the denylist with a notice, in the converter's messages, the export table's and the
     * command's output; another type in the same preset is denied. Naming the source like the site's own export, or
     * holding its name in the XML, trusts nothing.
     */
    public function test_a_core_preset_leaves_factors_and_log_stores_out_with_a_notice(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enabled', 1, 'factor_totp');
        $xml = self::preset('<FACTOR><TOTP>0</TOTP><EMAIL>0</EMAIL></FACTOR><LOGSTORE><STANDARD>0</STANDARD></LOGSTORE>'
            . '<MOD><FEEDBACK>0</FEEDBACK></MOD>');
        $notices = [
            presetshelper::plugin_state_message('factor'),
            presetshelper::plugin_state_message('logstore'),
        ];

        $helper = presetshelper::from_xml($xml, 'current-site-settings.xml');
        $policy = $helper->get_policy_content();
        $this->assertSame(['mod_feedback'], $helper->get_denylist());
        $this->assertStringNotContainsString("'factor_", $policy);
        $this->assertStringNotContainsString("'logstore_", $policy);
        $this->assertStringContainsString("\$denylist[] = 'mod_feedback';", $policy);
        $this->assertSame($notices, array_values(array_intersect($helper->get_messages(), $notices)));

        $table = export_table::from_source($xml, 'stored.xml', 'prod')->get_table();
        $this->assertSame($notices, array_values(array_intersect($table['messages'], $notices)));
        $keys = array_merge(...array_map(fn(array $section): array => array_column($section['rows'], 'key'), $table['sections']));
        $this->assertContains('d:mod_feedback', $keys);
        $this->assertNotContains('d:factor_totp', $keys);
        $this->assertNotContains('d:logstore_standard', $keys);

        $directory = make_request_directory();
        file_put_contents($directory . '/core.xml', $xml);
        $result = (new preset_converter($directory . '/core.xml', 'prod', $directory . '/prod.php'))->convert();
        $this->assertTrue($result['success']);
        $this->assertSame($notices, array_values(array_intersect($result['skipped'], $notices)));
        $this->assertStringNotContainsString("'factor_", file_get_contents($directory . '/prod.php'));
    }
}
