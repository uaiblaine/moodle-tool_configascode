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

/**
 * Global functions for plugin.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// We disable the warning for invalid tags in commments so we can add
// phpmd @SuppressWarnings tags to the docblocks without triggering a warning
// in the Moodle codebase which does not use those tags.
// phpcs:disable moodle.Commenting.ValidTags.Invalid

/**
 * Loads the policy file for the current environment, or policy/default.php when that file does not exist.
 *
 * Called from config.php through applypolicy.php, before lib/setup.php, so every value the policy sets
 * becomes a forced setting. The path comes from {@see \tool_configascode\helper::get_policy_path()}. What the
 * include added to or changed in $CFG is recorded in {@see \tool_configascode\local\declared_policy}, with the
 * environment and whether default.php stood in for it: the policy synchronisation writes only that.
 *
 * @param ?callable $fileexists File existence check, defaults to file_exists(); a seam for tests.
 * @param bool $forceinclude Use include instead of require_once, so a test can load a policy again in the same request.
 * @return string Absolute path of the policy file that was loaded.
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
 */
function tool_configascode_apply_policy(?callable $fileexists = null, bool $forceinclude = false): string {
    global $CFG;

    require_once(__DIR__ . '/classes/helper.php');
    require_once(__DIR__ . '/classes/local/declared_policy.php');

    $fileexists ??= 'file_exists';
    $rawenv = getenv('ENV');
    $rawenv = ($rawenv === false) ? null : $rawenv;
    $resolvedpath = \tool_configascode\helper::get_policy_path($rawenv, null, true);
    $fellback = \tool_configascode\helper::is_fallback_environment($rawenv);
    if (!$fileexists($resolvedpath)) {
        $resolvedpath = __DIR__ . '/policy/default.php';
        $fellback = true;
    }

    $before = get_object_vars($CFG);
    if ($forceinclude) {
        include($resolvedpath);
    } else {
        require_once($resolvedpath);
    }
    \tool_configascode\local\declared_policy::record(
        $before,
        get_object_vars($CFG),
        \tool_configascode\helper::get_environment($rawenv),
        $fellback,
        $rawenv !== null && trim($rawenv) !== ''
    );

    return $resolvedpath;
}

/**
 * Adds the initial settings of the current environment to core's custom defaults, for applydefaults.php.
 *
 * Includes policy/common.initial.php, then policy/<environment>.initial.php, the environment resolved from ENV as
 * {@see tool_configascode_apply_policy()} resolves it. policy/default.initial.php stands in only where default.php
 * stands in for the forced policy: when the environment has neither an initial file nor policy/<environment>.php. A
 * missing file is skipped. Under PHPUnit and Behat nothing is loaded, as no environment policy is: a test passes
 * $testing and $policydir. Writes and records nothing: core reads the result as admin_setting::get_defaultsetting()
 * and admin_apply_default_settings() do.
 *
 * @param array $defaults Core's custom defaults so far, by plugin ('moodle' for core) and setting name.
 * @param ?bool $testing Whether a test site is running, or null to detect it; a seam for tests.
 * @param ?string $policydir Directory of the initial files, or null for policy/; a seam for tests.
 * @return array The custom defaults with the initial settings added; the given ones when a file leaves no array.
 */
function tool_configascode_apply_defaults(array $defaults, ?bool $testing = null, ?string $policydir = null): array {
    require_once(__DIR__ . '/classes/helper.php');

    if ($testing ?? \tool_configascode\helper::is_testing()) {
        return $defaults;
    }
    $policydir ??= __DIR__ . '/policy';
    $suffix = \tool_configascode\helper::INITIAL_SUFFIX;
    $environment = \tool_configascode\helper::get_environment();
    $files = [$policydir . '/common' . $suffix, $policydir . '/' . $environment . $suffix];
    if (!is_file($files[1]) && !is_file($policydir . '/' . $environment . '.php')) {
        $files[1] = $policydir . '/default' . $suffix;
    }
    foreach ($files as $file) {
        if (is_file($file)) {
            $defaults = tool_configascode_include_defaults($file, $defaults);
        }
    }
    return $defaults;
}

/**
 * Includes one initial file into a copy of the custom defaults, in a scope of its own.
 *
 * @param string $file Absolute path of the file.
 * @param array $defaults Custom defaults so far.
 * @return array The defaults the file left, or the given ones when it left no array.
 */
function tool_configascode_include_defaults(string $file, array $defaults): array {
    $given = $defaults;
    include($file);
    return is_array($defaults) ? $defaults : $given;
}

/**
 * Returns the status checks for this plugin.
 * @return array
 */
function tool_configascode_status_checks(): array {
    return [
        new \tool_configascode\check\configascode_check(),
    ];
}
