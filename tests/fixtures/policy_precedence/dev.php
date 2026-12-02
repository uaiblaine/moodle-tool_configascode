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
 * Environment fixture policy for testing configuration precedence.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coding standards ignored: config.php includes this file before lib/setup.php.
// phpcs:disable
// Only config.php, through applypolicy.php, includes a policy; a direct request ends here.
defined('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED') || defined('MOODLE_INTERNAL') || die();
// Include common lockdown fixtures settings.
require_once(__DIR__ . '/common.php');

$CFG->phpunit_tool_configascode_precedence_common_value =
    $CFG->phpunit_tool_configascode_precedence_value;
$CFG->phpunit_tool_configascode_precedence_value = 'environment';
// phpcs:enable