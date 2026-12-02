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

namespace tool_configascode;

use moodle_exception;
use SimpleXMLElement;

/**
 * Helper to convert a Moodle admin preset XML file into a configascode policy PHP file.
 *
 * Parses the XML itself rather than through core_adminpresets\manager, and turns the ADMIN_SETTINGS
 * section into $CFG lines and the disabled entries of the PLUGINS section into a plugin denylist.
 *
 * The output is PHP that config.php includes on every request, so nothing from the XML reaches it except
 * through var_export(): names are checked against a strict pattern, bootstrap keys are refused, the source
 * path appears only as a cleaned base name, and the whole text is tokenised before it is returned.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class presetshelper {
    /** @var string The source preset XML file path. */
    protected string $presetfilepath;

    /** @var ?SimpleXMLElement The parsed XML payload. */
    protected ?SimpleXMLElement $xml = null;

    /** @var string[] What the conversion skipped and why, for the CLI to print. */
    protected array $messages = [];

    /** A setting name, as config and config_plugins hold them. */
    private const SETTING_NAME_PATTERN = '/^[a-z][a-z0-9_]*$/';

    /** A plugin name: frankenstyle, a legacy config_plugins name (backup, quiz), or core's 'a/b' preset form. */
    private const PLUGIN_NAME_PATTERN = '/^[a-z][a-z0-9_]*(\/[a-z][a-z0-9_]*)?$/';

    /** Names a generated policy may call or use as constants; anything else fails the token check. */
    private const ALLOWED_IDENTIFIERS = ['implode', 'true', 'false', 'null'];

    /** Variables a generated policy may use: core's configuration object and the denylist it builds. */
    private const ALLOWED_VARIABLES = ['$CFG', '$denylist'];

    /** Tokens of no effect, or that every generated text may carry in any number. */
    private const ALLOWED_TOKENS = [
        T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OBJECT_OPERATOR, T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DIR,
    ];

    /** The single-character tokens a generated policy uses: subscripts, assignment, statements, calls, concatenation, sign. */
    private const ALLOWED_CHARACTERS = ['[', ']', '=', ';', ',', '(', ')', '.', '-'];

    /**
     * Create a helper for the supplied preset XML file.
     *
     * @param string $presetfilepath The preset XML file path.
     */
    public function __construct(string $presetfilepath) {
        $this->presetfilepath = $presetfilepath;
    }

    /**
     * Load and parse the preset XML file.
     *
     * @return SimpleXMLElement Parsed XML.
     * @throws moodle_exception If the file does not exist, cannot be read, is empty, or contains invalid XML.
     */
    public function load_preset(): SimpleXMLElement {
        if ($this->xml !== null) {
            return $this->xml;
        }

        if (!is_file($this->presetfilepath)) {
            throw new moodle_exception('filenotfound', 'error', '', $this->presetfilepath);
        }

        $xmlcontent = $this->read_preset_file();
        if ($xmlcontent === false) {
            throw new moodle_exception('filenotreadable', 'error', '', $this->presetfilepath);
        }
        if (trim($xmlcontent) === '') {
            throw new moodle_exception(
                'emptypresetfile',
                'tool_configascode',
                '',
                $this->presetfilepath
            );
        }

        // Suppress parser diagnostics and block network access without changing
        // libxml's process-wide error mode or leaking parser state to other code.
        $xml = simplexml_load_string(
            $xmlcontent,
            \SimpleXMLElement::class,
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );

        if ($xml === false || $xml === null) {
            throw new moodle_exception(
                'invalidpresetxml',
                'tool_configascode',
                '',
                $this->presetfilepath
            );
        }

        $this->xml = $xml;
        return $xml;
    }

    /**
     * Read the raw preset XML file contents.
     *
     * Separated for testability so unreadable-file handling can be covered
     * without relying on platform-specific filesystem permissions.
     *
     * @return string|false File contents, or false when the file cannot be read.
     */
    protected function read_preset_file(): string|false {
        return file_get_contents($this->presetfilepath);
    }

    /**
     * Generate the policy PHP content from the ADMIN_SETTINGS and PLUGINS sections.
     *
     * @return string Policy PHP content.
     * @throws moodle_exception When the preset cannot be loaded, see load_preset().
     */
    public function get_policy_content(): string {
        $xml = $this->load_preset();

        $this->messages = [];
        $lines = $this->build_policy_header();
        $lines = $this->append_admin_settings($xml, $lines);
        $lines = $this->append_denylist_settings($xml, $lines);
        $lines[] = '';
        $lines[] = '// phpcs:enable';
        $lines[] = '';

        $source = implode("\n", $lines);
        $this->require_valid_policy_source($source);
        return $source;
    }

    /**
     * What the last get_policy_content() skipped and why.
     *
     * @return string[]
     */
    public function get_messages(): array {
        return $this->messages;
    }

    /**
     * Refuses generated text that is not exactly the shape this class emits.
     *
     * An allowlist: the text must parse, open PHP once at its start and never leave it, carry one docblock,
     * require one file, and hold only the tokens of ALLOWED_TOKENS, the variables of ALLOWED_VARIABLES, the
     * characters of ALLOWED_CHARACTERS, a name after '->' (a property, never called) and the identifiers of
     * ALLOWED_IDENTIFIERS. A bracket opens a call only after require_once or implode.
     *
     * @param string $source Generated policy source.
     * @return void
     * @throws moodle_exception When the text fails any of those checks.
     */
    protected function require_valid_policy_source(string $source): void {
        try {
            $tokens = token_get_all($source, TOKEN_PARSE);
        } catch (\ParseError $e) {
            throw new moodle_exception('invalidgeneratedpolicy', 'tool_configascode', '', null, $e->getMessage());
        }

        $doccomments = 0;
        $requires = 0;
        $previous = null;
        foreach ($tokens as $index => $token) {
            $id = is_array($token) ? $token[0] : $token;
            $text = is_array($token) ? $token[1] : $token;
            if (!$this->is_allowed_policy_token($id, $text, $index, $previous)) {
                throw new moodle_exception(
                    'invalidgeneratedpolicy',
                    'tool_configascode',
                    '',
                    null,
                    is_int($id) ? token_name($id) : ($id === chr(96) ? 'backtick' : 'character')
                );
            }
            $doccomments += ($id === T_DOC_COMMENT) ? 1 : 0;
            $requires += ($id === T_REQUIRE_ONCE) ? 1 : 0;
            if (!in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $previous = match (true) {
                    $id !== T_STRING => $id,
                    $previous === T_OBJECT_OPERATOR => 'property',
                    default => strtolower($text),
                };
            }
        }
        if ($doccomments !== 1 || $requires !== 1) {
            throw new moodle_exception('invalidgeneratedpolicy', 'tool_configascode', '', null, 'shape');
        }
    }

    /**
     * Whether one token of a generated policy is one this class emits, given the token before it.
     *
     * @param int|string $id Token id, or the character for a single-character token.
     * @param string $text Token text.
     * @param int $index Position of the token in the text.
     * @param int|string|null $previous The previous token that is not whitespace or a comment: its id, the
     *     lower-cased text of a name ('property' after '->'), or the character; null at the start.
     * @return bool
     */
    private function is_allowed_policy_token(int|string $id, string $text, int $index, int|string|null $previous): bool {
        if (is_string($id)) {
            // A bracket opens a call only after require_once or implode; a backtick is not in the list.
            return in_array($id, self::ALLOWED_CHARACTERS, true)
                && ($id !== '(' || in_array($previous, [T_REQUIRE_ONCE, 'implode'], true));
        }
        return match (true) {
            $id === T_OPEN_TAG => $index === 0,
            $id === T_REQUIRE_ONCE => true,
            $id === T_VARIABLE => in_array($text, self::ALLOWED_VARIABLES, true),
            // A name after '->' is a $CFG property, never a call; any other name is an identifier.
            $id === T_STRING => $previous === T_OBJECT_OPERATOR
                || in_array(strtolower($text), self::ALLOWED_IDENTIFIERS, true),
            default => in_array($id, self::ALLOWED_TOKENS, true),
        };
    }

    /**
     * Returns text safe to put in a comment or a CLI line: control characters and comment ends removed.
     *
     * @param string $value Text taken from the preset (a file name, an element name).
     * @return string
     */
    protected static function clean_comment_text(string $value): string {
        $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?? '';
        while (str_contains($value, '*/')) {
            $value = str_replace('*/', '', $value);
        }
        return $value;
    }

    /**
     * Whether a core $CFG key belongs to config.php, so a generated policy must not set it.
     *
     * @param string $name Lower-cased setting name.
     * @return bool
     */
    protected static function is_bootstrap_key(string $name): bool {
        return helper::is_bootstrap_key($name) || helper::has_bootstrap_prefix($name);
    }

    /**
     * Build the generated policy header lines.
     *
     * @return array Header lines.
     */
    protected function build_policy_header(): array {
        return [
            '<?php',
            '// This file is part of Moodle - https://moodle.org/',
            '//',
            '// Moodle is free software: you can redistribute it and/or modify',
            '// it under the terms of the GNU General Public License as published by',
            '// the Free Software Foundation, either version 3 of the License, or',
            '// (at your option) any later version.',
            '//',
            '// Moodle is distributed in the hope that it will be useful,',
            '// but WITHOUT ANY WARRANTY; without even the implied warranty of',
            '// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the',
            '// GNU General Public License for more details.',
            '//',
            '// You should have received a copy of the GNU General Public License',
            '// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.',
            '',
            '/**',
            ' * Configuration as Code policy generated by admin/tool/configascode/cli/convertpresets.php.',
            ' *',
            ' * Source preset: ' . self::clean_comment_text(basename($this->presetfilepath)),
            ' * Generated at: ' . date('Y-m-d H:i:s'),
            ' *',
            ' * @package     tool_configascode',
            ' * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later',
            ' */',
            '',
            '// Coding standards ignored due to no config inclusion or moodle internal check.',
            '// phpcs:disable',
            '',
            'require_once(__DIR__ . \'/common.php\');',
            '',
        ];
    }

    /**
     * Append all admin settings from the preset XML into policy lines.
     *
     * Settings of the NONE plugin become $CFG->name lines, the others forced_plugin_settings lines. Names are
     * lower-cased and '__' in a plugin name becomes '/', as {@see \core_adminpresets\manager::import_preset()} reads them.
     * A name outside SETTING_NAME_PATTERN or PLUGIN_NAME_PATTERN, and a core bootstrap key, is skipped with a message.
     *
     * @param SimpleXMLElement $xml Parsed preset XML.
     * @param array $lines Current lines to append to.
     * @return array Updated policy lines.
     */
    protected function append_admin_settings(SimpleXMLElement $xml, array $lines): array {
        $adminsettings = $xml->ADMIN_SETTINGS;
        if (!isset($adminsettings[0])) {
            return $lines;
        }

        foreach ($adminsettings[0] as $pluginname => $pluginsettings) {
            $plugin = strtolower((string) $pluginname);
            if (str_contains($plugin, '__')) {
                $plugin = str_replace('__', '/', $plugin);
            }
            if (preg_match(self::PLUGIN_NAME_PATTERN, $plugin) !== 1) {
                $this->messages[] = "Skipped plugin '" . self::clean_comment_text($plugin) . "': not a valid plugin name.";
                continue;
            }

            $settings = $pluginsettings->SETTINGS;
            if (!isset($settings[0])) {
                continue;
            }

            foreach ($settings[0]->children() as $settingname => $settingvalue) {
                $setting = strtolower((string) $settingname);
                $value = trim((string) $settingvalue);
                $label = self::clean_comment_text($plugin . '/' . $setting);
                if (preg_match(self::SETTING_NAME_PATTERN, $setting) !== 1) {
                    $this->messages[] = "Skipped setting '{$label}': not a valid setting name.";
                    continue;
                }
                if ($plugin === 'none') {
                    if (self::is_bootstrap_key($setting)) {
                        $this->messages[] = "Skipped setting '{$label}': config.php owns it.";
                        continue;
                    }
                    $lines[] = '$CFG->' . $setting . ' = ' . $this->format_value($value) . ';';
                    continue;
                }

                $lines[] = '$CFG->forced_plugin_settings[' . var_export($plugin, true) . '][' . var_export($setting, true)
                    . '] = ' . $this->format_value($value) . ';';
            }
        }

        return $lines;
    }

    /**
     * Append the generated denylist block when the preset contains disabled plugins.
     *
     * @param SimpleXMLElement $xml Parsed preset XML.
     * @param array $lines Current lines to append to.
     * @return array Updated policy lines.
     */
    protected function append_denylist_settings(SimpleXMLElement $xml, array $lines): array {
        $plugindenylist = $this->build_plugin_denylist($xml);
        if (empty($plugindenylist)) {
            return $lines;
        }

        $lines[] = '$denylist = [];';
        foreach ($plugindenylist as $component) {
            $lines[] = '$denylist[] = ' . var_export($component, true) . ';';
        }
        $lines[] = '$CFG->forced_plugin_settings[\'tool_configascode\'][\'plugindenylist\'] = implode("\n", $denylist);';

        return $lines;
    }

    /**
     * Format a value for PHP policy output.
     *
     * Every value goes through var_export(). A canonical integer ('0', '42', '-3') becomes an int, 'true' or
     * 'false' in any case a boolean, and anything else stays a string: '010' and '1.5' are not numbers PHP
     * should read (an octal, a float the config table would store differently).
     *
     * @param string $value Raw value from the preset XML.
     * @return string The PHP literal of the value.
     */
    protected function format_value(string $value): string {
        if (preg_match('/^(0|-?[1-9][0-9]{0,17})$/', $value) === 1) {
            return var_export((int)$value, true);
        }

        if (strtolower($value) === 'true' || strtolower($value) === 'false') {
            return var_export(strtolower($value) === 'true', true);
        }

        return var_export($value, true);
    }

    /**
     * Build the denylist array from disabled entries in the preset PLUGINS section.
     *
     * @param SimpleXMLElement $xml Parsed preset XML.
     * @return array Array of component names.
     */
    protected function build_plugin_denylist(SimpleXMLElement $xml): array {
        if (!isset($xml->PLUGINS[0])) {
            return [];
        }

        $plugintypes = \core_component::get_plugin_types();
        $denylist = [];

        foreach ($xml->PLUGINS[0]->children() as $plugintype => $plugins) {
            $denylist += $this->collect_denylist_for_type((string) $plugintype, $plugins, $plugintypes);
        }

        return array_values($denylist);
    }

    /**
     * Collect denylist entries for a single plugin type.
     *
     * @param string $plugintype The raw plugin type name.
     * @param SimpleXMLElement $plugins The plugin entries for that type.
     * @param array $plugintypes Known plugin types.
     * @return array<string, string> Denylist components keyed by component name.
     */
    protected function collect_denylist_for_type(string $plugintype, SimpleXMLElement $plugins, array $plugintypes): array {
        $type = strtolower($plugintype);
        if ($type === '' || !isset($plugintypes[$type])) {
            return [];
        }

        $plugininfo = \core_plugin_manager::resolve_plugininfo_class($type);
        if (!class_exists($plugininfo) || !$plugininfo::plugintype_supports_disabling()) {
            return [];
        }

        $denylist = [];
        foreach ($plugins->children() as $pluginname => $pluginvalue) {
            $component = $this->build_deny_component($type, (string) $pluginname, (string) $pluginvalue, $plugintypes);
            if ($component === null) {
                continue;
            }

            $denylist[$component] = $component;
        }

        return $denylist;
    }

    /**
     * Build a denylist component if the XML entry is a valid disabled plugin.
     *
     * @param string $type The plugin type.
     * @param string $rawplugin The raw plugin name.
     * @param string $value The raw XML value.
     * @param array $plugintypes Known plugin types.
     * @return string|null Lower-cased component, e.g. 'mod_forum', or null when the entry is not a valid disabled plugin.
     */
    protected function build_deny_component(string $type, string $rawplugin, string $value, array $plugintypes): ?string {
        if (trim($value) !== '0') {
            return null;
        }

        $component = strtolower($type) . '_' . strtolower($rawplugin);
        [$resolvedtype, $resolvedname] = \core_component::normalize_component($component);
        if (
            !isset($plugintypes[$resolvedtype])
            || !\core_component::is_valid_plugin_name($resolvedtype, $resolvedname)
        ) {
            return null;
        }

        return $component;
    }
}
