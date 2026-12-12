# Fork ledger: uaiblaine/moodle-tool_configascode

This repository is a fork of
[martinholden/moodle-tool_configascode](https://github.com/martinholden/moodle-tool_configascode). It
supports **Moodle 5.3 only** (PHP 8.3+). This file is the contract that lets every upstream release be
merged without losing the fork's changes: each one is listed with the files it touches, why it exists
and where it stands upstream. Read it before every sync, and update it in the same pull request as
any change to a file upstream owns.

## Branches

| Branch | Role |
|---|---|
| `MOODLE_503_STABLE` | Fork default branch and develop branch, Moodle 5.3 only. When Moodle 5.4 ships, `MOODLE_504_STABLE` branches from it and this one stays as the 5.3 maintenance line. |
| `main` | **Mirror** of `upstream/main`. Fast-forward only, never a fork commit: it shows the merge base of every sync on GitHub. |
| `sync/upstream-YYYY-MM-DD` | One per sync; becomes the pull request into `MOODLE_503_STABLE`. |

## Sync procedure

```sh
git -C ~/dev/moodle-tool_configascode fetch upstream
git -C ~/dev/moodle-tool_configascode push origin upstream/main:main   # mirror, fast-forward
git -C ~/dev/moodle-tool_configascode switch -c sync/upstream-$(date +%F) MOODLE_503_STABLE
git -C ~/dev/moodle-tool_configascode merge --no-ff upstream/main
```

1. **Merge, never rebase or squash** upstream: the merge keeps upstream's commits as ancestors, so the
   next sync conflicts only on what is new.
2. Resolve each conflict against the patch table below. A patch upstream has superseded leaves the
   table in the same merge, naming the upstream commit that replaced it.
3. Conflicts that always resolve the same way:
   - `version.php`: keep the fork's file, set `$plugin->version` to the merge day's `YYYYMMDD00` (or the
     next counter) and `$plugin->release` to `'<upstream version merged>+uai.<N>'`. `requires` and
     `supported` stay the fork's. The number must stay at or above the highest savepoint in
     `db/upgrade.php`: upstream numbers its steps by date as well, and a savepoint above the plugin
     version fails the upgrade.
   - `.github/workflows/`: keep the fork's `ci.yml` and `moodle-release.yml`; upstream's
     `moodle-ci.yml` and `moodle-onrelease.yml` stay deleted (they run a 4.5 to 5.3 matrix and
     generate the changelog from pull requests).
   - `CHANGELOG.md`: keep the fork's form; upstream's is generated from its releases. Add a short line
     to the "Upstream history" list for each upstream release merged.
   - `lang/en/tool_configascode.php`: keep the sentence-case wording (P5), take every new key, and add
     it to `lang/pt_br` in the same merge.
   - `LICENSE`: upstream's file is `LICENSE.txt`; keep the fork's rename.
   - `tests/*_test.php`: keep the attributes (P7); a new upstream test with docblock tags gets the same
     conversion in the merge.
4. Run the gate of the change's tier (fleet `CLAUDE.md` section 4) on the merge result; a sync that
   touches PHP is tier 3: `mdl ci moodle-tool_configascode --matrix`.

## Fork patches

Status: **fork** = fork only; **pending** = upstream has an open pull request covering it;
**dropped** = superseded upstream, kept here one sync for reference.

| # | Patch | Files upstream also owns | Status |
|---|---|---|---|
| P1 | Moodle 5.3 only: `requires = 2026100500`, `supported = [503, 503]`, date-based fork version and `+uai.N` release | `version.php` | fork |
| P2 | Fleet CI: one job for Moodle 5.3 (reusable workflow, `permissions: contents: read`) and `moodle-release.yml`; upstream's `moodle-ci.yml`, `moodle-onrelease.yml`, `phpunit-9.xml`, `phpunit-11.xml` and `tests/README_PHPUNIT.md` deleted (core's PHPUnit configuration runs the suite) | `.github/workflows/`, `phpunit-*.xml`, `tests/README_PHPUNIT.md` | fork |
| P3 | Comment audit in the fleet's own mode: comments say what the code does not; no behaviour change | `applypolicy.php`, `lib.php`, `classes/`, `cli/`, `db/upgrade.php`, `policy/*.php`, `templates/configascode_check.mustache`, `tests/` | fork |
| P4 | Repository files: `LICENSE.txt` renamed `LICENSE`, `COPYING.txt` added, `.gitattributes` (release hygiene, `lang/pt_br` export-ignored), `.gitignore`, `CHANGELOG.md` rewritten in the fork form, one line at the top of `CONTRIBUTING.md` pointing here | `LICENSE.txt`, `.gitattributes`, `.gitignore`, `CHANGELOG.md`, `CONTRIBUTING.md` | fork |
| P5 | English strings in sentence case (fleet lang rule): `checkconfigascode_normalisedenvironment`, `checkconfigascode_policyfileexists`, `checkconfigascode_synclogsurl`, `checkconfigascode_testingenvironment`, `policy:default`, `policy:istesting`, `policy:notfound`, `policy:ok`; the test that read the literal testing-environment label follows | `lang/en/tool_configascode.php`, `tests/check/configascode_check_test.php` | fork |
| P6 | `lang/pt_br/tool_configascode.php` in lockstep with `lang/en` (export-ignored from the package) | none (fork-only file) | fork |
| P7 | Test metadata as PHPUnit attributes (`CoversClass`, `CoversFunction`, `CoversNothing`, `DataProvider`, `Group`) instead of docblock tags (5.3 only, so no moodle-cs 4.5 leg to warn); `plugin_allowlist_test.php` loads the fixture it uses | `tests/*_test.php`, `tests/*/*_test.php` | fork |
| P8 | `tests/marketplace_readiness_test.php` from the fleet template (directory requirements) | none (fork-only file) | fork |
| P9 | README: Moodle 5.3 only (the install block for Moodle before 5.1 and the 4.5 documentation links dropped), "This fork" section | `README.md` | fork |

