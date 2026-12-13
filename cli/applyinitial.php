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
 * Applies the initial settings of this node's environment to the installed site.
 *
 * Without --run it only prints what would happen. It runs as the main administrator, whose name config_log keeps. With
 * --dashboard it applies the initial Dashboard file instead of the settings, through the same engine as the page.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use tool_configascode\local\dashboard_text;
use tool_configascode\local\initial_apply;
use tool_configascode\local\initial_apply_page;
use tool_configascode\local\initial_dashboard;

[$options, $unrecognized] = cli_get_params(
    ['help' => false, 'run' => false, 'mode' => initial_apply::MODE_MISSING, 'dashboard' => false, 'reset-users' => false],
    ['h' => 'help']
);
if ($unrecognized) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognized)), 2);
}
if ($options['help']) {
    cli_writeln(get_string('cli_applyinitial_help', 'tool_configascode'));
    exit(0);
}

// Every user's Dashboard is reset only from a Dashboard run in reset mode, never implied by another option.
if ($options['reset-users'] && (!$options['dashboard'] || $options['mode'] !== initial_dashboard::MODE_RESET)) {
    cli_error(get_string('cli_applyinitial_resetusers', 'tool_configascode'), 2);
}

\core\session\manager::set_user(get_admin());
$mode = (string)$options['mode'];

if ($options['dashboard']) {
    $dashboard = new initial_dashboard();
    $resetusers = (bool)$options['reset-users'];
    try {
        $plan = $dashboard->plan($mode, $resetusers);
        if ($plan['refusal'] !== null) {
            cli_error($plan['refusal'], 1);
        }
        cli_heading(get_string('applyinitial', 'tool_configascode'));
        foreach (dashboard_text::plan_lines($plan) as $line) {
            cli_writeln($line);
        }
        if (!$options['run']) {
            cli_writeln(get_string('dashboard_dryrun', 'tool_configascode', dashboard_text::writes($plan)));
            exit(0);
        }
        $result = $dashboard->apply($mode, $resetusers, $plan['hash']);
    } catch (\moodle_exception $e) {
        cli_error($e->getMessage(), 1);
    }
    foreach (dashboard_text::result_lines($result) as $line) {
        cli_writeln($line);
    }
    exit(0);
}

$apply = new initial_apply();
try {
    $plan = $apply->plan($mode);
    if ($plan['refusal'] !== null) {
        cli_error($plan['refusal'], 1);
    }
    cli_heading(get_string('applyinitial', 'tool_configascode'));
    cli_writeln(get_string('apply_environment', 'tool_configascode', $plan['environment']));
    cli_writeln(initial_apply_page::mode_label($mode));
    foreach ($plan['rows'] as $key => $row) {
        cli_writeln(sprintf(
            '  [%s] %s: %s -> %s',
            initial_apply_page::action_label($row['action']),
            initial_apply_page::plain($key),
            initial_apply_page::display_value($row['current'], $row['hidden']),
            initial_apply_page::display_value($row['initial'])
        ));
        $full = initial_apply_page::full_value($row['initial']);
        if ($full !== null) {
            cli_writeln('      ' . str_replace("\n", "\n      ", $full));
        }
    }
    if ($plan['unread']) {
        cli_writeln(get_string('apply_unreadheading', 'tool_configascode'));
        foreach ($plan['unread'] as $line) {
            cli_writeln('  ' . initial_apply_page::unread_text($line));
        }
    }

    if (!$options['run']) {
        cli_writeln(get_string('cli_applyinitial_dryrun', 'tool_configascode'));
        exit(0);
    }

    $result = $apply->apply($mode, $plan['hash']);
} catch (\moodle_exception $e) {
    cli_error($e->getMessage(), 1);
}
cli_writeln(get_string('apply_done', 'tool_configascode', count($result['written'])));
if ($result['pending']) {
    cli_writeln(get_string('apply_pending', 'tool_configascode', $result['pending']));
}
foreach ($result['rejected'] as $key => $row) {
    cli_writeln(get_string('apply_rejectedline', 'tool_configascode', [
        'name' => initial_apply_page::plain($key),
        'error' => initial_apply_page::plain($row['error']),
    ]));
}
exit($result['rejected'] ? 1 : 0);
