# Changelog

All notable changes to this fork are documented in this file. Upstream's changes are in
[martinholden/moodle-tool_configascode](https://github.com/martinholden/moodle-tool_configascode).

## [2026120101] - 2026-12-01 (fork 1.0.1+uai.1)

Fixes of the 2026-12-01 audit (S1-S10) and of the code findings of the comment audit.

### Security

- The policy synchronisation writes only the settings the policy file declared (recorded while
  `config.php` includes it), never a value `config.php` forces on its own, never a setting whose name
  looks secret; sensitive names are masked in `config_log`, whose old value is now read from the table
  (S1, S2, S8).
- The synchronisation fails closed: nothing is written without the `applypolicy.php` bootstrap, when
  `default.php` stands in for an environment without its own policy or for an invalid `ENV`, while
  another process holds the new core lock, while no environment is stored in
  `tool_configascode/configenv`, or on a node whose environment differs from the stored one. Only
  `cli/acceptenvironment.php --run` records an environment; the first synchronisation no longer does,
  so the first node to run cannot decide it. The status check reports both states as errors (S3, S9).
- The preset converter never interpolates the source path (cleaned base name only), writes a neutral
  header, exports every value with `var_export()`, skips invalid setting and plugin names and the core
  keys `config.php` owns, token-checks the generated file, writes it atomically with mode 0640 and
  refuses `--env=common` (S4, S5, S10).
- The allowlist and denylist switch filters, repositories and log stores with their own states, never
  disable `auth_manual`, the site administrators' authentication plugins, an enabled log store or this
  plugin, and refuse `auth_*` and `webservice_*` (S6, S7).

- Second round after the adversarial read: the generated-policy token check is an allowlist (only
  `$CFG` and `$denylist`, `->` property names that are never called, the strings, numbers and
  characters the generator emits, `require_once(__DIR__ ...)` and `implode()`); the converter's
  temporary file is created under umask 0137, keeps the mode and group of the policy it replaces and
  warns that the web server user must read it; neither list disables the last enabled multi-factor
  factor while `tool_mfa` is on; secret names also match `key`, `hmac`, `dsn`, `bearer`, `jwt`, `cert`,
  `signing` and `encryption` (a name over-matched stays forced but is not copied); an `ENV` counts as
  the default policy's own only when it is exactly `default` or `default.<suffix>`; `siteadmins`,
  `customscripts`, `themedir`, `pluginsdir`, `auth`, `registerauth`, `alternateloginurl`, `allowedip`
  and `blockedip` join the keys the converter refuses, and the synchronisation never writes (and logs)
  them; a second policy application in one process keeps the first record and is logged.

### Upgrade note

- **Existing sites must run `php admin/tool/configascode/cli/acceptenvironment.php --run` once after
  upgrading**, on a node whose `ENV` names the intended environment. Until then the synchronisation
  writes nothing and the status check shows an error.

### Fixed

- `sync_policy_task_db_test::test_execute_resets_logger_after_sync_exception` errored on PostgreSQL:
  after a rolled-back synchronisation it ran a second one, which cannot commit inside PHPUnit's
  per-test transaction; it now asserts the restored logger directly.
- Tests that could not fail now can (the null-logger half, the rollback test, the repeat-call
  asserts, the constructor tests, the bootstrap test that depended on the site's `config.php`, the
  privacy test, which now asserts core's compliance check); misnamed tests renamed.

### Removed

- Dead code: `presetshelper::format_string_literal()`, the redundant installed check, the unused
  `$forcewritefailure` seam, the in-transaction hash re-check (the lock serialises runs), the empty
  `db/hooks.php` and `db/uninstall.php` (core removes the plugin's settings itself).

### Changed

- The CLI heading and the status-check template's CSS class no longer use the old "Lockdown" name;
  the template example names `policy/`.

## [2026120100] - 2026-12-01 (fork 1.0.1+uai.1)

First release of the uaiblaine fork, branch `MOODLE_503_STABLE`. `main` keeps mirroring upstream.

### Changed

- Moodle 5.3 only (`requires = 2026100500`, `supported = [503, 503]`), date-based fork version and a
  `+uai.N` release. `db/upgrade.php` needs no step.
- CI: one job for Moodle 5.3 in `.github/workflows/ci.yml` (the shared reusable workflow) and the
  marketplace release workflow replace upstream's matrix and changelog-generating workflows;
  `phpunit-9.xml` and `phpunit-11.xml` and `tests/README_PHPUNIT.md` are gone (core's PHPUnit
  configuration runs the suite).
- English strings in sentence case (`checkconfigascode_testingenvironment`,
  `checkconfigascode_normalisedenvironment`, `checkconfigascode_policyfileexists`,
  `checkconfigascode_synclogsurl`, `policy:default`, `policy:istesting`, `policy:notfound`,
  `policy:ok`); `lang/pt_br` added in step with `lang/en`.
- Test coverage and group metadata as PHPUnit attributes instead of docblock tags;
  `plugin_allowlist_test.php` loads the fixture it uses.
- Comments rewritten to say what the code does not (comment audit); no behaviour change.
- README: Moodle 5.3 only, "This fork" section (tables, settings, scheduled tasks, installation step,
  personal data, several web nodes).

### Added

- `FORK.md` (branches, sync procedure, patch ledger), `CLAUDE.md`, `COPYING.txt`, `LICENSE` (was
  `LICENSE.txt`), `.gitattributes` that keeps development files out of the release package,
  `phpcs.xml`, `.phpcsignore`, `.moodle-plugin-ci.yml`, and `tests/marketplace_readiness_test.php`.

## Upstream history

- **2026110201** (1.0.1): policy path traversal through the `ENV` value fixed; Grunt failure fixed.
- **2026110200** (1.0.0): first release. Environment policies loaded before `lib/setup.php`,
  scheduled synchronisation of policy values with the database, plugin allowlist and denylist
  enforcement, site admin preset converter, status check, null privacy provider.
