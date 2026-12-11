# Initial settings beside forced policies (proposal, 2026-12-10)

Status (2026-12-11, version 2026121002): **I1 and I3 are built, I2 is not.** "As built" notes under each
step say where the code differs from the proposal. Decisions asked of the owner are in the last section.

## The question

A policy today forces everything it declares: `config.php` includes it before `lib/setup.php`, so
core records each value in `$CFG->config_php_settings` or `$CFG->forced_plugin_settings`, shows it as
"defined in config.php" and never lets the administration change it. Two other needs are not met:

1. **A new site that is born configured.** Install Moodle with a known set of values (hundreds of
   them), editable afterwards, without a script of `admin/cli/cfg.php` calls, one per setting.
2. **A reset.** Bring a site, or some of its settings, back to those values ("factory" or "policy"
   values) after administrators changed them.

Both are *initial* values: a starting point and a reference, never a lock.

## What core already offers

`admin/classes/setting/tree/root.php` includes `$CFG->dirroot/local/defaults.php` when it builds the
admin tree, and `admin_setting::get_defaultsetting()` (`admin/classes/setting.php`) returns
`$defaults[<plugin or 'moodle'>][<name>]` from it instead of the setting's own default. Everything core
does with a default then uses that value:

- **Install**: `install_cli_database()` calls `admin_apply_default_settings(null, true)`, which writes
  every default; `admin/cli/install.php --help` says "Site defaults may be changed via local/defaults.php".
- **Upgrade**: a setting that appears with a new plugin or version gets its default (the same function,
  `upgradelib.php`), and `upgradesettings.php` shows it pre-filled.
- **The administration**: every setting shows "Default: <value>", so an administrator sees what the
  site was meant to have.

So the "born configured" half is a core feature already; what core lacks is what this plugin adds to
forced values: one file per environment (`ENV`), a shared `common` layer, the converter and export
page that produce the file from a preset, the safety rules on what a generated file may hold, and a
status check.

## Proposal

Three layers, one syntax per layer, the same environment resolution for all of them.

| Layer | File | Loaded by | Effect | Editable in the UI |
|---|---|---|---|---|
| Forced (today) | `policy/<env>.php` (+ `common.php`) | `config.php`, every request | `$CFG` before setup; the synchronisation copies the values into the rows | no |
| Initial (new) | `policy/<env>.initial.php` (+ `common.initial.php`) | core's admin tree, through `local/defaults.php` | becomes the setting's default: written at install and when a setting first appears; shown as "Default" | yes |
| Core | the setting's own default | core | as today | yes |

### I1. The initial file and its loader

- `policy/<env>.initial.php` holds core's own format, so it can be moved to or from a hand-written
  `local/defaults.php` unchanged:

  ```php
  <?php
  defined('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED') || defined('MOODLE_INTERNAL') || die();
  require(__DIR__ . '/common.initial.php');
  $defaults['moodle']['forcelogin'] = 1;
  $defaults['mod_lesson']['maxanswers'] = 2;
  ```

- `applydefaults.php` (new, beside `applypolicy.php`) resolves the environment with
  `helper::get_policy_path()`, includes `common.initial.php` and `<env>.initial.php` into the caller's
  `$defaults`, and records nothing (no request cost: core includes `local/defaults.php` only when it
  builds the admin tree).
- The site adds one line to `local/defaults.php`, as it adds one to `config.php` today:

  ```php
  if (file_exists($CFG->dirroot . '/admin/tool/configascode/applydefaults.php')) {
      require($CFG->dirroot . '/admin/tool/configascode/applydefaults.php');
  }
  ```

  `local/defaults.php` stays the site's file; values written after the include win, so a site can still
  add its own. During `admin/cli/install.php` the plugin is not installed yet, but its files are there,
  and the include reads only files: run the installer with `ENV` set.
- A fallback environment (invalid `ENV`, no `<env>.php` and no `<env>.initial.php`) loads
  `default.initial.php` and says so in the status check, as the forced layer does; `common` is never an
  environment.
- A setting both forced and initial: the forced value wins over whatever the default wrote; the status check lists the overlap so the files can be cleaned.

As built:

- `applydefaults.php` refuses a direct request (403, no output) unless `$CFG` and `$defaults` are in scope,
  and calls `tool_configascode_apply_defaults()` in `lib.php`, which resolves the environment with
  `helper::normalise_environment()` and loads `common.initial.php`, then `<env>.initial.php`, or
  `default.initial.php` when the environment has neither that file nor `<env>.php`; a missing file is
  skipped. It loads nothing on a PHPUnit or Behat site.
