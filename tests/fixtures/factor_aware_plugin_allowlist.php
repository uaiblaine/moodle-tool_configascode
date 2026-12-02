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
 * The real plugin allowlist that reads multi-factor factors' state as the factors themselves report it.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

/**
 * The factor plugin type has no get_enabled_plugins(), so the real allowlist reads every factor as disabled and
 * never changes one; this double reads the real state, which is what the last-factor guard must hold against.
 */
class factor_aware_plugin_allowlist extends plugin_allowlist {
    /**
     * Whether a plugin is enabled; a factor by the factor's own answer.
     *
     * @param string $type The plugin type.
     * @param string $pluginname The plugin name.
     * @param string $plugininfoclass The plugin-info class name.
     * @return bool
     */
    protected static function is_plugin_enabled(string $type, string $pluginname, string $plugininfoclass): bool {
        if ($type === 'factor') {
            return in_array($pluginname, static::get_enabled_factor_names(), true);
        }
        return parent::is_plugin_enabled($type, $pluginname, $plugininfoclass);
    }
}
