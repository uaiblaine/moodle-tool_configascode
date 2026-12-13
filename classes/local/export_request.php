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
use tool_configascode\presetshelper;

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

    /** The download of the Dashboard file, in 'file' and in the export event. */
    public const FILE_DASHBOARD = 'dashboard';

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
     * The state of the page after the source form, short of any output: the table of settings, or the blocks step for the
     * Dashboard source.
     *
     * @param \stdClass $data The source form's data.
     * @param ?initial_dashboard $dashboard The engine of the Dashboard source; a seam for tests.
     * @return array As {@see self::handle()}.
     */
    public static function start(\stdClass $data, ?initial_dashboard $dashboard = null): array {
        $state = self::empty_state();
        $request = self::from_form($data);
        if ($request->source === export_form::SOURCE_DASHBOARD) {
            return self::handle_dashboard($request, self::STEP_TABLE, $dashboard ?? new initial_dashboard(), false);
        }
        try {
            $state['request'] = $request;
            $state['table'] = $request->table();
        } catch (moodle_exception $e) {
            // The converter's own messages name the temporary file on the server; the page says what failed, not where.
            $state['request'] = null;
            $state['error'] = export_page::error_message($e);
        }
        return $state;
    }

    /**
     * The state of a page that shows the source form.
     *
     * @return array As {@see self::handle()}.
     */
    public static function empty_state(): array {
        return [
            'request' => null,
            'table' => null,
            'choices' => null,
            'result' => null,
            'file' => null,
            'usefiles' => true,
            'error' => null,
            'dropped' => 0,
            'dashboard' => null,
        ];
    }

    /**
     * Reads a posted step and does what it asks, short of any output.
     *
     * Only a POST runs a step: the same fields in a link (a GET, which core's parameter and session key readers accept
     * as well) show the source form and send nothing, as {@see initial_apply_page::handle()} does. The session key, the
     * source and the environment come next: a refusal there leaves nothing, and the page shows the source form. Anything
     * refused after the source was read leaves the table, with the posted choices that can be restored
     * ({@see export_table::restorable_choices()}) and the reason.
     *
     * @param string $step A STEP_ constant; any other value is refused.
     * @param ?initial_dashboard $dashboard The engine of the Dashboard source; a seam for tests.
     * @return array An array with 'request' (?self) and 'table' (?export_table), null when the source form is shown;
     *     'choices' (?array: those posted, or those restored after a refusal; null when the table starts from the
     *     deployed files); 'result' (?array of {@see export_table::build()}, only for an accepted preview or download);
     *     'file' (?string, the file to download); 'usefiles' (bool); 'error' (?string, plain text); 'dropped' (int,
     *     choices that could not be restored) and 'dashboard' (null for a settings source, else as
     *     {@see self::handle_dashboard()} says).
     */
    public static function handle(string $step, ?initial_dashboard $dashboard = null): array {
        $state = self::empty_state();
        if (!data_submitted()) {
            return $state;
        }
        try {
            require_sesskey();
            $request = self::from_post();
        } catch (moodle_exception $e) {
            $state['error'] = export_page::error_message($e);
            return $state;
        }
        if ($request->source === export_form::SOURCE_DASHBOARD) {
            return self::handle_dashboard($request, $step, $dashboard ?? new initial_dashboard(), true);
        }
        try {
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
     * A step of the Dashboard source: the blocks, the preview of the file or its download.
     *
     * The pages are read again on every step and the file is rendered from them by the engine, which refuses any choice
     * that is not a yes or no for an exportable block or a page of the two ({@see initial_dashboard::render()}): the post
     * only says which of the offered blocks are in. Every step renders, so the blocks step shown again from the preview
     * checks the choices it restores.
     *
     * @param self $request The request, its source the Dashboard.
     * @param string $step A STEP_ constant; any other value is refused.
     * @param initial_dashboard $dashboard The engine.
     * @param bool $posted Whether the choices come from the post (a later step) or start as the engine's (the source form).
     * @return array As {@see self::handle()}, with 'dashboard' null when the source form is shown again, else an array with
     *     'export' ({@see initial_dashboard::export()}), 'choices' ('pages' by page and 'blocks' by block id, each a bool,
     *     those the page shows) and 'text' (?string, the file, for a preview or a download); for a preview or a download
     *     'result' holds 'environment' and, for a download, 'file' is {@see self::FILE_DASHBOARD}.
     */
    public static function handle_dashboard(self $request, string $step, initial_dashboard $dashboard, bool $posted): array {
        $state = self::empty_state();
        if (!policy_export::is_valid_environment($request->environment)) {
            $state['error'] = get_string('export_invalidenvironment', 'tool_configascode');
            return $state;
        }
        // Without moodle/site:config the engine throws, and the page stops there.
        $export = $dashboard->export($request->environment);
        $state['request'] = $request;
        $state['dashboard'] = ['export' => $export, 'choices' => self::choices_as_bools($export['choices']), 'text' => null];

        try {
            if (!in_array($step, [self::STEP_TABLE, self::STEP_PREVIEW, self::STEP_DOWNLOAD], true)) {
                throw new moodle_exception('export_invalidchoice', 'tool_configascode');
            }
            $choices = $posted ? self::posted_dashboard_choices() : $export['choices'];
            $text = $dashboard->render($export['environment'], $choices);
            $state['dashboard']['choices'] = self::choices_as_bools($choices);
            if ($step !== self::STEP_TABLE) {
                $state['dashboard']['text'] = $text;
                $state['result'] = ['environment' => $export['environment']];
                $state['file'] = ($step === self::STEP_DOWNLOAD) ? self::FILE_DASHBOARD : null;
            }
        } catch (moodle_exception $e) {
            // The blocks step again, with the engine's reason and the posted choices that are still valid.
            $state['error'] = export_page::error_message($e);
            if ($posted) {
                $state['dashboard']['choices'] = self::restorable_dashboard_choices($export['choices']);
            }
        }
        return $state;
    }

    /**
     * The posted choices of a refused Dashboard step that can be shown again, over the engine's own.
     *
     * A page or block the export offers keeps the posted yes or no when that is a strict 0 or 1; every other posted key or
     * value is dropped and the offered one starts from the engine's choice.
     *
     * @param array $offered The engine's choices, 'pages' and 'blocks'.
     * @return array 'pages' and 'blocks', each value a bool.
     */
    private static function restorable_dashboard_choices(array $offered): array {
        $choices = self::choices_as_bools($offered);
        try {
            $posted = self::posted_dashboard_choices();
        } catch (moodle_exception $e) {
            return $choices;
        }
        foreach ($choices as $field => $values) {
            foreach ($values as $key => $default) {
                $value = $posted[$field][$key] ?? null;
                if (in_array($value, ['0', '1', 0, 1], true)) {
                    $choices[$field][$key] = in_array($value, ['1', 1], true);
                }
            }
        }
        return $choices;
    }

    /**
     * The choices a step of the Dashboard source posted: 'pages[<page>]' and 'blocks[<id>]', nothing else.
     *
     * The values are taken as sent and judged by {@see initial_dashboard::render()}; a key core's parameter reading does
     * not accept is dropped, which leaves that page or block out.
     *
     * @return array 'pages' and 'blocks'.
     * @throws moodle_exception dashboardexport_badchoice when a field holds anything but a flat list of values.
     */
    public static function posted_dashboard_choices(): array {
        $choices = [];
        foreach (['pages', 'blocks'] as $field) {
            try {
                $choices[$field] = optional_param_array($field, [], PARAM_RAW);
            } catch (\coding_exception $e) {
                // A nested array, which no form of the page sends.
                throw new moodle_exception('dashboardexport_badchoice', 'tool_configascode');
            }
        }
        return $choices;
    }

    /**
     * Choices the engine accepted, each as a bool.
     *
     * @param array $choices 'pages' and 'blocks', each value a yes or no {@see initial_dashboard::render()} accepted.
     * @return array 'pages' and 'blocks', each value a bool.
     */
    private static function choices_as_bools(array $choices): array {
        $yes = fn(mixed $value): bool => in_array($value, [true, 1, '1'], true);
        return [
            'pages' => array_map($yes, $choices['pages'] ?? []),
            'blocks' => array_map($yes, $choices['blocks'] ?? []),
        ];
    }

    /**
     * The source with the rules, read again: the site's own settings, or a preset's XML.
     *
     * Only the site's own source is built by {@see policy_export::site_settings_source()}, the one whose factor and log
     * store states the converter believes; a stored or uploaded preset is judged as a preset core made, whatever it says.
     *
     * @return presetshelper
     * @throws moodle_exception As {@see self::source_xml()}.
     */
    public function source(): presetshelper {
        if ($this->source === export_form::SOURCE_SITE) {
            return policy_export::site_settings_source();
        }
        [$xml, $name] = $this->source_xml();
        return presetshelper::from_xml($xml, $name);
    }

    /**
     * The XML of a stored preset or of the current user's own upload, read again.
     *
     * @return array{0: string, 1: string} The XML and the source's name.
     * @throws moodle_exception export_nosource (the site's own settings included, which {@see self::source()} builds),
     *     export_nopreset, export_uploadgone or export_toolarge; the same export_uploadgone for a draft that is gone and
     *     for one of another user, so the answer tells nothing of others.
     */
    public function source_xml(): array {
        [$xml, $this->sourcename] = match ($this->source) {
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
        return export_table::from_rules($this->source(), $this->environment);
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
     * Logs an export the page shows or sends: a state with a result, a preview or a download. A state without one, a
     * refused step or a link, logs nothing.
     *
     * @param array $state A state of {@see self::handle()} or {@see self::start()}.
     * @return void
     */
    public static function log_export(array $state): void {
        if ($state['result'] === null) {
            return;
        }
        \tool_configascode\event\policy_exported::create([
            'context' => \context_system::instance(),
            'other' => $state['request']->event_other($state['result']['environment'], $state['file']),
        ])->trigger();
    }

    /**
     * The 'other' data of the export event: where the settings came from and what was done, never a value.
     *
     * @param string $environment The normalised environment.
     * @param ?string $file The file downloaded ('forced', 'initial' or {@see self::FILE_DASHBOARD}), null for a preview.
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
