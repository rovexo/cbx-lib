# Before you upgrade — pre-flight for a customized site

> **Upgrading from CBX 3 to CBX 4 keeps your entire catalogue.** Products, pages, questions, answers, rules,
> calculations, prices, pictures and translations are all migrated automatically during the update. You do not rebuild
> anything. Customers, carts and orders stay, too.
>
> Not carried over: the settings of the ShapeDiver 3D viewer, which CBX 4 no longer has, and entries of the old
> **Options** list that no question used.
>
> This page is for sites with custom code or database tables of their own. A store without them needs a backup and a
> trial update on a copy.

Everything else in this guide is about amending code **after** the new core is in place. This page is
about the things that must happen — or at least be looked at — while the site still runs the **old**
core. It was written after a migration of a heavily customized site (about 500 customization classes,
3.5.0 → 3.8.37) in which every item below cost time. Two of them, §2 and §3, the update has handled by itself
since: every release of CBX 4.0 has both fixes.

> **The one fact this page rests on: core update scripts run before customization update scripts.**
> `ConfigboxUpdateHelper::applyUpdates()` collects both lists and runs
> `runUpdateScripts($regularScripts, …)` to the end, then `runUpdateScripts($customScripts, …)`. So
> nothing you put in `data/customization/updates/` of the release that carries the new core can get in
> ahead of a core script. If a core script will trip over something on your site — or will irreversibly
> mangle data because of it — the fix has to be a customization update script that is **deployed and
> run on the old core first**, as a release of its own. Call it the *pre-upgrade script*; its
> counterpart in the upgrade release is the *post-upgrade script*. §9 has skeletons of both.

Work through the sections in order on a **copy of production data**, not a dev fixture: most of what
follows only shows up with years of real rows.

