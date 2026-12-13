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

namespace tool_configascode\event;

/**
 * A policy file was generated on the export page, previewed or downloaded.
 *
 * The page's counterpart of core's preset_previewed and preset_downloaded events: it reads the site's settings
 * or a preset, so the log says who exported what, never a value. The 'other' data: 'source' ('site', 'preset',
 * 'upload' or 'dashboard', the default Dashboard and My courses page), 'presetid' (the stored preset, null otherwise),
 * 'environment' (the normalised name the files carry), 'download' (whether a file was sent rather than shown) and 'file'
 * ('forced', 'initial' or 'dashboard', the file sent; null or absent for a preview).
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class policy_exported extends \core\event\base {
    /**
     * Init method.
     *
     * @return void
     */
    protected function init(): void {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_policy_exported', 'tool_configascode');
    }

    /**
     * Event description.
     *
     * @return string
     */
    public function get_description(): string {
        $action = match ($this->other['file'] ?? null) {
            'forced' => 'downloaded the forced file of',
            'initial' => 'downloaded the initial file of',
            'dashboard' => 'downloaded the Dashboard file of',
            default => empty($this->other['download']) ? 'previewed' : 'downloaded',
        };
        $source = match ($this->other['source']) {
            'preset' => "the preset with id {$this->other['presetid']}",
            'upload' => 'an uploaded preset file',
            'dashboard' => 'the default Dashboard and My courses page',
            default => 'the current site settings',
        };
        return "The user with id '{$this->userid}' {$action} the '{$this->other['environment']}' policy generated from {$source}.";
    }

    /**
     * The export page.
     *
     * @return \moodle_url
     */
    public function get_url(): \moodle_url {
        return new \moodle_url('/admin/tool/configascode/export.php');
    }

    /**
     * Requires the data the description reads.
     *
     * @return void
     * @throws \coding_exception When 'source' or 'environment' is missing.
     */
    protected function validate_data(): void {
        parent::validate_data();
        foreach (['source', 'environment'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
    }

    /**
     * No mapping: the event names no object.
     *
     * @return bool
     */
    public static function get_other_mapping(): bool {
        return false;
    }
}
