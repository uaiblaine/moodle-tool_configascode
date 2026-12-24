# Moodle Configuration as Code

`tool_configascode` brings Configuration as Code (CaC) to Moodle. Define your Moodle site and plugin settings in environment-specific policy files, deploy them through your existing configuration process, and let Moodle apply the correct configuration automatically at startup.

Every setting declared by a policy is forced. Since the policy is loaded before Moodle's `lib/setup.php`, policy settings are locked and cannot be changed through the Moodle administration UI. This gives Moodle teams a reliable way to protect critical configuration while keeping each environment consistent and manageable.

## This fork

This repository is a fork of
[martinholden/moodle-tool_configascode](https://github.com/martinholden/moodle-tool_configascode) that
supports **Moodle 5.3 only** (PHP 8.3+). Its default branch, `MOODLE_503_STABLE`, is upstream's `main`
with the changes listed in [FORK.md](FORK.md); bugs that are not specific to this fork belong upstream.

What an administrator needs to know before installing it:

- **Tables:** none. The plugin keeps no data of its own.
- **Capabilities:** none. The settings page (Site administration > Plugins > Admin tools >
  Configuration as Code > Settings) and the export page beside it need `moodle/site:config`, like
  every admin setting.
- **Settings:** four, in the plugin's settings page; each can also be forced from a policy file:
  - `tool_configascode/sync_policy_task_enabled`: when off, the scheduled policy synchronisation
    skips its work and says so in the task log. On by default.
  - `tool_configascode/enforce_plugin_allowlist_task_enabled`: when off, the scheduled plugin
    allowlist and denylist enforcement skips its work and says so in the task log. On by default.
  - `tool_configascode/pluginallowlist`: one plugin component per line (or `type_*`) to keep enabled;
    adding any entry manages the whole plugin type.
  - `tool_configascode/plugindenylist`: one plugin component per line to force disabled; it wins over
    the allowlist and takes no wildcards.
- **Scheduled tasks:** "Synchronise policy database state" every 15 minutes and "Enforce plugin
  allowlist" every hour (Site administration > Server > Tasks > Scheduled tasks).
- **Adhoc task:** "Apply the initial plugin lists", queued once when the site itself is installed and run at
  the first cron after it (see [Initial plugin lists](#initial-plugin-lists)); it records when it applied them
  in `tool_configascode/initialpluginsapplied`, a value of the plugin that is not on the settings page.
  "Apply the initial Dashboard" is queued the same way (see [Initial Dashboard](#initial-dashboard)) and
  records its run in `tool_configascode/initialdashboardapplied`.
- **Dependencies:** none beyond core.
- **After installing:** add the `applypolicy.php` include to `config.php`, before the line that
  requires `lib/setup.php` (see [Enable the policy loader](#enable-the-policy-loader)); without it the
  plugin loads no policy and the status check says so. The include reads
  `public/admin/tool/configascode/applypolicy.php`.
- **Export page:** Site administration > Plugins > Admin tools > Configuration as Code > Export a
  policy turns the site's current settings, a preset of Site admin presets or an uploaded preset XML
  file into two files, a forced policy and an initial file, chosen setting by setting in a table and
  previewed or downloaded (see [Exporting a policy from the
  administration](#exporting-a-policy-from-the-administration)); it writes nothing on the server, and
  each preview or download is logged ("Policy exported", without any setting value).
- **Initial settings (optional):** to use the initial files, add the `applydefaults.php` include to the
  site's own `local/defaults.php` (see [Initial settings](#initial-settings)). Without it the initial
  files are never read.
- **Command-line scripts:** `cli/convertpresets.php` turns a site admin preset into a policy file;
  `cli/acceptenvironment.php --run` makes the environment of the node it runs on the one the policy
  synchronisation follows (see [Several web nodes and environments](#several-web-nodes-and-environments)).
  Run it with `ENV` on the command line (`sudo -u www-data ENV=prod php ...`): `sudo` drops `ENV`, and
  without it the script refuses unless `--expected-env` names the environment the process applies.
- **Personal data:** none is stored (null privacy provider). The policy synchronisation copies into
  the database only the settings the policy file itself declares (the ones its include added to or
  changed in `$CFG`), never a value `config.php` forces on its own, and never a setting whose name
  looks secret (`pass`, `pw`, `secret`, `token`, `salt`, `credential`, `private`, and any name holding
  `key`, `hmac`, `dsn`, `bearer`, `jwt`, `cert`, `signing` or `encryption`, or the whole words `pem`,
  `x509`, `pepper`, `seed`, `pat` or `pin`), nor a value shaped like a private key
  (`-----BEGIN ... PRIVATE KEY-----`) or an address with a password (`https://user:password@host`): those
  stay forced from the files and are not written to `config`, `config_plugins` or the configuration log. Password policy settings such as `passwordpolicy` match that pattern too, so
  they are forced but not copied. A copied setting whose name looks sensitive (`hash`, `licence`,
  `signature`), or whose old value looks like one of those secrets, is logged with the value masked. The
  synchronisation never writes the core settings that decide who may log in or what code runs, or that
  `config.php` owns (`siteadmins`, `customscripts`, `themedir`, `pluginsdir`, `auth`, `registerauth`,
  `alternateloginurl`, `allowedip`, `blockedip`, `xsendfile`, `xsendfilealiases`,
  `disableupdateautodeploy`, `wwwroot`, `dataroot`, any `db*`, `session_*`, `alternative_*`,
  `phpunit_*` or `behat_*` name and the like); it logs each one it refuses.
- **Several web nodes:** the policy files are PHP files under the Moodle code directory
  (`dirroot`), so deploy them with the code to every node, and give every node the same `ENV` value
  and the same `config.php` include. The synchronisation records the environment it last wrote from
  and stops on a node whose environment differs, so a misconfigured node cannot overwrite the shared
  database with another policy. **No environment is recorded until an administrator accepts one**: a
  fresh install, and every existing site after upgrading to this fork, writes nothing until
  `php admin/tool/configascode/cli/acceptenvironment.php --run` has run once on a node whose `ENV`
  names the intended environment (the status check shows an error until then). `prod` and `prod.eu`
  both normalise to `prod`, so they share one stored environment and one policy file. A node whose
  policy forces `pluginallowlist` or `plugindenylist` changes no plugin either until its environment is
  the accepted one.
- **Direct requests:** `applypolicy.php` and the policy files sit under the web root. A direct request
  to `applypolicy.php` gets a 403 and a policy file ends before its first statement, but a web server
  rule can refuse them before PHP runs, and also hides which policy files exist, for example for nginx
  `location ~ ^/admin/tool/configascode/(applypolicy\.php|policy/|tests/) { return 404; }` or for Apache
  `RedirectMatch 404 ^/admin/tool/configascode/(applypolicy\.php|policy/|tests/)`.
  A policy file you wrote by hand must start with the guard line, or with `require_once(__DIR__ . '/common.php');`
  (which carries it), or it is served as a script on a direct request:

  ```php
  <?php
  defined('TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED') || defined('MOODLE_INTERNAL') || die();
  ```

## Why use this?

Moodle configuration is normally managed by site administrators through the administration UI. That is convenient for day-to-day administration, but it can make important settings difficult to audit, reproduce, and protect across multiple environments. Manual changes can also create configuration drift between development, staging, and production.

This plugin lets you manage selected Moodle configuration as deployable policy files instead. Policies can be reviewed, tested, promoted, and delivered by a separate configuration or deployment system; they do not need to live in the same repository as Moodle.

With `tool_configascode`, you can:

- protect security and operational settings from being changed in the UI
- apply different configuration baselines to production, staging, development, and local environments
- keep staging aligned with production while allowing development-specific exceptions
- make configuration changes repeatable and auditable
- reduce configuration drift by reconciling policy values with existing Moodle database settings
- manage plugin availability with environment-specific allowlists and denylists

The active policy is selected from the `ENV` environment variable and becomes the source of truth for the settings it declares. Policy values take effect immediately during Moodle bootstrap; the database reconciliation runs through Moodle cron.

The plugin supports the following standard environment values:

- `prod` - Used for your production environment
- `stage` - Used for your stage environment
- `dev` - Used for your development environment
- `local` - Used for a local development environment
- `default` - This is a fallback when the environment does not match any of the above.

The environment variable `ENV` is trimmed and lowercased before it is validated. Built-in environment names are matched by prefix, so `PRODUCTION` matches `prod`. A built-in prefix may also be followed by one dot and a non-empty safe suffix, so `DEV.local` matches `dev`. Unsafe characters or invalid dotted values fall back to `default`.

## Configuration as Code Policies

Policy files are ordinary PHP source files. They should be managed through a controlled review and deployment process, but do not need to live in the same repository as Moodle. They may be supplied by a separate configuration repository, deployment package, image, or mounted configuration volume. They are not generated database exports and they are not a replacement for secrets management.

Keep deployment-specific bootstrap values such as `DB*` settings, `dataroot`, and credentials in `config.php` or your secrets/deployment system. Use this plugin for the Moodle settings that should be declared consistently and promoted as code.

The Configuration as Code flow is:

1. Select an environment with `ENV`.
2. Load that environment's policy during `config.php` bootstrap.
3. Apply the policy's `$CFG` values immediately for the current request.
4. Reconcile matching existing database rows during cron, so the Moodle UI and database reflect the policy where possible.

The bootstrap application is immediate; database reconciliation is eventual and requires Moodle cron.

### Why is this different to 'Site admin presets'?
The [Site Admin Presets](https://docs.moodle.org/503/en/Site_admin_presets) functionality allows the site and plugin config values to be set, but it does not prevent a user with sufficient capabilities from changing the setting afterwards via the UI.

The plugin's policies are loaded before `lib/setup.php`, so Moodle treats every setting declared by a policy as `forced`. This is Moodle's standard way of preventing UI changes.

## Installation
Install the plugin in the normal Moodle way.

### Enable the policy loader
Update `config.php` so the policy is loaded before Moodle setup runs. Add the relevant include before `require_once(__DIR__ . '/lib/setup.php'); // Do not edit`.

Place it after any `$CFG->behat_*` lines: a Behat request is recognised before `lib/setup.php` from
`$CFG->behat_wwwroot` (and the addresses of `$CFG->behat_parallel_run`), so the Behat site gets the testing
policy, not the environment's.

```php
// Include the tool_configascode plugin policy code.
// Add a file_exists guardrail in case plugin is removed.
if (file_exists(__DIR__ . '/public/admin/tool/configascode/applypolicy.php')) {
    require_once(__DIR__ . '/public/admin/tool/configascode/applypolicy.php');
}

require_once(__DIR__ . '/lib/setup.php'); // Do not edit
```

## Create your policy files
Policy files live in the plugin's `policy/` directory (`public/admin/tool/configascode/policy/`).

Common files in this plugin are:

- `common.php` for shared settings used by multiple policies
- `default.php` for the fallback policy
- `prod.php`, `stage.php`, `dev.php`, `local.php` for environment-specific policies

Each policy file can declare settings that Moodle will treat as forced because the policy is loaded before `lib/setup.php`:

- set top-level Moodle config values using `$CFG->settingname`
- force plugin settings using `$CFG->forced_plugin_settings['pluginname']['setting']`
- define constants if needed
- remove config settings using `unset` for example `unset($CFG->forced_plugin_settings['pluginname']['setting']);`

Example:

```php
$CFG->forcelogin = 1;
$CFG->forced_plugin_settings['core_competency']['enabled'] = 0;
if (!defined('MYDEFINE')) {
    define('MYDEFINE', true);
}
```

### Custom policy files
You can create additional policy files if you need more environment names, such as `qa.php`.

For example, if you want a QA environment, copy `policy/prod.php` to `policy/qa.php` and adjust the settings for that environment.

Unlike the built-in environment names, custom policy files do not get prefix matching. Their file name must exactly match the trimmed, lowercase value of `ENV`, and may contain only ASCII letters, digits, underscores, and hyphens. A custom name that starts with a built-in name collapses to it: `prod-sandbox`, `prod_test` and `prod-dr` all load `policy/prod.php` and count as the `prod` environment, so name a sandbox `sandbox-prod`, not `prod-sandbox`. `common` is not an environment: `ENV=common` applies `default.php` as a fallback, so the synchronisation writes nothing.

So if `ENV` is set to `QA`, Moodle will load `policy/qa.php`. If `ENV` is set to `QA01` or `qa-test`, it will not match `qa.php` unless you create a matching file such as `qa01.php`.

For built-in names, a single dot is allowed only after the complete prefix and only when followed by a non-empty safe suffix: `DEV.local` and `PROD.container1` both resolve to their built-in policies. Dots are not allowed in custom environment names, and multiple dots or unsafe suffix characters cause the `default.php` policy to be used.

### Exporting a policy from the administration
Site administration > Plugins > Admin tools > Configuration as Code > Export a policy does the
conversion below in the browser, in three steps. First choose what to convert:

- **The current settings of this site**: every setting of the site administration as it is now, and
  which plugins are enabled (only the types that can be disabled; a disabled one goes to the denylist). It is
  read in memory, never written to a file, and a setting that holds a secret is read without its value, so it is
  listed as refused;
- **A preset of this site**: one stored in [Site Admin Presets](https://docs.moodle.org/503/en/Site_admin_presets)
  (the "Starter" and "Full" presets that come with Moodle hold only a few settings);
- **An uploaded preset file**: a preset XML file of at most 4 MB.

Name the environment and press **Choose settings**. The table lists every setting of the source, grouped
by the sections of the site administration, with its value, core's own default and, per row, **Leave out**,
**Initial** (written to `<environment>.initial.php`, an editable default) or **Forced** (written to
`<environment>.php`, locked in the administration). Rows can be marked one by one or selected and marked
together, with an undo; search, the section and choice filters and the counters narrow the list. The
table starts from the choices of the files already deployed for that environment, read without running
them: where the source's value differs from a file's, the new file takes the source's value unless you
tick **Keep this** (or **Keep all the file values**). The plugins `common.php` disables start as
**Forced** when the environment's file sets no list of its own, since a list of disabled plugins in the
new file replaces the common one; the preview names those a new list drops as removed, and warns when
`common.php` sets the list in a way the page cannot read. Lines of the deployed files the page cannot write
again (a hand-written secret, any other PHP) are listed by line and name, never with their value, before
you download, with the lines of a setting whose current value is refused and the second line of a setting
both files declare. The page reads a file only up to the first line that can end it early (a `return`,
`exit`, `die` or `goto`) or opens a block in the alternative syntax (`if (x):`); every line from there on
is listed as not read. Settings the safety rules refuse are shown without their value, with the reason. A disabled
plugin can only be forced (the denylist) or left out. Long values are shown truncated; when the source is
this site, **Open the setting** opens its settings page in a new tab.

When a preview or a download is refused, the table comes back with your choices, less those that can no
longer be marked, and the reason above it.

**Preview the files** shows both files, what each adds, changes and removes against the deployed one, what
the conversion left out and what it asks you to review, with a **Download** per file. **Back to the
settings** returns to the table with your choices. A forced policy locks every setting it holds, so mark
initial, or leave out, the settings administrators should keep changing.

The page never writes the files: policy files are code included on every request, so put the downloads in
`policy/` through the deployment that delivers the plugin to every web node. Each step sends the page only
which rows go where; the server reads the source again and writes every value from it. The environment
name follows the rules of `--env` below (`common` and names that would fall back to `default` are
refused), and the same safety rules decide what the files hold. A preset that declares a document type is
refused, in any encoding. An uploaded preset is kept in your draft files, which Moodle removes after a few
days: past that, the page asks you to upload it again.

### Converting a site preset file
You can use the command line utility `cli/convertpresets.php` to convert [Site Admin Presets](https://docs.moodle.org/503/en/Site_admin_presets) files into a policy file.

Pass the CLI a Site Admin Presets XML file and a target environment, for example:

```PHP
php public/admin/tool/configascode/cli/convertpresets.php \
    --source="mypresets.xml" \
    --env="myenv"
```

A time of day is two settings (`backup/backup_auto_hour` and `backup_auto_minute`): both are converted. On the export page they are two rows, each marked on its own, and neither can be initial.

The marks beside a setting are settings of their own too: **Locked** (`backup/backup_general_users_locked`), **Advanced** (`_adv`), **Required**, **Enabled** and the **Force** mark of the grade aggregation settings (`_flag`). They are converted with their setting. On the export page each is a row marked on its own, listed under its setting ("Changed or marked" shows the two together: a mark whenever its setting is shown, and a setting whenever one of its marks is changed or marked), and none can be initial, since Moodle takes a mark's default from the code.

- Moodle's presets carry only some marks. The export of the current site settings reads all of them from the database; a stored preset or an uploaded file holds only those it was saved with, which leaves out a list's **Locked** and the marks of the quiz and assignment defaults.
- The export of the current site settings leaves a setting on Moodle's list of sensitive settings out with its marks. Elsewhere a mark is judged by its own name: it holds no secret, so a password's **Advanced** or **Locked** can be forced though the password cannot.
- A forced value without its mark forces the value only: force **Locked** too when nobody may change it where the setting is used.
- The settings page does not show a forced mark as coming from the policy: unticking it there changes nothing.

This copies the preset's supported `$CFG` settings into a policy file and sets the disabled-plugin list through `tool_configascode/plugindenylist`. See [Plugin allowlist and denylist](#plugin-allowlist-and-denylist). Use `--replace` when you intentionally want to replace an existing policy file.

A plugin goes to the denylist when the preset records it as disabled in its type's own terms: a filter at "Disabled" (one "Off, but available" is enabled), a repository disabled outright (one enabled but hidden is enabled), any other type at 0. A preset made by Site admin presets records every multi-factor authentication factor and every log store as disabled, enabled or not, so the converter leaves those two types out of the denylist and says so in its output and on the export page: review them and add the ones to disable by hand. Only the export page's "The current settings of this site" writes their real state.

The generated file is PHP that every request includes, and a forced value wins at once, so the converter judges the preset before anything reaches the file. It writes every value with `var_export()` and skips, printing why:

- a setting or plugin name that is not lower-case letters, digits and underscores;
- the whole `tool_configascode` section: set the lists and task switches by hand in the policy (a preset could otherwise force `pluginallowlist` to `auth_none` or switch the tasks off);
- the core keys `config.php` owns or that decide who logs in or what code runs (`wwwroot`, `dataroot`, `dirroot`, `siteadmins`, `auth`, `customscripts`, `xsendfile`, `disableupdateautodeploy`, `db*`, `alternative_*`, `forced_plugin_settings` and the like);
- every setting that names a file, a program or a directory on the server: the ones the admin tree types as a file, executable or directory setting (`pathtophp`, `pathtodu`, `aspellpath`, `antivirus_clamav/pathtoclam`, `filter_tex/pathlatex` and so on, the settings core's own preset import guards with `preventexecpath`), and by name, whatever class the tree gives them (`pathto*`, which covers `antivirus_clamav/pathtounixsocket`, `ssl_cert`, `ssl_key`, `ssl_cainfo`, `ssl_capath` and the `alternatessl_` forms of `search_solr`, `aspellpath`, `geoip2file`, `filter_tex/path*`, `filter_algebra/path*`, `enrol_flatfile/location`), because plugins list file and socket paths as plain text settings; set those in `config.php` after checking them;
- the settings of every theme other than Boost (a theme keeps its look with its own tools), and every setting that holds an uploaded file (`admin_setting_configstoredfile` and its subclasses: the site logos, Boost's images and preset files, any plugin's), which a policy cannot carry;
- secrets: every setting the admin tree types as a password (`admin_setting_configpasswordunmask` and its subclasses, `admin_setting_encryptedpassword`), whatever its name; every name in core's "Settings with passwords" list (`adminpresets/sensiblesettings`, or core's default list when the site's is empty); names ending in `pass`, `password` or `_pw` or holding `_pass`, `pwd`, `secret`, `token`, `apikey`, `api_key`, `privatekey`, `private_key`, `encryptionkey`, `signingkey`, `accesskey`, `authkey`, `licensekey`, `licencekey` (with or without `_`), `jwt`, `salt`, `hmac`, `credential`, `bearer` or the word `dsn`; and any value shaped like a private key or an address with a password, whatever the name.

It converts but lists for review the core settings that put markup on every page or steer outbound requests and client addresses (`additionalhtml*`, `enabletrusttext`, `allowobjectembed`, `curlsecurity*`, `getremoteaddrconf`, `proxy*`), the core settings that open or close a way into the site (`enablewebservices`, `enablemobilewebservice`, `webserviceprotocols`, `enrol_plugins_enabled`, `cronclionly`), and the plugin settings that steer an outbound or logging destination (`logstore_database/db*` and plugin setting names ending in `host`, `url`, `server`, `endpoint` or `socket`). It names the source preset by its file name only, with control and bidirectional characters removed, and refuses the result unless it parses and holds nothing but settings. It checks the text against an allowlist of tokens (only `$CFG` and `$denylist` assignments, one `require_once` of `common.php` and `implode()`). It writes through a temporary file created with mode 0640 and renamed into place, keeping the mode and group of the file it replaces when there is one, without its execute and world-write bits, and prints the mode the file ended with and a reminder that the web server user must be able to read `policy/<env>.php`; it refuses `--env=common` (`common.php` is shared by every policy) and any `--env` value that is not a valid environment name, which would otherwise replace `policy/default.php`. It reads the admin tree as the site administrator. Generate the file where you build your release and deploy it with the code to every node.

### Initial settings
A forced policy locks what it declares. An initial file instead gives settings their **default**: the
value Moodle writes when it installs and when a setting first appears (a new plugin, a new version), and
shows as "Default" in the administration, where the setting stays editable. It is core's own
`local/defaults.php` mechanism, one file per environment:

- `policy/<environment>.initial.php` and `policy/common.initial.php` hold lines in core's format,
  `$defaults['moodle']['forcelogin'] = 1;` for a core setting and `$defaults['mod_lesson']['maxanswers'] = 3;`
  for a plugin's. The export page writes them; the stubs shipped with the plugin declare nothing.
- A value takes the form the setting's own page saves, which for some settings is an array, not the text the
  database holds: `['realname', 'username']` for a multiple select, `['email' => 1]` for multiple checkboxes,
  `['v' => 2, 'u' => 86400]` for a duration or a file size (a number and a unit in seconds or bytes), `[0, 6]`
  for the weekend. One written as the database holds it (`14400`, `'realname,username'`) is given that form
  when core reads it, for core's settings and every plugin's, when the setting would keep the value; a value
  that is no choice or no number stays as written, and core ignores it. A time of day (hour and minutes), a grade
  aggregation, the emoticons and a list of users with a capability (other than an empty one) cannot be initial
  values: force them, or set them by hand.
- The environment resolves as for the forced policy (`ENV`, the same normalisation), and
  `default.initial.php` is the fallback only when the forced layer falls back to `default.php`: the
  environment has neither `<environment>.initial.php` nor `<environment>.php`. An environment with a forced
  policy and no initial file gets no other environment's initial values. `common.initial.php` is loaded
  first, for every environment. A missing file is skipped.
- Core reads them only through the site's own `local/defaults.php`, which core includes when it builds the
  administration tree. Add these lines to it once per site (create the file if the site has none):

```php
if (file_exists($CFG->dirroot . '/admin/tool/configascode/applydefaults.php')) {
    require($CFG->dirroot . '/admin/tool/configascode/applydefaults.php');
}
```

  Lines after the include still win, so the site can keep its own defaults. During
  `admin/cli/install.php` the plugin is not installed yet but its files are there: run the installer with
  `ENV` set to have a new site born with the initial values.

#### Applying the initial settings to an installed site
Core reads these defaults only for a setting that has no value, so on a site already installed they change
nothing by themselves. **Site administration > Plugins > Admin tools > Configuration as Code > Apply initial
settings** applies them: choose a mode, press **Show what will happen**, check the table (current value,
initial value, what happens to each setting) and write. The command line does the same, as a dry run unless
`--run` is given:

```bash
sudo -u www-data env ENV=prod php admin/tool/configascode/cli/applyinitial.php --mode=missing --run
```

- **Missing settings only** (`--mode=missing`, the default) writes the declared settings that have no value.
  **Reset** (`--mode=reset`) writes every declared setting, replacing what was saved since.
- The values are those of `common.initial.php` and the environment's initial file on the node that runs it,
  read as text without running them. A line that is not a plain value, or that names a setting the export
  refuses (a secret, a path, a theme, a bootstrap key, this plugin), is listed and not applied, and so is the
  common file's value of a setting such a line names.
- A run writes only what its preview showed. Saving a setting can list others (enabling analytics adds its
  settings): the result says so, and the next preview judges them. A statement of an initial file that can change more than the
  one setting it assigns (an `if`, a loop, a whole component assigned at once, two assignments in one, an
  include) may change any of them, so nothing is applied while it is there. A value too long for its column
  can be opened whole before writing.
- It follows the policy synchronisation's rules, so it needs `applypolicy.php` in `config.php` and the node's
  environment accepted (`cli/acceptenvironment.php`), and it holds the same lock. It needs
  `moodle/site:config`.
- Each value is saved by the setting itself, as its settings page saves it: validated, written to the
  configuration log with the user (the main administrator on the command line), followed by the setting's own
  callback. Settings that `config.php` or the forced policy holds, settings this site does not list, and values
  a setting would drop or store only in part are shown and left alone. Advanced and locked flags are not
  touched on settings that already have a value. As on its settings page, saving a setting may change related
  ones, in either mode (enabling the mobile web service also enables web services).
- The page refuses to write when what it would do is no longer what it showed.

#### Initial plugin lists
An initial file can also enable and disable plugins when the site is born, with lists that work like the
allowlist and denylist settings (see "Plugin allowlist and denylist" below) but are applied once and stay editable
in the administration afterwards: nothing enforces them later.

```php
$initialallowlist = [];
$initialallowlist[] = 'mod_*';
$initialdenylist = [];
$initialdenylist[] = 'mod_lti';
```

- The entries, and what is refused, are those of the settings: a type named in the allowlist is managed whole,
  `type_*` enables every plugin of a type (in the allowlist only, never `auth_*`, `webservice_*` or `factor_*`; a
  wildcard in the denylist is a line that cannot be read), the denylist wins, and
  the same plugins are protected (`auth_manual`, `auth_nologin`, an administrator's authentication plugin, an
  enabled log store, this plugin, the last multi-factor weight). The export page writes the denylist: mark a
  plugin row **Initial**. Write the allowlist by hand: the export does not carry it into the new file, and lists
  its lines among those to copy before deploying.
- A setting's line whose value is not a plain literal is left out when it can neither change anything nor stop the
  file: it may use only quoted strings, numbers (with their sign), `true`, `false`, `null`, `getenv('NAME')`,
  `intval()`, `boolval()`, `floatval()` or `strval()` of one argument (no named argument), comparisons, `!`, `&&`,
  `||`, one `? :` at each level of parentheses, `??`, `.` and scalar casts. Any other line (one that uses a
  variable, an array, a constant, arithmetic, `trim()` or another function, or that reads or changes either list) is
  a line the plugin cannot judge: it might throw, which ends core's include of the file, or change what the plugin
  reads. The initial run refuses the file and the lists are not read. So does a file that does not parse, and so
  does a line calling one of those five functions when PHP's `disable_functions` lists it: a disabled function is
  undefined, and calling it throws. The plugin sees only the `disable_functions` of the process that runs the initial
  apply (the administration page on the web, `cli/applyinitial.php` and the scheduled task on the command line),
  while core includes the file in both: keep the same list in the web server's `php.ini` and the command line's.
- `$initialallowlist` and `$initialdenylist` are plain variables: when core includes the file through
  `local/defaults.php` they change nothing. The plugin reads them as text, never running the file. A list
  starts at its `= [];` line; each entry is a quoted string on a line of its own after it.
- An environment's initial file that starts a list replaces the list of `common.initial.php`, an empty list
  included; otherwise the common file's list applies.
- A list with a line the plugin cannot read as above (a function call, a variable, an entry before the list
  starts) is not applied at all, and the task log names the line; the other list is applied. A statement that
  could change any list (one that names no setting, an `if`, an include) leaves both out.
- When it is applied: installing the site queues the adhoc task **Apply the initial plugin lists**
  (`\tool_configascode\task\apply_initial_plugins_task`), because the plugin types installed after this tool
  (themes, local plugins, cache stores and others) do not exist yet when its install step runs, and Moodle writes
  the settings' defaults after every plugin. The first cron after the install runs it. It follows the policy
  synchronisation's rules: it needs `applypolicy.php` in `config.php` and the node's environment accepted
  (`cli/acceptenvironment.php`); until then, or while another process holds the synchronisation lock, it changes
  nothing, says why in the task log and tries again an hour later, or at the next cron once
  `cli/acceptenvironment.php --run` accepts the environment, which brings the waiting run forward. Once it has
  applied the lists it records the time in `tool_configascode/initialpluginsapplied` and never applies them again. Installing this plugin on a site
  that already runs, or upgrading it, queues nothing.
- Where the policy forces `pluginallowlist` or `plugindenylist`, the initial lists are still applied once, and
  the hourly allowlist task then applies the forced lists, which win.
- Nothing is applied on a PHPUnit or Behat site.

#### Initial Dashboard
`policy/<environment>.dashboard.php` holds the blocks of the default Dashboard and of the default My courses page
(the pages a user sees until they edit their own). There is no common file: each environment has its own.

```php
$dashboard['__default']['content'] = [
    ['block' => 'html', 'config' => ['title' => 'Welcome', 'text' => '<p>Start here.</p>', 'format' => FORMAT_HTML]],
    ['block' => 'myoverview'],
];
$dashboard['__default']['side-post'] = [
    ['block' => 'calendar_upcoming'],
    ['block' => 'recentlyaccesseditems', 'visible' => false],
];
$dashboard['__courses'] = [];
```

- `__default` is the default Dashboard and `__courses` the default My courses page; a page the file leaves out is
  left as it is, and a page written `[]` is emptied. Blocks are listed per region, in order; each entry has
  `block` (the block's name without `block_`), and optionally `visible` (`false` hides it) and `config` (its
  settings: text, numbers, `true`, `false`, `null`, the `FORMAT_` constants and arrays two levels deep).
- The plugin reads the file as text, never running it. Anything else in it (another key, a page or region written
  twice, a function call, a text holding `@@PLUGINFILE@@` or a byte that is not UTF-8, a file over 1 MB) makes the
  whole file unreadable: no page is written and the run names the line.
- A block this site cannot add is skipped and listed: not installed, disabled, not allowed on the Dashboard, a
  second one of a kind that allows one per page, or settings its own code saves (only the Text block and blocks
  that keep core's way of saving settings take `config`). So is a block whose settings hold a secret (the rule of
  the export), and a Text block whose settings are not the ones its edit form stores: only `title`, `text` and
  `classes` as text, `format` as one of the four text formats and `classes` as CSS class names, and a block that
  names records of a site (the RSS feed and random glossary entry blocks, a setting holding an id); the export
  leaves such a block out for the same reasons.
- A Text block whose text holds markup is noted for review with an excerpt of its text, in the command's plan and
  on the apply page: the Dashboard shows that markup to every user as written.
- **Missing** (`--mode=missing`) writes a page only while it still holds core's own blocks, by name, region and
  order (a block of them hidden or given settings still counts as core's own). **Reset** (`--mode=reset`) replaces
  every page of the file that differs from it. Blocks the theme requires are never touched.
- `--reset-users`, with `--mode=reset` only, then resets every user's own Dashboard to the new default, as
  **Reset Dashboard for all users** does; it cannot be undone. The dry run counts those Dashboards.
- A Text block can hold an upload marker such as `[Image to upload: banner.png]` where the source site had a file:
  the run lists each such block so the file can be uploaded by hand.

```bash
sudo -u www-data env ENV=prod php admin/tool/configascode/cli/applyinitial.php --dashboard --mode=reset --run
```

The same run has a page: the **Apply initial settings** page shows, under the settings, a section **Default
Dashboard and My courses page** with its own preview and button. In missing mode it lists each page, what it holds
now and what happens to it; in reset mode it draws each page now and after the run, region by region. Ticking
**Also reset every user's own Dashboard** (reset mode only) asks again on a page of its own, with the number of
Dashboards, before anything is written. The file itself comes from the **Export** page: its source **The default
Dashboard and My courses page** shows each page block by block, lets each block be in the export or left out and
each page be left out of the file, says which blocks cannot be exported and why (a block whose settings hold a secret never is: secrets stay in
`config.php`), and warns before an export that
holds a Text block; the last step shows `<environment>.dashboard.php`, compared with the deployed one, to copy or
download.

- It follows the rules of the other initial runs: `moodle/site:config`, `applypolicy.php` in `config.php`, the
  node's environment accepted, the synchronisation lock, and a run writes only what its preview showed.
- Installing the site queues the adhoc task **Apply the initial Dashboard**
  (`\tool_configascode\task\apply_initial_dashboard_task`), in missing mode and never resetting users' Dashboards:
  the file is the accepted environment's, accepted only after the install. It waits as the initial plugin lists
  do, is brought forward by `cli/acceptenvironment.php --run`, records its run in
  `tool_configascode/initialdashboardapplied` and never runs again. Nothing is applied on a PHPUnit or Behat site.

What the initial layer does not do:

- The apply page and `cli/applyinitial.php` without `--dashboard` apply settings only, never the initial plugin
  lists or the Dashboard; the settings part of the apply page never writes the Dashboard, which has its own
  section and button; the export page writes the initial denylist, not the allowlist.
- `cli/convertpresets.php` writes forced policies only; initial files come from the export page.
- The status check does not report the initial files.
- A setting both forced and initial takes the forced value.
- Nothing is loaded on a PHPUnit or Behat site.

### Recommended pattern
A practical deployment pattern is:

1. Keep core Moodle values such as `DB*` settings and `dataroot` in `config.php`, usually sourced from your external secrets or deployment system.
2. Put shared configuration in `common.php`; it is loaded first, so environment-specific files can override it later. For example you may choose here to disable settings related to `debugging`, such as `$CFG->debug=0` to fully disable it.
3. Put environment-specific values in `prod.php`, `stage.php`, `dev.php`, or `local.php`. For example you may choose here to enable settings related to `debugging`, such as `$CFG->debug = (E_ALL);` to fully enable it in yout `local.php` so you can get debug information on your `local` development machine.
4. Use `default.php` as a safe fallback if no environment-specific file exists.
5. Deploy the policy files through your configuration/deployment process and run cron to reconcile existing database rows.

## How it works
During `config.php` bootstrap, the plugin reads the `ENV` environment variable and normalises it to a policy name.

Examples:
- `prod001` becomes `prod`
- `STAGE-2` becomes `stage`
- `DEV.local` becomes `dev`
- `PROD.container1` becomes `prod`
- `local-dev` becomes `local`

The plugin then loads the matching policy file from the plugin's `policy/` directory.

If a matching policy file does not exist, the `default.php` policy is used instead.

> In BEHAT and PHPUnit, no environment policy file is applied. Instead, a dedicated testing policy is loaded so the plugin can prove it is resolving and applying a policy correctly without affecting normal lockdown settings. A Behat web request is recognised before `lib/setup.php` the way `lib/setup.php` recognises it: by the host, port and path of `$CFG->behat_wwwroot`.

While `config.php` includes the policy, the plugin records which settings the include added to or changed in `$CFG` and `$CFG->forced_plugin_settings`, with the values the policy gave them. That record is the only input of the synchronisation: values `config.php` sets on its own (database credentials, an SMTP password, a CLI-only `debug`) are forced as usual but never copied to the database. A setting the policy assigns the very value `config.php` already gave it is not seen as declared.

The plugin stores a SHA256 hash of the declared settings it writes in `tool_configascode/confighash`, the environment it wrote them from in `tool_configascode/configenv`, and the epoch time it last synchronised in `tool_configascode/configtime`.

Every 15 minutes, a scheduled task reconciles the declared settings and the values stored in the database. The forced values remain effective immediately from `config.php`; the database reconciliation is eventual and requires Moodle cron to be running.

The synchronisation writes nothing, and says why in the task log, when:

- the process did not include `applypolicy.php` from `config.php` (the status check is then critical);
- the environment has no policy file of its own, or `ENV` is not a valid environment name, so `default.php` stood in for it;
- another process holds the synchronisation lock (a core lock, shared by every node);
- no environment has been accepted yet (the status check is an error that names the command to run);
- the environment of the node is not the one the database was last synchronised from.

Each write goes to `config_log` with the value the row held before (read from the table, not the forced value).

### Several web nodes and environments

The synchronisation never records an environment by itself: until an administrator runs the command below, on a node whose `ENV` names the intended environment, it writes nothing, and the status check reports an error saying so. Afterwards a node whose `ENV` resolves to another environment, or to none, stops writing; the status check on that node reports the two environments as an error. `prod` and `prod.eu` normalise to the same environment (`prod`), so they share the stored environment, the hash and the policy file. When the change is intended (the first time, or the site moves from `stage` to `prod`, say), run on a node with the new environment:

```sh
sudo -u www-data ENV=prod /usr/bin/php admin/tool/configascode/cli/acceptenvironment.php --run
```

It records that node's environment and clears the stored hash, so the next run of the scheduled task writes the policy. Without `--run` it only shows both environments. Give `ENV` on the command line as above: `sudo` drops it by default, and a process without `ENV` applies the default policy. The script then refuses, unless `--expected-env=<name>` names the environment the process applies (`--expected-env=default` when the default policy is the one intended); a name given while `ENV` is set must match too.

When a node's policy forces `pluginallowlist` or `plugindenylist` (a key in `$CFG->forced_plugin_settings['tool_configascode']`, whatever its value), the hourly allowlist task follows the same rule: it changes no plugin, and says why in the task log, without the bootstrap, on a fallback, before an environment is accepted, or on a node whose environment is not the accepted one. Lists kept only in the database apply on every node as before.

A node that starts cold (empty local caches) and a cron that runs in a fresh container each include the policy through `config.php` like any request, so they record the same declared settings and environment as the others: the decision to write reads the database (the stored hash, environment and rows) and the lock, never a node-local file.

The policy sync and plugin allowlist enforcement tasks can each be paused from the Configuration as Code settings page. When a task is disabled, it skips its work and records that it was skipped in the task log; both tasks are enabled by default.

The policy hash and an explicit comparison of existing database rows avoid unnecessary database updates while still repairing settings changed manually after a previous sync.

Only existing `config` and `config_plugins` rows are updated, and only when their value differs. Rows are not created for new policy entries, and rows removed from a policy are retained as historical configuration.

> Any `define` constants are not persisted to the database.

## Checking which policy was applied
You can confirm the active policy in Moodle under `Site administration -> Reports -> System status`.

The status checks help verify that the expected policy is being applied, and confirm that the secure config bootstrap ran before `lib/setup.php`.

## Plugin allowlist and denylist
The plugin can also enforce an allowlist and denylist of plugins that support being disabled/enabled such as `Activity Modules (MOD)`. You configure these in `Site administration -> Plugins -> Admin tools -> Configuration as Code -> Settings`.

The `allowlist` is a newline-delimited list of plugins to `allow`, which means they will be enabled. Enter one complete plugin component name on each line:

```text
mod_scorm
mod_quiz
filter_activitynames
auth_cas
```

Adding a plugin component manages the entire plugin type. For example, allowing only `mod_scorm` and `mod_quiz` causes every other installed activity module to be disabled. Plugin types that do not support disabling are skipped.

To allow every installed plugin of a known type, use the type wildcard form `type_*`, for example:

```text
mod_*
```

The wildcard enables every installed and upgraded activity module that can be managed, and does not disable any of them. Only the complete `type_*` form is supported; partial wildcards and unknown plugin types are ignored. A wildcard takes precedence over concrete entries for the same type. Missing, uninstalled, unavailable, and non-actionable plugins are not changed.

The `denylist` is a newline-delimited list of plugins to explicitly `deny`, which means they will be disabled.

The `denylist` entries always override the `allowlist`, this means you can for example have all installed activity modules enabled by setting `allowlist` to `mod_*`, but then explicitly disable the `mod_scorm` activity module.

The `denylist` DOES NOT support wildcards.

Neither list disables `auth_manual`, `auth_nologin`, the authentication plugin of any active (not suspended) site administrator, an enabled log store, this plugin, or (while multi-factor authentication is on) a factor whose loss would leave the other enabled factors, `factor_admin` left out, weighing less than the 100 a login needs; such a plugin is left enabled and counted as protected in the task log. The weight check is site-wide: it cannot know whether each user can complete each factor, and it counts conditional factors (limited by IP range, cohort, role or capability, or ones a user must still set up) at their full weight, so an allowlist that leaves only conditional factors can still lock out the users they do not apply to; the task log says so on each kept factor. Other enabled authentication plugins stay manageable. The wildcards `auth_*`, `webservice_*` and `factor_*` are refused as invalid entries, since they would enable every authentication method (`auth_none` among them), every web service protocol, or every factor (`factor_nosetup` and `factor_grace` let users through without a second factor). `enrol_*` and `mod_*` are accepted: enabling every enrolment method (guest and self among them) or every activity is a product decision the wildcard states openly.

A line that is not a valid component, a byte that is not text included, is one invalid entry, logged and counted; the rest of the list still applies. A denied plugin of a type that cannot be disabled is logged and counted as a skipped type. Multi-factor factors are switched with their own enabled setting.

Each type is switched with its own states: a filter is disabled with "Disabled" and enabled with "On" (a filter that is "Off, but available" counts as enabled and is left alone); a repository is disabled outright, not hidden (an enabled but hidden repository counts as enabled); a log store is switched through the "Manage log stores" list.

These properties could also be set in a policy file using config settings:

```php
// Allow all installed activity modules.
// Build an array to improve readability, and then implode using "\n" delimiter.
$allowlist = [];
$allowlist[] = 'mod_*';

$CFG->forced_plugin_settings['tool_configascode']['pluginallowlist'] = implode("\n", $allowlist);

// Deny use of mod_scorm activity module.
// Build an array to improve readability, and then implode using "\n" delimiter.
$denylist = [];
$denylist[] = 'mod_scorm';

$CFG->forced_plugin_settings['tool_configascode']['plugindenylist'] = implode("\n", $denylist);
```

Moodle runs the plugin enforcement task hourly. For lists applied once when the site is installed and never
enforced afterwards, see "Initial plugin lists" above.

## Notes/Limitations
- The plugin does not store any personal data.
- In BEHAT and PHPUnit, the plugin uses `tests/fixtures/testingpolicy.php` to verify the policy-loading logic.
- Forced defaults can still be changed per activity instance when Moodle allows instance-level configuration. For example, setting `$CFG->forced_plugin_settings['scorm']['hidetoc'] = 3;` sets the SCORM default to `hidden (3)`, but an user with permissions to create a `SCORM Activity` can still choose any of the supported option.
