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
 * Converts a setting's value between the string the configuration table holds and the form a custom default takes.
 *
 * Core hands a value of local/defaults.php straight to the setting's write_setting() and output_html(). For a
 * multiple choice, a duration, a file size, the weekend or the front page lists that must be the same array the
 * setting's form posts: given the stored string, core writes nothing, and a multiple select's page stops with a
 * TypeError. So an initial file holds each value in this form, and {@see initial_apply} writes it with the setting's
 * own write_setting().
 *
 * Some settings cannot be an initial value at all: their value is spread over more than one row (hours and minutes,
 * a grade aggregation with its flag), is not what the table holds (emoticons), or core's own code fails on any custom
 * default (a list of users with a capability, unless it is empty). A setting class this does not know whose value is
 * an array is one of them too.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class initial_value {
    /** A list of chosen values, stored comma separated. */
    private const FAMILY_LIST = 'list';

    /** Chosen values as keys with 1, stored comma separated. */
    private const FAMILY_KEYS = 'keys';

    /** Chosen values as keys with 1, stored as one 0 or 1 per choice, in the order of the choices. */
    private const FAMILY_BITS = 'bits';

    /** A list of week days, stored as a bit mask. */
    private const FAMILY_WEEKEND = 'weekend';

    /** A value and a unit, stored as their product. */
    private const FAMILY_UNIT = 'unit';

    /** Units of a duration in seconds, the largest first, as admin_setting_configduration reads a number of seconds. */
    private const DURATION_UNITS = [604800, 86400, 3600, 60, 1];

    /** Units of a file size in bytes, the largest first. */
    private const SIZE_UNITS = [1073741824, 1048576, 1024, 1];

    /** A whole number that fits an integer. */
    private const NUMBER = '/^(0|[1-9][0-9]{0,17})$/D';

    /**
     * Every setting of the administration that stores a value, by 'plugin/name' ('none' for core), as its names are.
     *
     * From the full tree, which holds only what the current user may see: a caller asks for moodle/site:config first.
     *
     * @param bool $reload Whether to build the tree again, as after writing a setting that adds others.
     * @return \admin_setting[]
     */
    public static function settings(bool $reload = false): array {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $settings = [];
        $walk = function (array $children) use (&$walk, &$settings): void {
            foreach ($children as $child) {
                if ($child instanceof \admin_category) {
                    $walk($child->children);
                } else if ($child instanceof \admin_settingpage) {
                    foreach ((array)$child->settings as $setting) {
                        if (!$setting->nosave) {
                            $settings[($setting->plugin ?: 'none') . '/' . $setting->name] ??= $setting;
                        }
                    }
                }
            }
        };
        $walk(admin_get_root($reload, true)->children);
        return $settings;
    }

    /**
     * Whether a setting keeps a value as given, instead of dropping it, replacing it or storing only a part of it.
     *
     * A select ignores a value that is no choice, a multiple choice stores the choices among the values and drops the
     * rest, and a checkbox reads anything but its "yes" as "no": each without an error. A text setting says itself what
     * it refuses.
     *
     * @param \admin_setting $setting The setting.
     * @param string $stored A value {@see self::from_stored()} accepts.
     * @return bool
     */
    public static function accepts(\admin_setting $setting, string $stored): bool {
        if ($setting instanceof \admin_setting_users_with_capability) {
            return true;
        }
        $family = self::family($setting);
        if ($family === self::FAMILY_LIST || $family === self::FAMILY_KEYS) {
            $items = ($stored === '') ? [] : explode(',', $stored);
            return $items === [] || array_diff_key(array_flip($items), self::choices($setting)) === [];
        }
        if ($setting instanceof \admin_setting_configcheckbox) {
            return $stored === (string)$setting->yes || $stored === (string)$setting->no;
        }
        if ($setting instanceof \admin_setting_configselect) {
            return array_key_exists($stored, self::choices($setting));
        }
        if ($setting instanceof \admin_setting_configtext) {
            return $setting->validate($stored) === true;
        }
        return true;
    }

    /**
     * The custom default of a stored value.
     *
     * @param ?\admin_setting $setting The setting, or null when the administration does not list it.
     * @param string $stored The value as the configuration table holds it.
     * @return array{0: bool, 1: mixed} Whether the value can be an initial one, and its form: an array for the settings
     *     whose form is one, else the string itself.
     */
    public static function from_stored(?\admin_setting $setting, string $stored): array {
        if ($setting === null) {
            return [true, $stored];
        }
        if ($setting instanceof \admin_setting_users_with_capability) {
            // Core turns an empty custom default into "none", and fails on any other.
            return ($stored === '') ? [true, ''] : [false, null];
        }
        $family = self::family($setting);
        if ($family === null) {
            return self::takes_text($setting) ? [true, $stored] : [false, null];
        }
        $items = ($stored === '') ? [] : explode(',', $stored);
        return match ($family) {
            self::FAMILY_LIST => [true, $items],
            self::FAMILY_KEYS => [true, array_fill_keys($items, 1)],
            self::FAMILY_BITS => self::bits_from_stored($setting, $stored),
            self::FAMILY_WEEKEND => self::weekend_from_stored($stored),
            self::FAMILY_UNIT => self::unit_from_stored($setting, $stored),
        };
    }

    /**
     * The stored string of a value in the form of a custom default or of the setting's own get_setting().
     *
     * @param ?\admin_setting $setting The setting, or null when the administration does not list it.
     * @param mixed $value A scalar, null or an array.
     * @return ?string Null for an array that is not the setting's form.
     */
    public static function to_stored(?\admin_setting $setting, mixed $value): ?string {
        if (!is_array($value)) {
            return match (true) {
                $value === true => '1',
                $value === false => '0',
                is_scalar($value) || $value === null || $value instanceof \Stringable => (string)$value,
                default => null,
            };
        }
        if ($setting === null || array_filter($value, fn($item): bool => !is_scalar($item)) !== []) {
            return null;
        }
        if ($setting instanceof \admin_setting_users_with_capability) {
            return implode(',', array_diff($value, ['$@NONE@$']));
        }
        return match (self::family($setting)) {
            self::FAMILY_LIST => array_is_list($value) ? implode(',', $value) : null,
            self::FAMILY_KEYS => implode(',', array_keys(array_filter($value))),
            self::FAMILY_BITS => self::bits_to_stored($setting, $value),
            self::FAMILY_WEEKEND => self::weekend_to_stored($value),
            self::FAMILY_UNIT => self::unit_to_stored($value),
            default => null,
        };
    }

    /**
     * What to hand the setting's write_setting() to store a value.
     *
     * The custom default's form, except for a list of users with a capability, whose write_setting() takes a list
     * where its custom default is a string.
     *
     * @param \admin_setting $setting The setting.
     * @param string $stored A value {@see self::from_stored()} accepts.
     * @return mixed
     */
    public static function write_form(\admin_setting $setting, string $stored): mixed {
        if ($setting instanceof \admin_setting_users_with_capability) {
            return ['$@NONE@$'];
        }
        return self::from_stored($setting, $stored)[1];
    }

    /**
     * Whether a custom default of this setting must be an array, so a file that writes it as text is not what core reads.
     *
     * @param \admin_setting $setting The setting.
     * @return bool
     */
    public static function takes_array(\admin_setting $setting): bool {
        return !($setting instanceof \admin_setting_users_with_capability) && self::family($setting) !== null;
    }

    /**
     * Whether two stored values of a setting say the same: for a multiple choice, in any order.
     *
     * @param ?\admin_setting $setting The setting.
     * @param string $first A stored value.
     * @param string $second Another.
     * @return bool
     */
    public static function same(?\admin_setting $setting, string $first, string $second): bool {
        $family = ($setting === null) ? null : self::family($setting);
        if ($family !== self::FAMILY_LIST && $family !== self::FAMILY_KEYS) {
            return $first === $second;
        }
        $first = explode(',', $first);
        $second = explode(',', $second);
        sort($first, SORT_STRING);
        sort($second, SORT_STRING);
        return $first === $second;
    }

    /**
     * The array form a setting takes, or null when it takes none this class knows.
     *
     * @param \admin_setting $setting The setting.
     * @return ?string A FAMILY_ constant.
     */
    private static function family(\admin_setting $setting): ?string {
        return match (true) {
            $setting instanceof \admin_setting_special_calendar_weekend => self::FAMILY_WEEKEND,
            // A subclass of the multiple checkbox, so asked first.
            $setting instanceof \admin_setting_configmulticheckbox2 => self::FAMILY_BITS,
            $setting instanceof \admin_setting_configmulticheckbox => self::FAMILY_KEYS,
            $setting instanceof \admin_setting_configmultiselect,
            $setting instanceof \admin_setting_courselist_frontpage => self::FAMILY_LIST,
            $setting instanceof \admin_setting_configduration,
            $setting instanceof \core_admin\local\settings\filesize => self::FAMILY_UNIT,
            default => null,
        };
    }

    /**
     * Whether a setting of no known array form can be given its stored string.
     *
     * Not the classes known to spread a value over rows or to hold another form, and not one whose value or default
     * is an array: a class of a plugin this does not know would be handed a string it may fail on.
     *
     * @param \admin_setting $setting The setting.
     * @return bool
     */
    private static function takes_text(\admin_setting $setting): bool {
        if (
            $setting instanceof \admin_setting_configtime
            || $setting instanceof \admin_setting_gradecat_combo
            || $setting instanceof \admin_setting_emoticons
        ) {
            return false;
        }
        $default = $setting->defaultsetting;
        // The with_advanced and with_lock settings keep the value beside their flags and take a string.
        if (is_array($default) && !array_key_exists('value', $default)) {
            return false;
        }
        try {
            return !is_array($setting->get_setting());
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The checked keys of a stored string of 0 and 1.
     *
     * @param \admin_setting $setting A multiple checkbox stored as bits.
     * @param string $stored The stored string.
     * @return array{0: bool, 1: ?array}
     */
    private static function bits_from_stored(\admin_setting $setting, string $stored): array {
        $choices = self::choices($setting);
        if ($choices === [] || preg_match('/^[01]*$/D', $stored) !== 1 || strlen($stored) > count($choices)) {
            return [false, null];
        }
        $checked = [];
        foreach (array_keys($choices) as $position => $key) {
            if (($stored[$position] ?? '0') === '1') {
                $checked[$key] = 1;
            }
        }
        return [true, $checked];
    }

    /**
     * The stored string of 0 and 1 of checked keys.
     *
     * @param \admin_setting $setting A multiple checkbox stored as bits.
     * @param array $value Checked keys.
     * @return ?string
     */
    private static function bits_to_stored(\admin_setting $setting, array $value): ?string {
        $choices = self::choices($setting);
        // A key that is no choice would be dropped without a word.
        if ($choices === [] || array_diff_key(array_filter($value), $choices) !== []) {
            return null;
        }
        return implode('', array_map(fn($key): string => empty($value[$key]) ? '0' : '1', array_keys($choices)));
    }

    /**
     * The choices of a setting that has them, loaded as its page loads them.
     *
     * @param \admin_setting $setting The setting.
     * @return array
     */
    private static function choices(\admin_setting $setting): array {
        return method_exists($setting, 'load_choices') && $setting->load_choices() && is_array($setting->choices)
            ? $setting->choices : [];
    }

    /**
     * The week days of a stored bit mask.
     *
     * @param string $stored The mask.
     * @return array{0: bool, 1: ?array}
     */
    private static function weekend_from_stored(string $stored): array {
        if (preg_match(self::NUMBER, $stored) !== 1 || (int)$stored > 127) {
            return [false, null];
        }
        return [true, array_values(array_filter(range(0, 6), fn(int $day): bool => ((int)$stored & (1 << $day)) !== 0))];
    }

    /**
     * The bit mask of week days.
     *
     * @param array $days Day numbers, 0 to 6.
     * @return ?string
     */
    private static function weekend_to_stored(array $days): ?string {
        $mask = 0;
        foreach ($days as $day) {
            if (preg_match('/^[0-6]$/D', (string)$day) !== 1) {
                return null;
            }
            $mask |= 1 << (int)$day;
        }
        return (string)$mask;
    }

    /**
     * A duration or file size as its largest whole unit.
     *
     * @param \admin_setting $setting The setting.
     * @param string $stored Seconds or bytes.
     * @return array{0: bool, 1: ?array}
     */
    private static function unit_from_stored(\admin_setting $setting, string $stored): array {
        if (preg_match(self::NUMBER, $stored) !== 1) {
            return [false, null];
        }
        $amount = (int)$stored;
        $units = ($setting instanceof \admin_setting_configduration) ? self::DURATION_UNITS : self::SIZE_UNITS;
        foreach ($units as $unit) {
            if ($amount % $unit === 0) {
                return [true, ['v' => intdiv($amount, $unit), 'u' => $unit]];
            }
        }
        return [true, ['v' => $amount, 'u' => 1]];
    }

    /**
     * The seconds or bytes of a value and a unit.
     *
     * @param array $value 'v' and 'u', whole numbers.
     * @return ?string
     */
    private static function unit_to_stored(array $value): ?string {
        $amount = (string)($value['v'] ?? '');
        $unit = (string)($value['u'] ?? '');
        if (count($value) !== 2 || preg_match(self::NUMBER, $amount) !== 1 || preg_match(self::NUMBER, $unit) !== 1) {
            return null;
        }
        $product = (int)$amount * (int)$unit;
        return is_int($product) ? (string)$product : null;
    }
}
