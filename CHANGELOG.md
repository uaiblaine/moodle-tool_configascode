# Changelog

All notable changes to this fork are documented in this file. Upstream's changes are in
[martinholden/moodle-tool_configascode](https://github.com/martinholden/moodle-tool_configascode).

## [2026122400] - Unreleased (fork 1.0.1+uai.19)

### Security

- A setting whose name holds `licensekey` or `licencekey` (with or without `_`) is a secret for the converter, the export
  page, the initial files and the reader of the deployed files. Core's MaxMind licence key (`geoipmaxmindlicensekey`), a
  plain text setting on no list of sensitive ones, was written in clear into the policy. A policy file that already
  declares such a key still forces it, since `config.php` includes the file; the export page now lists it as refused and a
  new export of that file leaves it out: move the line to `config.php`, and replace the key when the file went to a
  repository.

## [2026121306] - 2026-12-14 (fork 1.0.1+uai.18)

### Security

- A setting's line in an initial file that calls a function PHP's `disable_functions` lists makes the initial run
  refuse the file: a disabled function is undefined, and calling it ends core's include of the file. The run sees the
  list of the process it runs in; the README asks for the same list on the web and on the command line.
- A colon in such a line closes a ternary only: `intval(true: 1)` names an argument the function does not have, which
  throws, and makes the initial run refuse the file.
- `getenv()` in such a line takes a quoted name alone: `getenv('x' ? null : null)` reads `getenv(null)`, which returns
  an array.

## [2026121305] - 2026-12-14 (fork 1.0.1+uai.17)

### Security

- A setting's line in an initial file that the plugin leaves out is judged by a closed grammar: scalar literals,
  `true`, `false`, `null`, `getenv()` of a quoted name, `intval()`, `boolval()`, `floatval()` or `strval()` of one
  argument, the sign of a number, comparisons, logical operators, one ternary at each depth, `??`, concatenation and
  scalar casts, in at most 200 tokens (a longer chain of `&&` can exhaust the stack when PHP compiles it). Anything
  else (a variable, an array, a constant, arithmetic, `trim()` or any other call) makes the initial run refuse the
  file: a line that throws ends core's include of the file, while the run would have applied the lines after it.
- A file that does not parse is not read at all, so the initial run refuses it: core's include of it throws before its
  first line.
- Reading stops after a statement a close tag cuts short (a block left open, or a condition or loop without its
  body): what follows the tag may be conditional.

## [2026121304] - 2026-12-13 (fork 1.0.1+uai.16)

### Security

- A setting's line in an initial file that calls `str_replace()` makes the initial run refuse the file: its fourth
  parameter writes a count into the variable passed to it (`$CFG` included), which the reader never follows.

## [2026121303] - 2026-12-13 (fork 1.0.1+uai.15)

### Security

- A setting's line in an initial file that calls `filter_var()`, `constant()` or `defined()`, calls a function through
  an interpolated string or a heredoc, takes a reference, clones an object, prints, or reads `$GLOBALS` makes the
  initial run refuse the file. Any token before a `(` that is not an operator, a separator or a construct reads as a
  call.
- A `throw` at the top of a policy or initial file stops the reading there, as a `return` does: the lines after it
  are listed as unread, never as settings the file declares.
- A Text block in Markdown is noted for review when its text holds an attribute block (`{...}`), an abbreviation
  (`*[HTML]: ...`) or a reference definition with a space before its colon or on a line a lone carriage return
  starts, and a pattern that fails reads as markup.
- The initial Dashboard file refuses a setting whose text is not UTF-8. A review note and the upload markers of a
  text with such a byte still show their words.
- A block refused because its settings hold a secret is named by its kind on the apply and export pages, in
  `cli/applyinitial.php` and in the task's log, never by its own title, which may be the secret.

## [2026121302] - 2026-12-13 (fork 1.0.1+uai.14)

### Security

- Plugin states in a preset are read per type. The export of the current site settings writes whether each
  multi-factor factor and log store is enabled, instead of core's per-plugin state, which is 0 for every one of
  them, so an enabled factor or log store no longer reaches the denylist. A filter goes to the denylist only when
  it is "Disabled" and a repository only when it is disabled outright. A preset made by Site admin presets (stored,
  uploaded or given to `cli/convertpresets.php`) leaves factors and log stores out of the denylist with a notice,
  whatever its XML says of itself.
- The export of the current site settings decides which settings hold a secret before it writes their XML, with
  the converter's own rule, and never writes a secret's value; it no longer writes the XML to a temporary file.
  Such a setting is still listed on the export page, refused as a secret.
- The initial Dashboard run skips, with a reason of its own, a block whose settings hold a secret, a block that names
  records of a site (the RSS feed and random glossary entry blocks, a setting holding a course, user or other id),
  and a Text block whose settings are not the ones its edit form stores (another key, a value of another type, an
  unknown format, classes that are not CSS class names); the export leaves the same blocks out. A Text block holding markup (HTML,
  or a Markdown link inline or by reference) is noted for review with an excerpt, on the apply page and in the
  command's plan.
- A setting's line in an initial file is judged harmless only when it calls nothing but a short list of functions that
  read (`getenv()`, `intval()`, `trim()` and the like): a line that reads or changes `$initialallowlist` or
  `$initialdenylist`, calls any other function or a method, makes an object, reads a class's member, throws or runs a
  shell command makes the initial run refuse the file.
- Block titles, names, regions and upload markers reach `cli/applyinitial.php --dashboard` and the log of the
  "Apply the initial Dashboard" task without control or text direction characters, and an upload marker's name is
  the base name of the decoded path.
- The export page runs a later step (table, preview, download) only from a POST; a link with the same fields shows
  the first step, sends no file and logs no export.

## [2026121301] - 2026-12-13 (fork 1.0.1+uai.13)

### Fixed

- The Dashboard pages name core's right-hand region after the region the theme shows it in ("Right, stored as
  side-post" under Boost) instead of printing `side-post`, and the Blocks step counts one block as "1 block".

## [2026121300] - 2026-12-13 (fork 1.0.1+uai.12)

### Added

- Initial Dashboard. `policy/<environment>.dashboard.php` holds the blocks of the default Dashboard (`__default`)
  and of the default My courses page (`__courses`), by region and in order, each with its visibility and settings.
  The plugin reads it as text; a file with anything else in it writes no page. `cli/applyinitial.php --dashboard`
  applies it (`--mode=missing` writes a page only while it still holds core's own blocks, `--mode=reset` replaces
  every page that differs, `--reset-users` then resets every user's own Dashboard), under the rules of the other
  initial runs. Blocks this site cannot add are skipped and listed.
- The adhoc task "Apply the initial Dashboard", queued when the site is installed, applies the file once in missing
  mode at the first cron after the environment is accepted.
- Export of a Dashboard file. The export page has a fourth source, "The default Dashboard and My courses page": a
  Blocks step draws each page by region, each block in the export or left out, each page in the file or left out,
  the blocks that cannot be exported with their reason, a warning before an export that holds a Text block or
  leaves a block behind, and a comparison with the deployed file; the preview shows `<environment>.dashboard.php`
  to copy or download. Each block is classified as exportable, exportable with upload markers in place of a Text
  block's files, or not exportable. A block whose settings hold a secret (a setting named like one, or a value that
  is one), name records of this site, or hold a key the file cannot carry is never exported.
- The "Apply initial settings" page has a second section, "Default Dashboard and My courses page", with its own
  preview (a table of the pages in missing mode, each page drawn now and after in reset mode) and its own button.
  Resetting every user's own Dashboard asks again on a confirmation step with their number; the run is refused when
  the pages or that number changed since the preview.

## [2026121105] - 2026-12-12 (fork 1.0.1+uai.11)

### Changed

- The export table lists a setting and the flags stored beside it (locked, advanced, the grade aggregation's own
  flag, the minutes of a time) together: under "Changed or marked" a flag is shown whenever its setting is, set in
  under it, and a changed or marked flag brings its setting into the list. Before, a flag at its default was hidden
  beside a changed setting, and a changed flag was listed without its setting.

## [2026121104] - 2026-12-11 (fork 1.0.1+uai.10)

### Fixed

- An initial value written as the database holds it, where its setting takes an array
  (`$defaults['moodle']['sessiontimeout'] = 14400;`, `'realname,username'` for a multiple select), was dropped by
  core at install without a word, and the site kept core's default. The plugin now gives it the array when core
  reads the default, at the end of an install, of an upgrade and on the new settings page, for the settings of
  core and of every plugin, when the setting would keep the value. The apply page's note about such values is
  gone, with its string.

## [2026121103] - 2026-12-11 (fork 1.0.1+uai.9)

### Added

- Initial plugin lists. An initial file (`policy/common.initial.php`, `policy/<environment>.initial.php`) can hold
  `$initialallowlist` and `$initialdenylist`, with the entries and protections of the allowlist and denylist
  settings. They are applied once, by the new adhoc task "Apply the initial plugin lists" that installing the site
  queues, at the first cron after the install once the environment is accepted (accepting it brings a waiting run
  forward to the next cron), and stay editable afterwards:
  nothing enforces them. An environment's list replaces the common file's; a list with a line that cannot be read
  is not applied. Where the policy forces the lists, the initial ones are still applied once and the forced ones
  win afterwards. The export page offers **Initial** on plugin rows and writes the initial denylist;
  the initial allowlist stays hand-written, and the page lists a deployed one among the lines to copy.
- The plugin allowlist's enabling and disabling is one engine, `plugin_allowlist::apply_lists()`, for the hourly
  task and the initial lists.

## [2026121102] - 2026-12-11 (fork 1.0.1+uai.8)

### Fixed

- A setting keeps the marks beside it. The converter and the export page wrote the value only, so a forced policy
  of `backup/backup_general_users` forced the value and left the site's `backup_general_users_locked`: whoever
  makes a backup could still change what the policy meant to lock. The same held for **Advanced**, **Required**,
  **Enabled** and the **Force** mark of the grade aggregation settings. **Convert or export again any policy that
  holds a setting with such a mark.** The export table lists each mark as a row of its own, forced or left out,
  and the export of the current site settings also reads the marks Moodle's presets do not carry.

## [2026121101] - 2026-12-11 (fork 1.0.1+uai.7)

### Fixed

- A time of day keeps its minutes. The converter and the export page wrote only the hour (for example
  `backup/backup_auto_hour`) and left `backup_auto_minute` out, so a forced policy locked the hour and kept
  whatever minutes the site had. **Convert or export again any policy that holds a time of day.** The export
  table lists the minutes as a row of their own, forced or left out.

## [2026121100] - 2026-12-11 (fork 1.0.1+uai.6)

### Added

- The initial files can be applied to a site that is already installed: the page **Apply initial settings**
  (Site administration > Plugins > Admin tools > Configuration as Code) shows, setting by setting, the current
  value, the initial value and what would happen, then writes; `cli/applyinitial.php` does the same (a dry run
  unless `--run`). Two modes: **Missing settings only** (settings without a value) and **Reset** (every declared
  setting). A run needs `moodle/site:config`, refuses the environments the policy synchronisation refuses and
  holds its lock, saves each value through the setting itself (validation, `config_log`, updated callbacks),
  and leaves forced settings, refused ones and values a setting would not keep as given. It writes only what its
  preview showed, and applies nothing while an initial file holds a statement that can
  change more than the one setting it assigns.

### Fixed

- Initial files now hold multiple choices, durations, file sizes, the weekend and the front page lists as the
  arrays core reads. Written as text, as 2026121002 wrote them, core ignored them at install, and a multiple
  select's settings page stopped with a TypeError. **Export again any initial file that holds one of these
  settings.** Settings core cannot take as an initial value (a time of day, a grade aggregation, emoticons, a
  non-empty list of users with a capability) are no longer offered as Initial on the export page.
- The export table no longer marks a duration holding core's default as changed.

## [2026121002] - 2026-12-11 (fork 1.0.1+uai.5)

### Added

- Initial settings beside forced policies: `policy/<environment>.initial.php` and `policy/common.initial.php`
  hold `$defaults[...]` lines in core's `local/defaults.php` format, and `applydefaults.php` loads them for
  the node's environment when the site's `local/defaults.php` includes it. Core then uses their values as
  the settings' defaults: written at install and when a setting first appears, and shown as "Default".
  Nothing applies them to an existing site yet. `default.initial.php` stands in only for an environment with
  neither an initial file nor a forced policy.
- The export page chooses setting by setting: after the source form, a table of every setting of the
  source grouped by the administration's sections, each marked **Initial**, **Forced** or **Leave out**,
  one by one or in batches with undo, with search, filters and counters. It starts from the choices of the
  deployed files of the environment, shows where the source's value differs from theirs ("Keep this",
  "Keep all the file values"), lists the lines of the deployed files the new ones would lose (never their
  values), and previews both files with what each adds, changes and removes, a download per file and the
  `local/defaults.php` lines. Long values are shown truncated, with a link to the setting's page when the
  source is this site. Every step posts the source again and the server builds every value from it. The
  plugins `common.php` disables start as Forced where the environment's file sets no list of its own, so a
  new list keeps them, and the preview says what a new list drops or replaces there; a refused preview or download
  returns to the table with the choices; a deployed file is read only up to the first line that can end it
  early or opens an alternative-syntax block.

