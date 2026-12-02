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
 * A preset helper whose value formatter writes the raw XML text, as upstream's did for numbers.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

/**
 * Emits unescaped values, so a test can show the token check refuses what an emitter lets through.
 */
final class testable_presetshelper_unsafe extends presetshelper {
    /**
     * Returns the raw value.
     *
     * @param string $value Raw value from the preset XML.
     * @return string
     */
    protected function format_value(string $value): string {
        return $value;
    }

    /**
     * Exposes the comment-text cleaner.
     *
     * @param string $value Text to clean.
     * @return string
     */
    public static function expose_clean_comment_text(string $value): string {
        return self::clean_comment_text($value);
    }
}
