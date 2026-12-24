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
 * The converter leaves out every setting core's admin tree types as a password.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Password settings read from the admin tree this site builds, each left out beside an ordinary setting that converts.
 */
#[CoversClass(presetshelper::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class preset_secret_settings_db_test extends advanced_testcase {
    /**
     * Writes a preset of the given ADMIN_SETTINGS body and returns its path.
     *
     * @param string $xml The ADMIN_SETTINGS children.
     * @return string
     */
    private static function preset(string $xml): string {
        $path = make_request_directory() . '/preset.xml';
        file_put_contents($path, '<?xml version="1.0"?><PRESET><ADMIN_SETTINGS>' . $xml . '</ADMIN_SETTINGS></PRESET>');
        return $path;
    }

    /**
     * Every admin setting of the full tree whose class is a password class, as [plugin, name].
     *
     * @param array $children Children of an admin category.
     * @return array
     */
    private static function password_settings(array $children): array {
        $found = [];
        foreach ($children as $child) {
            if ($child instanceof \admin_category) {
                $found = array_merge($found, self::password_settings($child->children));
            } else if ($child instanceof \admin_settingpage) {
                foreach ($child->settings as $setting) {
                    if (
                        $setting instanceof \admin_setting_configpasswordunmask
                        || $setting instanceof \admin_setting_encryptedpassword
                    ) {
                        $plugin = ($setting->plugin === '' || $setting->plugin === null) ? 'none' : $setting->plugin;
                        $found[] = [$plugin, strtolower($setting->name)];
                    }
                }
            }
        }
        return $found;
    }

    /**
     * Every password setting core and the installed plugins declare is left out of a policy with a message; an
     * ordinary setting in the same preset converts.
     */
    public function test_every_password_setting_of_the_admin_tree_is_left_out(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $settings = self::password_settings(admin_get_root(true, true)->children);
        $this->assertContains(['none', 'smtppass'], $settings);

        $byplugin = [];
        foreach ($settings as [$plugin, $name]) {
            $byplugin[$plugin][$name] = true;
        }
        $xml = '';
        $count = 0;
        foreach ($byplugin as $plugin => $names) {
            $element = strtoupper(str_replace('/', '__', $plugin));
            $body = $plugin === 'none' ? '<enablebadges>1</enablebadges>' : '';
            foreach (array_keys($names) as $name) {
                $body .= "<{$name}>hunter2</{$name}>";
                $count++;
            }
            $xml .= "<{$element}><SETTINGS>{$body}</SETTINGS></{$element}>";
        }
        $helper = new presetshelper(self::preset($xml));

        $policy = $helper->get_policy_content();

        $this->assertStringNotContainsString('hunter2', $policy);
        $this->assertStringContainsString('$CFG->enablebadges = 1;', $policy);
        $this->assertCount($count, array_filter($helper->get_messages(), fn($m) => str_contains($m, 'it holds a secret')));
    }

    /**
     * A plugin password setting with a mixed-case name and no secret word is found by its class although the
     * converter lower-cases the preset's name; the text setting declared the same way converts.
     */
    public function test_mixed_case_password_setting_is_found_by_its_class(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $root = admin_get_root(true, true);
        $page = new \admin_settingpage('tool_configascode_secretprobe', 'Probe');
        $page->add(new \admin_setting_configpasswordunmask('local_x/ClientCode', 'Code', '', ''));
        $page->add(new \admin_setting_configtext('local_x/DisplayName', 'Name', '', ''));
        $root->add('root', $page);
        $helper = new presetshelper(self::preset('<LOCAL_X><SETTINGS><clientcode>hunter2</clientcode>'
            . '<displayname>x</displayname></SETTINGS></LOCAL_X>'));

        $policy = $helper->get_policy_content();

        $this->assertStringNotContainsString('hunter2', $policy);
        $this->assertStringContainsString("['local_x']['displayname'] = 'x';", $policy);
    }

    /**
     * Core settings whose name the synchronisation's wider pattern takes for a secret and that hold none, reviewed one by
     * one, as 'plugin/name'.
     */
    private const REVIEWED_NAMES = [
        'none/forgottenpasswordurl',
        'none/enableforgotpasswordrecaptcha',
        'none/loginpasswordtoggle',
        'none/bigbluebuttonbn_disableprivatechat_default',
        'none/bigbluebuttonbn_disableprivatechat_editable',
        'none/passwordpolicy',
        'none/minpasswordlength',
        'none/minpassworddigits',
        'none/minpasswordlower',
        'none/minpasswordupper',
        'none/minpasswordnonalphanum',
        'none/passwordpolicycheckonlogin',
        'none/passwordreuselimit',
        'none/passwordchangelogout',
        'none/groupenrolmentkeypolicy',
        'auth_db/changepasswordurl',
        'auth_db/passtype',
        'auth_ldap/changepasswordurl',
        'auth_ldap/ldapforcepasswordchange',
        'auth_ldap/passtype',
        'auth_ldap/passwordexpire',
        'auth_ldap/preventpassindb',
        'auth_shibboleth/changepasswordurl',
        'cachestore_redis/test_encryption',
        'enrol_guest/usepasswordpolicy',
        'enrol_self/groupkey',
        'enrol_self/usepasswordpolicy',
        'factor_capability/adminpasses',
        'quizaccess_seb/quizpasswordrequired',
        'tool_mobile/qrkeyttl',
    ];

    /**
     * Every setting of the admin tree that belongs to core, as [plugin, name] in lower case.
     *
     * A plugin core does not ship is left out: its names are its author's, and a site may have any.
     *
     * @param array $children Children of an admin category.
     * @return array
     */
    private static function core_settings(array $children): array {
        $found = [];
        foreach ($children as $child) {
            if ($child instanceof \admin_category) {
                $found = array_merge($found, self::core_settings($child->children));
            } else if ($child instanceof \admin_settingpage) {
                foreach ($child->settings as $setting) {
                    $plugin = strtolower((string)$setting->plugin);
                    [$type, $name] = \core_component::normalize_component($plugin);
                    $standard = $type === 'core' ? [$name] : (\core_plugin_manager::standard_plugins_list($type) ?: []);
                    if ($plugin === '' || in_array($name, $standard, true)) {
                        $found[] = [$plugin === '' ? 'none' : $plugin, strtolower($setting->name)];
                    }
                }
            }
        }
        return $found;
    }

    /**
     * No core setting the synchronisation calls a secret by its name passes the converter's narrower rule, except the
     * reviewed ones: a credential a later version of core adds as plain text fails here until somebody decides on it.
     */
    public function test_every_core_name_the_sync_calls_secret_is_refused_or_reviewed(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $settings = self::core_settings(admin_get_root(true, true)->children);
        $helper = new presetshelper('unused.xml');

        $passed = [];
        $refused = [];
        foreach ($settings as [$plugin, $name]) {
            if (!policy_sync::is_secret_name($name)) {
                continue;
            }
            if ($helper->classify($plugin, $name, 'abc')['refusal'] === null) {
                $passed[] = $plugin . '/' . $name;
            } else {
                $refused[] = $plugin . '/' . $name;
            }
        }

        $this->assertSame([], array_values(array_diff($passed, self::REVIEWED_NAMES)));
        // The walk reached the tree: known secrets of it are among the refused, a reviewed name among the passed.
        $this->assertContains('none/smtppass', $refused);
        $this->assertContains('none/geoipmaxmindlicensekey', $refused);
        $this->assertContains('none/passwordpolicy', $passed);
    }
}