### Changed

- The converter, on the page and in `cli/convertpresets.php`, leaves out the settings of themes other than
  Boost and settings that hold an uploaded file (site logos, theme images, any plugin's). The page reads the
  deployed policy files without running them.
- The export event records which file was downloaded.

## [2026121001] - 2026-12-10 (fork 1.0.1+uai.4)

### Added

- Site administration > Plugins > Admin tools > Configuration as Code > Export a policy: converts the
  site's current settings (every admin setting and the enabled state of the plugins whose type can be
  disabled), a preset stored in Site admin presets, or an uploaded preset XML file of at most 4 MB into a
  policy file for a chosen environment, shown on the page with what the conversion left out or asks to
  review, or downloaded. It runs the conversion of `cli/convertpresets.php`, writes nothing on the server
  (the file is deployed with the code) and logs each export ("Policy exported"). The plugin's settings
  page moved into a "Configuration as Code" category beside it; its address is unchanged.

### Changed

- A preset that declares a document type is refused by the converter, in the CLI and on the page, in
  any encoding (the parsed document is checked, not only its bytes): core never writes one.
- The generated policy's docblock says it came from a site admin preset, no longer naming the CLI.

- Release zips and GitHub downloads now carry `lang/pt_br`, with every other language in the
  repository: many sites install straight from GitHub. The package for the Moodle plugins
  directory stays English-only and is built apart.

