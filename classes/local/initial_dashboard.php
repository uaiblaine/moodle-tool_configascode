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

/**
 * The initial Dashboard and My courses page: applies policy/<environment>.dashboard.php and exports the live pages.
 *
 * The default Dashboard and My courses page are not settings: they are the block instances core keeps in the system
 * context for the my_pages rows without a user ({@see dashboard_file::PAGES}), seeded by
 * blocks_add_default_system_blocks(). This class is the one engine of every door: the command line (applyinitial.php
 * --dashboard), the install task ({@see \tool_configascode\task\apply_initial_dashboard_task}) and the pages; they call
 * {@see self::plan()}, {@see self::apply()}, {@see self::export()} and {@see self::render()} and decide nothing.
 *
 * Applying follows {@see initial_apply}: moodle/site:config, the environments the synchronisation refuses (asked before
 * the lock and again under it), the synchronisation's lock, and the hash of what the preview showed, so a posted run
 * refuses a plan that changed on another node or by another administrator. Every refusal happens before the first
 * write; the pages are written in one transaction, and every user's own Dashboard is reset, when asked, only after it
 * commits. A file that cannot be read whole writes no page.
 *
 * Writes go the administration's way: blocks_delete_instance() for the page's blocks (never the ones the theme
 * requires, which core creates on its own), block_manager::add_block() for the file's, each block's own
 * instance_config_save() for its settings (the Text block's stores them as the base class does, see
 * {@see self::store_config()}), blocks_set_visibility() for a hidden one. No event of the plugin's own: core's block
 * functions raise none, and my_reset_page_for_all_users() raises its dashboards_reset.
 *
 * Cluster: the file is code deployed with the plugin; everything decided here is read from the shared database under
 * the shared lock. Core caches no block instance outside a request, so nothing is purged.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class initial_dashboard {
    /** Write a page only while it still holds core's own blocks. */
    public const MODE_MISSING = initial_apply::MODE_MISSING;

    /** Write every page of the file that differs from it. */
    public const MODE_RESET = initial_apply::MODE_RESET;

    /** The page already holds the file's blocks, in their places, visibility and settings. */
    public const ACTION_SAME = 'same';

    /** The page holds core's own blocks and gets the file's. */
    public const ACTION_CREATE = 'create';

    /** The page was edited since core seeded it, and the mode writes only core's own pages. */
    public const ACTION_KEEP = 'keep';

    /** The page's blocks are replaced by the file's. */
    public const ACTION_REPLACE = 'replace';

    /** The site has no my_pages row for the page, so there is nothing to write to. */
    public const ACTION_NOPAGE = 'nopage';

    /** The block is not installed on this site, as core's install skips it. */
    public const SKIP_NOTINSTALLED = 'notinstalled';

    /** The block is disabled on this site. */
    public const SKIP_DISABLED = 'disabled';

    /** The block cannot be added to the Dashboard or My courses (its applicable_formats()). */
    public const SKIP_NOTALLOWED = 'notallowed';

    /** The block's class saves its settings its own way, which a file cannot feed. */
    public const SKIP_CONFIGSAVE = 'configsave';

    /** A second block of a kind that allows one per page. */
    public const SKIP_MULTIPLE = 'multiple';

    /** The block's settings hold a secret, which belongs in config.php: the rule the export applies. */
    public const SKIP_SECRET = 'secret';

    /** The block's settings are not the ones its own edit form stores ({@see dashboard_file::block_config_refused()}). */
    public const SKIP_CONFIG = 'config';

    /** The block or its settings name records of a site (a feed, a glossary, a course): the rule the export applies. */
    public const SKIP_RECORDS = 'records';

    /** A block the export can carry whole. */
    public const CLASS_EXPORTABLE = 'exportable';

    /** A Text block whose uploaded files the export replaces by markers. */
    public const CLASS_MARKERS = 'exportable_with_markers';

    /** A block the export cannot carry; 'reason' says why. */
    public const CLASS_NOT_EXPORTABLE = 'not_exportable';

    /** A block the theme requires: core creates it on every site, so the export skips it and never shows it. */
    public const CLASS_THEME = 'required_by_theme';

    /** Its settings name records of this site (a feed, a tag collection, a context, a glossary). */
    public const REASON_RECORDS = 'records';

    /** Its stored settings cannot be read. */
    public const REASON_UNDECODABLE = 'undecodable';

    /** Its class saves its settings its own way. */
    public const REASON_CONFIGSAVE = 'configsave';

    /** Its settings hold values the file cannot carry (objects, deep arrays, long numbers). */
    public const REASON_CONFIG = 'config';

    /** Files of the block's own, which cannot travel. */
    public const REASON_FILES = 'files';

    /** The block's code is not on this site. */
    public const REASON_NOTINSTALLED = 'notinstalled';

    /** A block whose settings hold a secret: a setting named like one, or a value that is one. */
    public const REASON_SECRET = 'secret';

    /** A block not in the deployed file's page. */
    public const COMPARE_ADDED = 'added';

    /** A block in another place than in the deployed file. */
    public const COMPARE_MOVED = 'moved';

    /** A block where the deployed file has it. */
    public const COMPARE_SAME = 'same';

    /**
     * Blocks whose settings are records of this site as a whole: the news feed's feeds (rssid, records of
     * block_rss_client), the random glossary entry's glossary, course and cached entry.
     */
    public const RECORD_BLOCKS = ['rss_client', 'glossary_random'];

    /**
     * Settings that name records of this site without saying so by their name, per block. Checked among the core blocks
     * that can be added to 'my-index' (badges, calendar_month, calendar_upcoming, comments, course_list, globalsearch,
     * html, lp, mentees, myoverview, myprofile, navigation, news_items, online_users, private_files,
     * recentlyaccessedcourses, recentlyaccesseditems, rss_client, settings, starredcourses, tags, timeline, glossary_random):
     * only the tags block's tag collection and context.
     */
    public const RECORD_KEYS = ['tags' => ['tagcoll', 'ctx']];

    /** A setting's name that says it holds ids, at any depth. */
    private const RECORD_KEY = '/id$|ids$/i';

    /** Whole setting names (compared in lower case) that name a record or a list of records of this site, at any depth. */
    private const RECORD_NAMES = ['course', 'courses', 'category', 'categories', 'cohort', 'cohorts', 'user', 'users', 'group',
        'groups', 'context', 'contexts', 'cm', 'cmid', 'instance'];

    /** The page type of both pages. */
    private const PAGETYPE = 'my-index';

    /** Seconds to wait for the synchronisation's lock. */
    private const LOCK_TIMEOUT = 10;

    /** @var dashboard_file The reader and writer of the file. */
    private dashboard_file $file;

    /** @var string The class that decides the environment and owns the lock. */
    private string $sync;

    /** @var ?array Installed blocks of the current plan, name => enabled. */
    private ?array $installed = null;

    /**
     * The engine of the deployed Dashboard file.
     *
     * @param ?dashboard_file $file Reader of the file, or null for the plugin's policy/ directory; a seam for tests.
     * @param string $sync The policy synchronisation class that decides the environment; a seam for tests.
     */
    public function __construct(?dashboard_file $file = null, string $sync = policy_sync::class) {
        $this->file = $file ?? new dashboard_file();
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
     * What a run would do now, writing nothing.
     *
     * @param string $mode A MODE_ constant.
     * @param bool $resetusers Whether the run also resets every user's own Dashboard (reset mode only).
     * @return array An array with 'mode', 'resetusers' (bool), 'refusal' (?string, plain text: why nothing can be applied;
     *     then 'pages' is empty), 'environment' (?string), 'file' (array with 'file', the base name, and 'exists'), 'pages'
     *     (by page, only those the file holds, each as {@see self::page_plan()}), 'usercopies' (int: users with a Dashboard
     *     of their own, counted as my_reset_page_for_all_users() selects them) and 'hash', which apply() takes to refuse a
     *     plan that changed.
     * @throws \required_capability_exception Without moodle/site:config.
     * @throws moodle_exception applyrefused_mode, applyrefused_resetusers.
     */
    public function plan(string $mode, bool $resetusers = false): array {
        $this->require_allowed($mode, $resetusers);
        $refusal = $this->sync::environment_refusal_reason();
        return ($refusal === null) ? $this->compute($mode, $resetusers) : self::refused($mode, $resetusers, $refusal, null);
    }

    /**
     * Writes what the plan says, under the synchronisation's lock.
     *
     * Refused before the first write: without the right, for an unknown mode, for a reset of every user's Dashboard
     * outside reset mode or without a default Dashboard in the file, on an environment the synchronisation refuses
     * (asked again once the lock is held), while the lock is held elsewhere, when the file cannot be read whole, and,
     * given the hash of a preview, when the plan is no longer that one.
     *
     * @param string $mode A MODE_ constant.
     * @param bool $resetusers Whether to reset every user's own Dashboard after the default one is written.
     * @param ?string $expectedhash The 'hash' of the plan the user confirmed, or null to apply the current one.
     * @return array As {@see self::write()}.
     * @throws \required_capability_exception Without moodle/site:config.
     * @throws moodle_exception applyrefused_mode, applyrefused_resetusers, applyrefused, syncrefused_locked or
     *     applyrefused_changed.
     */
    public function apply(string $mode, bool $resetusers, ?string $expectedhash): array {
        $this->require_allowed($mode, $resetusers);
        $this->require_environment();
        $lock = $this->sync::get_sync_lock(self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new moodle_exception('syncrefused_locked', 'tool_configascode');
        }
        try {
            $this->require_environment();
            $plan = $this->compute($mode, $resetusers);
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
     * The install task's run: missing mode, no reset of users' Dashboards.
     *
     * No capability: cron runs it, for the site's own install. The caller decided the environment and holds the
     * synchronisation's lock ({@see \tool_configascode\task\apply_initial_dashboard_task::execute()}).
     *
     * @return array An array with 'refusal' (?string, plain text: why nothing was written) and 'result' (?array, as
     *     {@see self::write()}), and 'plan', the plan that was followed.
     */
    public function apply_at_install(): array {
        $plan = $this->compute(self::MODE_MISSING, false);
        if ($plan['refusal'] !== null) {
            return ['refusal' => $plan['refusal'], 'result' => null, 'plan' => $plan];
        }
        return ['refusal' => null, 'result' => $this->write($plan), 'plan' => $plan];
    }

    /**
     * The right, the mode and the reset of users' Dashboards, asked by every public entry point that writes.
     *
     * @param string $mode The mode asked for.
     * @param bool $resetusers Whether every user's Dashboard is to be reset.
     * @return void
     * @throws \required_capability_exception Without moodle/site:config.
     * @throws moodle_exception For an unknown mode, or a reset of users' Dashboards outside reset mode.
     */
    private function require_allowed(string $mode, bool $resetusers): void {
        require_capability('moodle/site:config', \context_system::instance());
        if (!in_array($mode, self::modes(), true)) {
            throw new moodle_exception('applyrefused_mode', 'tool_configascode');
        }
        if ($resetusers && $mode !== self::MODE_RESET) {
            throw new moodle_exception('applyrefused_resetusers', 'tool_configascode');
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
     * @param bool $resetusers Whether users' Dashboards were to be reset.
     * @param string $refusal The reason, plain text.
     * @param ?array $file The file, as the plan names it, when it was read.
     * @return array As {@see self::plan()}.
     */
    private static function refused(string $mode, bool $resetusers, string $refusal, ?array $file): array {
        return ['mode' => $mode, 'resetusers' => $resetusers, 'refusal' => $refusal, 'environment' => null,
            'file' => $file ?? ['file' => null, 'exists' => false], 'pages' => [], 'usercopies' => 0, 'hash' => ''];
    }

    /**
     * The plan of a mode on an accepted environment.
     *
     * @param string $mode A MODE_ constant.
     * @param bool $resetusers Whether users' Dashboards are to be reset.
     * @return array As {@see self::plan()}.
     */
    private function compute(string $mode, bool $resetusers): array {
        $this->installed = null;
        $read = $this->file->read((string)declared_policy::get_environment());
        $file = ['file' => $read['file'], 'exists' => $read['exists']];
        if ($read['error'] !== null) {
            $a = ['file' => $read['file'], 'line' => $read['error']['line'], 'reason' => self::unread_reason($read['error'])];
            return self::refused($mode, $resetusers, get_string('dashboardrefused_unread', 'tool_configascode', $a), $file);
        }

        $pages = [];
        foreach ($read['pages'] as $page => $regions) {
            $pages[$page] = $this->page_plan($mode, $page, $regions);
        }
        $default = $pages[dashboard_file::PAGE_DEFAULT] ?? null;
        if ($resetusers && ($default === null || $default['action'] === self::ACTION_NOPAGE)) {
            $refusal = get_string('dashboardrefused_resetusersnopage', 'tool_configascode', $read['file']);
            return self::refused($mode, $resetusers, $refusal, $file);
        }

        $usercopies = self::user_copies();
        $shown = array_map(fn(array $plan): array => [
            $plan['pageid'],
            $plan['action'],
            array_map(fn(array $row): array => [$row['block'], $row['region'], $row['reason']], $plan['skipped']),
            array_map(fn(array $row): array => array_diff_key($row, ['title' => true]), $plan['live']),
        ], $pages);
        return [
            'mode' => $mode,
            'resetusers' => $resetusers,
            'refusal' => null,
            'environment' => $read['environment'],
            'file' => $file,
            'pages' => $pages,
            'usercopies' => $usercopies,
            'hash' => hash('sha256', serialize([$mode, $resetusers, $read['environment'], $read['pages'], $shown, $usercopies])),
        ];
    }

    /**
     * What a run does to one page of the file.
     *
     * @param string $mode A MODE_ constant.
     * @param string $page A page of {@see dashboard_file::PAGES}.
     * @param array $regions The file's regions of the page, as {@see dashboard_file::read()} gives them.
     * @return array An array with 'page', 'pageid' (?int), 'action' (an ACTION_ constant), 'coreown' (bool: the page holds
     *     core's own blocks by name, region and order), 'live' (the blocks the page holds now, as {@see self::live_blocks()}
     *     with 'title'), 'regions' (by region, the blocks the run writes, each with 'block', 'title', 'visible', 'config',
     *     'compare' (a COMPARE_ constant against the page now), 'markers' (string[], plain text: upload markers in a Text
     *     block's text) and 'markup' (bool: a Text block whose text holds markup, to review)), 'removed' (blocks of the
     *     page now that the file does not hold: 'block', 'title', 'region') and 'skipped' (blocks of the file not
     *     written: 'block', 'title', 'region', 'reason', a SKIP_ constant).
     */
    private function page_plan(string $mode, string $page, array $regions): array {
        $pageid = self::page_id($page);
        $live = ($pageid === null) ? [] : self::live_blocks($pageid, false);
        $written = [];
        $skipped = [];
        $present = [];
        foreach ($regions as $region => $entries) {
            foreach ($entries as $entry) {
                $title = self::title($entry['block'], $entry['config']);
                $reason = $this->skip_reason($entry, $present);
                if ($reason !== null) {
                    $skipped[] = ['block' => $entry['block'], 'title' => $title, 'region' => $region, 'reason' => $reason];
                    continue;
                }
                $present[$entry['block']] = true;
                $text = $entry['config']['text'] ?? null;
                $written[$region][] = $entry + [
                    'title' => $title,
                    'compare' => null,
                    'markers' => ($entry['block'] === 'html' && is_string($text)) ? dashboard_markers::find($text) : [],
                    'markup' => $entry['block'] === 'html' && is_string($text) && self::holds_markup($text, $entry['config']),
                ];
            }
        }

        [$statuses, $gone] = self::compare(self::names($live), array_map(
            fn(array $entries): array => array_column($entries, 'block'),
            $written
        ));
        foreach ($statuses as $region => $list) {
            foreach ($list as $index => $status) {
                $written[$region][$index]['compare'] = $status;
            }
        }
        $removed = [];
        foreach ($gone as [$region, $index]) {
            $row = array_values(array_filter($live, fn(array $row): bool => $row['region'] === $region))[$index];
            $removed[] = ['block' => $row['block'], 'title' => $row['title'], 'region' => $region];
        }

        $coreown = self::names($live) === self::core_blocks($page);
        $action = match (true) {
            $pageid === null => self::ACTION_NOPAGE,
            self::same($live, $written) => self::ACTION_SAME,
            $mode === self::MODE_RESET => self::ACTION_REPLACE,
            $coreown => self::ACTION_CREATE,
            default => self::ACTION_KEEP,
        };
        return ['page' => $page, 'pageid' => $pageid, 'action' => $action, 'coreown' => $coreown, 'live' => $live,
            'regions' => $written, 'removed' => $removed, 'skipped' => $skipped];
    }

    /**
     * Why a block of the file is not written on this site, or null.
     *
     * @param array $entry The file's entry.
     * @param array $present Names already written to the page, as keys.
     * @return ?string A SKIP_ constant.
     */
    private function skip_reason(array $entry, array $present): ?string {
        global $DB;
        $this->installed ??= $DB->get_records_menu('block', null, '', 'name, visible');
        $name = $entry['block'];
        // The export's rule, asked first: a block that is skipped anyway still says it carried a secret.
        if (self::holds_secret($entry['config'])) {
            return self::SKIP_SECRET;
        }
        if (!array_key_exists($name, $this->installed) || !block_load_class($name)) {
            return self::SKIP_NOTINSTALLED;
        }
        if (empty($this->installed[$name])) {
            return self::SKIP_DISABLED;
        }
        if (in_array($name, self::RECORD_BLOCKS, true) || self::names_records($name, $entry['config'])) {
            return self::SKIP_RECORDS;
        }
        if ($entry['config'] !== [] && !self::config_writable($name)) {
            return self::SKIP_CONFIGSAVE;
        }
        if (dashboard_file::block_config_refused($name, $entry['config'])) {
            return self::SKIP_CONFIG;
        }
        if (!blocks_name_allowed_in_format($name, self::PAGETYPE)) {
            return self::SKIP_NOTALLOWED;
        }
        if (isset($present[$name]) && !block_instance($name)->instance_allow_multiple()) {
            return self::SKIP_MULTIPLE;
        }
        return null;
    }

    /**
     * Whether a block's settings can be written from a file: its class keeps the base class's instance_config_save(),
     * or it is the Text block, whose override only moves draft files, which a file never holds.
     *
     * @param string $name The block's name, its class loaded.
     * @return bool
     */
    private static function config_writable(string $name): bool {
        $declaring = (new \ReflectionMethod('block_' . $name, 'instance_config_save'))->getDeclaringClass()->getName();
        return $declaring === 'block_base' || $name === 'html';
    }

    /**
     * The id of a page's my_pages row, as blocks_add_default_system_blocks() finds it.
     *
     * @param string $page A page of {@see dashboard_file::PAGES}.
     * @return ?int
     */
    private static function page_id(string $page): ?int {
        global $DB;
        $id = $DB->get_field('my_pages', 'id', ['userid' => null, 'name' => $page, 'private' => dashboard_file::PAGES[$page]]);
        return ($id === false) ? null : (int)$id;
    }

    /**
     * The blocks a default page holds now, in their order on it.
     *
     * Mirrors the query of block_manager::load_blocks() (lib/blocklib.php) for the page in the system context: an instance
     * of the system context for the page type 'my-index' and the page's id as subpage, its position on that page from
     * block_positions when it has one (region, weight and visibility), ordered by region, weight and id. Unlike
     * load_blocks() it reads disabled block types too (core still holds them on the page), and leaves out the instances
     * shown on every subpage or under a wider pattern, which are not this page's own.
     *
     * @param int $pageid The my_pages id.
     * @param bool $withtheme Whether to include the blocks the theme requires, which core creates on its own.
     * @return array List of 'id' (int), 'block', 'title', 'region', 'weight' (int), 'visible' (bool), 'config' (?array: the
     *     stored settings, null when they cannot be read), 'configdata' (as stored) and 'requiredbytheme' (bool).
     */
    private static function live_blocks(int $pageid, bool $withtheme): array {
        global $DB;
        $system = \context_system::instance();
        $theme = $withtheme ? '' : 'AND bi.requiredbytheme = 0';
        $sql = "SELECT bi.id, bi.blockname, bi.configdata, bi.requiredbytheme,
                       COALESCE(bp.region, bi.defaultregion) AS region,
                       COALESCE(bp.weight, bi.defaultweight) AS weight,
                       COALESCE(bp.visible, 1) AS visible
                  FROM {block_instances} bi
             LEFT JOIN {block_positions} bp ON bp.blockinstanceid = bi.id
                                           AND bp.contextid = :contextid
                                           AND bp.pagetype = :pagetype
                                           AND bp.subpage = :subpage
                 WHERE bi.parentcontextid = :parentcontextid
                       AND bi.pagetypepattern = :pagetypepattern
                       AND bi.subpagepattern = :subpagepattern
                       $theme
              ORDER BY COALESCE(bp.region, bi.defaultregion), COALESCE(bp.weight, bi.defaultweight), bi.id";
        $params = [
            'contextid' => $system->id,
            'pagetype' => self::PAGETYPE,
            'subpage' => (string)$pageid,
            'parentcontextid' => $system->id,
            'pagetypepattern' => self::PAGETYPE,
            'subpagepattern' => (string)$pageid,
        ];
        $blocks = [];
        foreach ($DB->get_records_sql($sql, $params) as $record) {
            $config = self::decode_config((string)$record->configdata);
            $blocks[] = [
                'id' => (int)$record->id,
                'block' => $record->blockname,
                'title' => self::title($record->blockname, $config),
                'region' => $record->region,
                'weight' => (int)$record->weight,
                'visible' => (bool)$record->visible,
                'config' => $config,
                'configdata' => (string)$record->configdata,
                'requiredbytheme' => (bool)$record->requiredbytheme,
            ];
        }
        return $blocks;
    }

    /**
     * A block's stored settings as an array, read with unserialize_object() as block_base::_load_instance() reads them.
     *
     * @param string $configdata The stored configdata.
     * @return ?array The settings ([] when none), or null when they do not decode to a stdClass.
     */
    private static function decode_config(string $configdata): ?array {
        if ($configdata === '') {
            return [];
        }
        $serialized = base64_decode($configdata, true);
        if ($serialized === false) {
            return null;
        }
        // Core's reader casts whatever it finds to an object; only settings that serialise back to the stored text are
        // the stdClass core stored, so a value core would read as something else is not exported as if it were settings.
        $object = @unserialize_object($serialized);
        return (serialize($object) === $serialized) ? (array)$object : null;
    }

    /**
     * A block's name for people: its title setting when it has one and the block holds no secret, else the name of its
     * kind.
     *
     * @param string $name The block's name.
     * @param ?array $config Its settings.
     * @return string Plain text as stored; escape it where it is printed.
     */
    private static function title(string $name, ?array $config): string {
        // A block holding a secret is refused for it, and its own title may be the secret: its type names it.
        $title = ($config === null || self::holds_secret($config)) ? null : ($config['title'] ?? null);
        if (is_string($title) && trim($title) !== '') {
            return $title;
        }
        return get_string_manager()->string_exists('pluginname', 'block_' . $name)
            ? get_string('pluginname', 'block_' . $name) : $name;
    }

    /**
     * Block names by region, in order.
     *
     * @param array $blocks Blocks with 'block' and 'region'.
     * @return array
     */
    private static function names(array $blocks): array {
        $names = [];
        foreach ($blocks as $block) {
            $names[$block['region']][] = $block['block'];
        }
        ksort($names, SORT_STRING);
        return $names;
    }

    /**
     * The blocks core seeds on a page, by region, as blocks_add_default_system_blocks() (lib/blocklib.php) adds them
     * after block_manager::filter_nonexistent_blocks() dropped the ones not installed.
     *
     * @param string $page A page of {@see dashboard_file::PAGES}.
     * @return array
     */
    private static function core_blocks(string $page): array {
        global $DB;
        $seeded = ($page === dashboard_file::PAGE_DEFAULT)
            ? [BLOCK_POS_RIGHT => ['calendar_month', 'recentlyaccesseditems'], 'content' => ['myoverview', 'timeline']]
            : ['content' => ['myoverview']];
        $installed = $DB->get_records_menu('block', null, '', 'name, id');
        $names = [];
        foreach ($seeded as $region => $blocks) {
            $blocks = array_values(array_filter($blocks, fn(string $name): bool => isset($installed[$name])));
            if ($blocks) {
                $names[$region] = $blocks;
            }
        }
        ksort($names, SORT_STRING);
        return $names;
    }

    /**
     * Whether a page holds exactly the blocks a run would write: names, regions, order, visibility and settings.
     *
     * @param array $live The page's blocks.
     * @param array $written By region, the blocks a run writes.
     * @return bool
     */
    private static function same(array $live, array $written): bool {
        $now = [];
        foreach ($live as $row) {
            $config = ($row['config'] === null) ? false : self::canonical($row['config']);
            $now[$row['region']][] = [$row['block'], $row['visible'], $config];
        }
        $file = [];
        foreach ($written as $region => $entries) {
            foreach ($entries as $entry) {
                $file[$region][] = [$entry['block'], $entry['visible'], self::canonical($entry['config'])];
            }
        }
        ksort($now, SORT_STRING);
        ksort($file, SORT_STRING);
        return $now === $file;
    }

    /**
     * A value of settings in a form where what the block reads the same compares equal: numbers and strings as text,
     * keys in order; an object, which a file never holds, as a value nothing else equals.
     *
     * @param mixed $value A setting's value.
     * @return mixed
     */
    private static function canonical(mixed $value): mixed {
        if (is_array($value)) {
            ksort($value, SORT_STRING);
            return array_map([self::class, 'canonical'], $value);
        }
        return match (true) {
            is_bool($value), $value === null => $value,
            is_int($value), is_float($value), is_string($value) => 's:' . $value,
            default => ['object' => spl_object_id($value)],
        };
    }

    /**
     * Pairs the blocks of two layouts by name, in order, and says where each block of the second stands.
     *
     * @param array $before By region, block names: the page now, or the deployed file.
     * @param array $after By region, block names.
     * @return array The status of each block of $after (by region and index, a COMPARE_ constant) and the [region, index]
     *     of each block of $before no block of $after was paired with.
     */
    public static function compare(array $before, array $after): array {
        $positions = [];
        foreach ($before as $region => $names) {
            foreach ($names as $index => $name) {
                $positions[$name][] = [(string)$region, $index];
            }
        }
        $statuses = [];
        foreach ($after as $region => $names) {
            foreach (array_values($names) as $index => $name) {
                if (empty($positions[$name])) {
                    $statuses[$region][$index] = self::COMPARE_ADDED;
                    continue;
                }
                [$was, $at] = array_shift($positions[$name]);
                $statuses[$region][$index] = ($was === (string)$region && $at === $index)
                    ? self::COMPARE_SAME : self::COMPARE_MOVED;
            }
        }
        $removed = [];
        foreach ($positions as $left) {
            array_push($removed, ...$left);
        }
        return [$statuses, $removed];
    }

    /**
     * How many users have a Dashboard of their own, counted as my_reset_page_for_all_users() (my/lib.php) selects them.
     *
     * @return int
     */
    private static function user_copies(): int {
        global $DB;
        $private = dashboard_file::PAGES[dashboard_file::PAGE_DEFAULT];
        return $DB->count_records_select(
            'my_pages',
            'userid IS NOT NULL AND private = :private',
            ['private' => $private],
            'COUNT(DISTINCT userid)'
        );
    }

    /**
     * The reason a file stopped being readable, plain text.
     *
     * @param array $error The reader's 'error'.
     * @return string
     */
    public static function unread_reason(array $error): string {
        return match ($error['reason']) {
            dashboard_file::UNREAD_FILE => get_string('dashboardunread_file', 'tool_configascode'),
            dashboard_file::UNREAD_PAGE => get_string('dashboardunread_page', 'tool_configascode'),
            dashboard_file::UNREAD_REGION => get_string('dashboardunread_region', 'tool_configascode'),
            dashboard_file::UNREAD_DUPLICATE => get_string('dashboardunread_duplicate', 'tool_configascode'),
            dashboard_file::UNREAD_ENTRY => get_string('dashboardunread_entry', 'tool_configascode'),
            dashboard_file::UNREAD_BLOCK => get_string('dashboardunread_block', 'tool_configascode'),
            dashboard_file::UNREAD_CONFIG => get_string('dashboardunread_config', 'tool_configascode'),
            dashboard_file::UNREAD_PLUGINFILE => get_string('dashboardunread_pluginfile', 'tool_configascode'),
            default => get_string('dashboardunread_statement', 'tool_configascode'),
        };
    }

    /**
     * Writes the pages of a plan that say so, then resets users' Dashboards when asked.
     *
     * @param array $plan A plan without a refusal.
     * @return array An array with 'environment'; 'written' (page => the ACTION_ constant it was written by); 'skipped' (page
     *     => the plan's 'skipped' of each written page); 'usersreset' (int: users whose own Dashboard was reset) and
     *     'markers' (list of 'page', 'region', 'title' and 'markers' (string[]): the Text blocks written whose text holds
     *     upload markers, for the administrator to upload the files by hand).
     */
    private function write(array $plan): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/my/lib.php');
        $written = [];
        $skipped = [];
        $markers = [];
        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($plan['pages'] as $page => $pageplan) {
                if (!in_array($pageplan['action'], [self::ACTION_CREATE, self::ACTION_REPLACE], true)) {
                    continue;
                }
                $this->write_page($pageplan);
                $written[$page] = $pageplan['action'];
                $skipped[$page] = $pageplan['skipped'];
                foreach ($pageplan['regions'] as $region => $blocks) {
                    foreach ($blocks as $block) {
                        if ($block['markers']) {
                            $markers[] = ['page' => $page, 'region' => $region, 'title' => $block['title'],
                                'markers' => $block['markers']];
                        }
                    }
                }
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }

        $usersreset = 0;
        if ($plan['resetusers']) {
            $usersreset = self::user_copies();
            my_reset_page_for_all_users(MY_PAGE_PRIVATE, self::PAGETYPE);
        }
        return ['environment' => $plan['environment'], 'written' => $written, 'skipped' => $skipped,
            'usersreset' => $usersreset, 'markers' => $markers];
    }

    /**
     * Replaces a page's blocks by the plan's, as the administration would add them.
     *
     * @param array $pageplan One page of the plan, with a page id.
     * @return void
     */
    private function write_page(array $pageplan): void {
        global $DB;
        $page = new \moodle_page();
        $page->set_context(\context_system::instance());
        $page->set_pagetype(self::PAGETYPE);
        $page->set_subpage((string)$pageplan['pageid']);
        $page->blocks->add_regions(array_map('strval', array_keys($pageplan['regions'])), false);

        foreach ($pageplan['live'] as $row) {
            $instance = $DB->get_record('block_instances', ['id' => $row['id']]);
            if ($instance) {
                blocks_delete_instance($instance);
            }
        }
        foreach ($pageplan['regions'] as $region => $blocks) {
            foreach (array_values($blocks) as $weight => $block) {
                $instance = $page->blocks->add_block(
                    $block['block'],
                    (string)$region,
                    $weight,
                    false,
                    self::PAGETYPE,
                    (string)$pageplan['pageid']
                );
                if ($block['config'] !== []) {
                    self::save_config($instance, $block['config']);
                }
                if (!$block['visible']) {
                    blocks_set_visibility($instance->instance, $page, 0);
                }
            }
        }
    }

    /**
     * Saves a block's settings through its own instance_config_save(), the Text block's as the base class does.
     *
     * @param \block_base $block The block just added.
     * @param array $config The settings from the file.
     * @return void
     */
    private static function save_config(\block_base $block, array $config): void {
        if ($block instanceof \block_html) {
            self::store_config((int)$block->instance->id, (object)$config);
            return;
        }
        $block->instance_config_save((object)$config);
    }

    /**
     * Stores a block's settings exactly as {@see \block_base::instance_config_save()} does.
     *
     * The Text block's own override takes the editor's draft area and moves its files, which a file never has: its
     * settings are stored here as its parent stores them.
     *
     * @param int $instanceid The block instance.
     * @param \stdClass $data The settings.
     * @return void
     */
    private static function store_config(int $instanceid, \stdClass $data): void {
        global $DB;
        $DB->update_record('block_instances', ['id' => $instanceid,
            'configdata' => base64_encode(serialize($data)), 'timemodified' => time()]);
    }

    /**
     * Reads both default pages for the export: each block classified, compared with the deployed file, with the
     * starting choices.
     *
     * @param string $environment The environment whose deployed file the pages are compared with.
     * @return array An array with 'environment' (normalised); 'file' ('file', 'exists' and 'error', as
     *     {@see dashboard_file::read()}, and 'pages': null without a readable deployed file, else by page, by region,
     *     the list of its blocks with 'block' and 'title', for the export page's comparison); 'pages' (by page: 'page',
     *     'pageid' (?int), 'infile' (bool: the deployed file holds the page), 'blocks' (in order: 'id', 'block',
     *     'title', 'region', 'weight', 'visible', 'class' (a CLASS_ constant; CLASS_THEME is never shown), 'reason'
     *     (?string, a REASON_ constant for CLASS_NOT_EXPORTABLE), 'config' (?array: what the file would carry, markers
     *     in place; null unless exportable), 'markers' (list of 'kind', 'name' and 'text', see
     *     {@see dashboard_markers::replace()}) and 'compare' (?string, a COMPARE_ constant against the deployed file's
     *     page, null when it has none)) and 'removed' (blocks of the deployed file's page the page no longer holds:
     *     'block', 'title', 'region')); and 'choices' (the starting choices, in the form {@see self::render()} takes:
     *     'pages' by page and 'blocks' by block id, every exportable block in, a page in unless the deployed file
     *     leaves it out).
     * @throws \required_capability_exception Without moodle/site:config.
     * @throws moodle_exception export_invalidenvironment.
     */
    public function export(string $environment): array {
        require_capability('moodle/site:config', \context_system::instance());
        $read = $this->file->read($environment);
        $deployed = ($read['exists'] && $read['error'] === null) ? $read['pages'] : null;
        $pages = [];
        $choices = ['pages' => [], 'blocks' => []];
        foreach (array_keys(dashboard_file::PAGES) as $page) {
            $pageid = self::page_id($page);
            $blocks = array_map(
                fn(array $row): array => self::classify($row),
                ($pageid === null) ? [] : self::live_blocks($pageid, true)
            );
            $infile = $deployed !== null && array_key_exists($page, $deployed);
            $removed = [];
            if ($infile) {
                $shown = array_filter($blocks, fn(array $block): bool => $block['class'] !== self::CLASS_THEME);
                $byregion = [];
                foreach ($shown as $key => $block) {
                    $byregion[$block['region']][] = $key;
                }
                $deployednames = array_map(fn(array $entries): array => array_column($entries, 'block'), $deployed[$page]);
                [$statuses, $gone] = self::compare($deployednames, self::names($shown));
                foreach ($statuses as $region => $list) {
                    foreach ($list as $index => $status) {
                        $blocks[$byregion[$region][$index]]['compare'] = $status;
                    }
                }
                foreach ($gone as [$region, $index]) {
                    $entry = $deployed[$page][$region][$index];
                    $removed[] = ['block' => $entry['block'], 'title' => self::title($entry['block'], $entry['config']),
                        'region' => $region];
                }
            }
            $pages[$page] = ['page' => $page, 'pageid' => $pageid, 'infile' => $infile, 'blocks' => $blocks,
                'removed' => $removed];
            $choices['pages'][$page] = ($deployed === null) || $infile;
            foreach ($blocks as $block) {
                if (in_array($block['class'], [self::CLASS_EXPORTABLE, self::CLASS_MARKERS], true)) {
                    $choices['blocks'][$block['id']] = true;
                }
            }
        }
        $layout = ($deployed === null) ? null : array_map(
            fn(array $regions): array => array_map(
                fn(array $entries): array => array_map(
                    fn(array $entry): array => [
                        'block' => $entry['block'],
                        'title' => self::title($entry['block'], $entry['config']),
                    ],
                    $entries
                ),
                $regions
            ),
            $deployed
        );
        return ['environment' => $read['environment'],
            'file' => ['file' => $read['file'], 'exists' => $read['exists'], 'error' => $read['error'], 'pages' => $layout],
            'pages' => $pages, 'choices' => $choices];
    }

    /**
     * Whether and how a block of a default page can travel in the file.
     *
     * @param array $row A block of {@see self::live_blocks()}.
     * @return array The block as {@see self::export()} lists it.
     */
    private static function classify(array $row): array {
        $block = ['id' => $row['id'], 'block' => $row['block'], 'title' => $row['title'], 'region' => $row['region'],
            'weight' => $row['weight'], 'visible' => $row['visible'], 'class' => self::CLASS_NOT_EXPORTABLE, 'reason' => null,
            'config' => null, 'markers' => [], 'compare' => null];
        $name = $row['block'];
        $config = $row['config'];
        $reason = match (true) {
            $row['requiredbytheme'] => null,
            $config === null => self::REASON_UNDECODABLE,
            !block_load_class($name) => self::REASON_NOTINSTALLED,
            self::holds_secret($config) => self::REASON_SECRET,
            in_array($name, self::RECORD_BLOCKS, true) => self::REASON_RECORDS,
            !self::config_writable($name) => self::REASON_CONFIGSAVE,
            self::names_records($name, $config) => self::REASON_RECORDS,
            $name !== 'html' && self::has_files($row['id']) => self::REASON_FILES,
            default => null,
        };
        if ($row['requiredbytheme']) {
            return ['class' => self::CLASS_THEME] + $block;
        }
        if ($reason !== null) {
            return ['reason' => $reason] + $block;
        }

        $markers = [];
        if ($name === 'html' && is_string($config['text'] ?? null) && str_contains($config['text'], dashboard_file::PLUGINFILE)) {
            $replaced = dashboard_markers::replace($config['text']);
            $config['text'] = $replaced['text'];
            $markers = $replaced['markers'];
        }
        $error = dashboard_file::config_error($config);
        if ($error !== null) {
            $reason = ($error === dashboard_file::UNREAD_PLUGINFILE) ? self::REASON_FILES : self::REASON_CONFIG;
            return ['reason' => $reason] + $block;
        }
        if (dashboard_file::block_config_refused($name, $config)) {
            return ['reason' => self::REASON_CONFIG] + $block;
        }
        return ['class' => $markers ? self::CLASS_MARKERS : self::CLASS_EXPORTABLE, 'config' => $config,
            'markers' => $markers] + $block;
    }

    /**
     * Whether a block's settings name records of this site: a setting of {@see self::RECORD_KEYS}, or a key, at any depth,
     * whose name says it holds ids or is one of {@see self::RECORD_NAMES}.
     *
     * @param string $name The block's name.
     * @param array $config Its settings.
     * @return bool
     */
    private static function names_records(string $name, array $config): bool {
        if (array_intersect(array_keys($config), self::RECORD_KEYS[$name] ?? []) !== []) {
            return true;
        }
        foreach ($config as $key => $value) {
            if (
                is_string($key)
                && (preg_match(self::RECORD_KEY, $key) === 1 || in_array(strtolower($key), self::RECORD_NAMES, true))
            ) {
                return true;
            }
            if (is_array($value) && self::names_records('', $value)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a Text block's text holds markup the Dashboard shows as written: a tag or a Markdown link, in any format but
     * plain text, which core prints escaped.
     *
     * @param string $text The text.
     * @param array $config The block's settings, for its format.
     * @return bool
     */
    private static function holds_markup(string $text, array $config): bool {
        if ((string)($config['format'] ?? FORMAT_HTML) === FORMAT_PLAIN) {
            return false;
        }
        $markdown = (string)($config['format'] ?? FORMAT_HTML) === FORMAT_MARKDOWN;
        // A Markdown link is inline ("](") or a reference definition on a line of its own ("[1]: url", "[1] : url", as
        // MarkdownExtra reads it, and an abbreviation "*[HTML]: title"), and MarkdownExtra puts any attribute in braces
        // ("{onclick=x}") on the element. Markdown ends a line at a lone carriage return too. A pattern that fails
        // answers markup.
        $lines = str_replace(["\r\n", "\r"], "\n", $text);
        return str_contains($text, '<') || str_contains($text, '](') || ($markdown && str_contains($text, '{'))
            || preg_match('/^ {0,3}\*?\[.+\] ?:/m', $lines) !== 0;
    }

    /**
     * Whether a block's settings hold a secret: a key, at any depth, that {@see policy_sync::is_secret_name()} judges one,
     * or a string value that {@see policy_sync::is_secret_value()} does (the rule the synchronisation and the preset
     * converter apply, so a file never carries what config.php is meant to).
     *
     * @param array $config Its settings.
     * @return bool
     */
    private static function holds_secret(array $config): bool {
        foreach ($config as $key => $value) {
            if (is_string($key) && policy_sync::is_secret_name($key)) {
                return true;
            }
            if (is_array($value) ? self::holds_secret($value) : (is_string($value) && policy_sync::is_secret_value($value))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a block holds files of its own, which cannot travel.
     *
     * @param int $instanceid The block instance.
     * @return bool
     */
    private static function has_files(int $instanceid): bool {
        global $DB;
        $context = \context_block::instance($instanceid, IGNORE_MISSING);
        return $context && $DB->record_exists_select(
            'files',
            'contextid = :contextid AND filename <> :dot',
            ['contextid' => $context->id, 'dot' => '.']
        );
    }

    /**
     * The file of the export's choices.
     *
     * The pages are read again here, never taken from the request: a choice names a block by its id, and an id that is
     * not an exportable block of the two default pages, a page that is not one of them, or a value that is not a yes or
     * no refuses the whole file. A page left out is not written; a page in with every block left out is written empty. A
     * block or page the choices do not name is left out.
     *
     * @param string $environment The environment the file is for.
     * @param array $choices 'pages' (page => bool) and 'blocks' (block id => bool), as {@see self::export()} starts them.
     * @return string The file's text.
     * @throws \required_capability_exception Without moodle/site:config.
     * @throws moodle_exception export_invalidenvironment, dashboardexport_badchoice, dashboardexport_unwritable.
     */
    public function render(string $environment, array $choices): string {
        $export = $this->export($environment);
        $exportable = [];
        foreach ($export['pages'] as $page) {
            foreach ($page['blocks'] as $block) {
                if (in_array($block['class'], [self::CLASS_EXPORTABLE, self::CLASS_MARKERS], true)) {
                    $exportable[$block['id']] = true;
                }
            }
        }
        $pagechoices = $choices['pages'] ?? [];
        $blockchoices = $choices['blocks'] ?? [];
        if (
            array_diff(array_keys($choices), ['pages', 'blocks']) !== [] || !is_array($pagechoices) || !is_array($blockchoices)
            || array_diff_key($pagechoices, dashboard_file::PAGES) !== [] || array_diff_key($blockchoices, $exportable) !== []
        ) {
            throw new moodle_exception('dashboardexport_badchoice', 'tool_configascode');
        }
        foreach (array_merge(array_values($pagechoices), array_values($blockchoices)) as $choice) {
            if (self::choice($choice) === null) {
                throw new moodle_exception('dashboardexport_badchoice', 'tool_configascode');
            }
        }

        $pages = [];
        foreach ($export['pages'] as $page => $exported) {
            if (!self::choice($pagechoices[$page] ?? false)) {
                continue;
            }
            $pages[$page] = [];
            foreach ($exported['blocks'] as $block) {
                if (isset($exportable[$block['id']]) && self::choice($blockchoices[$block['id']] ?? false)) {
                    $pages[$page][$block['region']][] = ['block' => $block['block'], 'visible' => $block['visible'],
                        'config' => $block['config']];
                }
            }
        }
        return $this->file->render($export['environment'], $pages);
    }

    /**
     * A choice as a yes or no.
     *
     * @param mixed $value A posted or given choice.
     * @return ?bool Null when it is neither.
     */
    private static function choice(mixed $value): ?bool {
        return match (true) {
            $value === true, $value === 1, $value === '1' => true,
            $value === false, $value === 0, $value === '0' => false,
            default => null,
        };
    }
}
