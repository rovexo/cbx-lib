# Console commands and MCP tools: the parity inventory

> **Status:** first inventory, 2026-12-12, taken on the cbx-joomla dev site (worktree slot, component
> branch `worktree-sales-partners-agentic-procurement`). Joomla is the reference; the WordPress and
> Magento columns are for those sessions to fill in. Companion documents:
> [`feature-checklist.md`](feature-checklist.md), [`e2e-adapter.md`](e2e-adapter.md),
> [`sample-data.md`](sample-data.md), [`accounts.md`](accounts.md).

## Purpose

Every platform is to offer the same console commands and the same MCP tools. This file lists what
Joomla offers today, with arguments, options and a verdict on each command's help text, so that

- a platform session can diff its own command list and tool list against one reference, and
- somebody can fix the help texts from a specific list of defects.

How it was taken: `list` and `<command> --help` were run for all 32 commands on the Joomla console;
the MCP tool lists were read over stdio (`configbox:mcp`, `tools/list`) and checked against the
source. Nothing was changed on the site.

Paths: `cbx/…` is the component repository (mounted at `docroot/components/com_configbox` on Joomla);
every other path is relative to the cbx-joomla repository.

## 1. Where the commands are defined

| Layer | Where | What it holds |
|---|---|---|
| Shared logic | `cbx/helpers/cli.php` (`ConfigboxCliHelper`) | The work behind most commands: cache, migrations, charset, run-task, system vars, settings, type generation, strings purge, uploads sweep, product transfer, materials verify/sync. Platform-neutral by design (see its class comment). |
| Other shared helpers | `cbx/helpers/apitokens.php`, `oauth.php`, `punchout.php`, `webhooks.php`, `mcp.php`, `chatvendorrelay.php`, `openapi.php`/`postman.php`/`apihtml.php` | The work behind the token, client, PunchOut, webhook, MCP, relay and API-export commands. |
| Joomla wrappers | `docroot/administrator/components/com_configbox/src/Console/<Name>Command.php` (one class per command, base class `AbstractConfigboxCommand.php`) | Name, arguments, options and **the help text**. These files are in the cbx-joomla repository, not in the component. |
| Joomla registration | `docroot/plugins/console/configbox/src/Extension/Configbox.php` (`registerCommands()`) | The list of 32 command classes; a class that does not resolve is skipped. Also registers the commands a site declares in its customization layer. |

Consequence for parity: the **help text is written once per platform**, in each platform's wrapper.
That is why the texts can drift (see §2.3). `ConfigboxCliHelper::getCliInvocation()` already returns
the right invocation per platform (`php cli/joomla.php …`, `php bin/magento …`, `wp configbox …`), but
the Joomla wrappers do not use it: every example in every help text is typed out as
`php cli/joomla.php …`.

## 2. Console commands (Joomla, 32)

Invocation: `php cli/joomla.php configbox:<name>`. Every command also takes the Joomla console's
global options (`--help`, `--quiet`, `--verbose`, `--no-interaction`, `--live-site`); they are left
out below.

### 2.1 The commands

"Spec" names the Joomla spec that runs the command (`cli` = `tests/specs/cli/cli-commands.spec.ts`);
"—" means no spec runs it.

