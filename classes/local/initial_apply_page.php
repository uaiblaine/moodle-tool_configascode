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
 * What applyinitial.php and cli/applyinitial.php show of a run of {@see initial_apply}, and the page's posted steps: the
 * settings' run, and the Dashboard section's run and confirmation ({@see initial_dashboard}).
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class initial_apply_page {
    /** A value longer than this many characters is cut. */
    private const VALUE_LENGTH = 80;

    /** The 'action' of the Dashboard section's posts; the settings' post carries 'apply' and no action. */
    public const ACTION_DASHBOARD = 'dashboard';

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
                'dashboarddesc' => ($mode === initial_apply::MODE_RESET)
                    ? get_string('apply_mode_reset_dashboard', 'tool_configascode')
                    : get_string('apply_mode_missing_dashboard', 'tool_configascode'),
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

    /**
     * The Dashboard section's one posted step: the run, or the confirmation a reset of every user's Dashboard asks first.
     *
     * Only a POST with 'action' = {@see self::ACTION_DASHBOARD} reaches the engine, so the settings' post never writes a
     * page. Without 'resetusers' the post applies the plan whose hash it carries. With it, a post without 'confirm'
     * writes nothing: it checks that the preview's plan still holds and answers with the confirmation step, which carries
     * the hash of the plan that resets users' Dashboards; only that confirmation, posted with 'confirm', applies, and the
     * engine refuses it when the pages or the number of users' own Dashboards changed since.
     *
     * @param initial_dashboard $dashboard The engine.
     * @param string $mode The mode the page previews, one of the engine's.
     * @return array An array with 'mode', 'plan' (the preview, {@see initial_dashboard::plan()} without resetting
     *     users' Dashboards), 'result' (?array of {@see initial_dashboard::apply()}), 'error' (?string, why a posted step
     *     was refused) and 'confirm' (?array: 'mode', 'hash' and 'usercopies' of the plan to confirm, and 'writes').
     * @throws \required_capability_exception Without moodle/site:config.
     */
    public static function handle_dashboard(initial_dashboard $dashboard, string $mode): array {
        $result = null;
        $error = null;
        $confirm = null;
        $posted = data_submitted();
        if ($posted && ($posted->action ?? null) === self::ACTION_DASHBOARD) {
            try {
                require_sesskey();
                $postedmode = required_param('mode', PARAM_ALPHA);
                $resetusers = (bool)optional_param('resetusers', 0, PARAM_BOOL);
                $hash = required_param('hash', PARAM_ALPHANUM);
                if ($resetusers && !optional_param('confirm', 0, PARAM_BOOL)) {
                    $confirm = self::confirmation($dashboard, $postedmode, $hash);
                } else {
                    $result = $dashboard->apply($postedmode, $resetusers, $hash);
                }
            } catch (\required_capability_exception $e) {
                throw $e;
            } catch (moodle_exception $e) {
                $error = $e->getMessage();
            }
        }
        return ['mode' => $mode, 'plan' => $dashboard->plan($mode), 'result' => $result, 'error' => $error,
            'confirm' => $confirm];
    }

    /**
     * The confirmation of a reset of every user's Dashboard: the reset's plan, once the preview's still holds.
     *
     * @param initial_dashboard $dashboard The engine.
     * @param string $mode The posted mode.
     * @param string $hash The hash of the preview the post was made from.
     * @return array 'mode', 'hash' (of the plan that resets users' Dashboards), 'usercopies' and 'writes'.
     * @throws moodle_exception applyrefused_mode, applyrefused_resetusers, applyrefused or applyrefused_changed.
     */
    private static function confirmation(initial_dashboard $dashboard, string $mode, string $hash): array {
        $reset = $dashboard->plan($mode, true);
        if ($reset['refusal'] !== null) {
            throw new moodle_exception('applyrefused', 'tool_configascode', '', $reset['refusal']);
        }
        if (!hash_equals($dashboard->plan($mode)['hash'], $hash)) {
            throw new moodle_exception('applyrefused_changed', 'tool_configascode');
        }
        return ['mode' => $mode, 'hash' => $reset['hash'], 'usercopies' => $reset['usercopies'],
            'writes' => dashboard_text::writes($reset)];
    }

    /**
     * The context of the confirmation step, tool_configascode/applyinitial_confirm.
     *
     * @param array $confirm The 'confirm' of {@see self::handle_dashboard()}.
     * @param \moodle_url $url The page.
     * @return array
     */
    public static function confirm_context(array $confirm, \moodle_url $url): array {
        $count = $confirm['usercopies'];
        return [
            'url' => $url->out_omit_querystring(),
            'mode' => $confirm['mode'],
            'title' => get_string('dashboard_confirm_title', 'tool_configascode', $count),
            'body' => get_string('dashboard_confirm_body', 'tool_configascode', $count),
            'continue' => get_string('dashboard_confirm_continue', 'tool_configascode', $count),
            'hidden' => [
                ['name' => 'sesskey', 'value' => sesskey()],
                ['name' => 'action', 'value' => self::ACTION_DASHBOARD],
                ['name' => 'mode', 'value' => $confirm['mode']],
                ['name' => 'resetusers', 'value' => '1'],
                ['name' => 'hash', 'value' => $confirm['hash']],
                ['name' => 'confirm', 'value' => '1'],
            ],
        ];
    }

    /**
     * The context of the Dashboard section, tool_configascode/applyinitial_dashboard.
     *
     * Block titles are plain text as their administrators wrote them: the template prints them with double braces.
     *
     * @param array $state The result of {@see self::handle_dashboard()}.
     * @param \moodle_url $url The page.
     * @return array
     */
    public static function dashboard_context(array $state, \moodle_url $url): array {
        $plan = $state['plan'];
        $reset = $state['mode'] === initial_dashboard::MODE_RESET;
        // Every key is set, and none is null: Mustache looks a null key up in the settings part's context around it.
        $context = [
            'url' => $url->out_omit_querystring(),
            'error' => $state['error'] ?? false,
            'result' => self::dashboard_result_context($state['result']) ?? false,
            'refusal' => $plan['refusal'] ?? false,
            'nofile' => false,
            'intro' => false,
            'missing' => false,
            'rows' => [],
            'reset' => false,
            'cards' => [],
            'haslegend' => false,
            'markers' => [],
            'reviews' => [],
            'canresetusers' => false,
            'usercopiestext' => '',
            'canapply' => false,
            'applylabel' => '',
            'nothing' => false,
            'hidden' => [],
        ];
        if ($plan['refusal'] !== null) {
            return $context;
        }
        if (!$plan['file']['exists']) {
            $context['nofile'] = get_string('dashboard_nofile', 'tool_configascode', $plan['file']['file']);
            return $context;
        }

        $writes = dashboard_text::writes($plan);
        $context['intro'] = get_string('dashboard_intro', 'tool_configascode', $plan['file']['file']);
        if ($reset) {
            $context['reset'] = true;
            $context['cards'] = array_values(array_map([self::class, 'card_context'], $plan['pages']));
            $context['haslegend'] = array_filter(
                $plan['pages'],
                fn(array $page): bool => $page['action'] === initial_dashboard::ACTION_REPLACE
            ) !== [];
        } else {
            $context['missing'] = true;
            $context['rows'] = array_values(array_map([self::class, 'page_row_context'], $plan['pages']));
        }
        foreach ($plan['pages'] as $page) {
            if (!in_array($page['action'], [initial_dashboard::ACTION_CREATE, initial_dashboard::ACTION_REPLACE], true)) {
                continue;
            }
            foreach ($page['regions'] as $blocks) {
                foreach ($blocks as $block) {
                    if ($block['markers']) {
                        $context['markers'][] = ['text' => get_string('dashboard_markersafter', 'tool_configascode', [
                            'title' => $block['title'],
                            'markers' => implode(' ', $block['markers']),
                        ])];
                    }
                    if ($block['markup']) {
                        $context['reviews'][] = ['text' => dashboard_text::review_line(
                            $block['title'],
                            (string)$block['config']['text']
                        )];
                    }
                }
            }
        }

        $default = $plan['pages'][dashboard_file::PAGE_DEFAULT] ?? null;
        $context['canresetusers'] = $reset && $default !== null && $default['action'] !== initial_dashboard::ACTION_NOPAGE;
        $context['usercopiestext'] = get_string('dashboard_resetusers_desc', 'tool_configascode', $plan['usercopies']);
        $context['canapply'] = $writes > 0;
        $context['applylabel'] = $reset ? get_string('dashboard_run_reset', 'tool_configascode', $writes)
            : get_string('dashboard_run_missing', 'tool_configascode', $writes);
        $context['nothing'] = $writes === 0;
        $context['hidden'] = [
            ['name' => 'sesskey', 'value' => sesskey()],
            ['name' => 'action', 'value' => self::ACTION_DASHBOARD],
            ['name' => 'mode', 'value' => $state['mode']],
            ['name' => 'hash', 'value' => $plan['hash']],
        ];
        return $context;
    }

    /**
     * A page of the plan as a row of the missing mode's table.
     *
     * @param array $page A page of {@see initial_dashboard::plan()}.
     * @return array
     */
    private static function page_row_context(array $page): array {
        $written = array_sum(array_map('count', $page['regions']));
        $notes = [];
        if ($page['action'] === initial_dashboard::ACTION_KEEP) {
            $notes[] = ['text' => get_string('dashboard_note_keep', 'tool_configascode')];
        } else if ($page['action'] === initial_dashboard::ACTION_NOPAGE) {
            $notes[] = ['text' => get_string('dashboard_note_nopage', 'tool_configascode')];
        }
        foreach ($page['skipped'] as $skip) {
            $notes[] = ['text' => self::skipped_text($skip)];
        }
        return [
            'name' => dashboard_text::page_name($page['page']),
            'page' => $page['page'],
            'now' => $page['coreown']
                ? get_string('dashboard_now_core', 'tool_configascode', count($page['live']))
                : get_string('dashboard_now_edited', 'tool_configascode', count($page['live'])),
            'infile' => get_string('dashboard_infile', 'tool_configascode', $written),
            'badge' => self::page_badge($page['action']),
            'notes' => $notes,
        ];
    }

    /**
     * A page of the plan as a card of the reset mode: the page now and after, region by region.
     *
     * @param array $page A page of {@see initial_dashboard::plan()}.
     * @return array
     */
    private static function card_context(array $page): array {
        $writes = in_array($page['action'], [initial_dashboard::ACTION_CREATE, initial_dashboard::ACTION_REPLACE], true);
        $card = [
            'name' => dashboard_text::page_name($page['page']),
            'page' => $page['page'],
            'badge' => self::page_badge($page['action']),
            'writes' => $writes,
            'note' => match ($page['action']) {
                initial_dashboard::ACTION_SAME => get_string('dashboard_note_same', 'tool_configascode'),
                initial_dashboard::ACTION_NOPAGE => get_string('dashboard_note_nopage', 'tool_configascode'),
                default => false,
            },
            'now' => [],
            'after' => [],
            'empty' => false,
        ];
        if (!$writes) {
            return $card;
        }

        // The page now: each block the run takes away marked, paired by name and order as the engine pairs them.
        $now = [];
        foreach ($page['live'] as $block) {
            $now[$block['region']][] = $block;
        }
        $written = array_map(fn(array $blocks): array => array_column($blocks, 'block'), $page['regions']);
        [, $gone] = initial_dashboard::compare(
            array_map(fn(array $blocks): array => array_column($blocks, 'block'), $now),
            $written
        );
        $chips = [];
        foreach ($now as $region => $blocks) {
            foreach ($blocks as $block) {
                $chips[$region][] = ['title' => $block['title'], 'classes' => ''];
            }
        }
        foreach ($gone as [$region, $index]) {
            $chips[$region][$index]['classes'] = 'tool_configascode-chip-removed';
        }
        $card['now'] = self::chip_regions($chips, $page['page']);

        $after = [];
        foreach ($page['regions'] as $region => $blocks) {
            foreach ($blocks as $block) {
                $title = $block['visible'] ? $block['title']
                    : get_string('dashboard_blockhidden', 'tool_configascode', $block['title']);
                $after[$region][] = ['title' => $title, 'classes' => match ($block['compare']) {
                    initial_dashboard::COMPARE_ADDED => 'tool_configascode-chip-added',
                    initial_dashboard::COMPARE_MOVED => 'tool_configascode-chip-moved',
                    default => '',
                }];
            }
        }
        foreach ($page['skipped'] as $skip) {
            $after[$skip['region']][] = ['title' => get_string('dashboard_chipskipped', 'tool_configascode', [
                'title' => $skip['title'],
                'reason' => dashboard_text::skip_label($skip['reason']),
            ]), 'classes' => 'tool_configascode-chip-skipped'];
        }
        $card['after'] = self::chip_regions($after, $page['page']);
        $card['empty'] = $after === [];
        return $card;
    }

    /**
     * Chips by region as the template lists them, the content region first.
     *
     * @param array $chips By region, the chips.
     * @param string $page The page they are on.
     * @return array List of 'label', 'side' and 'chips'.
     */
    private static function chip_regions(array $chips, string $page): array {
        uksort($chips, fn(string $a, string $b): int => [$a !== 'content', $a] <=> [$b !== 'content', $b]);
        $regions = [];
        foreach ($chips as $region => $list) {
            $regions[] = ['label' => dashboard_text::region_label((string)$region, $page), 'side' => $region !== 'content',
                'chips' => array_values($list)];
        }
        return $regions;
    }

    /**
     * The badge of a page's action.
     *
     * @param string $action An ACTION_ constant of {@see initial_dashboard}.
     * @return array 'text' and 'classes'.
     */
    private static function page_badge(string $action): array {
        return match ($action) {
            initial_dashboard::ACTION_CREATE => ['text' => get_string('dashboard_badge_create', 'tool_configascode'),
                'classes' => 'bg-success text-white'],
            initial_dashboard::ACTION_REPLACE => ['text' => get_string('dashboard_badge_replace', 'tool_configascode'),
                'classes' => 'bg-warning text-dark'],
            initial_dashboard::ACTION_KEEP => ['text' => get_string('dashboard_badge_keep', 'tool_configascode'),
                'classes' => 'bg-secondary text-dark'],
            initial_dashboard::ACTION_SAME => ['text' => get_string('dashboard_action_same', 'tool_configascode'),
                'classes' => 'bg-secondary text-dark'],
            default => ['text' => get_string('dashboard_badge_nopage', 'tool_configascode'), 'classes' => 'bg-info text-white'],
        };
    }

    /**
     * A block of the file the run does not write, in words.
     *
     * @param array $skip A 'skipped' entry of a page plan.
     * @return string
     */
    private static function skipped_text(array $skip): string {
        return get_string('dashboard_skipped', 'tool_configascode', [
            'title' => $skip['title'],
            'block' => $skip['block'],
            'reason' => dashboard_text::skip_label($skip['reason']),
        ]);
    }

    /**
     * What a posted Dashboard run did.
     *
     * @param ?array $result The result of {@see initial_dashboard::apply()}, null when none ran.
     * @return ?array 'summary' and 'lines' (list of 'text': blocks skipped and Text blocks holding upload markers).
     */
    private static function dashboard_result_context(?array $result): ?array {
        if ($result === null) {
            return null;
        }
        $lines = [];
        foreach ($result['skipped'] as $skips) {
            foreach ($skips as $skip) {
                $lines[] = ['text' => self::skipped_text($skip)];
            }
        }
        foreach ($result['markers'] as $block) {
            $lines[] = ['text' => get_string('dashboard_markersdone', 'tool_configascode', [
                'title' => $block['title'],
                'markers' => implode(' ', $block['markers']),
            ])];
        }
        return [
            'summary' => get_string('dashboard_done', 'tool_configascode', [
                'pages' => count($result['written']),
                'users' => $result['usersreset'],
            ]),
            'haslines' => $lines !== [],
            'lines' => $lines,
        ];
    }
}
