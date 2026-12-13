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

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The region names and the page counts the initial Dashboard's pages show.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(dashboard_text::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class dashboard_text_test extends advanced_testcase {
    /**
     * Under Boost a region of the page's layout carries the theme's name, and core's 'side-post', which Boost's layouts
     * lack, is named after the layout's default region, where core shows its blocks.
     *
     * @param string $region The region as stored.
     * @param string $page The page.
     * @param string $expected The label.
     */
    #[DataProvider('region_provider')]
    public function test_region_label(string $region, string $page, string $expected): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->theme = 'boost';
        $layouts = \theme_config::load('boost')->layouts;
        $this->assertSame(['side-pre'], $layouts['mydashboard']['regions']);
        $this->assertSame('side-pre', $layouts['mycourses']['defaultregion']);
        $this->assertSame($expected, dashboard_text::region_label($region, $page));
    }

    /**
     * The regions and the labels Boost gives them.
     *
     * @return array
     */
    public static function region_provider(): array {
        return [
            'content' => ['content', dashboard_file::PAGE_DEFAULT, 'Content'],
            'a region of the layout' => ['side-pre', dashboard_file::PAGE_DEFAULT, 'Right (side-pre)'],
            'core\'s right region, Dashboard' => ['side-post', dashboard_file::PAGE_DEFAULT, 'Right, stored as side-post'],
            'core\'s right region, My courses' => ['side-post', dashboard_file::PAGE_COURSES, 'Right, stored as side-post'],
            'a region no theme has' => ['nowhere', dashboard_file::PAGE_COURSES, 'Right, stored as nowhere'],
        ];
    }

    /**
     * One block is counted in the singular, any other count in the plural.
     */
    public function test_page_summary(): void {
        $this->assertSame('1 block · 1 in the export · 0 cannot be exported', dashboard_text::page_summary(1, 1, 0));
        $this->assertSame('4 blocks · 3 in the export · 1 cannot be exported', dashboard_text::page_summary(4, 3, 1));
        $this->assertSame('0 blocks · 0 in the export · 0 cannot be exported', dashboard_text::page_summary(0, 0, 0));
    }
}
