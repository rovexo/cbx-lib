# com_configbox — Database Schema Upgrades & Migrations

> **Scope:** how CBX creates and evolves its database schema — the runtime migration runner, the
> version ledger, fresh-install bootstrapping, the per-version update scripts, the idempotent-DDL
> toolkit, and how a developer adds a migration · **Last reviewed:** 2026-08-02

Paths are relative to `docroot/components/com_configbox/`. Update scripts, the console commands and a store's own
code call the engine as `ConfigboxUpdateHelper` (`helpers/update.php`) - that name stays, with every method it
had. Since 4.2 the class only forwards: the code is in the services of `src/Framework/Updates/` and
`src/Framework/Database/Schema/` (§0a).

---

## 0. Overview

CBX does **not** ship schema changes in the Joomla installer. Instead it carries a set of
**versioned PHP update scripts** that are applied **at runtime**, idempotently, tracked by a version
number stored in the database. This means a code update (new files on disk) automatically brings the
schema up to date on the next request, on every platform (Joomla/Magento/WP/standalone), without a
manual SQL step.

Two parallel tracks exist:
- **Product migrations** — `helpers/updates/*.php`, tracked by sys-var `latest_update_version`.
- **Customization migrations** — `<customization dir>/updates/*.php`, tracked by sys-var
  `latest_customization_update_version` (so a customer's own schema changes evolve independently and
  survive product upgrades). The customization dir is **per platform** — exact paths in §7.

---

## 0a. Where the code is

`ConfigboxUpdateHelper::method()` is what scripts write, and it keeps working unchanged. Each method forwards to a
service (namespace `Rovexo\CbxCore\`), which new code asks for with `Cbx::get()` or takes in its constructor:

| Service | Does | The old name's methods |
|---|---|---|
| `Framework\Updates\Updates` | Applies what is pending, now: `apply()` gives `done`, `nothing_pending`, `busy` or `frozen` | `applyUpdates()`, `updatesArePending()`, `runUpdateScripts()` |
| `Framework\Updates\UpdateStatus` | What is pending and why nothing runs, without changing anything (`get()` gives a `PendingUpdates`, `toRecord()` the old array) | `getPendingUpdates()` |
| `Framework\Updates\UpdateScripts` | The scripts of a folder, in version order, and which have not run | `getUnprocessedUpdateScripts()`, `getUpdateScriptVersions()`, `sortFiles()` |
| `Framework\Updates\UpdateTracks` | The two series: the folder of each and the system variable with its version | - |
| `Framework\Updates\UpdateFreeze` | The stop after a failed script: sets it, says what failed, clears it | `unblockUpdates()` |
| `Framework\Updates\UpdateProgress` | The script that is running; moves a series on when a script ended | `getScriptInProgress()` |
| `Framework\Updates\UpdateNotes` | Lines a script leaves for the person who runs the updates; `configbox:migrate` prints them (below) | - |
| `Framework\Updates\UpdateLock` | The lock in the database | `isUpdateLockHeld()`, `getUpdateLockName()`, `acquireUpdateLock()`, `releaseUpdateLock()` |
| `Framework\Updates\FreshInstall` | The baseline for a database without the component | `canInstallFresh()`, `installFresh()` |
| `Framework\Updates\SystemVariablesTable`, `DataFolderAccessRules`, `SchemaMilestones` | The ledger's table, the `.htaccess` files of `data/`, one question about the schema's state | `ensureSysVarsTableExistence()`, `ensureDataAccessRules()`, `taxRatesTellEmptyFromZero()` |
| `Framework\Database\Schema\SchemaReader` | The questions a script guards its change with (§5) | `tableExists()`, `tableFieldExists()`, `getColumnNames()`, `getTableFields()`, `getTableList()`, `getCbxTableNames()`, `getFkConstraintName()`, `keyExists()`, `getKeyNames()` |
| `Framework\Database\Schema\TableCharsets` | The target character set and collation (§4a), the check and the repair | `TARGET_CHARSET`, `TARGET_COLLATION`, `getNonConformingCharsetTables()`, `convertTableToTargetCharset()` |
| `Framework\Database\Schema\SchemaConnection` | Sends the schema statements of all of the above | - |

**A script that has something to tell** adds a line to `UpdateNotes`. `configbox:migrate` prints it as
`[NOTE]` or `[WARNING]` before its last line, and the MCP tool `cbx_apply_migrations` returns it in `notes`.
An update that runs with a page request prints nothing, so a line that matters also goes to the log. The
table rename (`3.8.800`) uses it for the views it made again, a view it could not make again and a trigger
that names a renamed table. A store's own script may do the same:

```php
\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Updates\UpdateNotes::class)
	->add('12 rows of #__my_table had no country and were set to the store\'s.', \Rovexo\CbxCore\Framework\Updates\UpdateNotes::WARNING);
