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
use moodle_url;
use tool_configascode\form\export_form;
use tool_configascode\helper;

/**
 * The template contexts of the export page: the table (step 2), the preview of both files (step 3) and the page's errors.
 *
 * Every value a context carries is plain text for Mustache's double braces, or for textContent in the browser; the only
 * markup is the table's data block, JSON encoded with every HTML-significant character escaped
 * ({@see self::json()}). What the browser receives of a row is {@see export_table::get_table()}'s allowlist: no value
 * of a refused row, long values as excerpts.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class export_page {
    /** Flags of the table's data block: no '<', '>', '&' or quote reaches the page as itself. */
    private const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
        | JSON_THROW_ON_ERROR;

    /** The line a site adds to local/defaults.php to load the initial files. */
    public const DEFAULTS_SNIPPET = "if (file_exists(\$CFG->dirroot . '/admin/tool/configascode/applydefaults.php')) {\n"
        . "    require(\$CFG->dirroot . '/admin/tool/configascode/applydefaults.php');\n}";

    /**
     * The three steps of the page, for its step line.
     *
     * @param int $current The step shown: 1, 2 or 3.
     * @return array List of 'number', 'label' and 'current'.
     */
    public static function steps(int $current): array {
        $labels = [
            1 => get_string('export_step_source', 'tool_configascode'),
            2 => get_string('export_step_settings', 'tool_configascode'),
            3 => get_string('export_step_preview', 'tool_configascode'),
        ];
        $steps = [];
        foreach ($labels as $number => $label) {
            $steps[] = ['number' => $number, 'label' => $label, 'current' => $number === $current];
        }
        return $steps;
    }

    /**
     * The context of the table, step 2.
     *
     * @param export_request $request The request, its source already read.
     * @param export_table $table The table.
     * @param ?array $choices Choices posted back from the preview, already checked by {@see export_table::build()}; null
     *     when the table starts from the deployed files.
     * @param bool $usefiles Whether the deployed files' choices are in use (false after "Start empty").
     * @return array
     */
    public static function table_context(export_request $request, export_table $table, ?array $choices, bool $usefiles): array {
        $view = $table->get_table();
        $environment = $view['environment'];
        $files = self::file_names($environment);

        $counts = ['forced' => 0, 'initial' => 0, 'differs' => 0];
        $categories = [];
        foreach ($view['sections'] as $section) {
            $categories[self::section_category($section)] = true;
            foreach ($section['rows'] as $row) {
                if ($row['deployed'] !== null) {
                    $counts[$row['deployed']['kind']]++;
                    $counts['differs'] += ($row['type'] === 'setting' && $row['insource'] && $row['deployed']['differs']) ? 1 : 0;
                }
            }
        }

        $themes = array_map(fn(string $theme): string => self::plugin_name($theme), $view['themes']);
        return [
            'steps' => self::steps(2),
            'sourcesummary' => get_string('export_sourcesummary', 'tool_configascode', [
                'source' => $request->source_label(),
                'environment' => $environment,
            ]),
            'changeurl' => (new moodle_url('/admin/tool/configascode/export.php'))->out(false),
            'introtext' => get_string('export_tableintro', 'tool_configascode', [
                'forced' => 'policy/' . $files['forced'],
                'initial' => 'policy/' . $files['initial'],
            ]),
            'hasdeployed' => ($counts['forced'] + $counts['initial']) > 0,
            'usefiles' => $usefiles,
            'loadedtext' => get_string('export_deployedloaded', 'tool_configascode', [
                'forced' => $files['forced'],
                'forcedcount' => $counts['forced'],
                'initial' => $files['initial'],
                'initialcount' => $counts['initial'],
            ]),
            'hasdiffers' => $counts['differs'] > 0,
            'differstext' => get_string('export_deployeddiffer', 'tool_configascode', $counts['differs']),
            'emptytext' => get_string('export_startedempty', 'tool_configascode', $environment),
            'nofiles' => self::nothing_deployed($view),
            'nofilestext' => get_string('export_nodeployed', 'tool_configascode', $environment),
            'unread' => self::unread_context($view['deployed'], $view['lost'], $files),
            'hasthemes' => $themes !== [],
            'themestext' => get_string('export_themesleftout', 'tool_configascode', implode(', ', $themes)),
            'categories' => array_map(fn(string $name): array => ['name' => $name], array_keys($categories)),
            'tablejson' => self::json(self::client_data($request, $view, $choices, $usefiles)),
            'hidden' => self::with_step($request->hidden_fields(), export_request::STEP_PREVIEW),
        ];
    }

    /**
     * What the browser's table reads: the rows by section and the state it starts from.
     *
     * @param export_request $request The request.
     * @param array $view The table, {@see export_table::get_table()}.
     * @param ?array $choices Choices posted back, or null.
     * @param bool $usefiles Whether the deployed files' choices are in use.
     * @return array
     */
    public static function client_data(export_request $request, array $view, ?array $choices, bool $usefiles): array {
        $handwritten = [];
        foreach (['env', 'envinitial'] as $file) {
            foreach ($view['deployed'][$file]['unread'] as $line) {
                if ($line['name'] !== null) {
                    $handwritten[$line['name']] = true;
                }
            }
        }

        $sections = [];
        foreach ($view['sections'] as $section) {
            $rows = [];
            foreach ($section['rows'] as $row) {
                $name = $row['plugin'] . '/' . $row['name'];
                $row['display'] = self::display_key($row['key']);
                $row['handwritten'] = $row['refusal'] !== null && isset($handwritten[$name]);
                $rows[] = $row;
            }
            $sections[] = [
                'title' => self::section_title($section),
                'category' => self::section_category($section),
                'rows' => $rows,
            ];
        }

        $marks = null;
        $keep = [];
        if ($choices !== null) {
            $marks = [];
            foreach ($choices as $choice) {
                if ($choice['kind'] !== export_table::KIND_LEAVE_OUT) {
                    $marks[$choice['key']] = $choice['kind'];
                }
                if (!empty($choice['keep'])) {
                    $keep[] = $choice['key'];
                }
            }
        }

        return [
            'environment' => $view['environment'],
            'files' => self::file_names($view['environment']),
            'fromsite' => $request->source === export_form::SOURCE_SITE,
            'settingsurl' => (new moodle_url('/admin/settings.php'))->out(false),
            'usefiles' => $usefiles,
            'marks' => $marks,
            'keep' => $keep,
            'sections' => $sections,
        ];
    }

    /**
     * The context of the preview, step 3.
     *
     * @param export_request $request The request.
     * @param export_table $table The table the files were built from.
     * @param array $result What {@see export_table::build()} returned.
     * @param array $choices The choices the files were built from, posted again by Download and "Back to the settings".
     * @param bool $usefiles Whether the deployed files' choices were in use.
     * @return array
     */
    public static function files_context(
        export_request $request,
        export_table $table,
        array $result,
        array $choices,
        bool $usefiles
    ): array {
        $deployed = $table->get_table()['deployed'];
        $names = self::file_names($result['environment']);
        $state = [
            ['name' => 'choices', 'value' => json_encode($choices, JSON_THROW_ON_ERROR)],
            ['name' => 'usefiles', 'value' => $usefiles ? '1' : '0'],
        ];

        $files = [];
        foreach (['forced' => 'env', 'initial' => 'envinitial'] as $kind => $fileid) {
            $file = $result[$kind];
            $files[] = [
                'kind' => $kind,
                'label' => ($kind === 'forced') ? get_string('export_kind_forced', 'tool_configascode')
                    : get_string('export_kind_initial', 'tool_configascode'),
                'isforced' => $kind === 'forced',
                'filename' => $names[$kind],
                'generated' => $file !== null,
                'content' => $file['content'] ?? '',
                'preid' => 'tool_configascode-file-' . $kind,
                'emptytext' => ($kind === 'forced') ? get_string('export_notgenerated_forced', 'tool_configascode')
                    : get_string('export_notgenerated_initial', 'tool_configascode'),
                'comparison' => ($deployed[$fileid]['exists'] || $result['comparison'][$kind]['removed'] !== [])
                    ? self::comparison($result['comparison'][$kind]) : null,
                'download' => array_merge(
                    self::with_step($request->hidden_fields(), export_request::STEP_DOWNLOAD),
                    [['name' => 'file', 'value' => $kind]],
                    $state
                ),
            ];
        }

        return [
            'steps' => self::steps(3),
            'deploytext' => get_string('export_deploy', 'tool_configascode'),
            'unread' => self::unread_context(
                array_map(fn(array $unread): array => ['unread' => $unread], $result['unread']),
                $result['lost'],
                $names
            ),
            'hasreplacescommon' => $result['replacescommon'] !== [],
            'replacescommon' => array_map(
                fn(array $line): array => ['text' => get_string('export_replacescommon', 'tool_configascode', $line)],
                $result['replacescommon']
            ),
            'hasreview' => $result['review'] !== [],
            'review' => array_map(fn(string $text): array => ['text' => $text], $result['review']),
            'hasleftout' => $result['leftout'] !== [],
            'leftoutsummary' => get_string('export_leftoutsummary', 'tool_configascode', count($result['leftout'])),
            'leftout' => array_map(fn(string $text): array => ['text' => $text], $result['leftout']),
            'files' => $files,
            'snippet' => self::DEFAULTS_SNIPPET,
            'back' => array_merge(self::with_step($request->hidden_fields(), export_request::STEP_TABLE), $state),
            'actionurl' => (new moodle_url('/admin/tool/configascode/export.php'))->out(false),
        ];
    }

    /**
     * The message the page shows for a refusal: the plugin's own reason, or a general one that names no server path.
     *
     * @param moodle_exception $exception The refusal.
     * @return string Plain text.
     */
    public static function error_message(moodle_exception $exception): string {
        if ($exception->module !== 'tool_configascode') {
            return get_string('export_failed', 'tool_configascode');
        }
        return match ($exception->errorcode) {
            'export_invalidchoice' => get_string('export_invalidchoice', 'tool_configascode'),
            'export_invalidenvironment' => get_string('export_invalidenvironment', 'tool_configascode'),
            'export_nopreset' => get_string('export_nopreset', 'tool_configascode'),
            'export_nosource' => get_string('export_nosource', 'tool_configascode'),
            'export_refusedsetting' => get_string('export_refusedsetting', 'tool_configascode'),
            'export_toolarge' => get_string('export_toolarge', 'tool_configascode', display_size(export_form::MAX_BYTES)),
            'export_unknownsetting' => get_string('export_unknownsetting', 'tool_configascode'),
            'export_uploadgone' => get_string('export_uploadgone', 'tool_configascode'),
            default => get_string('export_failed', 'tool_configascode'),
        };
    }

    /**
     * How the page shows a row key: 'moodle/name' for core, 'plugin/name' for a plugin, the component for a plugin row.
     *
     * @param string $key A row key, 's:plugin/name' or 'd:component'.
     * @return string
     */
    public static function display_key(string $key): string {
        $key = substr($key, 2);
        return str_starts_with($key, 'none/') ? 'moodle/' . substr($key, 5) : $key;
    }

    /**
     * JSON for the page's data block: no character of it can end the script element or open markup.
     *
     * @param array $data The data.
     * @return string
     */
    public static function json(array $data): string {
        return json_encode($data, self::JSON_FLAGS);
    }

    /**
     * The two file names of an environment.
     *
     * @param string $environment The normalised environment.
     * @return array 'forced' and 'initial'.
     */
    private static function file_names(string $environment): array {
        return ['forced' => $environment . '.php', 'initial' => $environment . helper::INITIAL_SUFFIX];
    }

    /**
     * Whether it can be said that no policy file declares anything for the environment: no row starts marked from a
     * deployed file, and no file holds a line the reader could not read (a whole file too large to read included).
     *
     * @param array $view The table, {@see export_table::get_table()}.
     * @return bool
     */
    private static function nothing_deployed(array $view): bool {
        foreach ($view['deployed'] as $file) {
            if ($file['unread'] !== []) {
                return false;
            }
        }
        foreach ($view['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                if ($row['deployed'] !== null || $row['choice'] !== export_table::KIND_LEAVE_OUT) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * The lines of the deployed environment files the new files would not carry: those the reader could not read and
     * those no row can carry.
     *
     * @param array $deployed Files by id, each with 'unread'.
     * @param array $lost Lines no row can carry, by file id, see {@see export_table::get_table()}.
     * @param array $names The file names, 'forced' and 'initial'.
     * @return array 'hasunread' and 'files' (list of 'filename', 'heading' and 'lines', each with 'text').
     */
    private static function unread_context(array $deployed, array $lost, array $names): array {
        $files = [];
        foreach (['env' => 'forced', 'envinitial' => 'initial'] as $fileid => $kind) {
            $lines = [];
            foreach ($deployed[$fileid]['unread'] ?? [] as $line) {
                if ($line['line'] === 0) {
                    $text = get_string('export_unreadfile', 'tool_configascode');
                } else if ($line['name'] === null) {
                    $text = get_string('export_unreadstatement', 'tool_configascode', $line['line']);
                } else {
                    $text = get_string('export_unreadline', 'tool_configascode', [
                        'line' => $line['line'],
                        'name' => self::display_key('s:' . $line['name']),
                    ]);
                }
                $lines[] = ['line' => $line['line'], 'text' => $text];
            }
            foreach ($lost[$fileid] as $line) {
                $a = ['line' => $line['line'], 'name' => self::display_key('s:' . $line['name']), 'file' => $names['forced']];
                $text = match ($line['reason']) {
                    export_table::LOST_REFUSED => get_string('export_lostrefusedline', 'tool_configascode', $a),
                    export_table::LOST_UNSUPPORTED => get_string('export_lostunsupportedline', 'tool_configascode', $a),
                    export_table::LOST_BOTH => get_string('export_lostbothline', 'tool_configascode', $a),
                    export_table::LOST_HANDWRITTEN => get_string('export_losthandwrittenline', 'tool_configascode', $a),
                };
                $lines[] = ['line' => $line['line'], 'text' => $text];
            }
            usort($lines, fn(array $a, array $b): int => $a['line'] <=> $b['line']);
            $lines = array_map(fn(array $line): array => ['text' => $line['text']], $lines);
            if ($lines) {
                $files[] = [
                    'filename' => $names[$kind],
                    'heading' => get_string('export_unreadheading', 'tool_configascode', [
                        'count' => count($lines),
                        'file' => $names[$kind],
                    ]),
                    'lines' => $lines,
                ];
            }
        }
        return ['hasunread' => $files !== [], 'files' => $files];
    }

    /**
     * What a new file adds, changes and removes, for the template.
     *
     * @param array $comparison 'added', 'changed' and 'removed', lists of row keys.
     * @return array The three, each with 'text' and 'keys' (list of 'key').
     */
    private static function comparison(array $comparison): array {
        $context = [];
        foreach (['added', 'changed', 'removed'] as $part) {
            $count = count($comparison[$part]);
            $context[$part] = [
                'text' => match ($part) {
                    'added' => get_string('export_compare_added', 'tool_configascode', $count),
                    'changed' => get_string('export_compare_changed', 'tool_configascode', $count),
                    'removed' => get_string('export_compare_removed', 'tool_configascode', $count),
                },
                'keys' => array_map(fn(string $key): array => ['key' => self::display_key($key)], $comparison[$part]),
            ];
        }
        return $context;
    }

    /**
     * A section's title: the admin tree path for a settings page, else what the section holds.
     *
     * @param array $section A section of {@see export_table::get_table()}.
     * @return string
     */
    private static function section_title(array $section): string {
        return match ($section['type']) {
            export_table::SECTION_PAGE => implode(' > ', $section['path']),
            export_table::SECTION_NOT_IN_TREE => get_string('export_section_notintree', 'tool_configascode'),
            export_table::SECTION_FILE_ONLY => get_string('export_section_fileonly', 'tool_configascode'),
            default => get_string('export_section_plugins', 'tool_configascode'),
        };
    }

    /**
     * The category a section is filtered under: the admin tree's top category, else the section's own title.
     *
     * @param array $section A section of {@see export_table::get_table()}.
     * @return string
     */
    private static function section_category(array $section): string {
        return $section['path'][0] ?? self::section_title($section);
    }

    /**
     * A plugin's name as the site shows it, or its component when it has none.
     *
     * @param string $component The component.
     * @return string
     */
    private static function plugin_name(string $component): string {
        return get_string_manager()->string_exists('pluginname', $component) ? get_string('pluginname', $component) : $component;
    }

    /**
     * Hidden fields with the step they post.
     *
     * @param array $fields List of 'name' and 'value'.
     * @param string $step The step.
     * @return array
     */
    private static function with_step(array $fields, string $step): array {
        $fields[] = ['name' => 'step', 'value' => $step];
        return $fields;
    }
}
