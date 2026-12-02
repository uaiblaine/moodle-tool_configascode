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

Reserved for the fixes of the 2026-12-01 audit (synchronisation scope, cluster-safe synchronisation,
generated policy files, allowlist states per plugin type): each lands as its own row, P10 onwards,
with the files it touches, in the pull request that makes the change.

Files only the fork has (no conflict possible): `FORK.md`, `CLAUDE.md`, `COPYING.txt`, `phpcs.xml`,
`.phpcsignore`, `.moodle-plugin-ci.yml`, `.github/workflows/ci.yml`,
`.github/workflows/moodle-release.yml`, `lang/pt_br/`, `tests/marketplace_readiness_test.php`.