KLog::log('12 rows of my_table had no country and were set to the store\'s.', 'upgrade_errors');
```

Three things to know about them:

- **Nothing is remembered about the schema.** Every question is a statement, as it always was: a script asks, changes
  the table and asks again. The only thing kept for the length of a request is the script in progress
  (`UpdateProgress`); the list of a folder's scripts is kept in the ConfigBox cache (§1).
- **Schema statements go as text through the classic connection** (`KenedoPlatform::getDb()`, `setQuery()`), in
  one class, `SchemaConnection` - not as prepared statements through `Framework\Database\Database`. On purpose:
  the statements are, word for word, the ones every supported server has run for years, `#__` in them is
  replaced the way scripts expect (in the whole text, inside quotes too), and no statement is kept prepared
  across an `ALTER TABLE` (which older servers can answer with "needs to be re-prepared"). A host with a
  connection of its own replaces this one class.
- **A store can change one of them** with a class of the same path in its customization folder, e.g.
  `src/Framework/Updates/UpdateTracks.php` in the namespace `CbxCustom\Framework\Updates`, which extends the
  component's class and overrides one method (`com_configbox_service_classes.md`, in `docs/customization/`).
  No events are fired around updates: they run before a store's observers can be relied on.

---

## 1. When migrations run (the trigger)

`ConfigboxUpdateHelper::applyUpdates()` is invoked on **every request**, early in the boot:
- `observers/System.php` → `ObserverSystem::onConfigboxInitialized()` calls `applyUpdates()`
  (`observers/System.php`), except on **Magento 2**, where migrations run from the module's Setup
  script instead.
- It is also exposed via `Rovexo_Cbx_KenedoLoader::applyUpdates()` (`KenedoLoader.php`) for host integrations.
- A host that wants to apply updates at a moment of its own (a deployment step, a queue worker) makes the same
  one call: `Cbx::get(\Rovexo\CbxCore\Framework\Updates\Updates::class)->apply()`.

