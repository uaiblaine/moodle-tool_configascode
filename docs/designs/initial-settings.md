# Initial settings beside forced policies (proposal, 2026-12-10)

Status (2026-12-13, version 2026121300): **I1, I2, I3 and I4 are built, with the initial plugin lists of decision
3.** "As built" notes under each step say where the code differs from the proposal. Decisions asked of the owner are in the last section.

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

Three layers of settings, one syntax per layer, the same environment resolution for all of them; I4 adds
the default Dashboard, which is blocks, not settings.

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
- The initial plugin lists (decision 3, version 2026121103): an initial file may hold `$initialallowlist` and
  `$initialdenylist`, each a block that mirrors the forced file's denylist block (`$initialdenylist = [];` starts
  it, one `$initialdenylist[] = 'component';` per entry), with the entries of the `pluginallowlist` and
  `plugindenylist` settings: the same parsing (`plugin_allowlist::apply_lists()`), wildcards only in the allowlist
  and never for `auth`, `webservice` or `factor`, the denylist winning. They are plain local variables of the
  include, never `$CFG`, so core's include through `local/defaults.php` leaves them inert. `policy_reader` reads
  them as text: an entry counts after its list's start and when it is a quoted component or type wildcard; any
  other statement of a list's variable is an unread line of that list. `classes/local/initial_plugin_lists.php`
  combines the two files as the forced lists combine: the environment's file replaces the common file's list when
  it starts one (an empty one included); a list with an unread line, of a file not read, or beside a statement
  that may change anything is not applied at all. Where the blocks stand beside the require of the common file does
  not matter: they are never run.
- When: `xmldb_tool_configascode_install()` queues the adhoc task `apply_initial_plugins_task`, only while the site
  itself is installed (`during_initial_install()`): the plugin types installed after `tool` (`cachestore`,
  `cachelock`, `fileconverter`, `contenttype`, `theme`, `local`, `h5plib`, `paygw`, `smsgateway`, and every subplugin
  type) do not exist yet, and `install_cli_database()` writes the settings' defaults (`admin_apply_default_settings()`)
  after every plugin. Core 5.3 dispatches no hook at the end of an install (`upgrade_finished()`, called at
  `lib/installlib.php:485`, is a plain function). The task runs at the first cron after the install, asks the
  environment as the synchronisation does, takes the synchronisation's lock, reads the done flag
  `tool_configascode/initialpluginsapplied` from the table and the environment again under it, applies through the
  allowlist's engine and sets the flag. A refusal (environment not accepted yet, lock held) ends the run without
  throwing, says why and queues the next try an hour later: on a new site the environment is usually accepted after
  the install, and accepting it (`policy_sync::accept_environment()`) moves the waiting run to now, so the lists
  follow the acceptance at the next cron. A test site applies nothing. An upgrade, and the plugin installed on a running site, queue nothing.
- Forced wins: where the policy forces either list (`plugin_allowlist::lists_forced_here()`), the initial lists are
  still applied once, and the hourly task then applies the forced lists.
- Fixed in 2026121100: core hands a custom default to the setting's own `write_setting()` and `output_html()`,
  so a multiple choice, a duration, a file size, the weekend and the front page lists need the array their form
  posts. Given the stored string, core wrote nothing and a multiple select's page threw a TypeError.
  `classes/local/initial_value.php` converts both ways, and a test walks every setting of the administration.
  A time of day, a grade aggregation, the emoticons and a non-empty list of users with a capability cannot be
  expressed as one custom default and are not offered as initial.
- Converted in 2026121104: a hand-written file may still give one of those settings its stored string
  (`$defaults['moodle']['sessiontimeout'] = 14400;`). Core reads the tree's `custom_defaults` only in
  `\core_admin\setting::get_defaultsetting()`, through `isset()` and an index, so the plugin's `settings.php`
  puts `classes/local/custom_defaults.php`, an `ArrayAccess` object, in its place: it gives each string the array
  its setting takes when core reads it, from the fully built tree, so a setting of a plugin loaded after this one
  (a later admin tool, a local plugin) converts too; while the tree is being built it hands the defaults as
  written, and each new build decides again. Core's first defaults pass at install, before any plugin is
  installed, still drops the string; the last pass (`install_cli_database()`, the new settings page of a web
  install) writes it.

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

As built (`classes/local/initial_apply.php`, the one engine of `applyinitial.php` and `cli/applyinitial.php`):

- The refusals are the export's, `presetshelper::classify()`, applied where the file is read
  (`policy_reader`): a refused line is listed, never applied. `policy_sync::is_secret_name()`, which also
  skips rows in the synchronisation, is not applied here; it protects a copy from `$CFG`, which this is not.
- Writes go through each setting's `write_setting()`, not `set_config()`: validation, `config_log` and the
  updated callback come with it, and the value is read back. A value a setting would drop or store in part (a
  value that is no choice, one item of a multiple select) is not written at all.
- "Missing" is core's own test, `get_setting() === null`, not the absence of a row: the front page's name
  lives in the course table.
