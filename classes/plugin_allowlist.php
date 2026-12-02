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
 * Plugin allowlist enforcement.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

use core_component;
use core_plugin_manager;

/**
 * Enforces the configured plugin allowlist and denylist.
 *
 * Only plugin types whose plugininfo class supports disabling are managed. A type named in the allowlist is
 * managed whole: its installed plugins not listed are disabled. The denylist always wins over the allowlist.
 * Neither list disables a plugin {@see self::protected_components()} names, and neither takes a wildcard for
 * a type that decides who can log in or call the site.
 */
class plugin_allowlist {
    /** The plugin configuration setting name. */
    public const ALLOWLIST_CONFIG_NAME = 'pluginallowlist';

    /** The plugin denylist configuration setting name. */
    public const DENYLIST_CONFIG_NAME = 'plugindenylist';

    /** Types whose 'type_*' entry would enable every plugin of them (auth_none, every web service protocol). */
    private const NO_WILDCARD_TYPES = ['auth', 'webservice'];

    /** @var callable Logger callback, defaulting to a no-op. */
    private static $logger = [self::class, 'null_logger'];

    /** @var array Components never disabled during the current enforce() call, by component name. */
    private static array $protected = [];

    /**
     * Set the logger callback used by this service.
     *
     * Passing null restores the default no-op logger.
     *
     * @param ?callable $logger
     * @return void
     */
    public static function set_logger(?callable $logger): void {
        self::$logger = $logger ?? [self::class, 'null_logger'];
    }

    /**
     * Parse a newline-delimited list of complete plugin component names.
     *
     * @param string $value The raw configuration value.
     * @return array<string, array<string, bool>> Allowed plugin names indexed by plugin type; a 'type_*' entry is stored as '*'.
     */
    public static function parse(string $value): array {
        [$allowlist] = self::parse_with_errors($value);
        return $allowlist;
    }

    /**
     * Parse a newline-delimited denylist of concrete plugin names.
     *
     * @param string $value The raw configuration value.
     * @return array<string, array<string, bool>> Denied plugin names indexed by plugin type.
     */
    public static function parse_denylist(string $value): array {
        [$denylist] = self::parse_denylist_with_errors($value);
        return $denylist;
    }

    /**
     * Enforce the configured plugin allowlist.
     *
     * @return array<string, int> Counts of changed, skipped and invalid entries.
     */
    public static function enforce(): array {
        $rawallowlist = get_config('tool_configascode', self::ALLOWLIST_CONFIG_NAME);
        [$allowlist, $invalidentries] = self::parse_with_errors((string)$rawallowlist);
        $rawdenylist = get_config('tool_configascode', self::DENYLIST_CONFIG_NAME);
        [$denylist, $denyinvalidentries] = self::parse_denylist_with_errors((string)$rawdenylist);
        $summary = self::build_summary($invalidentries, $denyinvalidentries);

        foreach ($invalidentries as $entry) {
            self::log("Ignoring invalid plugin allowlist entry '{$entry}'.");
        }

        foreach ($denyinvalidentries as $entry) {
            self::log("Ignoring invalid plugin denylist entry '{$entry}'.");
        }

        $plugintypes = core_component::get_plugin_types();
        $pluginmanager = core_plugin_manager::instance();

        self::$protected = static::protected_components();
        try {
            foreach ($allowlist as $type => $allowedplugins) {
                $summary = self::enforce_allowlist_type(
                    $type,
                    $allowedplugins,
                    $denylist,
                    $plugintypes,
                    $pluginmanager,
                    $summary
                );
            }

            $summary = self::enforce_denylist_only_entries($denylist, $plugintypes, $pluginmanager, $summary);
        } finally {
            self::$protected = [];
        }

        self::log('Allowlist enforcement complete. Results: ');
        self::log('Enabled: ' . $summary['enabled'] . ', Disabled: ' . $summary['disabled']
            . ', Invalid: ' . $summary['invalid'] . ', Invalid denylist: ' . $summary['invaliddeny']
            . ', Skipped types: ' . $summary['skippedtypes']
            . ', Unknown plugins: ' . $summary['unknownplugins'] . ', Protected: ' . $summary['protected']
            . ', Errors: ' . $summary['errors']);
        return $summary;
    }

