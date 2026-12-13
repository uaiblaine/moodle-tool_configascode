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
$string['apply_action_change'] = 'Replace';
$string['apply_action_create'] = 'Add';
$string['apply_action_forced'] = 'Forced';
$string['apply_action_invalid'] = 'Value not accepted';
$string['apply_action_keep'] = 'Keep';
$string['apply_action_same'] = 'Already set';
$string['apply_action_unknown'] = 'Not a setting here';
$string['apply_action_unsupported'] = 'Cannot be initial';
$string['apply_col_current'] = 'Current value';
$string['apply_col_initial'] = 'Initial value';
$string['apply_col_result'] = 'What happens';
$string['apply_col_setting'] = 'Setting';
$string['apply_done'] = 'Settings written: {$a}';
$string['apply_environment'] = 'Environment: {$a}';
$string['apply_fullvalue'] = 'Full value';
$string['apply_group_skip'] = 'Not written ({$a})';
$string['apply_group_unchanged'] = 'Unchanged ({$a})';
$string['apply_group_write'] = 'Will be written ({$a})';
$string['apply_initial_dashboard_task'] = 'Apply the initial Dashboard';
$string['apply_initial_plugins_task'] = 'Apply the initial plugin lists';
$string['apply_mode'] = 'What to apply';
$string['apply_mode_missing'] = 'Missing settings only';
$string['apply_mode_missing_dashboard'] = 'A default page is written only while it still holds core\'s own blocks.';
$string['apply_mode_missing_desc'] = 'Writes the initial value where a setting has none, and keeps saved values. As on its settings page, saving a setting may change related ones.';
$string['apply_mode_reset'] = 'Reset';
$string['apply_mode_reset_dashboard'] = 'Replaces every block of the default pages.';
$string['apply_mode_reset_desc'] = 'Writes every initial value, replacing what was saved since.';
$string['apply_nofiles'] = 'No initial settings are deployed for the environment {$a}.';
$string['apply_nothing'] = 'There is nothing to write in this mode.';
$string['apply_notkept'] = 'The setting stored another value';
$string['apply_pending'] = 'Settings that can be written only now: {$a}. Preview again, check them and write.';
$string['apply_preview'] = 'Show what will happen';
$string['apply_refusalintro'] = 'This node cannot apply the initial settings.';
$string['apply_rejected'] = 'These settings reported a problem:';
$string['apply_rejectedline'] = '{$a->name}: {$a->error}';
$string['apply_run'] = 'Write settings: {$a}';
$string['apply_savedthenfailed'] = 'The value was saved, but an error followed: {$a}';
$string['apply_unreadheading'] = 'Lines of the initial files that are not applied:';
$string['apply_unreadhelp'] = 'A line is left out when it is not a plain value, or when it names a setting that cannot be exported: a secret, a path, a theme, a bootstrap setting or a setting of this plugin.';
$string['apply_unreadline'] = '{$a->file}, line {$a->line}: {$a->name}';
$string['apply_unreadstatement'] = '{$a->file}, line {$a->line}';
$string['apply_value_empty'] = '(empty)';
$string['apply_value_hidden'] = 'Not shown (looks like a secret)';
$string['apply_value_none'] = 'Not set';
$string['applyinitial'] = 'Apply initial settings';
$string['applyinitial_intro'] = 'Core reads the initial files only for settings without a value, as at install. Here you apply them to this site, from the files of this node\'s environment. Check the table, then write.';
$string['applyrefused'] = 'The initial settings were not applied. {$a}';
$string['applyrefused_changed'] = 'The initial settings were not applied: they are no longer what the preview showed. Check the table again.';
$string['applyrefused_mode'] = 'Choose what to apply: missing settings only, or reset.';
$string['applyrefused_resetusers'] = 'Every user\'s own Dashboard is reset only with the initial Dashboard in reset mode.';
$string['applyrefused_unreadfile'] = '{$a} could not be read, so nothing can be applied.';
$string['applyrefused_unreadstatement'] = '{$a->file}, line {$a->line}, holds a statement that cannot be followed without running it, and it may change any setting.';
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
$string['cli_applyinitial_dryrun'] = 'Nothing was written. Run again with --run to apply.';
$string['cli_applyinitial_help'] = 'Apply the initial settings of this node\'s environment to the installed site.

