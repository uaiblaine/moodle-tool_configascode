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
use tool_configascode\presetshelper;

/**
 * The site's own settings are judged for secrets before their XML is built, so no secret value is ever serialised.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(policy_export::class)]
#[CoversClass(export_table::class)]
#[CoversClass(presetshelper::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class site_settings_secrets_test extends advanced_testcase {
    /**
     * With core's list of sensible settings emptied, a core password, a plugin setting the admin tree types as a password
     * under a name no pattern catches and a text setting whose value is an address with a password never reach the XML;
     * the table and the policy still list the three as refused for holding a secret, the third though its XML holds no
     * value left to judge. The control, an ordinary setting of the same plugin, is in the XML with its value.
     */
    public function test_site_settings_never_serialise_a_secret(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('sensiblesettings', '', 'adminpresets');
        set_config('smtppass', 'Hunter2-smtp');
        set_config('clientcode', 'Hunter2-probe', 'local_x');
        set_config('displayname', 'Visible-name', 'local_x');
        set_config('feedurl', 'https://u:Hunter2-url@host.test/x', 'local_x');
        $page = new \admin_settingpage('tool_configascode_secretprobe', 'Probe');
        $page->add(new \admin_setting_configpasswordunmask('local_x/clientcode', 'Code', '', ''));
        $page->add(new \admin_setting_configtext('local_x/displayname', 'Name', '', ''));
        $page->add(new \admin_setting_configtext('local_x/feedurl', 'Feed', '', ''));
        admin_get_root(true, true)->add('root', $page);
        // The probe's name is one no secret pattern catches: only its class says it is a password.
        $this->assertSame([], array_filter(
            explode(',', (string)get_config('adminpresets', 'sensiblesettings')),
            fn(string $entry): bool => trim($entry) !== ''
        ));

        [$xml] = policy_export::site_settings_xml();
        $this->assertStringNotContainsString('Hunter2-smtp', $xml);
        $this->assertStringNotContainsString('Hunter2-probe', $xml);
        $this->assertStringNotContainsString('Hunter2-url', $xml);
        $this->assertStringContainsString('Visible-name', $xml);

        $table = export_table::from_rules(policy_export::site_settings_source(), 'prod')->get_table();
        $rows = [];
        foreach ($table['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                $rows[$row['key']] = $row;
            }
        }
        foreach (['s:none/smtppass', 's:local_x/clientcode', 's:local_x/feedurl'] as $key) {
            $this->assertSame(presetshelper::REFUSAL_SECRET, $rows[$key]['refusal'] ?? null, $key);
            $this->assertNull($rows[$key]['value'], $key);
        }
        $this->assertNull($rows['s:local_x/displayname']['refusal']);
        $this->assertSame('Visible-name', $rows['s:local_x/displayname']['value']['text']);

        $result = policy_export::generate_from(policy_export::site_settings_source(), 'stage');
        $this->assertStringNotContainsString('Hunter2', $result['content']);
        $this->assertStringNotContainsString("['local_x']['feedurl']", $result['content']);
        $this->assertStringContainsString("['local_x']['displayname'] = 'Visible-name';", $result['content']);
        $refusal = presetshelper::refusal_message(presetshelper::REFUSAL_SECRET, 'local_x', 'clientcode');
        $this->assertContains($refusal, $result['messages']);
    }

    /**
     * The licence key core downloads the MaxMind database with, a plain text setting on no list of sensitive ones, reaches
     * neither the XML nor the policy nor the initial file of the site's own settings; the account id beside it does.
     */
    public function test_site_export_leaves_the_maxmind_licence_key_out(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('geoipmaxmindlicensekey', 'Hunter2-maxmind');
        set_config('geoipmaxmindaccid', '424242');

        [$xml, , $withheld] = policy_export::site_settings_xml();
        $this->assertStringNotContainsString('Hunter2-maxmind', $xml);
        $this->assertStringContainsString('424242', $xml);
        $this->assertContains('none/geoipmaxmindlicensekey', $withheld);

        $result = policy_export::generate_from(policy_export::site_settings_source(), 'stage');
        $this->assertStringNotContainsString('Hunter2-maxmind', $result['content']);
        $this->assertStringContainsString('$CFG->geoipmaxmindaccid', $result['content']);
        $this->assertContains(
            presetshelper::refusal_message(presetshelper::REFUSAL_SECRET, 'none', 'geoipmaxmindlicensekey'),
            $result['messages']
        );
    }
}