    /**
     * Build the initial summary for enforcement results.
     *
     * @param string[] $invalidentries Invalid allowlist entries.
     * @param string[] $denyinvalidentries Invalid denylist entries.
     * @return array<string, int>
     */
    private static function build_summary(array $invalidentries, array $denyinvalidentries): array {
        return [
            'enabled' => 0,
            'disabled' => 0,
            'invalid' => count($invalidentries),
            'invaliddeny' => count($denyinvalidentries),
            'skippedtypes' => 0,
            'unknownplugins' => 0,
            'protected' => 0,
            'errors' => 0,
        ];
    }

    /**
     * Components neither list may disable, whatever they say.
     *
     * auth_manual and auth_nologin (core keeps them enabled anyway); the authentication plugin of every site
     * administrator, so an allowlist cannot lock the administrators out (other enabled authentication plugins
     * stay manageable: protecting every enabled one would make an auth allowlist unable to disable anything);
     * every enabled log store, so neither list turns the audit trail off; this plugin; and, while multi-factor
     * authentication is on, the last enabled factor (decided at each attempt, see is_protected()).
     *
     * @return array Component names as keys.
     */
    protected static function protected_components(): array {
        $components = [
            'auth_manual' => true,
            'auth_nologin' => true,
            'tool_configascode' => true,
        ];
        foreach (get_admins() as $admin) {
            $components['auth_' . $admin->auth] = true;
        }
        foreach (static::get_enabled_logstores() as $store) {
            $components[$store] = true;
        }
        return $components;
    }

    /**
     * Whether a plugin is protected from being disabled in the current enforce() call.
     *
     * @param string $type The plugin type.
     * @param string $pluginname The plugin name.
     * @return bool
     */
    private static function is_protected(string $type, string $pluginname): bool {
        return isset(self::$protected[$type . '_' . $pluginname])
            || static::would_leave_no_mfa_factor($type, $pluginname);
    }

    /**
     * Whether disabling a plugin would leave multi-factor authentication switched on with no enabled factor.
     *
     * Read at each attempt, not once per run: a list that names every factor disables all of them but the
     * last one asked about, and every user would then be unable to pass the second step.
     *
     * @param string $type The plugin type.
     * @param string $pluginname The plugin name.
     * @return bool
     */
    private static function would_leave_no_mfa_factor(string $type, string $pluginname): bool {
        if ($type !== 'factor' || empty(get_config('tool_mfa', 'enabled'))) {
            return false;
        }
        return array_diff(static::get_enabled_factor_names(), [$pluginname]) === [];
    }

    /**
     * Names of the multi-factor authentication factors enabled now.
     *
     * @return string[]
     */
    protected static function get_enabled_factor_names(): array {
        return array_map(
            static fn($factor) => $factor->name,
            \tool_mfa\plugininfo\factor::get_enabled_factors()
        );
    }

    /**
     * Log stores enabled now, as tool_log keeps them: component names in the enabled_stores setting.
     *
     * @return string[]
     */
    protected static function get_enabled_logstores(): array {
        $stores = (string)get_config('tool_log', 'enabled_stores');
        return ($stores === '') ? [] : explode(',', $stores);
    }