| # | Command | Purpose | Arguments | Options | Wrapper class | Spec |
|---|---|---|---|---|---|---|
| 1 | `api:export` | Write the API description as OpenAPI 3.1, a Postman collection and an HTML reference | — | `-d, --dir=DIR` · `-f, --format=openapi\|postman\|html` (repeatable) · `--fragment` | `ApiExportCommand` | cli (5), `api/api-description` |
| 2 | `cache:clear` | Clear every CBX cache | — | — | `ClearCacheCommand` | used as a helper only (`api/mcp-storefront-catalog`) |
| 3 | `charset` | Convert CBX tables to utf8mb4 / utf8mb4_unicode_ci | — | `--status` | `CharsetFixCommand` | — (the MCP twin `cbx_convert_charset` is run in `api/mcp-http-transport`) |
| 4 | `chatadvisor:analyze` | Write lessons-learned reviews for idle, unanalysed advisor conversations | — | `--idle-minutes=N` (30) · `--max=N` (20) · `--source=both\|human\|agent` (both) | `ChatAdvisorAnalyzeCommand` | backend/agent-journal-switch (1, the refused value only) |
| 5 | `chatadvisor:relay` | Send vendor recommendations to the vendor endpoint | — | `--dry-run` | `ChatAdvisorRelayCommand` | cli (2) |
| 6 | `client:create` | Create (or turn off) a machine client that buys for one customer (OAuth client_credentials) | `[name]` | `--for-customer=ID` · `-s, --scope=…` (repeatable; default `storefront:write`) · `--order-limit=AMOUNT` · `--revoke=CLIENT_ID` | `ClientCreateCommand` | — (the suite creates clients through the `testautomation` task `createMachineClient`) |
| 7 | `config:get` | Print one CBX setting | `<key>` | `-l, --language=TAG` | `ConfigGetCommand` | cli (1) |
| 8 | `config:list` | List all CBX settings with type, editability and value | — | `-l, --language=TAG` · `--editable-only` | `ConfigListCommand` | cli (same test) |
| 9 | `config:set` | Set one CBX setting, validated like a save in the admin | `<key> <value>` | `-l, --language=TAG` | `ConfigSetCommand` | used as a helper only (`backend/order-pdfs`, `api/mcp-http-transport`) |
| 10 | `custom` | Run a command the site defines in its customization layer; without a name, list them | `[command_name] [args…]` | passed through, not declared | `CustomCommand` (+ `DeclaredCustomCommand`) | — |
| 11 | `engine:status` | Say which engine source set and version this install runs, and whether the encoded bundles match | — | — | `EngineStatusCommand` | cli (1) |
| 12 | `generate-types` | Regenerate the typed record classes and JSON schemas | — | `--check` · `--schema-drift` · `--ignore-customization` · `--output-dir=DIR` | `GenerateTypesCommand` | cli (3), `api/record-shape-contract` |
| 13 | `materials:sync` | Import parts from the part sources into the parts catalogue | — | `--source=ID` · `--mode=full\|incremental` | `MaterialsSyncCommand` | — (specs sync through the `testautomation` task `materialsSyncSource`) |
| 14 | `materials:verify` | Run the reference configurations of the materials lists and report which still pass | — | `--product=ID` · `--stale-fails` | `MaterialsVerifyCommand` | — |
| 15 | `mcp` | Run the MCP server on stdin/stdout | — | `--read-only` · `-s, --scope=…` (repeatable) · `-p, --preset=…` · `--in-process` · `--call` (internal) | `McpCommand` | `api/mcp-read-only-grant`, `api/mcp-session-freshness`, every spec using `tests/support/mcp-client.ts` |
| 16 | `migrate` | Apply outstanding migration scripts (core and customization track) | — | `--status` · `--clear-failed-flag` | `MigrateCommand` | cli (1, `--status` only) |
| 17 | `migrate:unblock` | Clear the failed-update freeze; optionally move the version pointer | — | `--dry-run` · `--skip-version=VERSION` · `--track=core\|customization` | `MigrateUnblockCommand` | — |
| 18 | `payments:poll` | Ask poll-capable payment providers about pending payments | — | `--minutes=N` (30) · `--limit=N` (50) | `PaymentsPollCommand` | cli (1) |
| 19 | `product:export` | Write products into a transfer package | — | `--sku=SKU` (repeatable) · `--id=ID` (repeatable) · `-o, --out=FILE` · `--list` | `ProductExportCommand` | `cli/product-transfer-cli` |
| 20 | `product:import` | Import a transfer package | `<package>` | `--mode=new\|exact` · `--new-ids` · `-f, --force` · `--dry-run` | `ProductImportCommand` | `cli/product-transfer-cli` |
| 21 | `punchout:account` | Create, list or turn off PunchOut accounts (OCI / cXML) | `[identity]` | `--protocol=oci\|cxml` · `--for-customer=ID` · `--title=TEXT` · `--secret=TEXT` · `--revoke=ID` | `PunchoutAccountCommand` | used as setup in `frontend/punchout` |
| 22 | `run-task` | Run a controller task as the `/cbx-api/` endpoint would | `<controller> [task] [key=value…]` | `-u, --user=EMAIL\|ID\|platform:ID` · `--output-mode=view_only\|in_html_doc\|in_platform_output` | `RunTaskCommand` | cli (2) |
| 23 | `strings:purge` | Remove translation rows whose record no longer exists | — | `--status` | `StringsPurgeCommand` | — (the MCP twin exists; neither is run by a spec) |
| 24 | `sysvar:get` | Print one system variable | `<key>` | — | `SysvarGetCommand` | cli (2) |
| 25 | `sysvar:list` | List all system variables | — | — | `SysvarListCommand` | — |
| 26 | `sysvar:set` | Write one system variable | `<key> <value>` | — | `SysvarSetCommand` | cli (same tests) |
| 27 | `token:list` | List the API tokens | — | — | `TokenListCommand` | helper only (`tests/support/api-token.ts`) |
| 28 | `token:mint` | Issue an API bearer token | `<name>` | `-s, --scope=…` (repeatable; default `catalog:read`) · `-p, --preset=…` · `--expires=DATE` · `--for-customer=ID` · `--order-limit=AMOUNT` | `TokenMintCommand` | cli (2 + refusals), helper everywhere |
| 29 | `token:revoke` | Turn one token off | `<id>` | — | `TokenRevokeCommand` | helper only |
| 30 | `token:scopes` | Print the scope vocabulary: areas, presets, rules | — | `--json` | `TokenScopesCommand` | cli (1) |
| 31 | `uploads:sweep` | Remove upload files no cart position, order or session names any more | — | `--dry-run` · `--min-age=HOURS` | `UploadsSweepCommand` | cli (1) |
| 32 | `webhooks:deliver` | Send the webhook deliveries that are due | — | `--now` · `--limit=N` · `--test=WEBHOOK_ID` | `WebhooksDeliverCommand` | — (specs deliver through the `testautomation` task `webhookDeliverDue`) |
| 33 | `agentlog:prune` | Remove the agent activity entries that are past their retention | — | `--dry-run` · `--days=N` · `--detail-days=N` | `AgentLogPruneCommand` | api/agent-activity-log (1) |
| 34 | `recommendations:remind` | Send the daily reminders about recommendations (overdue ones, the list of new ones) | — | — | `RecommendationsRemindCommand` | backend/recommendation-workflow (REC-WF-09) |

**Commands no spec runs at all (10):** `charset`, `chatadvisor:analyze`, `client:create`, `custom`,
`materials:sync`, `materials:verify`, `migrate:unblock`, `strings:purge`, `sysvar:list`,
`webhooks:deliver`. Five more are run only as helpers, never asserted on: `cache:clear`, `config:set`,
`token:list`, `token:revoke`, `punchout:account`. See `feature-checklist.md`, section "Not covered
anywhere yet".

