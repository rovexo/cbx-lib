# CBX CLI command suite

> **Maintenance contract:** this document is the reference for the CLI suite and must change in the same
> commit as the commands. If you add, remove or change a command, an option, an argument, a default, an
> exit code, or a `ConfigboxCliHelper` method: update §1 (the command's section), §4 (the reference
> table), §2 (if the core/wrapper split changed), and the command's own `setHelp()` text - then run
> `configbox:docs:reference` and commit the regenerated reference pages with it (its `--check` fails otherwise). A repo hook
> reminds about this when files under `src/Console/` or `helpers/cli.php` are edited — do not dismiss it.

> **Scope:** the `configbox:*` console commands — every command in detail, the shared
> core, and the WordPress and Magento wrappers · **Last reviewed:** 2026-12-13

CBX ships a set of command-line commands, built the modern Joomla 4/5 way (the Symfony-Console
based `joomla` binary — **not** the deprecated Joomla 3 `JApplicationCli` scripts). They are exposed
through a small `console`-group plugin and run on the same `joomla` console every other Joomla 5 command
uses.

The bulk of each command's logic lives in a **platform-agnostic core** so the same behaviour can be
re-exposed on other hosts with only thin per-platform wrappers. **WordPress (WP-CLI) is already
implemented** (`wp configbox …`, in the `cbx-wordpress` repo), and so is **Magento
(`bin/magento configbox:…`, in the `rovexo/cbx-magento` module repo)** — see
[§5 Reuse on WordPress & Magento](#5-reuse-on-wordpress--magento).

> This document describes the Joomla suite in detail (§1–§4). The commands, arguments and behaviour are
> identical on WordPress and Magento — the **full suite, including `configbox:migrate --status` and
> `configbox:migrate:unblock`, exists on all three hosts**; only the invocation binary and a couple of
> host quirks differ (§5).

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
| `configbox:configurationlinks:prune` | Empty the short links to a configuration whose time is up (their selections go, their files are left to the upload sweep) and remove the ones expired more than a year ago. No options. The maintenance cleanup does the same. Cron-able - §1.21. |
| `configbox:agentlog:prune` | Remove the agent activity entries that are past their retention (Settings); `--dry-run` only counts, `--days=<n>` and `--detail-days=<n>` use other figures for this run (0 = keep). The maintenance cleanup does the same - §1.19c. |
| `configbox:agentlog:link` | Link earlier agent activity to the quotes and orders it led to (the 3.8.96 update did it once; new ones are linked as they are made). Idempotent - §1.19d. |
| `configbox:secrets:rotate` | — | `--dry-run` (old secret from `CBX_OLD_SITE_SECRET` or standard input) | `ConfigboxSecretRotation::rotate()` |
| `configbox:sampledata:seed` | Fill a dev or demo store with the sample data every platform shares: `--layer=demo\|suite\|all`, `--section=<a,b>`, `--dry-run`, `--reset`, `--report`; refuses a store not marked as dev/demo without `--force` (§1.19d). |
| `configbox:search-index` | Magento only: write every ConfigBox product's search text (title, SKU, descriptions, product lists, questions and answers, a store's own fields) into the Magento products that sell it, per store view (attribute `cbx_search_text`), for Magento's Catalog Search. Changes in the catalog update it by themselves; run it after installing or after raw SQL. |
| `configbox:engine:status` | Which engine this install runs: vocabulary set, pinned sources version, served directory or encoded bundle, what the bundles were encoded from, and whether that matches (exit 1 when it does not). |
| `configbox:migrate` | Apply outstanding CBX migration (update) scripts (`--status` to only report). |
| `configbox:migrate:unblock` | Lift the freeze a failed migration puts on the update system — explained, confirmed, logged. |
| `configbox:charset` | Convert CBX tables to the recommended character set / collation (`utf8mb4_unicode_ci`); `--status` to only report. |
| `configbox:run-task` | Run a CBX controller task from the CLI, exactly as the `/cbx-api/` endpoint runs it over HTTP. |
| `configbox:mcp` | Run an MCP (Model Context Protocol) server on stdio so an AI assistant can work with the catalog and the store through typed tools. `--scope` (`<area>:<level>`, e.g. `catalog:write`) and `--preset` narrow what it may do. The same tools are served over HTTP at `POST /cbx-api/mcp`, where a bearer token's scopes decide instead. Documented separately in `com_configbox_mcp_server.md`. |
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
| `configbox:token:mint` | Issue an API key (a bearer token) for the REST API at `/cbx-api/v1/` and MCP over HTTP. Shown once. |
| `configbox:token:list` | List the API keys with scopes, state, expiry and last use. No secrets. |
| `configbox:token:revoke` | Turn one API key off for good. |
| `configbox:client:create` | Set up a machine client that buys for one customer (OAuth `client_credentials`). `--revoke` turns one off. |
| `configbox:punchout:account` | Set up, list or turn off the PunchOut accounts (OCI / cXML) purchasing systems sign in with. |
| `configbox:token:scopes` | Print the scope vocabulary an API key can hold — areas, scopes, presets, rules — from the code that enforces it. `--json` for scripts. |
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
| `token:mint` / `token:list` / `token:revoke` | management | API keys: *New* (with *Acts as a customer* and its order limit), the list, *Revoke* | `cbx_create_api_key` (never wider than the caller), `cbx_list_api_keys`, `cbx_revoke_api_key` |
| `token:scopes` | reference | API keys: the scope grid with its presets | the tool descriptions |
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
| `configurationlinks:prune` | job | Runs with every maintenance clean-up | - |
| `webhooks:deliver` | job | Webhook deliveries: *Send this delivery again*; a webhook's *Send the test event* | - |
| `recommendations:remind` | job | - (the job's state is on the dashboard) | - |
| `agentpay:refund` | management | - not yet: refunds of agent payments are CLI-only (open point) | - |
| `charset` | operations | the character set fixer (linked from the dashboard) | `cbx_convert_charset` |
| `migrate` / `migrate:unblock` | operations | the dashboard warns of a failed update | `cbx_apply_migrations`, `cbx_unblock_migrations` |
| `strings:purge` | operations | - | `cbx_purge_orphaned_strings` |
| `strings:check` | operations | - | - |
| `agentlog:prune` / `agentlog:link` | operations | the retention is a setting; the maintenance cleanup prunes | - |
| `uploads:sweep` | operations | - (the maintenance cleanup sweeps) | - |
| `groups:backfill` | operations | the setup assistant lists the accounts it could not place | - |
| `secrets:rotate`, `sysvar:*`, `engine:status` | operations | - | `cbx_set_system_var`; `cbx_describe_install` |
| `cache:clear` | operations | - | `cbx_clear_cache` |
| `generate-types`, `docs:reference`, `api:export`, `custom`, `run-task`, `mcp`, `sampledata:seed`, `licence:dev-install` | development | - | - |

"Job" means a scheduled job (§1.21): its work runs by itself; the back office offers the run-now where
staff would want it.

Run `php cli/joomla.php list configbox` to see them, or `php cli/joomla.php help <command>` for full built-in help —
every command's help ends with its **exit codes** (all of them in one table: [§4.1](#41-exit-codes)).

> **Settings vs system-vars.** The `config:*` commands manage **admin settings** — the same values the
> CBX Settings screen edits (`ConfigboxModelConfig`), with the model's validation. The
> `sysvar:*` commands manage the **low-level internal bookkeeping** store
> (`#__configbox_system_vars`: update version, the failed-update flag, last cleanup time). Use `config:*`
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
**customization** track — and records the installed version in `#__configbox_system_vars`. Safe to run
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

**Why `--status` exists:** CBX tracks its schema version in `#__configbox_system_vars`, **not** in
the host's extension registry — so Joomla's extension version (and Magento's `setup:db:status`) report
"up to date" while CBX migrations are outstanding, and the only symptom is a 500 on a product page.
`--status` makes that state visible and scriptable:

```bash
php cli/joomla.php configbox:migrate            # deploy step: apply
php cli/joomla.php configbox:migrate --status   # deploy gate: fails the deploy if anything is still pending
```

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

> **Asset URLs under CLI.** The Joomla console has no real request host, so absolute URLs in rendered
> output default to a placeholder (`https://joomla.invalid/set/by/console/application/...`). If a task's
> output must contain correct URLs, pass the console's global `--live-site` option (or set a real
> `live_site` in `configuration.php`):
> ```
> php cli/joomla.php configbox:run-task <controller> <task> --live-site=https://www.example.com
> ```

**Admin controllers work from the CLI — shell access is the credential.** Decided 2026-07-31, with
the same reasoning the surfaces doc gives for MCP carrying no gate at all: whoever can run
`cli/joomla.php` can already edit the database directly, so the admin gate
(`KenedoController::isAuthorized()`) passes for CLI processes instead of asking the host for a
logged-in admin no CLI process can have. Before this, every `admin*` controller was refused from
`run-task` however `--user` was set — an accident of the host check, not a decision — while MCP
wrote freely on the same trust boundary. `--user` is unrelated: it names the acting *customer*
(whose cart, whose orders), never an admin identity.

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
parameters it was given and only the user it was given; before this, "omit `--user` to run as a guest"
quietly meant "keep whichever user the previous call impersonated". The snapshot helpers are inert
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
translatable — stored per language in `#__configbox_strings`. Use `-l, --language <tag>` (e.g. `en-GB`,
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
`validateData()` + `store()` (the property system persists translatables to `#__configbox_strings`
itself), then clears the cache so reads see the change.

### 1.7 `configbox:sysvar:*` — internal bookkeeping store

Low-level access to `#__configbox_system_vars`, a plain key/value string store CBX uses for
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
`ConfigboxSystemVars::getVar()` / `setVar()`.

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

Removes `#__configbox_strings` rows whose owning record no longer exists.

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
the three hosts. Why it matters and the ranges taken: `property-types/translatable.md`.

### 1.10 `configbox:token:*` — API keys (bearer tokens)

Issues, lists and revokes the **API keys** — what the admin and the help texts call them; on the wire
each is a bearer token — for the REST API at `/cbx-api/v1/` (see
`com_configbox_entity_api.md`) **and for MCP over HTTP** at `/cbx-api/mcp` (see
`com_configbox_mcp_server.md`) — one credential, one scope vocabulary, both surfaces. The **API Keys** admin screen (since 2026-08) manages the same
rows through the same helper; these commands remain the login-free route for scripts and
provisioning. Four commands — and the vocabulary they share is documented once, in
`com_configbox_api_tokens_and_scopes.md`:

```
php cli/joomla.php configbox:token:scopes                    # the areas, the scopes, the presets, the rules
php cli/joomla.php configbox:token:mint "catalog assistant" --preset=author
php cli/joomla.php configbox:token:mint "fulfilment bot" --scope=orders:write --scope=customers:read
php cli/joomla.php configbox:token:mint "reporting" -s catalog:read --expires="+90 days"
php cli/joomla.php configbox:token:mint "pricing dev" --preset=author --scope=code:write
php cli/joomla.php configbox:token:list
php cli/joomla.php configbox:token:revoke 7
```

**Minting is a CLI command and not an admin screen, deliberately.** Running it already requires shell
access to the site, which is a strictly higher bar than a backend login, and it keeps the secret out
of a browser's history and out of any proxy or access log that records URLs.

**The token is printed once and cannot be retrieved afterwards.** Only its SHA-256 is stored, so there
is no command, screen or query that can show it again — which is exactly the property that makes a
leaked database useless. Lost one? Revoke it and mint another; it costs one command.

`mint` writes the token to stdout on its own final line, unstyled, so `… | tail -1` captures exactly
the token and nothing else.

**A scope is `<area>:<level>`.** Twelve areas — `catalog`, `store`, `customers`, `orders`, `conversations`, `code`, `system`, `access` and `materials` for the back office, `storefront`, `account` and `partner` for a customer's own agent (`configbox:token:scopes` prints them) — each `read` or `write` (`storefront` also `order`). Within an area `write` implies `read`;
across areas nothing implies anything; every token reads `store` (minus its secret fields) whether or
not it is granted, because that is the vocabulary every other area is expressed in. `code:write` is
permission to run PHP on the server and is never bundled by a preset — spell it out explicitly, on top
of `catalog:write`, when a token genuinely needs to author code calculations. An unknown scope is
refused rather than dropped — silently dropping it would mint a token that looks like it grants
something and does not, and the mistake would surface later as a confusing `403` far from the typo
that caused it.

**`--preset` expands a named bundle at mint time and is then forgotten** — the token row stores only
the resulting scopes, so renaming or retiring a preset later never touches an already-minted token.
Five exist: `author` (`catalog:write`), `fulfilment` (`orders:write` + `customers:read`), `insights`
(`catalog:read` + `conversations:read`), `operator` (`store:write` + `system:write`), `everything`
(every area but `code`, at write). `--preset` combines with `--scope` — the last example above adds
`code:write` on top of `author`. No preset includes `code:write`.

**The old `read` / `write` / `admin` names still work, for one release.** `mint` expands them and
prints a deprecation notice naming what each became: `read` → every read scope, `write` →
`catalog:write` **and** `code:write` (the old `write` could already author code calculations, so
narrowing it is left to the admin, not folded silently into the migration), `admin` → the four
store-running writes (`store`, `customers`, `orders`, `system`, all `:write`). Migration **3.8.17**
rewrote every already-stored token's scopes through the same expansion (and widened the `scopes`
column to `VARCHAR(512)` — a token holding all twelve scopes is longer than the old vocabulary ever
produced) — nothing narrowed automatically, so an existing token kept everything it had. Use the new
names directly; the old ones stop working in a later release.

**`--for-customer` and `--order-limit` are for storefront tokens.** `--for-customer=<id>` binds the
token to a ConfigBox customer, so it shops as them. `--order-limit=<amount>` (only meaningful with
`storefront:order`) is what the token may order by itself, net per order, in the base currency: a
larger order is not refused but parked as a quote awaiting the customer's approval. Left out, the
token has no ceiling of its own (the customer's company limits still apply). See
`com_configbox_storefront_mcp.md` §9a.

`--expires` accepts anything `strtotime()` reads, including relative forms (`"+90 days"`). Stored and
compared in **UTC**. Prefer setting one: a token with no expiry is one still being trusted in three
years, long after everyone has forgotten which machine holds it.

`list` shows no secret and no hash, so its output is safe to paste into a ticket. Its `State` column
is the **effective** verdict rather than the stored flag — a token past its expiry reads `expired`
even though nothing in the database changed, because that is what the API will do with it.

`revoke` flags the row rather than deleting it, so "which token was that, and when did we turn it
off" survives — the question asked after an incident. There is no un-revoke.

Exit codes: `0` on success; non-zero for an unknown scope, an unknown `--preset`, an unreadable
`--expires`, or a `revoke` of an id that does not exist.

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
It carries no data, only shapes. Mint a token for whoever
receives it with `configbox:token:mint`, and give them the narrowest scope that works.

**A scope is `<area>:<level>`, and areas are independent** — `catalog:write` neither implies nor is
implied by `store:write`, `orders:write` or any other area (write does imply read *within* an area).
`catalog` is authoring the catalog; `store`, `customers`, `orders` and `system` are running the store
(shipping and tax, customer and order records, migrations). A catalog importer wants `catalog:write`
and must not be given `store:write`; an operations assistant wants `store:write` + `system:write` and
must not be given `catalog:write`. §1.10 above has the full vocabulary, and `--preset` (e.g.
`--preset=author`, `--preset=operator`) covers both of these directly.

**The base URL comes from `--live-site`** (or a real `live_site` in `configuration.php`) — under CLI
there is no request to read it from. Without either, every URL in the export carries Joomla's
`joomla.invalid` placeholder host; the command warns and still writes the files, since the fix is a
re-run away and the rest of the export is unaffected.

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
writes its start and its outcome to `#__configbox_system_vars`, as JSON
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

The same sweep over MCP is `cbx_analyze_conversations` (`conversations:write`, with the same `source`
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

Every attempt is recorded per recommendation in `#__configbox_chat_recommendation_relays`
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

The same sweep over MCP is `cbx_poll_payments` (`orders:write`) — the same function, so an assistant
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

### 1.19a `configbox:client:create` — machine clients

A customer's own assistant registers itself and is approved by the customer on the OAuth consent
screen. A purchasing system or an unattended agent has nobody to click *Allow*, so the store sets it
up here, bound to the customer it buys for; the machine then fetches one-hour access tokens itself
with its id and secret (OAuth `client_credentials`, no refresh token - it simply asks again).

```
php cli/joomla.php configbox:client:create "ACME purchasing" --for-customer=42 --scope=storefront:order --order-limit=5000
php cli/joomla.php configbox:client:create --revoke=cbxm_…
```

| Argument / option | Meaning |
|---|---|
| `name` | What the client is. Shown to the customer on their account page. |
| `--for-customer=<id>` | The ConfigBox customer it buys for. Required. |
| `-s`, `--scope` | A storefront scope, repeatable. Default `storefront:write` (carts and quotes); `storefront:order` allows binding purchases. Back-office scopes are refused. |
| `--order-limit=<amount>` | What it may order alone, net per order. Above it the order is parked for a person. Default: no limit of its own. |
| `--revoke=<client id>` | Turn a client off instead of creating one; its access tokens stop working too. |

The **secret is printed once**, on the last line (the client id is the line before it), and only its
hash is stored. Exit codes: `0` on success; non-zero for an unknown customer, a non-storefront scope,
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

Removes the entries of the agent activity log (`#__configbox_agent_log`) that are older than the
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
(`#__configbox_agent_log_link`): the start of the configurations that ended up in the quoted or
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
(`ConfigboxCliHelper::COMMAND_ADDONS`): `materials:sync`, `materials:verify` need `bom`; `mcp`,
`token:mint`, `api:export`, `generate-types`, `agentlog:link`, `chatadvisor:relay`,
`punchout:account`, `client:create`, `recommendations:remind` need `ai`. Without it they print one line on stderr,
`addon_required: <id> — <name> is not part of this CBX licence. …`, and exit **2**. Joomla checks this
in `AbstractConfigboxCommand::bootKenedo()`; a host's wrapper asks
`ConfigboxCliHelper::getAddonRefusal($command)`.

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
| `configuration_links_prune` | `configbox:configurationlinks:prune` | hourly | 24 h | the table of short links holds a row (a working link, or an expired one kept for a year) | the maintenance clean-up does the same on its interval; until then an expired link keeps its selections and files |
| `recommendation_reminders` | `configbox:recommendations:remind` | hourly (sends once a day) | 48 h | an active recommendation (open, in progress, in review) - with or without the AI assistant | only the end of a `chat_analysis` run sends them, so a store without the assistant sends none |

**`configbox:recommendations:remind`** (no options; exit 0 also when nothing was due, 1 when the run
failed) calls `ConfigboxScheduledJobsHelper::runRecommendationReminders()`:
`ConfigboxRecommendationWorkflow::markVendorReviewDue()` and `sendReminders()`, recorded as the job's
run with the counts `assignees`, `supervisor`, `digest`. Idempotent per day: `last_reminded_at` per
item, the sysvar `recommendation_digest_last` for the list. `analyzeIdleConversations()` still calls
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

The suite is deliberately split into a **reusable core** and **thin per-platform wrappers**:

```
docroot/components/com_configbox/helpers/cli.php   (shared submodule → same file on every platform)
    ConfigboxCliHelper                     ← REUSABLE CORE (pure Kenedo, no Joomla/WP/Magento)
        ::clearCache()
        ::applyMigrations($clearFailedFlag)          ← reports WHICH scripts it applied (before/after diff)
        ::getMigrationStatus()                       ← read-only pending/frozen/lock report (--status)
        ::unblockMigrations($clear, $setVersion, $track)
        ::getMigrationFailureDiagnostics($e)         ← exception chain + failed script + log tail
        ::getUpgradeLogTail($maxLines) / getUpgradeLogPath()
        ::runTask($controller, $task, $params, $cbUserId, $outputMode)
        ::resolveUserId($selector)
        ::getSystemVar() / setSystemVar() / listSystemVars()
        ::generateTypes($mode) / checkTypes($mode)   ← delegate to ConfigboxTypeGenerator
        ::reportTypeSchemaDrift()                    ← definitions vs. live columns (diagnostic)
        ::getConfig() / setConfig() / listConfig()   (validation via ConfigboxModelConfig)
        ::seedSampleData($options) / sampleDataExitCode($report)   ← delegate to ConfigboxSampleDataHelper::seed()
        ::describeSampleDataResult($report) / describeSampleDataInventory($inventory)   ← console-agnostic message glue
        ::parseKeyValueParams($pairs)                            ← console-agnostic input glue
        ::describeCacheResult($r) / describeMigrationResult($r)  ← console-agnostic message glue
        ::describeMigrationStatus($s)                            ← ditto, for --status output
        ::getCustomCliCommandsPath()                             ← custom commands (§6): the one contract file
        ::loadCustomCliCommands()                                ← load + validate the definitions (lazy!)
        ::executeCustomCliCommand($def, $args, $options)         ← run one, normalize the exit code

docroot/components/com_configbox/helpers/update.php   (shared submodule)
    ConfigboxUpdateHelper                  ← the migration engine the migrate commands drive
        ::getPendingUpdates()              ← read-only; also reports failed_update_script/_error + lock
        ::unblockUpdates()                 ← clear freeze / move version pointer (audited to the log)
        ::isUpdateLockHeld()               ← IS_USED_LOCK probe
        ::getScriptInProgress()            ← version of the script in flight (set before each run)

docroot/administrator/components/com_configbox/src/Console/   ← Joomla wrappers (thin)
    AbstractConfigboxCommand.php           ← bootKenedo($applyUpdates = true) shared bootstrap + renderLines()
    ClearCacheCommand.php                  → configbox:cache:clear
    MigrateCommand.php                     → configbox:migrate
    MigrateUnblockCommand.php              → configbox:migrate:unblock
    RunTaskCommand.php                     → configbox:run-task
    ConfigGetCommand / ConfigSetCommand / ConfigListCommand    → configbox:config:*
    SysvarGetCommand / SysvarSetCommand / SysvarListCommand    → configbox:sysvar:*
    SampleDataSeedCommand.php              → configbox:sampledata:seed

docroot/plugins/console/configbox/         ← the registration mechanism (a console-group plugin)
    configbox.xml
    services/provider.php
    src/Extension/Configbox.php            ← subscribes to ApplicationEvents::BEFORE_EXECUTE, addCommand()
```

> The `parseKeyValueParams` / `describe*Result` helpers are **console-framework-agnostic** glue (pure
> PHP, no Symfony/WP-CLI references) added so the WordPress and Magento wrappers don't re-implement the
> run-task param parsing and the cache/migrate result formatting the Joomla wrapper open-codes. They live
> in the shared core alongside the real work; the Joomla commands still open-code their equivalents but
> can adopt these too.

`ConfigboxCliHelper` contains **only Kenedo/CBX calls** that behave identically on every platform
CBX targets. Each host platform ships a thin CLI wrapper that (1) bootstraps its host far enough for
Kenedo to initialise, then (2) calls one `ConfigboxCliHelper` method. All the real work lives in the core.

The Joomla command classes are thin: they parse Symfony console input, call `bootKenedo()` (which sets a
`SiteApplication` as the current app and runs `initKenedo('com_configbox')`), call one core method, and
print the result with `SymfonyStyle`.

> **`bootKenedo(false)` — the migration commands' special boot.** CBX normally applies outstanding
> migrations as a side effect of booting (`observers/System.php`). The two `migrate*` commands pass
> `false`, which defines `CB_SUPPRESS_AUTO_UPDATES` before boot so the observer skips that — they drive
> `applyUpdates()` explicitly instead. Without this, `--status` would apply the migrations it was asked
> to report on, and a failing script would surface as a raw bootstrap stack trace instead of the
> command's diagnostics. It is a constant (not a helper flag) because `ConfigboxUpdateHelper` does not
> exist until the boot registers its autoload entry. Every other command keeps the default (`true`).

---

## 3. How the commands are registered (Joomla 5)

Joomla 5 has **no** container tag or MVCFactory auto-discovery for component console commands. The
supported way for an extension to add commands is a plugin in the **`console`** group that subscribes to
the console application's `ApplicationEvents::BEFORE_EXECUTE` event and calls `$application->addCommand()`.

That is exactly what `plugins/console/configbox` does. The command classes themselves live with the
component (namespace `Joomla\Component\Configbox\Administrator\Console\*`, autoloaded via Joomla's generated
`administrator/cache/autoload_psr4.php`); the plugin just wires them into the console app at run time.

**The plugin must be installed and enabled** for the commands to appear:

```bash
# Discover + install the plugin (it ships inside the CBX package)
php cli/joomla.php extension:discover
php cli/joomla.php extension:discover:install --eid=<discovered id>
# then enable "CBX - Console commands" (group: console) in Extensions → Plugins
```

Once enabled, `php cli/joomla.php list` shows the `configbox` command namespace.

---

## 4. Command reference summary

| Command | Arguments | Options | Core method |
|---|---|---|---|
| `configbox:cache:clear` | — | — | `ConfigboxCliHelper::clearCache()` |
| `configbox:migrate` | — | `--status`, `--clear-failed-flag` | `ConfigboxCliHelper::applyMigrations()` / `getMigrationStatus()` |
| `configbox:migrate:unblock` | — | `--dry-run`, `--skip-version=<v>`, `--track=<core\|customization>` | `ConfigboxCliHelper::unblockMigrations()` |
| `configbox:charset` | — | `--status` | `ConfigboxCliHelper::convertCharset()` / `getCharsetStatus()` |
| `configbox:run-task` | `controller`, `[task=display]`, `[param...]` | `-u\|--user`, `--output-mode` | `ConfigboxCliHelper::runTask()` |
| `configbox:mcp` | — | `-s\|--scope` (repeatable, `<area>:<level>`), `-p\|--preset`, `--read-only` (= every read scope), `--in-process`, `--call` (internal) | `ConfigboxMcpHelper::runStdioLoop()` / `executeTool()` / `setGrantedScopes()` |
| `configbox:config:get` | `key` | `-l\|--language` | `ConfigboxCliHelper::getConfig()` |
| `configbox:config:set` | `key`, `value` | `-l\|--language` | `ConfigboxCliHelper::setConfig()` |
| `configbox:config:list` | — | `-l\|--language`, `--editable-only` | `ConfigboxCliHelper::listConfig()` |
| `configbox:sysvar:get` | `key` | — | `ConfigboxCliHelper::getSystemVar()` |
| `configbox:sysvar:set` | `key`, `value` | — | `ConfigboxCliHelper::setSystemVar()` |
| `configbox:sysvar:list` | — | — | `ConfigboxCliHelper::listSystemVars()` |
| `configbox:generate-types` | — | `--check`, `--schema-drift`, `--ignore-customization`, `--output-dir=<dir>` | `ConfigboxCliHelper::generateTypes()` / `checkTypes()` / `reportTypeSchemaDrift()` |
| `configbox:docs:reference` | — | `--check`, `--lint` | `ConfigboxDocsReferenceHelper::write()` / `check()` / `getLint()` |
| `configbox:strings:purge` | — | `--status` | `ConfigboxCliHelper::getOrphanedStringStatus()` / `purgeOrphanedStrings()` |
| `configbox:uploads:sweep` | — | `--dry-run`, `--min-age=<hours>` | `ConfigboxCliHelper::sweepOrphanedUploads()` → `ConfigboxQuestionUpload::sweepOrphanedFiles()` |
| `configbox:materials:verify` | — | `--product=<id>`, `--stale-fails` | `ConfigboxCliHelper::verifyMaterials()` → `ConfigboxBomHelper::runReferencesOfProduct()` |
| `configbox:materials:sync` | — | `--source=<id>`, `--mode=full\|incremental` | `ConfigboxCliHelper::syncPartSources()` → `ConfigboxPartSyncHelper::run()` / `runScheduled()` |
| `configbox:webhooks:deliver` | — | `--now`, `--limit=<n>`, `--test=<id>` | `ConfigboxWebhookHelper::deliverDue()` / `sendTest()` |
| `configbox:agentlog:prune` | — | `--dry-run`, `--days=<n>`, `--detail-days=<n>` | `ConfigboxCliHelper::pruneAgentLog()` → `ConfigboxAgentLogHelper::prune()` |
| `configbox:agentlog:link` | — | — | `ConfigboxCliHelper::linkAgentLog()` → `ConfigboxAgentLogHelper::linkAllLeadUps()` |
| `configbox:groups:backfill` | — | `--dry-run` | `ConfigboxGroupBackfill::run()` |
| `configbox:locator:geocode` | — | `--force` | `ConfigboxPartnerLocator::refreshAllCoordinates()` |
| `configbox:sampledata:seed` | — | `--layer=<demo\|suite\|all>`, `--section=<a,b>`, `--dry-run`, `--reset`, `--report`, `--force` | `ConfigboxCliHelper::seedSampleData()` → `ConfigboxSampleDataHelper::seed()` |
| `configbox:token:mint` | `name` | `-s\|--scope` (repeatable, `<area>:<level>`), `-p\|--preset`, `--expires`, `--for-customer=<id>`, `--order-limit=<amount>` | `ConfigboxApiTokenHelper::mint()` |
| `configbox:client:create` | `name` | `--for-customer=<id>`, `-s\|--scope` (repeatable), `--order-limit=<amount>`, `--revoke=<client id>` | `ConfigboxOauthHelper::createMachineClient()` / `revokeMachineClient()` |
| `configbox:punchout:account` | `identity` | `--protocol=oci\|cxml`, `--for-customer=<id>`, `--title`, `--secret`, `--revoke=<id>`, `--new-secret=<id>`, `--overlap=<hours>` | `ConfigboxPunchoutHelper::createAccount()` / `listAccounts()` / `endAccount()` / `renewSecret()` |
| `configbox:token:list` | — | — | `ConfigboxApiTokenHelper::getTokens()` |
| `configbox:token:revoke` | `id` | — | `ConfigboxApiTokenHelper::revokeAsStore()` |
| `configbox:token:scopes` | — | `--json` | `ConfigboxApiTokenHelper::getAreas()` / `getKnownScopes()` / `getPresets()` |
| `configbox:api:export` | — | `-d\|--dir`, `-f\|--format` (repeatable), `--fragment` | `ConfigboxOpenApiHelper::buildDocument()` / `ConfigboxPostmanHelper::buildCollection()` / `ConfigboxApiHtmlHelper::render()` |
| `configbox:chatadvisor:analyze` | — | `--idle-minutes=<n>`, `--max=<n>` | `ConfigboxChatAdvisorHelper::analyzeIdleConversations()` |
| `configbox:chatadvisor:relay` | — | `--dry-run` | `ConfigboxChatVendorRelayHelper::relayPending()` (a real run through `ConfigboxScheduledJobsHelper::runVendorRelay()`) |
| `configbox:payments:poll` | — | `--minutes=<n>`, `--limit=<n>` | `ConfigboxPaymentService::pollPending()` |
| `configbox:vatids:recheck` | — | `--limit=<n>` | `ConfigboxVatIdValidation::recheckPending()` |
| `configbox:tracking:send` | — | `--limit=<n>` | `ConfigboxTracking::sendQueued()` |
| `configbox:configurationlinks:prune` | — | — | `ConfigboxConfigurationLinks::prune()` |
| `configbox:recommendations:remind` | — | — | `ConfigboxScheduledJobsHelper::runRecommendationReminders()` |
| `configbox:agentpay:refund` | `payment_id` | `--cancel` | `Commerce2PaymentService::refundDelegated()` / `cancelDelegated()` |
| `configbox:product:export` | — | `--sku` (repeatable), `--id` (repeatable), `-o\|--out`, `--list` | `ConfigboxProductTransferHelper::exportProducts()` |
| `configbox:product:import` | `package` | `--mode=<new\|exact>`, `--new-ids`, `-f\|--force`, `--dry-run` | `ConfigboxProductTransferValidationHelper::validatePackage()` / `ConfigboxProductTransferImportHelper::importProduct()` |
| `configbox:licence:status` | — | — | `ConfigboxCliHelper::getLicenceStatus()` |
| `configbox:licence:refresh` | — | `--force` | `ConfigboxCliHelper::refreshLicence()` → `ConfigboxLicense::refresh()` / `checkNow()` |
| `configbox:licence:dev-install` | — | `--addons=<a,b>`, `--remove` | `ConfigboxLicense::installDevEntitlement()` / `removeDevEntitlement()` |
| `configbox:custom` *(all three hosts — §6)* | `[command_name]`, `[args...]` | any (passed through) | `ConfigboxCliHelper::loadCustomCliCommands()` / `executeCustomCliCommand()` |

### 4.1 Exit codes

A deploy step or a cron job branches on the exit code and never reads the prose, so every command's
`--help` on Joomla (`php cli/joomla.php`) ends with an **`Exit codes:`** block in one shared format (two spaces, the code, two spaces,
what it means), and this table repeats them. The help of the WP-CLI and `bin/magento` wrappers
does not list them yet. The rules all commands follow:

- **`0`** means the command did what was asked — including "there was nothing to do" and a
  `--dry-run`/`--status` that only reports, except where a report-only mode is a deploy gate
  (`migrate --status`, `charset --status`, `generate-types --check`), which exit `1` when they find work.
- **`1`** means it did not, and the output says why. A **wrong command line** — an unknown option, a
  missing argument — is also `1`: the console refuses it before the command runs.
- **`2`** is used by exactly two stock commands, each for one documented case (`chatadvisor:analyze`: a
  wrong `--source`; `sampledata:seed`: done, but something was skipped).
  And by every **add-on command** whose add-on is not in the licence (`ConfigboxCliHelper::COMMAND_ADDONS`,
  §1.19g): one stderr line `addon_required: <id> — …`, nothing run.
- An error nothing catches (the database is down, say) still ends non-zero, but Joomla's console passes
  that error's own code on (capped at 255) — a script should treat **any non-zero** as failure.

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
| `configbox:payments:poll` | the payments were asked about, also when none was due | the sweep failed | — |
| `configbox:recommendations:remind` | done, also when nothing was due | the run failed | the add-on is not in the licence (`addon_required`) |
| `configbox:agentpay:refund` | refunded / cancelled | the provider refused, the payment is not a delegated one in the right state, or a missing argument | — |
| `configbox:product:export` | the package is written, or the list is printed (`--list`) | no product named, an unknown or ambiguous SKU, an unknown id, or the package could not be written | — |
| `configbox:product:import` | imported, a `--dry-run` without blockers, or you answered no at the prompt | no such file, an unknown `--mode`, a blocker, warnings in a non-interactive run without `--force`, or the import failed | — |
| `configbox:punchout:account` | the account is set up or has a new secret (id and secret printed last), the list is printed, or the account is turned off | there is no such account that is still on, it belongs to a system access, the account could not be set up | the add-on is not in the licence (`addon_required`) |
| `configbox:run-task` | the task ran; its output is printed | a parameter is not key=value, `--user` names nobody, or the task failed (also an unknown controller or task) | — |
| `configbox:sampledata:seed` | done, also when nothing had to change | refused (the site is not marked as dev or demo), an unknown layer or section, a section failed, no sample data on this install (a release package) | done, but something was skipped (an account the host does not know) |
| `configbox:search-index` | the search texts are written | they could not be written (the message says why), or a mistyped option | — |
| `configbox:strings:purge` | done, also when there was nothing to remove and with `--status` (which only reports) | only a wrong command line | — |
| `configbox:sysvar:get` | the value is printed | there is no such system variable | — |
| `configbox:sysvar:list` | the list is printed | only a wrong command line | — |
| `configbox:sysvar:set` | the value is stored | it could not be stored | — |
| `configbox:token:list` | the list is printed, also when there is no API key | the API keys could not be read | — |
| `configbox:token:mint` | issued; the key is the last line of the output | an unknown scope or preset, an expiry that is not a date, a storefront scope without `--for-customer` | the add-on is not in the licence (`addon_required`) |
| `configbox:token:revoke` | the API key is turned off | there is no API key with that number | — |
| `configbox:token:scopes` | printed | only a wrong command line | — |
| `configbox:uploads:sweep` | removed, nothing to remove, or a `--dry-run` | `--min-age` is not a number of hours, some files could not be deleted (check the folder permissions) | — |
| `configbox:webhooks:deliver` | the pass ran - failed deliveries are retried on their schedule; with `--test` the receiver took it | with `--test` the receiver refused or did not answer, an unknown webhook, `--test` or `--limit` is not a number | — |

---

## 5. Reuse on WordPress & Magento

The point of the split is that porting the suite to another platform means writing only the thin wrapper,
not the logic. Because `ConfigboxCliHelper` uses only `KenedoPlatform::p()` / Kenedo abstractions (cache
dir, DB, session, user helper — all platform-abstracted), no logic changes are needed; each platform only
supplies its own console plumbing and its own "bootstrap far enough that Kenedo can init" step.

> **Not ported yet (2026-12-12): `configbox:agentlog:prune`.** WordPress needs `wp configbox
> agentlog-prune [--dry-run] [--days=<n>] [--detail-days=<n>]`, Magento `configbox:agentlog:prune`
> with the same options. Both call `ConfigboxCliHelper::pruneAgentLog($dryRun, $days, $detailDays)`
> (`null` for an option that was not given) and print its report - `days`, `detailDays`, `expired`,
> `expiredDetail`, `removed`, `remaining`. Exit 1 for an option that is not a whole number >= 0.
> Nothing else is platform-specific: the pruning in the maintenance cleanup works everywhere already.
>
> **Not ported yet (2026-12-13): `configbox:agentlog:link`.** WordPress `wp configbox agentlog-link`,
> Magento `configbox:agentlog:link`, no options; both call `ConfigboxCliHelper::linkAgentLog()` and
> print `entries` and `links`. Linking new quotes and orders and the 3.8.96 backfill work everywhere.

### 5.1 WordPress (WP-CLI) — implemented

The WordPress host ships a working WP-CLI wrapper. **These commands live in the WP host repo
(`cbx-wordpress`), not in this Joomla repo** — the shared submodule only carries the core
(`ConfigboxCliHelper`).

```
docroot/wp-content/plugins/configbox/cli.php   ← WordPress wrapper (thin; in the adapter, NOT the submodule)
    ConfigboxCliCommand
        bootKenedo()   → require init.php + initKenedo('com_configbox')
        cache_clear/migrate/run_task/config_*/sysvar_*  → call the matching ConfigboxCliHelper method

docroot/wp-content/plugins/configbox/configbox.php   ← registration
    if (defined('WP_CLI') && WP_CLI) { require cli.php; WP_CLI::add_command('configbox <sub>', [class,method]); }
```

Usage mirrors the Joomla suite one-for-one, under the `wp configbox` namespace with hyphenated
subcommands:

```bash
wp configbox cache-clear
wp configbox charset [--status]
wp configbox migrate [--status] [--clear-failed-flag]
wp configbox migrate-unblock [--dry-run] [--skip-version=<v>] [--track=<core|customization>] [--yes]
wp configbox run-task <controller> [<task>] [<param>...] [--cb-user=<selector>] [--output-mode=<mode>]
wp configbox mcp [--in-process] [--read-only]         # (+ the internal --call worker mode)
wp configbox config-get <key> [--language=<tag>]
wp configbox config-set <key> <value> [--language=<tag>]
wp configbox config-list [--language=<tag>] [--editable-only] [--format=<fmt>]
wp configbox sysvar-get <key>
wp configbox sysvar-set <key> <value>
wp configbox sysvar-list [--format=<fmt>]
wp configbox strings-purge [--status] [--format=<fmt>]
wp configbox generate-types [--check] [--schema-drift]
                                       # --ignore-customization/--output-dir not plumbed yet (core supports both)
wp configbox token-mint <name> [--scope=<catalog:write,orders:read>] [--preset=<name>] [--expires=<when>]
wp configbox token-list [--format=<fmt>]
wp configbox token-revoke <id>
wp configbox api-export [--dir=<dir>] [--format=<openapi,postman,html>] [--fragment]
wp configbox chatadvisor-analyze [--idle-minutes=<n>] [--max=<n>]
wp configbox product-export [--list] [--sku=<a,b>] [--id=<1,2>] [--out=<path>]
wp configbox product-import <package> [--mode=<new|exact>] [--new-ids] [--force] [--dry-run]
wp configbox custom [<command>] [<arg>...] [--<option>...]   # site-specific commands — §6
```

> **The product transfer's decisions live in the core, not in the wrappers.** `listExportableProducts()`,
> `resolveExportTargets()`, `exportProductPackage()`, `checkProductPackage()`, `describePackageCheck()`,
> `mayImportPackage()`, `importProductPackage()` and `describeTransferFailure()` are all
> `ConfigboxCliHelper` methods, so the rule about when an import is allowed - blockers always refuse,
> warnings refuse unless accepted deliberately, notices are printed - is decided and WORDED in one place.
> Three hosts and an MCP surface enforce it, and three of them disagreeing would be worse than any one of
> them being wrong. A wrapper owns only its own I/O: parsing arguments, printing lines, and choosing the
> exit code. (The Joomla commands still carry their own copies of that logic from before the core methods
> existed; making them call the core is a mechanical follow-up, and until it happens the Joomla text is the
> one that can drift.)

> **Comma-separated where Joomla repeats.** WP-CLI assoc options cannot repeat, so the two
> repeatable Joomla options take comma-separated lists here: `--scope=catalog:write,orders:read` (token-mint) and
> `--format=openapi,postman` (api-export). Same values, same validation, same exit codes.
>
> **`generate-types`, `strings-purge` and the MCP `--call` worker boot with
> `CB_SUPPRESS_AUTO_UPDATES`** (defined at plugin load, keyed off the invoked subcommand — same
> mechanism as the migrate commands below): the Joomla equivalents pass `bootKenedo(false)` for the
> same reason.
>
> **`strings-purge` exits 0 whether or not it finds orphans**, matching `StringsPurgeCommand` —
> orphaned translation rows are housekeeping, not a broken install, so this one must not gate a
> deploy the way `charset --status` and `migrate --status` deliberately do. It gained the WordPress
> wrapper on 2026-08-08; before that the suite was one command short of the parity this document
> claims.

> **`CB_SUPPRESS_AUTO_UPDATES` is defined at plugin load, not in the command.** On Joomla/Magento the
> migrate commands pass `bootKenedo(false)` themselves — but under WP-CLI, WordPress fires the `init`
> hook (and with it `configbox_init_kenedo()`) **before any command method runs**, so a constant defined
> inside the command would come too late and `--status` would apply (or crash on) the very migrations it
> was asked to report on. The registration block in `configbox.php` therefore inspects
> `WP_CLI::get_runner()->arguments` at plugin load and defines the constant when the invoked subcommand
> is `migrate`, `migrate-unblock` or `charset`. Same observer-side mechanism as the other hosts.
> (`charset` is in that list for the same reason: `charset --status` is a read-only report, and neither
> form of the command should drag pending migrations in as a side effect of being run.)
>
> `migrate-unblock` confirms interactively; pass `--yes` (the WP-CLI convention, instead of Joomla's
> `-n`) to proceed without a prompt.

**Bootstrap is simpler than Joomla's.** WP-CLI loads WordPress fully before the command runs, so
`ABSPATH` is defined and `add_action()` exists — exactly what `KenedoPlatform::determineName()` checks to
select the `wordpress` platform. The wrapper's `bootKenedo()` is just `configbox_init_kenedo()` (the same
function the plugin calls on the `init` hook); there is no `SiteApplication`-equivalent juggling. **Do not**
mark the commands `@when before_wp_load` — Kenedo's platform detection needs WordPress loaded.

Two WordPress-specific gotchas (both handled):

- **`--user` is reserved by WP-CLI** as a global flag ("set the WordPress user"); it intercepts the value
  before a command sees it and validates it against WordPress users. So the CBX acting-user selector
  is exposed as **`--cb-user`** on WordPress (not `--user` as on Joomla). It accepts the same forms —
  e-mail, CBX user id, `platform:<wp-user-id>` (and `wp:` / `wordpress:` aliases) — via the shared
  `ConfigboxCliHelper::resolveUserId()`.
- **Run WP-CLI under the site's PHP.** The `wp` launcher uses `#!/usr/bin/env php`; if the shell's default
  `php` is older than the site requires (e.g. system PHP 7.4 vs the site's 8.1+), WordPress fails to boot.
  Invoke the phar with the right binary, e.g. `/path/to/php8.x wp configbox …`, or set `WP_CLI_PHP`.

Asset URLs in `run-task` output — and the base URL in `api-export` — are correct on WordPress (the
platform's `getUrlBase()` reads `get_site_url()`, i.e. the DB-backed `siteurl` option, so it works
under WP-CLI too), unlike the Joomla console's `joomla.invalid` placeholder — no `--live-site`
equivalent is needed.

### 5.2 Magento (bin/magento) — implemented

The Magento 2 host ships a working `bin/magento` wrapper — **the full suite of §4, including
`configbox:migrate --status`, `configbox:migrate:unblock`, the `token:*` family, `api:export`,
`generate-types`, `mcp` and `chatadvisor:analyze`**. The commands live in the M2 module repo
(`rovexo/cbx-magento`, mounted at `app/code/Rovexo/Cbx` in the `cbx-magento` dev site), not in
the shared library — the submodule only carries the core (`ConfigboxCliHelper`).

```
Console/AbstractConfigboxCommand.php   ← bootKenedo($applyUpdates = true) shared bootstrap + renderLines()
Console/ClearCacheCommand.php … TokenRevokeCommand.php   ← one thin class per command (namespace Rovexo\Cbx\Console)
etc/di.xml                             ← registration: each command added to Magento\Framework\Console\CommandListInterface
```

Usage mirrors the Joomla suite one-for-one — **same command names, arguments and options**, just invoked
through `bin/magento`:

```bash
bin/magento configbox:cache:clear
bin/magento configbox:charset [--status]
bin/magento configbox:migrate [--status] [--clear-failed-flag]
bin/magento configbox:migrate:unblock [--dry-run] [--skip-version=<v>] [--track=<core|customization>]
bin/magento configbox:run-task <controller> [<task>] [<param>...] [-u|--user=<selector>] [--output-mode=<mode>]
bin/magento configbox:config:get|set|list …
bin/magento configbox:sysvar:get|set|list …
bin/magento configbox:generate-types [--check] [--schema-drift] [--ignore-customization] [--output-dir=<dir>]
bin/magento configbox:token:mint <name> [-s|--scope=<area>:<level>] [-p|--preset=…] [--expires=…]   # token:list / token:revoke likewise
bin/magento configbox:api:export [-d|--dir=…] [-f|--format=…] [--fragment]
bin/magento configbox:mcp [-s|--scope=<area>:<level>]... [-p|--preset=…] [--read-only] [--in-process]
bin/magento configbox:chatadvisor:analyze [--idle-minutes=<n>] [--max=<n>]
bin/magento configbox:product:export [-l|--list] [--sku=<sku>] [--id=<id>] [-o|--out=<path>]
bin/magento configbox:product:import <package> [--mode=<new|exact>] [--new-ids] [-f|--force] [--dry-run]
bin/magento configbox:search-index     # Magento only: writes every product's search text into the Magento products
                                       # that sell it (attribute cbx_search_text), for Magento's Catalog Search
```

Host specifics (all handled in `AbstractConfigboxCommand::bootKenedo()`):

- **Registration is plain `di.xml`** (`Magento\Framework\Console\CommandListInterface`) — unlike Joomla
  there is no plugin to install/enable; the commands appear as soon as the module is enabled (clear the
  `config` cache after adding them: `bin/magento cache:clean config`).
- **Magento instantiates every registered command on each `bin/magento` call**, so the command
  constructors stay default and all bootstrapping happens inside `execute()` via `bootKenedo()`.
- **Area code:** `bin/magento` sets no area, and Magento's `State::getAreaCode()` *throws* until one is
  set — the platform adapter's `isAdminArea()`/`isSiteArea()` and any front-end rendering hit it.
  `bootKenedo()` sets `frontend` (guarded — an area set by the surrounding command context is kept).
- **Kenedo boot** is the same `Rovexo_Cbx_KenedoLoader` the module's observer and `Setup/Recurring`
  use; platform detection keys on `class_exists('\Magento\Framework\App\Bootstrap')`, which is
  autoloadable under `bin/magento`. The migrate commands pass `bootKenedo(false)`, which defines
  `CB_SUPPRESS_AUTO_UPDATES` before boot — same reason and mechanism as Joomla's `bootKenedo(false)` (§2).
- **The product transfer commands need `bin/magento cache:clean config` once** after the module is
  updated, like any new `di.xml` entry - until then `bin/magento` does not know the names. Their logic is
  entirely in `ConfigboxCliHelper`, so Magento's classes are argument parsing, printing and the exit code,
  and the rule about when an import may run is decided once for all three hosts and MCP.
- **`--user` is fine on Magento** — `bin/magento` reserves no such option (unlike WP-CLI), so the
  acting-user selector keeps the Joomla spelling `-u|--user`, incl. `platform:<magento-customer-id>` /
  `magento:<id>` via the shared `resolveUserId()`.
- Asset URLs in `run-task` output are correct (Magento has a real base URL) — no `--live-site`
  equivalent is needed. The same goes for **`api:export`**: the platform adapter's `getUrlBase()`
  reads the store's configured base URL, so the exported OpenAPI/Postman/HTML carry the real host
  under CLI with no extra flag (verified — no Joomla-style `joomla.invalid` placeholder, and no
  host+script-path gluing).
- **`mcp`'s worker re-invocation** builds its command from the running process (`PHP_BINARY` +
  `SCRIPT_FILENAME`, falling back to `BP . '/bin/magento'`) and runs workers from `BP` — the
  Magento equivalent of the Joomla wrapper's `JPATH_ROOT` anchoring.
- `ConfigboxCliHelper` is only autoloadable **after** `bootKenedo()` — boot before touching any shared
  glue (`parseKeyValueParams()` included; the run-task command boots first for exactly this reason).

---

## 6. Custom commands — the customization layer's `custom` namespace

Integrators can add **site-specific commands** to the suite without touching core. One file in the
upgrade-safe customization layer — `<customization dir>/cli/commands.php`, i.e.
`data/customization/cli/commands.php` on Joomla,
`wp-content/plugins/configbox-customization/cli/commands.php` on WordPress, and the
`Rovexo_CbxCustomizations` module's `view/customizations/cli/commands.php` on Magento 2
(locations: customization overview §1.1) — returns an array of command definitions, and each
surfaces under the reserved `custom` namespace next to the stock commands:

```bash
wp configbox custom                          # list the custom commands installed on this site
wp configbox custom order-export 30 --format=csv
```

The full contract (definition fields, callback interface, worked example, conventions) is the
customization track's guide: **`../customization/com_configbox_custom_cli_commands.md`**. This section
covers what belongs in the technical reference — the architecture and its one deliberate design
decision.

**Split, same as the stock suite (§2):** the contract, loader/validator and runner are shared core —
`ConfigboxCliHelper::getCustomCliCommandsPath()` (resolves against
`KenedoPlatform::p()->getDirCustomization()`), `loadCustomCliCommands()` (validates the file's return
against the contract, throwing precise messages on violations), and `executeCustomCliCommand()`
(normalizes the callback's return into an exit code; `null` counts as `0`). Each host adds only a thin
**dispatcher** command, and **all three hosts now ship one**: `ConfigboxCliCommand::custom()` in the
`cbx-wordpress` adapter's `cli.php`, `CustomCommand` in the Joomla component's `src/Console/`
(registered by the `console` plugin), and `Rovexo\Cbx\Console\CustomCommand` in the Magento
module (registered in `etc/di.xml`). The same commands file surfaces on each unchanged.

> **The command is `configbox:custom <name>`, not the `configbox:custom:<name>` an earlier draft of
> this section predicted — but that is a consequence of the lazy-dispatch decision below, not a
> technical impossibility.** A console asks for its command list at startup, and the host is free
> to answer that question by reading the site's `commands.php` and declaring one console command
> per entry. Nothing prevents it: resolving the customization dir is plain path work on every host
> (no Kenedo boot, no DB), and a broken file is containable there too, because a PHP **parse error
> in an `include` is a catchable `ParseError`** — so a guarded registration-time load does not take
> the stock suite down either. What registration really costs is that the integrator's arbitrary
> PHP then runs on **every** CLI invocation — `migrate`, `cron`, `setup:upgrade` — instead of only
> when someone asks for a custom command. That blast radius, not the parse error, is the reason to
> dispatch lazily. Declaring the commands is a legitimate alternative with a real benefit (they
> appear in `list` and in `help`), and the two can coexist: declare them when the file loads
> cleanly, and keep the bare dispatcher as the always-available fallback.

> **Undeclared options are the one thing a wrapper has to solve.** The callback owns its option
> vocabulary, so the dispatcher cannot declare it, and both Symfony-based consoles refuse an option
> their definition does not know. Magento calls `ignoreValidationErrors()`; Joomla's `AbstractCommand`
> is **not** a Symfony `Command` and has no such method, so its wrapper overrides `execute()` and
> tolerates the `bind()` refusal. Both then read the real arguments off `argv`, splitting on `--` and
> `--key=value`, which is also what makes `--` work as an end-of-options marker.

**The design decision: dispatch lazily, never register.** Custom commands are *not* registered as
first-class console commands at startup. Only the stock `custom` dispatcher is registered; the
customization file is loaded when — and only when — the dispatcher actually runs, inside a
`catch (Throwable)`. Rationale:

- **Stock commands cannot be taken down by customization code.** Registration-time loading would
  execute the integrator's file on *every* CLI invocation — a parse error there would kill
  `wp configbox migrate`, i.e. exactly the recovery tooling you need when a site is broken. With lazy
  dispatch, a throwing, contract-violating or even unparsable `commands.php` breaks only
  `wp configbox custom …`, and the dispatcher reports the file and the error cleanly. (PHP parse
  errors are `Throwable` since PHP 7, so even those are contained.)
- **A crashing custom command is contained to itself:** the dispatcher wraps execution separately and
  reports `Custom command "<name>" failed: <message>` with a non-zero exit.
- **Cost:** custom commands don't appear in `wp help configbox` as individual subcommands — the
  listing (`wp configbox custom` with no argument, showing each command's `synopsis` and `shortdesc`)
  is the discovery surface instead. That trade is the point.

Exit codes pass through (`WP_CLI::halt($code)`), so cron and deploy scripts can gate on custom
commands exactly like on stock ones.

---

## 7. See also

- `../../components/com_configbox/helpers/cli.php` — the reusable core, fully documented inline (shared
  submodule; the same file backs the Joomla, WordPress and Magento wrappers).
- The WordPress wrapper (in the `cbx-wordpress` repo): `docroot/wp-content/plugins/configbox/cli.php`
  (`ConfigboxCliCommand`) + its registration in `docroot/wp-content/plugins/configbox/configbox.php`.
- The Magento wrapper (in the `rovexo/cbx-magento` module repo): `Console/*.php`
  (`Rovexo\Cbx\Console\*`) + its registration in `etc/di.xml`.
- `../customization/com_configbox_custom_cli_commands.md` — adding site-specific commands under the
  `custom` namespace (§6): the contract, a worked example, and the conventions.
- `com_configbox_migrations.md` — the migration system the `migrate` command drives.
- The `/cbx-api/` endpoint (`plugins/system/configbox/configbox.php` + `components/com_configbox/configbox.php`)
  — the HTTP path `run-task` mirrors.