    /**
     * Whether a plugin is enabled, read the way its type stores it.
     *
     * A filter that is off but available (TEXTFILTER_OFF) and a repository that is enabled but hidden
     * (REPOSITORY_OFF) count as enabled, as core's lists count them. Log stores are enabled through tool_log's
     * enabled_stores setting, which core's per-plugin state does not read.
     *
     * @param string $type The plugin type.
     * @param string $pluginname The plugin name.
     * @param string $plugininfoclass The plugin-info class name.
     * @return bool
     */
    protected static function is_plugin_enabled(string $type, string $pluginname, string $plugininfoclass): bool {
        global $CFG;
        require_once($CFG->libdir . '/filterlib.php');

        if ($type === 'logstore') {
            return in_array('logstore_' . $pluginname, static::get_enabled_logstores(), true);
        }
        $state = static::get_enabled_plugin($plugininfoclass, $pluginname);
        return match ($type) {
            'filter' => $state !== TEXTFILTER_DISABLED,
            'repository' => $state !== \core\plugininfo\repository::REPOSITORY_DISABLED,
            default => $state > 0,
        };
    }

    /**
     * Enables or disables a plugin with the state value its type expects.
     *
     * Filters take TEXTFILTER_ON or TEXTFILTER_DISABLED, repositories REPOSITORY_ON or REPOSITORY_DISABLED
     * (0 would mean enabled but hidden), log stores their component name; other types 1 or 0.
     *
     * @param string $type The plugin type.
     * @param string $pluginname The plugin name.
     * @param string $plugininfoclass The plugin-info class name.
     * @param bool $enabled The desired state.
     * @return bool Whether the state was changed.
     */
    protected static function set_plugin_enabled(
        string $type,
        string $pluginname,
        string $plugininfoclass,
        bool $enabled
    ): bool {
        global $CFG;
        require_once($CFG->libdir . '/filterlib.php');

        if ($type === 'logstore') {
            return static::enable_plugin($plugininfoclass, 'logstore_' . $pluginname, (int)$enabled);
        }
        $state = match ($type) {
            'filter' => $enabled ? TEXTFILTER_ON : TEXTFILTER_DISABLED,
            'repository' => $enabled
                ? \core\plugininfo\repository::REPOSITORY_ON
                : \core\plugininfo\repository::REPOSITORY_DISABLED,
            default => (int)$enabled,
        };
        return static::enable_plugin($plugininfoclass, $pluginname, $state);
    }

    /**
     * Apply allowlist logic for a specific plugin type.
     *
     * @param string $type The plugin type.
     * @param array $allowedplugins The allowed plugins for the type.
     * @param array $denylist The denylist indexed by type.
     * @param array $plugintypes The known plugin types.
     * @param core_plugin_manager $pluginmanager The plugin manager instance.
     * @param array $summary The current summary.
     * @return array
     */
    private static function enforce_allowlist_type(
        string $type,
        array $allowedplugins,
        array $denylist,
        array $plugintypes,
        core_plugin_manager $pluginmanager,
        array $summary
    ): array {
        $plugininfoclass = static::get_plugininfo_class($type);
        if (!static::plugin_type_supports_disabling($plugininfoclass)) {
            self::log("Skipping plugin type '{$type}' because it does not support disabling.");
            $summary['skippedtypes']++;
            return $summary;
        }

        $plugins = static::get_plugins($type, $plugintypes[$type], $plugininfoclass, $pluginmanager);
        $summary = self::record_unknown_allowlist_plugins($type, $allowedplugins, $plugins, $summary);

        foreach ($plugins as $pluginname => $plugin) {
            if (!self::is_plugin_change_candidate($plugin)) {
                continue;
            }

            $summary = self::apply_plugin_state_change(
                $type,
                $pluginname,
                $plugininfoclass,
                $allowedplugins,
                $denylist,
                $summary
            );
        }

        return $summary;
    }

