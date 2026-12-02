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
 * CLI script that makes this node's environment the one the policy synchronisation follows.
 *
 * Run it on a node whose ENV names the environment to accept: the synchronisation stops when a node's
 * environment differs from the stored one, and this is how an administrator says the change is intended.
 * sudo drops ENV by default, so without it the script refuses unless --expected-env names the environment
 * this process applies ({@see \tool_configascode\policy_sync::accept_environment()}).
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(
    ['help' => false, 'run' => false, 'expected-env' => false],
    ['h' => 'help']
);
if ($unrecognized) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognized)), 2);
}
if ($options['help']) {
    cli_writeln(get_string('cli_acceptenvironment_help', 'tool_configascode'));
    exit(0);
}

cli_heading(get_string('cli_acceptenvironment_heading', 'tool_configascode'));
$stored = \tool_configascode\policy_sync::get_stored_environment();
$current = \tool_configascode\local\declared_policy::get_environment();
cli_writeln(get_string('cli_acceptenvironment_state', 'tool_configascode', (object)[
    'current' => $current ?? '-',
    'stored' => $stored ?? '-',
]));

if (!$options['run']) {
    cli_writeln(get_string('cli_acceptenvironment_dryrun', 'tool_configascode'));
    exit(0);
}

$expected = ($options['expected-env'] === false) ? null : (string)$options['expected-env'];
try {
    $accepted = \tool_configascode\policy_sync::accept_environment($expected);
} catch (\moodle_exception $e) {
    cli_error($e->getMessage(), 1);
}
cli_writeln(get_string('cli_acceptenvironment_done', 'tool_configascode', $accepted));
