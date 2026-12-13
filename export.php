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
 * Exports the site's settings, or a site admin preset, as a forced policy and an initial file, chosen setting by
 * setting: previewed on the page or downloaded, never written on the server.
 *
 * Three steps: the source form, the table of settings, the preview of both files. Each later step is a POST that
 * carries the source again and the choices as one JSON field; the server reads the source again and builds every
 * value from it ({@see \tool_configascode\local\export_request}). The Dashboard source has its own second and third
 * steps, the blocks of the two default pages and the preview of <environment>.dashboard.php, whose choices are posted as
 * pages[] and blocks[] radios and rendered again by {@see \tool_configascode\local\initial_dashboard::render()}.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_configascode\form\export_form;
use tool_configascode\local\export_page;
use tool_configascode\local\export_request;

// Requires moodle/site:config, the capability the page is registered with in settings.php.
admin_externalpage_setup('tool_configascode_export');

$url = new moodle_url('/admin/tool/configascode/export.php');
$form = new export_form($url);
$step = optional_param('step', '', PARAM_ALPHA);

$state = export_request::empty_state();
if ($step !== '') {
    $state = export_request::handle($step);
} else if ($data = $form->get_data()) {
    $state = export_request::start($data);
}
['request' => $request, 'table' => $table, 'result' => $result, 'file' => $file, 'dashboard' => $dashboard] = $state;

if ($result !== null) {
    \tool_configascode\event\policy_exported::create([
        'context' => context_system::instance(),
        'other' => $request->event_other($result['environment'], $file),
    ])->trigger();

    if ($file === export_request::FILE_DASHBOARD) {
        header('X-Content-Type-Options: nosniff');
        send_file($dashboard['text'], $dashboard['export']['file']['file'], 0, 0, true, true, 'text/plain');
    } else if ($file !== null) {
        header('X-Content-Type-Options: nosniff');
        send_file($result[$file]['content'], $result[$file]['filename'], 0, 0, true, true, 'text/plain');
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('export_heading', 'tool_configascode'));

if ($request === null) {
    echo $OUTPUT->render_from_template('tool_configascode/export_steps', ['steps' => export_page::steps(1)]);
    echo $OUTPUT->paragraph(get_string('export_intro', 'tool_configascode'));
}
if ($state['error'] !== null) {
    echo $OUTPUT->notification($state['error'], \core\output\notification::NOTIFY_ERROR);
}
if ($state['dropped'] > 0) {
    echo $OUTPUT->notification(
        get_string('export_choicesdropped', 'tool_configascode', $state['dropped']),
        \core\output\notification::NOTIFY_WARNING
    );
}

if ($request === null) {
    $form->display();
} else if ($dashboard !== null && $result === null) {
    echo $OUTPUT->render_from_template(
        'tool_configascode/export_dashboard',
        export_page::dashboard_context($request, $dashboard['export'], $dashboard['choices'])
    );
} else if ($dashboard !== null) {
    echo $OUTPUT->render_from_template(
        'tool_configascode/export_dashboard_file',
        export_page::dashboard_file_context($request, $dashboard['export'], $dashboard['choices'], $dashboard['text'])
    );
} else if ($result === null) {
    echo $OUTPUT->render_from_template(
        'tool_configascode/export_table',
        export_page::table_context($request, $table, $state['choices'], $state['usefiles'])
    );
    $PAGE->requires->js_call_amd('tool_configascode/export_table', 'init', ['tool_configascode-export-table']);
} else {
    echo $OUTPUT->render_from_template(
        'tool_configascode/export_files',
        export_page::files_context($request, $table, $result, $state['choices'], $state['usefiles'])
    );
}

echo $OUTPUT->footer();
