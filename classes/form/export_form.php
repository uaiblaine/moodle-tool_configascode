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

namespace tool_configascode\form;

use tool_configascode\local\policy_export;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Export page form: which preset to convert, the environment the policy is for, preview or download.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export_form extends \moodleform {
    /** Source: a preset stored in Site admin presets. */
    public const SOURCE_PRESET = 'preset';

    /** Source: a preset XML file uploaded with the form. */
    public const SOURCE_UPLOAD = 'upload';

    /** Largest preset file accepted, in bytes; core's own presets are a few hundred kilobytes. */
    public const MAX_BYTES = 4 * 1024 * 1024;

    /**
     * Form definition.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;
        $presets = policy_export::preset_options();

        $mform->addElement('header', 'sourceheader', get_string('export_source', 'tool_configascode'));

        $sources = [];
        if ($presets) {
            $sources[] = $mform->createElement(
                'radio',
                'source',
                '',
                get_string('export_source_preset', 'tool_configascode'),
                self::SOURCE_PRESET
            );
        }
        $sources[] = $mform->createElement(
            'radio',
            'source',
            '',
            get_string('export_source_upload', 'tool_configascode'),
            self::SOURCE_UPLOAD
        );
        $mform->addGroup($sources, 'sourcegroup', get_string('export_source', 'tool_configascode'), [' '], false);
        $mform->setDefault('source', $presets ? self::SOURCE_PRESET : self::SOURCE_UPLOAD);
        $mform->addHelpButton('sourcegroup', 'export_source', 'tool_configascode');

        if ($presets) {
            $mform->addElement('select', 'presetid', get_string('export_preset', 'tool_configascode'), $presets);
            $mform->setType('presetid', PARAM_INT);
            $mform->hideIf('presetid', 'source', 'neq', self::SOURCE_PRESET);
        }

        $mform->addElement('filepicker', 'presetfile', get_string('export_presetfile', 'tool_configascode'), null, [
            'accepted_types' => ['.xml'],
            'maxbytes' => self::MAX_BYTES,
        ]);
        $mform->hideIf('presetfile', 'source', 'neq', self::SOURCE_UPLOAD);

        $mform->addElement('text', 'environment', get_string('export_environment', 'tool_configascode'), ['size' => 20]);
        $mform->setType('environment', PARAM_RAW_TRIMMED);
        $mform->addRule('environment', null, 'required', null, 'client');
        $mform->addHelpButton('environment', 'export_environment', 'tool_configascode');

        $buttons = [
            $mform->createElement('submit', 'preview', get_string('export_preview', 'tool_configascode')),
            $mform->createElement('submit', 'download', get_string('export_download', 'tool_configascode')),
        ];
        $mform->addGroup($buttons, 'buttonar', '', [' '], false);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * Validation: a source that exists, and an environment the policy can be named after.
     *
     * @param array $data Submitted data.
     * @param array $files Not used; the file picker's draft area is read instead.
     * @return array Errors by element name.
     */
    public function validation($data, $files): array {
        global $USER;
        $errors = parent::validation($data, $files);

        $source = $data['source'] ?? '';
        if ($source === self::SOURCE_PRESET) {
            if (!array_key_exists((int)($data['presetid'] ?? 0), policy_export::preset_options())) {
                $errors['presetid'] = get_string('export_nopreset', 'tool_configascode');
            }
        } else if ($source === self::SOURCE_UPLOAD) {
            $draftid = (int)($data['presetfile'] ?? 0);
            $usercontext = \context_user::instance($USER->id);
            $draftfiles = get_file_storage()->get_area_files($usercontext->id, 'user', 'draft', $draftid, 'id', false);
            if (!$draftfiles) {
                $errors['presetfile'] = get_string('required');
            }
        } else {
            $errors['sourcegroup'] = get_string('required');
        }

        if (!policy_export::is_valid_environment((string)($data['environment'] ?? ''))) {
            $errors['environment'] = get_string('export_invalidenvironment', 'tool_configascode');
        }
        return $errors;
    }
}
