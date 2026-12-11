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
 * Exports the site's settings, or a site admin preset, as a policy file: previewed on the page or downloaded, never written
 * on the server.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_configascode\form\export_form;
use tool_configascode\local\policy_export;

// Requires moodle/site:config, the capability the page is registered with in settings.php.
admin_externalpage_setup('tool_configascode_export');

$url = new moodle_url('/admin/tool/configascode/export.php');
$form = new export_form($url);

$result = null;
$error = null;
if ($data = $form->get_data()) {
    try {
        if ($data->source === export_form::SOURCE_SITE) {
            [$xml, $sourcename] = policy_export::site_settings_xml();
        } else if ($data->source === export_form::SOURCE_PRESET) {
            [$xml, $sourcename] = policy_export::preset_xml((int)$data->presetid);
        } else {
            $xml = (string)$form->get_file_content('presetfile');
            $sourcename = (string)$form->get_new_filename('presetfile');
        }
        $result = policy_export::generate($xml, $sourcename, $data->environment);
    } catch (moodle_exception $e) {
        // The converter's messages name the temporary file on the server; the page says what failed, not where.
        $error = get_string('export_failed', 'tool_configascode');
    }

    if ($result !== null) {
        \tool_configascode\event\policy_exported::create([
            'context' => context_system::instance(),
            'other' => [
                'source' => $data->source,
                'presetid' => $data->source === export_form::SOURCE_PRESET ? (int)$data->presetid : null,
                'environment' => $result['environment'],
                'download' => !empty($data->download),
            ],
        ])->trigger();
    }

    if ($result !== null && !empty($data->download)) {
        header('X-Content-Type-Options: nosniff');
        send_file($result['content'], $result['filename'], 0, 0, true, true, 'text/plain');
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('export_heading', 'tool_configascode'));
echo $OUTPUT->paragraph(get_string('export_intro', 'tool_configascode'));

if ($error !== null) {
    echo $OUTPUT->notification($error, \core\output\notification::NOTIFY_ERROR);
}

$form->display();

if ($result !== null) {
    echo $OUTPUT->render_from_template('tool_configascode/export_preview', [
        'heading' => get_string('export_previewheading', 'tool_configascode', $result['filename']),
        'deploy' => get_string('export_deploy', 'tool_configascode', $result['filename']),
        'content' => $result['content'],
        'hasmessages' => !empty($result['messages']),
        'messages' => array_map(fn(string $message): array => ['text' => $message], $result['messages']),
    ]);
}

echo $OUTPUT->footer();