| P10 | Synchronisation scope (audit S1, S2, S8): `tool_configascode_apply_policy()` records what the policy include declared in `classes/local/declared_policy.php`; the sync hashes and writes only that, skips secret-looking names, masks sensitive ones in `config_log` and logs the old value read from the table | `lib.php`, `classes/policy_sync.php`, `tests/policy_sync_db_test.php`, `tests/lib_test.php`, `tests/policy_test.php` | fork |
| P11 | Cluster-safe synchronisation (audit S3, S9): bootstrap, fallback and environment refusals, core lock, `configenv`, `accept_environment()` and `cli/acceptenvironment.php`, status check states, `helper::bootstrap_included()` and `helper::is_fallback_environment()`; the task gets a seam for its synchronisation class; the in-transaction re-check and the `testable_policy_sync_tx_match` fixture are gone | `applypolicy.php`, `classes/helper.php`, `classes/policy_sync.php`, `classes/check/configascode_check.php`, `classes/task/sync_policy_task.php`, `templates/configascode_check.mustache`, `tests/check/*`, `tests/fixtures/testable_configascode_check.php`, `tests/task/sync_policy_task_db_test.php` | fork |
| P12 | Generated policy files (audit S4, S5, S10): neutral header, cleaned base name, `var_export()` for every value, name patterns, bootstrap keys refused, token check, atomic 0640 write, `--env=common` refused, CLI heading as a lang string | `classes/presetshelper.php`, `classes/preset_converter.php`, `cli/convertpresets.php`, `tests/presetshelper_test.php`, `tests/preset_converter_test.php`, `tests/fixtures/testable_presetshelper_exposed.php` | fork |
| P13 | Allowlist states per plugin type and protections (audit S6, S7): filters, repositories and log stores switched with their own states; `auth_manual`, `auth_nologin`, administrators' authentication plugins, enabled log stores and this plugin never disabled; `auth_*` and `webservice_*` refused; the redundant installed check removed | `classes/plugin_allowlist.php`, `tests/plugin_allowlist_test.php`, `tests/plugin_allowlist_db_test.php` | fork |
| P14 | Comment-audit code findings: tests that could not fail made able to (logger, rollback, repeat calls, constructors, bootstrap seam, privacy compliance), misnamed tests renamed, `format_string_literal()` and the `$forcewritefailure` seam removed, duplicated GPL paragraph removed from `helper.php` and `policy_sync.php`, scoped `phpcs:disable` in `applypolicy.php`, stale PHPMD suppression removed, "Lockdown" names replaced (template CSS class `tool_configascode-check`, test temp directory, testing policy docblock) | `classes/helper.php`, `classes/policy_sync.php`, `applypolicy.php`, `lib.php`, `templates/configascode_check.mustache`, `tests/`, `tests/fixtures/testingpolicy.php` | fork |
| P15 | `db/hooks.php` (empty) and `db/uninstall.php` (core's `uninstall_plugin()` already removes the plugin's settings) deleted | `db/hooks.php`, `db/uninstall.php` | fork |
| P16 | Lang strings of P10-P14 (CLI, refusals, check states), `policy:notfound` and `policy:bootstrapmissing` reworded to say the synchronisation writes nothing; README "This fork" and "How it works" describe the new behaviour; version 2026120101 | `lang/en/tool_configascode.php`, `README.md`, `version.php`, `tests/coverage.php` | fork |
| P17 | Adversarial-read fixes (secure-by-design 2026-12-01, second round): the first synchronisation no longer records `configenv` (only `accept_environment()` does; `syncrefused_unaccepted`, `policy:environmentnotaccepted`); allowlist token check (`ALLOWED_TOKENS`, `ALLOWED_VARIABLES`, `ALLOWED_CHARACTERS`); converter temporary file under umask 0137 with the replaced file's mode and group and a CLI warning; last-factor guard for `tool_mfa`; key-style secret names; exact `default` fallback exemption; bootstrap keys moved to `helper::BOOTSTRAP_KEYS` with the login and code keys added, refused by the converter and the sync; `declared_policy::record()` keeps the first record and counts the ignored ones; gates g44-g65 | `classes/policy_sync.php`, `classes/helper.php`, `classes/presetshelper.php`, `classes/preset_converter.php`, `classes/plugin_allowlist.php`, `classes/local/declared_policy.php`, `classes/check/configascode_check.php`, `cli/convertpresets.php`, `lang/*/tool_configascode.php`, `README.md`, `tests/`, `mutations/` | fork |
| P18 | External audit of 2026-12-01 (A1, A2, M1-M4, B1-B3): one environment decision (`policy_sync::environment_refusal_reason()`) for the synchronisation and the allowlist task when either list is forced; converter refuses path settings (admin tree, name fallback), the `tool_configascode` section and secrets, lists risky core settings for review; `helper::is_bootstrap_name()` and three new bootstrap keys; `declared_policy` keeps only plugin-name keys and records whether `ENV` was set; `write_config_value()` refuses an empty plugin name; direct-request guards in `applypolicy.php` and every policy; factor state, `factor_*` refused, weight-based MFA guard, suspended administrators skipped; byte-wise list parsing; `--expected-env`; `common` is the default policy; converter `--env` fallback refused and mode masked with 0664; secret-shaped values; check never lowers an error and reads the rows; Behat detection before `lib/setup.php`; C1 and bidirectional controls stripped; denylist skipped types counted and handled types not counted twice; `factor_aware_plugin_allowlist` fixture removed; follow-ups of the adversarial read: path decision is class OR name (clamav socket, solr TLS files), default `sensiblesettings` fallback, review of outbound plugin settings, wider secret URL shape, MFA guard documented as site-wide, plugin-key `D` modifier, resolved environment in the `--expected-env` refusal, hand-written policy guard note; gates g66-g122. Declined: B1.3, B1.4 (refuted), B3.5, B3.7 (fleet rules) | `applypolicy.php`, `lib.php`, `policy/*.php`, `classes/`, `cli/`, `lang/*/tool_configascode.php`, `README.md`, `version.php`, `tests/`, `mutations/` | fork |
| P19 | Second external audit (2026-12-02; N1, R1, R2): converter leaves out password-class settings, secret-shaped values and wider secret names (`pwd`, `api_key`, `private_key`, `encryption`/`signing`/`access`/`auth` keys, `jwt`, `hmac`, `credential`, `bearer`, `dsn`), lists access settings for review, lower-cases the class map; linear secret-value pattern with digit labels and fail-closed matching; Behat detection reads `behat_parallel_run`. Declined (core parity): N1's path boundary, `HTTP_HOST` port, host case, constant values | `classes/presetshelper.php`, `classes/policy_sync.php`, `classes/helper.php`, `README.md`, `version.php`, `tests/`, `mutations/` | fork |
| P20 | Export page (fork feature, 2026-12-10): `export.php`, `classes/local/policy_export.php`, `classes/form/export_form.php`, `classes/event/policy_exported.php`, `templates/export_preview.mustache`; sources: current site settings, stored preset, uploaded XML; settings page moved into a `tool_configascode_category` admin category beside it; the converter refuses a preset with a document type (bytes and parsed document) and its generated docblock no longer names the CLI | `settings.php`, `classes/presetshelper.php`, `tests/preset_converter_test.php`, `lang/en/tool_configascode.php`, `README.md`, `version.php`, `tests/coverage.php` | fork |
| P21 | Export table (fork feature, 2026-12-11): one classification `presetshelper::classify()` for the converter, the renderers, the reader and the table, with refusal and review codes; theme settings other than `theme_boost` and uploaded-file settings refused; `render_forced_policy()` and `render_initial_policy()` (a token allowlist of its own); initial layer `policy/<env>.initial.php` and `common.initial.php` in core's `local/defaults.php` format, loaded by `applydefaults.php` and `tool_configascode_apply_defaults()` (never under PHPUnit or Behat), `helper::INITIAL_SUFFIX`; static reader of the deployed files `classes/local/policy_reader.php` and the table and builder `classes/local/export_table.php`; `policy_export::source_file()`; name patterns gain the `D` modifier; gates G133-G181; the export page becomes three steps (source form, table, preview of both files with a download per file), every step a POST that reads the source again (`classes/local/export_request.php`, `classes/local/export_page.php`, `amd/src/export_table.js`, `styles.css`, `templates/export_*.mustache`); version 2026121002 | `classes/presetshelper.php`, `classes/helper.php`, `lib.php`, `classes/local/policy_export.php`, `lang/*/tool_configascode.php`, `README.md`, `version.php`, `tests/coverage.php`, `tests/policy_file_guard_test.php`, `mutations/`; fork-only: `applydefaults.php`, `policy/*.initial.php`, `classes/local/policy_reader.php`, `classes/local/export_table.php`, new tests and fixtures | fork |
| P22 | Applying the initial settings (fork feature, 2026-12-11): `applyinitial.php`, `cli/applyinitial.php`, `classes/local/initial_apply.php`, `initial_apply_page.php`, `initial_value.php`; initial files hold arrays where core reads arrays (reader, renderer token allowlist and export table); `policy_sync::get_sync_lock()` public | `classes/presetshelper.php`, `classes/policy_sync.php`, `settings.php`, `lang/en/tool_configascode.php`, `version.php`, `README.md`, `tests/initial_defaults_test.php` | fork |
| P23 | A time of day keeps its minutes: `classified_entries()` adds the minutes from the attribute of the hour's element, named by the admin tree; the export table lists them as a row that is never initial; the current-site export writes the stored minutes; gates G241-G245; version 2026121101 | `classes/presetshelper.php`, `README.md`, `version.php` | fork |
| P24 | A setting keeps its flags and minutes through one list, `classes/local/companion_settings.php` (reads `\core_admin\setting::$flags` by reflection, core has no public list): `classified_entries()` adds each one from the attribute of the setting's element; the export table lists them as rows that are never initial; the current-site export reads them from the table, the ones core's preset reader leaves out included; gates G246-G250; version 2026121102 | `classes/presetshelper.php`, `README.md`, `version.php`; fork-only: `classes/local/companion_settings.php`, its test | fork |
| P25 | Initial plugin lists (fork feature, 2026-12-11; design decision 3): `$initialallowlist` and `$initialdenylist` in the initial files, read by `policy_reader`, combined by `classes/local/initial_plugin_lists.php` and applied once by the adhoc task `apply_initial_plugins_task` that `db/install.php` queues on a site's install; `plugin_allowlist::enforce()` split into `apply_lists()`, the one engine of both layers; the export page's plugin rows take Initial (initial denylist block, renderer token allowlist extended for `$initialdenylist`); stub comments; `policy_sync::accept_environment()` brings a waiting run forward; the export lists a deployed initial allowlist among the lines to copy by hand; gates G251-G274 (no G268), G157 retired (plugin rows take Initial now), and G139, G140, G172, G174, G177, G178, G180 and G219 re-pointed at the moved lines; version 2026121103 | `classes/plugin_allowlist.php`, `db/install.php`, `classes/presetshelper.php`, `classes/policy_sync.php`, `lang/en/tool_configascode.php`, `README.md`, `CHANGELOG.md`, `version.php`; fork-only: `classes/local/initial_plugin_lists.php`, `classes/task/apply_initial_plugins_task.php`, `policy/*.initial.php`, `classes/local/policy_reader.php`, `classes/local/export_table.php`, `classes/local/export_page.php`, `lang/pt_br/tool_configascode.php`, `docs/`, `mutations/`, new and extended fork tests, one fixture | fork |
| P26 | Initial values written as text (2026-12-11): `classes/local/custom_defaults.php`, an `ArrayAccess` object `settings.php` puts in place of the tree's `custom_defaults`, gives a value the array its setting takes when core reads it; the apply page's `astext` note and `apply_astext` string removed; gates G275-G283; version 2026121104 | `settings.php`, `classes/local/initial_apply.php`, `classes/local/initial_apply_page.php`, `lang/en/tool_configascode.php`, `README.md`, `version.php`; fork-only: `classes/local/custom_defaults.php`, its test | fork |
| P27 | The export table lists a setting and its flags together (2026-12-12): a companion row carries `owner`, the key of its setting's row in the same section (`classes/local/export_table.php`); "Changed or marked" lists the two when either is changed or marked, the flag set in under its setting (`amd/src/export_table.js`, `templates/export_table_rows.mustache`, `styles.css`); gates G284-G285 and a Behat scenario; version 2026121105 | `README.md`, `version.php`; fork-only: `styles.css`, the export table's class, module, template, tests and feature | fork |

