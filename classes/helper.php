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

/**
 * Shared policy and environment helpers.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// We disable the warning for invalid tags in commments so we can add
// phpmd @SuppressWarnings tags to the docblocks without triggering a warning
// in the Moodle codebase which does not use those tags.
// phpcs:disable moodle.Commenting.ValidTags.Invalid

namespace tool_configascode;

/**
 * Shared policy and environment helpers.
 */
class helper {
    /** The constant applypolicy.php defines, so code after lib/setup.php knows config.php included it. */
    public const BOOTSTRAP_CONSTANT = 'TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED';

    /**
     * $CFG keys config.php owns, or that decide who may log in or what code runs: neither a generated policy
     * nor the synchronisation may set them.
     */
    public const BOOTSTRAP_KEYS = [
        'admin', 'allowedip', 'alternateloginurl', 'auth', 'backuptempdir', 'blockedip', 'cachedir',
        'config_php_settings', 'customscripts', 'dataroot', 'directorypermissions', 'dirroot', 'filepermissions',
        'forced_plugin_settings', 'httpswwwroot', 'libdir', 'localcachedir', 'localrequestdir', 'lock_factory',
        'pluginsdir', 'prefix', 'preventexecpath', 'registerauth', 'reverseproxy', 'root', 'routerconfigured',
        'siteadmins', 'siteidentifier', 'sslproxy', 'tempdir', 'themedir', 'umaskpermissions', 'wwwroot',
        'xsendfile', 'xsendfilealiases', 'disableupdateautodeploy',
    ];

    /**
     * Suffix of the initial files, policy/<environment>.initial.php and common.initial.php. Never an environment's file:
     * {@see self::normalise_environment()} returns no name with a dot, so get_policy_path() never names one.
     */
    public const INITIAL_SUFFIX = '.initial.php';

    /** Prefixes of $CFG keys config.php owns (database connection, replaced core classes, sessions, test sites). */
    public const BOOTSTRAP_PREFIXES = ['db', 'alternative_', 'session_', 'phpunit_', 'behat_'];

    /**
     * Whether a core setting name is one of {@see self::BOOTSTRAP_KEYS}, compared lower-cased and exactly.
     *
     * @param string $name Setting name.
     * @return bool
     */
    public static function is_bootstrap_key(string $name): bool {
        return in_array(strtolower($name), self::BOOTSTRAP_KEYS, true);
    }

    /**
     * Whether a core setting name belongs to config.php: one of {@see self::BOOTSTRAP_KEYS} or a name with one of
     * {@see self::BOOTSTRAP_PREFIXES}.
     *
     * The one rule the preset converter, the policy synchronisation and its log of refused names share.
     *
     * @param string $name Setting name.
     * @return bool
     */
    public static function is_bootstrap_name(string $name): bool {
        return self::is_bootstrap_key($name) || self::has_bootstrap_prefix($name);
    }