What the boot needs for it: the `src/` class loader and the container, which `initKenedo()` registers before any
Kenedo class is loaded, the platform object with its database connection, and the cache helper. The check loads
the forwarding class and thirteen small service classes. With nothing pending it sends five statements, the same
five as before the move (is the system variables' table there, and four reads of a system variable), reads the
two lists of scripts from the cache, and takes no lock.

Running on every request is cheap in the steady state: the first thing `applyUpdates()` does after
the lock/flag checks is compare the stored version against the available scripts and return
immediately when there's nothing new. The list of available scripts is remembered in the ConfigBox cache
with the folder's times, its inode and the ConfigBox version (`UpdateScripts::getVersions()`) and read from disk again as soon as they
differ, so a script that is uploaded runs on the next request; whether something is pending is never
remembered. A folder that changed in the last ten seconds is always read. (The check went from about 2.7 to
0.3 ms per request with 250 scripts.)

**Opting out of the boot-time run.** Define `CB_SUPPRESS_AUTO_UPDATES` *before* booting Kenedo and
`ObserverSystem::onConfigboxInitialized()` skips `applyUpdates()`. This exists for callers that need
to own the timing — specifically the migration CLI commands: without it, merely booting to run
`configbox:migrate --status` would apply the migrations the operator asked only to *inspect*, and a
failing script would surface as a raw bootstrap stack trace instead of the command's diagnostics. It
must be a constant rather than a flag on `ConfigboxUpdateHelper`, because that class does not exist
until the boot registers its autoload entry.

---

## 2. The version ledger (`#__cbx_system_vars`)

State is a simple key/value table:
```sql
CREATE TABLE IF NOT EXISTS `#__cbx_system_vars` (
  `key`   varchar(128) NOT NULL,
  `value` text NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```
`ensureSysVarsTableExistence()` (the service `SystemVariablesTable`) **self-heals** by creating this table if missing,
so the migration system can bootstrap itself. It makes the table under its **old** name on purpose: a new
store begins with the old table names and update script `3.8.800` renames all of them, this one included.
After it a small table of the old name stays beside `#__cbx_system_vars`, for releases from before the rename.
Keys used:
- `latest_update_version` — highest product update applied.
- `latest_customization_update_version` — highest customization update applied.
- `failed_update_detected` — set to `'1'` if a migration threw (see §6).
- `failed_update_script` — the version string of the script that threw, so the freeze can name it.
- `failed_update_error` — the exception class, message and file:line of that failure.

Values are read/written via `ConfigboxSystemVars::getVar()/setVar()` (new code: the service
`Rovexo\CbxCore\Framework\Data\SystemVariables`, `get()` and `set()`). The table is read every time, so a
value written by SQL is seen by the next read.

---

## 3. Fresh install bootstrap

On a brand-new install, `canInstallFresh()` (the service `FreshInstall`, `isPossible()`) detects the empty state and
`installFresh()` (`FreshInstall::install()`) lays down a **baseline schema** rather than replaying a decade of incrementals. The
baseline version is `FreshInstall::getBaselineVersion()` (currently `3.6.3`) and names the bundle in
`helpers/updates/complete/`. In this order:
1. Executes `complete/<baseline>_ddl.sql` — the full baseline DDL, using the standard `#__` prefix
   placeholder, split on `;` and run query-by-query. Because of that split,
   the DDL file must never contain a `;` inside a comment or string literal. FK checks are switched
   off around creation (tables are ordered alphabetically, not by dependency).
2. **Normalizes the charset**: loops `getNonConformingCharsetTables()` through
   `convertTableToTargetCharset()`. The baseline DDL is deliberately collation-free (that is what
   makes it portable), so the tables it just created inherited whatever the server's default is; this
   pass brings them all to `TARGET_CHARSET`/`TARGET_COLLATION` (§4a) so a fresh install does not
   immediately trip the dashboard's charset health check. On an empty DB the `ALTER`s are instant.
3. `require`s `complete/<baseline>_dml.php` — baseline seed data (DML as PHP).
4. Sets `latest_update_version` to the baseline right after DDL+DML — BEFORE the files step — so a
   files-step failure cannot send the fresh baseline schema through the historic script chain.
5. `require`s `complete/<baseline>_files.php` — baseline filesystem setup.

The two PHP files find `$db` (the connection) and `$baselineVersion` as variables, like an update script (§4).

From there, only incremental scripts newer than the baseline run (§4). (Consequence: incremental
scripts *older* than the baseline never run on fresh installs — they exist only to migrate old
installations forward.) The repo's `deployment/database.sql` is a full Joomla+CBX dump used to
seed a dev site; the canonical product baseline for installs is the `complete/` set.

**Rebasing the baseline** (done 3.3.3.10 → 3.6.3 in July 2026): dump the schema of a DB that has
every migration applied (`mysqldump --no-data`), strip charset/collation table options and
per-column echoes (fresh installs inherit the DB default, as always), replace the dump's real prefix
with `#__` ONLY in table-name contexts (`CREATE TABLE`/`REFERENCES`/`CONSTRAINT` — a blanket replace
would corrupt the commerce2 `cbx_*_party_id` COLUMN names on the carts table), add `IF NOT EXISTS`,
and check for
semicolons inside comments/strings. The DML carries the seed logic forward (plus any seed inserts
newer scripts introduced); pure data transforms of existing rows are no-ops on an empty DB and stay
out. Verify by round-tripping the DDL through the exact `explode(';')` semantics into a scratch DB
and diffing columns/indexes/FKs against the source schema via information_schema.

---

## 4. Incremental update scripts

The core loop (`UpdateScripts::getPending()` + `Updates::runScripts()`; the old names
`getUnprocessedUpdateScripts()` and `runUpdateScripts()` forward to them):
1. Read the stored version (defaults to `0.0.0` if unset).
2. List every `*.php` in the updates dir, sort by **`version_compare`**.
3. Keep those whose filename version is **greater than** the stored version.
4. `require` each in order; after each file, bump the sys-var to that file's version.

**A script numbered below the stored version never runs** - not the first time either. One that is added
late with a number lower than a script that already shipped is skipped, without a word, on every
installation that ran the higher one. Number a new script above everything that is out (§8).

**What a script finds around it.** The scripts are `require`d inside one function, so they share its
variables, and existing scripts rely on that. It is kept exactly:

- `$db` is the connection (`KenedoPlatform::getDb()`). Some twenty core scripts use it without making it.
  New scripts make their own (§8), which costs nothing and reads better.
- `self` is `ConfigboxUpdateHelper`: `self::tableExists()` and `self::TARGET_COLLATION` work. There is no `$this`.
- `$version`, `$fileToProcess`, `$filesToProcess` and `$keyLatestInstalledVersion` are the loop's own. A script
  that assigns `$version` changes what is stored as the series' version when it ends (`2.4.0.php` does; the next
  script that runs through sets the right one again). Do not use these names in a script.
