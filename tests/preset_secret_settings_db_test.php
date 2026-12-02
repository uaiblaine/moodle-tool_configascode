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
}
