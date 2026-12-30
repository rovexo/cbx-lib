# CBX CLI command suite

> **Maintenance contract:** this document is the reference for the CLI suite and must change in the same
> commit as the commands. If you add, remove or change a command, an option, an argument, a default, an
> exit code, or a `ConfigboxCliHelper` method: update §1 (the command's section), §4 (the reference
> table and the exit codes), §2 (if the architecture changed), and the command's own help in `describe()` - then run
> `configbox:docs:reference` and commit the regenerated reference pages with it (its `--check` fails otherwise).

> **Scope:** the `configbox:*` and `cbx:*` console commands — every command in detail, how they are built and how
> each website system gets them · **Last reviewed:** 2026-12-28

CBX ships its command line as classes of the component, written once for all website systems. Joomla's console,
`bin/magento` and WP-CLI each run the same classes through a small adapter
([§5 The other hosts](#5-the-other-hosts)).

> The examples in §1–§4 are written as Joomla calls them (`php cli/joomla.php configbox:cache:clear`). §5 has the
> table of what is typed differently on Magento and WordPress.

---

## 1. The commands

All commands are run through the Joomla console binary from the site root:

```
php cli/joomla.php <command> [arguments] [options]
```

All commands live under the `configbox` namespace, grouped by area (`cache:`, `config:`, `sysvar:`):

| Command | What it does |
|---|---|
| `configbox:cache:clear` | Clear all CBX caches. |
| `configbox:uploads:sweep` | Remove the upload files no cart position, order or session names any more (`--dry-run` to only report, `--min-age=<hours>` to shorten the one-day grace period); the maintenance cleanup runs the same sweep. |
| `configbox:materials:verify` | Run every reference configuration of the materials lists (or one product's with `--product=<id>`) and report per reference whether it still gives what it is supposed to; exit 1 when one differs (`--stale-fails` counts a stale one too). |
| `configbox:materials:sync` | Import parts from the part sources: every active source as the schedule runs them, or one with `--source=<id>` (`--mode=full` or `incremental`); exit 1 when a source failed (cron-able - §1.21). |
| `configbox:webhooks:deliver` | Send the webhook deliveries that are due (queued ones, and failed ones up for a retry); `--now` sends everything pending or failed, `--limit=<n>` caps the pass, `--test=<id>` sends the test event to one webhook instead (exit 1 when the receiver refused) (cron-able - §1.21). |
| `configbox:vatids:recheck` | Ask VIES again about the VAT IDs of the quotes and orders marked "VAT ID not verified" (last 60 days); `--limit=<n>` caps the pass (default 50). Records the answers, never changes a tax. Cron-able - §1.21. |
| `configbox:tracking:send` | Send the waiting conversion events to Google Analytics or the store's server container; `--limit=<n>` caps the pass (default 200). Does nothing while the browser reports. Cron-able - §1.21. |
| `configbox:translation:run` | Go on translating the catalogue with the store's AI model, for the languages somebody started under Languages. `--seconds=<n>` ends the run (default 240). Billed by the AI provider. Cron-able - §1.21. |
| `configbox:configurationlinks:prune` | Empty the short links to a configuration whose time is up (their selections go, their files are left to the upload sweep) and remove the ones expired more than a year ago. No options. The maintenance cleanup does the same. Cron-able - §1.21. |
| `configbox:shipments:update` | Ask the carriers where the parcels of the orders are that have not arrived yet. Needs an active account with a carrier that gives a status. The maintenance cleanup does the same. Cron-able - §1.21. |
| `configbox:agentlog:prune` | Remove the agent activity entries that are past their retention (Settings); `--dry-run` only counts, `--days=<n>` and `--detail-days=<n>` use other figures for this run (0 = keep). The maintenance cleanup does the same - §1.19c. |
| `configbox:agentlog:link` | Link earlier agent activity to the quotes and orders it led to (the 3.8.96 update did it once; new ones are linked as they are made). Idempotent - §1.19d. |
| `configbox:secrets:rotate` | — | `--dry-run` (old secret from `CBX_OLD_SITE_SECRET` or standard input) | `ConfigboxSecretRotation::rotate()` |
| `configbox:sampledata:seed` | Fill a dev or demo store with the sample data every platform shares: `--layer=demo\|suite\|all`, `--section=<a,b>`, `--dry-run`, `--reset`, `--report`; refuses a store not marked as dev/demo without `--force` (§1.19d). |
| `configbox:search-index` | Magento only: write every ConfigBox product's search text (title, SKU, descriptions, product lists, questions and answers, a store's own fields) into the Magento products that sell it, per store view (attribute `cbx_search_text`), for Magento's Catalog Search. Changes in the catalog update it by themselves; run it after installing or after raw SQL. |
| `configbox:company-members:link` | Magento only: tie the members of ConfigBox company accounts that ConfigBox knows no Magento customer of to their customer, where it is certain (the member's e-mail address is that of exactly one confirmed customer, and no other ConfigBox person names that customer), so that the customer area's Orders tab lists their Magento orders. Without `--apply` it only lists what it would do; the rest is listed with the reason. Runs once by itself on the upgrade that brought it. |
| `configbox:engine:status` | Which engine this install runs: vocabulary set, pinned sources version, served directory or encoded bundle, what the bundles were encoded from, and whether that matches (exit 1 when it does not). |
| `configbox:platform:check` | Ask the website system everything CBX needs from it and say what is wrong (`--all` for every check, `--without-database`) - §5.4. |
| `configbox:migrate` | Apply outstanding CBX migration (update) scripts (`--status` to only report). |
| `configbox:migrate:unblock` | Lift the freeze a failed migration puts on the update system — explained, confirmed, logged. |
| `configbox:charset` | Convert CBX tables to the recommended character set / collation (`utf8mb4_unicode_ci`); `--status` to only report. |
| `configbox:run-task` | Run a CBX controller task from the CLI, exactly as the `/cbx-api/` endpoint runs it over HTTP. |
| `configbox:mcp` | Run an MCP (Model Context Protocol) server on stdio so an AI assistant can work with the catalog and the store through typed tools. It works with the key in `CBX_KEY`, never with the server key; `--scope` (`<area>:<level>`, e.g. `catalog:manage`), `--preset` and `--read-only` narrow what the key may do. The same tools are served over HTTP at `POST /cbx-api/mcp`, where the key sent with the request decides. Documented separately in `com_configbox_mcp_server.md`. |
| `configbox:config:get` | Read a CBX setting value. |
| `configbox:config:set` | Set a CBX setting, validated exactly like a UI save. |
| `configbox:config:list` | List all settings with type, editability and current value. |
| `configbox:sysvar:get` | Read a value from the low-level system-vars store. |
| `configbox:sysvar:set` | Write a value to the system-vars store. |
| `configbox:sysvar:list` | List all system-vars. |
| `configbox:generate-types` | Regenerate the typed record classes and JSON schemas from the models' property definitions (`--check` to only verify). |
| `configbox:docs:reference` | Write the generated reference pages (every MCP tool, webhook event and CLI command) into `docs/technical/reference/` (`--check` to only verify, `--lint` to list thin descriptions). |
| `configbox:strings:purge` | Remove translation rows whose record no longer exists (`--status` to only report). |
| `configbox:strings:check` | Fail when two translatable fields share a language type (`--list` for every type in use). |
| `configbox:customization:check` | Fail when the customization folder no longer fits this version of the component (`--notes` for what still works under an old name, `--dir` for another folder, `--json`). |
| `cbx:key:create` | Make a key: for the store, for a member of staff, for this server or for a customer. Shown once (§1.10). |
| `cbx:key:list` | The keys with what they may do, their owner, expiry and last use. No key is shown. |
| `cbx:key:revoke` | End a key for good. |
| `cbx:key:server` | Whether the server key works, the key every command runs with; `--reset` makes a new one. |
| `cbx:signin:reset` | Let the only full administrator of a store set up a lost passkey or app again (§1.10a). |
| `configbox:client:create` | Set up a machine client that buys for one customer (OAuth `client_credentials`). `--revoke` turns one off. |
| `configbox:punchout:account` | Set up, list or turn off the PunchOut accounts (OCI / cXML) purchasing systems sign in with. |
| `cbx:key:permissions` | The permissions and presets a key can hold, from the code that checks them. `--json` for scripts. |
| `configbox:api:export` | Write the API description as OpenAPI, a Postman collection and an HTML reference. |
| `configbox:chatadvisor:analyze` | Write lessons-learned reviews for idle, unanalyzed chat advisor conversations (cron-able - §1.21). |
| `configbox:chatadvisor:relay` | Send vendor-stakeholder recommendations to the vendor's collection endpoint (opt-in; `--dry-run` previews the envelope; quotes are their own switch, and every attempt is logged per recommendation). |
| `configbox:payments:poll` | Re-ask poll-capable payment providers about pending payments — the lost-return/webhook recovery (cron-able - §1.21). |
| `configbox:recommendations:remind` | Send the daily reminders about recommendations: overdue ones to their people and the supervisor, the daily list of new ones (cron-able, hourly - §1.21). |
| `configbox:agentpay:refund` | Refund a payment an AI agent made with a delegated credential (ACP, UCP) through the provider that charged it; `--cancel` cancels one still waiting for 3-D Secure (§1.13). |
| `configbox:product:export` | Export products (by `--sku` or `--id`) into a transfer package for another install; `--list` shows what there is (§1.14). |
| `configbox:product:import` | Import a transfer package, adding (`--mode=new`) or replacing (`--mode=exact`); `--dry-run` runs the check only (§1.14). |
| `configbox:custom` | Run, or list, the site's own commands from the customization layer (§6). |

### 1.0 Also in the back office and over MCP

**The rule:** what a store owner or their staff manage must be doable in the back
office; the CLI is the second door for scripts and automation, and the MCP tools the third, for the
back-office assistant and outside AI agents. All three call the same helper function. Developer and
operations tooling stays CLI-only, but where staff would look for the same information, the back office
shows it.

| Command | Kind | Also in the back office | Also over MCP |
|---|---|---|---|
| `punchout:account` | management | Commerce > PunchOut and purchase orders: *New PunchOut account*, *New secret*, *Revoke* (an account of a system access: System accesses) | `cbx_create_punchout_account`, `cbx_list_punchout_accounts`, `cbx_new_punchout_secret`, `cbx_revoke_punchout_account` |
| `key:create` / `key:list` / `key:revoke` | management | Keys: *New key*, the lists, *Revoke* | `cbx_create_api_key` (never wider than the caller), `cbx_list_api_keys`, `cbx_revoke_api_key` |
| `key:permissions` | reference | Keys: the permissions and presets of the form | the tool descriptions |
| `key:server`, `signin:reset` | server | - (a colleague resets a sign-in under Permissions > People) | - |
| `client:create` | management | System accesses: approve a customer's request (the client is made then), end an access. Making a client for a customer who has not asked: CLI only for now | - |
| `licence:refresh` / `licence:status` | management | Licence and add-ons: *Check now*, the state | - |
| `product:export` / `product:import` | management | Product Transfer (several products, check first, new or exact, new IDs) | `cbx_export_product`, `cbx_check_product_package`, `cbx_import_product_package` |
| `config:get` / `config:list` / `config:set` | management | Settings | the `settings` entity |
| `chatadvisor:analyze` | job | Conversations: *Read them now* | `cbx_analyze_conversations` |
| `chatadvisor:relay` | job | Recommendations: the preview of what would be sent; sending follows the analysis | - |
| `materials:sync` | job | Part sources: *Import every part now* / *Import what changed*, per source | - |
| `materials:verify` | job | Materials check: *Run every reference again* | `cbx_check_materials` |
| `payments:poll` | job | Payments: *Check with provider*, per payment | `cbx_poll_payments` |
| `vatids:recheck` | job | Order, quote, address, customer: *Check the VAT ID again*; the Dashboard lists what is not verified | - |
| `tracking:send` | job | Runs with every maintenance clean-up | - |
| `translation:run` | job | Languages: the page with the progress does the same while it is open | - |
| `configurationlinks:prune` | job | Runs with every maintenance clean-up | - |
| `shipments:update` | job | Runs with every maintenance clean-up | - |
| `webhooks:deliver` | job | Webhook deliveries: *Send this delivery again*; a webhook's *Send the test event* | - |
| `recommendations:remind` | job | - (the job's state is on the dashboard) | - |
| `agentpay:refund` | management | - not yet: refunds of agent payments are CLI-only (open point) | - |
| `charset` | operations | the character set fixer (linked from the dashboard) | `cbx_convert_charset` |
| `migrate` / `migrate:unblock` | operations | the dashboard warns of a failed update | `cbx_apply_migrations`, `cbx_unblock_migrations` |
| `strings:purge` | operations | - | `cbx_purge_orphaned_strings` |
| `strings:check` | operations | - | - |
| `customization:check` | operations | - | - |
| `agentlog:prune` / `agentlog:link` | operations | the retention is a setting; the maintenance cleanup prunes | - |
| `uploads:sweep` | operations | - (the maintenance cleanup sweeps) | - |
| `groups:backfill` | operations | the setup assistant lists the accounts it could not place | - |
| `secrets:rotate`, `sysvar:*`, `engine:status` | operations | - | `cbx_set_system_var`; `cbx_describe_install` |
| `cache:clear` | operations | - | `cbx_clear_cache` |
| `generate-types`, `docs:reference`, `platform:check`, `api:export`, `custom`, `run-task`, `mcp`, `sampledata:seed`, `licence:dev-install` | development | - | - |

"Job" means a scheduled job (§1.21): its work runs by itself; the back office offers the run-now where
staff would want it.

Run `php cli/joomla.php list configbox` to see them, or `php cli/joomla.php help <command>` for full built-in help —
every command's help ends with its **exit codes** (all of them in one table: [§4.1](#41-exit-codes)).

> **Settings vs system-vars.** The `config:*` commands manage **admin settings** — the same values the
> CBX Settings screen edits (`ConfigboxModelConfig`), with the model's validation. The
> `sysvar:*` commands manage the **low-level internal bookkeeping** store
> (`#__cbx_system_vars` (old name `#__configbox_system_vars`): update version, the failed-update flag, last cleanup time). Use `config:*`
> for configuration; reach for `sysvar:*` only for support/recovery.

### 1.1 `configbox:cache:clear`

Clears every CBX cache (calculations, translations, answer/pricing/product data and the assignment
maps). Caches rebuild lazily on next access, so there is nothing to warm afterwards.

```
php cli/joomla.php configbox:cache:clear
```

> **APCu note.** A web server's APCu is a separate memory space a CLI process cannot reach directly.
> `purgeCache()` handles this with a **cache generation**: a stamp on disk that is part of every APCu
> key prefix. Clearing bumps the stamp, which renames the key namespace for **all** processes — the web
> workers' entries become orphans (evicted by APCu later) and rebuild lazily. So a CLI clear is fully
> effective for web APCu, no PHP-FPM reload needed. The command warns only if the generation file
> (`<cache-dir>/configbox_cache_generation`) is not writable.

Under the hood: `ConfigboxCacheHelper::purgeCache()` (the single, platform-abstracted clear-all).

> **One cache, several site addresses.** The cache is shared by every name the site answers on (a domain
> per language, www and without, a staging copy of the database, a CDN host), and the console shares the
> file cache with the web. Cached data holds whole addresses - a product picture's is
> `https://<host>/.../product_images/<file>` - so `writeToCache()` stores the writing request's origin
> (scheme, host, port, from `KenedoPlatform::p()->getUrlBase()`) as the placeholder
> `ConfigboxCacheHelper::URL_ORIGIN_PLACEHOLDER`, and `getFromCache()` puts the reading request's origin
> back in. Only a string that starts with the origin is changed (a host that merely starts the same is
> not), and a console run without a site address reads site-relative paths. No clearing needed after a
> new domain; cache entries written before 2026-12 keep their addresses until the next clear.

> **Host cache clears also clear CBX** (each host's adapter wires its native cache-clear into
> `purgeCache()`):
> - **Magento 2:** `bin/magento cache:flush` / `cache:clean` and the admin's Cache Management buttons
>   (the module observes Magento's cache-flush events).
> - **Joomla:** the admin's Clear Cache screen — Delete All, per-group delete and Purge Expired all
>   dispatch `onAfterPurge`, which `plg_system_configbox` handles. (Joomla core has no cache CLI
>   command; on the CLI use `configbox:cache:clear`.)
> - **WordPress:** `wp cache flush` (WP-CLI) — the plugin hooks `after_invoke:cache flush` and
>   reports "CBX caches cleared as well."

### 1.2 `configbox:migrate`

Applies every CBX update script that has not run yet — both the **core** track and the
**customization** track — and records the installed version in `#__cbx_system_vars`. Safe to run
repeatedly; already-applied scripts are skipped. The output **names the scripts it applied** (not a vague
"applied or up to date").

```
php cli/joomla.php configbox:migrate
```

| Option | Effect |
|---|---|
| `--status` | Report installed version, newest shipped version and every pending core/customization script — **applies nothing**. Exits non-zero when work is due (or the install is frozen / fresh), so deploy and CI scripts can gate on it. |
| `--clear-failed-flag` | Clear a stuck `failed_update_detected` flag from a prior failed run before applying updates. |
| `-v` | On failure, additionally print the full stack trace (the failing script, exception chain and migration-log tail are printed even without it). |

**Why `--status` exists:** CBX tracks its schema version in `#__cbx_system_vars`, **not** in
the host's extension registry — so Joomla's extension version (and Magento's `setup:db:status`) report
"up to date" while CBX migrations are outstanding, and the only symptom is a 500 on a product page.
`--status` makes that state visible and scriptable:

```bash
php cli/joomla.php configbox:migrate            # deploy step: apply
php cli/joomla.php configbox:migrate --status   # deploy gate: fails the deploy if anything is still pending
```

**What scripts leave to read.** A script may leave lines for the operator (`Framework\Updates\UpdateNotes`).
They are printed as `[NOTE]` or `[WARNING]` before the last line and do not change the exit code. Today the
table rename (`3.8.800`) uses them: the views of the store it made again with the new table names, a view the
database refused to make again (with the statement to run by hand) and a trigger that still names a renamed
table. `--status` keeps a `[WARNING]` for each view and trigger that still names an old table.

**On failure**, the command prints the failing script's version, the exception chain (the innermost
exception usually carries the real DB error; the outer one is often a wrapper), and the tail of
`logs/configbox/configbox_upgrade_errors.log` inline — then points at `configbox:migrate:unblock`. The
failure is also persisted (`failed_update_script`, `failed_update_error` in the system-vars), so the
freeze can explain itself later, on `--status`, on any machine.

Exit codes: `0` = applied or nothing pending; non-zero = a script failed, updates are frozen, another
process holds the update lock, or (with `--status`) work is outstanding.

Under the hood: `ConfigboxUpdateHelper::applyUpdates()` (self-guarding: fresh-install detection, both
tracks, a MySQL `GET_LOCK` advisory lock, version bookkeeping) and
`ConfigboxUpdateHelper::getPendingUpdates()` for `--status`.

> Note: CBX also applies outstanding updates automatically on every framework init (an
> `onConfigboxInitialized` observer). This command is the explicit, operator-driven way to run them —
> useful in a deploy step so the first web request doesn't pay the cost, and so failures surface in your
> deploy log rather than to a visitor. The migration commands themselves boot with
> `CB_SUPPRESS_AUTO_UPDATES` defined so their own bootstrap does not apply migrations behind their back —
> without that, `--status` would apply the very migrations it was asked to only report on.

### 1.3 `configbox:migrate:unblock`

Lifts the freeze a failed migration puts on the update system. After an update script throws, CBX
sets `failed_update_detected` and refuses to run any further migration — deliberately, because the schema
is half-migrated and piling more scripts on top makes it worse. Nothing clears that automatically; this
command is the operator's explicit lift.

It **explains before it changes anything**: which script failed, with what error, whether another process
is migrating right now (the update lock), and the tail of the migration log — then asks for confirmation
(interactive runs; `-n` proceeds, since passing the flags non-interactively is already an explicit
decision).

```bash
php cli/joomla.php configbox:migrate:unblock --dry-run    # explain the block, change nothing
php cli/joomla.php configbox:migrate:unblock              # clear the freeze (confirms first)
php cli/joomla.php configbox:migrate                      # then resume — succeeded scripts stay skipped
```

| Option | Effect |
|---|---|
| `--dry-run` | Report the block and what would be changed, then exit without changing anything. |
| `--skip-version=<v>` | Also move the version pointer to `<v>`, so that script and everything below it counts as applied **without running**. Format-validated; confirmed. |
| `--track=<core\|customization>` | Which version pointer `--skip-version` moves (default `core`). |

**`--skip-version` is the escape hatch, and a loaded gun.** It exists for a script that cannot be made to
pass — its effect is already in the schema, or it does not apply to this install (the classic case: a
historical customization script referencing a table the core track already renamed). Every script at or
below the given version is marked applied and never runs; if the schema does not actually match, later
migrations fail in more confusing ways. Prefer fixing the script (idempotency guards) whenever possible.

Clearing the freeze also clears the recorded failure details and writes an audit line to the migration
log ("operator cleared the freeze"). Prefer this over `sysvar:set failed_update_detected 0`, which clears
the flag but leaves stale failure details behind and logs nothing.

Under the hood: `ConfigboxUpdateHelper::unblockUpdates()`; the lock probe is
`ConfigboxUpdateHelper::isUpdateLockHeld()` (`IS_USED_LOCK` — a held lock means a run is genuinely in
progress elsewhere and is **not** a stuck state; MySQL frees it if that process dies).

### 1.4 `configbox:charset`

Converts every CBX table that is not already on the recommended character set / collation —
`utf8mb4` / `utf8mb4_unicode_ci` (the single global target `ConfigboxUpdateHelper::TARGET_COLLATION`) —
with `ALTER TABLE … CONVERT TO CHARACTER SET`. Safe to re-run; already-converted tables are skipped. It
is the CLI equivalent of the dashboard's **Database Character Set** fixer page, minus the per-request
batching a browser needs (a CLI run has no CDN timeout, so it converts everything in one pass with a
progress bar).

```
php cli/joomla.php configbox:charset            # convert the non-conforming tables
php cli/joomla.php configbox:charset --status   # list them, change nothing (non-zero exit if any)
```

Why it matters: `utf8mb4` stores the full range of Unicode (the legacy `utf8`/`utf8mb3` is 3-byte and
cannot hold emoji or some scripts), and a single collation across all CBX tables avoids
"illegal mix of collations" errors in queries that join them. Fresh installs are already on the target
(`installFresh()` normalizes after the DDL); this command brings **existing** installs — whose tables
accumulated mixed collations over years of migrations — up to the same state.

`--status` exits non-zero when any table is off-target, so a deploy step can gate on it. The chosen
collation is portable on purpose: `utf8mb4_unicode_ci` exists on MySQL 5.6/5.7/8.0+ and MariaDB, unlike
the MySQL-8-only `utf8mb4_0900_ai_ci`.

Under the hood: `ConfigboxCliHelper::convertCharset()` / `getCharsetStatus()`, over
`ConfigboxUpdateHelper::getNonConformingCharsetTables()` + `convertTableToTargetCharset()`.

### 1.5 `configbox:run-task`

Runs a CBX **controller task** from the CLI, exactly as the `/cbx-api/` endpoint runs it over HTTP.
This is the CLI equivalent of requesting:

```
index.php?option=com_configbox&controller=<controller>&task=<task>&<params...>
```

The task's output is captured and printed to stdout verbatim (its "response body"). By default only the
component's own output is produced — `output_mode` defaults to `view_only`, so there is no page chrome
(you do not pass `output_mode=view_only` yourself; the CLI defaults to it).

```
php cli/joomla.php configbox:run-task <controller> [<task>] [<param>...] [options]
```

**Positional arguments**

| Argument | Meaning |
|---|---|
| `controller` | The Kenedo controller name (required), e.g. `cart`, `configuratorpage`, `testautomation`. |
| `task` | The task = a public method on the controller (default: `display`). |
| `param...` | Any number of `key=value` request parameters — the **GET/POST equivalents**, space-separated. |

**Options**

| Option | Meaning |
|---|---|
| `-u, --user <selector>` | Run **as this user** — CBX behaves as if the user is logged in (carts/orders/config resolve to them). Accepts an **e-mail**, a **CBX user id**, or `platform:<host-user-id>` (the Joomla/WP/Magento user id, mapped to its CBX user). Omit to run as a guest. |
| `--output-mode <mode>` | `view_only` (default — component output only), `in_html_doc`, or `in_platform_output`. |

**Examples**

```bash
# Run the "display" task of the cart controller as a guest
php cli/joomla.php configbox:run-task cart

# Run a task with parameters (GET/POST equivalents), as a particular user by e-mail
php cli/joomla.php configbox:run-task configuratorpage makeselection \
  questionId=112 selection=3 pageId=29 \
  --user=customer@example.com

# Run as a CBX user id, or as a mapped host (Joomla) user id
php cli/joomla.php configbox:run-task cart display --user=42
php cli/joomla.php configbox:run-task cart display --user=platform:815
```

There is no separate GET-vs-POST flag: CBX reads request parameters through its `KRequest`
abstraction, which does not distinguish the two, so any `key=value` you pass is visible to the task.

> **URLs under CLI.** The Joomla console has no request to read the site's address from. CBX takes it, in this order,
> from `--live-site`, from `live_site` in `configuration.php`, from the environment's `HTTP_HOST`, from the
> setting **Shop address** (`site_address`), and else uses the address the site's visitors used last (the system variable
> `licence_site_url`) where it belongs to the domain of the website in Store information, else that website (service `Rovexo\CbxCore\Store\SiteAddress`). So the links in the mails of a
> scheduled job are right without an option. Only on a site nobody has opened in a browser yet is it the placeholder
> `https://joomla.invalid/...`. To print the URLs of another address:
> ```
> php cli/joomla.php configbox:run-task <controller> <task> --live-site=https://www.example.com
> ```

**Back-office tasks run with a key.** A console process has no signed-in host user, so the host's admin gate
(`KenedoController::isAuthorized()`) lets it pass, and the permission of the task is asked of the key in `CBX_KEY`, or of the
server key when none is given (§1.10). `--user` is unrelated: it names the acting *customer* (whose cart, whose orders), never
an admin identity.

Under the hood: `ConfigboxCliHelper::runTask()` — injects the request via `KRequest::setVar()`, sets the
acting user via `ConfigboxUserHelper::setUserId()`, dispatches the Kenedo controller task, and captures
the output buffer. It is the same dispatch the web entry file (`components/com_configbox/configbox.php`)
and the `cbx-api` system plugin perform, so apart from the admin gate above, a task cannot tell it is
being run from the CLI.

**Calls are isolated from each other.** Both of those injections are one-way by nature — `KRequest`
has no unset, and the acting user lives in the session — which does not matter for a web request (one
request, one process) but does when several tasks run in one process, as the MCP server does. So
`runTask()` snapshots the request state and the acting user on the way in and restores them in a
`finally` on the way out, exceptions included (`KRequest::getSnapshot()`/`restoreSnapshot()`,
`ConfigboxUserHelper::getUserIdSnapshot()`/`restoreUserIdSnapshot()`). A task therefore sees only the
parameters it was given and only the user it was given: without `--user` it runs
as a guest, whatever the call before it did. The snapshot helpers are inert
unless something calls them, so nothing outside this path changes.

### 1.6 `configbox:config:*` — admin settings

These read and write the CBX **settings** — the same values the admin **Settings** screen edits
(backed by `ConfigboxModelConfig`, a single row `id=1`). Setting a value runs the **same validation
the UI runs** (the model's `validateData()`); if validation fails, nothing is written and the errors are
printed.

```bash
# List settings (name, type, editable-or-why-not, current value)
php cli/joomla.php configbox:config:list
php cli/joomla.php configbox:config:list --editable-only --language=de-DE

# Read one setting
php cli/joomla.php configbox:config:get weightunits
php cli/joomla.php configbox:config:get ai_greeting --language=de-DE

# Set one setting (validated like a UI save)
php cli/joomla.php configbox:config:set weightunits kg
php cli/joomla.php configbox:config:set ai_greeting "Wie kann ich helfen?" --language=de-DE
php cli/joomla.php configbox:config:set payment_public_address https://pay.example.com   # "" = the site's own address
```

**Multi-language (translatables).** Some settings (e.g. `ai_greeting`, and `url_segment_*` on WordPress) are
translatable — stored per language in `#__cbx_strings` (old name `#__configbox_strings`). Use `-l, --language <tag>` (e.g. `en-GB`,
`de-DE`) to read or write a specific language. `set` loads the whole record first, so writing one
language **preserves the others** (it will not blank out the languages you did not pass). Without
`--language`, the current language is used.

**Editable vs not.** `config:list` marks each setting editable or not:

| Editable | Setting types |
|---|---|
| **yes** | `string`, `boolean`, `dropdown`, `join` (scalar settings), and `translatable` (per language). |
| **no** | `groupstart`/`groupend` (layout), `note` (display), `childentries` (sub-listings), `multiselect` (xref-backed, e.g. `active_languages`), `image` (file upload), `id` (the record key), and any `invisible` setting. |

`config:set` refuses non-editable settings with a reason. Manage those in the admin UI (an image upload,
a multi-select, a sub-listing like currencies/tax classes).

> **Validation is the model's, warts and all.** The command runs exactly the validation a UI save runs —
> no more, no less. Notably the `join` settings (e.g. `language_tag`, `default_country_id`) validate the
> *shape* but not that the id/tag actually exists, mirroring the admin form. Pass real values.

Under the hood: `ConfigboxCliHelper::getConfig()` / `setConfig()` / `listConfig()`. `setConfig()` loads the
full record via `getRecord(1, $lang)`, overlays the one field, runs `prepareForStorage()` +
`validateData()` + `store()` (the property system persists translatables to `#__cbx_strings`
itself), then clears the cache so reads see the change.

### 1.7 `configbox:sysvar:*` — internal bookkeeping store

Low-level access to `#__cbx_system_vars`, a plain key/value string store CBX uses for
internal state (`latest_update_version`, `latest_customization_update_version`,
`failed_update_detected`, `failed_update_script`, `failed_update_error`, `last_cleanup`, license-check
results, ...). This is **not** for configuration — for that use `config:*`.

```bash
php cli/joomla.php configbox:sysvar:list
php cli/joomla.php configbox:sysvar:get latest_update_version
php cli/joomla.php configbox:sysvar:set failed_update_detected 0
```

`sysvar:get` prints the raw value on stdout (nothing + exit 1 if the key is missing), so it is
scriptable. Values are always strings.

> **Caution.** These are internal bookkeeping vars. A wrong value (a bogus `latest_update_version`, or
> flipping `failed_update_detected`) changes how CBX behaves on the next init. `sysvar:set` is for
> support and recovery — not routine use. For the migration vars specifically, prefer the purpose-built
> commands: `configbox:migrate:unblock` clears `failed_update_detected` (plus the recorded failure
> details, with an explanation and an audit log line), and its `--skip-version` moves
> `latest_update_version` safely (format-checked, confirmed). A raw `sysvar:set` does none of that.

Under the hood: `ConfigboxCliHelper::getSystemVar()` / `setSystemVar()` / `listSystemVars()` →
`ConfigboxSystemVars::getVar()` / `setVar()`, which forward to the service
`Rovexo\CbxCore\Framework\Data\SystemVariables` (`get()`, `set()`).

### 1.8 `configbox:generate-types`

Regenerates one typed record class and one JSON schema per entity, from the models' property
definitions. Both artifacts come out of a single pass, so they cannot describe different shapes.

```bash
# Regenerate the committed base artifacts
php cli/joomla.php configbox:generate-types

# Verify they still match the definitions; writes nothing, non-zero on drift (for CI)
php cli/joomla.php configbox:generate-types --check

# Diagnostic: which properties' declared dataType/nullable disagree with the live table
php cli/joomla.php configbox:generate-types --schema-drift

# STOCK build: ignore the customization layer entirely — what the release packagers run,
# writing into their staging area instead of the committed set
php cli/joomla.php configbox:generate-types --ignore-customization --output-dir /tmp/stock-generated

# Release gate: are the COMMITTED artifacts exactly the stock build (customization-free)?
# On a customized dev checkout this is EXPECTED to fail — the committed set bakes the
# customization in by design.
php cli/joomla.php configbox:generate-types --check --ignore-customization
```

> **`--check` is language-sensitive.** Translatable fields generate one `<name>_<languageTag>` key
> per **active language of the generating site**, so the committed artifacts encode the language set
> of the site they were generated on. A site with a different set (e.g. a WordPress dev site running
> only `en-US` against artifacts generated with `en-GB`+`de-DE`) fails `--check` by design — do not
> "fix" that by committing a regeneration from such a site.

Which models take part is decided by `KenedoModel::getEntityName()` — a model returning a name is
generated under it, one returning `''` is skipped. Output is deterministic (fields alphabetical, no
timestamps), so re-running without a definition change produces no diff.

**Writable directories.** The command needs write access to `components/com_configbox/generated/`
(`records/` and `schemas/`). It creates them if missing and fails with a clear message if it cannot.
It never writes anywhere else. (The former `--overlay` mode is gone — the generator has one mode,
`base`, and the customization definitions are baked into the committed set.)

**Stock builds (`--ignore-customization`).** Builds from the stock definitions only: no
`model_property_customization` merge, customization models skipped. This is how the release
packagers keep an install's customization out of shipped artifacts — they run it with
`--output-dir` pointing into their package staging area, so the checkout's committed set stays
untouched. `--output-dir` is generation-only (`--check` with it is refused; `--check` always
answers for the committed set). One honest limit: a customization that *shadows* a stock class (a
model of the same basename, or a property type file under `data/customization/properties/`
shadowing a stock one) still takes part — the loaded class IS the definition — and the command
reports such classes as a warning instead of pretending the build was clean.

Full detail, including the artifact-set split and the property vocabulary, is in
`com_configbox_type_generation.md`.

### 1.8a `configbox:docs:reference` — the generated reference pages

Writes the reference of the four machine surfaces into the component's `docs/technical/reference/`: one page per
tool of the back-office and the storefront MCP server, one page per group of webhook events plus one per payload,
one page per `configbox:*` command, and an index per area. Built by `ConfigboxDocsReferenceHelper` from the
definitions in code - the tool listings (under the full grant; the storefront tools from their registry), the
webhook event table, these commands' own definitions and help - in English, without anything a customization
adds and without anything of the store it runs on, so every install builds the same pages. The storefront
tools without an `outputSchema` show an answer recorded by `tests/tools/record-reference-examples.mjs`
(committed under `reference/examples/`, an input of the generator).

```
php cli/joomla.php configbox:docs:reference            # write the pages
php cli/joomla.php configbox:docs:reference --check    # CI: exit 1 when a page is missing, stale or orphaned
php cli/joomla.php configbox:docs:reference --lint     # also list tools, parameters, events and options with thin descriptions
```

The Joomla command reads the console's command definitions and hands them to the helper as a plain array; the
helper itself is platform-agnostic. Change a description in code, run the command, commit the pages with it.

### 1.9 `configbox:strings:purge` / `strings:check` — orphaned translation rows, shared language types

Removes `#__cbx_strings` rows whose owning record no longer exists.

```bash
# Report per string type; writes nothing
php cli/joomla.php configbox:strings:purge --status

# Remove them, and purge the caches after
php cli/joomla.php configbox:strings:purge
```

**Why they happen.** A translatable field's text lives in the strings table, keyed by `langType` +
the record id — not on the record. Deleting a record **through its model** runs
`KenedoPropertyTranslatable::delete()` and takes the strings with it. Anything that deletes the row
**directly with SQL** does not, and the strings stay behind with nothing pointing at them. E2E
teardown used to be the main producer (it deletes structures bottom-up, which the models refuse);
that path derives its string types from the models now, but historical rows remain.

**Why it is not merely untidy.** The translation cache loads the **entire** strings table for a
language, so every orphan is re-read into memory on every request that renders anything. The
ConfigBox dev site had reached 13,522 orphans against ~600 live rows.

**Which types are checked is derived, not listed.** Every translatable property's `langType`, paired
with its own model's table and key (`ConfigboxCliHelper::getStringTypeOwners()`). A hand-kept list is
the kind that silently stops covering a field somebody adds later. A type **no model claims** is
reported and left alone — without a known owner, a row cannot be shown to be an orphan.

The delete uses the same `LEFT JOIN` that identified the rows, so it can only remove what `--status`
would have listed.

A type **two fields declare** has no single owner either and is left out of the purge, so one field's
texts are never taken for orphans of the other.

**`configbox:strings:check`** — every translatable field has a language type of its own.

```bash
php cli/joomla.php configbox:strings:check          # exit 1 when two fields share a type
php cli/joomla.php configbox:strings:check --list   # and every type in use, with its field
```

Loads every model of the component and of the customization folder and reads its fields with
`getProperties()`, so a store's own fields (`model_property_customization/`) are checked too. One field
reached through two models of the same table counts once. A model that cannot be loaded is named and
skipped. Logic and wording: `ConfigboxCliHelper::getLangTypeClashes()` / `describeLangTypeClashes()`, shared by
every host. Why it matters and the ranges taken: `property-types/translatable.md`.

**`configbox:customization:check`** — the customization folder still fits this version.

```bash
php cli/joomla.php configbox:customization:check                  # exit 1 when something stopped working
php cli/joomla.php configbox:customization:check --notes          # and what still works under an old name
php cli/joomla.php configbox:customization:check --dir=/a/folder  # another folder, against this site's component
php cli/joomla.php configbox:customization:check --json           # the findings as JSON
```

Reads the folder and the component as source; nothing of the folder is loaded or run, so a folder that
would stop the site can be checked before it goes live. Errors: a class or method that is gone, a
method that no longer fits the one it overrides. Warnings: a copy that hides something new of the
component. Notes: an old name that has a new one. Logic: `Rovexo\CbxCore\Customization\Check\CheckReport`
through `ConfigboxCliHelper::checkCustomization()` / `describeCustomizationCheck()`, shared by every
host. What the findings mean and how to solve them:
[service classes](../customization/com_configbox_service_classes.md#5-check-your-customization-against-a-cbx-version).

### 1.10 `cbx:key:*` — keys, and the key every command runs with

**Every command runs with a key.** It is the one in the environment variable `CBX_KEY`, or, where that is not
set, the **server key** of this installation: a file in CBX's private data folder, made at installation, with every
permission. So a command at the console or in cron works without anything to set up, and a job that should do less gets a
key of its own:

```
CBX_KEY=cbx_12_xxx php cli/joomla.php configbox:payments:poll
```

A command whose permission the key does not hold prints which one is missing and exits **3**, as it does for a
key that has ended or cannot be read. The API and MCP never accept the server key.

```
php cli/joomla.php cbx:key:permissions                                        # what a key can hold, and the presets
php cli/joomla.php cbx:key:create "ERP" --preset=erp --contact=anna            # for the store
php cli/joomla.php cbx:key:create "My scripts" --owner=anna --everything       # personal: never more than anna may do
php cli/joomla.php cbx:key:create "Payments job" --server -p payments:manage   # for a command on this server
php cli/joomla.php cbx:key:create "Buyer" --for-customer=42 -p shop:manage     # for a customer
php cli/joomla.php cbx:key:list --all
php cli/joomla.php cbx:key:revoke 7
php cli/joomla.php cbx:key:server --reset
```

**The key is shown once, on the last line of the output**, unstyled, so `… | tail -1` takes exactly the key. CBX keeps
only a fingerprint of it. Lost one? Revoke it and make another.

**A permission is `<area>:<level>`**, the same words as the roles of the staff: `catalog`, `materials`, `quotes`, `orders`,
`payments`, `customers`, `conversations`, `settings`, `connections` and `system`, each `view` or `manage`, and
`code:manage`. Manage includes view; no area includes another. A key of a customer holds permissions of `shop`,
`account`, `company` and `partner`. An unknown permission is refused, not dropped. The rights to decide
(`customers:approve`, `orders:approve`), to price quotes (`quotes:price`), to export and erase personal data
(`customers:privacy`) and `code:manage` are in no preset: name them one by one. A permission for a store's own area:
`../customization/com_configbox_permissions.md`.

**A key never does more than the key its command runs with.** `--preset` is expanded when the key is made: a preset
that changes later does not change the key.

**A personal key** (`--owner`) follows its owner: what a role loses, the key loses at once. With `--everything` it may do
all its owner may, now and later, except PHP code. It ends after a year at the latest.

`--order-limit=<amount>` goes with `shop:order`: what the key may order by itself, net per order, in the base currency.
A larger order waits for the customer. Without it only the limits of the customer's company apply. See
`com_configbox_storefront_mcp.md`.

`--expires` takes a date or `"+90 days"`, read and compared in UTC.

`key:list` shows no key and no fingerprint. A personal key "without rights" does nothing at the moment, because its owner
may not open CBX any more. `key:revoke` cannot be taken back. The server key is not revoked but replaced:
`key:server --reset`, for a lost file, a database copied from another site, or a key somebody saw. It works
without a key, and every reset is logged.

Which permission each command needs is in `CommandPermissions`; a store adds its own commands with the event
`onCbxCommandPermissions`. The presets and the screens: `com_configbox_api_tokens_and_scopes.md`.

### 1.10a `cbx:signin:reset` — the only administrator lost their passkey or app

```
php cli/joomla.php cbx:signin:reset ada --reason="New phone" --live-site=https://www.example.com
```

The old passkeys, the app and the backup codes stop working. The command prints a link to set up the sign-in again: it
works once, for 24 hours, and only with the password. `--stolen` also signs the account out everywhere and
pauses its keys. It runs with the server key only, refuses where a colleague can reset the account under
Permissions > People, and refuses without the address of the website, before anything is reset. Every reset is kept with its
reason. See `com_configbox_account_security.md`.

### 1.11 `configbox:api:export` — the API description, as files

Writes this store's API description in the three forms people consume, all from one source (the
OpenAPI document) so they cannot describe different APIs.

```
php cli/joomla.php configbox:api:export --dir=./api-docs
php cli/joomla.php configbox:api:export -f postman -d /tmp
```

| File | What it is |
|---|---|
| `openapi.json` | OpenAPI 3.1, **every schema inlined**. Import into Postman, Insomnia, Bruno, Swagger UI, Redoc, or a client generator. |
| `configbox.postman_collection.json` | Postman Collection v2.1, ready to run: bearer auth on a `cbxToken` variable, `{{baseUrl}}` already pointing here, `:id` as real path variables, folders carrying each group's description. |
| `api-reference.html` | One self-contained page — every endpoint, every request and response field, with descriptions. No CDN, no scripts; it renders from a memory stick. |

`--format` (`-f`) is repeatable and takes `openapi`, `postman` or `html`; omit it for all three.
`--fragment` writes the HTML reference without its document wrapper — no `<html>`/`<head>` — for
embedding in a page that brings its own.
`--dir` (`-d`) defaults to the current directory and is created if missing. It is normalised before
any path is built from it, so the shapes tab completion produces — `--dir tmp/`, `--dir ./out/./`,
`--dir a//b` — report back as `tmp/openapi.json` rather than `tmp//openapi.json`.

**The schemas are inlined rather than `$ref`-ed to the served URLs, and that is the whole point.**
Those URLs need a bearer token, and no importer sends one while dereferencing — an earlier version
`$ref`-ed them and Postman silently produced a collection with empty request bodies.

**It describes THIS store**, from the live install: its entity list (including any a customization
adds), its active languages, its base URL. On Joomla the base URL comes from `--live-site` (or `live_site`);
any address works there, also one other than the licensed one - exporting the live store's URLs on staging
runs with staging's own licence (the CLI identifies the installation by its recorded address, see 1.19g).
It carries no data, only shapes. Make a key for whoever receives it (`cbx:key:create`, §1.10) with the fewest permissions
that work: a catalogue importer gets `catalog:manage` and nothing else.

**The base URL comes from `--live-site`** (or a real `live_site` in `configuration.php`) — under CLI
there is no request to read it from. Without either, it is the setting **Shop address**, else what CBX works out from the website in Store information and the visits. On a site nobody has
opened yet every URL carries Joomla's `joomla.invalid` placeholder host; the command warns and still writes the files,
since the fix is a re-run away and the rest of the export is unaffected.

Exit codes: `0` on success; non-zero for an unknown `--format`, an unwritable directory, or a failure
building the document. The `joomla.invalid` warning does not change the exit code.

### 1.12 `configbox:chatadvisor:analyze` — lessons-learned reviews

Reviews finished chat advisor conversations: one call to the analysis model per idle, unanalyzed conversation over
the full transcript and tool trace, producing the compact lessons-learned text the analysis agent
later reads in bulk. The review lands on the conversation row and in the cumulative
`custom_chatadvisor_lessons.log` stream. Meant for cron; a conversation is analyzed once. A review that fails
is tried again after a growing pause, three times at most, and then given up; the journal shows which and why
([details](com_configbox_chat_advisor.md#9-the-analysis-layers)).

```
php cli/joomla.php configbox:chatadvisor:analyze [--idle-minutes=30] [--max=20] [--source=both|human|agent]
```

| Option | Effect |
|---|---|
| `--idle-minutes=<n>` | Only conversations without a turn for this long are analyzed (default 30) — an active one would get a premature review. |
| `--max=<n>` | Conversations per run (default 20) — the lid on API spend. |
| `--source=<both\|human\|agent>` | What to review (default `both`): the visitors' conversations with the store's assistant, the sessions of customers' own AI agents ([agent journal](com_configbox_agent_journal_and_feedback.md)), or both. The lid counts both kinds together. |

If the AI assistant is not configured on the site (no API key in the store settings' "AI
Configurator Assistant" group, or the legacy `chatadvisor.json` override), the command says so and
exits `0` — nothing to do is not a failure. Exit codes: `0` = ran (even with nothing due); `1` = at
least one analysis failed; `2` = `--source` is none of the three values (nothing ran).

**One run at a time, and a record of each.** `analyzeIdleConversations()` takes a MySQL named
lock (`cbx_chat_analysis_<md5 of database + table prefix>`) before anything else; a second run
that finds it taken returns `skipped => 'running'` and does nothing. Every run that gets the lock
writes its start and its outcome to `#__cbx_system_vars`, as JSON
`{"started_at", "finished_at", "status": "running|done|off", "analyzed", "failed", "pruned"}`:
`chat_analysis_last_run_schedule` for a run from the command line, `chat_analysis_last_run_manual`
for one started with the journal's **Run the analysis now** button
(`ConfigboxChatAnalysisScheduleHelper`). The journal and the Recommendations screen read the
schedule record for their status line — "never ran" is simply the absence of that record. The
record keeping is `ConfigboxScheduledJobsHelper`'s (§1.21), where this job is one entry of the
registry; the two keys above predate it and are kept, so the history carries over. The
button calls the same method with `--max` 3 and so does everything the command does, the fold-in
and the vendor relay included.

Under the hood: `ConfigboxChatAdvisorHelper::analyzeIdleConversations()` (shared core; the wrapper
only parses options and prints the analyzed/failed lists).

The same sweep over MCP is `cbx_analyze_conversations` (`conversations:manage`, with the same `source`
argument), which reports
`configured` and `autoAnalyze` alongside the lists so an empty result cannot be mistaken for a
disabled feature.

### 1.12b `configbox:chatadvisor:relay` — vendor recommendations home

Sends every vendor-stakeholder recommendation that is new or changed since its last transmission
to the vendor's collection endpoint (the CBX Insights Hub — AI settings `ai_vendor_relay_url`).
The scheduled analysis sweep relays automatically when `ai_vendor_relay` is on (strictly opt-in,
off by default — the payload quotes visitor conversations); this command runs it by hand.

```
php cli/joomla.php configbox:chatadvisor:relay [--dry-run]
```

| Option | Effect |
|---|---|
| `--dry-run` | Print the exact versioned envelope of the **first** request as JSON, send nothing, stamp nothing; the note says how many are due in all. Works with the relay setting OFF — the way an operator inspects what would leave the site before opting in. |

The envelope carries `schemaVersion`, the install identity (a **hash** of the licence key and the
site URL - stores sharing a key stay apart), a licence proof (a second hash of the key, which the
hub checks and discards; `--dry-run` prints it shortened), the store's language tags, and the
recommendations with their evidence quotes. The key itself never leaves. A changed identity (a new
address or key) makes every vendor recommendation due again, sent under the new one. `relayed_at` on the recommendation
is the transmission watermark: sent once, re-sent only when the row changed.

The visitors' own words are a **separate switch** — `ai_vendor_relay_verbatim`, on by default.
With it off every evidence `quote` and the `customerQuestion` go out `null` and the rest of the
recommendation is unchanged; flipping it resends what was delivered under the other setting. Both the real run and `--dry-run` say which way it is set, because a nulled quote and
an evidence entry that never carried one are indistinguishable in the JSON.

Every attempt is recorded per recommendation in `#__cbx_chat_recommendation_relays` (old name `#__configbox_chat_recommendation_relays`)
(status `sent`/`rejected`/`failed`, accumulating attempt count, last error, the hub's id,
`sent_at`, and whether the quotes went). The hub answers per item: stored rows are stamped,
rejected ones are stamped and logged with the hub's reason (not resent until they change), and a
request that fails as a whole leaves `relayed_at` alone so its rows stay due. A busy or
unreachable hub (429, 5xx, timeout) also makes the relay wait - the hub's `Retry-After`, else 15
minutes - and a run before then reports "Waiting" and sends nothing. Requests stay under the
hub's size cap and a run makes at most ten; the command says when rows are still due.

Exit codes: `0` = sent (some rows may have been refused - a warning names how many), nothing due,
waiting, dry-run, or relay off; `1` = the endpoint refused the request as a whole or was
unreachable.

Under the hood: `ConfigboxChatVendorRelayHelper::relayPending()` (shared core; the sweep calls
the same method after reconciliation). A real run of the command goes through
`ConfigboxScheduledJobsHelper::runVendorRelay()`, which records it (§1.21); the relay needs no
cron line of its own, because the scheduled analysis covers it.

### 1.13 `configbox:payments:poll` — the payments settlement backstop

```bash
# From cron: settle/fail pending payments whose return got lost or whose webhook never arrived.
php cli/joomla.php configbox:payments:poll --minutes=30 --limit=50
```

Re-asks every poll-capable provider (Stripe, Mollie, PayPal) about its PENDING payments last updated
at least `--minutes` ago. Outcomes run through `ConfigboxPaymentService::applyOutcome()` like every
other settlement channel — amount-verified, timeline-recorded, order side-effects applied. Providers
without polling support are skipped; their webhook or the admin ledger remains the path. See
`docs/technical/com_configbox_payments.md` §6 (channels) and invariant 9.

The same sweep over MCP is `cbx_poll_payments` (`payments:manage`) — the same function, so an assistant
holding the orders scope can run the recovery without a shell.

**`configbox:agentpay:refund <payment_id> [--cancel]`** refunds, in full, a payment an AI agent made
through ACP or UCP with a delegated credential (a Commerce payment ledger row, `#__cbx_payment`),
through the provider that charged it (`Commerce2PaymentService::refundDelegated()`); with `--cancel`
it cancels one still waiting for the buyer's 3-D Secure confirmation (`cancelDelegated()`). The row
moves to refunded / cancelled, `payment.status_changed` goes out, and the platform sees the refund as
an order adjustment. See `com_configbox_agent_commerce_protocols.md` (Agent payments).

```bash
php cli/joomla.php configbox:agentpay:refund 123
php cli/joomla.php configbox:agentpay:refund 124 --cancel
```

### 1.14 `configbox:product:*` — moving products between installs

`configbox:product:export` writes a product and everything belonging to it into a zip;
`configbox:product:import` puts one back. The Product Transfer admin screen does the same job with the
findings on screen; these are for the times a browser is the wrong tool — a staging→live deploy step, or
restoring a product a test removed.

```bash
php cli/joomla.php configbox:product:export --list                              # what is there
php cli/joomla.php configbox:product:export --sku=LAB-CARPORT -o /tmp/x.zip
php cli/joomla.php configbox:product:import /tmp/x.zip --dry-run                # read the check
php cli/joomla.php configbox:product:import /tmp/x.zip                          # add as new products
php cli/joomla.php configbox:product:import /tmp/x.zip --mode=exact --force     # replace the matching ones
```

**An ambiguous `--sku` is refused, not resolved.** SKUs are not unique in this schema, so picking the
first match would write a package that is right today and wrong tomorrow. The command lists the
candidates and asks for `--id`.

**How warnings are handled — the part that differs from the screen.** The screen collects a tick per kind
of warning before it will import. There is nobody to tick a box on a CLI, so:

| Level | On the CLI |
|---|---|
| **blocker** | Always refuses. No flag overrides it, `--force` included. |
| **warning** | Refuses *unless* accepted deliberately: with `--force` (never followed by a question, so a deploy script works whether or not its stdin is a terminal), or interactively by answering the prompt. |
| **notice** | Printed, and proceeded past. |

So a deploy step that has not said `--force` gets a refusal and exit `1` rather than a silent overwrite —
"no answer" means no, because an exact-mode import deletes records and can take live cart rows with them.

**`--new-ids` is the CLI form of the screen's "Give those items new IDs".** In `--mode=exact` the package
keeps its record IDs, and an ID it wants can already belong to an unrelated product on the target;
overwriting it would silently change *that* product, so it is a blocker. `--new-ids` imports just the
clashing items under fresh IDs and leaves the other products alone, re-aiming everything inside the
imported product that referred to them. It is ignored (with a warning) in `--mode=new`, where every
record gets a new ID anyway.

References *out* of the package — tax classes, customer groups, product lists — are matched **by name**
against the target's own records, never invented. One that cannot be found is reported and the field is
left empty.

**Languages are matched by base language.** A tag the target lacks fills the target's active tag of the
same language (en-US -> en-GB, fr-CA -> fr-FR, pt-BR -> pt-PT and back) unless the package carries that tag
itself. The check (and so the import's output) names each mapping as a notice, and each language the target
has no active language for as a warning: its texts are not imported.

**When it fails, four things are reported, because a CLI has nobody to ask a follow-up.** What went
wrong, **where in the package**, what state the install is in now, and where to look:

```
 [ERROR] The import failed: import of product 20931 in exact mode -> import of Products ID 20931
         -> import of Pages ID 71 -> import of Questions ID 402 -> import of Answers ID 118
         -> Storing a record of model "ConfigboxModelAnswers": A system error occurred.
         See identifier "yxlv8pi1tj" in the ConfigBox error log.

 [WARNING] 1 of 2 product(s) were imported before the failure and are STILL HERE — each product is
           committed on its own. This install now holds part of the package.

 [NOTE] Logs are in <log dir>: custom_product_transfer.log (what this feature adjusted or refused),
        configbox_errors.log (system failures, found by the identifier above), and — with ConfigBox
        debug mode on — configbox_debug.log for the step-by-step trace.
```

The trail comes from `KenedoException::addContext()`, which every level of the import adds itself to; the
CLI prints `getContextualMessage()` rather than `getMessage()`, which is the difference between the above
and a bare "A system error occurred". The partial-landing warning matters because products import one
transaction each: a package that fails on its third product has left two behind.

With **ConfigBox debug mode on** the whole sequence is in `configbox_debug.log` — one line per record
(`Product import: Answers 118 -> 4711`), the pass boundaries, the prune counts and the commit. Grep for
`Product import:` / `Product export:`.

`tools/check-transfer-failure-messages.sh` in the cbx-joomla project forces every failure this feature
has (wrong file, truncated copy, unwritable target, a record the database refuses, a multi-product
package that fails half way) and prints what both surfaces say about each.

The same job over MCP is `cbx_export_product` / `cbx_check_product_package` /
`cbx_import_product_package`, where the equivalent of `--force` is `acknowledge_warnings: true` —
[MCP server §3d](com_configbox_mcp_server.md).

Full detail of the package format, both modes and what is validated:
[Product transfer](com_configbox_product_transfer.md) — §7b compares all three surfaces side by side.

### 1.15 `configbox:engine:status` — which engine this install runs

```
php cli/joomla.php configbox:engine:status
```

Prints the facts that have to agree for a dev site and a shipped install to run the same engine, and
the verdict:

- **Vocabulary set** — `protected_files`, `protected_files_cb4` or `protected_files_cb4_objects`, as
  `helpers/init.php` selects it from `helpers/cache.php` and the classes present. This is also the set
  the component's code reads its results from, so it is the set the bundles must hold.
- **Built against** — the engine sources version in `helpers/ENGINE_VERSION`. Every set keeps its flat
  directory as the frozen base and new work lives in `<set>/<version>/`; this is the version the
  component runs and encodes from. A checkout without the file runs the flat set.
- **Sources** — the plaintext directory actually served (`/var/<set>/<version>` on a DDEV site), or
  "encoded bundle" on an install without the sources mounted, with the ionCube loader version.
- **Encoded from** — `helpers/encoded/ENCODED_FROM`: the set and version the committed bundles hold.
- **Bundles** — `match` when *Encoded from* names the vocabulary set at the built-against version;
  `MISMATCH` otherwise, naming both. **Exit code 1 on a mismatch** — use it as a deploy gate like
  `migrate --status`. An install without the sources runs the bundles, so a mismatch means its
  component misreads what the engine returns (an array engine under code reading value objects turns
  every auto-selection into NULL), and no dev site can show it because dev sites run the sources.
  `unknown` (no record) exits 0: it says nothing either way.

When init.php refuses to boot with *has no `<version>` directory*, the protected-files checkout on
the machine is behind the component: pull it (or, when you are the one starting that version, run
`build/engine-version.sh new <version>`). Under the hood: `ConfigboxCliHelper::getEngineStatus()`,
built on init.php's own resolver, so it answers exactly what the storefront loads.

### 1.16 `configbox:uploads:sweep` — orphaned upload files

Removes the files in `data/customer/public/file_uploads` that no stored selection names any more.

```bash
# Report what would go; removes nothing
php cli/joomla.php configbox:uploads:sweep --dry-run

# Remove them
php cli/joomla.php configbox:uploads:sweep

# Sweep files down to two hours old instead of the one-day grace period
php cli/joomla.php configbox:uploads:sweep --min-age=2
```

**Why they exist.** An upload question stores its file under that folder and a JSON record naming
the path as the selection. The file follows its position through the question-type hooks — copied
with a copied line, deleted with a removed one (`onSelectionCopied` / `onSelectionDiscarded`) — but two
things the hooks cannot reach: a configuration that is never finished keeps its selections in the
session only, and those expire with the session row; and every install that ran before the hooks
existed has the files of every removed position and abandoned cart since it went live.

**What counts as referenced.** The file name appearing in any place a selection lives: the
configuration rows of positions in carts, the frozen order configurations, and the session store. A
file named anywhere is kept, whatever its age. **The maintenance cleanup runs the same sweep** on its
schedule (`ConfigboxModelCleanup`), after the stale carts and orders are gone, so their files count
as unreferenced in the same round; the command is the on-demand and the look-first way.

**The grace period.** While customers get links to their configuration, a file waits as many days as a short link works
(28, unless changed in the settings), as a link may still name it. Otherwise a file younger than a day is never swept: it lands on disk in the request that
uploads it and is named in the session only when that request ends, so a sweep running in between
would take a file about to be referenced. `--min-age=<hours>` lowers it for a controlled run.

### 1.17 `configbox:materials:verify` — the materials lists' regression check

Runs every reference configuration — a saved set of selections with the materials it is supposed
to give — against the current materials lists, and reports per reference.

```bash
# Every product that has reference configurations
php cli/joomla.php configbox:materials:verify

# One product
php cli/joomla.php configbox:materials:verify --product=12

# A stale reference (one naming an answer that no longer exists) fails the run too
php cli/joomla.php configbox:materials:verify --stale-fails
```

**What a result means.** `PASS`: the purchasing list and the problems match the accepted result.
`DIFFERS`: what changed is listed — a part that is new, one that is gone, a quantity that moved, a
group promise now broken. `STALE`: a selection names an answer that no longer exists, so the
configuration cannot be ordered any more and the list it would give says nothing; reported, and a
failure only with `--stale-fails`. `ERROR`: the resolver threw; the ConfigBox error log has it.

**Why the exit code.** The references run by themselves after every change to a list in the admin
and show a badge there; this command is the same run for a deploy script or a CI job, so a
release that changes what an order would get stops before it ships. The rows a reference never
triggers, the answers no row mentions and the rest of the gaps report are on the admin's
Materials check screen, not here.

### 1.18 `configbox:materials:sync` — the parts catalogue follows the ERP

Imports the ERP's item master into the parts catalogue through the configured part sources.

```bash
# The schedule: every active source, what changed where the adapter can tell, everything once a day
php cli/joomla.php configbox:materials:sync

# One source, every part - what it no longer delivers goes obsolete
php cli/joomla.php configbox:materials:sync --source=3

# One source, what changed since its last successful run
php cli/joomla.php configbox:materials:sync --source=3 --mode=incremental
```

**Two rhythms.** An incremental run is blind to disappearance - a "modified since" filter returns
what changed, never what was deleted, and some sources have no such field at all. So only a FULL
run that read the whole catalogue marks the parts it did not see obsolete, and a run that failed
half-way obsoletes nothing. Parts are never deleted: materials rows point at them.

**Adoption.** A part typed by hand in the admin is provisional; when a source delivers the same part
number, the hand-made row is adopted - source, external id, the ERP's title and unit - keeping its
id, so every materials row that pointed at it still does.

**The maintenance cleanup runs the same schedule** on its interval; this command is the cron and
the on-demand way, and the admin's "Import now" button on a source runs the same code.

### 1.19 `configbox:webhooks:deliver` — the webhook queue

Sends what the webhook queue holds: deliveries of webhooks set to *Queued*, and failed
deliveries whose next attempt is due on the backoff schedule (1 min, 5 min, 30 min, 2 h, 12 h,
24 h, then given up).

```bash
# What is due
php cli/joomla.php configbox:webhooks:deliver

# Everything pending or failed of every active webhook, at once
php cli/joomla.php configbox:webhooks:deliver --now

# The test event to webhook 3 - exit 1 when the receiver did not take it
php cli/joomla.php configbox:webhooks:deliver --test=3
```

**The maintenance cleanup runs the same pass** on its interval; a cron running this every
minute makes queued webhooks near-immediate and retries prompt. Immediate webhooks never need
it - they are sent while the event happens. See `com_configbox_webhooks.md`.

**One pass at a time** (`Store\ScheduledJobs\JobLock`, a lock of the database): a pass that finds another one at work does
nothing, records no run, and reports `isBusy`. A person's click and `--now` wait up to ten seconds for it first.

### 1.19a `configbox:client:create` — machine clients

A customer's own assistant registers itself and is approved by the customer on the OAuth consent
screen. A purchasing system or an unattended agent has nobody to click *Allow*, so the store sets it
up here, bound to the customer it buys for; the machine then fetches one-hour access tokens itself
with its id and secret (OAuth `client_credentials`, no refresh token - it simply asks again).

```
php cli/joomla.php configbox:client:create "ACME purchasing" --for-customer=42 --scope=shop:order --order-limit=5000
php cli/joomla.php configbox:client:create --revoke=cbxm_…
```

| Argument / option | Meaning |
|---|---|
| `name` | What the client is. Shown to the customer on their account page. |
| `--for-customer=<id>` | The ConfigBox customer it buys for. Required. |
| `-s`, `--scope` | A permission of `shop`, repeatable. Default `shop:manage` (carts and quotes); `shop:order` allows binding purchases. Permissions of the staff areas are refused. |
| `--order-limit=<amount>` | What it may order alone, net per order. Above it the order is parked for a person. Default: no limit of its own. |
| `--revoke=<client id>` | Turn a client off instead of creating one; its access tokens stop working too. |

The **secret is printed once**, on the last line (the client id is the line before it), and only its
hash is stored. Exit codes: `0` on success; non-zero for an unknown customer, a permission of the staff areas,
an unreadable limit, or a `--revoke` of an id that does not exist.

### 1.19b `configbox:punchout:account` — PunchOut accounts

The accounts purchasing systems (SAP Ariba, Coupa, SAP SRM ...) sign in with to send their users into
the shop - see `com_configbox_punchout.md`. Each is bound to one shop customer; whoever arrives shops
as that customer.

```
php cli/joomla.php configbox:punchout:account                                   # list
php cli/joomla.php configbox:punchout:account acme --for-customer=42            # an OCI account
php cli/joomla.php configbox:punchout:account acme-ariba --protocol=cxml --for-customer=42
php cli/joomla.php configbox:punchout:account --revoke=3
php cli/joomla.php configbox:punchout:account --new-secret=3 --overlap=24      # old secret works 24 h more
```

| Argument / option | Meaning |
|---|---|
| `identity` | What the purchasing system signs in as: `USERNAME` (OCI) or the sender identity (cXML). Omit to list. |
| `--protocol=oci\|cxml` | Default `oci`. An identity is unique per protocol. |
| `--for-customer=<id>` | The ConfigBox customer whoever arrives shops as. Required to create. |
| `--title` | A name for your own listing. Default: the identity. |
| `--secret` | The password / shared secret. Default: one is generated. |
| `--revoke=<id>` | Turn an account off. |
| `--new-secret=<id>` | Give an account a new secret (printed once, like a new account's). |
| `--overlap=<hours>` | With `--new-secret`: how long the old secret keeps working, 0 or 1-168. Default 0. |

Creating (and `--new-secret`) prints the account id and then the **secret, once**, as the last two
lines. The listing shows no secrets, and names the system access an account belongs to. Exit codes: `0`
on success; `1` for an unknown customer, an unknown protocol, a duplicate identity, a `--revoke` or
`--new-secret` of an id that is not on, or of an account that belongs to a **system access** (a
customer's own setup - ended or re-keyed under System accesses, so the customer is told); `2` without the
`ai` add-on.

**Three doors, one implementation.** The back office (Commerce > PunchOut and purchase orders: *New
PunchOut account*, *New secret*, *Revoke*) and the MCP tools `cbx_create_punchout_account`,
`cbx_list_punchout_accounts`, `cbx_new_punchout_secret`, `cbx_revoke_punchout_account` call the same
`ConfigboxPunchoutHelper` functions: `createAccount()`, `listAccounts()`, `renewSecret()`, `endAccount()`
(the last two refuse an account of a system access), and `getHandOff()` for what to give the customer.

### 1.19c `configbox:agentlog:prune` — the agent activity log's retention

Removes the entries of the agent activity log (`#__cbx_agent_log` (old name `#__configbox_agent_log`)) that are older than the
store keeps them: everything past "Keep agent activity for this many days" (default 90), and the
finest entries - single selections, previews, reads - past their own, shorter figure (default 14).
`0` means "keep": for the first figure for good, for the second as long as the rest.

```bash
# What would go, without removing anything
php cli/joomla.php configbox:agentlog:prune --dry-run

# Remove what is past the settings
php cli/joomla.php configbox:agentlog:prune

# This once with other figures: everything older than 30 days, the finest older than 7
php cli/joomla.php configbox:agentlog:prune --days=30 --detail-days=7
```

Prints the two retentions in effect, how many entries are past each, how many were removed and how
many remain. Exit 0 when it ran (also when there was nothing to remove), 1 for an option that is not
a whole number of days or when the prune failed.

**The maintenance cleanup runs the same prune** on its interval, so no cron is needed; the command
is for doing it now, or for looking first. See `com_configbox_agent_activity_log.md`.


### 1.19d `configbox:agentlog:link` — what led to a quote or an order

```bash
php cli/joomla.php configbox:agentlog:link
```

Links each entry of the agent activity log to the quote or order it led to
(`#__cbx_agent_log_link` (old name `#__configbox_agent_log_link`)): the start of the configurations that ended up in the quoted or
ordered cart, each selection, preview and explanation on them, the cart changes, and the same agent's
product look-ups of those products shortly before. The back office's quote and order screens and the
customer's quote and order pages open the list with `ledto=quote:<id>` / `ledto=order:<id>`.

New quotes and orders are linked when the agent makes them, and the 3.8.96 update linked the history
once. Run it after restoring an older log, or when the update's warning says linking failed. It
writes only what is missing (INSERT IGNORE), so running it twice changes nothing.

Prints how many quotes and orders it looked at and how many links it wrote. Exit 0 when done (also
with nothing to link), 1 when the entries could not be linked.

### 1.19e `configbox:groups:backfill` — accounts into the website groups

```bash
php cli/joomla.php configbox:groups:backfill --dry-run    # list what would be done
php cli/joomla.php configbox:groups:backfill              # do it
```

Puts the site's accounts into the website groups of the store's setup - Sales partners, Direct
customers, Approvers - where it is certain: an employee of an approved sales partner; a member of a
customer's company, or an account with a quote, an order or a saved address; an approver or
administrator of a customer's company. Administrators, back-office users and blocked accounts are
never touched, and groups are only added. Everything else is "uncertain": listed, left alone, and
named by the dashboard's setup checklist (`groups-backfill`).

Migration 3.8.162 ran it once; the real run stores its report in the system variable
`groups_backfill_report`. New accounts get their group when they are created and at every sign-in
(`ConfigboxSetupGroups::applyToAccount()`), so the command is for a site that had accounts before,
or after groups were made by hand. Exit 0 when done (also with `--dry-run`), 1 when the run failed.
Core: `ConfigboxGroupBackfill::run($dryRun)`. Joomla only for now (WordPress roles are assigned at
sign-in; Magento has no website groups - see `com_configbox_approvals.md`).

### 1.19h `configbox:locator:geocode` — the dealer locator's pins

```bash
php cli/joomla.php configbox:locator:geocode            # look up what is missing or out of date
php cli/joomla.php configbox:locator:geocode --force    # look up every sales partner again
```

Gives every sales partner its pin on the dealer locator's map: looks up the coordinates of each
partner's address with the service chosen in **Settings › Sales partners › Dealer locator**
(OpenStreetMap or Google) where they are missing or the address changed since the last lookup (the
record keeps a hash of the address it was looked up from). Coordinates entered by hand on the company
record (`geo_source = manual`) are never replaced. OpenStreetMap is asked once a second, as its usage
policy wants; expired answers are removed from the lookup cache (`#__cbx_geocode_cache`) at the end.

Saving a partner does the same for that partner, and the locator page looks up two missing ones per
visit - the command does them all at once, e.g. after an import. Exit 0 when done (also when an
address was not found), 1 when the locator is switched off, no service is chosen, or the run failed.
Core: `ConfigboxPartnerLocator::refreshAllCoordinates($force, $onPartner)`. Joomla only for now. See
the admin guide's `commerce/set-up-the-dealer-locator.md`.

### 1.19f `configbox:secrets:rotate` — re-encrypt the stored credentials after the site secret changed

```bash
CBX_OLD_SITE_SECRET='the old secret' php cli/joomla.php configbox:secrets:rotate --dry-run   # check and count
CBX_OLD_SITE_SECRET='the old secret' php cli/joomla.php configbox:secrets:rotate             # do it
php cli/joomla.php configbox:secrets:rotate < old-secret.txt                                # or on standard input
```

CBX encrypts the credentials it stores (payment method keys and passwords, part-source passwords,
provider secrets) with a key derived from the site secret - Joomla's `$secret` in configuration.php
(`ConfigboxSecretStore`). Change that secret and every stored credential reads as empty until it is
encrypted again. The command finds every `enc:v1:` value in the CBX tables (ini blobs, plain columns
and JSON with escaped slashes), checks that each opens with the OLD secret's key - or already with the
current one, which it leaves alone - and only then re-encrypts them all in one transaction. One value
that opens with neither stops the run before anything is written.

The old secret comes from the environment variable `CBX_OLD_SITE_SECRET`, from a hidden prompt, or from
standard input - never from an argument (it would land in the shell history and the process list).
From standard input only the line ending is removed: a site secret may begin or end with a space
(WordPress keys can), so the value is otherwise taken as it is. Nothing it prints contains a secret.

What it cannot carry over: **sign-in backup codes** are hashes made with a key derived from the secret
(`ConfigboxSecretStore::deriveKey('signin-backup-codes')`) - they stop working and people make new ones
in their account. **Passkeys keep working**: their user handle (`deriveKey('signin-passkey-user-handle')`)
is only handed out when a passkey is registered, sign-in does not check it; passkeys registered after the
change get another handle for the same account.

Exit 0 when re-encrypted, when there was nothing to do, and on a dry run that found everything
readable; 1 when no old secret was given, the old secret is the current one, or a value opens with
neither. Core: `ConfigboxSecretRotation::rotate($oldSecret, $dryRun)`. See `com_configbox_payment_secrets.md`.

**Magento 2** has the same command (`bin/magento configbox:secrets:rotate`). Its site secret is
`crypt/key` in app/etc/env.php, the whole value. Magento's own `encryption:key:change` ADDS a line to
it, which changes the value as a whole: give the command the value as it was before, with all its lines
(a pipe or the environment variable; the prompt takes one line only). Not on WordPress yet.

### 1.19g `configbox:licence:*` — the licence and its add-ons

```bash
php cli/joomla.php configbox:licence:status
php cli/joomla.php configbox:licence:refresh [--force]
HTTP_HOST=cbx-joomla.ddev.site php cli/joomla.php configbox:licence:dev-install [--addons=portal,ai] [--remove]
```

- **`licence:status`** prints what the stored entitlement says (state, each add-on with source and
  end, the domain role, the last check and the last error). It never calls the licence server.
  Exit 0.
- **`licence:refresh`** is the day's check (scheduled job `licence_refresh`, needed where PHP does
  not run under PHP-FPM): nothing when today's check succeeded or the last failure is less than an
  hour ago, else one call to the licence server; `--force` checks now. A site with nothing to check
  with yet - no address recorded (a fresh install set up from the console, before its first web
  request) or no licence key - is not checked: it prints `NOT_READY` and what is missing, sends
  nothing and records no failure; `--live-site` supplies the address for the run while none is
  recorded. `licence:status` then shows a `Next check : NOT_READY - …` line. Exit 0 checked, not due
  or not ready, 1 the check failed (the stored entitlement keeps applying).
- **`licence:dev-install`** (development hosts only) points the site at its own licence mock in
  `build/licence-mock/`, switches the development mode on and installs every add-on, complimentary
  (`--addons` for fewer, `--remove` to switch it off). Exit 0, 1 when it is not a development host,
  the mock is missing or the first check failed. Run it once per development site and slot.

**How the CLI identifies the installation.** The entitlement is bound to the site's address, and on the
console that is the address the site's web requests recorded (system var `licence_site_url`) - not
`--live-site`, `live_site`, `HTTP_HOST` or WP-CLI's `--url`. Those only decide which URLs a command prints,
so `configbox:api:export --live-site=https://store.example.com` runs with this installation's add-ons, cron
needs no host, and no command (other than `licence:dev-install`) ever rebinds the licence to another host.
`licence:dev-install` is the exception: it binds to the host it is given (`HTTP_HOST` or `--live-site`),
which is why it is the one command above that takes one. Only on a site no web request has reached yet does
the console fall back to what it is told. See `com_configbox_licensing.md`.

**Add-on commands.** The CLI is base, but a command that only makes sense with an add-on follows it
(`withAddon()` in the command's description): `materials:sync`, `materials:verify` need `bom`; `mcp`,
`key:create`, `api:export`, `generate-types`, `agentlog:link`, `chatadvisor:relay`,
`punchout:account`, `client:create`, `recommendations:remind` need `ai`. Without it they print one line on stderr,
`addon_required: <id> — <name> is not part of this CBX licence. …`, and exit **2**. The runner checks this for every
command, on every host (§2).

### 1.21 The scheduled jobs — which commands belong in cron, and how the back office knows

The commands meant for the host's scheduler are
declared in ONE place, `ConfigboxScheduledJobsHelper::getJobs()` (`helpers/scheduledjobs.php`):

| Job key | Command | Recommended | Counts as stopped after | Matters when | Without a cron |
|---|---|---|---|---|---|
| `chat_analysis` | `configbox:chatadvisor:analyze` | hourly | 24 h | the AI assistant is configured (configurator or product finder) | nothing runs; the journal's button does 3 conversations per click |
| `vendor_relay` | `configbox:chatadvisor:relay` | — | 24 h | the assistant is configured and `ai_vendor_relay` is on | covered by `chat_analysis`, which relays at its end |
| `materials_sync` | `configbox:materials:sync` | hourly | 24 h | an active part source that is not pushed | the maintenance cleanup runs the same schedule on its interval |
| `webhooks_deliver` | `configbox:webhooks:deliver` | every minute | 3 h | an active webhook | the maintenance cleanup runs the same pass on its interval |
| `payments_poll` | `configbox:payments:poll` | every 15 min | 6 h | a published payment method whose provider `supportsPolling()` | nothing else polls |
| `tracking_send` | `configbox:tracking:send` | every 5 min | see `getJobs()` | the store's server reports to Google Analytics (`tracking_ga4_sender` = `server`) | the maintenance clean-up sends on its interval; Google takes events up to 72 hours old |
| `translation` | `configbox:translation:run` | every 5 min | 6 h | a language CBX translates that is running | the page with the progress, while it is open |
| `configuration_links_prune` | `configbox:configurationlinks:prune` | hourly | 24 h | the table of short links holds a row (a working link, or an expired one kept for a year) | the maintenance clean-up does the same on its interval; until then an expired link keeps its selections and files |
| `shipments_update` | `configbox:shipments:update` | hourly | see `getJobs()` | an active account with a carrier | the maintenance clean-up does the same on its interval; a parcel is asked about every two hours at most, for 60 days |
| `recommendation_reminders` | `configbox:recommendations:remind` | hourly (sends once a day) | 48 h | an active recommendation (open, in progress, in review) - with or without the AI assistant | only the end of a `chat_analysis` run sends them, so a store without the assistant sends none |

**`configbox:recommendations:remind`** (no options; exit 0 also when nothing was due, 1 when the run
failed) calls `ConfigboxScheduledJobsHelper::runRecommendationReminders()`:
`ConfigboxRecommendationWorkflow::markVendorReviewDue()` and `sendReminders()`, recorded as the job's
run with the counts `assignees`, `supervisor`, `digest`. Idempotent per day: `last_reminded_at` per
item (stamped only once a mail about it went out - what nobody could be told is tried again by the next
run), the sysvar `recommendation_digest_last` for the list. `analyzeIdleConversations()` still calls
the same two at its end, which sends nothing twice for the same reason. WordPress and Magento run it
through `runDue()`; their own CLI wrappers for it are still to come.

`configbox:agentlog:prune` is deliberately NOT a scheduled job either - the maintenance cleanup
prunes the agent activity log, and nothing depends on it happening within the hour.
`configbox:agentlog:link` is a one-off repair, not a job: quotes and orders are linked as they are made.
`configbox:uploads:sweep` is deliberately NOT a scheduled job: the maintenance cleanup does the
identical sweep, and a file is only swept after a day's grace anyway, so a cron adds nothing.
`configbox:materials:verify` is a deploy/CI check.

**The maintenance cleanup** (`ConfigboxModelCleanup::cleanUp()`, called from
`ObserverSystem::onConfigboxInitialized()` on every non-CLI request) runs at most once per
`intervals` hours (Settings → Maintenance Intervals, default 24) and only when a request comes in.
It deletes temporary users, unordered order records and expired labels, sweeps orphaned uploads,
prunes the authoring assistant's conversations, runs `ConfigboxPartSyncHelper::runScheduled()`
and `ConfigboxWebhookHelper::deliverDue(200)`. It does not poll payments and does not analyse
conversations.

**How "is the cron installed" is answered.** PHP cannot read a crontab, so the answer comes from
the other end: the functions that do the work record every run, and a job that matters but has no
recent SCHEDULED run is reported. The recording sits in shared component code, inside the functions
every platform's wrapper already calls, so no wrapper has to do anything:

| Job | Recorded in |
|---|---|
| `chat_analysis` | `ConfigboxChatAdvisorHelper::analyzeIdleConversations($idleMinutes, $max, $trigger)` (through `ConfigboxChatAnalysisScheduleHelper`) |
| `materials_sync` | `ConfigboxPartSyncHelper::runScheduled($trigger)` — the form without `--source`; a single-source run is not the schedule and is not recorded |
| `webhooks_deliver` | `ConfigboxWebhookHelper::deliverDue($limit, $force, $trigger)` — not `--test` |
| `payments_poll` | `ConfigboxPaymentService::pollPending($minutes, $limit, $trigger)` |
| `configuration_links_prune` | `ConfigboxConfigurationLinks::prune($trigger)` — counts `expired`, `removed` |
| `shipments_update` | `Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentUpdates::run($trigger)` - counts `asked`, `changed` |
| `vendor_relay` | `ConfigboxScheduledJobsHelper::runVendorRelay($trigger)` — the relay helper keeps no record itself, so a wrapper that wants the relay's own runs recorded calls this instead of `relayPending()` (the Joomla command does) |

`$trigger` says who started the run. Left out, it is `console` on the command line and `manual`
in a web request. `manual` (a button, an agent's call — the MCP tool passes it explicitly, because
a stdio MCP server runs on the command line too) and `maintenance` (the cleanup) are **not**
scheduled; every other value is, including one a platform makes up.

**A platform's own scheduler** — WP-Cron — runs in a web request, so it has to name itself:

```php
// one hook per job ...
ConfigboxScheduledJobsHelper::run(ConfigboxScheduledJobsHelper::JOB_WEBHOOKS_DELIVER, 'wp-cron');

// ... or one frequent tick for all: runs every job that matters on the site and whose
// recommended interval has passed since its last scheduled run; returns the keys that ran
ConfigboxScheduledJobsHelper::runDue('wp-cron');
```

`run()` does what the console command does with its default options and returns what the work
returned (`null` when the job is not needed on the site).

**The records** are system vars, two per job, each a JSON object
`{"started_at", "finished_at", "status", "trigger", …the job's own counts}`:
`scheduled_job_<key>_scheduled` (the last scheduled run) and `scheduled_job_<key>_unscheduled`
(the last manual or maintenance run). `chat_analysis` keeps its older keys
`chat_analysis_last_run_schedule` / `chat_analysis_last_run_manual`. `status` is `running` between
start and finish; a `running` record older than 30 minutes is a run that died.

```bash
php cli/joomla.php configbox:sysvar:get scheduled_job_webhooks_deliver_scheduled
```

**What reads them.** `ConfigboxScheduledJobsHelper::getStatus($jobKey)` answers
`not-needed | never | stale | running | ok` with a sentence; `renderNotice($jobKey)` is the
warning under the title of the part sources, webhooks and payment methods screens (list and
form; empty when the job is fine or not needed); `getJobsNeedingAttention()` feeds the dashboard's
**Scheduled jobs** health item (`ConfigboxModelDashboard::getIssues()`); and
`ConfigboxChatAnalysisScheduleHelper::getStatus()` words the journal's status line from the same
state. Every one links to the job's section of the guide article
`admin-guide/getting-started/schedule-the-recurring-scripts.md` — the section's heading slug is
the job's `helpAnchor`, so renaming a heading there means changing the registry.

**Adding a job.** (1) An entry in `getJobs()`: command, recommended interval, `staleAfter`,
`helpAnchor`, whether the cleanup is a fallback. (2) Its condition in `isNeeded()`. (3) Its three
texts in `getJobTexts()` — name, what is not happening, what happens instead — as KText keys with
the English in code, translated in every `language/<tag>/backend.ini`. (4)
`recordStart()`/`recordFinish()` around the work, in the shared function, with a `$trigger`
parameter. (5) A case in `run()`. (6) A section in the guide article whose heading is the job's
name. (7) `renderNotice()` on the screen the feature is worked on.

### 1.20 Recipes — the commands composed

**Deploy step** (fails the deploy loudly instead of 500-ing the first visitor):

```bash
php cli/joomla.php configbox:migrate            # apply; names what it ran
php cli/joomla.php configbox:migrate --status   # gate: non-zero if anything is still pending/frozen
php cli/joomla.php configbox:cache:clear        # caches rebuild lazily
```

**"Is this install actually migrated?"** (e.g. mid-CB4-upgrade, or a site that 500s on product pages):

```bash
php cli/joomla.php configbox:migrate --status
```

**Recovering from a failed migration:**

```bash
php cli/joomla.php configbox:migrate --status             # which script failed, with what error
# fix the script (usually: add the idempotency guard — see com_configbox_migrations.md)
php cli/joomla.php configbox:migrate:unblock              # lift the freeze (explains first, confirms)
php cli/joomla.php configbox:migrate                      # resume; succeeded scripts stay skipped
```

**Skipping a script that cannot pass** (its effect is already in the schema / not applicable here):

```bash
php cli/joomla.php configbox:migrate:unblock --skip-version=3.6.2   # loaded gun — read §1.3 first
```

**Smoke-testing after a migration** without a browser (renders exactly what the web endpoint would):

```bash
php cli/joomla.php configbox:run-task configuratorpage display page_id=29 --user=customer@example.com
```

---

### 1.19d `configbox:sampledata:seed` — the sample data every platform shares

Fills a **dev or demo** store with one declared data set: the demo catalogue, customer groups, parts,
sales partners with territories, regional managers, companies with people in every role, quotes and
orders in every state, two years of generated history, invitations and agent activity - and, as a
second layer, the standing `E2E…` fixtures of the test suites. The data is in the component
(`sampledata/`), so it is the same on Joomla, WordPress and Magento. Reference:
`../testing/sample-data.md`.

```bash
# The demo layer (the default); the switch marks the site as one that may be seeded
CB_SAMPLE_DATA=1 php cli/joomla.php configbox:sampledata:seed

# Both layers, with the inventory of what is there afterwards
CB_SAMPLE_DATA=1 php cli/joomla.php configbox:sampledata:seed --layer=all --report

# What a run would make and change, without writing
CB_SAMPLE_DATA=1 php cli/joomla.php configbox:sampledata:seed --layer=all --dry-run

# Only some sections
CB_SAMPLE_DATA=1 php cli/joomla.php configbox:sampledata:seed --section=materials,catalog

# Move the two years of history up to today
CB_SAMPLE_DATA=1 php cli/joomla.php configbox:sampledata:seed --section=history --reset
```

| Option | Meaning |
|---|---|
| `--layer=demo\|suite\|all` | Which layer; default `demo`. |
| `--section=<a,b>` | Only these sections: `settings`, `groups`, `materials`, `catalog`, `managers`, `companies`, `people`, `requests`, `history`, `documents`, `invitations`, `activity`, `accounts`. They run in that order whatever order is given. |
| `--dry-run` | Reports, writes nothing. |
| `--reset` | Removes the Commerce records the layer owns in the chosen sections first (requests, people, history, documents, invitations, activity), then makes them again. Products, customer groups, companies and host accounts are never removed. |
| `--report` | Prints the inventory of each layer after the run. |
| `--force` | Runs although the site is not marked as a dev or demo site. |

Idempotent: every record is found again by a natural key (SKU, title, company name, e-mail address,
document number); a second run says `Everything was there already` and writes nothing. It creates
**no host users** and touches no password - an account of `../testing/accounts.md` that the host
does not know is reported and skipped.

**Refuses** when Commerce is live, and otherwise unless `CB_SAMPLE_DATA=1` (or
`CB_TESTAUTOMATION_CLI=1`) is in the command's environment, the platform says it is a demo site
(`sampleDataIsDemoSite()`), or `--force` is given.

**Development checkouts only.** Release packages (4.0.1 and later, every platform) leave
`sampledata/` out. On such an install the command answers "Sample data isn't part of release
packages; it's available in development checkouts" and exits with `1`, before the guard or the
option checks (`ConfigboxSampleDataHelper::isAvailable()`; the report carries `unavailable: true`,
and `describeSampleDataResult()` prints the reason on its own). The command stays registered, so
`list` shows it everywhere.

Exit codes: `0` done; `1` refused, a wrong layer or section, a failure, or no sample data on this
install; `2` done, but something was skipped (the lines say what).

## 2. Architecture — where the code lives

Every command exists **once**, as a class of the component. A console of a host is reached through an adapter:

```
src/Framework/Console/            the contract, without a class of any host's console
    Command                       describe() and run(Input, Output): what a command is
    Description                   name, summary, arguments, options, help, permission, add-on, updates
    Input, Output                 what was typed, and what can be written; the same for all consoles
    CommandList                   the component's commands, the retired names, a store's command classes
    CustomCommands                the store's cli/commands.php (§6)
    Runner                        starts CBX, checks the add-on and the key, runs, turns a failure into exit 1
    CommandLine                   how this console is called: `php cli/joomla.php`, `php bin/magento`, `wp`
src/Framework/Console/Symfony/    adapter for Joomla's console, bin/magento and other Symfony consoles
src/Framework/Console/WpCli/      adapter for WP-CLI
src/<Area>/Commands/<Name>Command.php    the commands: Catalog, Sales, Store, Api, Assistant, Framework …
helpers/cli.php                   ConfigboxCliHelper: the work behind the older commands, also used by the
                                  back office and by MCP tools
```

**Two moments.** `describe()` is asked on every call of the console, to list the commands and to show help. CBX has
not started then: `src/autoload.php` is all there is, no database, no settings, no host. The object is made when the
command runs, after the start; its constructor is filled in by the container.

```php
class ImportStockCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('cbx:stock:import', 'Import the stock of a file')
            ->argument('file', 'The CSV file.')
            ->flag('dry-run', 'Report, write nothing.')
            ->needs('materials:manage')
            ->withoutUpdates()
            ->help("...\n\nExit codes:\n  0  ...\n  1  ...");
    }

    public function __construct(protected StockRecords $stock) {}

    public function run(Input $input, Output $output): int { ...; return self::DONE; }
}
```

**A new command** is such a class plus its line in `CommandList::COMMANDS`. Every host has it with that; nothing is
written per host. It then needs a row in §1, §4 and §4.1, a run of `configbox:docs:reference`, and a test.

**Updates of the database.** CBX applies the updates that wait when it starts. `withoutUpdates()` keeps a command from
that: the `migrate` commands, which have to report on them, the ones that only look, and the scheduled ones.
`withoutUpdates($when)` does so only for calls `$when` says yes to (`fn (Input $input) => $input->isOn('status')`).
The other commands apply them, on every host.

**What the runner does for every command**, so that no command has to: refuse without the add-on
(`withAddon('ai')`, exit 2) or with a key that does not hold the permission (`needs()`, exit 3), each with one line on
standard error and nothing else; check that numbers are numbers; write one line for a failure nothing caught, log it,
and exit 1. The place in the code is written with `-v` (`--debug` on WordPress).

**Lists** (`config:list`, `sysvar:list`, `key:list`, `strings:purge --status`, `product:export --list`) take
`--format=table|csv|json|yaml|count`. Only the table cuts long values. A script reads `--format=json`: the names of the
fields stay, and a value that is not there is `""`.

**Help** is one line per paragraph in the code; the console breaks it. It names no path and no call of one host: the
marks `%command.full_name%`, `%call …%`, `%custom …%` and `%customization%` stand for them (`Description::help()`).

---

## 3. How the commands get into Joomla's console

An extension adds commands to Joomla's console with a plugin of the group **`console`** that listens to
`ApplicationEvents::BEFORE_EXECUTE`. `plugins/console/configbox` is that plugin, and it holds nothing but that: it
hands the entries of `SymfonyCommands` to Joomla's console, each in one small class (`CbxCommand`) because Joomla's
console has a command class of its own. It says how CBX is started there: with a `SiteApplication` as Joomla's current
application, because CBX works with the website's session, router and customers.

Offering the commands starts nothing of CBX. `php cli/joomla.php cache:clean` or `extension:install` therefore runs
as if CBX were not there, also while its database is broken.

**The plugin must be installed and enabled** for the commands to appear. The package does both. In a checkout:

```bash
php cli/joomla.php extension:discover
php cli/joomla.php extension:discover:install --eid=<discovered id>
# then enable "CBX - Console commands" (group: console) in Extensions → Plugins
```

### 3.1 The website's address on Joomla's console

A console has no address of its own. Joomla takes it from `--live-site=<url>`, else from `$live_site` in
`configuration.php`. CBX then uses the environment variable `HTTP_HOST`, the setting "Shop address" and the address
the website's own requests recorded, in this order.

**A slash at the end of `--live-site` makes no difference; a port is kept as it is typed, also the usual one.**
`https://shop.example.com` and `https://shop.example.com/` give the same links, `https://shop.example.com:8443/` gives
`https://shop.example.com:8443/…`, and `https://shop.example.com:443` gives links with `:443` in them: leave the usual
port out. A folder counts (`https://example.com/store/` gives `https://example.com/store/…`), and so does the scheme.

---

## 4. Command reference summary

| Command | Arguments | Options | Core method |
|---|---|---|---|
| `configbox:cache:clear` | — | — | `ConfigboxCliHelper::clearCache()` |
| `configbox:migrate` | — | `--status`, `--clear-failed-flag` | `ConfigboxCliHelper::applyMigrations()` / `getMigrationStatus()` |
| `configbox:migrate:unblock` | — | `--dry-run`, `--skip-version=<v>`, `--track=<core\|customization>` | `ConfigboxCliHelper::unblockMigrations()` |
| `configbox:charset` | — | `--status` | `ConfigboxCliHelper::convertCharset()` / `getCharsetStatus()` |
| `configbox:run-task` | `controller`, `[task=display]`, `[param...]` | `-u\|--user`, `--output-mode` | `ConfigboxCliHelper::runTask()` |
| `configbox:mcp` | — | `-s\|--scope` (repeatable, `<area>:<level>`), `-p\|--preset`, `--read-only`, `--in-process`, `--call` (internal) | `ConfigboxMcpHelper::runStdioLoop()` / `executeTool()` / `setGrantedScopes()` |
| `configbox:config:get` | `key` | `-l\|--language` | `ConfigboxCliHelper::getConfig()` |
| `configbox:config:set` | `key`, `value` | `-l\|--language` | `ConfigboxCliHelper::setConfig()` |
| `configbox:config:list` | — | `-l\|--language`, `--editable-only`, `--format` | `ConfigboxCliHelper::listConfig()` |
| `configbox:sysvar:get` | `key` | — | `ConfigboxCliHelper::getSystemVar()` |
| `configbox:sysvar:set` | `key`, `value` | — | `ConfigboxCliHelper::setSystemVar()` |
| `configbox:sysvar:list` | — | `--format` | `ConfigboxCliHelper::listSystemVars()` |
| `configbox:generate-types` | — | `--check`, `--schema-drift`, `--ignore-customization`, `--output-dir=<dir>` | `ConfigboxCliHelper::generateTypes()` / `checkTypes()` / `reportTypeSchemaDrift()` |
| `configbox:docs:reference` | — | `--check`, `--lint` | `ConfigboxDocsReferenceHelper::write()` / `check()` / `getLint()` |
| `configbox:strings:purge` | — | `--status` (with `--format`) | `ConfigboxCliHelper::getOrphanedStringStatus()` / `purgeOrphanedStrings()` |
| `configbox:uploads:sweep` | — | `--dry-run`, `--min-age=<hours>` | `ConfigboxCliHelper::sweepOrphanedUploads()` → `ConfigboxQuestionUpload::sweepOrphanedFiles()` |
| `configbox:materials:verify` | — | `--product=<id>`, `--stale-fails` | `ConfigboxCliHelper::verifyMaterials()` → `ConfigboxBomHelper::runReferencesOfProduct()` |
| `configbox:materials:sync` | — | `--source=<id>`, `--mode=full\|incremental` | `ConfigboxCliHelper::syncPartSources()` → `ConfigboxPartSyncHelper::run()` / `runScheduled()` |
| `configbox:webhooks:deliver` | — | `--now`, `--limit=<n>`, `--test=<id>` | `ConfigboxWebhookHelper::deliverDue()` / `sendTest()` |
| `configbox:agentlog:prune` | — | `--dry-run`, `--days=<n>`, `--detail-days=<n>` | `ConfigboxCliHelper::pruneAgentLog()` → `ConfigboxAgentLogHelper::prune()` |
| `configbox:agentlog:link` | — | — | `ConfigboxCliHelper::linkAgentLog()` → `ConfigboxAgentLogHelper::linkAllLeadUps()` |
| `configbox:groups:backfill` | — | `--dry-run` | `ConfigboxGroupBackfill::run()` |
| `configbox:locator:geocode` | — | `--force` | `ConfigboxPartnerLocator::refreshAllCoordinates()` |
| `configbox:sampledata:seed` | — | `--layer=<demo\|suite\|all>`, `--section=<a,b>`, `--dry-run`, `--reset`, `--report`, `--force` | `ConfigboxCliHelper::seedSampleData()` → `ConfigboxSampleDataHelper::seed()` |
| `cbx:key:create` | `name` | `-p\|--permission` (repeatable), `--preset`, `--owner`, `--everything`, `--server`, `--for-customer=<id>`, `--contact`, `--expires`, `--order-limit=<amount>` | `ConfigboxCliHelper` → `Api\Keys` |
| `configbox:client:create` | `name` | `--for-customer=<id>`, `-s\|--scope` (repeatable), `--order-limit=<amount>`, `--revoke=<client id>` | `ConfigboxOauthHelper::createMachineClient()` / `revokeMachineClient()` |
| `configbox:punchout:account` | `identity` | `--protocol=oci\|cxml`, `--for-customer=<id>`, `--title`, `--secret`, `--revoke=<id>`, `--new-secret=<id>`, `--overlap=<hours>` | `ConfigboxPunchoutHelper::createAccount()` / `listAccounts()` / `endAccount()` / `renewSecret()` |
| `cbx:key:list` | — | `--all`, `--format` | `ConfigboxCliHelper` → `Api\Keys` |
| `cbx:key:revoke` | `id` | — | `ConfigboxApiTokenHelper::revokeAsStore()` |
| `cbx:key:server` | — | `--reset` | `Api\Keys\ServerKey` |
| `cbx:signin:reset` | `username` | `--reason`, `--stolen` | `Customer\AccountSecurity\SignInResets::resetOnServer()` |
| `cbx:key:permissions` | — | `--json` | `Api\Tokens\TokenScopes` |
| `configbox:api:export` | — | `-d\|--dir`, `-f\|--format` (repeatable), `--fragment` | `ConfigboxOpenApiHelper::buildDocument()` / `ConfigboxPostmanHelper::buildCollection()` / `ConfigboxApiHtmlHelper::render()` |
| `configbox:chatadvisor:analyze` | — | `--idle-minutes=<n>`, `--max=<n>` | `ConfigboxChatAdvisorHelper::analyzeIdleConversations()` |
| `configbox:chatadvisor:relay` | — | `--dry-run` | `ConfigboxChatVendorRelayHelper::relayPending()` (a real run through `ConfigboxScheduledJobsHelper::runVendorRelay()`) |
| `configbox:platform:check` | — | `--without-database`, `--all` | `Framework\Platform\Checks\ContractChecks::run()` |
| `configbox:payments:poll` | — | `--minutes=<n>`, `--limit=<n>` | `ConfigboxPaymentService::pollPending()` |
| `configbox:vatids:recheck` | — | `--limit=<n>` | `ConfigboxVatIdValidation::recheckPending()` |
| `configbox:tracking:send` | — | `--limit=<n>` | `ConfigboxTracking::sendQueued()` |
| `configbox:translation:run` | — | `--seconds=<n>` | `Catalog\Translation\BackgroundTranslation::run()` |
| `configbox:configurationlinks:prune` | — | — | `ConfigboxConfigurationLinks::prune()` |
| `configbox:shipments:update` | — | — | `ShipmentUpdates::run()` |
| `configbox:recommendations:remind` | — | — | `ConfigboxScheduledJobsHelper::runRecommendationReminders()` |
| `configbox:agentpay:refund` | `payment_id` | `--cancel` | `Commerce2PaymentService::refundDelegated()` / `cancelDelegated()` |
| `configbox:product:export` | — | `--sku` (repeatable), `--id` (repeatable), `-o\|--out`, `--list` (with `--format`) | `ConfigboxProductTransferHelper::exportProducts()` |
| `configbox:product:import` | `package` | `--mode=<new\|exact>`, `--new-ids`, `-f\|--force`, `--dry-run` | `ConfigboxProductTransferValidationHelper::validatePackage()` / `ConfigboxProductTransferImportHelper::importProduct()` |
| `configbox:licence:status` | — | — | `ConfigboxCliHelper::getLicenceStatus()` |
| `configbox:licence:refresh` | — | `--force` | `ConfigboxCliHelper::refreshLicence()` → `ConfigboxLicense::refresh()` / `checkNow()` |
| `configbox:licence:dev-install` | — | `--addons=<a,b>`, `--remove` | `ConfigboxLicense::installDevEntitlement()` / `removeDevEntitlement()` |
| `configbox:custom` (§6) | `[command_name]`, `[args...]` | any (passed through) | `Framework\Console\CustomCommands` / `CustomCommandRunner` |

### 4.1 Exit codes

A deploy step or a cron job branches on the exit code and never reads the prose, so every command's
`--help` ends with an **`Exit codes:`** block in one shared format (two spaces, the code, two spaces,
what it means), and this table repeats them. The rules all commands follow:

- **`0`** means the command did what was asked — including "there was nothing to do" and a
  `--dry-run`/`--status` that only reports, except where a report-only mode is a deploy gate
  (`migrate --status`, `charset --status`, `generate-types --check`), which exit `1` when they find work.
- **`1`** means it did not, and the output says why. A **wrong command line** — an unknown option, a
  missing argument — is also `1`: the console refuses it before the command runs.
- **`2`** is used by exactly two stock commands, each for one documented case (`chatadvisor:analyze`: a
  wrong `--source`; `sampledata:seed`: done, but something was skipped).
  And by every **add-on command** whose add-on is not in the licence (`withAddon()`,
  §1.19g): one stderr line `addon_required: <id> — …`, nothing run.
- **`3`** means the key the command runs with does not hold its permission: one line on standard error, nothing run.
- An error nothing catches (the database is down, say) is `1` with one line of what went wrong. Treat **any non-zero**
  as failure all the same: a custom command passes its own code through.

CLI-HELP-01 (`tests/specs/cli/cli-commands.spec.ts`) fails when a command's help has no exit codes or a
command is missing from this document. The wording below leaves out "or a wrong command line" from
every `1`, which is true of every command.

| Command | `0` | `1` | `2` / other |
|---|---|---|---|
| `configbox:agentlog:prune` | done, also when there was nothing to remove and with `--dry-run` | `--days` or `--detail-days` is not a whole number, the entries could not be removed | — |
| `configbox:agentlog:link` | done, also when there was nothing to link | the entries could not be linked | the add-on is not in the licence (`addon_required`) |
| `configbox:api:export` | the files were written | an unknown `--format`, the directory could not be created, the description could not be built or a file could not be written | the add-on is not in the licence (`addon_required`) |
| `configbox:cache:clear` | the caches are cleared | the cache could not be cleared | — |
| `configbox:charset` | converted, or every table was already right (with `--status`: every table is right) | a conversion failed, with `--status` at least one table is not on the recommended set | — |
| `configbox:chatadvisor:analyze` | ran, also when nothing was due, the assistant is not set up or another run is still going | at least one review failed (the CBX error log has the details) | `--source` is not human, agent or both |
| `configbox:chatadvisor:relay` | sent, nothing was due, the relay is off, a `--dry-run`, or the endpoint asked to wait | the endpoint refused the batch or could not be reached (it is retried on the next run) | the add-on is not in the licence (`addon_required`) |
| `configbox:client:create` | the client is set up (client id and secret printed last), or turned off with `--revoke` | there is no such client to turn off, the client could not be set up (an unknown customer or scope, a missing name or `--for-customer`) | the add-on is not in the licence (`addon_required`) |
| `configbox:config:get` | the value is printed (an empty line for an empty value) | there is no such setting or it cannot be read | — |
| `configbox:config:list` | the list is printed | the settings could not be read | — |
| `configbox:config:set` | the setting is saved | there is no such setting, it cannot be set from the CLI, or the value did not pass the check - nothing was changed | — |
| `configbox:custom` | the custom command succeeded, or the list is printed | the commands file could not be loaded, there is no such custom command, or it stopped with an error | any other code is the custom command's own |
| `configbox:engine:status` | the bundles hold the engine this component is built for (or there is no record to compare) | the bundles do not match - re-encode before shipping; or the status could not be read | — |
| `configbox:docs:reference` | written; with `--check` every page matches the code | `--check` found a missing, stale or orphaned page, or a page could not be written | — |
| `configbox:generate-types` | generated; with `--check` everything is current; `--schema-drift` always (it only reports) | `--check` found a missing, stale or orphaned file, a directory was not writable, `--output-dir` was combined with `--check` | the add-on is not in the licence (`addon_required`) |
| `configbox:licence:dev-install` | installed, or removed with `--remove` | not a development host, the mock is missing, or the first check failed | — |
| `configbox:licence:refresh` | checked, or not due | the check failed (the stored entitlement keeps applying) | — |
| `configbox:licence:status` | the state is printed | — (only a wrong command line) | — |
| `configbox:materials:sync` | every source imported, or there is no active source | a source failed (its record and the log carry the error), `--source` or `--mode` is wrong | the add-on is not in the licence (`addon_required`) |
| `configbox:materials:verify` | every reference configuration passes (stale ones are only reported), or there is none | a reference gives different materials - or is stale, with `--stale-fails`; `--product` is not an id | the add-on is not in the licence (`addon_required`) |
| `configbox:mcp` | the client closed the connection (the normal end) | an unknown `--scope` or `--preset` | the add-on is not in the licence (`addon_required`) |
| `configbox:migrate` | applied, or nothing was pending (with `--status`: nothing is pending) | a script failed, updates are frozen, another process holds the update lock, with `--status` something is pending or frozen | — |
| `configbox:migrate:unblock` | unblocked, nothing was blocked, a `--dry-run`, or you answered no at the prompt | `--track` is not core or customization, the freeze could not be lifted (e.g. a malformed `--skip-version`) | — |
| `configbox:platform:check` | nothing is wrong (what the host does not have is "not checked") | at least one answer of the website system is wrong | — |
| `configbox:payments:poll` | the payments were asked about, also when none was due | the sweep failed | — |
| `configbox:recommendations:remind` | done, also when nothing was due | the run failed | the add-on is not in the licence (`addon_required`) |
| `configbox:agentpay:refund` | refunded / cancelled | the provider refused, the payment is not a delegated one in the right state, or a missing argument | — |
| `configbox:product:export` | the package is written, or the list is printed (`--list`) | no product named, an unknown or ambiguous SKU, an unknown id, or the package could not be written | — |
| `configbox:product:import` | imported, a `--dry-run` without blockers, or you answered no at the prompt | no such file, an unknown `--mode`, a blocker, warnings in a non-interactive run without `--force`, or the import failed | — |
| `configbox:punchout:account` | the account is set up or has a new secret (id and secret printed last), the list is printed, or the account is turned off | there is no such account that is still on, it belongs to a system access, the account could not be set up | the add-on is not in the licence (`addon_required`) |
| `configbox:run-task` | the task ran; its output is printed | a parameter is not key=value, `--user` names nobody, or the task failed (also an unknown controller or task) | — |
| `configbox:sampledata:seed` | done, also when nothing had to change | refused (the site is not marked as dev or demo), an unknown layer or section, a section failed, no sample data on this install (a release package) | done, but something was skipped (an account the host does not know) |
| `configbox:company-members:link` | done, or nothing to do (without `--apply`: every member listed can be tied) | members are left that cannot be tied (each is listed with the reason), or a mistyped option | — |
| `configbox:search-index` | the search texts are written | they could not be written (the message says why), or a mistyped option | — |
| `configbox:strings:purge` | done, also when there was nothing to remove and with `--status` (which only reports) | only a wrong command line | — |
| `configbox:sysvar:get` | the value is printed | there is no such system variable | — |
| `configbox:sysvar:list` | the list is printed | only a wrong command line | — |
| `configbox:sysvar:set` | the value is stored | it could not be stored | — |
| `cbx:key:list` | the list is printed, also when there is no key | the keys could not be read | — |
| `cbx:key:create` | made; the key is the last line of the output | an unknown permission, preset, account or customer, a date that cannot be read | the add-on is not in the licence (`addon_required`) |
| `cbx:key:revoke` | the key has ended | there is no key with that number, or it is the server key | — |
| `cbx:key:server` | the server key works, or a new one was made | it does not work, or the file could not be written | — |
| `cbx:signin:reset` | the sign-in was reset | no such account, a colleague can reset it, the reason or the address of the website is missing, or the key is not the server key | — |
| `cbx:key:permissions` | printed | only a wrong command line | — |
| `configbox:uploads:sweep` | removed, nothing to remove, or a `--dry-run` | `--min-age` is not a number of hours, some files could not be deleted (check the folder permissions) | — |
| `configbox:webhooks:deliver` | the pass ran - failed deliveries are retried on their schedule; with `--test` the receiver took it | with `--test` the receiver refused or did not answer, an unknown webhook, `--test` or `--limit` is not a number | — |

---

## 5. The other hosts

The commands, their options, output and exit codes are the component's, so they are the same everywhere. What differs
is how a console is called:

| | Joomla | Magento | WordPress |
|---|---|---|---|
| Called | `php cli/joomla.php configbox:cache:clear` | `php bin/magento configbox:cache:clear` | `wp configbox cache-clear` |
| Keys | `cbx:key:create` | `cbx:key:create` | `wp cbx key create` |
| Repeatable option | `-p a -p b` | `-p a -p b` | `--permission=a,b` (WP-CLI hands over only the last of a repeated option) |
| Shortcuts (`-u`, `-l`) | yes | yes | no, WP-CLI has none |
| Option `--user` | `--user` | `--user` | `--cb-user` (`--user` is WP-CLI's own) |
| `--json` of a command | `--json` | `--json` | `--json`, which WP-CLI reads as `--format=json` |
| A table read by a program (`\| cut -f2`) | the same table as on the screen; use `--format` | the same as Joomla | one row per line, tabs between, nothing cut, headings like `id` and `setting` |
| Answer the question | `-n` takes the default | `-n` takes the default | `--yes` says yes; every command takes it |
| Where a failure is in the code | `-v` | `-v` | `--debug` |
| The store's own commands | `configbox:custom`, `configbox:custom:<name>` | the same | `wp configbox custom status` (list), `wp configbox custom <name>` |
| The website's address | `--live-site` (§3.1) | the base URL of the store | the address of the site |

A command that belongs to one host stays with that host: `configbox:search-index` (WordPress, Magento), `configbox:company-members:link` (Magento).

> **Platform note (Laravel):** every command is a command of artisan under its Joomla name and with the same
> options: `php artisan configbox:cache:clear`, `php artisan cbx:key:create`. The website's address comes from
> the application's settings; `--live-site` names another one. More in the
> [Laravel platform guide](../platform/laravel/com_configbox_laravel_platform_guide.md#9-console).

> **Platform note (Symfony):** every command is a command of `bin/console` under its Joomla name and with the
> same options: `bin/console configbox:cache:clear`, `bin/console cbx:key:create`. The website's address comes
> from `DEFAULT_URI`; `--live-site` names another one. More in the
> [Symfony platform guide](../platform/symfony/com_configbox_symfony_platform_guide.md#9-the-console-and-scheduled-work);
> the commands of a deployment are in
> [Deployment on Symfony](../platform/symfony/com_configbox_symfony_deployment.md).

### 5.1 What a host with a Symfony console does

This is all of it. Magento and the editions on Laravel and Symfony need nothing more:

```php
require_once $componentDir . '/src/autoload.php';

$commands = new SymfonyCommands(
    $customizationDir,                       // need not exist
    static fn () => Cbx::boot(new MyHost()), // starts CBX; called when a command runs
    new CommandLine('php bin/magento', [PHP_BINARY, BP . '/bin/magento'], BP)
);

$console->addCommands($commands->getAllFor($_SERVER['argv']));
```

- `CommandLine`: what a person types, the same as a list for a process of its own (`configbox:mcp` runs every tool
  call in one), and the folder that process runs in.
- `getAllFor($argv)` starts nothing, except for a call that can be about the store's `cli/commands.php`: the console
  without a command, `list`, `configbox:custom:…`. Then it starts CBX, without the updates of the database, because
  that file has always been read with CBX running. `getAll()` never starts it and leaves the store's file out.
- A console with a command class of its own takes `getEntriesFor($argv)` and `getConsole()` and wraps the entries
  itself, as Joomla's plugin does.
- `Application::add()` became `addCommand()` in Symfony 8, so adding them is the host's. `addCommands()` is in all.
- **Versions.** The adapter uses only what symfony/console 5.4, 6.4, 7.4 and 8 have in common: no `$defaultName`, no
  attributes, the return types all of them take. `php tests/php/tools/symfony-versions.php <vendor folder>…` makes and
  runs the commands with the symfony/console of other projects. Checked that way: 5.4.28, 6.4.25, 6.4.36, 7.4.27,
  8.1.2, 8.2.1, 8.2.2. Version 8.0 itself was not at hand.

**A host's own version of a command** is a class that extends the component's, bound in `Host::getServices()`:

```php
SampleDataSeedCommand::class => QuietSampleDataSeedCommand::class,
```

Its description stays the component's.

### 5.2 Magento — what the module has to do

1. In the class that stands for `CommandListInterface` (the `preference` in `etc/di.xml`; a plugin is never called
   there): require `src/autoload.php`, build `SymfonyCommands` as above, and add `getAllFor($_SERVER['argv'])` to
   Magento's own list. Put it in a `try` that writes to standard error: `bin/magento` has to stay usable.
2. The closure that starts CBX sets the area `frontend` when none is set (`State::getAreaCode()` throws until then) and
   the server name from the store's base URL, then starts the host. It must not count on anything else: `setup:upgrade`
   runs before `di:compile`.
3. Do not start CBX while the list is made, as the module does today. That start also kept the updates from every
   command; from now on each command says for itself whether it applies them.
4. Bind the class around `sampledata:seed` that keeps Magento from sending welcome mails (`Host::getServices()`).
5. Keep `configbox:search-index`. Delete the other classes of `Console/` and their items in `etc/di.xml`; then
   `bin/magento cache:clean config` once.

### 5.3 WordPress — what the plugin has to do

WP-CLI wants the commands when the plugin is loaded, before `init` and so before CBX starts:

```php
if (defined('WP_CLI') && WP_CLI) {
    require_once $componentDir . '/src/autoload.php';

    $commands = new WpCliCommands(
        WP_PLUGIN_DIR . '/configbox-customization',
        static fn () => configbox_init_kenedo(),                       // does nothing when init has done it
        new WpCliCommandLine('wp', [/* php, the wp file */, '--path=' . ABSPATH], ABSPATH)
    );
    $commands->holdUpdatesBack(WP_CLI::get_runner()->arguments, $_SERVER['argv']);
    $commands->register();
}
```

1. `holdUpdatesBack()` replaces the list of commands that run without updates. It has to be called when the plugin is
   loaded: `init` starts CBX before the command runs.
2. The list in `WpCliCommandLine` starts another process for `wp configbox mcp`. Give it the PHP and the `wp` file of
   the running process, and the path of the site.
3. The store's `cli/commands.php` is read once, by the adapter. Take out the plugin's own reading of it.
4. Keep `wp configbox search-index` and the hook on `after_invoke:cache flush`. Delete the other methods of `cli.php`
   and their registration.
5. Do not mark the commands `@when before_wp_load`: CBX needs WordPress.

`wp` runs with the PHP of the shell. If that is older than the site needs, call it with the right one
(`/path/to/php wp configbox …`) or set `WP_CLI_PHP`.

### 5.4 Is this website system complete? `configbox:platform:check`

```bash
php cli/joomla.php configbox:platform:check            # what is wrong; the rest is counted
php cli/joomla.php configbox:platform:check --all      # every single check
php cli/joomla.php configbox:platform:check --without-database
```

Asks everything CBX needs from its host (addresses, folders, accounts, the page, mail, the clock …) in the real
installation and says what does not answer as it has to. It writes nothing that stays. Exit 0: nothing is wrong; what
a host does not have is counted as "not checked". Exit 1: at least one answer is wrong. For whoever builds or changes
a host, and after an update of the website system. The checks are `ContractChecks::run()`
([platform interfaces](../customization/com_configbox_platform_interfaces.md)).

---

## 6. A store's commands

Two ways, on all hosts. The guide is
[Custom CLI commands](../customization/com_configbox_custom_cli_commands.md).

**`cli/commands.php`** in the customization folder returns an array of names and callbacks. They appear as
`configbox:custom:<name>`, and `configbox:custom <name>` runs them too. This file has not changed.
`Framework\Console\CustomCommands` reads and checks it, `CustomCommandRunner` runs one.

- A mistake in the file, a parse error included, costs the store these commands and nothing else.
  `configbox:custom` (WordPress: `wp configbox custom status`) names the file and the mistake.
- It is read only when the call can be about it (§5.1); WP-CLI needs all names on every `wp` call and reads it then.
- The commands take every option. `--` ends the options.
- The exit code of the callback is the exit code of the command.

**Classes** in `<customization>/src/`: one in `src/Commands/` adds a command with its own name, options and help; one at
the path of a component's command replaces it. They are `Command` classes as in §2.

---

## 7. See also

- `helpers/cli.php` — `ConfigboxCliHelper`, the work behind the older commands.
- [Custom CLI commands](../customization/com_configbox_custom_cli_commands.md) — a store's own.
- [Platform interfaces](../customization/com_configbox_platform_interfaces.md) — what a host is.
- `com_configbox_migrations.md` — the migration system the `migrate` command drives.
- The `/cbx-api/` endpoint (`src/Host/Routes/EndpointRoutes.php` of the Joomla host + the kernel)
  — the HTTP path `run-task` mirrors.