- A variable one script sets is still there in the next script of the same run. Give yours names of their own
  and never rely on one from another script: on the next installation the two run in different requests.
- The SQL mode of the connection is `''` while scripts run and the strict one afterwards. After a script that
  failed it stays `''` for the rest of that request.

So each file is named for the version it brings the schema to — e.g. `3.4.1.1.php`, `3.5.0.php` —
and is applied exactly once, in version order. There are 150+ such scripts in `helpers/updates/`,
starting at `1.0.0`; **the highest file name is the newest shipped version** (also the
"newest shipped" line of `configbox:migrate --status`), so count and ceiling are read off the
directory, not off this page.

### What an update script is
A plain PHP script (guarded by `require __DIR__.'/guard/older_cbx.php';` in its second line, which stops an older
CBX that finds the script, and by `defined('CB_VALID_ENTRY') or die();`) that does whatever the change
needs — DDL, data backfill (DML), or filesystem work — using the platform DB handle. There is no
declarative DSL; it's imperative PHP. Examples from the repo:

**Filesystem-only change** (`helpers/updates/3.5.0.php`): creates the MaxMind GeoIP data folder and a
readme — migrations aren't limited to SQL.

**Adding a column (the canonical pattern for a new Kenedo property)** —
`helpers/updates/3.8.840.php` (the first of its steps):
```php
<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_config_ai') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_config_ai', 'ai_translation_model') == false) {
    $db->setQuery("ALTER TABLE `#__cbx_config_ai` ADD `ai_translation_model` VARCHAR(64) NULL DEFAULT ''");
    $db->query();
}
```

New scripts use the `cbx_` names. Scripts from before update 3.8.800 still have the old ones
(`#__configbox_…`, `#__cbcheckout_…`); leave them as they are.

**Modifying a column** (`3.4.1.2.php`): wraps the `ALTER … MODIFY COLUMN` in a
`tableFieldExists(...) == true` guard so it's safe to re-run and safe on installs where the column
isn't present.

The recurring theme is **idempotency**: every script checks current schema state before changing it,
so re-running (or running against a slightly divergent install) is harmless.

### 4a. Character set and collation — `utf8mb4` / `utf8mb4_unicode_ci`

**Every CBX table and text column is `utf8mb4` with the `utf8mb4_unicode_ci` collation.** The pair is
declared once, in code:

```php
ConfigboxUpdateHelper::TARGET_CHARSET   = 'utf8mb4';
ConfigboxUpdateHelper::TARGET_COLLATION = 'utf8mb4_unicode_ci';
```

Those two constants are the single source of truth — the dashboard health check
(`src/Store/Models/DashboardModel.php`), the admin charset fixer (`views/admincharsetfixer`), the
`configbox:charset` CLI command and the fresh-install normalize pass (§3) all read them. Never
hardcode a different collation beside them.