Without --run, prints what would happen and writes nothing.

Options:
--mode=missing  Write only the settings that have no value (default).
--mode=reset    Write every setting the initial files declare.
--dashboard     Apply the initial Dashboard file (<environment>.dashboard.php) instead of the settings. With
                --mode=missing a default page is written only while it still holds core\'s own blocks; with
                --mode=reset every page of the file that differs is replaced.
--reset-users   Only with --dashboard and --mode=reset: after the default Dashboard is written, reset every user\'s own
                Dashboard, as "Reset Dashboard for all users" does. It cannot be undone.
--run           Apply.
-h, --help      Print this help.

Examples:
$ sudo -u www-data env ENV=prod php admin/tool/configascode/cli/applyinitial.php --mode=reset
$ sudo -u www-data env ENV=prod php admin/tool/configascode/cli/applyinitial.php --dashboard --mode=reset --reset-users';
$string['cli_applyinitial_resetusers'] = '--reset-users needs --dashboard and --mode=reset.';
$string['cli_convertpresets_heading'] = 'Convert a site admin preset into a Configuration as Code policy file';
$string['dashboard_action_create'] = 'Write the file\'s blocks (the page still holds core\'s own)';
$string['dashboard_action_keep'] = 'Keep: the page was edited. Choose reset to replace it.';
$string['dashboard_action_nopage'] = 'Not written: this site has no such page';
$string['dashboard_action_replace'] = 'Replace';
$string['dashboard_action_same'] = 'Already set';
$string['dashboard_after'] = 'After';
$string['dashboard_badge_create'] = 'Write';
$string['dashboard_badge_keep'] = 'Keep';
$string['dashboard_badge_nopage'] = 'Not written';
$string['dashboard_badge_replace'] = 'Replace';
$string['dashboard_blockadded'] = '{$a} (new)';
$string['dashboard_blockhidden'] = '{$a} (hidden)';
$string['dashboard_blockmoved'] = '{$a} (moved)';
$string['dashboard_blockremoved'] = '{$a} (removed)';
$string['dashboard_chipskipped'] = '{$a->title}: {$a->reason}, skipped';
$string['dashboard_col_infile'] = 'In the file';
$string['dashboard_col_now'] = 'Now';
$string['dashboard_col_page'] = 'Page';
$string['dashboard_col_result'] = 'What happens';
$string['dashboard_confirm_body'] = 'The default Dashboard is replaced, and then the Dashboard of each of the {$a} users who changed theirs is deleted. They lose the blocks they added and start again from the new default page.';
$string['dashboard_confirm_continue'] = 'Replace and reset {$a} Dashboards';
$string['dashboard_confirm_title'] = 'Reset {$a} Dashboards?';
$string['dashboard_confirm_undo'] = 'This cannot be undone.';
$string['dashboard_done'] = 'Default pages replaced: {$a->pages}. Dashboards reset: {$a->users}.';
$string['dashboard_dryrun'] = 'Nothing was written. Run again with --run to write the default pages: {$a}.';
$string['dashboard_emptypage'] = 'no blocks';
$string['dashboard_heading'] = 'Default Dashboard and My courses page';
$string['dashboard_infile'] = 'Blocks: {$a}';
$string['dashboard_intro'] = 'From {$a}. Users who never changed their Dashboard see the new blocks at once; users who did keep their own until their Dashboard is reset.';
$string['dashboard_legend_added'] = 'Added';
$string['dashboard_legend_moved'] = 'Moved';
$string['dashboard_legend_removed'] = 'Removed';
$string['dashboard_legend_rewrite'] = 'Every block is written again, so a block that stays loses what was set on it here and takes the file\'s settings.';
$string['dashboard_markerfile'] = '[File to upload: {$a}]';
$string['dashboard_markerimage'] = '[Image to upload: {$a}]';
$string['dashboard_markers'] = 'to do: {$a->title} holds {$a->count} upload marker(s); upload each file by hand where its marker is: {$a->markers}';
$string['dashboard_markersafter'] = 'After the replace, {$a->title} shows {$a->markers}: edit the block and upload each file where its marker is.';
$string['dashboard_markersdone'] = '{$a->title} shows {$a->markers}: edit the block and upload each file where its marker is.';
$string['dashboard_markerunnamed'] = 'unnamed file';
$string['dashboard_nofile'] = '{$a} is not deployed: there is no initial Dashboard to apply.';
$string['dashboard_note_keep'] = 'The page was edited. Choose Reset to replace it.';
$string['dashboard_note_nopage'] = 'This site has no such page.';
$string['dashboard_note_same'] = 'The page holds the file\'s blocks: nothing to write.';
$string['dashboard_nothing'] = 'There is nothing to write in this mode.';
$string['dashboard_now'] = 'Now';
$string['dashboard_now_core'] = 'Core\'s own: {$a} blocks';
$string['dashboard_now_edited'] = 'Edited since install: {$a} blocks';
$string['dashboard_page_courses'] = 'My courses';
$string['dashboard_page_default'] = 'Default Dashboard';
$string['dashboard_pageline'] = '{$a->name} ({$a->page}): {$a->action}';
$string['dashboard_refusalintro'] = 'This node cannot apply the default pages.';
$string['dashboard_region'] = '{$a->name} ({$a->region})';
$string['dashboard_region_content'] = 'Content';
$string['dashboard_region_shownin'] = '{$a->name}, stored as {$a->region}';
$string['dashboard_removed'] = 'removed: {$a}';
$string['dashboard_resetusers'] = 'Also reset every user\'s own Dashboard';
$string['dashboard_resetusers_desc'] = '{$a} users changed their Dashboard. Their own blocks are deleted and they start again from the default page. The same as "Reset Dashboard for all users" on the default Dashboard page. My courses has no per-user copies.';
$string['dashboard_review'] = 'review: {$a->title} holds markup the Dashboard shows as written; read it before applying: {$a->excerpt}';
$string['dashboard_run_missing'] = 'Write the default pages: {$a}';
$string['dashboard_run_reset'] = 'Replace the default pages: {$a}';
$string['dashboard_skip_config'] = 'its settings are not the ones its edit form stores';
$string['dashboard_skip_configsave'] = 'its settings are saved by its own code, which a file cannot feed';
$string['dashboard_skip_disabled'] = 'disabled on this site';
$string['dashboard_skip_multiple'] = 'only one fits on a page';
$string['dashboard_skip_notallowed'] = 'cannot be added to this page';
$string['dashboard_skip_notinstalled'] = 'not installed on this site';
$string['dashboard_skip_records'] = 'it names records of a site (a feed, a course, a user), which cannot be applied from a file';
$string['dashboard_skip_secret'] = 'its settings hold a secret, which belongs in config.php';
$string['dashboard_skipped'] = 'skipped: {$a->title} (block_{$a->block}): {$a->reason}';
$string['dashboard_usercopies_kept'] = 'Users\' own Dashboards: kept ({$a} changed; --reset-users resets them)';
$string['dashboard_usercopies_reset'] = 'Users\' own Dashboards: {$a} reset after the default Dashboard is written';
$string['dashboardexport_badchoice'] = 'The choices sent name a page or a block that cannot be exported from this site. Load the blocks again.';
$string['dashboardexport_reason_config'] = 'Its settings hold values a file cannot carry.';
$string['dashboardexport_reason_configsave'] = 'Its settings are saved by its own code, which a file cannot feed.';
$string['dashboardexport_reason_files'] = 'It holds files of its own, which cannot travel.';
$string['dashboardexport_reason_notinstalled'] = 'Its code is not on this site.';
$string['dashboardexport_reason_records'] = 'Its settings name records of this site. Add the block and set it up again on the new site.';
$string['dashboardexport_reason_secret'] = 'Its settings hold a secret, which belongs in config.php and never in a file.';
$string['dashboardexport_reason_undecodable'] = 'Its stored settings cannot be read.';
$string['dashboardexport_unwritable'] = 'The Dashboard file could not be written from these blocks.';
$string['dashboardinitial_unread'] = 'Initial Dashboard not applied: {$a}';
$string['dashboardinitial_wait'] = 'Initial Dashboard not applied yet, tried again in an hour or once the environment is accepted: {$a}';
$string['dashboardrefused_resetusersnopage'] = '{$a} holds no default Dashboard this site has, so users\' own Dashboards are not reset to it.';
$string['dashboardrefused_unread'] = '{$a->file}, line {$a->line}, cannot be read: {$a->reason} No page is written.';
$string['dashboardunread_block'] = 'a block name is not one.';
$string['dashboardunread_config'] = 'a block\'s settings hold something the file cannot carry: only text, numbers, true, false, null, FORMAT_ constants and arrays two levels deep.';
$string['dashboardunread_duplicate'] = 'a page or region is written twice, or a key twice in one array.';
$string['dashboardunread_entry'] = 'an entry is not a block with \'block\', and optionally \'visible\' and \'config\'.';
$string['dashboardunread_file'] = 'the file is too large, a link out of the policy directory, or not readable.';
$string['dashboardunread_page'] = 'the page is neither __default nor __courses.';
$string['dashboardunread_pluginfile'] = 'a text names a file uploaded on another site (@@PLUGINFILE@@).';
$string['dashboardunread_region'] = 'the region name is not one core stores.';
$string['dashboardunread_statement'] = 'it is not a $dashboard assignment of the file\'s shape.';
$string['emptypresetfile'] = 'The preset XML file is empty: {$a}';
$string['enforce_plugin_allowlist_task'] = 'Enforce plugin allowlist';
$string['enforce_plugin_allowlist_task_enabled'] = 'Enable plugin allowlist enforcement task';
$string['enforce_plugin_allowlist_task_enabled_desc'] = 'When disabled, the scheduled task will skip plugin allowlist and denylist enforcement.';
$string['event_policy_exported'] = 'Policy exported';
$string['export_allsections'] = 'All sections';
$string['export_back'] = 'Back to the settings';
$string['export_badge_changed'] = 'Changed';
$string['export_badge_forcedcount'] = '{$a} forced';
$string['export_badge_incommon'] = 'In a common file';
$string['export_badge_initialcount'] = '{$a} initial';
$string['export_badge_review'] = 'Review';
$string['export_batch_forced'] = 'Mark as forced';
$string['export_batch_initial'] = 'Mark as initial';
$string['export_batch_leaveout'] = 'Leave out';
$string['export_category'] = 'Section';
$string['export_change'] = 'Change';
$string['export_choice_forced'] = 'Forced';
$string['export_choice_initial'] = 'Initial';
$string['export_choice_leaveout'] = 'Leave out';
$string['export_choicefilter'] = 'Choice';
$string['export_choicegroup'] = 'In the export: {$a}';
$string['export_choicesdropped'] = '{$a} of the choices sent could not be restored: their settings are not in the table, cannot be exported or cannot be marked that way. Check the table before previewing again.';
$string['export_choose'] = 'Choose settings';
$string['export_chooseblocks'] = 'Choose blocks';
$string['export_clearfilters'] = 'Clear the filters';
$string['export_clearselection'] = 'Clear selection';
$string['export_col_choice'] = 'In the export';
$string['export_col_default'] = 'Core default';
$string['export_col_setting'] = 'Setting';
$string['export_col_value'] = 'Value in the source';
$string['export_collapseall'] = 'Collapse all';
$string['export_compare_added'] = '{$a} added';
$string['export_compare_changed'] = '{$a} with another value';
$string['export_compare_removed'] = '{$a} removed';
$string['export_compareheading'] = 'Compared with what is deployed:';
$string['export_copy'] = 'Copy';
$string['export_counter_forced'] = 'Forced';
$string['export_counter_initial'] = 'Initial';
$string['export_counter_leaveout'] = 'Left out';
$string['export_counter_locked'] = 'Cannot be exported';
$string['export_dashboard_added'] = 'Not in the deployed file';
$string['export_dashboard_back'] = 'Back';
$string['export_dashboard_backtoblocks'] = 'Back to the blocks';
$string['export_dashboard_blockchoice'] = '{$a}: in the export or left out';
$string['export_dashboard_blockin'] = 'In the export';
$string['export_dashboard_blockleftout'] = '{$a->page}, {$a->title}: left out.';
$string['export_dashboard_blockname'] = '{$a->title} (block_{$a->block})';
$string['export_dashboard_blockout'] = 'Leave out';
$string['export_dashboard_cannot'] = 'cannot be exported. {$a}';
$string['export_dashboard_cannotbadge'] = 'Cannot be exported';
$string['export_dashboard_compare_added'] = '{$a} added';
$string['export_dashboard_compare_moved'] = '{$a} in another place';
$string['export_dashboard_compare_removed'] = '{$a} removed';
$string['export_dashboard_compared'] = 'Compared with the deployed {$a->file} ({$a->count} blocks): {$a->added} added, {$a->removed} removed, {$a->moved} in another place.';
$string['export_dashboard_compareline'] = '{$a->page}: {$a->blocks}';
$string['export_dashboard_coursesdesc'] = 'one page for everybody';
$string['export_dashboard_defaultdesc'] = 'default page, every user\'s starting point';
$string['export_dashboard_deploy'] = 'Save the file in the policy directory of the plugin on every web node, through the deployment that delivers the code. This page writes nothing on the server.';
$string['export_dashboard_hidden'] = 'Hidden';
$string['export_dashboard_leftoutsummary'] = 'Left out of the file by choice: {$a}';
$string['export_dashboard_markercount'] = 'Uploaded files replaced by markers: {$a}';
$string['export_dashboard_markersreplaced'] = '{$a->page}, {$a->title}: uploaded files replaced by markers in the text: {$a->count}. Upload them again on the new site where the markers are.';
$string['export_dashboard_markerwarning'] = '{$a->name} is uploaded to this block and cannot travel. The text is exported with {$a->marker} in its place: upload the file there on the new site.';
$string['export_dashboard_moved'] = 'In another place than in the file';
$string['export_dashboard_nofile'] = 'No {$a} is deployed yet: every block that can be exported starts in the export.';
$string['export_dashboard_nosettings'] = 'No settings of its own';
$string['export_dashboard_notexported'] = '{$a->page}, {$a->title}: not exported. {$a->reason}';
$string['export_dashboard_pagechoice'] = '{$a}: in the file or left out';
$string['export_dashboard_pagein'] = 'In the file';
$string['export_dashboard_pageleftout'] = '{$a}: left out of the file. Applying the file leaves this page as it is.';
$string['export_dashboard_pageout'] = 'Leave out the page';
$string['export_dashboard_pagesummary'] = '{$a->total} blocks · {$a->in} in the export · {$a->cannot} cannot be exported';
$string['export_dashboard_pagesummary_one'] = '1 block · {$a->in} in the export · {$a->cannot} cannot be exported';
$string['export_dashboard_preview'] = 'Preview the file';
$string['export_dashboard_removedsince'] = 'Removed since the file: {$a}. Listed in the preview.';
$string['export_dashboard_settings'] = 'Settings: {$a}';
$string['export_dashboard_textlimit'] = 'Text blocks are exported without their uploaded images and files. Each one is replaced in the text by a marker, such as {$a}. After the file is applied, edit the block on the new site and upload the file where the marker is.';
$string['export_dashboard_textmarkers'] = 'Markers in {$a->title}: {$a->count}.';
$string['export_dashboard_travelsummary'] = 'Blocks that do not travel whole: {$a}';
$string['export_dashboard_unread'] = 'The deployed {$a->file}, line {$a->line}, cannot be read: {$a->reason} The blocks are not compared with it.';
$string['export_dashboard_visible'] = 'Visible';
$string['export_dashboard_warning'] = 'Before you export: {$a} blocks do not travel whole.';
$string['export_dashboard_warningnone'] = 'Before you export';
$string['export_defaultsheading'] = 'Once per site, in local/defaults.php';
$string['export_defaultsintro'] = 'Core reads the initial file through these lines, which the site adds to its own local/defaults.php. The initial values then become the settings\' defaults: written when Moodle is installed and when a setting first appears, and shown as "Default" in the administration. A setting that already has a value keeps it: this plugin has no command yet that applies the initial values to a site that exists.';
$string['export_deploy'] = 'Save each file in the policy directory of the plugin on every web node, through the deployment that delivers the code. This page writes nothing on the server.';
$string['export_deployeddiffer'] = '{$a} values of the source differ from the files. The new files take the value of the source unless you keep the file\'s.';
$string['export_deployedloaded'] = 'Choices loaded from the deployed {$a->forced} ({$a->forcedcount}) and {$a->initial} ({$a->initialcount}).';
$string['export_done_forced'] = '{$a} marked forced.';
$string['export_done_initial'] = '{$a} marked initial.';
$string['export_done_leaveout'] = '{$a} left out.';
$string['export_done_loadfiles'] = 'Loaded the choices of the deployed files.';
$string['export_done_startempty'] = 'Started empty.';
$string['export_download'] = 'Download';
$string['export_environment'] = 'Environment';
$string['export_environment_help'] = 'The environment the files are for; it names them, policy/<environment>.php and policy/<environment>.initial.php.

