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
 * A transaction double that records whether it was committed or rolled back.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

/**
 * Records the outcome without touching the database, so a test can tell a rollback from a commit while
 * PHPUnit's own transaction around each PostgreSQL test hides the real one.
 */
class recording_transaction extends \moodle_transaction {
    /** @var bool Whether allow_commit() was called. */
    public bool $committed = false;

    /** @var bool Whether rollback() was called. */
    public bool $rolledback = false;

    /**
     * Records a commit.
     *
     * @return void
     */
    public function allow_commit() {
        $this->committed = true;
    }

    /**
     * Records a rollback and rethrows, as a real rollback does.
     *
     * @param \Throwable $e The exception that caused the rollback.
     * @return void
     * @throws \Throwable Always, the exception it was given.
     */
    public function rollback($e) {
        $this->rolledback = true;
        throw $e;
    }
}
