# Changelog

All notable changes to this fork are documented in this file. Upstream's changes are in
[martinholden/moodle-tool_configascode](https://github.com/martinholden/moodle-tool_configascode).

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
