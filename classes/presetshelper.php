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
 * A forced value wins over the database at once, so the conversion is where an untrusted preset is judged:
 * settings that name a file or program on the server, this plugin's own settings and secrets are left out
 * with a message, and settings that put markup on every page or steer outbound requests are kept with a
 * message asking for a review.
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

    /** @var ?array Admin setting classes by 'plugin/name', read once from the admin tree. */
    protected ?array $settingclasses = null;

    /** A setting name, as config and config_plugins hold them. */
    private const SETTING_NAME_PATTERN = '/^[a-z][a-z0-9_]*$/';

    /** A plugin name: frankenstyle, a legacy config_plugins name (backup, quiz), or core's 'a/b' preset form. */
    private const PLUGIN_NAME_PATTERN = '/^[a-z][a-z0-9_]*(\/[a-z][a-z0-9_]*)?$/';

    /**
     * Names of path settings, by plugin ('*' for any plugin). A setting the admin tree types as a file is a path
     * setting whatever its name; a name here makes it one whatever its class, since plugins declare file and
     * socket paths as plain text settings ({@see self::is_path_setting()}).
     */
    private const PATH_NAME_PATTERNS = [
        '*' => '/^pathto|^(?:alternate)?ssl_(?:cert|key|cainfo|capath)$/',
        'none' => '/^(?:aspellpath|geoip2file)$/',
        'filter_tex' => '/^path/',
        'filter_algebra' => '/^path/',
        'enrol_flatfile' => '/^location$/',
    ];

    /**
     * Narrow secret names the converter leaves out besides core's adminpresets/sensiblesettings list and the
     * password setting classes. Narrower than {@see policy_sync::SECRET_PATTERN}, which would drop passwordpolicy
     * and minpasswordlength.
     */
    private const SECRET_NAME_PATTERN = '/_pass|pass$|password$|_pw$|pwd|secret|token|api_?key|private_?key'
        . '|(?:encryption|signing|access|auth)_?key|jwt|salt|hmac|(?:^|_)dsn(?:$|_)|credential|bearer/';

    /** Admin setting classes that hold a secret whatever the setting's name (subclasses included). */
    private const SECRET_SETTING_CLASSES = [\admin_setting_configpasswordunmask::class, \admin_setting_encryptedpassword::class];

    /** Core settings kept but listed for review: markup on every page, trusted text, outbound requests, client addresses. */
    private const REVIEW_CORE_PATTERN = '/^(?:additionalhtml|curlsecurity|proxy)'
        . '|^(?:enabletrusttext|allowobjectembed|getremoteaddrconf)$/';

    /** Core settings kept but listed for review: they open or close a way into the site. */
    private const REVIEW_ACCESS_PATTERN = '/^(?:enablewebservices|enablemobilewebservice|webserviceprotocols'
        . '|enrol_plugins_enabled|cronclionly)$/';

    /** Plugin settings kept but listed for review, by plugin ('*' for any plugin): destinations the plugin connects to or logs to. */
    private const REVIEW_PLUGIN_PATTERNS = [
        '*' => '/(?:host|url|server|endpoint|socket)$/',
        'logstore_database' => '/^db/',
    ];

    /**
     * Core's default adminpresets/sensiblesettings (admin/settings/security.php), used when the site's own list is
     * absent or empty so an unconfigured list does not let the secrets of core and its plugins through.
     */
    private const SENSIBLE_SETTINGS_DEFAULT = 'recaptchapublickey@@none, recaptchaprivatekey@@none, googlemapkey3@@none, '
        . 'secretphrase@@url, cronremotepassword@@none, smtpuser@@none, '
        . 'smtppass@@none, proxypassword@@none, quizpassword@@quiz, allowedip@@none, blockedip@@none, '
        . 'dbpass@@logstore_database, messageinbound_hostpass@@none, '
        . 'pass@@auth_db, bind_pw@@auth_ldap, '
        . 'dbpass@@enrol_database, bind_pw@@enrol_ldap, '
        . 'server_password@@search_solr, ssl_keypassword@@search_solr, '
        . 'alternateserver_password@@search_solr, alternatessl_keypassword@@search_solr, '
        . 'test_password@@cachestore_redis, password@@mlbackend_python, '
        . 'badges_badgesalt@@none, calendar_exportsalt@@none, '
        . 'bigbluebuttonbn_shared_secret@@none, apikey@@tiny_premium, '
        . 'matrixaccesstoken@@communication_matrix, api_secret@@factor_sms';

    /** C0, DEL, C1, the Arabic letter mark and the bidirectional marks, embeddings, overrides and isolates. */
    private const CONTROL_CHARACTERS = '/[\x{0000}-\x{001F}\x{007F}-\x{009F}\x{061C}\x{200E}\x{200F}'
        . '\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    /** This plugin: its lists and task switches are set by hand in the policy, never from a preset. */
    private const OWN_COMPONENT = 'tool_configascode';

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
     * @throws moodle_exception If the file does not exist, cannot be read, is empty, declares a document type, or
     *     contains invalid XML.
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

        // A preset never needs a document type. This refuses the plain spelling before parsing; the check after
        // parsing below is the one that holds, since another encoding (UTF-16) hides the bytes from this one.
        if (stripos($xmlcontent, '<!DOCTYPE') !== false) {
            throw new moodle_exception(
                'invalidpresetxml',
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

        if ($xml === false || $xml === null || dom_import_simplexml($xml)->ownerDocument->doctype !== null) {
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
     * C0, DEL, C1 (a terminal reads U+009B as an escape sequence) and the bidirectional controls that can
     * make a line read as other code than it is. Text that is not valid UTF-8 keeps only printable ASCII.
     *
     * @param string $value Text taken from the preset (a file name, an element name).
     * @return string
     */
    protected static function clean_comment_text(string $value): string {
        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = preg_replace('/[^\x20-\x7E]/', '', $value) ?? '';
        }
        $value = preg_replace(self::CONTROL_CHARACTERS, '', $value) ?? '';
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
        return helper::is_bootstrap_name($name);
    }

    /**
     * Whether a setting names a file, a program or a directory on the server.
     *
     * A path setting is one whose admin setting class is admin_setting_configfile or a subclass (executable,
     * directory), the classes core's own preset import guards, or whose name matches
     * {@see self::PATH_NAME_PATTERNS}: the tree's class never clears a path-like name, because plugins list such
     * settings as configtext (antivirus_clamav/pathtounixsocket, search_solr/ssl_cert).
     *
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $setting Setting name.
     * @return bool
     */
    protected function is_path_setting(string $plugin, string $setting): bool {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $classes = $this->get_admin_setting_classes();
        $key = $plugin . '/' . $setting;
        if (isset($classes[$key]) && is_a($classes[$key], \admin_setting_configfile::class, true)) {
            return true;
        }
        foreach ([$plugin, '*'] as $scope) {
            if (isset(self::PATH_NAME_PATTERNS[$scope]) && preg_match(self::PATH_NAME_PATTERNS[$scope], $setting) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * The class of every admin setting the admin tree lists, by 'plugin/name' ('none' for core).
     *
     * Read once per conversion from the full tree, as the current user sees it: cli/convertpresets.php runs as
     * the administrator, so the tree holds every settings page. For anyone else the tree would hold almost no
     * settings page, so it is not built and every setting is judged by name.
     *
     * @return array<string, string>
     */
    protected function get_admin_setting_classes(): array {
        global $CFG;
        if ($this->settingclasses === null) {
            $this->settingclasses = [];
            if (has_capability('moodle/site:config', \context_system::instance())) {
                require_once($CFG->libdir . '/adminlib.php');
                $this->collect_setting_classes(admin_get_root(false, true)->children);
            }
        }
        return $this->settingclasses;
    }

    /**
     * Adds the settings of an admin tree branch to the class map.
     *
     * @param array $children Children of an admin category.
     * @return void
     */
    private function collect_setting_classes(array $children): void {
        foreach ($children as $child) {
            if ($child instanceof \admin_category) {
                $this->collect_setting_classes($child->children);
            } else if ($child instanceof \admin_settingpage && is_object($child->settings)) {
                foreach ($child->settings as $setting) {
                    $plugin = ($setting->plugin === '' || $setting->plugin === null) ? 'none' : $setting->plugin;
                    // Lower-cased as the converter lower-cases the preset's names, so a mixed-case name still finds its class.
                    $this->settingclasses[strtolower($plugin . '/' . $setting->name)] = get_class($setting);
                }
            }
        }
    }

    /**
     * Whether a plugin setting steers an outbound or logging destination, so the policy is converted with a review message.
     *
     * @param string $plugin Plugin name.
     * @param string $setting Setting name.
     * @return bool
     */
    protected static function needs_plugin_review(string $plugin, string $setting): bool {
        foreach ([$plugin, '*'] as $scope) {
            if (isset(self::REVIEW_PLUGIN_PATTERNS[$scope]) && preg_match(self::REVIEW_PLUGIN_PATTERNS[$scope], $setting) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a setting holds a secret: in core's adminpresets/sensiblesettings list (the default list when the
     * site's is absent or empty), or a narrow secret name.
     *
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $setting Setting name.
     * @return bool
     */
    protected static function is_secret_setting(string $plugin, string $setting): bool {
        $configured = trim((string)get_config('adminpresets', 'sensiblesettings'));
        $sensible = array_map('trim', explode(',', ($configured === '') ? self::SENSIBLE_SETTINGS_DEFAULT : $configured));
        return in_array($setting . '@@' . $plugin, $sensible, true)
            || preg_match(self::SECRET_NAME_PATTERN, $setting) === 1;
    }

    /**
     * Whether the admin tree types a setting as a password ({@see self::SECRET_SETTING_CLASSES}), so a plugin's
     * secret is left out whatever its name.
     *
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $setting Setting name.
     * @return bool
     */
    protected function is_secret_class(string $plugin, string $setting): bool {
        $class = $this->get_admin_setting_classes()[$plugin . '/' . $setting] ?? null;
        if ($class === null) {
            return false;
        }
        foreach (self::SECRET_SETTING_CLASSES as $secretclass) {
            if (is_a($class, $secretclass, true)) {
                return true;
            }
        }
        return false;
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
            ' * Configuration as Code policy generated from a site admin preset by tool_configascode.',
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
     * Skipped with a message, in this order: a name outside SETTING_NAME_PATTERN or PLUGIN_NAME_PATTERN, this
     * plugin's whole section, a core bootstrap name, a path setting, a secret (by name, by its admin setting class or
     * by its value, {@see policy_sync::is_secret_value()}). A setting of REVIEW_CORE_PATTERN or
     * REVIEW_ACCESS_PATTERN is kept with a message.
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
            if ($plugin === self::OWN_COMPONENT) {
                $this->messages[] = "Skipped plugin '" . self::OWN_COMPONENT . "': set its lists and tasks by hand in the policy.";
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
                if ($plugin === 'none' && self::is_bootstrap_key($setting)) {
                    $this->messages[] = "Skipped setting '{$label}': config.php owns it.";
                    continue;
                }
                if ($this->is_path_setting($plugin, $setting)) {
                    $this->messages[] = "Skipped setting '{$label}': it names a file or program on the server; "
                        . "set it in config.php after checking it.";
                    continue;
                }
                if (
                    self::is_secret_setting($plugin, $setting)
                    || $this->is_secret_class($plugin, $setting)
                    || policy_sync::is_secret_value($value)
                ) {
                    $this->messages[] = "Skipped setting '{$label}': it holds a secret; keep it in config.php.";
                    continue;
                }
                if ($plugin === 'none') {
                    if (preg_match(self::REVIEW_CORE_PATTERN, $setting) === 1) {
                        $this->messages[] = "Review setting '{$label}' before deploying the policy: it puts markup on "
                            . "every page or steers outbound requests or client addresses.";
                    }
                    if (preg_match(self::REVIEW_ACCESS_PATTERN, $setting) === 1) {
                        $this->messages[] = "Review setting '{$label}' before deploying the policy: it opens or closes a "
                            . "way into the site.";
                    }
                    $lines[] = '$CFG->' . $setting . ' = ' . $this->format_value($value) . ';';
                    continue;
                }

                if (self::needs_plugin_review($plugin, $setting)) {
                    $this->messages[] = "Review setting '{$label}' before deploying the policy: it steers an outbound "
                        . "connection or a logging destination.";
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