- The files use `require`, not `require_once`: core can build the admin tree, and include
  `local/defaults.php`, more than once in a request. A generated environment file requires
  `common.initial.php` itself, and the loader includes it too; including it twice sets the same keys.
- An environment name never resolves to an initial file: a normalised name has no dot (`prod.initial` is
  the built-in `prod`, `qa.initial` is refused by the page and the CLI).
- Not built: the status check rows (fallback environment, forced and initial overlap).

### I2. Applying the initial values to a site that already exists

Core applies a default only where there is no value yet, so an existing site needs an explicit act. It
is a command and a page, never the 15-minute task: an initial value that cron re-applied would be a
forced value with extra steps.

- `cli/applyinitial.php` and an admin page "Apply initial settings" with the same preview-then-act
  flow as the export page: a table of setting, current value, initial value and what will happen.
- Two modes, chosen per run, each for the whole file (owner, 2026-12-10: no mode that compares with
  core's own default, and no reset of a single setting):
  - **Missing only** (default): write the settings that have no row. What core does at install.
  - **Reset**: write every setting the initial files declare, whatever its current value. This is the
    "reset to policy" of the question, limited to what the files declare; a full factory reset is
    core's `admin_apply_default_settings(null, true)` and is not offered by the plugin (it would also
    reset every setting the files never mention).
- Every write goes through `set_config()` and `config_log` as the administration's own save does, so
  the configuration changes report shows who reset what; the run takes the synchronisation's lock and
  refuses on an environment that is not the accepted one, as the synchronisation does.
- Secrets, bootstrap keys and path settings are refused exactly as the synchronisation and the
  converter refuse them: the same predicates (`policy_sync::is_secret_name()`,
  `helper::is_bootstrap_name()`, the converter's path rules), one rule function called by both doors.

### I3. Producing the initial file

The export page and `cli/convertpresets.php` gain a choice, "Forced policy" or "Initial settings": the
same conversion, the same refusals, emitted as `$defaults[...]` lines into `<env>.initial.php`. A
preset of a configured site then becomes the birth configuration of the next one.

As built: the choice is per setting, not per file. The export page lists every setting of the source and
each row goes to the initial file, the forced policy or neither, starting from what the deployed files of
the environment declare (read statically by `classes/local/policy_reader.php`, never included); both files
come out of one preview. One classification, `presetshelper::classify()`, decides for the CLI converter,
the page, the reader and both file renderers, and it now also refuses the settings of themes other than
Boost and settings holding an uploaded file. The generated initial file passes a token allowlist of its
own. `cli/convertpresets.php` has no initial option yet. A plugin's enabled state has only the forced form
(decision 3 below is still open).

## What a cold node and a fresh cron do

- The initial files are code deployed with the plugin to every node, like the policies; every node
  must carry the same `ENV` and the same `local/defaults.php` line, or two nodes show two "Default"
  values (harmless for the stored values, which live in the shared database, but confusing).
- Nothing is cached by the plugin: core rebuilds the admin tree per request where it needs it.
- I2 writes to the shared database under a core lock, on any node; cron does nothing for this layer.

## Cost and tiers

| Step | Contents | Tier |
|---|---|---|
| I1 (built, without the status check rows) | `applydefaults.php`, `policy/*.initial.php` stubs, helper for the path, status check rows, README | 2 (no SQL, no install.xml), tests through `admin_setting::get_defaultsetting()` and `admin_apply_default_settings()` on a tree built with the include |
| I2 (not built) | command and page, two modes, lock, `config_log`, refusals | 3 (writes configuration, capabilities), `secure-by-design` first |
| I3 (built on the page, per setting; no CLI option) | converter output mode, page choice | 2 |

No table is needed: the stored values are core's rows, and the record of each application is
`config_log`.

## Decisions

1. Decided (owner, 2026-12-10): no "unchanged only" mode, comparing with core's own default.
2. Decided (owner, 2026-12-10): no reset of a single setting; a reset covers the whole file.
3. Open: should the allowlist and denylist get an initial counterpart (plugins enabled or disabled at
   birth, or by the apply command, and editable afterwards, with no hourly enforcement), or stay
   forced only? Core keeps most plugins' enabled state outside the settings (`modules.visible`,
   `filter_active`, ...), so `local/defaults.php` cannot carry it: it would be the apply command of I2
   calling the same `plugininfo` enable and disable code the hourly task calls, once.
