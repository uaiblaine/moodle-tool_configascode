<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_configascode\local;

/**
 * The administration tree's custom defaults, a value written as the configuration table holds it given the array
 * its setting takes.
 *
 * Core's admin_apply_default_settings() hands a custom default to write_setting() as it is, and a duration, a file
 * size, a multiple choice or the weekend written as text ('14400', 'email,idnumber') is dropped there without an
 * error. The plugin's settings.php puts this object in place of the tree's array ({@see self::wrap()}); core reads it
 * only in \core_admin\setting::get_defaultsetting(), through isset() and an index, so each plugin's defaults are
 * converted when core reads them: once the tree is fully built, with the settings of every plugin, whichever loads
 * after this one. While the tree is being built, they are handed as written.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class custom_defaults implements \ArrayAccess {
    /** @var ?array 'plugin/name' ('moodle' for core) => the settings that take an array, from the built tree. */
    private ?array $index = null;

    /** @var array Each plugin's converted defaults, by the key core reads. */
    private array $converted = [];

    /**
     * Holds a tree's custom defaults.
     *
     * @param \admin_root $root The tree whose settings decide the forms.
     * @param array $defaults The custom defaults as local/defaults.php left them, by plugin ('moodle' for core).
     */
    public function __construct(
        /** @var \admin_root The tree whose settings decide the forms. */
        private \admin_root $root,
        /** @var array The custom defaults as written. */
        private array $defaults,
    ) {
    }

    /**
     * Puts the converting object in place of a tree's custom defaults, or makes the one in place forget what an
     * earlier build of the tree decided.
     *
     * @param \admin_root $root The tree being built.
     * @return void
     */
    public static function wrap(\admin_root $root): void {
        if ($root->custom_defaults instanceof self) {
            $root->custom_defaults->forget();
        } else if (is_array($root->custom_defaults)) {
            $root->custom_defaults = new self($root, $root->custom_defaults);
        }
    }

    /**
     * Forgets the settings and conversions of the tree as it was, for a build that may hold other settings.
     *
     * @return void
     */
    public function forget(): void {
        $this->index = null;
        $this->converted = [];
    }

    /**
     * Whether a plugin has custom defaults, as isset() on the array.
     *
     * @param mixed $offset The plugin ('moodle' for core).
     * @return bool
     */
    public function offsetExists(mixed $offset): bool {
        return isset($this->defaults[$offset]);
    }

    /**
     * A plugin's custom defaults, each that its setting takes as an array in that form once the tree is built.
     *
     * @param mixed $offset The plugin ('moodle' for core).
     * @return mixed
     */
    public function offsetGet(mixed $offset): mixed {
        $given = $this->defaults[$offset] ?? null;
        if (!is_array($given) || !$this->root->loaded || !$this->root->fulltree) {
            return $given;
        }
        return $this->converted[$offset] ??= $this->convert((string)$offset, $given);
    }

    /**
     * Sets a plugin's custom defaults.
     *
     * @param mixed $offset The plugin, or null to append.
     * @param mixed $value Its defaults.
     * @return void
     */
    public function offsetSet(mixed $offset, mixed $value): void {
        if ($offset === null) {
            $this->defaults[] = $value;
        } else {
            $this->defaults[$offset] = $value;
        }
        $this->converted = [];
    }

    /**
     * Removes a plugin's custom defaults.
     *
     * @param mixed $offset The plugin.
     * @return void
     */
    public function offsetUnset(mixed $offset): void {
        unset($this->defaults[$offset]);
    }

    /**
     * A plugin's defaults, each written as text that its setting would keep given the array the setting takes.
     *
     * A value that is no choice or no number stays as written, and core still drops it.
     *
     * @param string $plugin The plugin ('moodle' for core).
     * @param array $values Its defaults by setting name.
     * @return array
     */
    private function convert(string $plugin, array $values): array {
        $this->index ??= $this->index();
        foreach ($values as $name => $value) {
            $setting = $this->index[$plugin . '/' . $name] ?? null;
            if ($setting === null || (!is_string($value) && !is_int($value))) {
                continue;
            }
            $value = (string)$value;
            [$supported, $form] = initial_value::from_stored($setting, $value);
            if ($supported && is_array($form) && initial_value::accepts($setting, $value)) {
                $values[$name] = $form;
            }
        }
        return $values;
    }

    /**
     * The settings of the built tree that take an array.
     *
     * @return array 'plugin/name' ('moodle' for core) => \admin_setting.
     */
    private function index(): array {
        $index = [];
        $walk = function (array $children) use (&$walk, &$index): void {
            foreach ($children as $child) {
                if ($child instanceof \admin_category) {
                    $walk($child->children);
                } else if ($child instanceof \admin_settingpage) {
                    foreach ((array)$child->settings as $setting) {
                        if (!$setting->nosave && initial_value::takes_array($setting)) {
                            // The key core's get_defaultsetting() reads.
                            $index[(is_null($setting->plugin) ? 'moodle' : $setting->plugin) . '/' . $setting->name] = $setting;
                        }
                    }
                }
            }
        };
        $walk($this->root->children);
        return $index;
    }
}