* A name that starts with prod, stage, dev, local or default is saved under that name: "production" gives prod.php.
* Any other name of letters, digits, \'_\' and \'-\' is kept, lower-cased: "QA" gives qa.php, loaded by the nodes whose ENV is exactly that name.
* "common" is refused: every policy includes it.

**Example**: prod, to download prod.php and prod.initial.php for the production nodes.';
$string['export_expandall'] = 'Expand all';
$string['export_failed'] = 'The settings could not be converted: the preset is empty, is not valid XML or declares a document type, or the generated policy failed the safety check. Nothing was exported.';
$string['export_filter_any'] = 'Any choice';
$string['export_filter_differs'] = 'Differs from the files';
$string['export_filter_forced'] = 'Marked forced';
$string['export_filter_initial'] = 'Marked initial';
$string['export_filter_leaveout'] = 'Left out';
$string['export_filter_locked'] = 'Cannot be exported';
$string['export_filter_review'] = 'Asks for review';
$string['export_filter_selected'] = 'Selected rows';
$string['export_firstdifference'] = 'First difference, at character {$a}:';
$string['export_handwritten'] = 'Written in the deployed file; the new file will not have it.';
$string['export_heading'] = 'Export a policy';
$string['export_inbothfiles'] = 'In both {$a->forced} and {$a->initial}: the new files keep only one.';
$string['export_incommon_help'] = 'Declared in a common file. A setting left out keeps the common file\'s value. A disabled plugin stays disabled when left out only while the new file lists no disabled plugin: its list replaces the common one.';
$string['export_infile'] = 'In {$a->file}:';
$string['export_intro'] = 'Converts the settings of this site, or a site admin preset, into Configuration as Code files, setting by setting: a forced policy, locked in the administration, and an initial file, whose values become editable defaults. Secrets, settings that name a file or program on the server, uploaded files, this plugin\'s own settings and the settings of themes other than Boost are left out.';
$string['export_invalidchoice'] = 'The choices sent are not valid for this table. Nothing was exported.';
$string['export_invalidenvironment'] = 'Enter an environment name of letters, digits, \'_\' and \'-\', such as prod, stage or qa, or "default". "common" is shared by every environment and cannot be exported.';
$string['export_keep'] = 'Keep this';
$string['export_keepall'] = 'Keep all the file values';
$string['export_keptall'] = 'Keeping the file value of {$a} settings.';
$string['export_kind_dashboard'] = 'Initial Dashboard';
$string['export_kind_forced'] = 'Forced';
$string['export_kind_initial'] = 'Initial';
$string['export_leftoutsummary'] = '{$a} settings or sections of the source cannot be exported';
$string['export_loadfiles'] = 'Load their choices';
$string['export_loading'] = 'Loading the settings…';
$string['export_lostbothline'] = 'Line {$a->line}: {$a->name} is also in {$a->file}; the new files keep only one of the two';
$string['export_losthandwrittenline'] = 'Line {$a->line}: {$a->name} (the export writes no initial allowlist: copy its block by hand)';
$string['export_lostrefused'] = 'In the deployed {$a}: the new files will not have it.';
$string['export_lostrefusedline'] = 'Line {$a->line}: {$a->name} (the value in the source cannot be exported)';
$string['export_lostunsupportedline'] = 'Line {$a->line}: {$a->name} (core cannot take this setting as an initial value)';
$string['export_newtab'] = 'Opens in a new tab';
$string['export_nodeployed'] = 'No policy file declares anything for {$a} yet, so every setting starts left out.';
$string['export_nomatch'] = 'No setting matches these filters.';
$string['export_nopreset'] = 'Choose one of the presets of this site.';
$string['export_nosource'] = 'Choose where the settings come from.';
$string['export_notgenerated_forced'] = 'Nothing is marked forced, so this file is not generated.';
$string['export_notgenerated_initial'] = 'Nothing is marked initial, so this file is not generated.';
$string['export_opensetting'] = 'Open the setting';
$string['export_plugin_disabled'] = 'Disabled';
$string['export_plugin_enabled'] = 'Enabled';
$string['export_plugin_noinitial'] = 'A plugin\'s on/off state has no initial form yet';
$string['export_preset'] = 'Preset';
$string['export_presetfile'] = 'Preset file';
$string['export_previewfiles'] = 'Preview the files';
$string['export_refusal_bootstrap'] = 'Not shown: config.php owns this setting.';
$string['export_refusal_ownplugin'] = 'Not shown: this plugin\'s own setting. Set it by hand in the policy.';
$string['export_refusal_path'] = 'Not shown: names a file or program on the server. Set it in config.php.';
$string['export_refusal_pluginname'] = 'Not shown: not a valid plugin name.';
$string['export_refusal_secret'] = 'Not shown: holds a secret. Keep it in config.php.';
$string['export_refusal_settingname'] = 'Not shown: not a valid setting name.';
$string['export_refusal_storedfile'] = 'Not shown: holds an uploaded file, which a policy cannot carry. Upload it on each site.';
$string['export_refusal_theme'] = 'Not shown: a theme other than Boost.';
$string['export_refusedsetting'] = 'A setting that cannot be exported was chosen: it holds a secret, names a file or program on the server, holds an uploaded file or belongs to config.php, this plugin or a theme other than Boost. Nothing was exported.';
$string['export_replacescommon'] = 'Line {$a->line} of common.php sets {$a->name} in a way this page cannot read; the list of disabled plugins in the new forced file replaces it.';
$string['export_review_access'] = 'Kept in the file; it opens or closes a way into the site.';
$string['export_review_markup'] = 'Kept in the file; it puts markup on every page.';
$string['export_review_outbound'] = 'Kept in the file; it makes the site call another server.';
$string['export_reviewheading'] = 'Review before deploying:';
$string['export_search'] = 'Search settings';
$string['export_search_placeholder'] = 'Search by name, plugin or section';
$string['export_section_fileonly'] = 'Only in the deployed files';
$string['export_section_notintree'] = 'Not in the administration of this site';
$string['export_section_plugins'] = 'Disabled plugins';
$string['export_sectioncounts'] = '{$a->listed} of {$a->total} listed';
$string['export_selectall'] = 'Select every listed setting';
$string['export_selected'] = '{$a} selected';
$string['export_selectedhidden'] = '({$a} not listed now)';
$string['export_selecthint'] = 'Select rows to change them together';
$string['export_selectrow'] = 'Select {$a}';
$string['export_selectsection'] = 'Select the listed settings of {$a}';
$string['export_setting_noinitial'] = 'Core cannot take this setting as an initial value';
$string['export_showdiffers'] = 'Show them';
$string['export_shown'] = '{$a->listed} of {$a->total} settings listed';
$string['export_showselected'] = 'Show selected';
$string['export_skipped'] = '{$a} skipped: they can only be forced or left out.';
$string['export_source'] = 'Source';
$string['export_source_dashboard'] = 'The default Dashboard and My courses page';
$string['export_source_dashboard_desc'] = 'The blocks every new user starts with. They become the environment\'s file, such as prod.dashboard.php, applied when a site is installed and by "Apply initial settings".';
$string['export_source_help'] = 'Which settings become the policy.

