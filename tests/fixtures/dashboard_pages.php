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
 * Helpers of the tests that read and change the default Dashboard and My courses page.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode\local;

/**
 * The default pages as a person sees them, and the ways the administration changes them.
 */
trait dashboard_pages {
    /**
     * The id of a default page.
     *
     * @param string $page '__default' or '__courses'.
     * @return int
     */
    private static function page_id(string $page): int {
        global $DB;
        return (int)$DB->get_field('my_pages', 'id', ['userid' => null, 'name' => $page,
            'private' => dashboard_file::PAGES[$page]], MUST_EXIST);
    }

    /**
     * A default page's blocks as a person sees them: by region, in order, a hidden one marked; the theme's left out.
     *
     * @param string $page '__default' or '__courses'.
     * @return array
     */
    private static function layout(string $page): array {
        global $DB;
        $pageid = (string)self::page_id($page);
        $system = \context_system::instance()->id;
        $sql = "SELECT bi.id, bi.blockname, COALESCE(bp.region, bi.defaultregion) AS region, COALESCE(bp.visible, 1) AS visible
                  FROM {block_instances} bi
             LEFT JOIN {block_positions} bp ON bp.blockinstanceid = bi.id AND bp.contextid = :ctx
                                           AND bp.pagetype = :pagetype AND bp.subpage = :subpage
                 WHERE bi.parentcontextid = :parentctx AND bi.pagetypepattern = :pattern AND bi.subpagepattern = :subpattern
                       AND bi.requiredbytheme = 0
              ORDER BY COALESCE(bp.region, bi.defaultregion), COALESCE(bp.weight, bi.defaultweight), bi.id";
        $layout = [];
        $params = ['ctx' => $system, 'pagetype' => 'my-index', 'subpage' => $pageid, 'parentctx' => $system,
            'pattern' => 'my-index', 'subpattern' => $pageid];
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $layout[$row->region][] = $row->blockname . ($row->visible ? '' : ' (hidden)');
        }
        return $layout;
    }

    /**
     * The id of the first block of a name on a default page.
     *
     * @param string $page '__default' or '__courses'.
     * @param string $name The block's name.
     * @return int
     */
    private static function block_id(string $page, string $name): int {
        global $DB;
        $ids = $DB->get_fieldset_select('block_instances', 'id', 'parentcontextid = :ctx AND pagetypepattern = :pattern
            AND subpagepattern = :sub AND blockname = :name', ['ctx' => \context_system::instance()->id,
            'pattern' => 'my-index', 'sub' => (string)self::page_id($page), 'name' => $name]);
        return (int)min($ids);
    }

    /**
     * Adds a block to a default page as the administration does, with settings stored as the base class stores them.
     *
     * @param string $page '__default' or '__courses'.
     * @param string $name The block's name.
     * @param string $region The region.
     * @param int $weight The weight.
     * @param ?array $config Settings.
     * @return int The block instance's id.
     */
    private static function add_block(string $page, string $name, string $region, int $weight, ?array $config = null): int {
        global $DB;
        $moodlepage = new \moodle_page();
        $moodlepage->set_context(\context_system::instance());
        $moodlepage->set_pagetype('my-index');
        $moodlepage->set_subpage((string)self::page_id($page));
        $moodlepage->blocks->add_regions([$region], false);
        $block = $moodlepage->blocks->add_block($name, $region, $weight, false, 'my-index', (string)self::page_id($page));
        if ($config !== null) {
            $DB->set_field(
                'block_instances',
                'configdata',
                base64_encode(serialize((object)$config)),
                ['id' => $block->instance->id]
            );
        }
        return (int)$block->instance->id;
    }

    /**
     * Gives a user a Dashboard of their own, as their first edit of it does.
     *
     * @return int The user's id.
     */
    private function user_with_own_dashboard(): int {
        $user = $this->getDataGenerator()->create_user();
        my_copy_page((int)$user->id);
        return (int)$user->id;
    }

    /**
     * Whether a user has a Dashboard of their own.
     *
     * @param int $userid The user.
     * @return bool
     */
    private static function has_own_dashboard(int $userid): bool {
        global $DB;
        return $DB->record_exists('my_pages', ['userid' => $userid, 'private' => 1]);
    }
}
