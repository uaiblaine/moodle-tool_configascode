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
 * Export page form, step 1: which settings to convert (the site's own, a stored preset or an uploaded one), or the default
 * Dashboard and My courses page, and the environment the files are for. The table of settings, or of blocks, follows.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export_form extends \moodleform {
    /** Source: every setting of this site as it is now. */
    public const SOURCE_SITE = 'site';

    /** Source: a preset stored in Site admin presets. */
    public const SOURCE_PRESET = 'preset';

    /** Source: a preset XML file uploaded with the form. */
    public const SOURCE_UPLOAD = 'upload';

    /** Source: the blocks of the default Dashboard and My courses page ({@see \tool_configascode\local\initial_dashboard}). */
    public const SOURCE_DASHBOARD = 'dashboard';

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

        $sources = [
            $mform->createElement(
                'radio',
                'source',
                '',
                get_string('export_source_site', 'tool_configascode'),
                self::SOURCE_SITE
            ),
        ];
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
        // The label of a radio is printed as given: the description is plain text from the lang file, escaped here.
        $sources[] = $mform->createElement(
            'radio',
            'source',
            '',
            s(get_string('export_source_dashboard', 'tool_configascode'))
                . '<span class="d-block small text-muted">'
                . s(get_string('export_source_dashboard_desc', 'tool_configascode'))
                . '</span>',
            self::SOURCE_DASHBOARD
        );
        $mform->addGroup($sources, 'sourcegroup', get_string('export_source', 'tool_configascode'), [' '], false);
        $mform->setDefault('source', self::SOURCE_SITE);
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

        // One button per kind of source, the other hidden; either submits the same form.
        $mform->addElement('submit', 'choose', get_string('export_choose', 'tool_configascode'));
        $mform->hideIf('choose', 'source', 'eq', self::SOURCE_DASHBOARD);
        $mform->addElement('submit', 'chooseblocks', get_string('export_chooseblocks', 'tool_configascode'));
        $mform->hideIf('chooseblocks', 'source', 'neq', self::SOURCE_DASHBOARD);
        $mform->closeHeaderBefore('choose');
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
            } else if (reset($draftfiles)->get_filesize() > self::MAX_BYTES) {
                // The file picker lifts its own limit for holders of moodle/course:ignorefilesizelimits.
                $errors['presetfile'] = get_string('export_toolarge', 'tool_configascode', display_size(self::MAX_BYTES));
            }
        } else if ($source !== self::SOURCE_SITE && $source !== self::SOURCE_DASHBOARD) {
            $errors['sourcegroup'] = get_string('required');
        }

        if (!policy_export::is_valid_environment((string)($data['environment'] ?? ''))) {
            $errors['environment'] = get_string('export_invalidenvironment', 'tool_configascode');
        }
        return $errors;
    }
}