`utf8mb4_unicode_ci` is chosen over `utf8mb4_0900_ai_ci` **deliberately**: `_0900_` exists only on
MySQL 8 (not on MySQL 5.6/5.7, not on any MariaDB), whereas `_unicode_ci` is available on every
platform CBX supports, and it matches Joomla's own default collation. `utf8`/`utf8mb3` is not an
option — it is 3-byte and cannot store emoji or parts of CJK.

**A `CREATE TABLE` in an update script must spell the collation out:**

```sql
) ENGINE=InnoDB;                                                    -- OK: inherits the DB default
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;                            -- WRONG, and silently so
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci; -- write this
```

The middle form is the trap. Naming a charset **without** a `COLLATE` clause does not inherit the
database's collation — it takes *that charset's server-dependent default*: `utf8mb4_0900_ai_ci` on
MySQL 8, `utf8mb4_general_ci` on 5.7, `uca1400_ai_ci` on recent MariaDB. The statement that looks
most explicit is the one that drifts per server, and nothing complains at creation time. The damage
surfaces later: comparing or joining a column across two collations fails with **`Illegal mix of
collations`**, which can be months after the table was added.

This is not hypothetical. Scripts `3.7.2`, `3.7.5`, `3.7.6` and `3.7.7` omitted the clause, so the
six chat-advisor and AI-config tables sat on `utf8mb4_0900_ai_ci` while the other ~64 were
`utf8mb4_unicode_ci` — on fresh installs too, since the baseline is `3.6.3` and those scripts run
*after* the normalize pass. `3.8.3.php` is the repair, and doubles as the model for any normalize
step: loop `getNonConformingCharsetTables()` through `convertTableToTargetCharset()`, which is
idempotent because the first call returns only tables that actually deviate.

Auditing or repairing an install:

```bash
php cli/joomla.php configbox:charset --status   # list non-conforming tables, change nothing
                                               # (non-zero exit, so a deploy step can gate on it)
php cli/joomla.php configbox:charset            # convert them; safe to re-run
```

---

## 5. The idempotent-DDL toolkit

`ConfigboxUpdateHelper` provides schema-introspection helpers (all `#__`-prefix aware) so scripts can
guard their changes:

| Helper | Use |
|--------|-----|
| `tableExists($table)` | guard `CREATE TABLE` / dependent changes |
| `tableFieldExists($table, $col)` | guard `ADD`/`MODIFY COLUMN` (queries `INFORMATION_SCHEMA.COLUMNS`) |
| `getColumnNames($table)` / `getTableFields($table)` | inspect columns/definitions |
| `keyExists($table, $keyName)` / `getKeyNames($table, $col)` | guard index changes (`SHOW INDEX`) |
| `getFkConstraintName($table, $col)` | find a FK constraint name before dropping/altering it |
| `getTableList($withPrefixPlaceholders)` | enumerate the database's tables |

Use these instead of assuming a prior state — installs in the wild diverge (manual edits, partial
upgrades, the parallel customization track).

They forward to `Framework\Database\Schema\SchemaReader` (`hasTable()`, `hasColumn()`, `getColumnNames()`,
`getColumns()`, `hasKey()`, `getKeyNames()`, `getForeignKeyName()`, `getTableNames()`); scripts keep the old
names. What to know about the answers, all unchanged:

- A table name is taken with the `#__` placeholder or with the real prefix. A table or column that is not there
  is `false`; `keyExists()` of a table that is not there is `NULL`, `getKeyNames()` an empty list,
  `getFkConstraintName()` an empty text. `getTableFields()` of a table that is not there throws.
- `getFkConstraintName()` compares with `LIKE`: `%` and `_` in a name are wildcards. The key and foreign-key
  questions do not escape what they are given - pass names, never input.
- Names compare as the database compares them: column and key names without regard to case, table names
  according to the server's `lower_case_table_names`.

---

## 6. Safety: locking & failure handling