| § | Check | If skipped |
|---|---|---|
| [0](#joomla-3) | Joomla 3: update Joomla first | the installer refuses the package and changes nothing |
| 1 | Forgotten local patches to core files | silently reverted by the upgrade |
| 2 | Foreign keys **held by** stock columns you retyped | nothing: the update leaves the column alone and logs it |
| 3 | Orphaned option strings | nothing: the update discards them |
| 4 | Your own FKs on the retiring tables | update 3.5.3 freezes (by design) |
| 5 | SQL views, triggers, routines | invalid on first use, no error before |
| 6 | SQL stored as data | reports/exports fail when next run |
| 7 | Raw SQL written for lax `sql_mode` | run-time errors, statement by statement |
| 8 | How you deploy: package install vs file sync | missing CLI, stale assets served |
| 9 | The two scripts | — |
| 10 | Proving nothing was lost | you debug things that were never broken |

---

<a id="joomla-3"></a>
## 0. A shop on Joomla 3: Joomla first, then CBX

CBX 4.2 runs on Joomla 4.0 and later. We recommend 4.4 or later: it is the bridge to Joomla 5, and Joomla itself no
longer maintains the versions before it. On Joomla 3 the installer stops with a message before it changes anything.

The order, on a copy of the website first:

1. **Back up** the files and the database.
2. **Update Joomla** from 3.10 to 4.4, with CBX 3 still installed. Joomla's own guide and its *Pre-Update Check* say what
   has to be ready (PHP, the database, the template, other extensions). CBX's pages may not work between this step and
   the next: put the website offline.
3. **Install CBX 4** over CBX 3. The catalogue, the customers and the orders come along, as described on this page.
4. **Update Joomla to 5 or 6** when you like. CBX needs no new installation for that.

The other way round does not work: a CBX 4 before 4.2 on Joomla 3 is a detour, for it has to be updated again after
Joomla.

**The new files were copied over CBX 3 by hand (FTP)?** CBX does not start, says so, and leaves the database alone. To go
back, delete everything in `components/com_configbox` **except the folder `data`** (pictures, files, customization), then
copy CBX 3's files there. Do not only copy CBX 3's files over the new ones: the new files that stay behind stop
CBX 3. The website then says that the files of two versions are mixed and what to delete; the database stays as it is.

Code of the store that Joomla 4 no longer has (`JFactory`, `JText` and the other names with a `J` in templates and in
the customization folder) is part of step 2. Joomla 4 still knows most of these names, Joomla 5
only through its plugin *Behaviour - Backward Compatibility*. Write the names with a namespace instead.

## 1. Diff your installed core against the pristine release of the same version

Core files are not yours to edit, and on a long-lived site somebody has edited them anyway — a
one-line fix in a Kenedo class, an endpoint added to a platform plugin, an extra output format. The
upgrade overwrites every one of them **without a trace**, and the behaviour they provided is gone.

```
diff -rq <pristine package of YOUR current version, unpacked> <installed component dir> \
  | grep -v "/data/"
grep -rlE --include='*.php' --include='*.js' "PATCH|HACK|CUSTOM|<your company or initials>" <installed component dir>
```

Do the same for the platform-side pieces the package installs (on Joomla: `plugins/*/configbox*`,
`administrator/components/com_configbox`, `cli/`). For every difference decide: is it **fixed in the new
core** (nothing to do — check, do not assume), does it **move into the customization layer**
(`system_overrides/`, a property type of your own, a template override), or is it an **upstream bug**
to report. The site this page comes from found ten patched core files nobody remembered.

One patch kind deserves its own line: **URLs that third parties hold.** The generic endpoint is
`/<frontname>/<controller>/<task>` with the frontname **`cbx-api`**; `/cbx-api/v1/…` (the REST API) and
`/cbx-api/mcp` (the MCP server) are taken, so do not name a customization controller `v1` or `mcp`. A
site that ran a locally patched or pre-release frontname gets no alias — webhook subscriptions, OAuth
redirect URIs and published API links answer 404 after the upgrade. Kenedo boots too late for a
customization to re-add a prefix; use an **internal** web-server rewrite (not a redirect — webhooks
POST), and move the registered URLs over time.

## 2. Foreign keys held BY a stock column you retyped

Update `3.6.5` realigns 187 stock columns to their canonical types. For a column that another table's
foreign key **points at**, it looks the referencing side up in `information_schema`, drops the key,
moves both sides and restores it — including keys from your own tables (`$alterColumnWithReferences`).
A key *held by* the column it is about to retype is the opposite direction. The update **skips such a column**, keeps
your type and your key, and names the constraint in the upgrade log.

> **Only before 4.0:** development versions up to September 2026 did not look at this direction and froze, as described
> below. With a release of CBX 4.0 you need neither the query nor the fix; the query still shows you which columns stay
> as you made them.

The shape that bites: a site turned a free stock column — `custom_1` … `custom_4` on the customers,
products or questions table — into `INT UNSIGNED` and keyed it to a table of its own. 3.6.5 wants the
column back as `varchar(255)`; MySQL answers *"Referencing column 'custom_2' and referenced column 'id'
in foreign key constraint … are incompatible"*; the script throws and **every further update is
frozen**.

Find them — foreign keys held by a core table that reference a table core does not own:

```sql
SELECT k.TABLE_NAME, k.COLUMN_NAME, c.COLUMN_TYPE, k.CONSTRAINT_NAME,
       k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE AS k
JOIN information_schema.COLUMNS AS c
  ON c.TABLE_SCHEMA = k.TABLE_SCHEMA AND c.TABLE_NAME = k.TABLE_NAME AND c.COLUMN_NAME = k.COLUMN_NAME
WHERE k.TABLE_SCHEMA = DATABASE()
  AND k.REFERENCED_TABLE_NAME IS NOT NULL
  AND (k.TABLE_NAME LIKE '%configbox\_%' OR k.TABLE_NAME LIKE '%cbcheckout\_%')
  AND k.TABLE_NAME NOT LIKE '%configbox\_external\_%'
  AND (k.REFERENCED_TABLE_NAME LIKE '%configbox\_external\_%'
       OR (k.REFERENCED_TABLE_NAME NOT LIKE '%configbox\_%' AND k.REFERENCED_TABLE_NAME NOT LIKE '%cbcheckout\_%'));
```

Also look at any stock column whose `COLUMN_TYPE` you know you changed, whatever it references.

**Fix — in two halves.** *Pre-upgrade script:* drop the key (the join property does not depend on the
constraint, so the old core keeps working). *Post-upgrade script:* null the values that cannot be ids,
`MODIFY` the column back to your type, clear dangling references, re-add the key. Both are in §9.
Longer term, move the reference into a side table of your own (`#__configbox_external_…`) — a stock
column's type belongs to core.

## 3. Orphaned option strings — handled by the update

On long-lived sites, texts of options that were deleted years ago are still in the database. Update `3.5.3` moves every
text that belongs to an answer, discards these leftovers and writes their number to the upgrade log. **There is nothing to
do.**

> **Only before 4.0:** development versions up to September 2026 let the leftovers replace the right titles. The rest of
> this section describes that, for sites that were upgraded with such a version.

**What happened.** Update `3.5.3` re-keyed the answer strings in `#__configbox_strings` (types 5 title,
15 description, 28, 60, 61 custom) from the *option* id to the *answer* id, in three statements: stage
the fanned-out rows (join to the xref), **delete the option-keyed rows by joining
`#__configbox_options`**, insert the staged rows `WHERE NOT EXISTS` an identical key. The delete only
reaches strings of options that still exist. On an old site, options were deleted over the years and
their strings stayed behind — dead weight, until now: option ids and answer ids share one number
range, so the leftover string of long-deleted option *N* is still there when the staged row for
**answer** *N* arrives, and the existing row wins. Answer *N* now carries a dead option's title.

On the site this was found on: 6,349 orphaned strings → 2,265 of 20,107 answers showed another
answer's title. The migration reports success. **After the run the correct texts are gone** — the
option-keyed originals were deleted — so the only repair is restoring a backup and upgrading again.

**Pre-flight** (on the old core; anything above zero needs the cleanup):

```sql
SELECT COUNT(*)
FROM `#__configbox_strings` AS s
LEFT JOIN `#__configbox_options` AS o ON o.`id` = s.`key`
WHERE s.`type` IN (5, 15, 28, 60, 61) AND o.`id` IS NULL;
```

**Cleanup** (pre-upgrade script; add the string types of your **own** option-keyed translatables to
the list — they have the same problem when you re-key them, see deep dive §3.8):

```sql
DELETE s
FROM `#__configbox_strings` AS s
LEFT JOIN `#__configbox_options` AS o ON o.`id` = s.`key`
WHERE s.`type` IN (5, 15, 28, 60, 61) AND o.`id` IS NULL;
```

Guard it with `ConfigboxUpdateHelper::tableExists('#__configbox_options')` so it is a no-op once the
collapse has run. `configbox:strings:purge` does this job on the new core — it does not exist on the
old one, which is exactly when you need it.

**Afterwards**, verify on the upgraded copy: a configurator page of a product with many answers shows
the right labels, and the read-only-document diff of §10 is clean.

## 4. Your own foreign keys on the retiring tables

Already documented — read it now rather than at the freeze: keys from `#__configbox_external_*` tables
onto elements / options / the xref are **removed and not re-created** (re-add them in the post-upgrade
script against `#__configbox_questions` / `#__configbox_answers`; ids are unchanged), and a key from a
table *outside* the `external_` convention onto a table 3.5.3 drops **freezes the migration** until you
remove it. [answers-collapse-deep-dive.md](answers-collapse-deep-dive.md) §3.8 and log entry 2026-07-20.

```sql
SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE()
  AND (REFERENCED_TABLE_NAME LIKE '%configbox\_elements' OR REFERENCED_TABLE_NAME LIKE '%configbox\_options'
       OR REFERENCED_TABLE_NAME LIKE '%configbox\_xref\_element\_option');
```

Before re-adding a key, delete or null the rows whose parent is gone: the constraint was out of force
for the length of the migration.

## 5. SQL views, triggers and routines

MySQL does not follow a table or column rename into a view. The view stays, looks fine in every
listing, and fails with **`ERROR 1356` … "references invalid table(s) or column(s)"** the first time
something selects from it — a BI export at month end. No code grep finds a view: its definition lives
in the database, with the real table prefix. Triggers and stored routines behave the same way.

Inventory, **before** (to know what you have) and **after** (to see what broke):

```sql
SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE();
SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE();
SELECT ROUTINE_NAME, ROUTINE_TYPE FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE();

-- the ones that mention anything this migration renames
SELECT TABLE_NAME FROM information_schema.VIEWS
WHERE TABLE_SCHEMA = DATABASE()
  AND VIEW_DEFINITION REGEXP 'configbox_(elements|options|xref_element_option|listings|xref_listing_product)|element_id|option_id|listing_id|billing(first|last|company)name|billing(city|zipcode|country|state|email|phone)|zipcode|samedelivery|vatin';
```

After migrating, select from every view once — `SELECT 1 FROM <view> LIMIT 1` — and treat an error as
a failed check. Rebuild a broken view with `CREATE OR REPLACE VIEW` from the post-upgrade script,
**keeping its output column names** (`u.billing_first_name AS first_name`) so its consumers do not
notice.

## 6. SQL stored as data

Report builders, export definitions, "saved queries" an operator typed into an admin form: SQL that
lives in a **row**, usually with the literal table prefix, naming `…_configbox_options` and
`xref_element_option`. It is invisible to every code grep, and the core data migrations rewrite rule
JSON and notification texts — not your SQL.

1. List the tables of yours that can hold SQL or table names (definition / settings / template tables).
2. Dump them and grep the **dump** with the cheat sheet's table and column stems:
   ```
   mysqldump <db> <table> [<table> …] | grep -nE "configbox_(elements|options|listings)|xref_element_option|xref_listing_product|element_id|option_id|listing_id|billingfirstname|zipcode"
   ```
3. Rewrite each hit in the post-upgrade script — an `UPDATE` keyed by the row's id **and** guarded by
   the old text still being there, so a re-run and an operator's later edit are both safe. The
   collapse usually *shortens* such a query: `options o JOIN xref x ON x.option_id = o.id JOIN elements
   e ON e.id = x.element_id` becomes `answers a JOIN questions q ON q.id = a.question_id`.
4. After migrating, `EXPLAIN` every stored query. It parses and resolves names without running the
   report; an error is a missed rename.

## 7. Raw SQL written for lax `sql_mode`

The CBX connection used to run with `sql_mode = ''`. It now sets the MySQL 8.0 defaults, including
`STRICT_TRANS_TABLES` and `ONLY_FULL_GROUP_BY` (`KenedoDatabase::createDatabaseLink()`; log entry
2026-07-27, which has the symptom table and the grep). On MariaDB `ONLY_FULL_GROUP_BY` is left out: leave it out
of the statement below as well when you test there. This one you *can* test before upgrading: run
the old site's customization SQL against a session with the new mode —

```sql
SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
```

— or put exactly that statement into `getPostDbConnectQueries()`
(`data/customization/system_overrides/getInitQueries.php`) on a **staging copy of the old site** and
click through it. Statements that fail there fail after the upgrade.

The same hook is the escape hatch afterwards: it runs *after* core sets the mode, so it can set it back
(Joomla and WordPress; Magento 2's connection class does not read it). Be honest with yourself about
what that buys: the whole site, core included, then runs in a mode core is no longer written or tested
for, and silent truncation and implicit zero-defaults are back. Use it to meet a go-live date, scope it
as narrowly as you can, and put its removal on the list.

## 8. How the new files get onto the server

**Installing the release package** through the platform's installer is the supported path: it
registers new extensions and, on Joomla, deletes the files this version retired
(`helpers/retired_files.txt`, log entry 2026-09-07).

**Syncing files** — a git-tracked docroot, rsync, unpacking the zip over the tree — does neither:

- **New platform extensions are not registered.** On Joomla the CLI suite arrives as a new
  `console`-group plugin (`plugins/console/configbox/`); after a file sync `configbox:migrate` answers
  *"command … is not defined"*. Discover and install it (`php cli/joomla.php extension:discover`, then
  `extension:discover:install`), and **enable** it in the plugin manager — a discovered plugin starts
  disabled.
- **Nothing is deleted.** Remove what `helpers/retired_files.txt` lists, and — easy to miss — the old
  core's **`*.min.js` / `*.min.css`** if your repository tracks them. With "use minified" on, CBX serves
  the `.min` files as they are - it does not compare them with their sources - so an old `.min.js` left
  behind is served instead of the new source. Sync
  with deletion (`rsync --delete` against the unpacked package, excluding `data/`), or rebuild the
  minified files.
- **Migrations still do not announce themselves.** Run `configbox:migrate --status` after the sync
  (CHEATSHEET, "Migrations do not announce themselves").

**Hand-rolled bootstraps.** A site-owned CLI script that builds the Joomla application by hand (cron
jobs rendering mail or PDF views) worked on 3.x because the component was a legacy one. CBX 4 ships a
namespaced component class, and the first `KLink::getRoute()` — which every view render reaches —
fatals with `Class "Joomla\Component\Configbox\Administrator\Extension\ConfigboxComponent" not found`
unless the bootstrap registers the extension namespaces: `$app->createExtensionNamespaceMap();` right
after creating the application. HTTP requests and `cli/joomla.php` are unaffected, so **no smoke test
finds this** — run each cron script once by hand.

## 9. The two scripts

Both are ordinary customization update scripts (`../technical/com_configbox_migrations.md`): numbered,
idempotent, every step guarded by what it finds.

```php
// data/customization/updates/<n>.php — PRE-UPGRADE. Deploy and run on the OLD core, as its own release.
$db = KenedoPlatform::getDb();

// §4: a key of a table of your own onto a table update 3.5.3 drops (tables named #__configbox_external_* need nothing)
$db->setQuery("SELECT `CONSTRAINT_NAME` FROM `information_schema`.`KEY_COLUMN_USAGE`
	WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = '#__yourshop_option_extras'
	  AND `COLUMN_NAME` = 'option_id' AND `REFERENCED_TABLE_NAME` IS NOT NULL");
if ($name = $db->loadResult()) {
	$db->setQuery("ALTER TABLE `#__yourshop_option_extras` DROP FOREIGN KEY `".$name."`");
	$db->query();
}
```

```php
// data/customization/updates/<n+1>.php — POST-UPGRADE. Ships WITH the new core; runs after all core scripts.
//  1. only after an upgrade with a version before 4.0, §2: retype the stock column again, clear dangling values,
//         re-add the key (ConfigboxUpdateHelper::getFkConstraintName($table, $column) === '' is the guard)
//  2. side-table value columns become NULLable                      (CHEATSHEET §10 Trap 3)
//  3. option appends fan out onto the answers via answers.option_id  (deep dive §3.8)
//  4. your own option-keyed strings are re-keyed - through a staging table, never in place:
//     option ids and answer ids overlap, and a marker in ConfigboxSystemVars guards the re-run
//  5. §4: foreign keys 3.5.2 / 3.5.3 removed come back, on the successor tables
//  6. §5: CREATE OR REPLACE VIEW for every view the renames broke
//  7. §6: UPDATEs for SQL stored as data
```

Two idempotence traps from the real scripts: guard a data move with a **marker** you set after the
rows were copied, not with "the column exists" (a run that added the column and then failed would
never copy); and a re-keying statement that is correct once is destructive twice.

On a fresh install core migrates to current first and only then runs your historical scripts — so the
pre-upgrade script must tolerate a schema where its tables are already gone (the `tableExists()` guard
above). See "Ordering" at the end of the [CHEATSHEET](CHEATSHEET.md).

## 10. Proving nothing was lost

**Diff a read-only document, old site against new.** Pick (or write) something that walks the whole
catalogue and emits plain data — a product export, a JSON product description, a price list: every
question, answer label, SKU, custom attribute and rule. Build it on the old-core site and on the
upgraded copy of the same database, normalise what legitimately differs (URLs, the renamed rule
vocabulary), and diff. Zero unexplained differences is the strongest statement you can make about the
collapse; a dropped property file (CHEATSHEET §10 Trap 4) and a missed string
re-keying all show up here and nowhere else.

**Baseline HTTP status codes before debugging any 500.** Request every menu path and every endpoint
of yours on the old site and on the new one, and diff the status codes. Several alarming answers on
the upgraded site — a task-only controller called without a task, a view without its required
parameter — turn out to be byte-for-byte identical on the old core. It takes minutes and removes most
false alarms.

**Render every admin screen headlessly.** A CLI process passes the admin gate, so
`configbox:run-task <controller> display --user=<admin>` and `… edit id=<n> --user=<admin>` render
every list and form of yours without a browser — dozens of screens in minutes. Filter parameters
contain `$` (`filter_<model>$<property>`): quote them for every shell layer. A per-model deep check
(`getRecords()` with a limit, `getRecord()`, `getBodyAdmin()` of every property) finds missing property
templates and broken joins that merely loading the property definitions does not.

**Clear the cache after every fix to a property customization**, or you will verify the cache instead
of your fix (`configbox:cache:clear`).

**Read the three logs** in `logs/configbox/`: `configbox_upgrade_errors.log` (what the migrations did
and removed), `configbox_errors.log` (grep `Skipping customization function`), and
`configbox_deprecated.log` (every `Admin*` model name still requested).
