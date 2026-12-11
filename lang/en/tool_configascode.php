<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Plugin strings are defined here.
 *
 * @package     tool_configascode
 * @copyright   2026 Martin Holden
 * @author      Martin Holden <8504612+martinholden@users.noreply.github.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['acceptrefused_expected'] = 'Nothing was changed: the expected environment \'{$a->expected}\' was compared with the environment this node resolved, \'{$a->current}\' (from ENV, or the default policy when ENV is not set), and they differ. Check the ENV value of this process (sudo drops it unless it is given on the command line: sudo -u www-data ENV=prod php ...).';
$string['acceptrefused_noenv'] = 'Nothing was changed: ENV is not set for this process, so it applies the \'{$a}\' policy. sudo drops ENV unless it is given on the command line (sudo -u www-data ENV=prod php ...). If the \'{$a}\' policy is the one intended, run again with --expected-env={$a}.';
$string['allowlistrefused'] = 'Allowlist enforcement skipped: this node forces the plugin lists in its policy, and the policy synchronisation would refuse it too, so no plugin was changed. {$a}';
$string['checkconfigascode_check'] = 'Configuration as Code policy check';
$string['checkconfigascode_currenthash'] = 'Current policy hash';
$string['checkconfigascode_environment'] = 'Environment';
$string['checkconfigascode_environmentnotset'] = '(not set)';
$string['checkconfigascode_hashmatches_no'] = 'Policy DB sync is pending.';
$string['checkconfigascode_hashmatches_yes'] = 'Policy DB sync is up to date.';
$string['checkconfigascode_hashnotset'] = '(not set)';
$string['checkconfigascode_normalisedenvironment'] = 'Normalised environment';
$string['checkconfigascode_policybootstrap'] = 'Config.php bootstrap present';
$string['checkconfigascode_policyfileexists'] = 'Policy file exists for environment';
$string['checkconfigascode_policysynchash'] = 'Policy DB sync status';
$string['checkconfigascode_policysynctime'] = 'Policy DB last sync timestamp';
$string['checkconfigascode_resolvedpolicyfile'] = 'Resolved policy file';
$string['checkconfigascode_storedenvironment'] = 'Environment of the last synchronisation';
$string['checkconfigascode_storedhash'] = 'Policy DB stored hash';
$string['checkconfigascode_synclogsurl'] = 'Policy DB sync task logs';
$string['checkconfigascode_synctaskenabled'] = 'Policy sync task enabled';
$string['checkconfigascode_testingenvironment'] = 'Testing environment';
$string['checkconfigascode_timenotset'] = '(not set)';
$string['cli_acceptenvironment_done'] = 'The policy synchronisation now follows the \'{$a}\' environment. The next run of the scheduled task writes its policy.';
$string['cli_acceptenvironment_dryrun'] = 'Nothing was changed. Run again with --run to make the environment of this node the one the policy synchronisation follows.';
$string['cli_acceptenvironment_heading'] = 'Accept the environment of this node for the policy synchronisation';
$string['cli_acceptenvironment_help'] = 'Makes the environment of this node (its ENV value) the one the policy synchronisation follows, so the next run writes its policy.

Options:
-h, --help        Print out this help
--run             Make the change; without it the script only shows both environments.
--expected-env    The environment this node should apply. Required when ENV is not set (sudo drops it), and then it must be the one applied, for example --expected-env=default.

Example:
sudo -u www-data ENV=prod /usr/bin/php admin/tool/configascode/cli/acceptenvironment.php --run';
$string['cli_acceptenvironment_state'] = 'This node applies the \'{$a->current}\' policy. The database was last synchronised from \'{$a->stored}\'.';
$string['cli_convertpresets_heading'] = 'Convert a site admin preset into a Configuration as Code policy file';
$string['emptypresetfile'] = 'The preset XML file is empty: {$a}';
$string['enforce_plugin_allowlist_task'] = 'Enforce plugin allowlist';
$string['enforce_plugin_allowlist_task_enabled'] = 'Enable plugin allowlist enforcement task';
$string['enforce_plugin_allowlist_task_enabled_desc'] = 'When disabled, the scheduled task will skip plugin allowlist and denylist enforcement.';
$string['event_policy_exported'] = 'Policy exported';
$string['export_deploy'] = 'Save this file as policy/{$a} in the plugin directory of every web node, through the deployment that delivers the code. This page writes nothing on the server.';
$string['export_download'] = 'Download';
$string['export_environment'] = 'Environment';
$string['export_environment_help'] = 'The environment the policy is for; it names the file, policy/<environment>.php.

* A name that starts with prod, stage, dev, local or default is saved under that name: "production" gives prod.php.
* Any other name of letters, digits, \'_\' and \'-\' is kept, lower-cased: "QA" gives qa.php, loaded by the nodes whose ENV is exactly that name.
* "common" is refused: every policy includes it.

**Example**: prod, to download prod.php for the production nodes.';
$string['export_failed'] = 'The settings could not be converted: the preset is empty, is not valid XML or declares a document type, or the generated policy failed the safety check. Nothing was exported.';
$string['export_heading'] = 'Export a policy';
$string['export_intro'] = 'Converts the settings of this site, or a site admin preset, into a Configuration as Code policy file, as cli/convertpresets.php does, and shows it or downloads it. Settings that name a file or program on the server, secrets and this plugin\'s own settings are left out of the file.';
$string['export_invalidenvironment'] = 'Enter an environment name of letters, digits, \'_\' and \'-\', such as prod, stage or qa, or "default". "common" is shared by every environment and cannot be exported.';
$string['export_messages'] = 'The conversion left out the following settings, or kept them and asks you to review them:';
$string['export_nopreset'] = 'Choose one of the presets of this site.';
$string['export_preset'] = 'Preset';
$string['export_presetfile'] = 'Preset file';
$string['export_preview'] = 'Preview';
$string['export_previewheading'] = 'Policy file {$a}';
$string['export_source'] = 'Source';
$string['export_source_help'] = 'Which settings become the policy.