**Concurrency lock.** `applyUpdates()` first runs a cheap, lock-free pending check
(`updatesArePending()`) — on the countless requests where the install is up to date, that is the
whole cost. Only when work is pending does it try to acquire a **MySQL advisory lock**
(`GET_LOCK`, non-blocking, name hashed from schema + table prefix in `getUpdateLockName()`).
Exactly one process wins and migrates; losers log a skip line to `upgrade_errors` and return
`'busy'`. The winner **re-checks pending work under the lock** (the racer it beat may have just
finished it). The lock lives in the database — the resource actually being protected — so it also
guards multi-webserver setups, and MySQL releases it automatically if the holding connection dies,
so a killed process can never freeze future update runs. (Earlier versions used a tmp-file marker;
it was not atomic, was per-host, and a stale marker after a hard kill silently blocked all updates.)

**Fail-stop.** If any script throws, `applyUpdates()` catches the `Throwable`, sets
`failed_update_detected = '1'`, logs the message + file/line + trace to the `upgrade_errors` log,
releases the lock (a `finally` block guarantees it), and rethrows. While that flag is set, **all future migration runs are
skipped** until an admin investigates and clears it — this prevents a half-applied schema from being
repeatedly hammered. The admin **Dashboard** surfaces "failed upgrade" as a critical issue
(`src/Store/Models/DashboardModel.php`).

Because there is **no down-migration / rollback** concept, the guard-and-fail-stop approach is the
safety net: scripts must be forward-only and idempotent.

**Diagnosing a failure.** Each script logs a line to `upgrade_errors` *before* it runs
(`UpdateProgress::scriptStarts()`), which is the only breadcrumb left when a script kills the process outright —
OOM, `max_execution_time`, a segfault — where no catch block ever executes. On a caught failure the
version in flight is recorded to `failed_update_script` and the exception to `failed_update_error`,
so the freeze can explain itself long after the fact.

**Lifting the freeze.** Nothing clears `failed_update_detected` automatically; it is an explicit
operator decision. Use the CLI:

```
php cli/joomla.php configbox:migrate --status              # what is pending / why it is frozen (changes nothing)
php cli/joomla.php configbox:migrate:unblock --dry-run     # explain the block, incl. the log tail
php cli/joomla.php configbox:migrate:unblock               # clear the freeze (prompts unless -n)
php cli/joomla.php configbox:migrate -v                    # apply, with full failure diagnostics
```

`configbox:migrate:unblock --skip-version=<v>` additionally moves the version pointer so that script
and everything below it counts as applied **without running** — the escape hatch for a script that
cannot be made to pass because its effect is already in the schema. It is a loaded gun: if the schema
does not actually match, later migrations fail in more confusing ways. Prefer fixing the script.
`--track=customization` targets the customization pointer instead of the core one.

---

## 7. Customization migrations

Customers/integrators get their own track so their schema changes don't collide with product
upgrades: drop versioned `*.php` scripts into the **customization dir's `updates/` folder**.
That dir is a different place on each platform (`KenedoPlatform::getDirCustomization()` is the
authority):

| Platform | Custom migration scripts live in |
|---|---|
| Joomla | `components/com_configbox/data/customization/updates/` |
| WordPress | `wp-content/plugins/configbox-customization/updates/` — a **separate plugin directory**, deliberately outside the `configbox` plugin so it survives plugin updates |
| Magento 2 | the `Rovexo_CbxCustomizations` module's `customizations/updates/` dir (resolved via the module reader; without that module installed there is no customization dir) |

`applyUpdates()` runs them with the same logic, tracked by
`latest_customization_update_version`. This pairs with the other
customization-dir extension points (custom models, property definitions via
`model_property_customization`, rule conditions, calc terms — see the other docs).

---

## 8. How to add a migration (developer workflow)

To add, say, a new column backing a new Kenedo property:

1. **Pick a version** higher than the newest file already in `helpers/updates/` — equivalently, the
   "newest shipped" line of `configbox:migrate --status`. Do **not** derive it from the
   `<version>` in `administrator/components/com_configbox/configbox.xml`: the manifest is not bumped
   per migration and lags far behind the update scripts (it reads `3.4.0` while shipped scripts are
   well past that) — a script versioned off the manifest would sort *below* already-applied ones and
   never run.