- Only settings the administration lists are written; those `config.php` or the forced policy holds are left.
- The environment is asked before the lock and again under it; the preview's hash makes a posted run refuse a
  plan that changed, on another node or by another administrator.
- Because it follows the synchronisation's rules, a site that uses only `local/defaults.php`, without
  `applypolicy.php` in `config.php`, cannot apply.
- One pass: only what the preview showed is written. Core's install loops to catch settings that appear with
  the ones it wrote; here they wait for the next preview, since they were never shown and the export's rules
  could not judge them before the administration listed them.
- A statement that can change more than the one setting it assigns stops the whole run: what it leaves behind
  cannot be known without running it. A line that cannot be read but only assigns `$defaults[x][y]` drops that
  setting alone.
- A `require_once` of the common initial file does nothing, as at run time: core's loader has included it. A
  `require` runs it again and overwrites what stands above, including with values that cannot be read.
- Plugins' enabled state is not applied (owner, 2026-12-11: settings only).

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
own. `cli/convertpresets.php` has no initial option yet. A plugin row takes forced, initial or neither: initial
writes the initial file's `$initialdenylist` block (the renderer's token allowlist admits that one variable), and the
reader reads it back as the same choice; a plugin the common initial file disables starts initial where the
environment's initial file has no list of its own. The export writes no initial allowlist: it is written by hand, and
the page lists the deployed block's entries among the lines the new file will not have.

### I4. The initial Dashboard

The default Dashboard (`/my/indexsys.php`) and the default My courses page are not settings, so neither
`local/defaults.php` nor `admin/cli/cfg.php` reaches them: they are rows of `block_instances` (and
`block_positions`) in the system context, `pagetypepattern = 'my-index'`, `subpagepattern` the id of the
`my_pages` row with no user and the name `__default` (My courses: `__courses`), each block's own settings
a base64 serialised object in `configdata`. Core seeds them in `blocks_add_default_system_blocks()`
(`lib/blocklib.php`) with a fixed set (Dashboard: `myoverview` and `timeline` in the content region,
`calendar_month` and `recentlyaccesseditems` on the right; My courses: `myoverview`), with no setting or
hook. Only the settings around the page are settings, and they belong to I1: `enabledashboard`,
`defaulthomepage`, `allowguestmymoodle`.

- **The file**: `policy/<env>.dashboard.php` (no `common.dashboard.php`: a page is one set of blocks, not a
  sum of two), a PHP array per page (`__default`, `__courses`) listing per region the blocks in order
  (the order of the array is the order on the page, so no weights), each with its name, visibility and its
  settings as a plain array, never base64. A page absent from the file is left as it is by the apply; a page
  written as `[]` is emptied:

  ```php
  <?php
  defined('MOODLE_INTERNAL') || die();
  $dashboard['__default']['content'] = [
      ['block' => 'myoverview'],
      ['block' => 'html', 'config' => ['title' => 'Welcome', 'text' => '<p>Start here.</p>', 'format' => 1]],
  ];
  $dashboard['__default']['side-pre'] = [
      ['block' => 'calendar_upcoming'],
  ];
  ```

- **At install**: the plugin's `db/install.php` queues the adhoc task `apply_initial_dashboard_task`,
  which applies the file in missing mode, never resetting users' Dashboards, at the first cron after the
  node's environment is accepted (`policy_sync::accept_environment()` brings a waiting run forward), as
  the initial plugin lists are applied. Not the install step itself: the file is the accepted
  environment's, and the environment is accepted only after the install (`cli/acceptenvironment.php`),
  so an install step would either refuse every time or read a file nobody accepted. Core's seeded blocks
  are there by then: core seeds them when the `block` plugins are first installed
  (`upgrade_plugins('block')`), before any `tool` plugin. The task records its run in
  `tool_configascode/initialdashboardapplied` and never runs again.
- **On a site that exists**: the apply command and page of I2, with the same two modes for the page as
  a whole. **Missing only** writes the file's blocks only while the default page still holds core's seeded
  set unchanged (compared by block names, regions and order only: a block hidden, or with its settings
  changed, in core's place still counts as core's); otherwise it reports the page as edited and writes
  nothing. **Reset** replaces every block of the default page with the file's. Reset mode only may
  then run core's "Reset Dashboard for all users" (`my_reset_page_for_all_users()`), a separate choice on
  the page and a flag on the command, never implied: it removes every user's own blocks. Every block is
  added through `block_manager::add_block()` and its settings through the block's own `instance_config_save()`,
  so a block that keeps files or derived data does so as through the administration.
