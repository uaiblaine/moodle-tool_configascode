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
 * Returns the status checks for this plugin.
 * @return array
 */
function tool_configascode_status_checks(): array {
    return [
        new \tool_configascode\check\configascode_check(),
    ];
}
