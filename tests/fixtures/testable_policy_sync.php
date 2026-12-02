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
 * Policy synchronisation test double with a controllable bootstrap and transaction.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode;

/**
 * Policy synchronisation whose bootstrap reading and transaction a test sets.
 *
 * The real bootstrap reading depends on the test site's config.php, which a test must not.
 */
class testable_policy_sync extends policy_sync {
    /** @var bool What bootstrap_included() answers. */
    public static bool $bootstrap = true;

    /** @var ?\moodle_transaction The transaction start_sync_transaction() hands out, or null for a real one. */
    public static ?\moodle_transaction $transaction = null;

    /**
     * Restores the defaults: bootstrap present, real transactions.
     *
     * @return void
     */
    public static function reset(): void {
        self::$bootstrap = true;
        self::$transaction = null;
    }

    /**
     * Answers the bootstrap question from the test's flag.
     *
     * @return bool
     */
    protected static function bootstrap_included(): bool {
        return self::$bootstrap;
    }

    /**
     * Hands out the test's transaction double when one is set.
     *
     * @return \moodle_transaction
     */
    protected static function start_sync_transaction(): \moodle_transaction {
        return self::$transaction ?? parent::start_sync_transaction();
    }
}
