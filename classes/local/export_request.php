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

namespace tool_configascode\local;

use moodle_exception;
use tool_configascode\form\export_form;

/**
 * What one request of the export page asks for: the source, the environment and the choices made on the table.
 *
 * The page keeps nothing between requests. Each step posts the source again (the site, a stored preset by id, or the
 * uploaded file by its draft item id) and the server reads it again, so the table, the preview and the download are
 * always built from the source itself, never from what the browser holds.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class export_request {
    /** Step: the table, from the source form or back from the preview. */
    public const STEP_TABLE = 'table';

    /** Step: the preview of both files. */
    public const STEP_PREVIEW = 'preview';

    /** Step: one file sent as a download. */
    public const STEP_DOWNLOAD = 'download';

    /** Largest choices field accepted, in bytes: about 20,000 marked rows. */
    public const MAX_CHOICES_BYTES = 2097152;

    /** @var string One of the export_form::SOURCE_ constants. */
    public readonly string $source;

    /** @var int Id of the stored preset, for that source. */
    public readonly int $presetid;

    /** @var int Draft item id of the uploaded file, for that source. */
    public readonly int $draftitemid;

    /** @var string The environment as typed. */
    public readonly string $environment;

    /** @var string Name of the source, once read: the preset's name or the uploaded file's. */
    private string $sourcename = '';

    /**
     * A request.
     *
     * @param string $source One of the export_form::SOURCE_ constants; checked when the source is read.
     * @param int $presetid Id of the stored preset, for that source.
     * @param int $draftitemid Draft item id of the uploaded file, for that source.
     * @param string $environment The environment as typed; checked when the table is built.
     */
    public function __construct(string $source, int $presetid, int $draftitemid, string $environment) {
        $this->source = $source;
        $this->presetid = $presetid;
        $this->draftitemid = $draftitemid;
        $this->environment = $environment;
    }

    /**
     * The request the source form submitted.
     *
     * @param \stdClass $data The form's data.
     * @return self
     */
    public static function from_form(\stdClass $data): self {
        return new self(
            (string)$data->source,
            (int)($data->presetid ?? 0),
            (int)($data->presetfile ?? 0),
            (string)$data->environment
        );
    }

    /**
     * The request a later step posted.
     *
     * @return self
     * @throws moodle_exception When a required parameter is missing.
     */
    public static function from_post(): self {
        return new self(
            required_param('source', PARAM_ALPHA),
            optional_param('presetid', 0, PARAM_INT),
            optional_param('draftitemid', 0, PARAM_INT),
            required_param('environment', PARAM_RAW_TRIMMED)
        );
    }

    /**
     * Reads a posted step and does what it asks, short of any output.
     *
     * The session key, the source and the environment come first: a refusal there leaves nothing, and the page shows
     * the source form. Anything refused after the source was read leaves the table, with the posted choices that can be
     * restored ({@see export_table::restorable_choices()}) and the reason.
     *
     * @param string $step A STEP_ constant; any other value is refused.
     * @return array An array with 'request' (?self) and 'table' (?export_table), null when the source form is shown;
     *     'choices' (?array: those posted, or those restored after a refusal; null when the table starts from the
     *     deployed files); 'result' (?array of {@see export_table::build()}, only for an accepted preview or download);
     *     'file' (?string, the file to download); 'usefiles' (bool); 'error' (?string, plain text) and 'dropped' (int,
     *     choices that could not be restored).
     */
    public static function handle(string $step): array {
        $state = [
            'request' => null,
            'table' => null,
            'choices' => null,
            'result' => null,
            'file' => null,
            'usefiles' => true,
            'error' => null,
            'dropped' => 0,
        ];
        try {
            require_sesskey();
            $request = self::from_post();
            $table = $request->table();
        } catch (moodle_exception $e) {
            $state['error'] = export_page::error_message($e);
            return $state;
        }
        $state['request'] = $request;
        $state['table'] = $table;

        $choices = null;
        try {
            $state['usefiles'] = (bool)optional_param('usefiles', 1, PARAM_BOOL);
            $choices = self::decode_choices(optional_param('choices', '', PARAM_RAW));
            if (!in_array($step, [self::STEP_TABLE, self::STEP_PREVIEW, self::STEP_DOWNLOAD], true)) {
                throw new moodle_exception('export_invalidchoice', 'tool_configascode');
            }
            // Every step checks the choices; back on the table they only restore what was marked.
            $result = $table->build($choices);
            if ($step === self::STEP_DOWNLOAD) {
                $file = optional_param('file', '', PARAM_ALPHA);
                if (!in_array($file, ['forced', 'initial'], true) || $result[$file] === null) {
                    throw new moodle_exception('export_invalidchoice', 'tool_configascode');
                }
                $state['file'] = $file;
            }
            $state['choices'] = $choices;
            $state['result'] = ($step === self::STEP_TABLE) ? null : $result;
        } catch (moodle_exception $e) {
            // The converter's own messages name the temporary file on the server; the page says what failed, not where.
            $state['error'] = export_page::error_message($e);
            if ($choices !== null) {
                [$state['choices'], $state['dropped']] = $table->restorable_choices($choices);
            }
        }
        return $state;
    }

    /**
     * The source as preset XML, read again from the site, the stored preset or the current user's own draft area.
     *
     * @return array{0: string, 1: string} The XML and the source's name.
     * @throws moodle_exception export_nosource, export_nopreset, export_uploadgone or export_toolarge; the same
     *     export_uploadgone for a draft that is gone and for one of another user, so the answer tells nothing of others.
     */
    public function source_xml(): array {
        [$xml, $this->sourcename] = match ($this->source) {
            export_form::SOURCE_SITE => policy_export::site_settings_xml(),
            export_form::SOURCE_PRESET => $this->preset_xml(),
            export_form::SOURCE_UPLOAD => $this->uploaded_xml(),
            default => throw new moodle_exception('export_nosource', 'tool_configascode'),
        };
        return [$xml, $this->sourcename];
    }

    /**
     * The table of this request: the environment checked first, then the source read.
     *
     * @return export_table
     * @throws moodle_exception When the environment or the source is refused, or the source cannot be read.
     */
    public function table(): export_table {
        if (!policy_export::is_valid_environment($this->environment)) {
            throw new moodle_exception('export_invalidenvironment', 'tool_configascode');
        }
        [$xml, $name] = $this->source_xml();
        return export_table::from_source($xml, $name, $this->environment);
    }

    /**
     * How the page names the source: the site, the preset's name or the uploaded file's.
     *
     * @return string Plain text.
     */
    public function source_label(): string {
        if ($this->source === export_form::SOURCE_SITE) {
            return get_string('export_source_site', 'tool_configascode');
        }
        return $this->sourcename;
    }

    /**
     * The fields every later step posts again, the session key included.
     *
     * @return array List of 'name' and 'value'.
     */
    public function hidden_fields(): array {
        $fields = [
            'sesskey' => sesskey(),
            'source' => $this->source,
            'presetid' => (string)$this->presetid,
            'draftitemid' => (string)$this->draftitemid,
            'environment' => $this->environment,
        ];
        return array_map(
            fn(string $name, string $value): array => ['name' => $name, 'value' => $value],
            array_keys($fields),
            $fields
        );
    }

    /**
     * The 'other' data of the export event: where the settings came from and what was done, never a value.
     *
     * @param string $environment The normalised environment.
     * @param ?string $file The file downloaded ('forced' or 'initial'), null for a preview.
     * @return array
     */
    public function event_other(string $environment, ?string $file): array {
        return [
            'source' => $this->source,
            'presetid' => ($this->source === export_form::SOURCE_PRESET) ? $this->presetid : null,
            'environment' => $environment,
            'download' => $file !== null,
            'file' => $file,
        ];
    }

    /**
     * The choices field, decoded: a list, bounded in size, each choice checked by {@see export_table::build()}.
     *
     * @param string $json The posted field; empty means nothing is marked.
     * @return array The list of choices.
     * @throws moodle_exception export_invalidchoice when the field is too large, not JSON or not a list.
     */
    public static function decode_choices(string $json): array {
        if ($json === '') {
            return [];
        }
        if (strlen($json) > self::MAX_CHOICES_BYTES) {
            throw new moodle_exception('export_invalidchoice', 'tool_configascode');
        }
        $choices = json_decode($json, true, 3);
        if (!is_array($choices) || !array_is_list($choices)) {
            throw new moodle_exception('export_invalidchoice', 'tool_configascode');
        }
        return $choices;
    }

    /**
     * A stored preset of this site.
     *
     * @return array{0: string, 1: string}
     * @throws moodle_exception export_nopreset when there is none with this id.
     */
    private function preset_xml(): array {
        if (!array_key_exists($this->presetid, policy_export::preset_options())) {
            throw new moodle_exception('export_nopreset', 'tool_configascode');
        }
        return policy_export::preset_xml($this->presetid);
    }

    /**
     * The file uploaded in the source form, read from the current user's own draft area.
     *
     * Core removes draft files after a few days, and a draft item id typed by hand names another user's area at
     * best: both read as a file that is gone, and the page asks for the file again.
     *
     * @return array{0: string, 1: string}
     * @throws moodle_exception export_uploadgone or export_toolarge.
     */
    private function uploaded_xml(): array {
        global $USER;
        $files = [];
        if ($this->draftitemid > 0) {
            $context = \context_user::instance($USER->id);
            $files = get_file_storage()->get_area_files($context->id, 'user', 'draft', $this->draftitemid, 'id', false);
        }
        if (!$files) {
            throw new moodle_exception('export_uploadgone', 'tool_configascode');
        }
        $file = reset($files);
        if ($file->get_filesize() > export_form::MAX_BYTES) {
            throw new moodle_exception('export_toolarge', 'tool_configascode', '', display_size(export_form::MAX_BYTES));
        }
        return [$file->get_content(), $file->get_filename()];
    }
}