* **The current settings of this site**: every setting of the site administration as it is now, and which plugins are enabled or disabled.
* **A preset of this site**: one of the presets listed on the "Site admin presets" page. The presets that come with Moodle ("Starter" and "Full") hold only a few settings.
* **An uploaded preset file**: an XML file exported from "Site admin presets" on this site or another one.
* **The default Dashboard and My courses page**: the blocks of the two default pages, chosen block by block, as the environment\'s file, such as prod.dashboard.php, instead of the settings.

When to use each one:

* To copy this site\'s configuration to another environment, choose **The current settings of this site**.
* To apply a curated set of settings, keep it as a preset on the "Site admin presets" page and choose **A preset of this site**.
* To bring the settings of another site, export its preset there and choose **An uploaded preset file**.
* To give every new site the same Dashboard, choose **The default Dashboard and My courses page**.

**Example**: the current settings of the staging site, exported as prod.php.

A forced policy locks every setting it holds in the administration, so a policy of every setting of the site leaves none editable: remove from the file the settings administrators should keep changing.';
$string['export_source_preset'] = 'A preset of this site';
$string['export_source_site'] = 'The current settings of this site';
$string['export_source_upload'] = 'An uploaded preset file';
$string['export_sourcesummary'] = '{$a->source} · environment {$a->environment}';
$string['export_startedempty'] = 'Started empty. The deployed files for {$a} are ignored.';
$string['export_startempty'] = 'Start empty';
$string['export_step_blocks'] = 'Blocks';
$string['export_step_preview'] = 'Preview';
$string['export_step_settings'] = 'Settings';
$string['export_step_source'] = 'Source';
$string['export_tableintro'] = 'Initial is an editable default, written to {$a->initial}. Forced is locked, written to {$a->forced}. A row you leave out goes into neither file.';
$string['export_themesleftout'] = 'Not in this export: the settings of the other themes on this site ({$a}). Move them with the theme\'s own export, where it has one.';
$string['export_toolarge'] = 'The preset file is larger than {$a}.';
$string['export_totals'] = '{$a->initial} initial, {$a->forced} forced';
$string['export_undo'] = 'Undo';
$string['export_unknownsetting'] = 'A setting that is not in the table was chosen. Nothing was exported.';
$string['export_unreadfile'] = 'The whole file could not be read: it is too large, or not a file of the policy directory.';
$string['export_unreadheading'] = '{$a->count} lines of the deployed {$a->file} will not be in the new file. Copy them by hand before deploying:';
$string['export_unreadline'] = 'Line {$a->line}: {$a->name} (value not shown)';
$string['export_unreadstatement'] = 'Line {$a}: a statement this page cannot write again';
$string['export_uploadgone'] = 'The uploaded preset file is no longer available: uploads are kept for a few days only. Upload it again.';
$string['export_value_empty'] = 'Empty';
$string['export_value_notinsource'] = 'Not in the source';
$string['export_value_notshown'] = 'Not shown';
$string['export_value_size'] = '{$a->length} characters';
$string['export_value_sizelines'] = '{$a->length} characters, {$a->lines} lines';
$string['export_value_unknown'] = 'Unknown';
$string['export_view'] = 'Which settings to list';
$string['export_view_all'] = 'All settings';
$string['export_view_changed'] = 'Changed or marked';
$string['export_wholeinpreview'] = 'whole value in the preview';
$string['initialpluginsunread'] = 'The initial plugin list {$a->list} of {$a->file} is not applied: line {$a->line} cannot be read (0 is the whole file).';
$string['initialpluginswait'] = 'Initial plugin lists not applied yet, tried again in an hour or once the environment is accepted: {$a}';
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
