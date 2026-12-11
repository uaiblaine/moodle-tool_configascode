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

/**
 * The settings stored beside a setting, which the administration does not list on their own.
 *
 * The minutes of a time of day, and a setting's flags: the checkboxes core draws next to it (locked, advanced,
 * required, enabled, or one a plugin adds) and the grade aggregation's own. Each is a row of config or config_plugins,
 * so a forced policy holds it as it holds any setting. None can be an initial value: core gives a flag its default
 * from the code ({@see \admin_setting::write_setting_flags()}) and reads a custom default of a time of day only under
 * the hour's name.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class companion_settings {
    /**
     * The settings stored beside a setting.
     *
     * @param \admin_setting $setting The setting.
     * @return array By the companion's own name, in the same plugin: 'label' (?string, a flag's own label, plain text),
     *     'default' (?string, '1' or '0' for a flag, null for minutes) and 'flag' (bool).
     */
    public static function of(\admin_setting $setting): array {
        $companions = [];
        if ($setting instanceof \admin_setting_configtime) {
            $companions[$setting->name2] = ['label' => null, 'default' => null, 'flag' => false];
        }
        if ($setting instanceof \admin_setting_gradecat_combo) {
            $default = (array)$setting->defaultsetting;
            $companions[$setting->name . '_flag'] = self::flag(get_string('force'), !empty($default['forced']));
        }
        // Core has no public list of a setting's flags.
        foreach ((new \ReflectionProperty(\core_admin\setting::class, 'flags'))->getValue($setting) as $flag) {
            // Core neither draws nor saves a disabled one.
            if ($flag->is_enabled()) {
                $companions[$setting->name . '_' . $flag->get_shortname()]
                    = self::flag((string)$flag->get_displayname(), (bool)$flag->get_default());
            }
        }
        return $companions;
    }

    /**
     * What {@see self::of()} says of a flag.
     *
     * @param string $label The flag's label.
     * @param bool $default Whether the code ticks it.
     * @return array
     */
    private static function flag(string $label, bool $default): array {
        return ['label' => $label, 'default' => $default ? '1' : '0', 'flag' => true];
    }
}