## [2026120200] - 2026-12-02 (fork 1.0.1+uai.3)

Fixes of the second external security audit (2026-12-02; N1, R1, R2 as the audit gives them).

### Security

- The preset converter leaves out every setting the admin tree types as a password
  (`admin_setting_configpasswordunmask` and subclasses, `admin_setting_encryptedpassword`) whatever its name,
  every value shaped like a private key or an address with a password, and the names holding `pwd`,
  `api_key`, `private_key`, `encryptionkey`, `signingkey`, `accesskey` (core's `airnotifieraccesskey` was
  converted until now), `authkey`, `jwt`, `hmac`, `credential`, `bearer` or the word `dsn`; it lists `enablewebservices`,
  `enablemobilewebservice`, `webserviceprotocols`, `enrol_plugins_enabled` and `cronclionly` for review; a
  plugin setting declared with a mixed-case name finds its class (R1).
- The secret-value shape matches in linear time (it backtracked quadratically on a long value with many
  colons), recognises a private key whose label carries digits (`ED25519`), and a matching error counts as a
  secret (R2).
- The Behat detection before `lib/setup.php` also recognises the addresses of `$CFG->behat_parallel_run`, as
  `behat_get_run_process()` does. The other changes N1 asked for (a path boundary, the port from `HTTP_HOST`,
  hosts compared lower-cased, the constants' values) are declined: core's `behat_is_requested_url()` and
  `behat_is_test_site()` decide the same way, so a stricter answer here would load the environment's policy on
  a request core serves as the Behat site; a test now compares the two answers request by request.

## [2026120102] - 2026-12-01 (fork 1.0.1+uai.2)

Fixes of the external security audit of 2026-12-01 (A1, A2, M1-M4, B1-B3; ids as the audit gives them).

### Security

- The plugin allowlist task follows the synchronisation's environment rule whenever this node's policy
  forces `pluginallowlist` or `plugindenylist`: without the bootstrap, on a fallback, before an environment
  is accepted or on a node in another environment it changes no plugin and logs why. One decision,
  `policy_sync::environment_refusal_reason()`, serves both tasks (A1).
- The preset converter leaves out, with a message, every setting the admin tree types as a file, executable
  or directory setting (decided as core's own preset import decides it, with a name list for plugins not
  installed), the whole `tool_configascode` section, the names in core's `adminpresets/sensiblesettings`
  and narrow secret names; it lists `additionalhtml*`, `enabletrusttext`, `allowobjectembed`,
  `curlsecurity*`, `getremoteaddrconf` and `proxy*` for review (A2.1-A2.3).
- `xsendfile`, `xsendfilealiases` and `disableupdateautodeploy` join the keys config.php owns. The converter,
  the synchronisation and its log of refused names share one rule, `helper::is_bootstrap_name()`, so the
  `db*`, `session_*`, `alternative_*`, `phpunit_*` and `behat_*` prefixes are refused by the synchronisation
  too; a forced plugin key that is not a plugin name is not recorded, and a plugin name of `''` or `'0'` is
  never written (core's `set_config()` would put it in the core table) (A2.4).
- `applypolicy.php` answers a direct request with 403 before reading `$CFG`, and every policy and policy
  fixture ends on a direct request before its first statement (M1).
- The allowlist reads a multi-factor factor's own enabled setting, so a denied factor is really disabled;
  `factor_*` is refused like `auth_*`; a factor is kept while the other enabled factors, `factor_admin` left
  out, would weigh less than 100; a suspended administrator no longer keeps their authentication plugin
  enabled (M2).
- One byte that is not UTF-8 in a list is one invalid entry, not an empty list (M3).
- `cli/acceptenvironment.php` refuses when `ENV` is not set (`sudo` drops it) unless `--expected-env`
  names the environment the process applies; `ENV=common` is the default policy and a fallback (M4).
- `cli/convertpresets.php` refuses an `--env` value that would silently replace `policy/default.php`; a
  replaced policy keeps its mode without execute or world-write bits, and the reminder states the actual
  mode (B1.1, B1.2).
- The synchronisation never writes a value shaped like a private key or an address with a password, and
  masks it in `config_log`; `pem`, `x509`, `pepper`, `seed`, `pat` and `pin` are secret as whole words (B2).
- The status check never lowers an error to a warning when the sync task is off, and shows the hash and time
  rows, not forced values (B3.1, B3.2). A Behat web request gets the testing policy before `lib/setup.php`
  (B3.3). Comment and CLI text loses C1 and bidirectional controls (B3.6).
- The converter's path decision is a file class in the admin tree OR a path-like name, never the class alone;
  the name list gains the `search_solr` TLS file settings (`pathtounixsocket` is covered by `pathto*`). It falls
  back to core's default `sensiblesettings` list when the site's is absent or empty, and lists
  `logstore_database/db*` and plugin names ending in `host`, `url`, `server`, `endpoint` or `socket` for review
  (A2.1, A2.3).
- A password URL is a secret value with an empty user (`redis://:secret@host`) or a `/` in the password (B2).
- The weight-based multi-factor guard is documented as site-wide and counting conditional factors at full
  weight, and its log line says so (M2). The plugin-key pattern refuses a trailing newline (A2.4). The refusal
  of `--expected-env` names the environment the node resolved (M4). Tests pin the `$CFG` object half of the
  `applypolicy.php` guard and the Behat constants of the Behat site detection (M1, B3.3); gates g110-g122.

### Upgrade notes

- **Policy files a site wrote by hand need the guard line** at the top, or must start with
  `require_once(__DIR__ . '/common.php');` (which carries it); without it the file runs on a direct request:

  ```php
  defined('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED') || defined('MOODLE_INTERNAL') || die();
  ```
- **The preset converter** now refuses a setting whose name looks like a path even where the admin tree lists
  it as text (`antivirus_clamav/pathtounixsocket`, the `search_solr` TLS files), uses core's default
  `sensiblesettings` list when the site's is empty, and lists outbound and logging destinations of plugins for
  review (`logstore_database/db*`, names ending in `host`, `url`, `server`, `endpoint`, `socket`).
- **Sites that force `pluginallowlist` or `plugindenylist` in a policy file must have accepted the
  environment** (`cli/acceptenvironment.php --run` on a node of that environment): until then, and on any
  node whose environment is not the accepted one, the hourly allowlist task changes no plugin and logs why.
  Lists kept only in the database apply as before.
- **`cli/acceptenvironment.php` needs `ENV`**: run it as `sudo -u www-data ENV=prod php ...`. When `ENV` is not
  set the script refuses unless `--expected-env=<name>` names the environment the process applies
  (`--expected-env=default` to accept the default policy on purpose).
- **`ENV=common` now means the default policy** and counts as a fallback, so the synchronisation writes
  nothing on such a node; give it a real environment name.
- **The preset converter no longer converts** file, program and directory settings, the `tool_configascode`
  section or secrets; set those by hand (paths and secrets in `config.php`). It must run where the admin tree
  can be built; it sets the administrator as the CLI user for that.
- The synchronisation now also refuses core names with a `phpunit_` or `behat_` prefix, and denied factors
  are really disabled (previously a denied factor stayed enabled without a word): check a factor denylist
  before upgrading.
- The allowlist task log counts a denied plugin of a type that cannot be disabled as a skipped type, and a
  denied plugin of a type the allowlist names only once.
- No upgrade step: no stored data changes.

### Declined

- B1.3 (symlink target of the converter) and B1.4 (libxml flags): refuted; `rename()` replaces a link and
  the parser flags were tested.
- B3.5 (pin `uaiblaine/moodle-workflows` to a commit): the fleet pins only third-party workflows that
  receive a secret.
- B3.7 (`MOODLE_INTERNAL` in `db/install.php`, `db/upgrade.php` and the lang files): fleet rule, those files
  must not carry it.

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