    /**
     * Whether a core setting name starts with one of {@see self::BOOTSTRAP_PREFIXES}.
     *
     * @param string $name Setting name.
     * @return bool
     */
    public static function has_bootstrap_prefix(string $name): bool {
        $name = strtolower($name);
        foreach (self::BOOTSTRAP_PREFIXES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Returns whether config.php included applypolicy.php in this process.
     *
     * The one reading of the bootstrap constant: the status check and the synchronisation both ask it.
     *
     * @param string $constant Name of the constant to read; tests pass a constant of their own.
     * @return bool
     */
    public static function bootstrap_included(string $constant = self::BOOTSTRAP_CONSTANT): bool {
        return defined($constant) && constant($constant) === true;
    }

    /**
     * Returns whether an ENV value names an environment it cannot have, so default.php stands in for it.
     *
     * An unset or empty value asks for the default policy and is not a fallback; neither is a name that
     * is exactly 'default', or 'default.' and one safe suffix, case-insensitively and trimmed ('DEFAULT.x'). Any
     * other value that normalises to 'default' was unsafe or malformed ('prod;x', 'dev.a.b', 'default;x',
     * 'default.a.b', 'defaultx').
     *
     * @param ?string $env Raw ENV value, or null when it is unset.
     * @return bool
     */
    public static function is_fallback_environment(?string $env): bool {
        if ($env === null || trim($env) === '') {
            return false;
        }
        if (self::normalise_environment($env) !== 'default') {
            return false;
        }
        return preg_match('/^default(\.[a-z0-9_\-]+)?$/', strtolower(trim($env))) !== 1;
    }

    /**
     * Returns whether a string has only the characters PARAM_SAFEDIR keeps ([a-zA-Z0-9_-]); '' passes.
     *
     * Reimplemented because config.php calls this before lib/setup.php has loaded clean_param().
     * Mirrors {@see \core\param::clean_param_value_safedir()}; keep in step.
     *
     * @param string $value Environment name part.
     * @return bool Whether the value is safe.
     */
    private static function is_safe_environment_part(string $value): bool {
        return preg_match('/^[a-zA-Z0-9_\-]*$/', $value) === 1;
    }

    /**
     * Maps an environment name to the name of its policy file.
     *
     * The name is trimmed and lower-cased. A name starting with a built-in prefix (prod, stage, dev, local,
     * default) maps to that prefix, e.g. 'PROD001' to 'prod'; any other [a-z0-9_-] name is kept, e.g. 'qa',
     * except 'common', the policy every environment includes, which is not an environment and maps to 'default'.
     * A dotted name maps to its prefix only with a single dot, exactly a built-in prefix before it and a
     * non-empty safe suffix after it, e.g. 'dev.local' to 'dev'. Empty, unsafe and other dotted names map to 'default'.
     *
     * @param ?string $env Source environment name, e.g. the ENV environment variable.
     * @return string Policy name, safe to use as a file name.
     */
    public static function normalise_environment(?string $env = 'default'): string {
        if (empty($env) || trim($env) === '') {
            return 'default';
        }

        $env = strtolower(trim($env));
        $prefixes = ['prod', 'stage', 'dev', 'local', 'default'];
        // A dotted name is valid only with a known prefix and one safe, non-empty suffix.
        if (strpos($env, '.') !== false) {
            $parts = explode('.', $env);
            if (
                count($parts) !== 2 ||
                !in_array($parts[0], $prefixes, true) ||
                $parts[1] === '' ||
                !self::is_safe_environment_part($parts[1])
            ) {
                return 'default';
            }
            $env = $parts[0];
        }

        // Reject unsafe names rather than letting Moodle sanitize them into another policy name.
        if (!self::is_safe_environment_part($env)) {
            return 'default';
        }

        // Collapse built-in names and safe suffixes to their canonical policy prefix.
        foreach ($prefixes as $prefix) {
            if (strpos($env, $prefix) === 0) {
                return $prefix;
            }
        }

        // The shared policy is included by every environment's policy; on its own it is none of them.
        if ($env === 'common') {
            return 'default';
        }

        return $env;
    }

    /**
     * Returns the current normalised environment.
     *
     * @param ?string $env Source environment name, or null to read the ENV environment variable.
     * @return string Normalised environment name.
     */
    public static function get_environment(?string $env = null): string {
        if ($env === null) {
            $env = getenv('ENV') !== false ? getenv('ENV') : 'default';
        }
        return self::normalise_environment($env);
    }

    /**
     * Returns the policy path for an environment, without checking that the file exists.
     *
     * Under PHPUnit and Behat it is always tests/fixtures/testingpolicy.php, whatever the environment, so a
     * test run never applies a site's policy; tests that need other settings set them themselves. Behat is
     * recognised before lib/setup.php as lib/setup.php recognises it ({@see self::is_behat_site()}).
     *
     * @param ?string $env Source environment name, or null to read the ENV environment variable.
     * @param ?bool $testing Whether testing mode is active, or null to detect it.
     * @param bool $absolute Whether to return an absolute path.
     * @return string Policy path, relative to $CFG->dirroot unless $absolute, e.g. 'admin/tool/configascode/policy/prod.php'.
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
     */
    public static function get_policy_path(?string $env = null, ?bool $testing = null, bool $absolute = false): string {
        $testing ??= self::is_testing();
        if ($testing) {
            return $absolute
                ? __DIR__ . '/../tests/fixtures/testingpolicy.php'
                : 'admin/tool/configascode/tests/fixtures/testingpolicy.php';
        }

        $env = self::get_environment($env);
        return $absolute
            ? __DIR__ . '/../policy/' . $env . '.php'
            : 'admin/tool/configascode/policy/' . $env . '.php';
    }

    /**
     * Returns whether the application is running in a test environment.
     *
     * @param ?bool $behat Whether Behat is running, or null to detect it ({@see self::is_behat_site()}).
     * @param ?bool $phpunit Whether PHPUnit is running, or null to detect it.
     * @return bool
     */
    public static function is_testing(?bool $behat = null, ?bool $phpunit = null): bool {
        $behat ??= self::is_behat_site();
        $phpunit ??= defined('PHPUNIT_TEST') && PHPUNIT_TEST;
        return $behat || $phpunit;
    }

    /**
     * Whether this process serves core's Behat test site, also before lib/setup.php has decided it.
     *
     * config.php applies the policy before lib/setup.php defines BEHAT_SITE_RUNNING, so on a web request of a
     * Behat run that constant is not there yet. This answers as lib/setup.php will: only on a server whose
     * config.php names a Behat site, for Behat's own scripts (BEHAT_UTIL, BEHAT_TEST), a CLI script run with
     * BEHAT_CLI, or a request whose host, port and path match $CFG->behat_wwwroot or the address of one of the
     * parallel runs ($CFG->behat_parallel_run, as behat_get_run_process() reads it). Mirrors behat_is_test_site(),
     * behat_get_run_process() and behat_is_requested_url() in lib/behat/lib.php, which cannot be loaded here (the
     * first echoes, and lib/setup.php loads the file itself); keep in step. Core's own leniencies are kept on
     * purpose (a path prefix without a segment boundary, the port read from SERVER_PORT, hosts compared as written,
     * the constants by definition): an answer stricter than core's would load the environment's policy on a
     * request core then serves as the Behat site, and a looser one the testing policy on the real site. Not
     * mirrored: the main process of `admin/tool/behat/cli/util.php --parallel` (BEHAT_PARALLEL_UTIL without a run),
     * which core leaves on the real site and which gets the testing policy here; it is a CLI that only spawns runs.
     *
     * @param ?\stdClass $cfg The configuration object, or null for $CFG.
     * @param ?array $server The request's server variables, or null for $_SERVER.
     * @return bool
     */
    public static function is_behat_site(?\stdClass $cfg = null, ?array $server = null): bool {
        if (defined('BEHAT_SITE_RUNNING') && BEHAT_SITE_RUNNING) {
            return true;
        }
        $cfg ??= (isset($GLOBALS['CFG']) && is_object($GLOBALS['CFG'])) ? $GLOBALS['CFG'] : null;
        if ($cfg === null || (empty($cfg->behat_wwwroot) && empty($cfg->behat_dataroot) && empty($cfg->behat_prefix))) {
            return false;
        }
        if (defined('BEHAT_UTIL') || defined('BEHAT_TEST')) {
            return true;
        }
        if (empty($cfg->behat_wwwroot)) {
            return false;
        }
        if (defined('CLI_SCRIPT') && CLI_SCRIPT && getenv('BEHAT_CLI')) {
            return true;
        }
        $server ??= $_SERVER;
        if (!isset($server['REMOTE_ADDR'])) {
            return false;
        }
        $urls = [(string)$cfg->behat_wwwroot];
        foreach ((array)($cfg->behat_parallel_run ?? []) as $run) {
            if (is_array($run) && !empty($run['behat_wwwroot'])) {
                $urls[] = (string)$run['behat_wwwroot'];
            }
        }
        foreach ($urls as $url) {
            if (self::is_requested_url($url, $server)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a request's host, port and script path fall under a site address, as behat_is_requested_url() decides.
     *
     * @param string $url The site address.
     * @param array $server The request's server variables.
     * @return bool
     */
    private static function is_requested_url(string $url, array $server): bool {
        $parsed = parse_url($url . '/');
        if (!is_array($parsed) || !isset($parsed['host'], $server['HTTP_HOST'], $server['SERVER_PORT'])) {
            return false;
        }
        $port = $parsed['port'] ?? ((($parsed['scheme'] ?? '') === 'https') ? 443 : 80);
        $path = rtrim($parsed['path'] ?? '', '/');
        $host = explode(':', (string)$server['HTTP_HOST'])[0];
        $matchespath = ($path === '') || str_starts_with((string)($server['SCRIPT_NAME'] ?? ''), $path);
        return $parsed['host'] === $host && (string)$port === (string)$server['SERVER_PORT'] && $matchespath;
    }
}
