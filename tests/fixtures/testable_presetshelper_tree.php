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
 * A preset helper whose admin setting classes a test sets.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

/**
 * Reads the admin setting classes from the test instead of the admin tree, so a test can show both the tree's
 * decision and the name list used for settings the tree does not list.
 */
final class testable_presetshelper_tree extends presetshelper {
    /** @var array Admin setting classes by 'plugin/name'; empty means the tree lists none of the preset's settings. */
    public array $settingclassesoverride = [];

    /**
     * Returns the test's admin setting classes.
     *
     * @return array<string, string>
     */
    protected function get_admin_setting_classes(): array {
        return $this->settingclassesoverride;
    }
}
