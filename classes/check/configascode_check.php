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
 * System status check for tool_configascode.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_configascode\check;

use core\check\check;
use core\check\result;

/**
 * Reports whether config.php applies a policy, which policy file is in force and the state of the policy sync.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class configascode_check extends check {
    /**
     * Returns the raw environment value from the process.
     *
     * @return ?string
     */
    protected function get_original_environment(): ?string {
        $originalenv = getenv('ENV');
        return ($originalenv === false) ? null : $originalenv;
    }

    /**
     * Returns whether the current execution is a testing environment.
     *
     * @return bool
     */
    protected function is_testing_environment(): bool {
        return \tool_configascode\helper::is_testing();
    }

    /**
     * Returns the policy path for the current environment.
     *
     * @param ?string $env Original environment value.
     * @param bool $testing Whether testing mode is active.
     * @return string
     */
    protected function get_policy_path_for_environment(?string $env, bool $testing): string {
        return \tool_configascode\helper::get_policy_path($env, $testing, false);
    }

    /**
     * Checks whether config.php has included applypolicy.php.
     *
     * @return bool
     */
    protected function has_config_bootstrap(): bool {
        return \tool_configascode\helper::bootstrap_included();
    }

    /**
     * Returns the environment the database was last synchronised from.
     *
     * @return ?string Null before the first synchronisation.
     */
    protected function get_stored_policy_environment(): ?string {
        return \tool_configascode\policy_sync::get_stored_environment();
    }

    /**
     * Returns the stored policy sync hash from the database.
     *
     * @return ?string
     */
    protected function get_stored_policy_hash(): ?string {
        $storedhash = get_config('tool_configascode', 'confighash');
        return is_string($storedhash) ? $storedhash : null;
    }

    /**
     * Returns the current effective policy sync hash.
     *
     * @return string
     */
    protected function get_current_policy_hash(): string {
        return \tool_configascode\policy_sync::get_policy_config_hash();
    }

    /**
     * Returns the stored policy sync time from the database.
     *
     * @return ?int
     */
    protected function get_stored_policy_time(): ?int {
        $storedtime = get_config('tool_configascode', 'configtime');
        if (!is_numeric($storedtime)) {
            return null;
        }

        $storedtime = (int) $storedtime;
        return ($storedtime > 0) ? $storedtime : null;
    }

    /**
     * Performs check and returns result.
     *
     * Critical when config.php does not include applypolicy.php. Otherwise a warning under PHPUnit or Behat,
     * when the ENV value is invalid or its environment has no policy file (the synchronisation then writes
     * nothing), or on the default policy; an error when this node's environment is not the one the database
     * was last synchronised from (the synchronisation is stopped until an administrator accepts it); a
     * warning when the sync task is disabled; OK in any other case. A fallback is reported as
     * policy/default.php, the file {@see tool_configascode_apply_policy()} falls back to.
     *
     * @return result
     */
    public function get_result(): result {
        global $OUTPUT, $CFG;

        $originalenv = $this->get_original_environment();
        $env = \tool_configascode\helper::get_environment($originalenv);
        $istesting = $this->is_testing_environment();
        $bootstrapexists = $this->has_config_bootstrap();
        $currenthash = $this->get_current_policy_hash();
        $storedhash = $this->get_stored_policy_hash();
        $storedtime = $this->get_stored_policy_time();
        $hashmatches = is_string($storedhash) && hash_equals($storedhash, $currenthash);
        $synctaskenabled = (string)get_config('tool_configascode', 'sync_policy_task_enabled') !== '0';
        $policypath = $this->get_policy_path_for_environment($originalenv, $istesting);
        $policyfileexists = file_exists($CFG->dirroot . '/' . $policypath);
        $storedenv = $this->get_stored_policy_environment();
        $envmatches = ($storedenv !== null && $storedenv === $env);

        if (!$bootstrapexists) {
            $resultstatus = result::CRITICAL;
            $statussummary = get_string('policy:bootstrapmissing', 'tool_configascode');
        } else if ($istesting) {
            // Tests always load the testing fixture policy; see helper::get_policy_path().
            $resultstatus = result::WARNING;
            $statussummary = get_string('policy:istesting', 'tool_configascode');
        } else if (\tool_configascode\helper::is_fallback_environment($originalenv)) {
            $resultstatus = result::WARNING;
            $statussummary = get_string('policy:invalidenvironment', 'tool_configascode');
        } else if (!$policyfileexists) {
            $resultstatus = result::WARNING;
            $statussummary = get_string('policy:notfound', 'tool_configascode', $env);
            $policypath = 'admin/tool/configascode/policy/default.php';
        } else if ($storedenv === null) {
            $resultstatus = result::ERROR;
            $statussummary = get_string('policy:environmentnotaccepted', 'tool_configascode');
        } else if (!$envmatches) {
            $resultstatus = result::ERROR;
            $statussummary = get_string('policy:environmentmismatch', 'tool_configascode', (object)[
                'current' => $env,
                'stored' => $storedenv,
            ]);
        } else if ($env == 'default') {
            $resultstatus = result::WARNING;
            $statussummary = get_string('policy:default', 'tool_configascode');
        } else {
            $resultstatus = result::OK;
            $statussummary = get_string('policy:ok', 'tool_configascode', $env);
        }

        if (!$synctaskenabled && $resultstatus !== result::CRITICAL) {
            $resultstatus = result::WARNING;
            $statussummary = get_string('policy:synctaskdisabled', 'tool_configascode', $statussummary);
        }

        $synclogsurl = \core\task\logmanager::get_url_for_task_class('\tool_configascode\task\sync_policy_task')
                        ->out_as_local_url(true);

        $context = [
            'env' => $originalenv,
            'normalisedenv' => $env,
            'bootstrapexists' => $bootstrapexists,
            'policypath' => $policypath,
            'policyfileexists' => $policyfileexists,
            'istesting' => $istesting,
            'currenthash' => $currenthash,
            'storedhash' => $storedhash,
            'storedtime' => $storedtime,
            'hashmatches' => $hashmatches,
            'synctaskenabled' => $synctaskenabled,
            'synclogsurl' => $synclogsurl,
            'storedenv' => $storedenv,
            'envmatches' => $envmatches,
        ];
        $statusdetails = $OUTPUT->render_from_template('tool_configascode/configascode_check', $context);
        return new result($resultstatus, $statussummary, $statusdetails);
    }
}
