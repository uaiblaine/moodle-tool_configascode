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

use moodle_exception;
use tool_configascode\helper;
use tool_configascode\plugin_allowlist;
use tool_configascode\preset_converter;
use tool_configascode\presetshelper;

/**
 * Builds a policy file from a site admin preset for the export page, without writing it anywhere.
 *
 * The page's twin of cli/convertpresets.php: both hand the preset to {@see presetshelper}, which decides what a
 * policy may hold. The CLI writes the file into policy/; the page only returns its text, to be previewed or
 * downloaded, since policy files are code deployed with the plugin to every node and the web server never
 * writes under dirroot.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class policy_export {
    /**
     * The site admin presets stored on this site, by id, sorted by name.
     *
     * @return array<int, string> Preset names (plain text) by preset id.
     */
    public static function preset_options(): array {
        global $DB;
        $options = [];
        foreach ($DB->get_records('adminpresets', null, 'name ASC, id ASC', 'id, name') as $preset) {
            $options[(int)$preset->id] = format_string($preset->name, true, ['escape' => false]);
        }
        return $options;
    }

    /**
     * The XML of a stored preset, as Site admin presets downloads it.
     *
     * @param int $presetid Id of a row of adminpresets.
     * @return array{0: string, 1: string} The XML and the preset's name.
     * @throws moodle_exception When the preset does not exist.
     */
    public static function preset_xml(int $presetid): array {
        global $DB;
        $name = $DB->get_field('adminpresets', 'name', ['id' => $presetid], MUST_EXIST);
        self::load_xml_writer();
        [$xml] = (new \core_adminpresets\manager())->download_preset($presetid);
        return [$xml, (string)$name];
    }

    /**
     * The XML of a preset holding every setting of this site now, written nowhere.
     *
     * What Site admin presets stores when it creates a preset from the current settings
     * ({@see \core_adminpresets\manager::export_preset()}) and then downloads, built in memory: every setting the admin
     * tree lists, with its value and attributes; and the enabled state of the plugins whose type can be disabled. Core's
     * export also lists the plugins of types that cannot be disabled, as disabled, which the converter would turn into
     * denylist entries for every local and admin tool plugin.
     *
     * A setting {@see presetshelper::is_secret()} judges a secret is written without its value, and named in the third
     * element, so the converter refuses it as a secret: no secret is ever serialised. Factors and log stores are written
     * with their real state, 1 or 0, as {@see plugin_allowlist::is_enabled()} reads it (core's per-plugin state reads 0 for
     * every one of them); filters and repositories with core's own codes, which the converter reads per type.
     *
     * @return array{0: string, 1: string, 2: string[]} The XML, the name the policy's docblock cites and the 'plugin/name'
     *     of the settings whose value was withheld.
     */
    public static function site_settings_xml(): array {
        self::load_xml_writer();
        $rules = new presetshelper('');
        $withheld = [];

        $output = new \memory_xml_output();
        $writer = new \xml_writer($output);
        $writer->start();
        $writer->begin_tag('PRESET');
        $writer->full_tag('NAME', 'current site settings');

        $writer->begin_tag('ADMIN_SETTINGS');
        self::load_select_choices(admin_get_root(false, true)->children);
        foreach ((new \core_adminpresets\manager())->get_site_settings() as $plugin => $settings) {
            $tag = str_replace('/', '__', strtoupper($plugin));
            $writer->begin_tag($tag);
            $writer->begin_tag('SETTINGS');
            foreach ($settings as $name => $setting) {
                $key = strtolower($plugin) . '/' . strtolower($name);
                $value = (string)$setting->get_value();
                $attributes = self::attributes($plugin, $setting, $rules);
                if ($rules->is_secret(strtolower($plugin), strtolower($name), $value)) {
                    $withheld[] = $key;
                    $value = '';
                }
                $writer->full_tag(strtoupper($name), $value, $attributes);
            }
            $writer->end_tag('SETTINGS');
            $writer->end_tag($tag);
        }
        $writer->end_tag('ADMIN_SETTINGS');

        $writer->begin_tag('PLUGINS');
        $pluginmanager = \core_plugin_manager::instance();
        foreach (array_keys($pluginmanager->get_plugin_types()) as $type) {
            $class = \core_plugin_manager::resolve_plugininfo_class($type);
            $plugins = $pluginmanager->get_present_plugins($type);
            if (!$plugins || !$class::plugintype_supports_disabling()) {
                continue;
            }
            $writer->begin_tag(strtoupper($type));
            foreach (array_keys($plugins) as $name) {
                $state = in_array($type, ['factor', 'logstore'], true)
                    ? (int)plugin_allowlist::is_enabled($type, $name) : $class::get_enabled_plugin($name);
                $writer->full_tag(strtoupper($name), $state);
            }
            $writer->end_tag(strtoupper($type));
        }
        $writer->end_tag('PLUGINS');

        $writer->end_tag('PRESET');
        $writer->stop();
        return [$output->get_allcontents(), 'current-site-settings.xml', $withheld];
    }

    /**
     * The site's own settings as the source of a conversion: the one source whose factor and log store states the
     * converter believes, and whose withheld secrets it refuses.
     *
     * @return presetshelper
     */
    public static function site_settings_source(): presetshelper {
        [$xml, $name, $withheld] = self::site_settings_xml();
        return presetshelper::from_site_settings($xml, $name, $withheld);
    }

    /**
     * The attributes of a setting's element: core's, with everything stored beside the setting
     * ({@see companion_settings}) as the table holds it.
     *
     * Core's preset reader writes only some flags (not a select's lock, nor those a plugin adds to a plain setting), and
     * its reader of a time of day
     * ({@see \core_adminpresets\local\setting\adminpresets_admin_setting_configtime}) puts the default in place of
     * minutes that are no multiple of five, which a policy would then force.
     *
     * An attribute that holds a secret by the converter's rule is left out, as a setting's value is.
     *
     * @param string $plugin Plugin name, 'none' for core.
     * @param \core_adminpresets\local\setting\adminpresets_setting $setting The setting as core's reader holds it.
     * @param presetshelper $rules The rules that judge a secret.
     * @return array Values by attribute name.
     */
    private static function attributes(
        string $plugin,
        \core_adminpresets\local\setting\adminpresets_setting $setting,
        presetshelper $rules
    ): array {
        global $DB;
        $attributes = $setting->get_attributes_values() ?: [];
        foreach (array_keys(companion_settings::of($setting->get_settingdata())) as $name) {
            // Read from the table, as the setting's own value was.
            $stored = ($plugin === 'none')
                ? $DB->get_field('config', 'value', ['name' => $name])
                : $DB->get_field('config_plugins', 'value', ['plugin' => $plugin, 'name' => $name]);
            if ($stored !== false) {
                $attributes[$name] = $stored;
            }
        }
        return array_filter(
            $attributes,
            fn($value, $name): bool => !$rules->is_secret(strtolower($plugin), strtolower((string)$name), (string)$value),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Loads the choices of every select setting of the admin tree, as its settings page does before showing it.
     *
     * Core's preset reader ({@see \core_adminpresets\local\setting\adminpresets_admin_setting_configmultiselect})
     * reads the choices of a multiple select without loading them, and a setting whose choices load on demand
     * (load_choices()) would hold null there and stop the whole export with a TypeError.
     *
     * @param array $children Children of an admin category, from the full tree get_site_settings() reads.
     * @return void
     */
    private static function load_select_choices(array $children): void {
        foreach ($children as $child) {
            if ($child instanceof \admin_category) {
                self::load_select_choices($child->children);
            } else if ($child instanceof \admin_settingpage) {
                foreach ((array)$child->settings as $setting) {
                    if ($setting instanceof \admin_setting_configselect) {
                        $setting->load_choices();
                    }
                }
            }
        }
    }

    /**
     * Loads the XML writer core's preset download uses, as tool_admin_presets' export action loads it.
     *
     * @return void
     */
    private static function load_xml_writer(): void {
        global $CFG;
        require_once($CFG->dirroot . '/backup/util/xml/xml_writer.class.php');
        require_once($CFG->dirroot . '/backup/util/xml/output/xml_output.class.php');
        require_once($CFG->dirroot . '/backup/util/xml/output/memory_xml_output.class.php');
    }

    /**
     * Whether a name can be given to the policy to export.
     *
     * The rule of the CLI's --env, {@see preset_converter::environment_option_error()}: not empty and not a value that
     * only normalises to 'default' because it is malformed or unsafe ('common' among them, since
     * {@see helper::normalise_environment()} maps it to 'default').
     *
     * @param string $environment The environment name typed by the administrator.
     * @return bool
     */
    public static function is_valid_environment(string $environment): bool {
        return preset_converter::environment_option_error($environment) === null;
    }

    /**
     * Converts preset XML into the text of a policy file.
     *
     * @param string $xml The preset XML.
     * @param string $sourcename Name of the source (preset or uploaded file), cited in the policy's docblock.
     * @param string $environment Environment the policy is for; names the file.
     * @return array{content: string, filename: string, environment: string, messages: string[]} The policy text,
     *     its file name (<environment>.php), the normalised environment and what the conversion left out or
     *     asks to review.
     * @throws moodle_exception When the environment is invalid, or the preset or the generated policy is refused.
     */
    public static function generate(string $xml, string $sourcename, string $environment): array {
        return self::generate_from(presetshelper::from_xml($xml, $sourcename), $environment);
    }

    /**
     * Converts a source into the text of a policy file: a preset's XML, or the site's own settings
     * ({@see self::site_settings_source()}).
     *
     * @param presetshelper $source The source, with the rules.
     * @param string $environment Environment the policy is for; names the file.
     * @return array As {@see self::generate()}.
     * @throws moodle_exception When the environment is invalid, or the preset or the generated policy is refused.
     */
    public static function generate_from(presetshelper $source, string $environment): array {
        if (!self::is_valid_environment($environment)) {
            throw new moodle_exception('export_invalidenvironment', 'tool_configascode');
        }
        $environment = helper::normalise_environment($environment);

        $content = $source->get_policy_content();

        return [
            'content' => $content,
            'filename' => $environment . '.php',
            'environment' => $environment,
            'messages' => $source->get_messages(),
        ];
    }
}
