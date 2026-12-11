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
 * Adds the initial settings of the current environment to core's custom defaults; the site's local/defaults.php
 * includes this file.
 *
 * Core includes local/defaults.php inside the admin tree's constructor with $defaults = [] in scope, each time it builds
 * a tree, so the site's line is `require`, not `require_once`, and this file declares nothing.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// No MOODLE_INTERNAL guard: core defines it, and a direct request is refused below before anything runs.
// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState

// Requested over HTTP rather than included by local/defaults.php: refuse before anything runs (no path in an error).
if (!isset($CFG) || !is_object($CFG) || !isset($defaults) || !is_array($defaults)) {
    http_response_code(403);
    exit;
}

require_once(__DIR__ . '/lib.php');
$defaults = \tool_configascode_apply_defaults($defaults);
// phpcs:enable