    /**
     * Record unknown or unavailable allowlist entries for the given type.
     *
     * @param string $type The plugin type.
     * @param array $allowedplugins The allowed plugins for the type.
     * @param array $plugins The available plugins for the type.
     * @param array $summary The current summary.
     * @return array The updated summary.
     */
    private static function record_unknown_allowlist_plugins(
        string $type,
        array $allowedplugins,
        array $plugins,
        array $summary
    ): array {
        foreach (array_keys($allowedplugins) as $pluginname) {
            if ($pluginname === '*') {
                continue;
            }

            if (!isset($plugins[$pluginname]) || !$plugins[$pluginname]->is_installed_and_upgraded()) {
                self::log("Ignoring unknown or unavailable plugin '{$type}_{$pluginname}'.");
                $summary['unknownplugins']++;
            }
        }

        return $summary;
    }

    /**
     * Check whether a plugin can be considered for state changes.
     *
     * @param object $plugin The plugin instance.
     * @return bool Whether the plugin is eligible for enforcement.
     */
    private static function is_plugin_change_candidate(object $plugin): bool {
        return $plugin->rootdir && $plugin->is_installed_and_upgraded();
    }

    /**
     * Apply the desired state change for one plugin.
     *
     * @param string $type The plugin type.
     * @param string $pluginname The plugin name.
     * @param string $plugininfoclass The plugin info class.
     * @param array $allowedplugins The allowed plugins for the type.
     * @param array $denylist The denylist grouped by type.
     * @param array $summary The current summary.
     * @return array The updated summary.
     */
    protected static function apply_plugin_state_change(
        string $type,
        string $pluginname,
        string $plugininfoclass,
        array $allowedplugins,
        array $denylist,
        array $summary
    ): array {
        $desiredstate = self::resolve_desired_plugin_state($type, $pluginname, $allowedplugins, $denylist);
        if (static::is_plugin_enabled($type, $pluginname, $plugininfoclass) === (bool)$desiredstate) {
            return $summary;
        }
        if (!$desiredstate && self::is_protected($type, $pluginname)) {
            $summary['protected']++;
            self::log("Not disabling protected plugin '{$type}_{$pluginname}'.");
            return $summary;
        }

        try {
            if (static::set_plugin_enabled($type, $pluginname, $plugininfoclass, (bool)$desiredstate)) {
                $summary[$desiredstate ? 'enabled' : 'disabled']++;
                self::log(($desiredstate ? 'Enabled' : 'Disabled') . " plugin '{$type}_{$pluginname}'.");
            }
        } catch (\Throwable $exception) {
            $summary['errors']++;
            self::log("Unable to change plugin '{$type}_{$pluginname}': {$exception->getMessage()}");
        }

        return $summary;
    }

    /**
     * Resolve the desired state for a plugin based on the allowlist and denylist.
     *
     * @param string $type The plugin type.
     * @param string $pluginname The plugin name.
     * @param array $allowedplugins The allowed plugins for the type.
     * @param array $denylist The denylist grouped by type.
     * @return int The desired enabled state.
     */
    protected static function resolve_desired_plugin_state(
        string $type,
        string $pluginname,
        array $allowedplugins,
        array $denylist
    ): int {
        if (isset($denylist[$type][$pluginname])) {
            return 0;
        }

        return (isset($allowedplugins['*']) || isset($allowedplugins[$pluginname])) ? 1 : 0;
    }

    /**
     * Disable every denylisted plugin, including those of types the allowlist does not name.
     *
     * Plugins the allowlist pass has already disabled are left unchanged.
     *
     * @param array $denylist The denylist grouped by type.
     * @param array $plugintypes The known plugin types.
     * @param core_plugin_manager $pluginmanager The plugin manager instance.
     * @param array $summary The current summary.
     * @return array
     */
    private static function enforce_denylist_only_entries(
        array $denylist,
        array $plugintypes,
        core_plugin_manager $pluginmanager,
        array $summary
    ): array {
        foreach ($denylist as $type => $deniedplugins) {
            $summary = self::enforce_denylist_for_type(
                $type,
                $deniedplugins,
                $plugintypes,
                $pluginmanager,
                $summary
            );
        }

        return $summary;
    }

