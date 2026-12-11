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
 * Policy synchronisation test double whose refusal appears after the first question.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

/**
 * A policy synchronisation that allows the first question and refuses the later ones, as when the accepted
 * environment changes while a run waits for the lock.
 */
class late_refusing_policy_sync extends testable_policy_sync {
    /** @var int How many times the refusal was asked. */
    public static int $asked = 0;

    /**
     * Null the first time, a refusal afterwards.
     *
     * @return ?string
     */
    public static function environment_refusal_reason(): ?string {
        return (self::$asked++ === 0) ? parent::environment_refusal_reason() : 'The environment changed.';
    }
}
