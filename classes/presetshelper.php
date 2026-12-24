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
use tool_configascode\local\companion_settings;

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
 * settings that name a file or program on the server, uploaded files, this plugin's own settings, themes other than
 * Boost and secrets are left out with a message, and settings that put markup on every page or steer outbound requests
 * are kept with a message asking for a review. {@see self::classify()} is that decision, for every door: the converter,
 * the export page's table and file builder, and the reader of the deployed files.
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

    /** @var array<string, string[]> What is stored beside each setting, by its 'plugin/name', read with the classes. */
    private array $companionnames = [];

    /** @var ?string The preset XML of a source given in memory ({@see self::from_xml()}), null for a file. */
    private ?string $sourcexml = null;

    /**
     * @var bool Whether the PLUGINS section holds the real state of factors and log stores: set only by
     *     {@see self::from_site_settings()}, never read from the XML.
     */
    private bool $sitestates = false;

    /** @var array<string, true> Settings whose secret value the source withheld, by lower-case 'plugin/name'. */
    private array $withheld = [];

    /** @var array<string, true> Types the last denylist left out because the source cannot say their state. */
    private array $unreliabletypes = [];

    /** Refusal: the plugin name is not one config_plugins can hold. */
    public const REFUSAL_PLUGIN_NAME = 'pluginname';

    /** Refusal: this plugin's own section, set by hand in the policy. */
    public const REFUSAL_OWN_PLUGIN = 'ownplugin';

    /** Refusal: a theme other than {@see self::EXPORTED_THEME}; themes keep their own export of their look. */
    public const REFUSAL_THEME = 'theme';

    /** Refusal: the setting name is not one config and config_plugins can hold. */
    public const REFUSAL_SETTING_NAME = 'settingname';

    /** Refusal: a core $CFG key config.php owns ({@see helper::is_bootstrap_name()}). */
    public const REFUSAL_BOOTSTRAP = 'bootstrap';

    /** Refusal: the setting names a file, a program or a directory on the server. */
    public const REFUSAL_PATH = 'path';

    /** Refusal: an uploaded-file setting (admin_setting_configstoredfile); its value names a file of this site only. */
    public const REFUSAL_STORED_FILE = 'storedfile';

    /** Refusal: a secret, by name, by admin setting class or by the shape of the value. */
    public const REFUSAL_SECRET = 'secret';

    /** Review: the setting puts markup on every page, trusts text, or steers outbound requests or client addresses. */
    public const REVIEW_MARKUP = 'markup';

    /** Review: the setting opens or closes a way into the site. */
    public const REVIEW_ACCESS = 'access';

    /** Review: a plugin setting that steers an outbound connection or a logging destination. */
    public const REVIEW_OUTBOUND = 'outbound';

    /** The only theme whose settings a policy may carry. */
    public const EXPORTED_THEME = 'theme_boost';

    /** A setting name, as config and config_plugins hold them; D, so a trailing newline of a literal is no name. */
    private const SETTING_NAME_PATTERN = '/^[a-z][a-z0-9_]*$/D';

    /** A plugin name: frankenstyle, a legacy config_plugins name (backup, quiz), or core's 'a/b' preset form. */
    private const PLUGIN_NAME_PATTERN = '/^[a-z][a-z0-9_]*(\/[a-z][a-z0-9_]*)?$/D';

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
        . '|(?:encryption|signing|access|auth|licen[cs]e)_?key|jwt|salt|hmac|(?:^|_)dsn(?:$|_)|credential|bearer/';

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

    /**
     * Plugin types whose state a preset core made cannot tell: core's export writes get_enabled_plugin(), which neither
     * factors nor log stores override, so it reads 0 for every one of them, enabled or not.
     */
    private const UNRELIABLE_STATE_TYPES = ['factor', 'logstore'];

    /** This plugin: its lists and task switches are set by hand in the policy, never from a preset. */
    private const OWN_COMPONENT = 'tool_configascode';

    /** A frankenstyle component a denylist may name: a plugin type, an underscore, a plugin name. */
    private const COMPONENT_PATTERN = '/^[a-z][a-z0-9]*_[a-z0-9_]+$/D';

    /** Names a generated policy may call or use as constants; anything else fails the token check. */
    private const ALLOWED_IDENTIFIERS = ['implode', 'true', 'false', 'null'];

    /** Variables a generated policy may use: core's configuration object and the denylist it builds. */
    private const ALLOWED_VARIABLES = ['$CFG', '$denylist'];

    /** Tokens of no effect, or that every generated text may carry in any number (a float comes from a deployed file). */
    private const ALLOWED_TOKENS = [
        T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OBJECT_OPERATOR, T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER, T_DIR,
    ];

    /** The single-character tokens a generated policy uses: subscripts, assignment, statements, calls, concatenation, sign. */
    private const ALLOWED_CHARACTERS = ['[', ']', '=', ';', ',', '(', ')', '.', '-'];

    /** Names a generated initial file may use: the guard's call and the literal constants. */
    private const INITIAL_IDENTIFIERS = ['defined', 'true', 'false', 'null'];

    /** Tokens a generated initial file may carry in any number: no effect, literals, the guard's '||', the require's __DIR__. */
    private const INITIAL_TOKENS = [
        T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER, T_DIR, T_BOOLEAN_OR,
        T_DOUBLE_ARROW,
    ];

    /** The single-character tokens of a generated initial file: sign, concatenation, calls, statements, assignment, arrays. */
    private const INITIAL_CHARACTERS = ['-', '.', '(', ')', ';', '=', ']', '[', ','];

    /**
     * The variable of the initial denylist's block, the one variable besides $defaults a generated initial file holds.
     * {@see \tool_configascode\local\policy_reader::INITIAL_LISTS}
     */
    private const INITIAL_DENYLIST_VARIABLE = '$initialdenylist';

    /** What a generated initial file must carry exactly once: its docblock, the require of the common file, the guard's die. */
    private const INITIAL_SHAPE = [T_DOC_COMMENT => 1, T_REQUIRE => 1, T_EXIT => 1];

    /**
     * Create a helper for the supplied preset XML file.
     *
     * @param string $presetfilepath The preset XML file path.
     */
    public function __construct(string $presetfilepath) {
        $this->presetfilepath = $presetfilepath;
    }

    /**
     * A helper for preset XML held in memory: a stored preset or an uploaded file, read again by the export page.
     *
     * Its plugin states are judged as a preset core made, whatever the XML says of itself.
     *
     * @param string $xml The preset XML.
     * @param string $sourcename Name of the source, cited in the generated docblock; cleaned, '.xml' added when missing.
     * @return self
     */
    public static function from_xml(string $xml, string $sourcename): self {
        $basename = clean_filename(trim($sourcename)) ?: 'preset';
        if (!str_ends_with(strtolower($basename), '.xml')) {
            $basename .= '.xml';
        }
        $helper = new self($basename);
        $helper->sourcexml = $xml;
        return $helper;
    }

    /**
     * A helper for the site's own settings, as {@see \tool_configascode\local\policy_export::site_settings_xml()} builds
     * them: the one source whose PLUGINS section holds the real state of factors and log stores.
     *
     * @param string $xml The XML of the site's settings.
     * @param string $sourcename Name of the source, cited in the generated docblock.
     * @param string[] $withheld 'plugin/name' of the settings whose secret value the XML does not hold, refused as secrets.
     * @return self
     */
    public static function from_site_settings(string $xml, string $sourcename, array $withheld): self {
        $helper = self::from_xml($xml, $sourcename);
        $helper->sitestates = true;
        $helper->withheld = array_fill_keys(array_map('strtolower', $withheld), true);
        return $helper;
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

        if ($this->sourcexml === null && !is_file($this->presetfilepath)) {
            throw new moodle_exception('filenotfound', 'error', '', $this->presetfilepath);
        }

        $xmlcontent = $this->sourcexml ?? $this->read_preset_file();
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
        array_push($this->messages, ...$this->get_plugin_state_notices());
        return $this->finish_policy($lines);
    }

    /**
     * The text of a forced policy holding exactly the given settings and denylist, for the export page's choices.
     *
     * Every setting goes through {@see self::classify()} again and a refused one stops the whole text: whatever chose
     * the settings, nothing this class would leave out of a converted preset reaches a policy through here.
     *
     * @param array $settings List of settings, each an array with 'plugin' ('none' for core), 'name' and 'value': a
     *     string as a preset holds it (formatted by {@see self::format_value()}), or a typed literal read from a
     *     deployed file (int, float, bool or null, written by var_export()).
     * @param string[] $denylist Components to disable, each a lower-case frankenstyle name.
     * @return string Policy PHP content.
     * @throws moodle_exception When a setting is refused or the generated text fails the token check.
     */
    public function render_forced_policy(array $settings, array $denylist): string {
        $lines = $this->build_policy_header();
        foreach ($settings as $setting) {
            if (is_array($setting['value'])) {
                throw new moodle_exception('invalidgeneratedpolicy', 'tool_configascode', '', null, 'array');
            }
            $this->require_exportable($setting['plugin'], $setting['name'], $setting['value']);
            $lines[] = $this->setting_line($setting['plugin'], $setting['name'], $this->format_literal($setting['value']));
        }
        foreach ($denylist as $component) {
            if (!is_string($component) || preg_match(self::COMPONENT_PATTERN, $component) !== 1) {
                throw new moodle_exception('invalidgeneratedpolicy', 'tool_configascode', '', null, 'denylist');
            }
        }
        $lines = $this->append_denylist_lines(array_values($denylist), $lines);
        return $this->finish_policy($lines);
    }

    /**
     * The text of an initial file holding exactly the given settings, in core's local/defaults.php format, and the given
     * initial denylist.
     *
     * Core's settings go under $defaults['moodle'], as admin_setting::get_defaultsetting() reads them; a plugin named
     * 'moodle' would land there too and is refused. Every setting goes through {@see self::classify()} again, as in
     * {@see self::render_forced_policy()}. The denylist is the block of a plain variable, `$initialdenylist`, which core's
     * include of the file leaves alone and the initial lists' task reads as text.
     *
     * @param array $settings List of settings, shaped as render_forced_policy() takes them, except that a value may also
     *     be an array in the form of {@see \tool_configascode\local\initial_value}, one level deep.
     * @param string[] $denylist Components to disable when the site is installed, each a lower-case frankenstyle name.
     * @return string Initial file PHP content.
     * @throws moodle_exception When a setting or a component is refused or the generated text fails the token check.
     */
    public function render_initial_policy(array $settings, array $denylist = []): string {
        $lines = $this->build_initial_header();
        foreach ($settings as $setting) {
            if ($setting['plugin'] === 'moodle') {
                throw new moodle_exception('invalidgeneratedpolicy', 'tool_configascode', '', null, 'plugin');
            }
            $this->require_exportable($setting['plugin'], $setting['name'], $setting['value']);
            $plugin = ($setting['plugin'] === 'none') ? 'moodle' : $setting['plugin'];
            $lines[] = '$defaults[' . var_export($plugin, true) . '][' . var_export($setting['name'], true) . '] = '
                . $this->format_literal($setting['value']) . ';';
        }
        if ($denylist !== []) {
            $lines[] = '';
            $lines[] = '// Plugins disabled when the site is installed, editable afterwards; never enforced.';
            $lines[] = self::INITIAL_DENYLIST_VARIABLE . ' = [];';
            foreach ($denylist as $component) {
                if (!is_string($component) || preg_match(self::COMPONENT_PATTERN, $component) !== 1) {
                    throw new moodle_exception('invalidgeneratedpolicy', 'tool_configascode', '', null, 'denylist');
                }
                $lines[] = self::INITIAL_DENYLIST_VARIABLE . '[] = ' . var_export($component, true) . ';';
            }
        }
        $lines[] = '';
        $lines[] = '// phpcs:enable';
        $lines[] = '';

        $source = implode("\n", $lines);
        $this->require_valid_initial_source($source);
        return $source;
    }

    /**
     * Ends a forced policy's lines, joins them and runs the token check on the text.
     *
     * @param string[] $lines Lines from the header on.
     * @return string Policy PHP content.
     * @throws moodle_exception When the text fails the token check.
     */
    private function finish_policy(array $lines): string {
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
     * Every section and setting of the preset's ADMIN_SETTINGS, each with the decision of {@see self::classify()}.
     *
     * Names are lower-cased and '__' in a plugin name becomes '/', as {@see \core_adminpresets\manager::import_preset()}
     * reads them; values are trimmed. A section refused as a whole (an invalid plugin name, this plugin, a theme other
     * than Boost) is one entry whose 'name' is null, without its settings. A setting with something stored beside it
     * ({@see companion_settings}: the minutes of a time of day, a locked or advanced flag) also yields an entry for each
     * one the preset holds, in an attribute of the setting's element; the admin tree names those attributes, so without
     * the tree there are none.
     *
     * @return array List of entries, each with 'plugin' (string), 'name' (?string), 'value' (string), 'refusal' (?string,
     *     one of the REFUSAL_ constants) and 'review' (string[], REVIEW_ constants), in the preset's order.
     * @throws moodle_exception When the preset cannot be loaded, see load_preset().
     */
    public function get_preset_entries(): array {
        return $this->classified_entries($this->load_preset());
    }

    /**
     * The components the preset's PLUGINS section disables, as the generated denylist lists them.
     *
     * @return string[] Lower-cased components.
     * @throws moodle_exception When the preset cannot be loaded, see load_preset().
     */
    public function get_denylist(): array {
        return $this->build_plugin_denylist($this->load_preset());
    }

    /**
     * What the last denylist left out because the source cannot say the state of a type, one message per type.
     *
     * @return string[]
     */
    public function get_plugin_state_notices(): array {
        return array_map([self::class, 'plugin_state_message'], array_keys($this->unreliabletypes));
    }

    /**
     * The notice of a type a preset core made records as disabled for every plugin, enabled or not.
     *
     * @param string $type 'factor' or 'logstore'.
     * @return string
     */
    public static function plugin_state_message(string $type): string {
        $what = ($type === 'factor') ? 'multi-factor authentication factors' : 'log stores';
        return "Left the {$what} out of the denylist: a preset made by Site admin presets records every one as "
            . "disabled, enabled or not. Review which to disable and add them to the policy by hand.";
    }
    /**
     * Decides whether a setting may reach a generated policy or initial file: the one rule every door applies.
     *
     * The converter's line emitter, the export table, the file builder and the reader of the deployed files all ask
     * this, so a refusal holds for cli/convertpresets.php and every source of the export page alike. Refused, in this
     * order: an invalid plugin name, this plugin, a theme other than Boost (by name, so a hand-written preset is
     * judged as the site's own), an invalid setting name, a core bootstrap name, a path setting, an uploaded-file
     * setting, a secret (by name, by admin setting class or by the whole value). A setting that is not refused may
     * carry review codes: core settings of REVIEW_CORE_PATTERN and REVIEW_ACCESS_PATTERN, plugin settings of
     * REVIEW_PLUGIN_PATTERNS.
     *
     * @param string $plugin Plugin name as config_plugins holds it, 'none' for core.
     * @param string $setting Setting name.
     * @param string $value The whole value, as a preset or the configuration table holds it.
     * @return array An array with 'refusal' (?string, a REFUSAL_ constant) and 'review' (string[], REVIEW_ constants,
     *     empty when refused).
     */
    public function classify(string $plugin, string $setting, string $value): array {
        $refusal = $this->plugin_refusal($plugin) ?? $this->setting_refusal($plugin, $setting, $value);
        return ['refusal' => $refusal, 'review' => ($refusal === null) ? self::review_codes($plugin, $setting) : []];
    }

    /**
     * The message the converter prints for a refusal of {@see self::classify()}.
     *
     * @param string $code A REFUSAL_ constant.
     * @param string $plugin Plugin name, 'none' for core.
     * @param ?string $setting Setting name, null for a refusal of the whole section.
     * @return string Text with control characters and comment ends removed.
     */
    public static function refusal_message(string $code, string $plugin, ?string $setting): string {
        $label = self::clean_comment_text($plugin . '/' . (string)$setting);
        return match ($code) {
            self::REFUSAL_PLUGIN_NAME => "Skipped plugin '" . self::clean_comment_text($plugin) . "': not a valid plugin name.",
            self::REFUSAL_OWN_PLUGIN => "Skipped plugin '" . self::OWN_COMPONENT
                . "': set its lists and tasks by hand in the policy.",
            self::REFUSAL_THEME => "Skipped plugin '" . self::clean_comment_text($plugin) . "': only the settings of "
                . self::EXPORTED_THEME . " are exported; other themes keep their look with their own tools.",
            self::REFUSAL_SETTING_NAME => "Skipped setting '{$label}': not a valid setting name.",
            self::REFUSAL_BOOTSTRAP => "Skipped setting '{$label}': config.php owns it.",
            self::REFUSAL_PATH => "Skipped setting '{$label}': it names a file or program on the server; "
                . "set it in config.php after checking it.",
            self::REFUSAL_STORED_FILE => "Skipped setting '{$label}': it holds an uploaded file; upload the file on the site.",
            default => "Skipped setting '{$label}': it holds a secret; keep it in config.php.",
        };
    }

    /**
     * The message the converter prints for a review code of {@see self::classify()}.
     *
     * @param string $code A REVIEW_ constant.
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $setting Setting name.
     * @return string Text with control characters and comment ends removed.
     */
    public static function review_message(string $code, string $plugin, string $setting): string {
        $label = self::clean_comment_text($plugin . '/' . $setting);
        return match ($code) {
            self::REVIEW_MARKUP => "Review setting '{$label}' before deploying the policy: it puts markup on "
                . "every page or steers outbound requests or client addresses.",
            self::REVIEW_ACCESS => "Review setting '{$label}' before deploying the policy: it opens or closes a "
                . "way into the site.",
            default => "Review setting '{$label}' before deploying the policy: it steers an outbound "
                . "connection or a logging destination.",
        };
    }

    /**
     * Whether a plugin is a theme whose settings no policy carries: every theme but {@see self::EXPORTED_THEME}.
     *
     * @param string $plugin Plugin name.
     * @return bool
     */
    public static function is_left_out_theme(string $plugin): bool {
        return str_starts_with($plugin, 'theme_') && $plugin !== self::EXPORTED_THEME;
    }

    /**
     * The refusal of a whole section: an invalid plugin name, this plugin, or a theme other than Boost.
     *
     * @param string $plugin Plugin name.
     * @return ?string A REFUSAL_ constant, or null.
     */
    protected function plugin_refusal(string $plugin): ?string {
        if (preg_match(self::PLUGIN_NAME_PATTERN, $plugin) !== 1) {
            return self::REFUSAL_PLUGIN_NAME;
        }
        if ($plugin === self::OWN_COMPONENT) {
            return self::REFUSAL_OWN_PLUGIN;
        }
        if (self::is_left_out_theme($plugin)) {
            return self::REFUSAL_THEME;
        }
        return null;
    }

    /**
     * The refusal of one setting of a section that is not refused as a whole.
     *
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $setting Setting name.
     * @param string $value The whole value.
     * @return ?string A REFUSAL_ constant, or null.
     */
    protected function setting_refusal(string $plugin, string $setting, string $value): ?string {
        if (preg_match(self::SETTING_NAME_PATTERN, $setting) !== 1) {
            return self::REFUSAL_SETTING_NAME;
        }
        if ($plugin === 'none' && self::is_bootstrap_key($setting)) {
            return self::REFUSAL_BOOTSTRAP;
        }
        if ($this->is_path_setting($plugin, $setting)) {
            return self::REFUSAL_PATH;
        }
        if ($this->is_stored_file_setting($plugin, $setting)) {
            return self::REFUSAL_STORED_FILE;
        }
        if ($this->is_secret($plugin, $setting, $value)) {
            return self::REFUSAL_SECRET;
        }
        return null;
    }

    /**
     * Whether a setting holds a secret: by name or core's list of sensible settings, by admin setting class, by the
     * shape of the whole value, or because its source withheld the value as one.
     *
     * The one rule of every door, the site's own export included, which asks it before its XML is built
     * ({@see \tool_configascode\local\policy_export::site_settings_xml()}), so no secret value is ever serialised.
     *
     * @param string $plugin Plugin name, lower case, 'none' for core.
     * @param string $setting Setting name, lower case.
     * @param string $value The whole value.
     * @return bool
     */
    public function is_secret(string $plugin, string $setting, string $value): bool {
        return isset($this->withheld[$plugin . '/' . $setting])
            || self::is_secret_setting($plugin, $setting)
            || $this->is_secret_class($plugin, $setting)
            || policy_sync::is_secret_value($value);
    }

    /**
     * The review codes of a setting that is not refused.
     *
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $setting Setting name.
     * @return string[] REVIEW_ constants.
     */
    protected static function review_codes(string $plugin, string $setting): array {
        $codes = [];
        if ($plugin === 'none') {
            if (preg_match(self::REVIEW_CORE_PATTERN, $setting) === 1) {
                $codes[] = self::REVIEW_MARKUP;
            }
            if (preg_match(self::REVIEW_ACCESS_PATTERN, $setting) === 1) {
                $codes[] = self::REVIEW_ACCESS;
            }
            return $codes;
        }
        if (self::needs_plugin_review($plugin, $setting)) {
            $codes[] = self::REVIEW_OUTBOUND;
        }
        return $codes;
    }

    /**
     * Throws when {@see self::classify()} refuses a setting a renderer was given.
     *
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $setting Setting name.
     * @param string|int|float|bool|array|null $value The value to write.
     * @return void
     * @throws moodle_exception When the setting is refused.
     */
    private function require_exportable(string $plugin, string $setting, string|int|float|bool|array|null $value): void {
        if (is_array($value) && array_filter($value, fn($item): bool => !is_string($item) && !is_int($item)) !== []) {
            throw new moodle_exception('invalidgeneratedpolicy', 'tool_configascode', '', null, 'array');
        }
        $text = match (true) {
            // An array is judged by its keys and values together, as the reader of a deployed file judges it.
            is_array($value) => implode(',', array_merge(array_keys($value), array_values($value))),
            $value === true => '1',
            $value === false => '0',
            default => (string)$value,
        };
        $refusal = $this->classify($plugin, $setting, $text)['refusal'];
        if ($refusal !== null) {
            throw new moodle_exception('invalidgeneratedpolicy', 'tool_configascode', '', null, $refusal);
        }
    }

    /**
     * The PHP literal of a value: a preset's string through {@see self::format_value()}, a typed literal of a deployed
     * file through var_export(), an initial value's array as a short array of var_export() literals.
     *
     * @param string|int|float|bool|array|null $value The value.
     * @return string
     * @throws moodle_exception For a float that is not finite, which var_export() writes as a constant.
     */
    private function format_literal(string|int|float|bool|array|null $value): string {
        if (is_array($value)) {
            $items = [];
            foreach ($value as $key => $item) {
                $items[] = (array_is_list($value) ? '' : var_export($key, true) . ' => ') . var_export($item, true);
            }
            return '[' . implode(', ', $items) . ']';
        }
        if (is_float($value) && !is_finite($value)) {
            throw new moodle_exception('invalidgeneratedpolicy', 'tool_configascode', '', null, 'float');
        }
        return is_string($value) ? $this->format_value($value) : var_export($value, true);
    }

    /**
     * Refuses a generated initial file that is not exactly the shape {@see self::render_initial_policy()} emits.
     *
     * The initial file's own allowlist: the text must parse, open PHP once at its start and never leave it, carry one
     * docblock, one require (of the common initial file), one die (the guard's), the identifiers of
     * INITIAL_IDENTIFIERS, the variables $defaults and $initialdenylist, an assignment only after a subscript or after
     * $initialdenylist (the start of its block), a square bracket only after a variable, another subscript or '=' (an
     * array value), and a bracket that opens a call only after defined, die or require.
     *
     * @param string $source Generated initial file source.
     * @return void
     * @throws moodle_exception When the text fails any of those checks.
     */
    protected function require_valid_initial_source(string $source): void {
        try {
            $tokens = token_get_all($source, TOKEN_PARSE);
        } catch (\ParseError $e) {
            throw new moodle_exception('invalidgeneratedpolicy', 'tool_configascode', '', null, $e->getMessage());
        }

        $counts = array_fill_keys(array_keys(self::INITIAL_SHAPE), 0);
        $previous = null;
        foreach ($tokens as $index => $token) {
            $id = is_array($token) ? $token[0] : $token;
            $text = is_array($token) ? $token[1] : $token;
            if (!$this->is_allowed_initial_token($id, $text, $index, $previous)) {
                throw new moodle_exception(
                    'invalidgeneratedpolicy',
                    'tool_configascode',
                    '',
                    null,
                    is_int($id) ? token_name($id) : ($id === chr(96) ? 'backtick' : 'character')
                );
            }
            if (isset($counts[$id])) {
                $counts[$id]++;
            }
            if (!in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $previous = match (true) {
                    $id === T_STRING => strtolower($text),
                    $id === T_VARIABLE && $text === self::INITIAL_DENYLIST_VARIABLE => $text,
                    default => $id,
                };
            }
        }
        if ($counts !== self::INITIAL_SHAPE) {
            throw new moodle_exception('invalidgeneratedpolicy', 'tool_configascode', '', null, 'shape');
        }
    }

    /**
     * Whether one token of a generated initial file is one {@see self::render_initial_policy()} emits.
     *
     * @param int|string $id Token id, or the character for a single-character token.
     * @param string $text Token text.
     * @param int $index Position of the token in the text.
     * @param int|string|null $previous The previous token that is not whitespace or a comment: its id, the
     *     lower-cased text of a name, the text of $initialdenylist, or the character; null at the start.
     * @return bool
     */
    private function is_allowed_initial_token(int|string $id, string $text, int $index, int|string|null $previous): bool {
        if (is_string($id)) {
            return in_array($id, self::INITIAL_CHARACTERS, true) && match ($id) {
                '(' => in_array($previous, ['defined', T_EXIT, T_REQUIRE], true),
                '[' => in_array($previous, [T_VARIABLE, self::INITIAL_DENYLIST_VARIABLE, ']', '='], true),
                '=' => $previous === ']' || $previous === self::INITIAL_DENYLIST_VARIABLE,
                default => true,
            };
        }
        return match (true) {
            $id === T_OPEN_TAG => $index === 0,
            $id === T_REQUIRE, $id === T_EXIT => true,
            $id === T_VARIABLE => $text === '$defaults' || $text === self::INITIAL_DENYLIST_VARIABLE,
            $id === T_STRING => in_array(strtolower($text), self::INITIAL_IDENTIFIERS, true),
            default => in_array($id, self::INITIAL_TOKENS, true),
        };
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
     * Whether the admin tree types a setting as an uploaded file (admin_setting_configstoredfile or a subclass).
     *
     * Its value is the name of a file in this site's file area (Boost's images and presets, the site logos), which no
     * other site holds and no policy can deliver. Decided by the tree only: a setting this site does not list is judged
     * by the other rules.
     *
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $setting Setting name.
     * @return bool
     */
    protected function is_stored_file_setting(string $plugin, string $setting): bool {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $class = $this->get_admin_setting_classes()[$plugin . '/' . $setting] ?? null;
        return $class !== null && is_a($class, \admin_setting_configstoredfile::class, true);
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
                    $key = strtolower($plugin . '/' . $setting->name);
                    $this->settingclasses[$key] = get_class($setting);
                    $this->companionnames[$key] = array_map('strtolower', array_keys(companion_settings::of($setting)));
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
     * Settings of the NONE plugin become $CFG->name lines, the others forced_plugin_settings lines, from the entries of
     * {@see self::classified_entries()}: a refused section or setting is skipped with the message of
     * {@see self::refusal_message()}, a setting with review codes is kept with the messages of
     * {@see self::review_message()}.
     *
     * @param SimpleXMLElement $xml Parsed preset XML.
     * @param array $lines Current lines to append to.
     * @return array Updated policy lines.
     */
    protected function append_admin_settings(SimpleXMLElement $xml, array $lines): array {
        foreach ($this->classified_entries($xml) as $entry) {
            if ($entry['refusal'] !== null) {
                $this->messages[] = self::refusal_message($entry['refusal'], $entry['plugin'], $entry['name']);
                continue;
            }
            foreach ($entry['review'] as $code) {
                $this->messages[] = self::review_message($code, $entry['plugin'], $entry['name']);
            }
            $lines[] = $this->setting_line($entry['plugin'], $entry['name'], $this->format_value($entry['value']));
        }
        return $lines;
    }

    /**
     * The sections and settings of a preset's ADMIN_SETTINGS, each classified once by {@see self::classify()}.
     *
     * @param SimpleXMLElement $xml Parsed preset XML.
     * @return array Entries as {@see self::get_preset_entries()} returns them.
     */
    private function classified_entries(SimpleXMLElement $xml): array {
        $adminsettings = $xml->ADMIN_SETTINGS;
        if (!isset($adminsettings[0])) {
            return [];
        }

        $entries = [];
        foreach ($adminsettings[0] as $pluginname => $pluginsettings) {
            $plugin = strtolower((string) $pluginname);
            if (str_contains($plugin, '__')) {
                $plugin = str_replace('__', '/', $plugin);
            }
            $refusal = $this->plugin_refusal($plugin);
            if ($refusal !== null) {
                $entries[] = ['plugin' => $plugin, 'name' => null, 'value' => '', 'refusal' => $refusal, 'review' => []];
                continue;
            }

            $settings = $pluginsettings->SETTINGS;
            if (!isset($settings[0])) {
                continue;
            }

            $named = [];
            foreach ($settings[0]->children() as $settingname => $settingvalue) {
                $named[strtolower((string) $settingname)] = true;
            }
            foreach ($settings[0]->children() as $settingname => $settingvalue) {
                $setting = strtolower((string) $settingname);
                $entries[] = $this->classified_entry($plugin, $setting, trim((string) $settingvalue));
                // What is stored beside the setting, unless the section holds it in an element of its own.
                foreach ($this->get_companion_names($plugin, $setting) as $companion) {
                    if (!isset($named[$companion]) && isset($settingvalue[$companion])) {
                        $entries[] = $this->classified_entry($plugin, $companion, trim((string) $settingvalue[$companion]));
                    }
                }
            }
        }
        return $entries;
    }

    /**
     * One entry of {@see self::get_preset_entries()} for a setting.
     *
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $setting Setting name.
     * @param string $value The whole value.
     * @return array
     */
    private function classified_entry(string $plugin, string $setting, string $value): array {
        return ['plugin' => $plugin, 'name' => $setting, 'value' => $value] + $this->classify($plugin, $setting, $value);
    }

    /**
     * The names of what the admin tree stores beside a setting ({@see companion_settings}).
     *
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $setting Setting name.
     * @return string[]
     */
    private function get_companion_names(string $plugin, string $setting): array {
        // The names are read with the classes.
        $this->get_admin_setting_classes();
        return $this->companionnames[$plugin . '/' . $setting] ?? [];
    }

    /**
     * One line of a forced policy: $CFG->name for core, forced_plugin_settings for a plugin.
     *
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $setting Setting name, checked by {@see self::classify()}.
     * @param string $literal The value's PHP literal.
     * @return string
     */
    private function setting_line(string $plugin, string $setting, string $literal): string {
        if ($plugin === 'none') {
            return '$CFG->' . $setting . ' = ' . $literal . ';';
        }
        return '$CFG->forced_plugin_settings[' . var_export($plugin, true) . '][' . var_export($setting, true)
            . '] = ' . $literal . ';';
    }

    /**
     * Append the generated denylist block when the preset contains disabled plugins.
     *
     * @param SimpleXMLElement $xml Parsed preset XML.
     * @param array $lines Current lines to append to.
     * @return array Updated policy lines.
     */
    protected function append_denylist_settings(SimpleXMLElement $xml, array $lines): array {
        return $this->append_denylist_lines($this->build_plugin_denylist($xml), $lines);
    }

    /**
     * Append the denylist block for the given components, nothing when there are none.
     *
     * @param string[] $plugindenylist Components to disable.
     * @param array $lines Current lines to append to.
     * @return array Updated policy lines.
     */
    private function append_denylist_lines(array $plugindenylist, array $lines): array {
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
     * Build the header lines of a generated initial file: the licence, the docblock, the guard and the require of the
     * common initial file, which {@see \tool_configascode_apply_defaults()} also loads first.
     *
     * The include is require, not require_once: core includes local/defaults.php each time it builds an admin tree,
     * and a second build would get nothing from the common file.
     *
     * @return array Header lines.
     */
    protected function build_initial_header(): array {
        $header = str_replace(
            [
                ' * Configuration as Code policy generated',
                '// Coding standards ignored due to no config inclusion or moodle internal check.',
            ],
            [
                ' * Configuration as Code initial settings generated',
                '// Coding standards ignored: core includes this file through local/defaults.php.',
            ],
            $this->build_policy_header()
        );
        $require = array_search("require_once(__DIR__ . '/common.php');", $header, true);
        array_splice($header, $require, 1, [
            "defined('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED') || defined('MOODLE_INTERNAL') || die();",
            "require(__DIR__ . '/common.initial.php');",
        ]);
        return $header;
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
        $this->unreliabletypes = [];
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
        // Fail closed: a 0 core wrote for an enabled factor would disable it, so only the site's own export is believed.
        if (in_array($type, self::UNRELIABLE_STATE_TYPES, true) && !$this->sitestates) {
            if ($plugins->count() > 0) {
                $this->unreliabletypes[$type] = true;
            }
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
     * Disabled is the state core's get_enabled_plugin() writes for a disabled plugin of the type: TEXTFILTER_DISABLED for a
     * filter (TEXTFILTER_OFF is off but available), REPOSITORY_DISABLED for a repository (REPOSITORY_OFF is enabled but
     * hidden), 0 for the others; {@see plugin_allowlist::is_plugin_enabled()} reads the same states.
     *
     * @param string $type The plugin type.
     * @param string $rawplugin The raw plugin name.
     * @param string $value The raw XML value.
     * @param array $plugintypes Known plugin types.
     * @return string|null Lower-cased component, e.g. 'mod_forum', or null when the entry is not a valid disabled plugin.
     */
    protected function build_deny_component(string $type, string $rawplugin, string $value, array $plugintypes): ?string {
        global $CFG;
        require_once($CFG->libdir . '/filterlib.php');
        $disabled = match (strtolower($type)) {
            'filter' => (string)TEXTFILTER_DISABLED,
            'repository' => (string)\core\plugininfo\repository::REPOSITORY_DISABLED,
            default => '0',
        };
        if (trim($value) !== $disabled) {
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
