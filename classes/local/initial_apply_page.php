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
use tool_configascode\presetshelper;

/**
 * What applyinitial.php and cli/applyinitial.php show of a run of {@see initial_apply}, and the page's one posted step.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class initial_apply_page {
    /** A value longer than this many characters is cut. */
    private const VALUE_LENGTH = 80;

    /**
     * Applies when the confirmation was posted with the session key, then plans what a run would do now.
     *
     * Only a POST applies: the same fields in a link do nothing. Without moodle/site:config the plan that follows throws.
     *
     * @param initial_apply $apply The apply.
     * @return array An array with 'mode' (the mode to preview), 'result' (?array of {@see initial_apply::apply()}),
     *     'error' (?string, why a posted run was refused) and 'plan' (see {@see initial_apply::plan()}).
     * @throws \required_capability_exception Without moodle/site:config.
     */
    public static function handle(initial_apply $apply): array {
        $mode = optional_param('mode', initial_apply::MODE_MISSING, PARAM_ALPHA);
        if (!in_array($mode, initial_apply::modes(), true)) {
            $mode = initial_apply::MODE_MISSING;
        }
        $result = null;
        $error = null;
        $posted = data_submitted();
        if ($posted && !empty($posted->apply)) {
            try {
                require_sesskey();
                $result = $apply->apply(required_param('mode', PARAM_ALPHA), required_param('hash', PARAM_ALPHANUM));
            } catch (moodle_exception $e) {
                $error = $e->getMessage();
            }
        }
        return ['mode' => $mode, 'result' => $result, 'error' => $error, 'plan' => $apply->plan($mode)];
    }

    /**
     * The template's context.
     *
     * @param array $state The result of {@see self::handle()}.
     * @param \moodle_url $url The page.
     * @return array Context of tool_configascode/applyinitial.
     */
    public static function context(array $state, \moodle_url $url): array {
        $plan = $state['plan'];
        $modes = [];
        foreach (initial_apply::modes() as $mode) {
            $modes[] = [
                'value' => $mode,
                'label' => self::mode_label($mode),
                'description' => ($mode === initial_apply::MODE_RESET)
                    ? get_string('apply_mode_reset_desc', 'tool_configascode')
                    : get_string('apply_mode_missing_desc', 'tool_configascode'),
                'checked' => $mode === $state['mode'],
            ];
        }

        $groups = [0 => [], 1 => [], 2 => []];
        foreach ($plan['rows'] as $key => $row) {
            $groups[self::group($row['action'])][] = self::row_context((string)$key, $row);
        }
        $headings = [
            0 => fn(int $count): string => get_string('apply_group_write', 'tool_configascode', $count),
            1 => fn(int $count): string => get_string('apply_group_skip', 'tool_configascode', $count),
            2 => fn(int $count): string => get_string('apply_group_unchanged', 'tool_configascode', $count),
        ];
        $tables = [];
        foreach ($groups as $group => $rows) {
            if ($rows) {
                $tables[] = ['heading' => $headings[$group](count($rows)), 'open' => $group !== 2, 'rows' => $rows];
            }
        }

        $unread = array_map([self::class, 'unread_text'], $plan['unread']);
        $nofiles = $plan['refusal'] === null && array_filter(array_column($plan['files'], 'exists')) === [];
        return [
            'url' => $url->out_omit_querystring(),
            'sesskey' => sesskey(),
            'modes' => $modes,
            'mode' => $state['mode'],
            'hash' => $plan['hash'],
            'error' => $state['error'],
            'refusal' => $plan['refusal'],
            'accepted' => $plan['refusal'] === null,
            'environment' => ($plan['environment'] === null) ? null
                : get_string('apply_environment', 'tool_configascode', $plan['environment']),
            'nofiles' => $nofiles ? get_string('apply_nofiles', 'tool_configascode', $plan['environment']) : null,
            'tables' => $tables,
            'hasunread' => $unread !== [],
            'unread' => $unread,
            'writes' => count($groups[0]),
            'canapply' => $groups[0] !== [],
            'applylabel' => get_string('apply_run', 'tool_configascode', count($groups[0])),
            'nothing' => $plan['refusal'] === null && !$nofiles && $groups[0] === [],
            'result' => self::result_context($state['result']),
        ];
    }

    /**
     * The label of a mode.
     *
     * @param string $mode A MODE_ constant.
     * @return string
     */
    public static function mode_label(string $mode): string {
        return ($mode === initial_apply::MODE_RESET)
            ? get_string('apply_mode_reset', 'tool_configascode')
            : get_string('apply_mode_missing', 'tool_configascode');
    }

    /**
     * What happens to a setting, in words.
     *
     * @param string $action An ACTION_ constant of {@see initial_apply}.
     * @return string
     */
    public static function action_label(string $action): string {
        return match ($action) {
            initial_apply::ACTION_CREATE => get_string('apply_action_create', 'tool_configascode'),
            initial_apply::ACTION_CHANGE => get_string('apply_action_change', 'tool_configascode'),
            initial_apply::ACTION_SAME => get_string('apply_action_same', 'tool_configascode'),
            initial_apply::ACTION_KEEP => get_string('apply_action_keep', 'tool_configascode'),
            initial_apply::ACTION_FORCED => get_string('apply_action_forced', 'tool_configascode'),
            initial_apply::ACTION_UNKNOWN => get_string('apply_action_unknown', 'tool_configascode'),
            initial_apply::ACTION_UNSUPPORTED => get_string('apply_action_unsupported', 'tool_configascode'),
            initial_apply::ACTION_INVALID => get_string('apply_action_invalid', 'tool_configascode'),
        };
    }

    /**
     * A value on one line, cut when long, with no control character a terminal or a page would act on.
     *
     * @param ?string $value The value, null for none.
     * @param bool $hidden Whether the value is not to be shown.
     * @return string Plain text.
     */
    public static function display_value(?string $value, bool $hidden = false): string {
        if ($hidden) {
            return get_string('apply_value_hidden', 'tool_configascode');
        }
        if ($value === null) {
            return get_string('apply_value_none', 'tool_configascode');
        }
        if ($value === '') {
            return get_string('apply_value_empty', 'tool_configascode');
        }
        $value = self::plain($value);
        return (\core_text::strlen($value) > self::VALUE_LENGTH)
            ? \core_text::substr($value, 0, self::VALUE_LENGTH) . '…' : $value;
    }

    /**
     * A value whole, when {@see self::display_value()} cuts or changes it: lines kept, other control characters out.
     *
     * @param string $value The stored value.
     * @param bool $hidden Whether the value is never shown.
     * @return ?string Null when there is nothing more to show.
     */
    public static function full_value(string $value, bool $hidden = false): ?string {
        if ($hidden || $value === '') {
            return null;
        }
        $full = (string)preg_replace('/(?![\n\t])[\p{Cc}\p{Cf}]/u', ' ', mb_convert_encoding($value, 'UTF-8', 'UTF-8'));
        return ($full === self::display_value($value)) ? null : $full;
    }

    /**
     * Text as valid UTF-8 on one line, without control or text direction characters.
     *
     * @param string $text Any text.
     * @return string
     */
    public static function plain(string $text): string {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        return trim((string)preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $text));
    }

    /**
     * An unread line, in words: where it is and, when it can be told, which setting it names; never its value.
     *
     * @param array $line 'file', 'line' and 'name' (?string).
     * @return string
     */
    public static function unread_text(array $line): string {
        $a = [
            'file' => $line['file'],
            'line' => $line['line'],
            'name' => ($line['name'] === null) ? '' : export_page::display_key('s:' . $line['name']),
        ];
        return ($line['name'] === null)
            ? get_string('apply_unreadstatement', 'tool_configascode', $a)
            : get_string('apply_unreadline', 'tool_configascode', $a);
    }

    /**
     * Which table a row belongs to: written (0), not written for a reason (1) or already as it would be (2).
     *
     * @param string $action An ACTION_ constant.
     * @return int
     */
    private static function group(string $action): int {
        return match ($action) {
            initial_apply::ACTION_CREATE, initial_apply::ACTION_CHANGE => 0,
            initial_apply::ACTION_SAME, initial_apply::ACTION_KEEP => 2,
            default => 1,
        };
    }

    /**
     * One row of a table.
     *
     * @param string $key 'plugin/name'.
     * @param array $row A row of the plan.
     * @return array
     */
    private static function row_context(string $key, array $row): array {
        $notes = [];
        if ($row['astext']) {
            $notes[] = ['text' => get_string('apply_astext', 'tool_configascode')];
        }
        foreach ($row['review'] as $code) {
            $notes[] = ['text' => presetshelper::review_message($code, $row['plugin'], $row['name'])];
        }
        return [
            'name' => export_page::display_key('s:' . $key),
            'label' => ($row['label'] === null) ? null : self::plain($row['label']),
            'current' => self::display_value($row['current'], $row['hidden']),
            'initial' => self::display_value($row['initial']),
            'fullinitial' => self::full_value($row['initial']),
            'action' => self::action_label($row['action']),
            'badge' => match (self::group($row['action'])) {
                0 => ($row['action'] === initial_apply::ACTION_CHANGE) ? 'bg-warning text-dark' : 'bg-success text-white',
                1 => 'bg-info text-white',
                2 => 'bg-secondary text-dark',
            },
            'notes' => $notes,
        ];
    }

    /**
     * What a posted run did.
     *
     * @param ?array $result The result of {@see initial_apply::apply()}, null when none ran.
     * @return ?array 'summary', 'pending' (?string), 'rejected' (list of 'text') and 'hasrejected'.
     */
    private static function result_context(?array $result): ?array {
        if ($result === null) {
            return null;
        }
        $rejected = [];
        foreach ($result['rejected'] as $key => $row) {
            $rejected[] = ['text' => get_string('apply_rejectedline', 'tool_configascode', [
                'name' => export_page::display_key('s:' . $key),
                'error' => self::plain($row['error']),
            ])];
        }
        return [
            'summary' => get_string('apply_done', 'tool_configascode', count($result['written'])),
            'pending' => $result['pending'] ? get_string('apply_pending', 'tool_configascode', $result['pending']) : null,
            'hasrejected' => $rejected !== [],
            'rejected' => $rejected,
        ];
    }
}