* **The current settings of this site**: every setting of the site administration as it is now, and which plugins are enabled or disabled.
* **A preset of this site**: one of the presets listed on the "Site admin presets" page. The presets that come with Moodle ("Starter" and "Full") hold only a few settings.
* **An uploaded preset file**: an XML file exported from "Site admin presets" on this site or another one.

When to use each one:

* To copy this site\'s configuration to another environment, choose **The current settings of this site**.
* To apply a curated set of settings, keep it as a preset on the "Site admin presets" page and choose **A preset of this site**.
* To bring the settings of another site, export its preset there and choose **An uploaded preset file**.

**Example**: the current settings of the staging site, exported as prod.php.

A forced policy locks every setting it holds in the administration, so a policy of every setting of the site leaves none editable: remove from the file the settings administrators should keep changing.';
$string['export_source_preset'] = 'A preset of this site';
$string['export_source_site'] = 'The current settings of this site';
$string['export_source_upload'] = 'An uploaded preset file';
$string['export_toolarge'] = 'The preset file is larger than {$a}.';
$string['invalidgeneratedpolicy'] = 'The generated policy file failed the safety check, so it was not written.';
$string['invalidpresetxml'] = 'The preset XML file is invalid: {$a}';
$string['pluginallowlist'] = 'Plugin allowlist';
$string['pluginallowlist_desc'] = 'Enter one complete plugin component name per line, for example mod_quiz or filter_activitynames. Use type_* (for example mod_*) to allow every installed plugin of a known type. Adding any entry manages its entire plugin type: concrete entries disable other installed plugins of that type, while a wildcard allows them all. Types that do not support disabling and unavailable plugins are skipped.';
$string['plugindenylist'] = 'Plugin denylist';
$string['plugindenylist_desc'] = 'Enter one complete plugin component name per line, for example mod_scorm or filter_activitynames. Wildcards are not supported. Any plugin listed here is forced disabled even if it is enabled by the allowlist.';
$string['pluginname'] = 'Configuration as Code';
$string['policy:bootstrapmissing'] = 'The Configuration as Code bootstrap line is missing from config.php. Add the require_once block before lib/setup.php. Until then the policy synchronisation writes nothing.';
$string['policy:default'] = 'The Configuration as Code default policy was applied.';
$string['policy:environmentmismatch'] = 'The policy synchronisation is stopped: this node applies the \'{$a->current}\' policy, but the database was last synchronised from \'{$a->stored}\'. If the change is intended, run admin/tool/configascode/cli/acceptenvironment.php --run on a node with the new environment.';
$string['policy:environmentnotaccepted'] = 'The policy synchronisation is stopped: no environment has been accepted for this database yet, so no node may write its policy. On a node whose ENV names the intended environment, run admin/tool/configascode/cli/acceptenvironment.php --run.';
$string['policy:invalidenvironment'] = 'The ENV value is not a valid environment name, so the default policy was applied and the policy synchronisation writes nothing.';
$string['policy:istesting'] = 'The Configuration as Code testing policy was applied.';
$string['policy:notfound'] = 'The Configuration as Code \'{$a}\' policy was not found. The default policy was applied, and the policy synchronisation writes nothing until this environment has a policy file of its own.';
$string['policy:ok'] = 'The Configuration as Code \'{$a}\' policy was applied.';
$string['policy:synctaskdisabled'] = 'The policy sync task is disabled, so database state may be out of date. {$a}';
$string['privacy:metadata'] = 'The tool_configascode plugin does not store any personal data.';
$string['sync_policy_task'] = 'Synchronise policy database state';
$string['sync_policy_task_enabled'] = 'Enable policy synchronisation task';
$string['sync_policy_task_enabled_desc'] = 'When disabled, the scheduled task will skip synchronising policy settings to the database.';
$string['syncnote_reapplied'] = 'The policy was applied {$a} more time(s) in this process; the first record stands.';
$string['syncrefused_bootstrap'] = 'Policy sync refused: config.php applied no policy in this process (applypolicy.php is not included), so there is nothing to write.';
$string['syncrefused_corename'] = 'Policy sync refused to write the core setting \'{$a}\': config.php owns it, or it decides who may log in or what code runs.';
$string['syncrefused_environment'] = 'Policy sync refused: this node applies the \'{$a->current}\' policy, but the database was last synchronised from \'{$a->stored}\'. Run admin/tool/configascode/cli/acceptenvironment.php --run on a node with the intended environment.';
$string['syncrefused_fallback'] = 'Policy sync refused: the environment of this node has no policy file of its own, or the ENV value is invalid, so policy/default.php stood in for it.';
$string['syncrefused_locked'] = 'Policy sync skipped: another process holds the policy synchronisation lock.';
$string['syncrefused_secretvalue'] = 'Policy sync refused to write the setting \'{$a}\': its value looks like a private key or an address with a password.';
$string['syncrefused_unaccepted'] = 'Policy sync refused: environment not accepted yet. Run admin/tool/configascode/cli/acceptenvironment.php --run on a node whose ENV names the intended environment.';