### 2.2 Help text: verdict per command

All 32 commands have a description, and all have at least one example. None has an undocumented
option. The defects are of three kinds: **stale** (the text says something the code no longer does),
**missing exit codes**, and **side effects not stated**.

| Command | Verdict | What to fix |
|---|---|---|
| `api:export` | Good | Exit codes not stated. |
| `cache:clear` | Good | Exit codes not stated (the APCu note says the command warns; it does not say whether the warning changes the exit code). |
| `charset` | Good | — |
| `chatadvisor:analyze` | Adequate | Does not say it needs the store's AI key and spends money per conversation in plain words (only "the lid on API spend" on `--max`). The MCP twin `cbx_analyze_conversations` says the sweep prunes the journal to its retention setting first; the command's help does not say whether the command does the same. Check and state it. |
| `chatadvisor:relay` | Good | — |
| `client:create` | **Needs work** | Usage shows `[<name>]` as optional, but a name is required to create; the only case without a name is `--revoke`. There is no way to list existing clients and the help does not say where to see them. Does not say that the feature needs Commerce 2 for binding orders. Exit codes not stated. |
| `config:get` / `config:list` / `config:set` | Good | Exit codes not stated (`config:set` on a refused value in particular). |
| `custom` | Good | — |
| `engine:status` | Good | Written for a developer with the protected sources; fine for its audience. |
| `generate-types` | Good | Very long (about 40 lines). Works, but a first-time reader would be helped by a three-line summary on top. |
| `materials:sync` | Adequate | Exit codes not stated (what does a failing source return?). Example path is `php docroot/cli/joomla.php` (see below). |
| `materials:verify` | Good | Example path as above. |
| `mcp` | Good | Fixed 2026-12-12: nine areas, six presets (`production` added), and the tool list is marked as a selection. Still typed by hand - see 2.3 no. 1 and 4. |
| `migrate` | Good | — |
| `migrate:unblock` | Good | Exit codes not stated. |
| `payments:poll` | Adequate | Exit codes not stated. Names three providers (Stripe, Mollie, PayPal) in prose; better to say "every provider that supports polling" and let the output name them. |
| `product:export` | Good | Exit codes not stated (an ambiguous SKU "stops": with which code?). |
| `product:import` | Good | The model for the others: modes, side effects, grading, exit codes. |
| `punchout:account` | Good | Exit codes not stated. Says nothing about the feature being Commerce-dependent or not. |
| `run-task` | Adequate | Does not warn that a task changes data exactly as the web request would (it is the most powerful command in the set). Exit code not stated: does a task that answers 4xx/5xx make the command exit non-zero? Does not mention that the `testautomation` controller is closed unless `CB_TESTAUTOMATION_CLI=1` is set (dev sites only). |
| `strings:purge` | Adequate | Deletes rows; says so, and has `--status`. Exit codes not stated. Example path as below. |
| `sysvar:get` | Good | — |
| `sysvar:list` | Minimal | Two lines. Should say the values are internal bookkeeping and point to `config:list` for settings, as `sysvar:get` does. |
| `sysvar:set` | Good | — |
| `token:list` | Adequate | No filter, no `--json`. On a busy site the listing is very long (the dev slot holds more than a thousand token rows). Not a help defect as such, but worth an option. |
| `token:mint` | Good | Fixed 2026-12-12: the scope table lists `materials` and `storefront`, the presets include `production`. |
| `token:revoke` | Good | — |
| `token:scopes` | Good | Fixed 2026-12-12: the help names nine areas and points to the output as the authoritative list. |
| `uploads:sweep` | Good | `--min-age` states its default in prose ("default: 24") instead of as the option's default. |
| `webhooks:deliver` | Good | Exit codes not stated. Example path as below. |

### 2.3 Defects that apply to several commands

1. **Stale scope vocabulary in three help texts** (`mcp`, `token:mint`, `token:scopes --help`).
   The running code has nine areas and 17 grantable scopes: `catalog:read`, `catalog:write`,
   `store:write`, `customers:read`, `customers:write`, `orders:read`, `orders:write`,
   `conversations:read`, `conversations:write`, `code:write`, `system:read`, `system:write`,
   `materials:read`, `materials:write`, `storefront:read`, `storefront:write`, `storefront:order`;
   and six presets: `author`, `fulfilment`, `production`, `insights`, `operator`, `everything`
   (output of `configbox:token:scopes`). Fix: let the three help texts print the vocabulary from
   `ConfigboxApiTokenHelper` instead of typing it out.
2. **Example paths are inconsistent.** Most examples read `php cli/joomla.php …`; five commands
   print `php docroot/cli/joomla.php …`, which is this dev site's layout, not an install's:
   `materials:sync`, `materials:verify`, `strings:purge`, `uploads:sweep`, `webhooks:deliver`.
3. **Exit codes** are stated for 9 commands (`charset`, `chatadvisor:analyze`, `chatadvisor:relay`,
   `engine:status`, `generate-types`, `materials:verify`, `migrate`, `product:import`, `sysvar:get`)
   and passed through by `custom`. The other 22 do not say what a deploy script can rely on.
4. **Help text lives in the platform wrapper.** The same 32 texts exist (or will exist) three times.
   Proposal: move synopsis, description, option descriptions and examples into the component (one
   definition per command, examples built with `ConfigboxCliHelper::getCliInvocation()`), and let each
   wrapper render it. Then a help fix is one edit and a parity diff is mechanical. Open question 1.

