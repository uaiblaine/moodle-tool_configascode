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
 * The initial plugin lists of an environment: what the common and the environment's initial files declare together.
 *
 * The files are read by {@see policy_reader}, never run. Each list combines as the forced denylist does: the
 * environment's file replaces the common file's list when it has one of its own (its block, an empty one included, or
 * a line of that list it cannot read), otherwise the common file's list stands. A list is given whole or not at all: a
 * line of it that cannot be read, a file that was not read, or a statement that may change anything (one that names
 * no setting, or a line of $defaults or another list that can change more than its own target) leaves that list out.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class initial_plugin_lists {
    /**
     * The two lists of the files.
     *
     * @param array $common The common initial file, as {@see policy_reader::read()} gives it.
     * @param array $env The environment's initial file.
     * @return array Keyed 'allowlist' and 'denylist', each an array with 'file' (the base name the list comes from),
     *     'entries' (string[] in the file's order, or null when the list is not applied) and 'unread' (the lines that
     *     keep it from being applied, each with 'line' (0 for the whole file) and 'name').
     */
    public static function resolve(array $common, array $env): array {
        $lists = [];
        foreach (array_keys(policy_reader::INITIAL_LISTS) as $list) {
            $source = self::has_list($env, $list) ? $env : $common;
            $unread = self::blocking_lines($source, $list);
            $lists[$list] = [
                'file' => $source['file'],
                'entries' => ($unread === []) ? array_map('strval', array_keys($source[$list])) : null,
                'unread' => $unread,
            ];
        }
        return $lists;
    }

    /**
     * Whether a file sets a list of its own, or may: its block, a line of that list, or a line that may change anything.
     *
     * @param array $file One file of the reader's result.
     * @param string $list 'allowlist' or 'denylist'.
     * @return bool
     */
    private static function has_list(array $file, string $list): bool {
        return !empty($file[($list === 'denylist') ? 'haslist' : 'has' . $list]) || self::blocking_lines($file, $list) !== [];
    }

    /**
     * The unread lines of a file that keep a list from being known.
     *
     * @param array $file One file of the reader's result.
     * @param string $list 'allowlist' or 'denylist'.
     * @return array List of 'line' and 'name'.
     */
    private static function blocking_lines(array $file, string $list): array {
        $variable = substr(policy_reader::INITIAL_LISTS[$list], 1);
        $lines = [];
        foreach ($file['unread'] as $line) {
            if ($line['line'] === 0 || $line['name'] === null || $line['name'] === $variable || empty($line['contained'])) {
                $lines[] = ['line' => $line['line'], 'name' => $line['name']];
            }
        }
        return $lines;
    }
}
