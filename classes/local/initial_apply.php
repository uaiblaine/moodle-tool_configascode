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
use tool_configascode\policy_sync;
use tool_configascode\presetshelper;

/**
 * Applies the initial files of this node's environment to a site that is already installed.
 *
 * Core reads local/defaults.php only for a setting that has no value yet, so an installed site has no way to take, or
 * to go back to, the values of its initial files. cli/applyinitial.php and the page applyinitial.php are the two doors,
 * and neither decides anything: {@see self::plan()} says what a run would do and {@see self::apply()} does it.
 *
 * The files are read as text by {@see policy_reader}, never run; what the export refuses (a secret, a path, a
 * bootstrap key, a theme, this plugin) is an unread line there and cannot be written from here. A statement that names
 * no setting may change any of them, so nothing is applied then. A run writes only what its preview showed: a setting
 * that appears with what was written waits for the next one, judged by the rules as they stand then. It needs
 * moodle/site:config, refuses the environments the synchronisation refuses and holds the synchronisation's lock. Each
 * value is written as the administration saves it: by the setting's own write_setting(), which validates and logs to
 * config_log, followed by the setting's updated callback. Only settings the administration lists are written, never
 * one config.php or the forced policy holds, and never a value the setting would drop or store only in part.
 *
 * Nothing here is cached between requests: the files are node-local code and the plan is computed again on the node
 * that applies it, which refuses a plan that is not the one the preview showed.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class initial_apply {
    /** Write only the declared settings that have no value, as core does at install. */
    public const MODE_MISSING = 'missing';

    /** Write every declared setting. */
    public const MODE_RESET = 'reset';

    /** The setting has no value and gets the initial one. */
    public const ACTION_CREATE = 'create';

    /** The setting's value is replaced by the initial one. */
    public const ACTION_CHANGE = 'change';

    /** The setting already holds the initial value. */
    public const ACTION_SAME = 'same';

    /** The setting has a value and the mode only writes missing ones. */
    public const ACTION_KEEP = 'keep';

    /** config.php or the forced policy holds the setting, so its stored value is not what the site reads. */
    public const ACTION_FORCED = 'forced';

    /** The administration of this site lists no such setting. */
    public const ACTION_UNKNOWN = 'unknown';

    /** Core cannot take the setting as an initial value, see {@see initial_value::from_stored()}. */
    public const ACTION_UNSUPPORTED = 'unsupported';

    /** The setting would not keep the value as given, see {@see initial_value::accepts()}. */
    public const ACTION_INVALID = 'invalid';

    /** Seconds to wait for the synchronisation's lock. */
    private const LOCK_TIMEOUT = 10;

    /** @var presetshelper The export's rules, built again for each plan. */
    private presetshelper $rules;

    /** @var policy_reader The reader of the deployed files. */
    private policy_reader $reader;

    /** @var string The class that decides the environment and owns the lock. */
    private string $sync;

    /** @var array The admin settings of the last plan, by 'plugin/name'. */
    private array $settings = [];

    /**
     * The apply of the deployed files.
     *
     * @param ?policy_reader $reader Reader of the files, or null for the plugin's policy/ directory; a seam for tests.
     * @param string $sync The policy synchronisation class that decides the environment; a seam for tests.
     */
    public function __construct(?policy_reader $reader = null, string $sync = policy_sync::class) {
        $this->reader = $reader ?? new policy_reader(new presetshelper(''));
        $this->sync = $sync;
    }

    /**
     * The two modes of a run.
     *
     * @return string[]
     */
    public static function modes(): array {
        return [self::MODE_MISSING, self::MODE_RESET];
    }

    /**
     * What a run in a mode would do now, writing nothing.
     *
     * @param string $mode A MODE_ constant.
     * @return array An array with 'mode'; 'refusal' (?string, why this node may not apply, plain text; then the rest is
     *     empty); 'environment'; 'files' (the two initial files, each with 'file' and 'exists'); 'rows' (by
     *     'plugin/name', each with 'plugin' ('none' for core), 'name', 'file', 'line', 'label' (?string), 'action' (an
     *     ACTION_ constant), 'initial' (as the configuration table would hold it), 'current' (?string, null without a
     *     value or when hidden), 'hidden' (bool: the current value looks like a secret), 'review' (REVIEW_ codes of
     *     {@see presetshelper::classify()}) and 'astext' (bool: the file writes as text what core reads only as an array));
     *     'unread' (list of 'file', 'line' and 'name' (?string): lines a run does not apply); and 'hash', which apply()
     *     takes to refuse a plan that changed.
     * @throws \required_capability_exception Without moodle/site:config.
     * @throws moodle_exception For an unknown mode.
     */
    public function plan(string $mode): array {
        $this->require_allowed($mode);
        $refusal = $this->sync::environment_refusal_reason();
        return ($refusal === null) ? $this->compute($mode) : self::refused($mode, $refusal);
    }

    /**
     * Writes what the plan of a mode says, under the synchronisation's lock.
     *
     * Refused before the first write: without the right, for an unknown mode, on an environment the synchronisation
     * refuses (asked again once the lock is held), while the lock is held elsewhere, when a file cannot be read or
     * holds a statement that cannot be followed, and, given the hash of a preview, when the plan is no longer that one.
     *
     * @param string $mode A MODE_ constant.
     * @param ?string $expectedhash The 'hash' of the plan the user confirmed, or null to apply the current one.
     * @return array An array with 'environment'; 'written' and 'rejected' (rows of {@see self::plan()} by key, a
     *     rejected one with 'error', plain text: what the setting answered); 'pending' (int: settings that can be written
     *     only now, after these) and 'unread'.
     * @throws \required_capability_exception Without moodle/site:config.
     * @throws moodle_exception applyrefused_mode, applyrefused, syncrefused_locked or applyrefused_changed.
     */
    public function apply(string $mode, ?string $expectedhash = null): array {
        $this->require_allowed($mode);
        $this->require_environment();
        $lock = $this->sync::get_sync_lock(self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new moodle_exception('syncrefused_locked', 'tool_configascode');
        }
        try {
            $this->require_environment();
            $plan = $this->compute($mode);
            if ($plan['refusal'] !== null) {
                throw new moodle_exception('applyrefused', 'tool_configascode', '', $plan['refusal']);
            }
            if ($expectedhash !== null && !hash_equals($plan['hash'], $expectedhash)) {
                throw new moodle_exception('applyrefused_changed', 'tool_configascode');
            }
            return $this->write($plan);
        } finally {
            $lock->release();
        }
    }

    /**
     * The right and the mode, asked by both entry points.
     *
     * @param string $mode The mode asked for.
     * @return void
     * @throws \required_capability_exception Without moodle/site:config.
     * @throws moodle_exception For an unknown mode.
     */
    private function require_allowed(string $mode): void {
        require_capability('moodle/site:config', \context_system::instance());
        if (!in_array($mode, self::modes(), true)) {
            throw new moodle_exception('applyrefused_mode', 'tool_configascode');
        }
    }

    /**
     * Refuses an environment the synchronisation refuses.
     *
     * @return void
     * @throws moodle_exception applyrefused, with the synchronisation's reason.
     */
    private function require_environment(): void {
        $refusal = $this->sync::environment_refusal_reason();
        if ($refusal !== null) {
            throw new moodle_exception('applyrefused', 'tool_configascode', '', $refusal);
        }
    }

    /**
     * A plan that only says why nothing can be applied.
     *
     * @param string $mode The mode.
     * @param string $refusal The reason, plain text.
     * @return array As {@see self::plan()}.
     */
    private static function refused(string $mode, string $refusal): array {
        return ['mode' => $mode, 'refusal' => $refusal, 'environment' => null, 'files' => [], 'rows' => [], 'unread' => [],
            'hash' => ''];
    }

    /**
     * The plan of a mode on an accepted environment.
     *
     * The environment is the one the policy was applied for in this request, which the database has accepted; it has a
     * policy of its own (the synchronisation refuses a fallback), so core's include of the initial files never falls
     * back to default.initial.php here.
     *
     * @param string $mode A MODE_ constant.
     * @return array As {@see self::plan()}.
     */
    private function compute(string $mode): array {
        $environment = (string)declared_policy::get_environment();
        // The tree first, then the rules and the reader anew: what is saved adds settings and changes what is refused.
        $this->settings = initial_value::settings(true);
        $this->rules = new presetshelper('');
        $files = $this->reader->fresh($this->rules)->read($environment)['files'];
        $common = $files['commoninitial'];
        $env = $files['envinitial'];

        $unread = [];
        foreach ([$common, $env] as $file) {
            foreach ($file['unread'] as $line) {
                // A file that was not read at all leaves nothing to say about what the other one's values should be.
                if ($line['line'] === 0) {
                    return self::refused($mode, get_string('applyrefused_unreadfile', 'tool_configascode', $file['file']));
                }
                if ($line['name'] === null || empty($line['contained'])) {
                    $a = ['file' => $file['file'], 'line' => $line['line']];
                    return self::refused($mode, get_string('applyrefused_unreadstatement', 'tool_configascode', $a));
                }
                $unread[] = ['file' => $file['file']] + $line;
            }
        }

        $rows = [];
        foreach (self::declared($common, $env) as $key => $entry) {
            $rows[$key] = $this->row($mode, $entry, $this->settings[$key] ?? null);
        }
        ksort($rows, SORT_STRING);

        $judged = array_map(
            fn(array $row): array => [$row['action'], $row['initial'], $row['current'], $row['hidden']],
            $rows
        );
        return [
            'mode' => $mode,
            'refusal' => null,
            'environment' => $environment,
            'files' => array_map(
                fn(array $file): array => ['file' => $file['file'], 'exists' => $file['exists']],
                [$common, $env]
            ),
            'rows' => $rows,
            'unread' => $unread,
            'hash' => hash('sha256', serialize([$mode, $environment, $judged, $unread])),
        ];
    }

    /**
     * What the two initial files declare together, as core's include of them would leave it.
     *
     * The common file is included first and the environment's file after it, which wins, except for a line above its own
     * require of the common file. A setting named by a line that cannot be read is dropped from that file and from what
     * it would override: its value is not known.
     *
     * @param array $common The common initial file, as {@see policy_reader::read()} gives it.
     * @param array $env The environment's initial file.
     * @return array Entries of the reader by 'plugin/name', each with the 'file' it comes from.
     */
    private static function declared(array $common, array $env): array {
        $declared = [];
        foreach ($common['entries'] as $key => $entry) {
            $declared[$key] = $entry + ['file' => $common['file']];
        }
        $unreadcommon = array_flip(array_filter(array_column($common['unread'], 'name')));
        $declared = array_diff_key($declared, $unreadcommon);
        foreach ($env['entries'] as $key => $entry) {
            // A line above the require of the common file is overwritten by whatever that file writes, read or not.
            if (!in_array($key, $env['beforecommon'], true) || (!isset($declared[$key]) && !isset($unreadcommon[$key]))) {
                $declared[$key] = $entry + ['file' => $env['file']];
            }
        }
        return array_diff_key($declared, array_flip(array_filter(array_column($env['unread'], 'name'))));
    }

    /**
     * One setting of the plan.
     *
     * @param string $mode A MODE_ constant.
     * @param array $entry The reader's entry with its 'file'.
     * @param ?\admin_setting $setting The setting, or null when the administration lists none of that name.
     * @return array One row of {@see self::plan()}.
     */
    private function row(string $mode, array $entry, ?\admin_setting $setting): array {
        $row = [
            'plugin' => $entry['plugin'],
            'name' => $entry['name'],
            'file' => $entry['file'],
            'line' => $entry['line'],
            'label' => null,
            'action' => self::ACTION_UNKNOWN,
            'initial' => $entry['value'],
            'current' => null,
            'hidden' => false,
            'review' => $this->rules->classify($entry['plugin'], $entry['name'], $entry['value'])['review'],
            'astext' => false,
        ];
        if ($setting === null) {
            return $row;
        }
        $row['label'] = (string)$setting->visiblename;
        $row['astext'] = !is_array($entry['php']) && initial_value::takes_array($setting);

        $value = $setting->get_setting();
        $current = ($value === null) ? null : initial_value::to_stored($setting, $value);
        $same = $current !== null && initial_value::same($setting, $current, $entry['value']);
        if ($current !== null && $this->rules->classify($entry['plugin'], $entry['name'], $current)['refusal'] !== null) {
            $row['hidden'] = true;
        } else {
            $row['current'] = $current;
        }

        $row['action'] = match (true) {
            self::is_forced($setting) => self::ACTION_FORCED,
            !initial_value::from_stored($setting, $entry['value'])[0] => self::ACTION_UNSUPPORTED,
            !initial_value::accepts($setting, $entry['value']) => self::ACTION_INVALID,
            $value === null => self::ACTION_CREATE,
            $mode === self::MODE_MISSING => self::ACTION_KEEP,
            $same => self::ACTION_SAME,
            default => self::ACTION_CHANGE,
        };
        return $row;
    }

    /**
     * Whether config.php or the forced policy holds a setting.
     *
     * @param \admin_setting $setting The setting.
     * @return bool
     */
    private static function is_forced(\admin_setting $setting): bool {
        global $CFG;
        if (empty($setting->plugin)) {
            return array_key_exists($setting->name, $CFG->config_php_settings);
        }
        $forced = $CFG->forced_plugin_settings[$setting->plugin] ?? null;
        return is_array($forced) && array_key_exists($setting->name, $forced);
    }

    /**
     * Writes the rows of a plan that say so, and no other.
     *
     * @param array $plan A plan without a refusal.
     * @return array As {@see self::apply()}.
     */
    private function write(array $plan): array {
        $written = [];
        $rejected = [];
        foreach (self::writes($plan['rows']) as $key => $row) {
            $error = $this->write_one($this->settings[$key], $row['initial']);
            if ($error === null) {
                $written[$key] = $row;
            } else {
                $rejected[$key] = $row + ['error' => $error];
            }
        }
        $after = self::writes($this->compute($plan['mode'])['rows']);
        return [
            'environment' => $plan['environment'],
            'written' => $written,
            'rejected' => $rejected,
            'pending' => count(array_diff_key($after, $written, $rejected)),
            'unread' => $plan['unread'],
        ];
    }

    /**
     * The rows a run writes.
     *
     * @param array $rows Rows of {@see self::plan()}.
     * @return array
     */
    private static function writes(array $rows): array {
        return array_filter(
            $rows,
            fn(array $row): bool => in_array($row['action'], [self::ACTION_CREATE, self::ACTION_CHANGE], true)
        );
    }

    /**
     * Saves one setting as the administration's own save does, and reads it back.
     *
     * The setting's flags (advanced, locked) are given their defaults only when the setting had no value, as core does
     * when it applies defaults: the initial files hold values, so a reset leaves an administrator's flags alone.
     *
     * @param \admin_setting $setting The setting.
     * @param string $stored The value as the configuration table would hold it.
     * @return ?string Null when the setting holds the value now, else why not, plain text.
     */
    private function write_one(\admin_setting $setting, string $stored): ?string {
        try {
            $original = $setting->get_setting();
            $error = (string)$setting->write_setting(initial_value::write_form($setting, $stored));
            if ($error !== '') {
                return html_to_text($error, 0, false);
            }
            if ($original === null) {
                $setting->write_setting_flags(null);
            }
            $setting->post_write_settings($original);

            $value = $setting->get_setting();
        } catch (\Throwable $e) {
            // One setting's save failing says nothing of the others, and the report of what was written must survive.
            return $this->failure_text($setting, $stored, $e->getMessage());
        }
        $now = ($value === null) ? null : initial_value::to_stored($setting, $value);
        if ($now === null || !initial_value::same($setting, $now, $stored)) {
            return get_string('apply_notkept', 'tool_configascode');
        }
        return null;
    }

    /**
     * What to report of a save that threw: whether the value was stored before it did.
     *
     * @param \admin_setting $setting The setting.
     * @param string $stored The value that was being written.
     * @param string $message The exception's message.
     * @return string
     */
    private function failure_text(\admin_setting $setting, string $stored, string $message): string {
        $value = $setting->get_setting();
        $now = ($value === null) ? null : initial_value::to_stored($setting, $value);
        return ($now !== null && initial_value::same($setting, $now, $stored))
            ? get_string('apply_savedthenfailed', 'tool_configascode', $message) : $message;
    }
}
