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
 * What the policy file included by this process declared, recorded while config.php ran.
 *
 * {@see tool_configascode_apply_policy()} compares $CFG before and after including the policy and records
 * the settings the include added or changed, with the values the policy gave them, the environment and
 * whether the policy was a fallback. {@see \tool_configascode\policy_sync} writes only these settings, so
 * a value config.php forces on its own (a secret, the CLI-only debug of a dev stack) never reaches the
 * database. Kept in a static and never in $CFG: lib/setup.php copies every $CFG property set before it
 * into config_php_settings. Required by hand before lib/setup.php, so it uses no Moodle function.
 *
 * A setting the policy assigns the value config.php already gave it is not seen as declared, and an
 * object the policy changes in place is not seen either: the comparison is by value, as config.php left it.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class declared_policy {
    /** @var string[] $CFG properties that are containers or core's own bookkeeping, never a setting. */
    private const NOT_SETTINGS = ['forced_plugin_settings', 'config_php_settings'];

    /**
     * @var string The shape of a plugin key the synchronisation may write under, as the preset converter checks it: a
     *     frankenstyle or legacy config_plugins name ('mod_forum', 'backup'), never '' or '0', which would reach the
     *     core config table.
     */
    private const PLUGIN_KEY_PATTERN = '/^[a-z][a-z0-9_]*(\/[a-z][a-z0-9_]*)?$/D';

    /** @var ?array The record, or null when no policy was applied in this process. */
    private static ?array $record = null;

    /** @var int How many later applications this process ignored because a record already stood. */
    private static int $ignored = 0;

    /**
     * Records what a policy include declared, from $CFG's properties before and after it.
     *
     * @param array $before get_object_vars($CFG) before the include.
     * @param array $after get_object_vars($CFG) after the include.
     * @param string $environment The normalised environment name the policy was resolved for.
     * @param bool $fellback Whether the requested environment had no policy of its own and default.php ran.
     * @param bool $environmentset Whether ENV was set (and not empty) for the process; when it was not, the default
     *     policy applied because nothing asked for another, which accepting an environment must not take as a choice.
     * @return bool True when the record was made; false when this process already holds one, which stands:
     *     a second application finds the policy already included and would record an empty change, so it
     *     is counted ({@see self::get_ignored_count()}) and nothing else.
     */
    public static function record(
        array $before,
        array $after,
        string $environment,
        bool $fellback,
        bool $environmentset = true
    ): bool {
        if (self::$record !== null) {
            self::$ignored++;
            return false;
        }
        $core = [];
        foreach ($after as $name => $value) {
            $name = (string)$name;
            if (in_array($name, self::NOT_SETTINGS, true)) {
                continue;
            }
            if (!array_key_exists($name, $before) || $before[$name] !== $value) {
                $core[$name] = $value;
            }
        }

        $plugins = [];
        $forcedbefore = is_array($before['forced_plugin_settings'] ?? null) ? $before['forced_plugin_settings'] : [];
        $forcedafter = is_array($after['forced_plugin_settings'] ?? null) ? $after['forced_plugin_settings'] : [];
        foreach ($forcedafter as $plugin => $settings) {
            if (!is_array($settings) || preg_match(self::PLUGIN_KEY_PATTERN, (string)$plugin) !== 1) {
                continue;
            }
            $previous = is_array($forcedbefore[$plugin] ?? null) ? $forcedbefore[$plugin] : [];
            foreach ($settings as $name => $value) {
                if (!array_key_exists($name, $previous) || $previous[$name] !== $value) {
                    $plugins[(string)$plugin][(string)$name] = $value;
                }
            }
        }

        self::$record = [
            'core' => $core,
            'plugins' => $plugins,
            'environment' => $environment,
            'fellback' => $fellback,
            'environmentset' => $environmentset,
        ];
        return true;
    }

    /**
     * Forgets the record, as in a process that never included applypolicy.php.
     *
     * @return void
     */
    public static function reset(): void {
        self::$record = null;
        self::$ignored = 0;
    }

    /**
     * How many applications after the first this process ignored.
     *
     * @return int
     */
    public static function get_ignored_count(): int {
        return self::$ignored;
    }

    /**
     * Whether a policy was applied in this process.
     *
     * @return bool
     */
    public static function is_recorded(): bool {
        return self::$record !== null;
    }

    /**
     * Core settings the policy declared, by name, with the values the policy gave them.
     *
     * @return array
     */
    public static function get_core_settings(): array {
        return self::$record['core'] ?? [];
    }

    /**
     * Plugin settings the policy declared, by plugin and name, with the values the policy gave them.
     *
     * @return array
     */
    public static function get_plugin_settings(): array {
        return self::$record['plugins'] ?? [];
    }

    /**
     * The normalised environment the policy was resolved for, or null when none was applied.
     *
     * @return ?string
     */
    public static function get_environment(): ?string {
        return self::$record['environment'] ?? null;
    }

    /**
     * Whether ENV was set for the process that applied the policy; false when none was applied.
     *
     * @return bool
     */
    public static function environment_was_set(): bool {
        return (bool)(self::$record['environmentset'] ?? false);
    }

    /**
     * Whether the requested environment had no policy of its own, so default.php was applied instead.
     *
     * @return bool
     */
    public static function fell_back(): bool {
        return (bool)(self::$record['fellback'] ?? false);
    }
}