    /**
     * Apply the explicit denylist for a specific plugin type.
     *
     * @param string $type The plugin type.
     * @param array $deniedplugins The denied plugin names for the type.
     * @param array $plugintypes The known plugin types.
     * @param core_plugin_manager $pluginmanager The plugin manager instance.
     * @param array $summary The current summary.
     * @return array The updated summary.
     */
    private static function enforce_denylist_for_type(
        string $type,
        array $deniedplugins,
        array $plugintypes,
        core_plugin_manager $pluginmanager,
        array $summary
    ): array {
        $plugininfoclass = static::get_plugininfo_class($type);
        if (!static::plugin_type_supports_disabling($plugininfoclass)) {
            return $summary;
        }

        $plugins = static::get_plugins($type, $plugintypes[$type], $plugininfoclass, $pluginmanager);
        foreach (array_keys($deniedplugins) as $pluginname) {
            $summary = self::disable_denylisted_plugin(
                $type,
                $pluginname,
                $plugininfoclass,
                $plugins,
                $summary
            );
        }

        return $summary;
    }

    /**
     * Disable a single plugin that was explicitly denied.
     *
     * @param string $type The plugin type.
     * @param string $pluginname The plugin name.
     * @param string $plugininfoclass The plugin info class.
     * @param array $plugins The available plugins for the type.
     * @param array $summary The current summary.
     * @return array The updated summary.
     */
    private static function disable_denylisted_plugin(
        string $type,
        string $pluginname,
        string $plugininfoclass,
        array $plugins,
        array $summary
    ): array {
        if (!isset($plugins[$pluginname]) || !$plugins[$pluginname]->is_installed_and_upgraded()) {
            self::log("Ignoring unknown or unavailable plugin '{$type}_{$pluginname}'.");
            $summary['unknownplugins']++;
            return $summary;
        }

        if (!$plugins[$pluginname]->rootdir) {
            return $summary;
        }

        if (!static::is_plugin_enabled($type, $pluginname, $plugininfoclass)) {
            return $summary;
        }
        if (self::is_protected($type, $pluginname)) {
            $summary['protected']++;
            self::log("Not disabling protected plugin '{$type}_{$pluginname}'.");
            return $summary;
        }

        try {
            if (static::set_plugin_enabled($type, $pluginname, $plugininfoclass, false)) {
                $summary['disabled']++;
                self::log("Disabled plugin '{$type}_{$pluginname}' due to denylist override.");
            }
        } catch (\Throwable $exception) {
            $summary['errors']++;
            self::log("Unable to change plugin '{$type}_{$pluginname}': {$exception->getMessage()}");
        }

        return $summary;
    }

    /**
     * Resolve the plugin-info class for a plugin type.
     *
     * @param string $type The plugin type.
     * @return string The plugin-info class name.
     */
    protected static function get_plugininfo_class(string $type): string {
        return core_plugin_manager::resolve_plugininfo_class($type);
    }

    /**
     * Check whether a plugin-info class supports disabling plugins.
     *
     * @param string $plugininfoclass The plugin-info class name.
     * @return bool Whether the type supports disabling.
     */
    protected static function plugin_type_supports_disabling(string $plugininfoclass): bool {
        return $plugininfoclass::plugintype_supports_disabling();
    }

    /**
     * Get the plugins for a type through its plugin-info class.
     *
     * @param string $type The plugin type.
     * @param string $typerootdir The plugin type root directory.
     * @param string $plugininfoclass The plugin-info class name.
     * @param core_plugin_manager $pluginmanager The plugin manager instance.
     * @return array<string, \core\plugininfo\base> Plugins indexed by name.
     */
    protected static function get_plugins(
        string $type,
        string $typerootdir,
        string $plugininfoclass,
        core_plugin_manager $pluginmanager
    ): array {
        return $plugininfoclass::get_plugins($type, $typerootdir, $plugininfoclass, $pluginmanager);
    }

