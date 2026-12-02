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
 * The stage configascode policy, used when ENV starts with 'stage', e.g. 'STAGE-2'; 'staging' does not match.
 * The mapping is {@see \tool_configascode\helper::normalise_environment()}.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coding standards ignored: config.php includes this file before lib/setup.php.
// phpcs:disable
// Only config.php, through applypolicy.php, includes a policy; a direct request ends here.
defined('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED') || defined('MOODLE_INTERNAL') || die();
// Include the settings shared by every policy.
require_once(__DIR__ . '/common.php');

// Add settings below here; they can override the common ones.

// Set all the relevant configuration values below.
// Use $CFG->{configsetting} for top level values.
// Example:
// $CFG->enableblogs = 0;

// Use $CFG->forced_plugin_settings['{pluginname}']['{setting}'] for plugin specific value.
// Example:
// $CFG->forced_plugin_settings['core_competency']['enabled'] = 0;

// Guard each define() with a defined() check: redefining a constant raises a warning.
// Example:
// if (!defined('CONSTANT_NAME')) {
//     define('CONSTANT_NAME', 'value');
// }

// phpcs:enable