## 3. MCP tools

One server, two transports: `configbox:mcp` (stdio) and `POST /cbx-api/mcp` (HTTP, bearer token).
Tool registry and scopes: `cbx/helpers/mcp.php` (`getToolScopes()`, annotations). A storefront token
sees only the storefront tools; a back-office token never sees them
(`tests/specs/api/mcp-storefront.spec.ts`).

"Named in" counts the Joomla spec and support files that name the tool; it is a hint, not a proof of
coverage. Annotation letters: **R** read-only, **D** destructive, **I** idempotent, **O** open-world
(leaves the install).

### 3.1 Back-office tools (33)

Defined in `cbx/helpers/mcp.php`; calculations in `cbx/helpers/calculationauthoring.php` (alias `mcpcalculations.php`); rules in
`cbx/helpers/mcprules.php` and `ruleauthoring.php`; the nine admin operations (clear cache to analyse
conversations) are generated from `cbx/helpers/mcpadmin.php` (`getOperations()`), one tool per
operation.

| Tool | Purpose | Scope | Inputs (`*` = required) | Ann. | Platform notes | Named in |
|---|---|---|---|---|---|---|
| `cbx_describe_entity` | Fields, types, required flags and filters of an entity | any read (the entity's area) | `entity*` | RI | Neutral | 5 |
| `cbx_list_entities` | List records with filters and paging | any read | `entity*`, `filters`, `limit`, `offset`, `language` | RI | Neutral. Entities of the orders area (`sales-order`, quotes, payments) are empty where the host owns checkout | 11 |
| `cbx_get_entity` | Read one record | any read | `entity*`, `id*`, `language` | RI | Neutral | 7 |
| `cbx_create_entity` | Create a record | any write (the entity's area) | `entity*`, `fields*` | — | Neutral | 8 |
| `cbx_update_entity` | Change a record (only the fields sent) | any write | `entity*`, `id*`, `fields*` | I | Neutral | 17 |
| `cbx_delete_entity` | Delete one record; refused while referenced | any write | `entity*`, `id*` | DI | Neutral | 13 |
| `cbx_describe_authoring` | The order and parent fields for building a product, in one call | `catalog:read` | — | RI | Neutral | 1 |
| `cbx_describe_rules` | Rule vocabulary plus the product's questions and answers with ids | `catalog:read` | `product_id*` | RI | Neutral | 3 |
| `cbx_describe_calculations` | Calculation types, term vocabulary, functions | `catalog:read` | `product_id*` | RI | Neutral | 3 |
| `cbx_get_calculation` | Read a calculation with its body | `catalog:read` | `calculation_id*` | RI | Neutral | 6 |
| `cbx_set_calculation` | Replace a calculation's body (formula, matrix or code) | `catalog:write`; code also needs `code:write` | `calculation_id*`, one of `formula`, `matrix`, `code` | I | Neutral | 9 |
| `cbx_search_products` | Find products through the store's catalog search | `catalog:read` | `query*`, `limit`, `include_unpublished`, `language` | RI | Uses the host's site search where one is wired (Joomla Smart Search through `plg_finder_configbox`), else the built-in search (`cbx/helpers/catalogsearch*.php`). Result quality differs per host; the tool does not | 1 |
| `cbx_verify_product` | Configure a scratch position and report what is wrong with an authored product | `catalog:read` | `product_id*`, `selections` | RI | Neutral (uses a scratch cart position of ConfigBox's own) | 3 |
| `cbx_attach_image` | Put an image on a record from a URL | any write (the entity's area) | `entity*`, `id*`, `field*`, `url*` | I | Neutral; writes into the customization/data directory | 1 |
| `cbx_delete_product_deep` | Delete a product with everything that is only its | `catalog:write` | `id*`, `dry_run` | DI | Neutral | 2 |
| `cbx_export_product` | Write products into a transfer package on the server | `catalog:write` | `product_ids*`, `out` | — | Neutral | 3 |
| `cbx_check_product_package` | Report what importing a package would do | `catalog:read` | `path*`, `mode`, `new_ids` | RI | Neutral | 2 |
| `cbx_import_product_package` | Import a transfer package | `catalog:write`; code in the package also needs `code:write` | `path*`, `mode`, `new_ids`, `acknowledge_warnings` | DI | Neutral. On Magento the imported CBX product still has to be mapped to a Magento product | 2 |
| `cbx_list_product_snapshots` | List the automatic safety copies of a product | `catalog:read` | `product_id*` | RI | Neutral | **0** |
| `cbx_restore_product_snapshot` | Put a product back as a safety copy left it (an exact-mode import) | `catalog:write` | `product_id*`, `snapshot`, `acknowledge_warnings` | DI | Neutral | 1 |
| `cbx_resolve_materials` | The materials list a configuration gives, with reasons | `materials:read` | `product_id*`, `selections*`, `quantity` | RI | Neutral | 2 |
| `cbx_check_materials` | Run a product's reference configurations and list the gaps | `materials:read` | `product_id*` | RI | Neutral | 2 |
| `cbx_describe_install` | Version, host platform, languages, pending migrations, charset, customization | `system:read` | — | RI | Neutral; reports the host platform | 2 |
| `cbx_describe_customization` | Custom question types, conditions, calculation terms, row kinds, overrides | `catalog:read` | — | RI | Neutral | 3 |
| `cbx_clear_cache` | Drop ConfigBox's caches | any write | — | I | Neutral | 1 |
| `cbx_apply_migrations` | Run pending migrations | `system:write` | `clear_failed_flag` | I | Neutral | 1 |
| `cbx_unblock_migrations` | Clear the failed-migration freeze, optionally move the version pointer | `system:write` | `set_version`, `track` | DI | Neutral | 1 |
| `cbx_convert_charset` | Convert tables to the target charset | `system:write` | — | I | Neutral | 1 |
| `cbx_purge_orphaned_strings` | Delete translation rows without an owner | `system:write` | — | DI | Neutral | 1 |
| `cbx_set_system_var` | Set one internal system variable | `system:write` | `key*`, `value*` | DI | Neutral | 1 |
| `cbx_set_order_status` | Set an order's status through the order model | `orders:write` | `order_id*`, `status*` | I | **Assumes ConfigBox orders.** Nothing to set where the host owns orders (Magento) | 1 |
| `cbx_poll_payments` | Ask pollable payment providers about pending payments | `orders:write` | `minutes`, `limit` | IO | **Assumes ConfigBox payments.** Nothing to poll where the host owns payment (Magento) | 1 |
| `cbx_analyze_conversations` | Write the lessons-learned reviews for idle conversations | `conversations:write` | `idle_minutes`, `max`, `source` | IO | Neutral; needs the store's AI key | 1 |

Tools named in one file are, with few exceptions, named only by the scope and annotation tests of
`api/mcp-http-transport.spec.ts`, which list them or call them to be refused. That proves the scope
gate, not the tool's work.

### 3.2 Storefront tools: browsing, configuring, cart (22)

Defined in `cbx/helpers/storefrontmcp.php` (18) and `cbx/helpers/storefrontspec.php` (4). Scope
`storefront:read` works without a customer (the public tier, if the store allows it); every
`storefront:write` tool needs a token bound to a customer (`--for-customer`, or an OAuth grant).
Three settings in the store's "Customers' AI Assistants" group gate the set: `agent_enabled` (off:
nothing offered), `agent_may_use_cart` (off: the eight cart tools and all Commerce tools withheld),
`agent_allow_anonymous` (off: no public tier).

| Tool | Purpose | Scope | Inputs | Ann. | Platform notes | Named in |
|---|---|---|---|---|---|---|
| `cbx_shop_list_products` | Search or page the catalogue with base prices as this customer sees them | `storefront:read` | `query`, `limit`, `offset` | RI | Neutral. "Catalogue" means the products in ConfigBox product lists; on Magento the catalogue a shopper sees is Magento's (open question 4) | 8 |
| `cbx_shop_search_products` | Catalog search by words | `storefront:read` | `query*`, `limit` | RI | As `cbx_search_products`: host site search or built-in | 2 |
| `cbx_shop_get_product` | Structure of one product with prices and selection formats | `storefront:read` | `product_id*`, `cart_position_id` | RI | Neutral | 5 |
| `cbx_shop_list_product_information` | Extra information sources a store publishes for a product | `storefront:read` | `product_id*` | RI | Neutral; sources are custom code | 1 |
| `cbx_shop_get_product_information` | Read one information source | `storefront:read` | `product_id*`, `source*`, `query` | RI | Neutral | 1 |
| `cbx_shop_start_configuration` | Begin configuring; returns a `cart_position_id` | `storefront:write` | `product_id*` | — | Neutral (ConfigBox's own cart position) | 8 |
| `cbx_shop_get_configuration` | Selections, open questions, completeness, price | `storefront:write` | `cart_position_id*`, `include_availability` | RI | Neutral | 5 |
| `cbx_shop_set_selection` | Choose or clear an answer | `storefront:write` | `cart_position_id*`, `question_id*`, `selection*`, `confirmed` | I | Neutral | 6 |
| `cbx_shop_preview_selection` | What a selection would change, without committing | `storefront:write` | `cart_position_id*`, `question_id*`, `selection*` | RI | Neutral | **0** |
| `cbx_shop_explain_question` | Why a question or answer is unavailable | `storefront:write` | `cart_position_id*`, `question_id*` | RI | Neutral | 1 |
| `cbx_shop_apply_selections` | Apply a whole specification in one call | `storefront:write` | `cart_position_id*`, `selections*`, `stop_on_refusal` | I | Neutral | 1 |
| `cbx_shop_configure_from_code` | Turn a configuration code back into a configuration | `storefront:write` | `configuration_code*` | — | Codes are printed on ConfigBox quotes and orders; where the host owns orders the code has to reach the host's order (open question 4) | 1 |
| `cbx_shop_compare_configurations` | Two to five configurations side by side | `storefront:write` | `cart_position_ids*`, `only_differences` | RI | Neutral | 1 |
| `cbx_shop_add_to_cart` | Finish a configuration and add it to the cart | `storefront:write` · cart | `cart_position_id*` | — | **ConfigBox cart.** On Magento the buyable cart is the host's; whether the tool hands over is not decided (open question 4) | 9 |
| `cbx_shop_get_cart` | The cart with lines, total and a URL | `storefront:write` · cart | `cart_id` | RI | ConfigBox cart; the `url` is a host route | 6 |
| `cbx_shop_set_cart_quantity` | Change a line's quantity | `storefront:write` · cart | `cart_position_id*`, `quantity*` | I | ConfigBox cart | 2 |
| `cbx_shop_remove_cart_line` | Remove a line | `storefront:write` · cart | `cart_position_id*` | D | ConfigBox cart | 1 |
| `cbx_shop_copy_cart_line` | Duplicate a line as a new configuration | `storefront:write` · cart | `cart_position_id*` | — | ConfigBox cart | 1 |
| `cbx_shop_edit_cart_line` | Reopen a line for editing | `storefront:write` · cart | `cart_position_id*`, `page_id` | I | ConfigBox cart | 1 |
| `cbx_shop_save_cart` | Save the cart for later | `storefront:write` · cart | `cart_id` | — | ConfigBox cart | 1 |
| `cbx_shop_list_saved_carts` | The customer's saved carts | `storefront:write` · cart | — | RI | ConfigBox cart | 1 |
| `cbx_shop_get_handoff_link` | A 7-day link that opens a configuration or a cart line in the customer's browser, for their account only | `storefront:write` | `cart_position_id*` | — | ConfigBox configurator | 1 |
| `cbx_shop_reorder` | Put an earlier order back into the cart at today's prices | `storefront:write` | `order_id*` | — | **Assumes ConfigBox orders** | 1 |

"· cart" marks the eight tools `agent_may_use_cart` withholds
(`ConfigboxStorefrontMcpHelper::getCartToolNames()`).

A store can add its own storefront tools through the customization layer
(`ConfigboxCustomToolsHelper::getStorefrontTools()`); none are installed on the reference site's
stock set, so none are listed.

### 3.3 Storefront tools: quoting and buying, Commerce 2 only (16)

Defined in `cbx/helpers/storefrontcommerce.php`. Offered only when Commerce 2 is on
(`ConfigboxCommerce2Settings::isEnabled()`) and `agent_may_use_cart` is on; the four sales-partner
tools only when sales partners are on (`ConfigboxCommerce2Partner::isEnabled()`). All need a
customer-bound token.

**Platform verdict for the whole group: Commerce-2-specific.** Magento runs with Commerce 2 off
because the host owns cart, checkout and orders, so these tools are neither offered nor callable
there; that is the expected `n/a`. WordPress has Commerce off today. Whether Magento gets an
equivalent that hands over to Magento quotes and orders is a design decision, not a porting task.

| Tool | Purpose | Scope | Inputs | Ann. | Named in |
|---|---|---|---|---|---|
| `cbx_shop_get_account` | Who the connection acts as, how quotes are priced, whether it may order, how orders can be paid | `storefront:write` | — | RI | 3 |
| `cbx_shop_list_addresses` | Addresses a quote or order can use | `storefront:write` | `customer_id` | RI | 1 |
| `cbx_shop_save_address` | Add or change an address | `storefront:write` | `line1*`, `city*`, `country_code*`, `address_id`, `customer_id`, `recipient_name`, `organization`, `line2`, `postal_code`, `tax_id`, `label` | — | 4 |
| `cbx_shop_delete_address` | Remove an address (the customer area's "Remove") | `storefront:write` | `address_id*`, `customer_id` | D | 1 |
| `cbx_shop_set_default_address` | Make an address the default (the customer area's "Use by default") | `storefront:write` | `address_id*`, `use`, `customer_id` | I | 1 |
| `cbx_shop_request_company_account` | Ask for a company account, or set it up where the store is open to everyone (the Company tab's forms) | `storefront:write` | the request form's fields (as the store's Customer fields show them), `country_code` for the country | I | 1 |
| `cbx_shop_get_company_details` | Sales partners: the company details the store keeps, the fields a change may be asked for, and the latest change request | `storefront:write` | — | RI | 1 |
| `cbx_shop_request_company_change` | Sales partners: ask the store to change the company details (fields and/or a message), or withdraw the request that waits | `storefront:write` | `fields`, `message`, `withdraw` | — | 1 |
| `cbx_shop_request_quote` | Freeze the cart into a quote | `storefront:write` | `cart_id`, `customer_id`, `billing_address_id`, `shipping_address_id`, `customer_reference`, `cost_center`, `note`, `idempotency_key` | — | 2 |
| `cbx_shop_list_quotes` | The quotes this customer can see | `storefront:write` | `status` | RI | 1 |
| `cbx_shop_get_quote` | One quote in full | `storefront:write` | `quote_id*` | RI | 2 |
| `cbx_shop_set_quote_details` | The buyer's order reference and cost centre on a quote, without accepting it | `storefront:write` | `quote_id*`, `customer_reference`, `cost_center` | I | 1 |
| `cbx_shop_amend_quote` | Amend a quote the store returned for changes: its lines into the cart, the next `request_quote` sends the same quote as the next revision (3.8.190; defined in `cbx/helpers/storefrontspec.php`, withheld where `request_quote` is) | `storefront:write` | `quote_id*` | — | 0 |
| `cbx_shop_accept_quote` | Accept a quote: a binding order | `storefront:order` | `quote_id*`, `customer_reference`, `cost_center`, `payment_method_id`, `idempotency_key` | — | 2 |
| `cbx_shop_place_order` | Order the cart directly: a binding order | `storefront:order` | `billing_address_id*`, `cart_id`, `customer_id`, `shipping_address_id`, `customer_reference`, `cost_center`, `note`, `payment_method_id`, `idempotency_key` | — | 4 |
| `cbx_shop_list_approvals` | Orders waiting for an approval | `storefront:write` | — | RI | 1 |
| `cbx_shop_decide_approval` | Approve (places the order) or decline | `storefront:order` | `quote_id*`, `decision*`, `note`, `idempotency_key` | — | 1 |
| `cbx_shop_list_orders` | The orders this customer can see | `storefront:write` | — | RI | 2 |
| `cbx_shop_get_order` | One order in full | `storefront:write` | `order_id*` | RI | 2 |
| `cbx_shop_apply_as_sales_partner` | Ask for a sales partner account (partners on) | `storefront:write` | the store's application fields | I | 1 |
| `cbx_shop_list_customers` | A sales partner's customers (partners on) | `storefront:write` | — | RI | 1 |
| `cbx_shop_save_customer` | Add or change a partner's customer (partners on) | `storefront:write` | `customer_id`, `kind`, `name`, `email`, `phone`, `tax_id`, `address` | — | 1 |
| `cbx_shop_set_customer_prices` | What the partner charges its customer per quote line (partners on) | `storefront:write` | `quote_id*`, `prices*` | I | 1 |

Added after the first inventory: `cbx_shop_amend_quote` (3.8.190, manual pricing). No spec calls
it over MCP yet - QP-08 (`tests/specs/frontend/quote-pricing.spec.ts`) drives the same amendment
through the testautomation task `quotePricingProbe`. Like `cbx_shop_revise_quote`, which this table
does not list, it is a composed tool of `storefrontspec.php`; the counts in this section's headings
are those of the first inventory.

Note on the listing: when the stdio list was taken on the slot, the server offered the 22 tools of
§3.2 and none of these 16. Another session was running specs that switch Commerce 2 on and off on
the same slot at the time, so the list above is taken from the source, not from that run.

### 3.4 Tools that are not platform-neutral, in one place

| Tool(s) | Assumes | Where it will not apply |
|---|---|---|
| All 16 of §3.3 | Commerce 2 quotes, orders, companies | Magento (host owns checkout); WordPress while Commerce is off |
| `cbx_set_order_status`, `cbx_poll_payments` | ConfigBox orders and payments | Magento |
| `cbx_shop_reorder` | ConfigBox orders | Magento |
| The eight cart tools | ConfigBox's own cart as the place a purchase starts | Magento: to be decided (open question 4) |
| `cbx_shop_search_products`, `cbx_search_products` | A site search provider, or the built-in fallback | Works everywhere; results differ until each host has a provider |
| `cbx_list_entities` and friends on order-area entities | ConfigBox order tables | Magento: lists are empty by design |

## 4. Parity table

Fill in: `yes` (with the platform's command name if it differs), `no`, or `n/a because …`.
WordPress names commands `wp configbox <group> <verb>` (spaces for colons); Magento
`bin/magento configbox:<name>`.

### 4.1 Console commands

| Command | Joomla | WordPress | Magento |
|---|---|---|---|
| `api:export` | yes | | yes, option names compared 2026-12-14 |
| `cache:clear` | yes | | yes, option names compared 2026-12-14 |
| `charset` | yes | | yes, option names compared 2026-12-14 |
| `chatadvisor:analyze` | yes | | options brought level 2026-12-14 |
| `chatadvisor:relay` | yes | | yes, option names compared 2026-12-14 |
| `client:create` | yes | yes (`client-create`, ported 2026-12-12; `--scope` comma-separated) | ported 2026-12-12 |
| `config:get` | yes | | yes, option names compared 2026-12-14 |
| `config:list` | yes | | yes, option names compared 2026-12-14 |
| `config:set` | yes | | yes, option names compared 2026-12-14 |
| `custom` | yes | | yes, option names compared 2026-12-14 |
| `engine:status` | yes | yes (`engine-status`, ported 2026-12-12) | ported 2026-12-12 |
| `generate-types` | yes | | yes, option names compared 2026-12-14 |
| `materials:sync` | yes | yes (`materials-sync`, ported 2026-12-12) | ported 2026-12-12 |
| `materials:verify` | yes | yes (`materials-verify`, ported 2026-12-12) | ported 2026-12-12 |
| `mcp` | yes | | yes, option names compared 2026-12-14 |
| `migrate` | yes | | yes, option names compared 2026-12-14 |
| `migrate:unblock` | yes | | yes, option names compared 2026-12-14 |
| `payments:poll` | yes | | yes, option names compared 2026-12-14 |
| `product:export` | yes | | yes, option names compared 2026-12-14 |
| `product:import` | yes | | yes, option names compared 2026-12-14 |
| `punchout:account` | yes | yes (`punchout-account`, ported 2026-12-12) | ported 2026-12-12 |
| `run-task` | yes | | yes, option names compared 2026-12-14 |
| `strings:purge` | yes | | yes, option names compared 2026-12-14 |
| `sysvar:get` | yes | | yes, option names compared 2026-12-14 |
| `sysvar:list` | yes | | yes, option names compared 2026-12-14 |
| `sysvar:set` | yes | | yes, option names compared 2026-12-14 |
| `token:list` | yes | | yes, option names compared 2026-12-14 |
| `token:mint` | yes (`--preset`, `--for-customer`, `--order-limit`, `--expires`) | | options brought level 2026-12-12 |
| `token:revoke` | yes | | yes, option names compared 2026-12-14 |
| `token:scopes` | yes | yes (`token-scopes`, ported 2026-12-12; `--format=json` for Joomla's `--json`) | ported 2026-12-12 |
| `uploads:sweep` | yes | yes (`uploads-sweep`, ported 2026-12-12) | ported 2026-12-12 |
| `webhooks:deliver` | yes | yes (`webhooks-deliver`, ported 2026-12-12) | ported 2026-12-12 |
| `agentlog:prune` | yes (`AgentLogPruneCommand`, 2026-12-12; core: `ConfigboxCliHelper::pruneAgentLog()`) | yes (`agentlog-prune`, 2026-12-12) | ported 2026-12-12 |
| `agentlog:link` | yes (`AgentLogLinkCommand`, 2026-12-13; core: `ConfigboxCliHelper::linkAgentLog()`) | | Magento ported 2026-12-13 |
| `licence:status`, `licence:refresh`, `licence:dev-install` | yes | | ported 2026-12-14 |
| `recommendations:remind` | yes | | ported 2026-12-14 |
| `sampledata:seed`, `secrets:rotate` | yes | | yes, option names compared 2026-12-14 |
| `agentpay:refund` | yes | | not applicable: agents cannot pay by card on Magento |
| `groups:backfill` | yes | | not applicable: a Magento customer has one customer group, which decides prices, so CBX does not set groups there |
| `docs:reference` | yes | not applicable | not applicable: the pages are generated and committed from Joomla |

Known facts recorded here (from the Magento trial described in `e2e-adapter.md` and from the
WordPress session's report; neither was re-checked from this site):

- **WordPress lacks eight commands:** `uploads-sweep`, `materials-verify`, `materials-sync`,
  `webhooks-deliver`, `engine-status`, `client-create`, `punchout-account`, `token-scopes`
  (WordPress names them `wp configbox <name>`).
- **Magento ported the same eight on 2026-12-12** (cbx-magento module commit 67521f4) and brought
  `token:mint` level with Joomla's options; before that its `token:mint` had no `--preset`,
  `--for-customer` or `--order-limit` and spoke the old read/write scopes.
- **WordPress, checked 2026-12-12** against `wp help configbox <name>` on the cbx-wordpress dev site:
  all 33, options level with Joomla's. WP-CLI's own rules make three differences: a repeatable
  option is one comma-separated value (`--scope=a,b`), the acting user of `run-task` is `--cb-user`,
  and `--json` is spelled `--format=json`. WordPress also has `search-index` (the host's site search,
  see `com_configbox_site_search.md` §6), which no other host needs.
- The other rows are empty because nobody has diffed option by option yet. Having the command is
  not parity: the `token:mint` case shows the options and the vocabulary have to match too.

### 4.2 MCP tools

One row per group; a platform that differs inside a group names the tools.

WordPress checked 2026-12-12: `tools/list` over stdio gives the same 33 back-office tools as Joomla; the
storefront groups are run by the shared suite (`app/tests/e2e-shared`), green on WordPress.

| Tools | Joomla | WordPress | Magento |
|---|---|---|---|
| Back-office: entity tools (6) | yes | yes (33 tools over stdio, same set) | |
| Back-office: authoring: describe, rules, calculations, verify, attach image, search (8) | yes | yes | |
| Back-office: product transfer, deep delete, snapshots (6) | yes | yes | |
| Back-office: materials (2) | yes | yes | |
| Back-office: install and customization (2) | yes | yes | |
| Back-office: operations: cache, migrations, charset, strings, system var (6) | yes | yes | |
| Back-office: orders and payments (`cbx_set_order_status`, `cbx_poll_payments`) | yes | yes | expected `n/a because the host owns orders and payment` |
| Back-office: conversations (`cbx_analyze_conversations`) | yes | yes | |
| Storefront: browse (5) | yes | yes (shared suite) | |
| Storefront: configure (8, incl. specification tools) | yes | yes (shared suite) | |
| Storefront: cart (8) | yes | yes (shared suite) | to be decided |
| Storefront: `cbx_shop_reorder` | yes | yes (shared suite) | expected `n/a because the host owns orders` |
| Storefront: quoting and buying (12) | yes (Commerce 2 on) | yes (Commerce 2 on `eval` on the dev site) | expected `n/a because the host owns checkout` |
| Storefront: sales-partner tools (4) | yes (partners on) | yes (Commerce 2 on) | expected `n/a because the host owns checkout` |
| Transport: stdio (`configbox:mcp`) | yes | yes (`wp configbox mcp`) | |
| Transport: HTTP (`POST /cbx-api/mcp`) | yes | yes (shared suite) | yes (the transport spec ran there, see `e2e-adapter.md`) |
| OAuth 2.1 for customers' assistants (`/cbx-api/oauth/*`) | yes | yes (discovery at the site root needs the nginx `/.well-known/` exemption) | |

## Open questions

1. **Where should help text live?** Moving it into the component makes one text serve three
   platforms, but each console framework (Symfony Console on Joomla and Magento, WP-CLI on WordPress)
   renders help differently. Is a shared definition plus three renderers acceptable?
2. **Is a missing spec for a command a gap to close on Joomla first, or in the shared suite?** Ten
   commands have no spec. Writing them straight into `e2e-shared` (through `platform.cli()`) would
   prove parity on all three at once.
3. **`chatadvisor:analyze`:** does the command prune the journal to its retention setting like the
   MCP operation says it does? Not determined from the help text; the code was not traced.
4. **Storefront cart tools on Magento:** does `cbx_shop_add_to_cart` end in the Magento cart, stay
   in ConfigBox's cart, or is the cart group withheld there? Until that is decided the cart rows
   cannot be filled in for Magento.
5. **`client:create` and `punchout:account` without Commerce 2:** both commands exist on Magento
   since the port. Are machine clients and PunchOut accounts meaningful where the host owns checkout,
   or should the commands say so and refuse?
6. **Tool counts as a contract:** `api/mcp-http-transport.spec.ts` pins "exactly 6 tools" for the
   fulfilment preset and "exactly seven tools carry the destructive annotation". A platform without ConfigBox orders will
   differ. Should those counts be computed from the registry instead of typed into the spec?