Files only the fork has (no conflict possible): `FORK.md`, `CLAUDE.md`, `COPYING.txt`, `phpcs.xml`,
`.phpcsignore`, `.moodle-plugin-ci.yml`, `.github/workflows/ci.yml`,
`.github/workflows/moodle-release.yml`, `lang/pt_br/`, `tests/marketplace_readiness_test.php`,
`classes/local/declared_policy.php`, `cli/acceptenvironment.php`, `mutations/`,
`tests/policy_sync_guards_db_test.php`, `tests/plugin_allowlist_states_db_test.php`,
`tests/preset_policy_safety_test.php`, `tests/local/declared_policy_test.php`,
`tests/fixtures/testable_policy_sync.php`, `tests/fixtures/recording_transaction.php`,
`tests/fixtures/refusing_lock_factory.php`, `tests/fixtures/testable_presetshelper_unsafe.php`,
`tests/fixtures/testable_presetshelper_tree.php`, `tests/policy_file_guard_test.php`,
`tests/preset_path_settings_db_test.php`, `export.php`, `classes/local/policy_export.php`,
`classes/form/export_form.php`, `classes/event/policy_exported.php`, `tests/local/policy_export_test.php`,
`applydefaults.php`, `policy/*.initial.php`, `classes/local/policy_reader.php`, `classes/local/export_table.php`,
`classes/local/export_request.php`, `classes/local/export_page.php`, `amd/`, `styles.css`, `templates/export_*.mustache`,
`tests/local/policy_reader_test.php`, `tests/local/export_table_test.php`, `tests/local/export_request_test.php`,
`tests/local/export_page_test.php`, `tests/preset_rules_db_test.php`, `tests/initial_defaults_test.php`,
`tests/fixtures/testable_policy_reader.php`, `tests/behat/export_table.feature`, `applyinitial.php`,
`cli/applyinitial.php`, `classes/local/initial_apply.php`, `classes/local/initial_apply_page.php`,
`classes/local/initial_value.php`, `templates/applyinitial.mustache`, `tests/local/initial_apply_test.php`,
`tests/local/initial_apply_page_test.php`, `tests/local/initial_value_test.php`,
`tests/fixtures/late_refusing_policy_sync.php`, `tests/behat/apply_initial.feature`,
`classes/local/initial_plugin_lists.php`, `classes/task/apply_initial_plugins_task.php`,
`tests/task/apply_initial_plugins_task_db_test.php`, `tests/fixtures/flag_setting_policy_sync.php`.
