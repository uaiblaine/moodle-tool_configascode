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
 * Policy database synchronisation.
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

use tool_configascode\local\declared_policy;

/**
 * Synchronises the settings the policy declared with their existing database rows.
 *
 * Only what {@see declared_policy} recorded while config.php included the policy in this process is written:
 * never a value config.php forces on its own, never a setting whose name looks secret, never a row that does
 * not exist yet. The synchronisation fails closed: it writes nothing without the bootstrap, when default.php
 * stood in for an environment without a policy of its own, while another process holds the lock, while no
 * environment has been accepted yet, or when this node's environment is not the one the database was last
 * synchronised from. {@see self::accept_environment()} is the only thing that records an environment, so the
 * first one is an administrator's decision on a node whose ENV is right, never whichever node runs first.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
class policy_sync {
    /** Names a setting is never written under: secrets stay in config.php, where they are forced. */
    public const SECRET_PATTERN = '/pass|pwd|(?:^|_)(?:pw|pem|x509|pepper|seed|pat|pin)(?:$|_)|secret|token|salt|credential|private'
        . '|key|hmac|dsn|bearer|jwt|cert|signing|encryption/';
    /**
     * Values never written whatever their name: a private key (the label may carry digits, ED25519), or a URL that
     * carries a password (the user may be empty and the password may hold a '/'; a URL with a port and an at sign later
     * in its path is a false positive, accepted). The user part takes no ':' and both runs are possessive, so a long
     * value is matched in linear time.
     */
    public const SECRET_VALUE_PATTERN = '~-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----|://[^/:\\s@]*+:[^@\\s]++@~';
    /** Names whose old and new values are masked in config_log: keys and certificates that may be public, or may not. */
    public const SENSITIVE_PATTERN = '/key|cert|hash|licen[cs]e|signature/';
    /** What config_log shows instead of a sensitive value, as core's password settings do. */
    private const LOG_MASK = '********';
    /** The plugin component name. */
    private const PLUGIN = 'tool_configascode';
    /** The config hash setting name. */
    private const CONFIG_HASH = 'confighash';
    /** The config timestamp setting name. */
    private const CONFIG_TIME = 'configtime';
    /** The setting naming the environment the database was last synchronised from. */
    private const CONFIG_ENV = 'configenv';
    /** The lock resource serialising every write of the synchronisation, on every node. */
    private const LOCK_RESOURCE = 'policysync';
    /** Seconds accept_environment() waits for a running synchronisation; the task does not wait. */
    private const ACCEPT_LOCK_TIMEOUT = 10;
    /** @var callable Logger callback, defaulting to a no-op. */
    private static $logger = [self::class, 'null_logger'];
    /** @var ?callable Optional test seam callback invoked during sync write. */
    private static $syncwritehook = null;

    /**
     * Returns the SHA256 hash of the declared settings the synchronisation would write.
     *
     * @return string SHA256 hash.
     */
    public static function get_policy_config_hash(): string {
        return hash('sha256', serialize(self::normalise_for_hash(self::get_policy_config_payload())));
    }

    /**
     * Synchronises the declared settings when the policy or the stored values differ.
     *
     * Existing rows are updated, but no rows are created or removed.
     *
     * @return bool True when a sync was performed, false when the DB was already current or the sync was refused.
     * @throws \Throwable If the sync write fails; the transaction is rolled back first.
     */
    public static function sync_if_needed(): bool {
        self::log('Starting policy sync check...');
        $refusal = self::refusal_reason();
        if ($refusal !== null) {
            self::log(get_string($refusal, self::PLUGIN));
            return false;
        }

        $lock = self::get_sync_lock(0);
        if (!$lock) {
            self::log(get_string('syncrefused_locked', self::PLUGIN));
            return false;
        }
        try {
            return self::sync_under_lock();
        } finally {
            $lock->release();
        }
    }

    /**
     * Makes this node's environment the one the database follows, so the next synchronisation writes its policy.
     *
     * The step an administrator takes after changing a site's environment on purpose; cli/acceptenvironment.php
     * calls it. The stored hash is removed so the next run writes, and the change goes to config_log.
     *
     * When ENV was not set for this process (sudo's env_reset drops it), the default policy applied: that is
     * accepted only when the caller names the environment it expects and it is the one this process applied,
     * so an administrator who meant 'prod' does not record 'default'. A named environment is checked always.
     *
     * @param ?string $expected The environment the administrator expects this node to apply (--expected-env).
     * @return string The environment now recorded.
     * @throws \moodle_exception When this process applies no policy of its own, ENV was unset and no matching
     *     environment was named, the named one is not the one applied, or the lock is not granted.
     */
    public static function accept_environment(?string $expected = null): string {
        $refusal = self::refusal_reason();
        if ($refusal !== null) {
            throw new \moodle_exception($refusal, self::PLUGIN);
        }
        $applied = (string)declared_policy::get_environment();
        if ($expected === null && !declared_policy::environment_was_set()) {
            throw new \moodle_exception('acceptrefused_noenv', self::PLUGIN, '', $applied);
        }
        if ($expected !== null && strtolower(trim($expected)) !== $applied) {
            throw new \moodle_exception('acceptrefused_expected', self::PLUGIN, '', (object)[
                'current' => $applied,
                'expected' => s($expected),
            ]);
        }

        $lock = self::get_sync_lock(self::ACCEPT_LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('syncrefused_locked', self::PLUGIN);
        }
        try {
            $environment = (string)declared_policy::get_environment();
            $previous = self::get_stored_environment();
            set_config(self::CONFIG_ENV, $environment, self::PLUGIN);
            unset_config(self::CONFIG_HASH, self::PLUGIN);
            add_to_config_log(self::CONFIG_ENV, $previous, $environment, self::PLUGIN);
            // A new site's initial plugin lists and Dashboard wait for this acceptance: run them at the next cron.
            \tool_configascode\task\apply_initial_plugins_task::bring_forward();
            \tool_configascode\task\apply_initial_dashboard_task::bring_forward();
            return $environment;
        } finally {
            $lock->release();
        }
    }

    /**
     * Returns the environment the database was last synchronised from, read from its row.
     *
     * Read from the table, not through get_config(): a policy could force the setting, and the decision is
     * about what the synchronisation recorded.
     *
     * @return ?string Null before the first synchronisation.
     */
    public static function get_stored_environment(): ?string {
        $value = self::read_own_setting(self::CONFIG_ENV);
        return ($value === false) ? null : $value;
    }

    /**
     * Returns the hash of the last synchronisation, read from its row (a policy could force the setting).
     *
     * @return ?string Null when no synchronisation has written one.
     */
    public static function get_stored_hash(): ?string {
        $value = self::read_own_setting(self::CONFIG_HASH);
        return ($value === false) ? null : $value;
    }

    /**
     * Returns the time of the last synchronisation, read from its row (a policy could force the setting).
     *
     * @return ?int Null when none is stored or the stored value is not a positive number.
     */
    public static function get_stored_time(): ?int {
        $value = self::read_own_setting(self::CONFIG_TIME);
        return (is_numeric($value) && (int)$value > 0) ? (int)$value : null;
    }

    /**
     * The one decision of whether a node's policy may be acted on against this database, as the message to log.
     *
     * Everything {@see self::refusal_reason()} refuses, and also a database that has no accepted environment
     * or follows another one than this node's. The synchronisation asks it under its lock, and the allowlist
     * task asks it whenever this node forces either plugin list, so a node with the wrong ENV changes neither
     * settings nor plugins.
     *
     * @return ?string The refusal, ready for the task log, or null when this node may act.
     */
    public static function environment_refusal_reason(): ?string {
        $refusal = self::refusal_reason();
        if ($refusal !== null) {
            return get_string($refusal, self::PLUGIN);
        }
        $environment = (string)declared_policy::get_environment();
        $storedenvironment = self::get_stored_environment();
        if ($storedenvironment === null) {
            return get_string('syncrefused_unaccepted', self::PLUGIN);
        }
        if ($storedenvironment !== $environment) {
            return get_string('syncrefused_environment', self::PLUGIN, (object)[
                'current' => $environment,
                'stored' => s($storedenvironment),
            ]);
        }
        return null;
    }

    /**
     * Set the logger callback used by this service.
     *
     * Passing null restores the default no-op logger.
     *
     * @param ?callable $logger
     * @return void
     */
    public static function set_logger(?callable $logger): void {
        self::$logger = $logger ?? [self::class, 'null_logger'];
    }

    /**
     * Sets a sync write hook used by tests.
     *
     * @param ?callable $hook
     * @return void
     */
    public static function set_sync_write_hook(?callable $hook): void {
        self::$syncwritehook = $hook;
    }

    /**
     * Returns whether a setting name looks secret, so the synchronisation never writes it.
     *
     * @param string $name Setting name.
     * @return bool
     */
    public static function is_secret_name(string $name): bool {
        return preg_match(self::SECRET_PATTERN, strtolower($name)) === 1;
    }

    /**
     * Returns whether a value looks like a secret whatever its setting's name: a private key, or a URL with a password.
     *
     * @param mixed $value The policy's value.
     * @return bool
     */
    public static function is_secret_value(mixed $value): bool {
        $value = self::value_for_database($value);
        // A matching error (a backtracking or JIT stack limit) counts as a secret: the value is skipped.
        return $value !== null && preg_match(self::SECRET_VALUE_PATTERN, $value) !== 0;
    }

    /**
     * Returns whether config.php included applypolicy.php in this process.
     *
     * @return bool
     */
    protected static function bootstrap_included(): bool {
        return helper::bootstrap_included(static::bootstrap_constant());
    }

    /**
     * The name of the constant applypolicy.php defines; a test seam for a constant of its own.
     *
     * @return string
     */
    protected static function bootstrap_constant(): string {
        return helper::BOOTSTRAP_CONSTANT;
    }

    /**
     * The one decision of whether this process may write: the language string key of the refusal, or null.
     *
     * Both doors that write, {@see self::sync_if_needed()} and {@see self::accept_environment()}, ask it before
     * taking the lock.
     *
     * @return ?string
     */
    private static function refusal_reason(): ?string {
        if (!static::bootstrap_included() || !declared_policy::is_recorded()) {
            return 'syncrefused_bootstrap';
        }
        if (declared_policy::fell_back()) {
            return 'syncrefused_fallback';
        }
        return null;
    }

    /**
     * Logs when a second policy application in this process was ignored, so the first record stands.
     *
     * @return void
     */
    private static function log_ignored_policy_records(): void {
        $ignored = declared_policy::get_ignored_count();
        if ($ignored > 0) {
            self::log(get_string('syncnote_reapplied', self::PLUGIN, $ignored));
        }
    }

    /**
     * Logs each declared core setting the synchronisation will not write because config.php owns its name.
     *
     * @return void
     */
    private static function log_refused_core_names(): void {
        foreach (array_keys(declared_policy::get_core_settings()) as $name) {
            if (helper::is_bootstrap_name((string)$name)) {
                self::log(get_string('syncrefused_corename', self::PLUGIN, (string)$name));
            }
        }
    }

    /**
     * Logs each declared setting the synchronisation will not write because its value looks secret.
     *
     * @return void
     */
    private static function log_refused_secret_values(): void {
        $declared = ['' => declared_policy::get_core_settings()] + declared_policy::get_plugin_settings();
        foreach ($declared as $plugin => $settings) {
            foreach ($settings as $name => $value) {
                if (self::is_secret_value($value)) {
                    $label = ($plugin === '' ? '' : $plugin . '/') . $name;
                    self::log(get_string('syncrefused_secretvalue', self::PLUGIN, $label));
                }
            }
        }
    }

    /**
     * The one lock over writing a policy's values to the database: the synchronisation, the acceptance of an
     * environment and {@see local\initial_apply} take it.
     *
     * @param int $timeout Seconds to wait; 0 not to wait.
     * @return \core\lock\lock|false False when another process holds it.
     */
    public static function get_sync_lock(int $timeout): \core\lock\lock|false {
        $factory = \core\lock\lock_config::get_lock_factory(self::PLUGIN);
        return $factory->get_lock(self::LOCK_RESOURCE, $timeout);
    }

    /**
     * Compares and writes, with the lock held.
     *
     * @return bool
     * @throws \Throwable If the sync write fails; the transaction is rolled back first.
     */
    private static function sync_under_lock(): bool {
        self::log_ignored_policy_records();
        self::log_refused_core_names();
        self::log_refused_secret_values();
        $refusal = self::environment_refusal_reason();
        if ($refusal !== null) {
            self::log($refusal);
            return false;
        }

        $hash = self::get_policy_config_hash();
        if (self::should_skip_sync(static::get_stored_sync_hash(), $hash)) {
            $storedtime = self::read_own_setting(self::CONFIG_TIME);
            if (!is_numeric($storedtime) || (int)$storedtime <= 0) {
                set_config(self::CONFIG_TIME, time(), self::PLUGIN);
            }
            self::log('Policy sync check complete: no changes detected.');
            return false;
        }

        $transaction = static::start_sync_transaction();
        try {
            static::perform_policy_sync_write($hash);
            $transaction->allow_commit();
            return true;
        } catch (\Throwable $e) {
            $transaction->rollback($e);
            // The rollback rethrows $e; this line keeps the contract explicit for a transaction double.
            throw $e;
        }
    }

    /**
     * Determine whether the sync should be skipped because the existing DB state matches the policy.
     *
     * @param mixed $storedhash Current stored hash.
     * @param string $hash Current policy hash.
     * @return bool
     */
    private static function should_skip_sync(mixed $storedhash, string $hash): bool {
        return is_string($storedhash) && hash_equals($storedhash, $hash) && self::policy_db_state_matches();
    }

    /**
     * Returns the declared settings the synchronisation writes: those with a row and a value, not secret.
     *
     * @return array Two maps: 'core' by name and 'plugins' by plugin and name, each with the policy's value.
     */
    private static function get_policy_config_payload(): array {
        global $DB;

        $payload = ['core' => [], 'plugins' => []];
        foreach (declared_policy::get_core_settings() as $name => $value) {
            $name = (string)$name;
            if (self::is_syncable(null, $name, $value) && $DB->record_exists('config', ['name' => $name])) {
                $payload['core'][$name] = $value;
            }
        }
        foreach (declared_policy::get_plugin_settings() as $plugin => $settings) {
            $plugin = (string)$plugin;
            foreach ($settings as $name => $value) {
                $name = (string)$name;
                $exists = $DB->record_exists('config_plugins', ['plugin' => $plugin, 'name' => $name]);
                if (self::is_syncable($plugin, $name, $value) && $exists) {
                    $payload['plugins'][$plugin][$name] = $value;
                }
            }
        }
        return $payload;
    }

    /**
     * Whether a declared setting may be written: it has a value, neither its name nor its value looks secret,
     * and it is not one of the synchronisation's own records. A core name config.php owns, or that decides who
     * may log in or what code runs ({@see helper::is_bootstrap_name()}), is never written, whatever the policy says.
     *
     * @param ?string $plugin Plugin component, or null for core.
     * @param string $name Setting name.
     * @param mixed $value The policy's value.
     * @return bool
     */
    private static function is_syncable(?string $plugin, string $name, mixed $value): bool {
        if ($value === null || self::is_secret_name($name) || ($plugin === null && helper::is_bootstrap_name($name))) {
            return false;
        }
        if (self::is_secret_value($value)) {
            return false;
        }
        return !($plugin === self::PLUGIN && in_array($name, [self::CONFIG_HASH, self::CONFIG_TIME, self::CONFIG_ENV], true));
    }

    /**
     * Starts the transaction used by synchronisation.
     *
     * @return \moodle_transaction
     */
    protected static function start_sync_transaction(): \moodle_transaction {
        global $DB;
        return $DB->start_delegated_transaction();
    }

    /**
     * Reads the stored sync hash from its row.
     *
     * @return mixed
     */
    protected static function get_stored_sync_hash(): mixed {
        return self::read_own_setting(self::CONFIG_HASH);
    }

    /**
     * Reads one of the synchronisation's own settings from the config_plugins table, bypassing forced values.
     *
     * @param string $name Setting name.
     * @return string|false False when the row does not exist.
     */
    private static function read_own_setting(string $name): string|false {
        global $DB;
        return $DB->get_field('config_plugins', 'value', ['plugin' => self::PLUGIN, 'name' => $name]);
    }

    /**
     * Writes the declared values and the sync metadata.
     *
     * @param string $hash Policy hash.
     * @return void
     */
    protected static function perform_policy_sync_write(string $hash): void {
        if (is_callable(self::$syncwritehook)) {
            call_user_func(self::$syncwritehook, $hash);
        }
        self::write_policy_config_values();
        set_config(self::CONFIG_HASH, $hash, self::PLUGIN);
        set_config(self::CONFIG_TIME, time(), self::PLUGIN);
    }

    /**
     * Checks whether the declared rows hold the declared values.
     *
     * @return bool
     */
    private static function policy_db_state_matches(): bool {
        global $DB;

        $payload = self::get_policy_config_payload();
        foreach ($payload['core'] as $name => $value) {
            $stored = $DB->get_field('config', 'value', ['name' => $name]);
            if ($stored !== false && self::value_for_database($value) !== (string)$stored) {
                return false;
            }
        }
        foreach ($payload['plugins'] as $plugin => $settings) {
            foreach ($settings as $name => $value) {
                $stored = $DB->get_field('config_plugins', 'value', ['plugin' => $plugin, 'name' => $name]);
                if ($stored !== false && self::value_for_database($value) !== (string)$stored) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Writes the declared values to their existing rows.
     *
     * @return void
     */
    private static function write_policy_config_values(): void {
        $payload = self::get_policy_config_payload();
        foreach ($payload['core'] as $name => $value) {
            self::write_config_value((string)$name, $value);
        }
        foreach ($payload['plugins'] as $plugin => $settings) {
            foreach ($settings as $name => $value) {
                self::write_config_value((string)$name, $value, (string)$plugin);
            }
        }
    }

    /**
     * Normalises a value recursively so its hash is stable.
     *
     * @param mixed $value
     * @return mixed
     */
    private static function normalise_for_hash(mixed $value): mixed {
        if (is_object($value)) {
            $value = (array)$value;
        }
        if (!is_array($value)) {
            return $value;
        }
        foreach ($value as $key => $item) {
            $value[$key] = self::normalise_for_hash($item);
        }
        if (!array_is_list($value)) {
            ksort($value);
        }
        return $value;
    }

    /**
     * Persists a config value when its database row already exists and holds another value.
     *
     * config_log gets the value the row held, read from the table (get_config() would return the forced
     * value), and masked values for a name that looks sensitive.
     *
     * @param string $name Config name.
     * @param mixed $value Config value.
     * @param ?string $plugin Plugin component, or null for core config.
     * @return void
     */
    private static function write_config_value(string $name, mixed $value, ?string $plugin = null): void {
        global $DB;

        // Core's set_config() writes a plugin name of '' or '0' to the core table: such a name is never written.
        if ($plugin !== null && empty($plugin)) {
            return;
        }
        $table = ($plugin === null) ? 'config' : 'config_plugins';
        $conditions = ($plugin === null) ? ['name' => $name] : ['name' => $name, 'plugin' => $plugin];
        $oldvalue = $DB->get_field($table, 'value', $conditions);
        if ($oldvalue === false || $value === null) {
            return;
        }
        $newvalue = self::value_for_database($value);
        if ((string)$oldvalue === $newvalue) {
            return;
        }

        self::log('Writing config value for ' . ($plugin !== null ? $plugin . '/' : '') . $name . ' to database.');
        set_config($name, $newvalue, $plugin);
        add_to_config_log(
            $name,
            self::value_for_log($name, (string)$oldvalue),
            self::value_for_log($name, $newvalue),
            $plugin
        );
    }

    /**
     * Returns the value config_log keeps for a setting: the value itself, or a mask for a sensitive name or a
     * value that looks secret.
     *
     * @param string $name Setting name.
     * @param string $value Value as stored.
     * @return string
     */
    private static function value_for_log(string $name, string $value): string {
        $sensitive = self::is_secret_name($name) || preg_match(self::SENSITIVE_PATTERN, strtolower($name)) === 1
            || self::is_secret_value($value);
        return ($sensitive && $value !== '') ? self::LOG_MASK : $value;
    }

    /**
     * Converts a policy value to the representation used in Moodle config tables.
     *
     * Booleans become '1' or '0', arrays and objects JSON ('' when encoding fails), null stays null.
     *
     * @param mixed $value
     * @return ?string
     */
    private static function value_for_database(mixed $value): ?string {
        if ($value === null) {
            return null;
        }
        if (is_bool($value)) {
            return (string)(int)$value;
        }
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value);
            return $value === false ? '' : $value;
        }
        return (string)$value;
    }

    /**
     * Send a sync message to the configured logger.
     *
     * @param string $message The message to write.
     * @return void
     */
    private static function log(string $message): void {
        (self::$logger)($message);
    }

    /**
     * Default no-op logger.
     *
     * @param string $message
     * @return void
     */
    private static function null_logger(string $message): void {
    }
}