2. **Create `helpers/updates/<version>.php`** with an idempotent change:
   ```php
   <?php
   require __DIR__.'/guard/older_cbx.php';
   defined('CB_VALID_ENTRY') or die();
   $db = KenedoPlatform::getDb();
   if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_questions', 'my_new_flag') == false) {
       $db->setQuery("ALTER TABLE `#__cbx_questions` ADD `my_new_flag` VARCHAR(1) DEFAULT '0'");
       $db->query();
   }
   ```
3. **Use `#__` as the table prefix placeholder** (the DB layer rewrites it at query time), and the
   tables' names of today, `#__cbx_…`. The scripts before `3.8.800` name the tables as they were called
   then (`#__configbox_…`, `#__cbcheckout_…`) and stay as they are: the database class translates a name to
   the one the database has, in both directions.
4. **Add the matching property definition** to the model's `getPropertyDefinitions()` (see
   `com_configbox_kenedo_mvc.md` §4) so the column becomes a real field in form/list/SQL.
5. If shipping a new baseline, also update the `complete/` DDL/DML so fresh installs include the
   change without replaying the incremental.
6. Test by bumping a dev install: the script runs on the next request and `latest_update_version`
   advances to your file's version.

**Conventions & cautions**
- **Forward-only & idempotent** — guard every DDL with the introspection helpers; assume re-runs.
- **No destructive changes without guards** — dropping columns/tables is irreversible (no rollback).
- **Keep scripts fast and self-contained** — they run inline on a normal request.
- **Don't reorder/rename** already-shipped scripts — version order + the stored ledger assume stable
  filenames.
- A failed script halts the whole chain until `failed_update_detected` is cleared, so make scripts
  defensive (check before you change).

---

## 9. Relationship to packaging/installer

The Joomla component installer (`administrator/components/com_configbox/installer_file.php`) does
**not** carry the schema - all schema/version work happens through this runtime migration system, which
is why simply deploying new component files (e.g. via the git submodule) is enough to evolve the
database on the next request. Its postflight removes the files of earlier versions
(`helpers/retired_files.txt`), runs `applyUpdates()` so the admin who pressed Install sees a failure
rather than a visitor, purges the caches and removes legacy modules.

**The stale helper on a web upgrade.** In an upload through Extensions > Install, the system plugin has
already loaded the *old* `ConfigboxUpdateHelper` before the new files are copied, and PHP cannot reload
it. An old runner then `require()`s the new scripts, and the first one that calls a helper method the old
class lacks dies (a 3.4.2 install stopped at 3.8.3, which calls `getNonConformingCharsetTables()`; 3.4's
runner catches only `Exception`, so the admin read "the database update FAILED"). The installer therefore
checks whether the helper in memory is older than its file on disk (`helperInMemoryIsStale()`: loaded,
and the file was written during this request) and, if so, leaves the migrations to the next page load and
says so. CLI installs boot the new code and migrate in the same run. It also calls
`ignore_user_abort(true)`, so an admin who closes the tab during the upload does not stop a migration
half way.

---

## 10. Summary

- Migrations are **runtime, idempotent, forward-only PHP scripts**, applied automatically on each
  request and tracked in `#__cbx_system_vars` (old name `#__configbox_system_vars`).
- Fresh installs get a **baseline** (`complete/<baseline>_*`, currently `3.6.3`) then incrementals;
  existing installs replay only the scripts newer than their stored version.
- A **lock** prevents concurrent runs; a **fail-stop flag** halts the chain on error (surfaced on the
  dashboard); there is **no rollback**.
- Schema introspection helpers (`tableFieldExists`, `keyExists`, …) make scripts safe to re-run.
- Adding a field = a versioned `helpers/updates/<version>.php` migration **plus** a property
  definition on the model.

---

## See also

- `com_configbox_cli_commands.md` §1.2–§1.3 — `configbox:migrate`, `configbox:migrate --status` and
  `configbox:migrate:unblock`, the operator-facing side of this engine (deploy gating, failure
  diagnostics, the `--skip-version` escape hatch).
- The **`configbox-migrations` skill** in the dev tooling (the CBX dev sites' `.claude` setup) —
  the authoring workflow for writing, running and debugging update scripts; use it before writing
  or debugging a migration.
- `com_configbox_kenedo_mvc.md` §4 — the property definition that pairs with a new column.
