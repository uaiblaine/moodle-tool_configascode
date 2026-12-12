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
 * The default initial settings, used when ENV is unset or invalid, or names an environment with neither an initial
 * file nor a forced policy of its own.
 * The mapping is {@see \tool_configascode\helper::normalise_environment()}.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coding standards ignored: core includes this file through local/defaults.php.
// phpcs:disable
// Only core's admin tree, through applydefaults.php, includes an initial file; a direct request ends here.
defined('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED') || defined('MOODLE_INTERNAL') || die();
// Include the initial settings shared by every environment (require: core builds the admin tree more than once).
require(__DIR__ . '/common.initial.php');

// Add initial settings below here, in core's local/defaults.php format; they can override the common ones.
// Use $defaults['moodle']['{configsetting}'] for core settings.
// Example:
// $defaults['moodle']['forcelogin'] = 1;

// Use $defaults['{pluginname}']['{setting}'] for plugin settings.
// Example:
// $defaults['mod_lesson']['maxanswers'] = 2;

// Plugins enabled or disabled once, at the first cron after the site is installed, and editable afterwards (never
// enforced; the forced lists of the policy, and their hourly task, win where both are set). The entries and their
// checks are those of the pluginallowlist and plugindenylist settings: a type named in the allowlist is managed whole,
// 'type_*' enables every plugin of a type (never auth_*, webservice_* or factor_*), and the denylist wins.
// An environment's file that starts a list replaces the common file's list; an empty list included.
// A list with a line that cannot be read as below is not applied at all.
// Example:
// $initialallowlist = [];
// $initialallowlist[] = 'mod_*';
// $initialdenylist = [];
// $initialdenylist[] = 'mod_lti';

// phpcs:enable
