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
use tool_configascode\helper;
use tool_configascode\presetshelper;

/**
 * The export page's table of settings and the builder of the two files from the choices made on it.
 *
 * Built from a source (a preset's XML: the current site's settings, a stored preset or an uploaded file) and an
 * environment, it lists every setting of the source grouped by the admin tree, with what the deployed files of that
 * environment declare ({@see policy_reader}), and builds the forced policy and the initial file from per-row choices.
 * Each request builds it again from the source: the browser only ever sends which rows go where, never a value.
 *
 * Every row and every value written goes through {@see presetshelper::classify()}: a refused row is listed without
 * any value and cannot be built, a theme other than Boost is no row, and the renderers ask the rules once more.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class export_table {
    /** Choice: the setting goes to the initial file, policy/<environment>.initial.php. */
    public const KIND_INITIAL = 'initial';

    /** Choice: the setting goes to the forced policy, policy/<environment>.php. */
    public const KIND_FORCED = 'forced';

    /** Choice: the setting goes to neither file. */
    public const KIND_LEAVE_OUT = 'leaveout';

    /** Section: a settings page of the admin tree. */
    public const SECTION_PAGE = 'page';

    /** Section: settings of the source that this site's admin tree does not list. */
    public const SECTION_NOT_IN_TREE = 'notintree';

    /** Section: settings only the deployed environment files declare. */
    public const SECTION_FILE_ONLY = 'fileonly';

    /** Section: plugins disabled by the source, by a deployed denylist or by a deployed initial denylist. */
    public const SECTION_PLUGINS = 'plugins';

    /** Why a deployed line is lost: the source's value of its setting is refused, so no row can carry it. */
    public const LOST_REFUSED = 'refused';

    /** Why a deployed line is lost: both environment files declare the setting, and its row goes to one at most. */
    public const LOST_BOTH = 'both';

    /** Why a deployed initial line is lost: core cannot take its setting as an initial value. */
    public const LOST_UNSUPPORTED = 'unsupported';

    /** Why a deployed initial line is lost: the export writes no initial allowlist, which is kept by hand. */
    public const LOST_HANDWRITTEN = 'handwritten';

    /** The setting a list of disabled plugins reaches, as an unread line of the reader names it. */
    private const DENYLIST_SETTING = 'tool_configascode/plugindenylist';

    /** The common file of each environment file's layer, by file id. */
    private const COMMON_FILES = ['env' => 'common', 'envinitial' => 'commoninitial'];

    /** Values longer than this many characters, or on more than one line, are sent as an excerpt. */
    public const LONG_VALUE = 60;

    /** How many characters of the excerpt around a difference come before it. */
    private const DIFFERENCE_BEFORE = 20;

    /** Key prefix of a setting row: 's:plugin/name'. */
    private const SETTING_KEY = 's:';

    /** Key prefix of a plugin row: 'd:component'. */
    private const PLUGIN_KEY = 'd:';

    /** @var presetshelper The source, and the rules every row and file goes through. */
    private presetshelper $rules;

    /** @var string The normalised environment. */
    private string $environment;

    /** @var array The reader's result for the environment's files. */
    private array $deployed;

    /** @var array Rows by key, in table order, with whole values (server side only). */
    private array $rows = [];

    /** @var array Sections in table order: id => ['type', 'path', 'page']. */
    private array $sections = [];

    /** @var string[] Themes whose settings the source holds and no file may carry. */
    private array $themes = [];

    /** @var string[] What the rules left out of the source, as the converter says it. */
    private array $leftout = [];

    /** @var ?array The admin settings by 'plugin/name', once a row needed one. */
    private ?array $settings = null;

    /**
     * The table of a preset given as XML: a stored preset or an uploaded file, read in memory.
     *
     * @param string $xml The source's XML.
     * @param string $sourcename Name of the source, cited in the generated docblocks.
     * @param string $environment The environment the files are for.
     * @return self
     * @throws moodle_exception When the environment is invalid or the source cannot be read.
     */
    public static function from_source(string $xml, string $sourcename, string $environment): self {
        return self::from_rules(presetshelper::from_xml($xml, $sourcename), $environment);
    }

    /**
     * The table of a source the rules already hold: a preset's XML, or the site's own settings
     * ({@see policy_export::site_settings_source()}).
     *
     * @param presetshelper $rules The source, with the rules every row and file goes through.
     * @param string $environment The environment the files are for.
     * @return self
     * @throws moodle_exception When the environment is invalid or the source cannot be read.
     */
    public static function from_rules(presetshelper $rules, string $environment): self {
        if (!policy_export::is_valid_environment($environment)) {
            throw new moodle_exception('export_invalidenvironment', 'tool_configascode');
        }
        return new self($rules, new policy_reader($rules), $environment);
    }

    /**
     * Builds the table.
     *
     * @param presetshelper $rules The converter holding the source.
     * @param policy_reader $reader The reader of the deployed files, judging with the same rules.
     * @param string $environment The environment the files are for.
     * @throws moodle_exception When the environment is invalid or the source cannot be read.
     */
    public function __construct(presetshelper $rules, policy_reader $reader, string $environment) {
        if (!policy_export::is_valid_environment($environment)) {
            throw new moodle_exception('export_invalidenvironment', 'tool_configascode');
        }
        $this->rules = $rules;
        $this->environment = helper::normalise_environment($environment);
        $this->deployed = $reader->read($this->environment);
        $this->build_rows();
    }

    /**
     * The normalised environment the files are for.
     *
     * @return string
     */
    public function get_environment(): string {
        return $this->environment;
    }

    /**
     * The table as the browser may receive it: no refused value, long values as excerpts.
     *
     * @return array An array with 'environment' (string); 'sections' (list of 'id', 'type' (a SECTION_ constant), 'path'
     *     (string[], the admin tree's category names then the page's, empty for the other types), 'page' (?string,
     *     the settings page's name) and 'rows', see {@see self::row_view()}); 'themes' (string[], left out);
     *     'messages' (string[], what the rules left out of the source); 'deployed' (keyed 'env', 'common', 'envinitial'
     *     and 'commoninitial', each with 'file', 'exists' and 'unread', see {@see policy_reader::read()}); 'lost', see
     *     {@see self::lost_lines()}.
     */
    public function get_table(): array {
        $sections = [];
        foreach ($this->sections as $id => $section) {
            $sections[$id] = $section + ['id' => $id, 'rows' => []];
        }
        foreach ($this->rows as $row) {
            $sections[$row['section']]['rows'][] = $this->row_view($row);
        }
        return [
            'environment' => $this->environment,
            'sections' => array_values(array_filter($sections, fn(array $section): bool => $section['rows'] !== [])),
            'themes' => $this->themes,
            'messages' => $this->leftout,
            'deployed' => $this->deployed_summary(),
            'lost' => $this->lost_lines(),
        ];
    }

    /**
     * Builds both files from the rows marked on the page.
     *
     * Every choice is checked before anything is generated: a choice is an array with 'key' and 'kind' (strings) and
     * an optional 'keep' (bool); anything else it carries, a value included, is ignored. Refused: more choices than
     * rows, a choice of another shape, a key the table does not list, a refused row, a kind that is not a KIND_
     * constant or not one the row accepts ({@see self::kinds()}), 'keep' on a row the deployed files do not
     * declare, the same key twice. Every value written comes from the server: the source, or the deployed file when
     * the row keeps it or only the file declares it.
     *
     * @param array $choices List of choices.
     * @return array An array with 'environment'; 'forced' and 'initial', each null when nothing is marked for that
     *     file, else an array with 'filename' and 'content'; 'messages' (string[]: review messages of the marked rows,
     *     then what the rules left out of the source), 'review' and 'leftout' (the two parts); 'comparison' ('forced'
     *     and 'initial', each with 'added', 'changed' and 'removed', lists of row keys, against the deployed environment
     *     file, each 'removed' also naming the plugins of the layer's common file a new list drops); 'unread' (by file id, the
     *     deployed files' unread lines, see {@see policy_reader::read()}); 'lost', see {@see self::lost_lines()};
     *     'replacescommon' (the lines of common.php a new list replaces, see {@see self::unreadable_common_list()}).
     * @throws moodle_exception export_invalidchoice, export_unknownsetting or export_refusedsetting, before any output.
     */
    public function build(array $choices): array {
        $marked = $this->validate_choices($choices);

        $forced = [];
        $initial = [];
        $denylist = [];
        $initialdenylist = [];
        $messages = [];
        foreach ($this->rows as $key => $row) {
            if (!isset($marked[$key]) || $marked[$key]['kind'] === self::KIND_LEAVE_OUT) {
                continue;
            }
            if ($row['type'] === 'plugin') {
                if ($marked[$key]['kind'] === self::KIND_FORCED) {
                    $denylist[$key] = $row['plugin'];
                } else {
                    $initialdenylist[$key] = $row['plugin'];
                }
                continue;
            }
            $usefile = $marked[$key]['keep'] || !$row['insource'];
            $stored = $usefile ? $row['deployed']['value'] : $row['value'];
            $value = $usefile ? $row['deployed']['php'] : $row['value'];
            if (is_array($value)) {
                $value = $stored;
            }
            $setting = ['plugin' => $row['plugin'], 'name' => $row['name'], 'value' => $value, 'stored' => $stored];
            if ($marked[$key]['kind'] === self::KIND_FORCED) {
                $forced[$key] = $setting;
            } else {
                // The initial file takes the form core reads: an array for a multiple choice, a duration and the like.
                [, $form] = initial_value::from_stored($this->setting($row['plugin'], $row['name']), $stored);
                $initial[$key] = is_array($form) ? ['value' => $form] + $setting : $setting;
            }
            foreach ($row['review'] as $code) {
                $messages[] = presetshelper::review_message($code, $row['plugin'], $row['name']);
            }
        }

        $strip = fn(array $settings): array => array_values(array_map(
            fn(array $setting): array => array_diff_key($setting, ['stored' => true]),
            $settings
        ));
        $forcedtext = null;
        if ($forced || $denylist) {
            $forcedtext = $this->rules->render_forced_policy($strip($forced), array_values($denylist));
        }
        $initialtext = null;
        if ($initial || $initialdenylist) {
            $initialtext = $this->rules->render_initial_policy($strip($initial), array_values($initialdenylist));
        }

        $files = $this->deployed['files'];
        $forcedcomparison = self::compare(
            array_map(fn(array $s): string => $s['stored'], $forced) + array_map(fn(): string => '', $denylist),
            self::declared($files['env'])
        );
        $initialcomparison = self::compare(
            array_map(fn(array $s): string => $s['stored'], $initial) + array_map(fn(): string => '', $initialdenylist),
            self::declared($files['envinitial'])
        );
        $forcedcomparison['removed'] = array_merge($forcedcomparison['removed'], $this->dropped_common('env', $denylist));
        $initialcomparison['removed'] = array_merge(
            $initialcomparison['removed'],
            $this->dropped_common('envinitial', $initialdenylist)
        );
        return [
            'environment' => $this->environment,
            'forced' => ($forcedtext === null) ? null : ['filename' => $this->environment . '.php', 'content' => $forcedtext],
            'initial' => ($initialtext === null) ? null : [
                'filename' => $this->environment . helper::INITIAL_SUFFIX,
                'content' => $initialtext,
            ],
            'messages' => array_merge($messages, $this->leftout),
            'review' => $messages,
            'leftout' => $this->leftout,
            'comparison' => [
                'forced' => $forcedcomparison,
                'initial' => $initialcomparison,
            ],
            'unread' => array_map(fn(array $file): array => $file['unread'], $files),
            'lost' => $this->lost_lines(),
            'replacescommon' => $denylist ? $this->unreadable_common_list() : [],
        ];
    }

    /**
     * The plugins of a layer's common list that a new list of the environment's file drops: a list in the new file
     * replaces the common one, so where that was in effect, what the new list leaves out is removed too.
     *
     * @param string $file The environment file of the layer, 'env' or 'envinitial'.
     * @param array $list The new list, components by row key; empty when the new file writes none.
     * @return string[] Row keys.
     */
    private function dropped_common(string $file, array $list): array {
        if (!$list || $this->env_writes_list($file)) {
            return [];
        }
        $dropped = [];
        foreach (array_keys($this->deployed['files'][self::COMMON_FILES[$file]]['denylist']) as $component) {
            if (!isset($list[self::PLUGIN_KEY . $component])) {
                $dropped[] = self::PLUGIN_KEY . $component;
            }
        }
        return $dropped;
    }

    /**
     * Whether a deployed environment file sets a list of disabled plugins of its own, so that its layer's common file's
     * is not in effect there: the block (the converter's in the forced file, the initial denylist's in the initial
     * file), a line of the list the reader cannot read, or a file not read at all, of which nothing can be said.
     *
     * @param string $file 'env' or 'envinitial'.
     * @return bool
     */
    private function env_writes_list(string $file = 'env'): bool {
        $env = $this->deployed['files'][$file];
        $listline = ($file === 'env') ? self::DENYLIST_SETTING : substr(policy_reader::INITIAL_LISTS['denylist'], 1);
        foreach ($env['unread'] as $line) {
            if ($line['line'] === 0 || $line['name'] === $listline) {
                return true;
            }
        }
        return $env['haslist'];
    }

    /**
     * The lines of common.php that set the list of disabled plugins in a way the reader cannot read: the setting
     * assigned otherwise than by the converter's block, or an entry of that block that is no component.
     *
     * @return array List of 'line' and 'name', never a value.
     */
    private function unreadable_common_list(): array {
        $common = $this->deployed['files']['common'];
        return array_values(array_filter(
            $common['unread'],
            fn(array $line): bool => $line['name'] === self::DENYLIST_SETTING
                || ($common['haslist'] && $line['name'] === 'denylist')
        ));
    }

    /**
     * The posted choices a table can start from again after a refusal: those {@see self::build()} would accept.
     *
     * A choice of another shape, of a key the table does not list, of a refused row or of a kind its row does not accept
     * is dropped; a 'keep' on a row the deployed files do not declare is cleared. Nothing else of a choice is returned.
     *
     * @param array $choices The choices posted.
     * @return array{0: array, 1: int} The choices kept (each with 'key', 'kind' and 'keep') and how many were dropped.
     */
    public function restorable_choices(array $choices): array {
        $kept = [];
        $dropped = 0;
        foreach ($choices as $choice) {
            $key = is_array($choice) ? ($choice['key'] ?? null) : null;
            $row = is_string($key) ? ($this->rows[$key] ?? null) : null;
            if ($row === null || !in_array($choice['kind'] ?? null, self::kinds($row), true)) {
                $dropped++;
                continue;
            }
            $kept[$key] = [
                'key' => $key,
                'kind' => $choice['kind'],
                'keep' => ($choice['keep'] ?? false) === true && $row['deployed'] !== null,
            ];
        }
        return [array_values($kept), $dropped];
    }

    /**
     * The lines of the deployed environment files that no row can carry into the new files, beside the unread ones.
     *
     * Every declaration of a setting whose value in the source is refused; and, for a setting or a plugin both files
     * declare, the initial one, since its row starts forced and goes to one file at most; and every entry of the initial
     * file's allowlist, which no row carries.
     *
     * @return array By file id ('env' and 'envinitial'), lists of 'line', 'name' ('plugin/name', or the component of a
     *     plugin row) and 'reason' (a LOST_ constant), in the order of the file.
     */
    private function lost_lines(): array {
        $lost = ['env' => [], 'envinitial' => []];
        foreach ($this->rows as $row) {
            $name = ($row['type'] === 'plugin') ? $row['plugin'] : $row['plugin'] . '/' . $row['name'];
            if ($row['refusal'] !== null) {
                foreach ($row['declaredin'] as $file => $line) {
                    $lost[$file][] = ['line' => $line, 'name' => $name, 'reason' => self::LOST_REFUSED];
                }
            } else if ($row['type'] === 'setting' && !$row['initial'] && isset($row['declaredin']['envinitial'])) {
                $lost['envinitial'][] = [
                    'line' => $row['declaredin']['envinitial'],
                    'name' => $name,
                    'reason' => self::LOST_UNSUPPORTED,
                ];
            } else if (count($row['declaredin']) > 1) {
                $lost['envinitial'][] = [
                    'line' => $row['declaredin']['envinitial'],
                    'name' => $name,
                    'reason' => self::LOST_BOTH,
                ];
            }
        }
        foreach ($this->deployed['files']['envinitial']['allowlist'] as $component => $line) {
            $lost['envinitial'][] = ['line' => $line, 'name' => $component, 'reason' => self::LOST_HANDWRITTEN];
        }
        foreach ($lost as &$lines) {
            usort($lines, fn(array $a, array $b): int => $a['line'] <=> $b['line']);
        }
        return $lost;
    }

    /**
     * Checks every choice, before anything is built.
     *
     * @param array $choices The choices posted.
     * @return array Marked rows by key, each with 'kind' and 'keep'.
     * @throws moodle_exception On the first choice refused.
     */
    private function validate_choices(array $choices): array {
        if (count($choices) > count($this->rows)) {
            throw new moodle_exception('export_invalidchoice', 'tool_configascode');
        }
        $marked = [];
        foreach ($choices as $choice) {
            if (
                !is_array($choice) || !isset($choice['key'], $choice['kind'])
                || !is_string($choice['key']) || !is_string($choice['kind']) || !is_bool($choice['keep'] ?? false)
            ) {
                throw new moodle_exception('export_invalidchoice', 'tool_configascode');
            }
            $row = $this->rows[$choice['key']] ?? null;
            if ($row === null) {
                throw new moodle_exception('export_unknownsetting', 'tool_configascode');
            }
            if ($row['refusal'] !== null) {
                throw new moodle_exception('export_refusedsetting', 'tool_configascode');
            }
            $keep = $choice['keep'] ?? false;
            if (
                !in_array($choice['kind'], self::kinds($row), true) || isset($marked[$choice['key']])
                || ($keep && $row['deployed'] === null)
            ) {
                throw new moodle_exception('export_invalidchoice', 'tool_configascode');
            }
            $marked[$choice['key']] = ['kind' => $choice['kind'], 'keep' => $keep];
        }
        return $marked;
    }

    /**
     * The kinds a row accepts: none when refused; forced or left out for a setting of a section named 'moodle', which
     * as initial would land among core's own custom defaults ({@see presetshelper::render_initial_policy()} refuses
     * it), and for a value core cannot take as an initial one ({@see initial_value::from_stored()}); all three for any
     * other setting and for a plugin row (initial: the initial denylist, applied once when the site is installed).
     *
     * @param array $row A row.
     * @return string[]
     */
    private static function kinds(array $row): array {
        if ($row['refusal'] !== null) {
            return [];
        }
        if ($row['type'] === 'setting' && ($row['plugin'] === 'moodle' || !$row['initial'])) {
            return [self::KIND_FORCED, self::KIND_LEAVE_OUT];
        }
        return [self::KIND_INITIAL, self::KIND_FORCED, self::KIND_LEAVE_OUT];
    }

    /**
     * Builds the rows: the source's settings in the admin tree's order, those the tree does not list, those only the
     * deployed environment files declare, then the plugins disabled by the source, the deployed denylists (forced and
     * initial) or the common files'. The common files' are rows because a list in the new file of a layer replaces the
     * common one.
     *
     * @return void
     */
    private function build_rows(): void {
        $tree = $this->admin_tree();
        $files = $this->deployed['files'];

        $settings = [];
        foreach ($this->rules->get_preset_entries() as $entry) {
            if ($entry['refusal'] === presetshelper::REFUSAL_THEME) {
                $this->themes[] = $entry['plugin'];
            }
            if ($entry['name'] === null || $entry['refusal'] === presetshelper::REFUSAL_SETTING_NAME) {
                $this->leftout[] = presetshelper::refusal_message($entry['refusal'], $entry['plugin'], $entry['name']);
                continue;
            }
            $name = $entry['plugin'] . '/' . $entry['name'];
            if (isset($tree['displayonly'][$name]) && !isset($tree['settings'][$name])) {
                continue;
            }
            if ($entry['refusal'] !== null) {
                $this->leftout[] = presetshelper::refusal_message($entry['refusal'], $entry['plugin'], $entry['name']);
            }
            $settings[$name] = $entry;
        }
        $this->themes = array_values(array_unique($this->themes));

        // The tree's order first, then the source's settings it does not list, then the files' own.
        $ordered = array_intersect_key($tree['settings'], $settings) + $settings;
        foreach (array_keys($ordered) as $name) {
            $section = $tree['settings'][$name]['section'] ?? self::SECTION_NOT_IN_TREE;
            $this->add_setting_row($name, $settings[$name], $tree['settings'][$name] ?? null, $section);
        }
        $fileonly = array_diff_key($files['env']['entries'] + $files['envinitial']['entries'], $settings);
        foreach ($fileonly as $name => $entry) {
            $this->add_setting_row($name, null, $tree['settings'][$name] ?? null, self::SECTION_FILE_ONLY, $entry);
        }

        $this->sections = array_intersect_key($tree['sections'], array_flip(array_column($this->rows, 'section')));
        foreach ([self::SECTION_NOT_IN_TREE, self::SECTION_FILE_ONLY] as $type) {
            $this->sections[$type] = ['type' => $type, 'path' => [], 'page' => null];
        }

        $disabled = array_flip($this->rules->get_denylist());
        array_push($this->leftout, ...$this->rules->get_plugin_state_notices());
        $deployed = $files['env']['denylist'] + $files['common']['denylist'] + $files['envinitial']['denylist']
            + $files['commoninitial']['denylist'];
        foreach (array_keys($disabled + $deployed) as $component) {
            $declaredin = [];
            $kind = null;
            foreach ([self::KIND_INITIAL => 'envinitial', self::KIND_FORCED => 'env'] as $filekind => $file) {
                if (isset($files[$file]['denylist'][$component])) {
                    $declaredin[$file] = $files[$file]['denylist'][$component];
                    $kind = $filekind;
                }
            }
            $this->rows[self::PLUGIN_KEY . $component] = [
                'key' => self::PLUGIN_KEY . $component,
                'type' => 'plugin',
                'plugin' => $component,
                'name' => null,
                'label' => null,
                'page' => null,
                'section' => self::SECTION_PLUGINS,
                'insource' => isset($disabled[$component]),
                'value' => null,
                'default' => null,
                'refusal' => null,
                'review' => [],
                'deployed' => ($kind === null) ? null : ['kind' => $kind],
                'incommon' => isset($files['common']['denylist'][$component])
                    || isset($files['commoninitial']['denylist'][$component]),
                'declaredin' => $declaredin,
                'initial' => true,
            ];
        }
        $this->sections[self::SECTION_PLUGINS] = ['type' => self::SECTION_PLUGINS, 'path' => [], 'page' => null];
    }

    /**
     * Adds one setting row.
     *
     * @param string $name 'plugin/name'.
     * @param ?array $entry The source's entry, null for a setting only the files declare.
     * @param ?array $tree What the admin tree says of the setting, null when it does not list it.
     * @param string $section Section id.
     * @param ?array $fileentry The deployed file's entry, for a setting only the files declare.
     * @return void
     */
    private function add_setting_row(string $name, ?array $entry, ?array $tree, string $section, ?array $fileentry = null): void {
        $files = $this->deployed['files'];
        $plugin = ($entry !== null) ? $entry['plugin'] : $fileentry['plugin'];
        $setting = ($entry !== null) ? $entry['name'] : $fileentry['name'];
        $classified = $entry ?? ['value' => null] + $this->rules->classify($plugin, $setting, $fileentry['value']);

        $deployed = null;
        $declaredin = [];
        foreach ([self::KIND_FORCED => 'env', self::KIND_INITIAL => 'envinitial'] as $kind => $file) {
            if (isset($files[$file]['entries'][$name])) {
                $declaredin[$file] = $files[$file]['entries'][$name]['line'];
                $deployed ??= ['kind' => $kind] + $files[$file]['entries'][$name];
            }
        }
        // Every value the row could write as initial must be one core takes.
        $initial = empty($tree['forcedonly']);
        foreach ([$classified['value'], $files['envinitial']['entries'][$name]['value'] ?? null] as $candidate) {
            if ($candidate !== null && $classified['refusal'] === null) {
                $initial = $initial && initial_value::from_stored($this->setting($plugin, $setting), $candidate)[0];
            }
        }
        $this->rows[self::SETTING_KEY . $name] = [
            'initial' => $initial,
            'key' => self::SETTING_KEY . $name,
            'type' => 'setting',
            'plugin' => $plugin,
            'name' => $setting,
            'label' => $tree['label'] ?? null,
            'page' => $tree['page'] ?? null,
            'section' => $section,
            'insource' => $entry !== null,
            'value' => $classified['value'],
            'default' => $tree['default'] ?? null,
            'flag' => !empty($tree['flag']),
            'owner' => $tree['owner'] ?? null,
            'refusal' => $classified['refusal'],
            'review' => $classified['review'],
            'deployed' => $deployed,
            'incommon' => isset($files['common']['entries'][$name]) || isset($files['commoninitial']['entries'][$name]),
            'declaredin' => $declaredin,
        ];
    }

    /**
     * One row as the browser may receive it.
     *
     * @param array $row A row.
     * @return array An array with 'key' ('s:plugin/name' or 'd:component'), 'type' ('setting' or 'plugin'), 'plugin'
     *     ('none' for core; the component for a plugin row), 'name' (null for a plugin row), 'label' (?string, plain
     *     text from the admin tree), 'page' (?string), 'insource' (bool), 'value' and 'default' (?array, see
     *     {@see self::value_view()}; null when refused or absent), 'changed' (bool: the source's value is not core's
     *     default, or core has none), 'refusal' (?string), 'review' (string[]), 'deployed' (null, or 'kind', 'value'
     *     (?array, null when refused or for a plugin row), 'differs' (bool) and 'difference' (null, or 'offset',
     *     'value' and 'file': excerpts around the first difference of a long value)), 'incommon' (bool), 'lostfrom'
     *     (string[]: for a refused row, the KIND_ of each environment file that declares it), 'inboth' (bool: both
     *     environment files declare it and it is not refused), 'choice' (the KIND_ the export starts from: the deployed
     *     kind; for a plugin a common file disables where the environment file of its layer sets no list of its own,
     *     that layer's kind, forced first; else left out), 'kinds' (string[] it accepts) and 'owner' (?string: for a
     *     flag or the minutes stored beside a setting, the key of that setting's row in the same section).
     */
    private function row_view(array $row): array {
        $refused = $row['refusal'] !== null;
        $deployed = null;
        if ($row['deployed'] !== null) {
            $filevalue = $row['deployed']['value'] ?? null;
            $differs = ($row['type'] === 'plugin') ? !$row['insource'] : ($row['insource']
                && !initial_value::same($this->setting($row['plugin'], $row['name']), (string)$row['value'], (string)$filevalue));
            $deployed = [
                'kind' => $row['deployed']['kind'],
                'value' => ($refused || $filevalue === null) ? null : self::value_view($filevalue),
                'differs' => $differs,
                'difference' => (!$refused && $differs && $filevalue !== null && $row['value'] !== null
                    && (self::is_long($row['value']) || self::is_long($filevalue)))
                    ? self::difference($row['value'], $filevalue) : null,
            ];
        }
        $start = $row['deployed']['kind'] ?? null;
        if ($start === null && $row['type'] === 'plugin') {
            $files = $this->deployed['files'];
            if (isset($files['common']['denylist'][$row['plugin']]) && !$this->env_writes_list()) {
                $start = self::KIND_FORCED;
            } else if (isset($files['commoninitial']['denylist'][$row['plugin']]) && !$this->env_writes_list('envinitial')) {
                $start = self::KIND_INITIAL;
            }
        }
        if (!in_array($start, self::kinds($row), true)) {
            $start = null;
        }
        $filekinds = ['env' => self::KIND_FORCED, 'envinitial' => self::KIND_INITIAL];
        return [
            'key' => $row['key'],
            'type' => $row['type'],
            'plugin' => $row['plugin'],
            'name' => $row['name'],
            'label' => $row['label'],
            'page' => $row['page'],
            'insource' => $row['insource'],
            'value' => ($refused || $row['value'] === null) ? null : self::value_view($row['value']),
            'default' => ($refused || $row['default'] === null) ? null : self::value_view($row['default']),
            'changed' => $row['insource'] && $row['type'] === 'setting' && ($row['default'] === null
                // The table holds an unticked flag as '' or '0'.
                || ($row['flag'] ? (int)$row['value'] !== (int)$row['default'] : $row['value'] !== $row['default'])),
            'refusal' => $row['refusal'],
            'review' => $row['review'],
            'deployed' => $deployed,
            'incommon' => $row['incommon'],
            'lostfrom' => $refused ? array_values(array_intersect_key($filekinds, $row['declaredin'])) : [],
            'inboth' => !$refused && count($row['declaredin']) > 1,
            'choice' => $refused ? self::KIND_LEAVE_OUT : ($start ?? self::KIND_LEAVE_OUT),
            'kinds' => self::kinds($row),
            'owner' => $this->owner($row),
        ];
    }

    /**
     * The row of the setting a companion row is stored beside, when the table lists it in the same section: the page
     * lists the two together.
     *
     * @param array $row A row.
     * @return ?string The setting row's key.
     */
    private function owner(array $row): ?string {
        $owner = ($row['owner'] ?? null) === null ? null : $this->rows[self::SETTING_KEY . $row['owner']] ?? null;
        return ($owner !== null && $owner['section'] === $row['section']) ? $owner['key'] : null;
    }

    /**
     * What the browser receives of a value: the whole of a short one, the start of the first line of a long one.
     *
     * @param string $value The whole value.
     * @return array An array with 'text', 'truncated' (bool), 'length' (characters) and 'lines'.
     */
    private static function value_view(string $value): array {
        $value = self::utf8($value);
        $length = \core_text::strlen($value);
        $lines = substr_count($value, "\n") + 1;
        $truncated = self::is_long($value);
        $text = $truncated ? \core_text::substr(rtrim(explode("\n", $value, 2)[0], "\r"), 0, self::LONG_VALUE) : $value;
        return ['text' => $text, 'truncated' => $truncated, 'length' => $length, 'lines' => $lines];
    }

    /**
     * Whether a value is sent as an excerpt: over LONG_VALUE characters, or on more than one line.
     *
     * @param string $value The value.
     * @return bool
     */
    private static function is_long(string $value): bool {
        return str_contains($value, "\n") || \core_text::strlen(self::utf8($value)) > self::LONG_VALUE;
    }

    /**
     * Excerpts of two values around their first difference.
     *
     * @param string $value The source's value.
     * @param string $file The deployed file's value.
     * @return array An array with 'offset' (characters before the difference), 'value' and 'file' (excerpts of at most
     *     LONG_VALUE characters starting DIFFERENCE_BEFORE characters before it).
     */
    private static function difference(string $value, string $file): array {
        $value = self::utf8($value);
        $file = self::utf8($file);
        $prefix = substr($value, 0, strspn($value ^ $file, "\0"));
        while ($prefix !== '' && !mb_check_encoding($prefix, 'UTF-8')) {
            $prefix = substr($prefix, 0, -1);
        }
        $offset = \core_text::strlen($prefix);
        $start = max(0, $offset - self::DIFFERENCE_BEFORE);
        return [
            'offset' => $offset,
            'value' => \core_text::substr($value, $start, self::LONG_VALUE),
            'file' => \core_text::substr($file, $start, self::LONG_VALUE),
        ];
    }

    /**
     * A value made valid UTF-8, so the page's JSON can carry it: invalid bytes become '?'.
     *
     * @param string $value The value.
     * @return string
     */
    private static function utf8(string $value): string {
        return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    }

    /**
     * What a deployed file declares, by row key, as the configuration table would hold it.
     *
     * @param array $file One file of the reader's result.
     * @return array<string, string>
     */
    private static function declared(array $file): array {
        $declared = [];
        foreach ($file['entries'] as $name => $entry) {
            $declared[self::SETTING_KEY . $name] = $entry['value'];
        }
        foreach (array_keys($file['denylist']) as $component) {
            $declared[self::PLUGIN_KEY . $component] = '';
        }
        return $declared;
    }

    /**
     * What a new file adds, changes and removes against the deployed one.
     *
     * @param array $new Values of the new file by row key.
     * @param array $old Values of the deployed file by row key.
     * @return array An array with 'added', 'changed' and 'removed', lists of row keys.
     */
    private static function compare(array $new, array $old): array {
        $changed = array_keys(array_filter(
            array_intersect_key($new, $old),
            fn(string $value, string $key): bool => $value !== $old[$key],
            ARRAY_FILTER_USE_BOTH
        ));
        return [
            'added' => array_keys(array_diff_key($new, $old)),
            'changed' => $changed,
            'removed' => array_keys(array_diff_key($old, $new)),
        ];
    }

    /**
     * The deployed files, without their entries: whether each exists and its unread lines.
     *
     * @return array By file id, each with 'file', 'exists' and 'unread'.
     */
    private function deployed_summary(): array {
        return array_map(
            fn(array $file): array => array_intersect_key($file, array_flip(['file', 'exists', 'unread'])),
            $this->deployed['files']
        );
    }

    /**
     * The admin tree as the current user sees it: settings pages in order and every setting's label, page and core
     * default.
     *
     * Built from the full tree only for a holder of moodle/site:config, as {@see presetshelper} reads its classes; for
     * anyone else no page is listed and every row falls in the "not in the tree" section.
     *
     * @return array An array with 'sections' (by id 'page:<name>': 'type', 'path', 'page') and 'settings' (by
     *     'plugin/name', lower-cased: 'label', 'page', 'section', 'default', and 'forcedonly', 'flag' and 'owner' (the
     *     setting's own 'plugin/name') for what is stored beside a setting, see {@see companion_settings}), both in the
     *     tree's order, each setting followed by what is stored beside it.
     */
    private function admin_tree(): array {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $tree = ['sections' => [], 'settings' => [], 'displayonly' => []];
        if (has_capability('moodle/site:config', \context_system::instance())) {
            self::collect_tree(admin_get_root(false, true)->children, [], $tree);
        }
        return $tree;
    }

    /**
     * Adds the pages and settings of an admin tree branch.
     *
     * @param array $children Children of an admin category.
     * @param string[] $path Names of the categories above.
     * @param array $tree The tree so far.
     * @return void
     */
    private static function collect_tree(array $children, array $path, array &$tree): void {
        foreach ($children as $child) {
            if ($child instanceof \admin_category) {
                self::collect_tree($child->children, array_merge($path, [(string)$child->visiblename]), $tree);
                continue;
            }
            if (!($child instanceof \admin_settingpage) || !is_object($child->settings)) {
                continue;
            }
            $section = 'page:' . $child->name;
            $tree['sections'][$section] = [
                'type' => self::SECTION_PAGE,
                'path' => array_merge($path, [(string)$child->visiblename]),
                'page' => $child->name,
            ];
            foreach ($child->settings as $setting) {
                $plugin = ($setting->plugin === '' || $setting->plugin === null) ? 'none' : $setting->plugin;
                $key = strtolower($plugin . '/' . $setting->name);
                // A heading, a description or a list of plugins stores nothing, so there is nothing to export.
                if ($setting->nosave) {
                    $tree['displayonly'][$key] = true;
                    continue;
                }
                $tree['settings'][$key] ??= [
                    'label' => (string)$setting->visiblename,
                    'page' => $child->name,
                    'section' => $section,
                    'default' => self::core_default($setting),
                ];
                // A row of their own beside the setting, never an initial one. Minutes have no default, as the hour has none.
                foreach (companion_settings::of($setting) as $name => $companion) {
                    $tree['settings'][strtolower($plugin . '/' . $name)] ??= [
                        'label' => $setting->visiblename . ($companion['flag'] ? ' (' . $companion['label'] . ')' : ''),
                        'page' => $child->name,
                        'section' => $section,
                        'default' => $companion['default'],
                        'forcedonly' => true,
                        'flag' => $companion['flag'],
                        'owner' => $key,
                    ];
                }
            }
        }
    }

    /**
     * Core's own default of a setting, as the configuration table would hold it, or null when it cannot be told.
     *
     * Read from the defaultsetting property, never get_defaultsetting(), which returns local/defaults.php's value: on
     * a site that loads the initial files that would be the initial value, and a "changed" built on it would hide
     * exactly the settings the initial file declares.
     *
     * @param \admin_setting $setting The setting.
     * @return ?string
     */
    private static function core_default(\admin_setting $setting): ?string {
        $default = $setting->defaultsetting;
        if (is_array($default) && array_key_exists('value', $default)) {
            // The with_advanced and with_lock settings keep the value beside their flags.
            $default = $default['value'];
        }
        if (is_bool($default)) {
            return $default ? '1' : '0';
        }
        if (is_scalar($default)) {
            return trim((string)$default);
        }
        return is_array($default) ? initial_value::to_stored($setting, $default) : null;
    }

    /**
     * The admin setting of a row, which says what form its initial value takes.
     *
     * Only for a holder of moodle/site:config, as {@see self::admin_tree()} reads the tree.
     *
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $name Setting name.
     * @return ?\admin_setting
     */
    private function setting(string $plugin, string $name): ?\admin_setting {
        $this->settings ??= has_capability('moodle/site:config', \context_system::instance()) ? initial_value::settings() : [];
        return $this->settings[$plugin . '/' . $name] ?? null;
    }
}
