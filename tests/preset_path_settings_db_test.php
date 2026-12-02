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
 * The converter refuses every setting core's admin tree types as a file, a program or a directory.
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
 * Path settings read from the admin tree this site builds, each refused beside an ordinary setting that converts.
 */
#[CoversClass(presetshelper::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class preset_path_settings_db_test extends advanced_testcase {
    /**
     * Every admin setting of the full tree whose class is admin_setting_configfile or a subclass of it
     * (admin_setting_configexecutable, admin_setting_configdirectory), as [plugin, name].
     *
     * @param array $children Children of an admin category.
     * @return array
     */
    private static function path_settings(array $children): array {
        $found = [];
        foreach ($children as $child) {
            if ($child instanceof \admin_category) {
                $found = array_merge($found, self::path_settings($child->children));
            } else if ($child instanceof \admin_settingpage) {
                foreach ($child->settings as $setting) {
                    if ($setting instanceof \admin_setting_configfile) {
                        $plugin = ($setting->plugin === '' || $setting->plugin === null) ? 'none' : $setting->plugin;
                        $found[] = [$plugin, $setting->name];
                    }
                }
            }
        }
        return $found;
    }

    /**
     * Every admin setting of the full tree, by 'plugin/name', with its class.
     *
     * @param array $children Children of an admin category.
     * @return array<string, string>
     */
    private static function setting_classes(array $children): array {
        $found = [];
        foreach ($children as $child) {
            if ($child instanceof \admin_category) {
                $found += self::setting_classes($child->children);
            } else if ($child instanceof \admin_settingpage) {
                foreach ($child->settings as $setting) {
                    $plugin = ($setting->plugin === '' || $setting->plugin === null) ? 'none' : $setting->plugin;
                    $found[$plugin . '/' . $setting->name] = get_class($setting);
                }
            }
        }
        return $found;
    }

    /**
     * The settings the real tree lists with a text class and a path-like name (the clamav socket, the solr TLS
     * files) are refused; the convenient fact, that the tree does not type them as files, is asserted first.
     */
    public function test_path_like_text_settings_of_the_real_tree_are_refused(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $classes = self::setting_classes(admin_get_root(true, true)->children);
        $this->assertArrayHasKey('antivirus_clamav/pathtounixsocket', $classes);
        $candidates = ['antivirus_clamav/pathtounixsocket', 'search_solr/ssl_cert', 'search_solr/ssl_key',
            'search_solr/ssl_cainfo', 'search_solr/ssl_capath', 'search_solr/alternatessl_capath'];
        $found = array_values(array_filter($candidates, fn($key) => isset($classes[$key])));
        foreach ($found as $key) {
            $this->assertFalse(is_a($classes[$key], \admin_setting_configfile::class, true), $key);
        }

        $xml = '<NONE><SETTINGS><enablebadges>1</enablebadges></SETTINGS></NONE>';
        foreach ($found as $key) {
            [$plugin, $name] = explode('/', $key);
            $xml .= '<' . strtoupper($plugin) . '><SETTINGS><' . $name . '>/bin/sh</' . $name . '></SETTINGS></'
                . strtoupper($plugin) . '>';
        }
        $path = make_request_directory() . '/preset.xml';
        file_put_contents($path, '<?xml version="1.0"?><PRESET><ADMIN_SETTINGS>' . $xml . '</ADMIN_SETTINGS></PRESET>');
        $helper = new presetshelper($path);

        $policy = $helper->get_policy_content();

        $this->assertStringNotContainsString('/bin/sh', $policy);
        $this->assertStringContainsString('$CFG->enablebadges = 1;', $policy);
        $this->assertCount(count($found), $helper->get_messages());
    }

    /**
     * Every file, program and directory setting core and the installed plugins declare is left out of a policy with
     * a message, decided by its class; the core executables the audit names are among them; an ordinary setting
     * in the same preset converts.
     */
    public function test_every_path_setting_of_the_admin_tree_is_refused(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $settings = self::path_settings(admin_get_root(true, true)->children);
        $names = array_map(fn($s) => $s[0] . '/' . $s[1], $settings);
        $executables = ['none/pathtophp', 'none/pathtodu', 'none/aspellpath', 'none/pathtodot', 'none/pathtogs',
            'none/pathtopdftoppm', 'none/pathtopython', 'antivirus_clamav/pathtoclam'];
        foreach ($executables as $expected) {
            $this->assertContains($expected, $names);
        }

        $byplugin = [];
        foreach ($settings as [$plugin, $name]) {
            $byplugin[$plugin][] = $name;
        }
        $xml = '';
        foreach ($byplugin as $plugin => $pluginsettings) {
            $element = strtoupper(str_replace('/', '__', $plugin));
            $body = $plugin === 'none' ? '<enablebadges>1</enablebadges>' : '';
            foreach ($pluginsettings as $name) {
                $body .= "<{$name}>/bin/sh</{$name}>";
            }
            $xml .= "<{$element}><SETTINGS>{$body}</SETTINGS></{$element}>";
        }
        $path = make_request_directory() . '/preset.xml';
        file_put_contents($path, '<?xml version="1.0"?><PRESET><ADMIN_SETTINGS>' . $xml . '</ADMIN_SETTINGS></PRESET>');
        $helper = new presetshelper($path);

        $policy = $helper->get_policy_content();

        $this->assertStringNotContainsString('/bin/sh', $policy);
        $this->assertStringContainsString('$CFG->enablebadges = 1;', $policy);
        $this->assertCount(count($settings), $helper->get_messages());
    }
}