    /**
     * Get the current state of a plugin.
     *
     * @param string $plugininfoclass The plugin-info class name.
     * @param string $pluginname The plugin name.
     * @return int The plugin state: 1 or 0 for most types, but filters return TEXTFILTER_* and repositories REPOSITORY_*
     *     values; read it through is_plugin_enabled().
     */
    protected static function get_enabled_plugin(string $plugininfoclass, string $pluginname): int {
        return $plugininfoclass::get_enabled_plugin($pluginname);
    }

    /**
     * Change the enabled state of a plugin.
     *
     * @param string $plugininfoclass The plugin-info class name.
     * @param string $pluginname The plugin name.
     * @param int $enabled The state value of the plugin's type, see set_plugin_enabled().
     * @return bool Whether the state was changed.
     */
    protected static function enable_plugin(string $plugininfoclass, string $pluginname, int $enabled): bool {
        return $plugininfoclass::enable_plugin($pluginname, $enabled);
    }

    /**
     * Parse a raw allowlist and retain the invalid entries for task logging.
     *
     * @param string $value The raw configuration value.
     * @return array The parsed entries and the invalid entries, see parse_config_entries().
     */
    private static function parse_with_errors(string $value): array {
        return self::parse_config_entries($value, true);
    }

    /**
     * Parse a raw denylist and retain the invalid entries for task logging.
     *
     * @param string $value The raw configuration value.
     * @return array The parsed entries and the invalid entries, see parse_config_entries().
     */
    private static function parse_denylist_with_errors(string $value): array {
        return self::parse_config_entries($value, false);
    }

    /**
     * Parse a raw config list with support for wildcard entries only on allowlists.
     *
     * @param string $value The raw configuration value.
     * @param bool $allowwildcards Whether wildcard type entries are supported.
     * @return array{0: array<string, array<string,bool>>, 1: string[]} Parsed entries and invalid entries.
     */
    private static function parse_config_entries(string $value, bool $allowwildcards): array {
        $result = [];
        $invalidentries = [];
        $plugintypes = core_component::get_plugin_types();
        $lines = preg_split('/\R/u', $value) ?: [];

        foreach ($lines as $line) {
            $component = trim($line);
            if ($component === '') {
                continue;
            }

            [$type, $pluginname, $isvalid] = self::parse_component_entry($component, $allowwildcards, $plugintypes);
            if (!$isvalid) {
                $invalidentries[] = $component;
                continue;
            }

            $result[$type][$pluginname] = true;
        }

        return [$result, $invalidentries];
    }

    /**
     * Parse a single component entry and validate whether it is allowed.
     *
     * @param string $component The raw component entry.
     * @param bool $allowwildcards Whether wildcard entries are allowed.
     * @param array $plugintypes The known plugin types.
     * @return array
     */
    private static function parse_component_entry(string $component, bool $allowwildcards, array $plugintypes): array {
        if (substr($component, -2) === '_*') {
            if (!$allowwildcards) {
                return [null, '', false];
            }

            $type = substr($component, 0, -2);
            if (!isset($plugintypes[$type]) || in_array($type, self::NO_WILDCARD_TYPES, true)) {
                return [null, '', false];
            }

            return [$type, '*', true];
        }

        if (strpos($component, '_') === false) {
            return [null, '', false];
        }

        [$type, $pluginname] = core_component::normalize_component($component);
        if (!isset($plugintypes[$type]) || !core_component::is_valid_plugin_name($type, $pluginname)) {
            return [null, '', false];
        }

        return [$type, $pluginname, true];
    }

    /**
     * Send an enforcement message to the configured logger.
     *
     * @param string $message The message to write.
     * @return void
     */
    private static function log(string $message): void {
        (self::$logger)($message);
    }

    /**
     * Default no-op logger.
     *
     * @param string $message
     * @return void
     */
    private static function null_logger(string $message): void {
    }
}
