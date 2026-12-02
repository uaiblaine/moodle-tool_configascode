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
 * Applies the policy for the current environment; config.php includes this file before lib/setup.php.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// No MOODLE_INTERNAL guard: config.php includes this file before lib/setup.php defines MOODLE_INTERNAL.
// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState

// Requested over HTTP rather than included by config.php: refuse before anything runs (no path in an error).
if (!isset($CFG) || !is_object($CFG)) {
    http_response_code(403);
    exit;
}

// Read through \tool_configascode\helper::bootstrap_included() (keep the name in step with its
// BOOTSTRAP_CONSTANT): the status check reports it and the policy synchronisation writes nothing without it.
if (!defined('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED')) {
    define('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED', true);
}

require_once(__DIR__ . '/lib.php');
\tool_configascode_apply_policy();
// phpcs:enable
