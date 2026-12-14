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

/**
 * The words of the initial Dashboard's plans and results, as plain text: the labels every door shows, and the lines the
 * command prints.
 *
 * Everything returned is plain text, a block's title as its administrator wrote it included: a page escapes it where it
 * prints it. Every value a file or a block brings (titles, names, regions, markers, excerpts) goes through
 * {@see self::clean()} here, the one place, since the command and the task log print these lines to a terminal.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dashboard_text {
    /** The characters of a text's excerpt in a review note. */
    private const EXCERPT_LENGTH = 120;

    /**
     * A value a file or a block brings, without control or text direction characters, which a terminal would run.
     *
     * @param string $text The value.
     * @return string
     */
    public static function clean(string $text): string {
        return initial_apply_page::plain($text);
    }

    /**
     * A page's name.
     *
     * @param string $page A page of {@see dashboard_file::PAGES}.
     * @return string
     */
    public static function page_name(string $page): string {
        return ($page === dashboard_file::PAGE_DEFAULT)
            ? get_string('dashboard_page_default', 'tool_configascode')
            : get_string('dashboard_page_courses', 'tool_configascode');
    }

    /**
     * A region's name on a page: the site theme's name for it, with the region as stored beside it, or the content region's.
     *
     * Names come from theme_config::get_all_block_regions(), the names the block editing shows. A region the page's layout
     * lacks (core's own Dashboard blocks are stored in 'side-post', which Boost's layouts do not have) is named after the
     * layout's default region, where block_manager::load_blocks() shows such blocks.
     *
     * @param string $region The region as stored.
     * @param string $page A page of {@see dashboard_file::PAGES}.
     * @return string
     */
    public static function region_label(string $region, string $page): string {
        global $CFG;
        if ($region === 'content') {
            return get_string('dashboard_region_content', 'tool_configascode');
        }
        $theme = \theme_config::load($CFG->theme);
        $names = $theme->get_all_block_regions();
        $layout = $theme->layouts[($page === dashboard_file::PAGE_DEFAULT) ? 'mydashboard' : 'mycourses'] ?? [];
        if (in_array($region, $layout['regions'] ?? [], true)) {
            if (!isset($names[$region]) || $names[$region] === $region) {
                return $region;
            }
            return get_string('dashboard_region', 'tool_configascode', ['name' => $names[$region], 'region' => $region]);
        }
        $shown = (string)($layout['defaultregion'] ?? '');
        if ($shown === '' || !isset($names[$shown])) {
            return $region;
        }
        return get_string('dashboard_region_shownin', 'tool_configascode', ['name' => $names[$shown], 'region' => $region]);
    }

    /**
     * A page's line of counts on the export's Blocks step.
     *
     * @param int $total The page's blocks.
     * @param int $in Those in the export.
     * @param int $cannot Those that cannot be exported.
     * @return string
     */
    public static function page_summary(int $total, int $in, int $cannot): string {
        $a = ['total' => $total, 'in' => $in, 'cannot' => $cannot];
        return ($total === 1)
            ? get_string('export_dashboard_pagesummary_one', 'tool_configascode', $a)
            : get_string('export_dashboard_pagesummary', 'tool_configascode', $a);
    }

    /**
     * What happens to a page.
     *
     * @param string $action An ACTION_ constant of {@see initial_dashboard}.
     * @return string
     */
    public static function action_label(string $action): string {
        return match ($action) {
            initial_dashboard::ACTION_SAME => get_string('dashboard_action_same', 'tool_configascode'),
            initial_dashboard::ACTION_CREATE => get_string('dashboard_action_create', 'tool_configascode'),
            initial_dashboard::ACTION_KEEP => get_string('dashboard_action_keep', 'tool_configascode'),
            initial_dashboard::ACTION_REPLACE => get_string('dashboard_action_replace', 'tool_configascode'),
            default => get_string('dashboard_action_nopage', 'tool_configascode'),
        };
    }

    /**
     * Why a block of the file is not written.
     *
     * @param string $reason A SKIP_ constant of {@see initial_dashboard}.
     * @return string
     */
    public static function skip_label(string $reason): string {
        return match ($reason) {
            initial_dashboard::SKIP_DISABLED => get_string('dashboard_skip_disabled', 'tool_configascode'),
            initial_dashboard::SKIP_NOTALLOWED => get_string('dashboard_skip_notallowed', 'tool_configascode'),
            initial_dashboard::SKIP_CONFIGSAVE => get_string('dashboard_skip_configsave', 'tool_configascode'),
            initial_dashboard::SKIP_MULTIPLE => get_string('dashboard_skip_multiple', 'tool_configascode'),
            initial_dashboard::SKIP_SECRET => get_string('dashboard_skip_secret', 'tool_configascode'),
            initial_dashboard::SKIP_CONFIG => get_string('dashboard_skip_config', 'tool_configascode'),
            initial_dashboard::SKIP_RECORDS => get_string('dashboard_skip_records', 'tool_configascode'),
            default => get_string('dashboard_skip_notinstalled', 'tool_configascode'),
        };
    }

    /**
     * Why a block cannot be exported.
     *
     * @param string $reason A REASON_ constant of {@see initial_dashboard}.
     * @return string
     */
    public static function export_reason_label(string $reason): string {
        return match ($reason) {
            initial_dashboard::REASON_RECORDS => get_string('dashboardexport_reason_records', 'tool_configascode'),
            initial_dashboard::REASON_UNDECODABLE => get_string('dashboardexport_reason_undecodable', 'tool_configascode'),
            initial_dashboard::REASON_CONFIGSAVE => get_string('dashboardexport_reason_configsave', 'tool_configascode'),
            initial_dashboard::REASON_FILES => get_string('dashboardexport_reason_files', 'tool_configascode'),
            initial_dashboard::REASON_NOTINSTALLED => get_string('dashboardexport_reason_notinstalled', 'tool_configascode'),
            initial_dashboard::REASON_SECRET => get_string('dashboardexport_reason_secret', 'tool_configascode'),
            default => get_string('dashboardexport_reason_config', 'tool_configascode'),
        };
    }

    /**
     * The lines a plan prints: per page its action, the regions with their blocks (moved, added and hidden noted), what
     * goes, what is skipped, which Text blocks hold upload markers and which hold markup to review; then the users' own
     * Dashboards.
     *
     * @param array $plan A plan of {@see initial_dashboard::plan()} without a refusal.
     * @return string[]
     */
    public static function plan_lines(array $plan): array {
        $lines = [get_string('apply_environment', 'tool_configascode', $plan['environment'])];
        if (!$plan['file']['exists']) {
            $lines[] = get_string('dashboard_nofile', 'tool_configascode', $plan['file']['file']);
            return $lines;
        }
        foreach ($plan['pages'] as $page => $pageplan) {
            $lines[] = get_string('dashboard_pageline', 'tool_configascode', [
                'name' => self::page_name($page),
                'page' => $page,
                'action' => self::action_label($pageplan['action']),
            ]);
            if (in_array($pageplan['action'], [initial_dashboard::ACTION_SAME, initial_dashboard::ACTION_NOPAGE], true)) {
                continue;
            }
            foreach ($pageplan['regions'] as $region => $blocks) {
                $lines[] = '  ' . self::clean((string)$region) . ': '
                    . implode(', ', array_map([self::class, 'block_label'], $blocks));
            }
            if ($pageplan['regions'] === []) {
                $lines[] = '  ' . get_string('dashboard_emptypage', 'tool_configascode');
            }
            if ($pageplan['removed']) {
                $lines[] = '  ' . get_string(
                    'dashboard_removed',
                    'tool_configascode',
                    implode(', ', array_map([self::class, 'clean'], array_column($pageplan['removed'], 'title')))
                );
            }
            foreach ($pageplan['skipped'] as $skip) {
                $lines[] = '  ' . self::skipped_line($skip);
            }
            foreach ($pageplan['regions'] as $blocks) {
                foreach ($blocks as $block) {
                    if ($block['markers']) {
                        $lines[] = '  ' . self::markers_line($block['title'], $block['markers']);
                    }
                }
            }
            foreach ($pageplan['regions'] as $blocks) {
                foreach ($blocks as $block) {
                    if ($block['markup']) {
                        $lines[] = '  ' . self::review_line($block['title'], (string)$block['config']['text']);
                    }
                }
            }
        }
        $lines[] = $plan['resetusers']
            ? get_string('dashboard_usercopies_reset', 'tool_configascode', $plan['usercopies'])
            : get_string('dashboard_usercopies_kept', 'tool_configascode', $plan['usercopies']);
        return $lines;
    }

    /**
     * A block of a region: its title, and whether it is new, moved or hidden.
     *
     * @param array $block A block of a page plan's 'regions'.
     * @return string
     */
    public static function block_label(array $block): string {
        $label = self::clean($block['title']);
        if ($block['compare'] === initial_dashboard::COMPARE_ADDED) {
            $label = get_string('dashboard_blockadded', 'tool_configascode', $label);
        } else if ($block['compare'] === initial_dashboard::COMPARE_MOVED) {
            $label = get_string('dashboard_blockmoved', 'tool_configascode', $label);
        }
        return $block['visible'] ? $label : get_string('dashboard_blockhidden', 'tool_configascode', $label);
    }

    /**
     * The line of a Text block whose text holds upload markers.
     *
     * @param string $title The block's title.
     * @param string[] $markers The markers.
     * @return string
     */
    public static function markers_line(string $title, array $markers): string {
        return get_string('dashboard_markers', 'tool_configascode', [
            'title' => self::clean($title),
            'count' => count($markers),
            'markers' => implode(' ', array_map([self::class, 'clean'], $markers)),
        ]);
    }

    /**
     * The line of a Text block whose text holds markup the Dashboard shows as written: its title and a short excerpt of
     * the text, plain, for the administrator to review before the run.
     *
     * @param string $title The block's title.
     * @param string $text The block's text.
     * @return string
     */
    public static function review_line(string $title, string $text): string {
        // Cleaned first: a byte that is no UTF-8 makes the /u pattern fail, which would empty the excerpt.
        $excerpt = (string)preg_replace('/\s+/u', ' ', self::clean($text));
        if (\core_text::strlen($excerpt) > self::EXCERPT_LENGTH) {
            $excerpt = rtrim(\core_text::substr($excerpt, 0, self::EXCERPT_LENGTH)) . '…';
        }
        return get_string('dashboard_review', 'tool_configascode', ['title' => self::clean($title), 'excerpt' => $excerpt]);
    }

    /**
     * The line of a block of the file that is not written.
     *
     * @param array $skip A block of a page plan's 'skipped'.
     * @return string
     */
    private static function skipped_line(array $skip): string {
        return get_string('dashboard_skipped', 'tool_configascode', [
            'title' => self::clean($skip['title']),
            'block' => self::clean($skip['block']),
            'reason' => self::skip_label($skip['reason']),
        ]);
    }

    /**
     * How many pages a plan writes.
     *
     * @param array $plan A plan.
     * @return int
     */
    public static function writes(array $plan): int {
        return count(array_filter(
            $plan['pages'],
            fn(array $page): bool => in_array(
                $page['action'],
                [initial_dashboard::ACTION_CREATE, initial_dashboard::ACTION_REPLACE],
                true
            )
        ));
    }

    /**
     * The lines a run's result prints.
     *
     * @param array $result A result of {@see initial_dashboard::apply()}.
     * @return string[]
     */
    public static function result_lines(array $result): array {
        $lines = [get_string('dashboard_done', 'tool_configascode', [
            'pages' => count($result['written']),
            'users' => $result['usersreset'],
        ])];
        foreach ($result['skipped'] as $skips) {
            foreach ($skips as $skip) {
                $lines[] = self::skipped_line($skip);
            }
        }
        foreach ($result['markers'] as $block) {
            $lines[] = self::markers_line($block['title'], $block['markers']);
        }
        return $lines;
    }
}