- **The apply's place**: a second part of the "Apply initial settings" page, under the settings table,
  with its own preview and its own button, so writing the settings never writes the Dashboard; the command
  touches the pages only with `--dashboard` (and every user's Dashboard only with `--reset-users`).
- **The export**: the export page gains a source "The default Dashboard and My courses page" that reads
  the default pages' blocks, lets each block be in the export or left out and each page be left out of
  the file, and writes the file.
- **Refusals**, in the export and in the apply, as the converter refuses paths and secrets: a block that
  is not installed on the site (skipped and reported, as core's install skips it); a block's setting that
  names an id of this site (a course, a category, a cohort, a user), which cannot travel to another site:
  the block is not exported (no choice offered), and the blocks step says so before the file is made,
  at its top and on the block (the news feed block, whose feeds are records of the site); blocks the
  theme requires, which core creates on its own. A Text (HTML) block keeps its text: each file uploaded
  to the block (`@@PLUGINFILE@@`) is replaced in the text by a plain-text marker naming it
  (`[Image to upload: banner.png]`), so the administrator of the new site sees on the Dashboard what to
  upload and where; whenever a Text block is in the export, the blocks step warns of this limit, and the
  apply lists the markers it wrote.
- **Decisions**: the owner answered the mockup's questions on 2026-12-12 (`dashboard-mockup.html`,
  "Decisions"); the bullets above carry them.
- **Cluster**: the file is code deployed with the plugin; the apply writes the shared database under the
  same lock as I2 and purges nothing node-local (core caches no block instance outside a request).

As built (2026-12-13): the engine is `classes/local/initial_dashboard.php` (file grammar in
`classes/local/dashboard_file.php`, markers in `classes/local/dashboard_markers.php`), shared by
`cli/applyinitial.php --dashboard`, the install task and the two pages. The apply section lives in
`applyinitial.php` and `classes/local/initial_apply_page.php::handle_dashboard()`: its own POST
(`action=dashboard`, mode, hash, `resetusers`), so the settings' post never reaches it; ticking the reset of
users' Dashboards answers first with a server-rendered confirmation (`applyinitial_confirm`) carrying the hash of
the plan that resets them, and only that confirmation, posted with `confirm`, writes. The export source is the
fourth radio of `export.php`, handled by `classes/local/export_request.php::handle_dashboard()` and drawn by
`classes/local/export_page.php` (Blocks step, then the preview with Copy and Download); the pages decide nothing
and every choice is judged by `initial_dashboard::render()`. The blocks step starts from the site's blocks (every
exportable block in) and compares them with the deployed file, rather than loading the file's choices.

## What a cold node and a fresh cron do

- The initial files are code deployed with the plugin to every node, like the policies; every node
  must carry the same `ENV` and the same `local/defaults.php` line, or two nodes show two "Default"
  values (harmless for the stored values, which live in the shared database, but confusing).
- Nothing is cached by the plugin: core rebuilds the admin tree per request where it needs it.
- I2 writes to the shared database under a core lock, on any node; cron does nothing for the settings of this
  layer.
- The initial plugin lists: the adhoc task row and the done flag `tool_configascode/initialpluginsapplied` are in the
  shared database. A cold node or a fresh cron container runs the task like any other: it includes the policy
  through `config.php`, asks the accepted environment, takes the synchronisation's core lock (shared by every node),
  reads the flag from the table under it (never a cached copy) and applies or ends. A second run, on any node, finds
  the flag and costs a query. Nothing node-local decides anything. The run that reads the files sets the flag
  whatever they hold: lists, none, or a list blocked by a line it cannot read (reported in the task's log). The
  lists are a property of the deployed code, the same on every node, so a node whose files differ (a deploy half
  done at the first cron) is out of the promise; a list fixed after that run is applied by hand.

## Cost and tiers

| Step | Contents | Tier |
|---|---|---|
| I1 (built, without the status check rows) | `applydefaults.php`, `policy/*.initial.php` stubs, helper for the path, status check rows, README | 2 (no SQL, no install.xml), tests through `admin_setting::get_defaultsetting()` and `admin_apply_default_settings()` on a tree built with the include |
| I2 (built) | command and page, two modes, lock, `config_log`, refusals | 3 (writes configuration, capabilities), `secure-by-design` first |
| I3 (built on the page, per setting; no CLI option) | converter output mode, page choice | 2 |
| I4 (built) | dashboard file, install step, apply and export of the default pages, refusals of non-portable block settings | 3 (writes block instances, an install step), `secure-by-design` first |

No table is needed: the stored values are core's rows, and the record of each application is
`config_log`.

## Decisions

1. Decided (owner, 2026-12-10): no "unchanged only" mode, comparing with core's own default.
2. Decided (owner, 2026-12-10): no reset of a single setting; a reset covers the whole file.
3. Decided (owner, 2026-12-11): "if the policy file defines them, they must already be applied at install". The
   allowlist and denylist get an initial counterpart in the initial files, applied once when the site is installed
   (the first cron after it), editable afterwards, with no hourly enforcement; the forced lists keep their hourly
   task and win where both exist. The apply command and page of I2 stay settings only. Core keeps most plugins'
   enabled state outside the settings (`modules.visible`, `filter_active`, ...), so `local/defaults.php` cannot
   carry it: the lists go through the same `plugininfo` enable and disable code the hourly task calls, once. As
   built: I1 and I3 above.
4. Decided (owner, 2026-12-10): the default Dashboard and My courses page get an initial counterpart,
   designed in I4: a file of blocks per environment applied at install, by the apply command in the same
   two modes, and produced by the export page; resetting every user's own Dashboard stays a separate,
   explicit choice.
