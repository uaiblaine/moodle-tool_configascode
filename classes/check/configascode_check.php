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
        return defined('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED') && TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED === true;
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
     * on the default policy, when the environment has no policy file, or when the sync task is disabled;
     * OK in any other case. A missing policy file is reported as policy/default.php, the file
     * {@see tool_configascode_apply_policy()} falls back to.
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

        if (!$bootstrapexists) {
            $resultstatus = result::CRITICAL;
            $statussummary = get_string('policy:bootstrapmissing', 'tool_configascode');
        } else if ($istesting) {
            // Tests always load the testing fixture policy; see helper::get_policy_path().
            $resultstatus = result::WARNING;
            $statussummary = get_string('policy:istesting', 'tool_configascode');
        } else if ($policyfileexists) {
            if ($env == 'default') {
                $resultstatus = result::WARNING;
                $statussummary = get_string('policy:default', 'tool_configascode');
            } else {
                $resultstatus = result::OK;
                $statussummary = get_string('policy:ok', 'tool_configascode', $env);
            }
        } else {
            $resultstatus = result::WARNING;
            $statussummary = get_string('policy:notfound', 'tool_configascode', $env);
            $policypath = 'admin/tool/configascode/policy/default.php';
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
        ];
        $statusdetails = $OUTPUT->render_from_template('tool_configascode/configascode_check', $context);
        return new result($resultstatus, $statussummary, $statusdetails);
    }
}
