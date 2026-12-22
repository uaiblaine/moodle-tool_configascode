# Claude instructions for `tool_configascode`

This file is auto-loaded as context whenever Claude works in this plugin's directory tree.
**Fleet-wide standards live in `~/dev/CLAUDE.md`**; not repeated here. This file keeps what is true
for this plugin, as rules with a one-line reason each; keep it under ~250 lines.

Plugin context: a Moodle admin **tool** plugin ("Configuration as Code") and a **fork** of
`martinholden/moodle-tool_configascode`. `config.php` includes `applypolicy.php` before
`lib/setup.php`; it reads the `ENV` environment variable, normalises it and includes
`policy/common.php` and then `policy/<env>.php` (`default.php` when there is none; a testing policy
under PHPUnit and Behat), which set `$CFG` values and `$CFG->forced_plugin_settings`, so core treats
them as forced. Two scheduled tasks follow: `sync_policy_task` (every 15 minutes) copies the values the
policy file declared (recorded by `classes/local/declared_policy.php`, secrets skipped) into existing
`config` and `config_plugins` rows, failing closed without the bootstrap, on a fallback policy or on an
environment change (`cli/acceptenvironment.php`), and `enforce_plugin_allowlist_task` (hourly)
enables and disables plugins from the allowlist and denylist settings (refusing as the sync does when
the node's policy forces either list). It owns no tables and
no capabilities (null privacy provider); `cli/convertpresets.php` turns a Site admin preset into a
policy file. Supports Moodle **5.3 only** (`$plugin->requires = 2026100500`,
`$plugin->supported = [503, 503]`), hence PHP 8.3+. CI is the `uaiblaine/moodle-workflows` reusable
workflow, one job per supported branch in `.github/workflows/ci.yml`: **update those jobs when
`supported` changes**. Mounted at `admin/tool/configascode` on m503, m503b and the mini cluster
(`plugins.conf`, `auto` from `$plugin->supported`).

**Read `FORK.md` before touching any file upstream also owns**: branch roles (`MOODLE_503_STABLE` is
the default and develop branch, `main` mirrors upstream), the sync procedure and the patch ledger
live there, and a change to an upstream file without a ledger row is lost at the next sync.

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

```sh
mdl ci moodle-tool_configascode --branch MOODLE_503_STABLE   # one full leg
mdl ci moodle-tool_configascode --matrix                     # tier-3 gate; at home one leg per host
mdl phpunit m503 tool_configascode                           # the checkout is mounted on m503 and m503b
mdl phpunit m503 admin/tool/configascode/tests/marketplace_readiness_test.php
```

In a Claude Code cloud session none of `mdl`, the stacks or `~/dev/CLAUDE.md` exist. The cloud
environment's setup script (`moodle-dev/cloud/setup.sh`) installs `moodle-plugin-ci` and the `mpci`
runner instead: `mpci` runs every gate on the highest branch in `ci.yml`, `mpci --branch <branch>`
another one, `mpci --reuse --only phpunit --filter <test>` iterates. It cannot run Behat, PHP 8.4 or
MariaDB, so the owner runs the gate the change's tier asks (fleet `CLAUDE.md` section 4; the
matrix, `mdl ci moodle-tool_configascode --matrix`, for a tier-3 change) before merging: push a branch,
open the pull request, leave the merge to them. If `which mpci` prints nothing, the session was resumed on
a container that skipped the setup script: attach `moodle-dev` and run `bash cloud/setup.sh` from it.
See `moodle-dev/cloud/README.md`.

## Code layout

```
applypolicy.php                       included from config.php before lib/setup.php; calls tool_configascode_apply_policy()
lib.php                               tool_configascode_apply_policy(), status checks
policy/common.php, <env>.php          the policies (PHP files under dirroot, deployed with the code)
classes/helper.php                    ENV normalisation, policy path, testing detection
classes/policy_sync.php               copies the declared policy values into existing rows; hash, environment, lock
classes/local/initial_value.php       a setting's value as the table holds it <-> as a custom default takes it
classes/local/initial_apply.php       applies the initial files to an installed site (applyinitial.php, CLI)
classes/plugin_allowlist.php          allowlist and denylist enforcement per plugin type
classes/preset_converter.php, presetshelper.php   Site admin preset XML to a policy file (cli/convertpresets.php)
classes/task/                         the two scheduled tasks, each switchable by a setting
classes/check/configascode_check.php  status check (System status report)
tests/*_db_test.php                   advanced_testcase; the plain *_test.php files are basic_testcase
tests/fixtures/                       presets, the testing policy and the test doubles
FORK.md                               branch model, sync procedure, patch ledger
```

## Architecture gotchas

- **On the dev stacks both scheduled tasks are switched off by setting**
  (`tool_configascode/sync_policy_task_enabled` and `enforce_plugin_allowlist_task_enabled` = 0): the
  stacks never include `applypolicy.php`, so the sync refuses anyway, and an allowlist run would disable
  plugins of the shared stacks. Never enable them on a shared
  stack without the owner's word, and test the tasks through PHPUnit. The stacks' `config.php` has no
  include of `applypolicy.php`, so no policy loads there.
- **The policy files are code, not data**: PHP under `dirroot`, included on every request, so a
  generated or edited policy file runs with the site's rights. Anything that writes one (the preset
  converter) must produce text that cannot break out of its string or docblock.
- **Cluster-first** (fleet rule): `ENV` and the `config.php` include are per node, and the
  synchronisation writes to the shared database. A node with another `ENV` applies another policy
  and the next run writes its values; a policy is node-local code, deployed to every node.
- **Under PHPUnit and Behat no environment policy loads**: `tests/fixtures/testingpolicy.php` does,
  so a test of precedence goes through the fixtures in `tests/fixtures/policy_precedence`.
- **`$CFG` forced values and config rows**: `forced_plugin_settings` and `config_php_settings` are
  read by core before the plugin's code runs; a test that sets them restores them in `tearDown()`.

## Testing notes

- 5.3 only, so test metadata is attributes (`#[CoversClass]`, `#[DataProvider]`, `#[Group]`); a new
  test uses them, never the docblock tags.
- `tests/marketplace_readiness_test.php` is the fleet template with `COMPONENT` set; copy it again from
  `moodle-dev/templates/tests/` rather than editing it.
- A test that uses a fixture class `require_once`s it itself, never relying on another test file
  having loaded it.

## When in doubt

Follow the patterns in existing files and keep upstream's files as upstream wrote them unless a
ledger row in `FORK.md` says otherwise.
