# com_configbox — MCP server

CBX can expose itself to an AI assistant over the **Model Context Protocol (MCP)**, so the
assistant can work with the catalog through real, typed tools instead of being told about it in prose.

> **Every tool, parameter by parameter:** the generated [reference of the back-office tools](reference/mcp/README.md)
> lists each tool's input, output, scope and an example. This page explains how the server works.

> **Scope today:** describe / list / get over every registered entity; create / update / delete over
> the catalog-authoring entities (`catalog:write`) and the store-running ones — settings, tax,
> shipping, payment, geography (`store:write`), customers, addresses, reviews (`customers:write`);
> rules, calculations and product transfer; nine admin **operations** that have no record to write,
> each its own tool (cache, migrations, charset, orphaned strings, system vars, order status, the
> payment poll sweep, the conversation analysis sweep); and
> introspection of the install and of its **customization layer**. Writes go straight to
> the live store: **no staging and no undo**. There IS a permission check — see §1 — and it is the
> same one on both transports.
>
> **Everything above is the back office.** Shopping *as a customer* — browsing, configuring, adding
> to a cart — is a separate toolset on the `storefront` scope area, reached over HTTP with a token
> bound to one customer, and its scopes deliberately never mix with the back-office ones (a
> back-office token never sees its tools, and it never sees theirs — the isolation is bidirectional
> and enforced at mint). It arrived in 3.8.18 and has its own reference:
> **[the storefront MCP server](com_configbox_storefront_mcp.md)**. The same ground without MCP is the
> [runtime API](com_configbox_runtime_api.md).
>
> **Two transports, one server:** stdio (`configbox:mcp`, trust = shell access) and
> `POST /cbx-api/mcp` (bearer token, scopes decide what it may do). Both call the same
> `handleMessage()` over the same tool registry, so they cannot drift.

All paths below are relative to the component root (`components/com_configbox/` on Joomla).

> **The picture first:** `com_configbox_ai_surface.html` — open it in a browser — walks the same
> ground with diagrams: what MCP is, how a conversation runs, the two transports converging, the
> scope grid and the tools by area. This page is the reference behind it.

```mermaid
flowchart LR
  subgraph HOST["Host application (Claude Code, Claude Desktop, an IDE)"]
    CLIENT["MCP client\none per server"]
  end
  subgraph SERVER["ConfigBox MCP server — helpers/mcp.php"]
    GATE["scope gate\none table decides"] --> TOOLS["the cbx_* tools\nreference/mcp"]
  end
  CLIENT <-- "JSON-RPC 2.0\nstdio or HTTP" --> GATE
  TOOLS -- "PHP calls" --> MODELS["Kenedo models\nvalidation · MySQL"]
```

The model never touches the database. It asks the client; the client sends a message; the server
runs ordinary ConfigBox code — the same models the admin forms use, with the same validation — and
the scope gate sits between the message and the work.

---

## 1. Running it

The server speaks MCP's **stdio** transport: newline-delimited JSON-RPC 2.0 on stdin/stdout, running
until the client closes stdin. You normally register it with a client rather than running it by hand.

Whatever the transport, a conversation has the same three beats — and the second one is where the
credential shows: **the tool list a caller receives depends on the scopes it presented**, so one
server is a read-only catalog browser to one token and an operations console to another.

```mermaid
sequenceDiagram
  participant C as MCP client
  participant S as ConfigBox server
  C->>S: initialize
  S-->>C: protocol version · capabilities · instructions (names the scopes this connection holds)
  C->>S: tools/list
  S-->>C: only the tools the scopes allow — with annotations
  C->>S: tools/call { name, arguments }
  S-->>C: result — or isError:true, which the model can correct and retry
```

**It must run under the site's own PHP**, not just any PHP on your machine — the same environment a
web request or a `configbox:*` command gets. CBX's core is ionCube-encoded and the database host
is usually only resolvable from inside the application environment, so a stray host PHP fails on one
or both. On a containerised dev setup that means invoking through the container:

```
# Claude Code, local DDEV dev site (the container has the ionCube loader and can reach the DB).
# --read-only is the safe default; drop it when you want the assistant authoring.
claude mcp add configbox -- ddev exec php docroot/cli/joomla.php configbox:mcp --read-only

# A server / non-containerised install, where the system PHP is the site's PHP
claude mcp add configbox -- php /path/to/site/cli/joomla.php configbox:mcp --read-only
```

Per host platform:

| Host | Command |
|---|---|
| Joomla | `php cli/joomla.php configbox:mcp` |
| WordPress | `wp configbox mcp` *(wrapper not written yet)* |
| Magento 2 | `bin/magento configbox:mcp` *(wrapper not written yet)* |

Wrap whichever of these applies the way you would any other CLI command on that install — with
`ddev exec`, `docker compose exec -T`, or nothing at all.

### Over HTTP, for a remote client

`POST /cbx-api/mcp` speaks the same protocol to a client that is not on this machine. It needs a
bearer token, and the token's scopes are what the connection may do:

```bash
# Mint one. Grant only what the client actually needs.
php cli/joomla.php configbox:token:mint "assistant" --preset=author

curl -X POST https://example.com/cbx-api/mcp \
  -H "Authorization: Bearer cbx_1_..." \
  -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

**It is the same server.** The endpoint decodes the body and calls
`ConfigboxMcpHelper::handleMessage()` — the same call the stdio loop makes, for the same message,
through the same dispatcher and the same tool registry. There is no second protocol implementation
and no second set of schemas, so the two transports cannot drift: a tool added for one is present in
the other before anybody writes a line of transport code. Only three things are transport-specific,
and they are all in the controller: authenticating the token and handing its scopes to the tool layer,
answering **bare** JSON-RPC rather than the cbx-api envelope (the same exception the OpenAPI and JSON
Schema endpoints take — the document *is* the resource), and `202` for a notification.

```mermaid
flowchart TB
  STDIO["stdio — configbox:mcp\ntrust = shell access\ngrant = every scope, or --scope / --preset"]
  HTTP["POST /cbx-api/mcp\ntrust = bearer token\ngrant = the token's scopes"]
  STDIO --> HM
  HTTP --> HM
  HM["handleMessage()\nthe same call from both doors"] --> ET["executeTool()\none registry, one dispatcher"]
  TABLE["getToolScopes()\nthe one table: area:level per tool"]
  TABLE -. "filters tools/list" .-> HM
  TABLE -. "enforces tools/call" .-> ET
  ET --> M["Kenedo models · validation · MySQL"]
```

Only three things differ between the doors, and all three live in the HTTP controller: who is
calling, answering bare JSON-RPC instead of the REST envelope, and `202` for a notification. A test
pulls `tools/list` from both transports and compares them as data, so a tool added for one and
forgotten for the other fails there rather than in a client months later.

`GET` answers `405`: this server sends nothing the client did not ask for, and MCP's streamable-HTTP
transport allows exactly that from a server offering no stream. On a multilingual site an unprefixed
`GET` is first redirected to the language-prefixed URL; **POST the language-prefixed URL directly**
(`/en/cbx-api/mcp`) if your client does not preserve the body across a 301.

Options:

| Option | Effect |
|---|---|
| `--read-only` | Narrow the grant to every read scope — withhold create/update/delete entirely. Shorthand for `--scope` with every `<area>:read`. Recommended unless you specifically want the assistant authoring. |
| `--scope` | Narrow the grant to the named `<area>:level` scopes (`catalog:write`, `orders:read`, …; repeat for several). Combines with `--preset`. Defaults to every scope, because a stdio caller already has shell access — this is a self-imposed limit, not a credential check. |
| `--preset` | A named scope set — `author`, `fulfilment`, `production`, `insights`, `improve`, `operator`, `everything` — expanded when the server starts and combined with `--scope`. No preset includes `code:write`. |
| `--in-process` | Run tool calls in the server process instead of spawning a worker per call. Much faster, but loses the isolation §5 explains. For debugging, and for the test suite's long-lived client. |
| `--call` | Internal. Runs one tool call read as JSON from stdin and exits — this is what the server spawns per call. Not for direct use. |

**Access control: one scope model, both transports.** Every tool names the scope it needs in one
table — `ConfigboxMcpHelper::getToolScopes()` — and that table is the whole authorization model.
`tools/list` filters by it and `executeTool()` enforces it, so a tool withheld from the listing is
also refused when a client calls it by name anyway. Listing is a hint a client may ignore; the check
that matters is the one next to the work. A tool missing from the table fails closed and says so.

Every `tools/call` also writes one audit line — the tool name, the caller (a token's id and name over
HTTP, or `stdio`), and the granted scopes, **never the arguments** (those can carry a customer's
address) — to the `authorization` KLog category (`configbox_authorization.log`), the same category
every other who-was-allowed-what decision logs to.

The vocabulary is the **bearer token's**, not a second one — `<area>:<level>`, the same areas and
levels. The full reference — every entity's area, the presets, refusals on both surfaces, the legacy
migration — is `com_configbox_api_tokens_and_scopes.md`; `configbox:token:scopes` prints it from the
running code. The short form:

| Area | Holds | Grantable levels |
|---|---|---|
| `catalog` | Products, pages, questions, answers, lists, detail panes, media gallery items, examples, rules, formula and matrix calculations. | read, write |
| `store` | Settings, store identity, currencies, tax classes, shipping, payment methods, notifications, geography. | write only — every token already reads it, see the floor below |
| `customers` | Customer records, addresses, reviews, parties. | read, write |
| `orders` | Sales orders, quotes, their lines and tax rates, payments. | read, write |
| `conversations` | Advisor conversations, turns, events, recommendations, outreaches. | read, write |
| `code` | PHP the engine evaluates: code calculations, and transfer packages that carry them. | write only — reading a code calculation is reading the catalog |
| `system` | The install itself: migrations, charset, system variables, orphaned strings. | read, write |

Twelve scopes are grantable in total. Four rules are the whole model:

1. **Within an area, write implies read.** `catalog:write` can describe, list and get the catalog
   the same as `catalog:read` — a token minted to author products can always read what it authors.
2. **Across areas, nothing implies anything.** Seven independent switches, because the boundary that
   matters runs by what a token *touches*, not by what it *does*: a catalog importer must not refund
   an order, and an operations assistant must not touch the catalog, however "write" both are. A
   wrong product title is a typo someone fixes; a wrong order total is a refund that already went out.
3. **`store:read` is the floor.** Every token carries it, ungranted and unrevokable — it is not a
   scope `configbox:token:mint` accepts. Currencies, tax classes, shipping methods, countries: this
   is the vocabulary every other area is expressed in, and a token that could not read it could not
   make sense of a price, a product or an address. The floor is safe only because credential-bearing
   fields (a payment provider's secret, the licence key) are `apiSensitive` and never returned.
4. **`code:write` is never enough on its own.** Writing a code calculation's PHP needs
   `catalog:write` AND `code:write`; so does importing a package that would put PHP on the server it
   is **not already running**. That last qualifier is load-bearing: an `exact`-mode import whose code
   calculations are byte-identical to the ones already stored under those ids installs nothing, and
   asking for `code:write` there would close the way back on exactly the products where a mistake
   costs most — the authoring assistant takes its safety copies under `catalog:write`. A package whose
   code differs, and every `new`-ids import (fresh rows, expressions rewritten to match), still needs
   the scope. `cbx_check_product_package` reports both answers before anything is written:
   `carriesCode` (what the package holds) and `installsCode` (whether importing it in THIS mode would
   install any of it), with the scopes still needed in `needsScopes`.

Five presets bundle common grants for `configbox:token:mint --preset` and `configbox:mcp --preset`:
`author` (`catalog:write`), `fulfilment` (`orders:write` + `customers:read`), `insights`
(`catalog:read` + `conversations:read`), `operator` (`store:write` + `system:write`), `everything`
(every area but code and access, at write). **No preset includes `code:write`** — permission to run PHP on the
server is always spelled out by hand, so it never rides in silently on a convenience. Nor `access:write`
(making credentials), for the same reason.

So `orders:write,customers:read` is a real grant — a fulfilment assistant. Orders are frozen
checkout snapshots, so no order entity is writable through the generic tools; what `orders:write`
opens is what moves an order's real-world state — `cbx_set_order_status`, `cbx_poll_payments` and
the Payments screen's manual actions `cbx_change_payment` (with `cbx_list_payments` to read) — plus
`cbx_clear_cache`, which any write scope opens. The generic
writers — whose entity enum would come out empty — are withheld from that token's list entirely
rather than advertised as usable on nothing. A token holding only `catalog:write` gets
`cbx_update_entity` with only catalog entities in its enum, and can already read them, by rule 1.
Neither is a degraded version of a bigger grant; they are different jobs.

Authorization is checked at **two levels** wherever both apply: the tool's scope, and then the
*entity's own area*. The generic entity writers need **any** write-capable scope to exist at all (a
write scope in any area), and then the entity's area decides — `product` (catalog) needs
`catalog:write`, `tax-class` (store) needs `store:write`. That split is what lets one tool serve
every area without one grant leaking into another. Schemas are grant-aware too, so the entity enum a
caller is handed never invites a call that would be refused.

**Where the credential comes from depends on the transport, and only that.**

- **stdio** grants everything by default, because its trust boundary is *shell access to the site*,
  identical to every other `configbox:*` command. Anyone who can start the server could already run
  `configbox:run-task`, read the database or edit the files, so a credential prompt in front of it
  would be theatre. `--read-only` narrows it to every read scope.
- **HTTP** authenticates a bearer token (`ConfigboxApiTokenHelper`, the same one the REST surface
  uses) and hands *that token's* scopes to the tool layer as the grant for the request. An HTTP
  caller can only ever hold what its token was minted with.

**One thing scopes do not cover: a filesystem path.** The product-transfer tools take one — `path` to
import, `out` to export — and a path never reaches a model, so no entity whitelist constrains it.
That is harmless on stdio, where the caller could write the file itself anyway. It is not harmless
from a bearer token, so **over HTTP both arguments must be a plain file name** and resolve inside the
install's product-transfer directory. A bare name is demanded rather than a path sanitised because
sanitising is a losing game — `..`, symlinks, encoded separators and absolute paths each need their
own rule — whereas a basename has none of those shapes to begin with.

What also stands between a mistake and the live store: the entity whitelist, one id per delete (no
bulk form), the model's own validation, and its `canDelete()` checks — so a delete refused for being
referenced says what references it ("Could not delete product list, because it contains products").

### Scope permits; annotation asks

```mermaid
flowchart LR
  MODEL["Model\nproposes a call"] --> HOSTGATE
  subgraph HOSTGATE["Host gate — «should we?»"]
    H1["reads destructiveHint"] --> H2["asks the person"]
  end
  HOSTGATE -- "tools/call" --> SERVERGATE
  subgraph SERVERGATE["Server gate — «may it?»"]
    S1["the token's scope"] --> S2["then the entity's area"]
  end
  SERVERGATE --> RUN["runs"]
```

Two gates, two questions. The host asks whether a destructive call *should* happen — a judgement
about this moment, made by a person. The server asks whether this token *may* make it at all — a
policy, set when the token was minted. Neither can do the other's job.

A scope and an MCP tool annotation answer different questions. The scope says whether **this token**
may call the tool at all — policy, decided once, at mint time. The annotation says whether **this
call** is the kind a person should look at before it runs — judgement, made in the moment by whatever
host is holding the conversation. `ConfigboxMcpHelper::getToolAnnotations()` gives every tool the
protocol's standard hints — `readOnlyHint`, `destructiveHint`, `idempotentHint`, `openWorldHint` —
generated from the same per-tool tables `getToolScopes()` reads, so a tool cannot carry one without
the other.

`openWorldHint` is `false` on nearly everything here, because nearly everything acts on this install
alone. **Exactly nine tools carry it:** `cbx_poll_payments` asks a payment provider;
`cbx_analyze_conversations` and `cbx_fold_in_conversations` ask the AI vendor;
`cbx_change_commerce_record`, `cbx_change_recommendation`, `cbx_outreach_email` and
`cbx_change_payment` e-mail people, fire the store's webhooks or post to the Insights Hub;
`cbx_run_part_source` reaches the store's ERP or feed; `cbx_fix_store_issue` asks the licence server
and runs scheduled jobs. Their outcome depends on a system nobody here controls and a retry is not
free, which is precisely what the hint is for — a host that pauses before an open-world call should
be pausing on those and on nothing else. A test asserts the set
by name, because the "every tool has all four keys" test passes just as happily on a hint that is
wrong.

**This is also why there is no `delete` scope.** The instinct is obvious: a delete is scarier than an
update, so surely it needs its own permission. It was tried and rejected: a scope and an annotation
would then be doing the same job with different failure modes — a delete-scoped token still lets a
model delete unattended, and a client that ignores `destructiveHint` (annotations are hints, not
enforcement) would be no safer for the extra scope. Scopes stay coarse — a full CRUD grant per area —
and the annotation is what lets a *host* insert a person before a `destructiveHint: true` call, which
is a better fit for "should someone confirm this" than a permission bit ever was.

---

## 2. The tools

Every tool below also carries MCP's standard annotations (`readOnlyHint`, `destructiveHint`,
`idempotentHint`, `openWorldHint`) — see "Scope permits; annotation asks" in §1 for what they mean and
why they exist alongside, not instead of, the scope column.

| Tool | Arguments | Returns |
|---|---|---|
| `cbx_describe_entity` | `entity` | The entity's fields and JSON types, which are required, which are read-only, the admin listing columns, the available filter names, the active languages, the entity's scope **area** and its `read`/`write` scopes, and — named explicitly — the fields this server *cannot* represent yet. |
| `cbx_list_entities` | `entity`, `filters?`, `limit?`, `offset?`, `language?` | The admin listing columns for matching records, plus the unfiltered `total` for paging. Capped at 200 rows. |
| `cbx_get_entity` | `entity`, `id`, `language?` | One full record. |
| `cbx_create_entity` | `entity`, `fields` | The new record and its id. Rejected, with the model's own messages, if the data is invalid. |
| `cbx_update_entity` | `entity`, `id`, `fields` | The updated record. **Send only the fields you want changed** — everything else keeps its value. |
| `cbx_delete_entity` | `entity`, `id` | Confirmation. One id per call; refused with an explanation if other records reference it. |
| `cbx_delete_product_deep` | `id`, `dry_run?` | A product AND its whole graph — pages, questions, answers, detail panes, media gallery items, examples, its own calculations, their translations and files, plus any child list a customization has added to the product form (`'deleteWithParent' => false` on that property keeps it out). Refused if anything OUTSIDE the product still needs one of those records; a calculation belonging to no product, or used by another one, is left alone. Separate from `cbx_delete_entity` on purpose: that one is refused the moment anything references the record, so a product can never be destroyed by a call that looked routine. No undo — `dry_run` reports the same plan and blockers and changes nothing. |
| `cbx_describe_rules` | `product_id` | Everything needed to write a conditional rule for that product: the vocabulary and its JSON Schema, the operators, worked examples, and every question and answer **with ids and titles**. |
| `cbx_describe_calculations` | `product_id` | The three calculation types, the term vocabulary and which term types this install has, the function registry with parameter counts, the matrix lookup modes, worked examples, and the product's questions and calculations **with ids and titles**. |
| `cbx_search_products` | `query`, `limit`?, `include_unpublished`? (default true), `language`? | Products ranked by the store's catalog search (Smart Search on Joomla, built-in scorer otherwise) across all languages, then unpublished ones matching by title or SKU. `{id, title, sku, published, score, matchedBy}`. |
| `cbx_get_calculation` | `calculation_id` | One calculation, parent and body, in the form `cbx_set_calculation` accepts. |
| `cbx_set_calculation` | `calculation_id`, one of `formula` / `matrix` / `code` | Replaces the body. A **write** — withheld under `--read-only`. |
| `cbx_verify_product` | `product_id`, `selections?` | **Whether the product you just authored actually works.** Configures a scratch cart position of its own — a throwaway customer, deleted afterwards, so nothing of the caller's is touched — and reports which questions are reachable and which a rule hides, what can still be selected, what every calculation evaluates to, the price, and a list of findings graded blocker / warning / note. Read (`catalog:read`), so a read-only connection can audit a catalog it may not touch. See §3f. |
| `cbx_export_product` | `product_ids`, `out?` | Writes a transfer package and reports its path, size and what is **not** in it. A **write** — it puts a copy of the catalogue on disk — so it is withheld under `--read-only`. |
| `cbx_check_product_package` | `path`, `mode?`, `new_ids?` | What importing that package would do: the findings graded blocker / warning / notice, the warning kinds, whether it can proceed, and a `nextStep` sentence. Changes nothing, and stays available under `--read-only`. |
| `cbx_import_product_package` | `path`, `mode?`, `new_ids?`, `acknowledge_warnings?`, `keep_hidden?` | Imports it — see §3d, which is the part that matters. A **write**. With `keep_hidden` (from CBX 4.1.0) it stays hidden until it is released in the [storefront builder](com_configbox_storefront_builder.md#6-hidden-imports). |
| `cbx_describe_install` | — | What this install IS: version, host platform, active languages, both migration tracks, table charset conformance, orphaned translation rows, system variables, and whether it is customized. Read. Call it before proposing an operation, so the proposal is about *this* install. |
| `cbx_describe_customization` | — | The customization layer across every seam — see §3e. Read (needs `catalog:read`). Call it **early**. |
| `cbx_attach_image` | `entity`, `id` or `fields`, `field`, `url` | Puts an image on a record from a URL — a product's picture, an answer's option or picker image, any field of type image. The server fetches it and stores it exactly as an administrator's upload would be, resizes included, so it also **replaces and deletes** whatever the field held. Write; needs the entity's own area at write level. **The URL is the security surface, not the image** — see §3g. |
| `cbx_describe_authoring` | — | The build order with the real parent field, the required and translatable fields per level, and the traps that fail silently. Read (needs `catalog:read`). One call in place of the five or six `cbx_describe_entity` calls a build otherwise opens with — generated from the same property definitions, so it cannot drift from what a write accepts. |
| `cbx_list_product_snapshots` | `product_id` | The automatic safety copies that exist for a product, newest first — the ones the back-office authoring assistant takes before it changes a product that already exists. A package a human exported by hand is never among them. Read (needs `catalog:read`). |
| `cbx_restore_product_snapshot` | `product_id`, `snapshot`, `acknowledge_warnings` | Puts one back by delegating to `cbx_import_product_package` in `exact` mode — so it **prunes**: every page, question and answer created since that snapshot is deleted, and saved cart rows go with any question that does. Destructive; needs `catalog:write`. A named snapshot that does not exist is an error, never a quiet fallback to the newest. |
| `cbx_clear_cache` | — | Drops the catalog, assignment and rendered-string caches; the next request rebuilds lazily. Idempotent. Needs **any** write scope — belongs to whoever just wrote something, not to `system`. |
| `cbx_apply_migrations` | `clear_failed_flag?` | Runs every pending ConfigBox migration, core and customization; reports which ran. Idempotent. Needs `system:write`. |
| `cbx_unblock_migrations` | `set_version?`, `track?` | Clears the failed-migration freeze and, if `set_version` is given, moves that track's version pointer so every script at or below it counts as applied **without running** — the same loaded gun as the CLI's `--skip-version`. Needs `system:write`. |
| `cbx_convert_charset` | — | Converts every non-conforming table to `utf8mb4`/`utf8mb4_unicode_ci`. Idempotent; does nothing if `cbx_describe_install` already reports every table conforming. Needs `system:write`. |
| `cbx_purge_orphaned_strings` | — | Deletes `configbox_strings` rows whose owning record no longer exists; reports how many per type. Needs `system:write`. |
| `cbx_set_system_var` | `key`, `value` | Sets one internal bookkeeping variable (a version pointer, a flag) — **not** a store setting; write `settings` with `cbx_update_entity` for that. Needs `system:write`. |
| `cbx_set_order_status` | `order_id`, `status` | Sets the status of an order of the **older checkout** (`#__cbcheckout_*`, the back office's *Orders* under *Legacy checkout*) through the order model, so status rules and any side effects still run. Refuses an unknown `order_id` by name rather than reporting a silent success. **Not** for a Commerce order — the `sales-order` entity is another table with other ids; its status changes through `cbx_change_commerce_record` (type `order`). Until December 2026 the description pointed at `sales-order` ids while the code wrote legacy orders. Needs `orders:write`. |
| `cbx_poll_payments` | `minutes?`, `limit?` | Re-asks every pollable provider about the payments still pending here — the recovery for a customer who never came back from the provider, or a webhook that never arrived. Amounts are verified and every outcome lands on the payment's timeline, exactly as a webhook's would. Reports `polledCount` and `changedCount` separately, because "12 polled" and "3 settled" are different news. Idempotent. Needs `orders:write`. |
| `cbx_analyze_conversations` | `idle_minutes?`, `max?`, `source?` (`both`, `human`, `agent`) | Writes the lessons-learned review for chat conversations that have gone quiet — what the visitor wanted, where the catalogue could not answer — which is what the Insights report reads. Prunes the journal to its retention setting first. One API call per conversation on the store's own key, so `max` is a budget. Reports `configured` and `autoAnalyze` alongside the results, so "nothing was due" cannot be confused with "the feature is off". Needs `conversations:write`. |
| `cbx_list_punchout_accounts` | `only_on?` | The PunchOut accounts: id, protocol, identity, the customer, on/off, last use, the system access it belongs to. Never a secret. Read-only. Needs `access:read`. |
| `cbx_create_punchout_account` | `customer_id`, `protocol` (`oci`, `cxml`), `identity`, `title?` | Sets up an account for one customer - `ConfigboxPunchoutHelper::createAccount()`, what the back office's *New PunchOut account* and `configbox:punchout:account` run. The answer carries `secret` **once** and `handOff` (address, sign-in fields). Needs `access:write` **and** `customers:write` - the account shops as that customer. |
| `cbx_new_punchout_secret` | `account_id`, `overlap_hours?` (0-168) | A new secret, once; the old one keeps working for the overlap. Refused for an account of a system access (the customer re-keys that one). Destructive. Needs `access:write` and `customers:write`. |
| `cbx_revoke_punchout_account` | `account_id` | Turns the account off for good; refused for an account of a system access (ended under System accesses, so the customer is told). Destructive. Needs `access:write`. |
| `cbx_list_api_keys` | `status?` (`active`, `expired`, `revoked`, `all`) | The store's API keys as the back office lists them: scopes, status, expiry, last use, the customer a key acts as, `madeVia`. Never a key. Read-only. Needs `access:read`. |
| `cbx_create_api_key` | `name`, `scopes?`, `preset?`, `expires?`, `customer_id?`, `order_limit?` | `ConfigboxApiTokenHelper::mint()`, like the back office and `configbox:token:mint`. **No key wider than its maker:** every scope asked for must be one this connection holds itself; a key acting as a customer (storefront/account/partner scopes) also needs `customers:write`. The answer carries `token` **once**; the key is recorded as made by `agent`. Needs `access:write`. |
| `cbx_describe_backoffice` | `screen?` | The back office as a map — every screen, what it is for, its place in the menu, the admin guide article that explains it and the entity its records are; with `screen`, the groups of its form with their fields (the names `cbx_backoffice_link` takes). See §3h. Read; any back-office read scope. |
| `cbx_backoffice_link` | `screen`, `id?`, `open?`, `focus?`, `article?` | An absolute link into the back office: a screen, a record in its edit form, named groups unfolded, one field pointed at. Answers `url`, `label` (the record's title where it has one) and a ready `markdown` link. Refuses an unknown screen, group or field with the names that exist. Read; any back-office read scope. |
| `cbx_search_docs` | `query`, `collection?`, `limit?` | The documentation that ships with this install — admin guide, features, functional and technical reference, customer and customization guides — ranked, with an excerpt and the name `cbx_read_doc` takes. Never `docs/internal`. Read; any back-office read scope. |
| `cbx_read_doc` | `doc`, `offset?` | One document as Markdown, in parts of 40 000 characters (`nextOffset`); an admin guide article also answers with its address in the back office's own help. Read. |
| `cbx_list_docs` | `collection?` | The collections and what each is for; with `collection`, every document's name, title and description. Read. |
| `cbx_describe_commerce` | `type?` | The Commerce record types of the REST API's commerce resources (`ConfigboxApiResources`) — quotes, orders, payments, companies, parties, addresses, requests, invitations, territories, rates, regional managers, PunchOut accounts — with their filters, writable fields and **actions** with arguments. Read. |
| `cbx_list_commerce_records` | `type`, `filters?`, `limit?`, `offset?` | Records of one type, newest first, whole (a quote with its lines and totals) — the REST listing. Needs the type's area at read level (`orders:read` for a quote). |
| `cbx_get_commerce_record` | `type`, `id` | One record, whole. Needs the type's area at read level. |
| `cbx_change_commerce_record` | `type`, `change`, `id?`, `arguments?` | `create`, `update`, `delete` or one of the type's actions — `ConfigboxApiResourceActions::run()`, the call the REST endpoint makes, which runs the service the back-office screen runs. E-mails and webhooks go out as they would from the screen. Destructive, open-world. Needs the type's area at write level. |
| `cbx_get_insights` | `days?`, `source?` | What the conversations showed, as on the Recommendations screen: the assistant's 30-day periods (cart, refusal, stuck, error rates) and satisfaction, the backlog's movement, the demand ledger (`ConfigboxModelChatConversations::getDemandLedger()`, which the screen now calls too) and the vendor relay's state. Needs `conversations:read`. |
| `cbx_list_conversations` | `filters?`, `limit?`, `offset?` | The conversations (`getJournalList()`): who, which product, turns, refusals, wishes, errors, cart, analysed - with the sums over the filter. Needs `conversations:read`. |
| `cbx_get_conversation` | `id` or `reference` | One conversation turn by turn with what the assistant noted in each, and its analysis. Needs `conversations:read`. |
| `cbx_fold_in_conversations` | `max?` | `ConfigboxChatReconcilerHelper::reconcile()`: analyses new conversations and opens or attaches recommendations, as the screen's button does. Calls the AI vendor (costs). Open-world. Needs `conversations:write`. |
| `cbx_describe_recommendations` | — | The statuses and what they mean, the groups with who receives each, the routing (supervised or direct, supervisor, vendor reviewer, the settings that change it) and what the caller may do. Needs `conversations:read`. |
| `cbx_find_people` | `query`, `limit?` | Accounts by name or e-mail as the people picker finds them (`ConfigboxBackOfficeAccounts::searchAccounts()` - on Joomla that is every site account, customers included), for a hand-out. Needs `conversations:read`, not any back-office scope, for that reason. |
| `cbx_list_recommendations` | `status?`, `audience?`, `assignee?`, `overdue?`, `vendor_pending?`, `source?`, `limit?`, `offset?` | `ConfigboxRecommendationWorkflow::getList()`, so the caller sees what the screen would show them. Needs `conversations:read`. |
| `cbx_get_recommendation` | `id` | One recommendation with its evidence (quotes unless redacted), notes, history, vendor state and what the caller may do with it. Needs `conversations:read`. |
| `cbx_change_recommendation` | `change`, `id?`, `arguments?` | `create`, `status`, `assign`, `deadline`, `note`, `vendor-revise`, `vendor-send`, `vendor-keep` - each the workflow call the screen makes, with its permission checks, history and e-mails. A status set here is recorded with source `agent`. `vendor-send` posts to the Insights Hub. Destructive, open-world. Needs `conversations:write`. |
| `cbx_outreach_email` | `action`, `stakeholder`, `subject?`, `body?`, `recommendation_ids?` | Compose, then send, the e-mail to a stakeholder group's contact about its recommendations (`ConfigboxChatOutreachHelper`). Open-world. Needs `conversations:write`. |
| `cbx_get_store_health` | — | Everything the dashboard warns about — critical issues, warnings, the setup checklist, the licence's notices, tips — each with a stable `key` and its `fix` (kind `here`, `tool`, `setting`, `host`, `server`, `developer`); the setup assistant's steps with what is open and the settings each asks for; the scheduled jobs (§3j). Needs `system:read`; the back office's assistant gets `legalAndTax` alone with `store:write`. |
| `cbx_fix_store_issue` | `key`, `action`, `arguments?` | `fix` an item whose fix is kind `here`, `run-job` once for the `scheduled-jobs` item, `ignore` / `unignore` a checklist item (only on the admin's request). Answers whether it is resolved. Open-world. Needs `system:write`. |
| `cbx_change_setup_step` | `action`, `step?`, `features?` | The setup assistant: choose the features, confirm or skip a step (a required step cannot be skipped; keys of earlier versions such as `groups` or `approvals` name the step that took them in), finish. Needs `store:write`. |
| `cbx_get_customer_fields` | — | Which customer fields each form (checkout, quotation, saveorder, profile) shows and requires. Needs `store:read` (every key). |
| `cbx_set_customer_fields` | `fields` | Changes only the switches named; required implies shown, hidden drops the requirement. Stores through `ConfigboxModelUserFields::store()`. Needs `store:write`. |
| `cbx_list_customer_webhooks` | `id?` | The webhooks customers set up for themselves (`ConfigboxCustomerWebhooks`), with deliveries for one. Needs `customers:read`. |
| `cbx_change_customer_webhook` | `id`, `action` | `pause` (the store's pause - the owner cannot undo it), `resume`, `delete`. Destructive. Needs `customers:write`. |
| `cbx_run_part_source` | `id`, `action`, `mode?` | `test` a part source's connection or `sync` it now (`ConfigboxPartSyncHelper::run()`, recorded as a `part-sync-run`). Open-world. Needs `materials:write`. |
| `cbx_list_agent_activity` | `period?`, `outcome?`, `tool?`, `actor?`, `connection?`, `subject?`, `q?`, `limit?`, `offset?` | The agent activity log as its screen lists it: one sentence per entry, with who, the connection, the outcome and why. Untrusted text. Needs `system:read`. |
| `cbx_list_payments` | `id?`, `order_id?`, `state?`, `limit?`, `offset?` | The checkout's payments; with `id`, one with its timeline. Needs `orders:read`. |
| `cbx_change_payment` | `payment_id`, `action`, `note?` | The Payments screen's manual actions: `settle`, `fail`, `note` — through the payment's state machine; settling sends the order's e-mails and webhooks. Destructive, open-world. Needs `orders:write`. |
| `cbx_revoke_api_key` | `key_id`, `reason?` | `ConfigboxApiTokenHelper::revokeAsStore()`, like the back office's *Revoke* and `configbox:token:revoke`: a system access's key ends the access. Destructive. Needs `access:write`. |

**The access area.** `access:read` / `access:write` (December 2026) cover the credentials themselves - API
keys and PunchOut accounts. The area is in **no preset**, so a key handed out before it existed does not
start minting keys; the stdio server's full grant and the back-office assistant at reach *Everything*
hold it. A secret is returned by the call that makes it and never again: the listings carry none, and
the agent activity log withholds `secret` and `token` fields (`ConfigboxAgentLogHelper::isWithheldKey()`).
The assistant is told in the tool description to show it once and not repeat it.

`entity` is not one set but three, and which you get depends on your scopes.

For the **read** tools it is every registered entity — the same registry the REST surface serves, so
anything `GET /cbx-api/v1/` lists can be described, listed and read here under the same name.

The **write** tools are curated, and split by area:

| Area | Entities |
|---|---|
| `catalog` | `product`, `page`, `question`, `answer`, `product-list`, `product-list-assignment`, `calculation` (the parent row only — its body goes through `cbx_set_calculation`), `product-detail-pane`, `product-media` (YouTube and embed items whole; pictures and video files are uploads the admin form carries), `example` |
| `store` | `settings`, `store`, `currency`, `tax-class`, `shipper`, `shipping-method`, `payment-method`, `salutation`, `notification`, `country`, `state`, `county`, `city`, `zone`, `customer-group` (since December 2026 - until then the model opted out of the entity API) |
| `customers` | `customer`, `address`, `review` |

Each write tool's enum is filtered by the **entity's own declared operations** as well as by your
grant, so an entity appears only under the tools that can actually act on it. `settings` and `store`
are the case that matters: they are singletons — one row, seeded at install, declaring
`list/read/update` — so they appear under `cbx_update_entity` and under neither `cbx_create_entity`
nor `cbx_delete_entity`.

**Some entities are readable and never writable**, whatever scopes you hold, and the reasons are
recorded next to the list in `getEntities()`:

- `order-line`, `order-line-config`, `order-tax-rate` and the `quote-*` triplet are **frozen checkout
  snapshots**. An order's totals were computed from its lines at checkout; editing one line does not
  recompute them, so the order silently stops adding up. A Commerce quote or order changes through
  its actions (`cbx_change_commerce_record`), an order of the older checkout through
  `cbx_set_order_status`.
- `payment` mirrors what a payment service provider reported. Writing one makes the ledger claim
  money moved when none did. A payment that looks stuck is settled by **asking the provider** —
  `cbx_poll_payments`, which verifies the amount. Where no provider can answer (a bank transfer seen
  on the account), the Payments screen's manual actions are `cbx_change_payment` — through the same
  state machine and onto the same timeline, never a raw row write (§3j).
- `calculation-code` and `calculation-matrix` are writable *already*, through `cbx_set_calculation`,
  which validates the body as a whole. Row-level CRUD validates rows and cannot validate that — and
  two ways to write one thing is the drift this surface exists to avoid.
- `chat-*` is advisor telemetry, written by the advisor as it runs. There is no authoring story for a
  conversation that already happened — the one thing that *does* get written back to it is its
  lessons-learned review, and that is `cbx_analyze_conversations`, which writes it from the
  transcript rather than from a caller's opinion. The **recommendations** made from conversations
  are work for people and change through `cbx_change_recommendation` (§3i), never as rows: the
  workflow checks who may, keeps the history and sends the e-mails a row write would skip.

Describe first, always: `cbx_describe_entity` → everything else. Field names are not guessable, and a
translatable field is the case worth knowing:

- **Reading**, translations come back as flat, underscore-separated keys — `title_en_GB`,
  `title_de_DE` — from a single record *and* from a list. That is the shared layer's doing, not
  MCP's, so HTTP and the CLI answer identically. (A brief interlude nested them under the field;
  flat won — see §5 of the API contract.)
- **Writing**, the same flat keys are accepted — exactly what an admin form posts.
  Where both arrive the flat value wins. Underscored tags, not dashed — `title_en_GB`, never
  `title-en-GB`.
- **Which languages exist is a property of the store.** `cbx_describe_entity` reports the live set;
  do not hard-code one.

Writes run the model's own pipeline — `prepareForStorage` → `validateData` → `store` — so a record
written through MCP is validated exactly like one saved from the admin form, and a rejection carries
the same wording an admin would see ("Field Title cannot be empty.").

---

## 3. Schemas are generated, not written

Every tool's field list comes from the model's own `getPropertyDefinitions()` — the same metadata the
mini-ORM already uses to build admin forms and listings. Nothing is hand-maintained, so the schemas
follow the models instead of drifting from them.

Two consequences worth knowing:

**Translatable fields expand per language.** `KenedoPropertyTranslatable` reads
`<property>_<tag_key>` off the request (`KenedoLanguageHelper::getTranslationKey()` — underscore
keys like `title_en_GB`), not a bare `<property>`. So a store with en-GB and de-DE
active describes `title` as two fields:

```json
"title_de_DE": { "type": "string", "description": "Title (de-DE)" },
"title_en_GB": { "type": "string", "description": "Title (en-GB)" }
```

A schema advertising a plain `title` would be describing a field that stores nothing.

**Unrepresentable fields are named, not hidden.** Of the thirty-odd Kenedo property types, the generator maps
the scalar ones (`string`, `number`, `boolean`, `published`, `ordering`, `datetime`, `id`, and
`dropdown`/`radio` — the latter two carrying their `enum` when the choice set is static). What is left
— `childentries`, `image`, `file`, `multiselect` — is reported under
`unsupportedFields` with its type, rather than emitting schemas that would misrepresent them.

**Some fields only apply on some hosts, and that is NOT the same as unsupported.** ConfigBox runs on
Joomla, WordPress, Magento 2 and standalone from one codebase and one set of migrations, so every
field exists everywhere — same column, same schema, writable through these tools wherever you are.
What varies is whether the host has the concept: a product's `baseprice` means nothing on Magento,
where the Magento product owns the price. Such a field is hidden in the admin form there, can never
be `required` there, and nothing reads it — but writing it still succeeds and the value round-trips.

`cbx_describe_entity` tells you twice: `x-configbox-platforms` lists the hosts the field applies to,
and the field's `description` says so in prose. If you are writing on Magento and a value seems to
have no effect, check that list before assuming a bug.

A few of those fields also start a **newly created** record at a different value on the host where
they do not apply — `x-configbox-platform-defaults` names it beside the schema's `default`. It only
bites if you **omit** the field on create; a value you send is the value you get, everywhere.

(Until 2026-08, describe advertised the union of all platforms while the write path accepted only
the running one — so on Magento `baseprice` was described and then refused. Both now derive from the
same shape, which is why the field is present everywhere rather than absent somewhere.)

Two types are neither scalar nor unsupported:

- **`rule`** gets a schema of its own, so rules are authored structurally. See §3b.
- **`join` and `calculation`** are REFERENCES: the stored value is another record's id, so they are
  described as integers, with the description naming the `cbx_list_entities` call that finds valid
  ids and noting that an optional one is cleared with `null` (never `0` — these are real foreign
  keys). Treating them as unsupported was a bug with teeth: a question's `page_id` and an answer's
  `question_id` are joins, so an assistant reading the description concluded it could not create
  either, while `cbx_create_entity` had been accepting them all along. A calculation's `product_id`
  is a join too, which made calculations uncreatable through the documented surface.

**`required` respects `appliesWhen`.** A field that applies only to one question type is not required
for the others, so only unconditionally-required fields are listed. Otherwise the schema instructed
callers to send `calendar_days_min` with a set of radio buttons.

Dropdowns whose choices are dynamic (`modelClass`/`modelMethod`-driven rather than a static map) stay
free strings, because their valid set is not knowable from the definition; the model validates them.

---

## 3b. Rules

A question or an answer can carry a conditional rule that decides whether it applies. Rules are the
thing that makes a configurator more than a form, so an assistant that cannot write them can build a
catalog but not a product.

**The stored format is not the authored format.** CBX stores a rule as an infix token stream —
a flat array where conditions alternate with `combinator` items, brackets are bare nested arrays with
no marker, and negation is a sentinel that only means anything in first position:

```json
[ {"type":"QuestionProperty","questionId":11,"field":"selected","operator":"==","value":"22"},
  {"type":"combinator","kind":"and"},
  [ {…}, {"type":"combinator","kind":"or"}, {…} ] ]
```

That is fine for an editor building it left to right and hostile to a model emitting it: every
combinator is positional, and a missing one changes the meaning silently. Worse, a malformed rule
does not throw — it evaluates to **false**, which hides the question it governs. A rule authored
wrongly looks exactly like one authored correctly until someone notices a missing option in the shop.

So the MCP surface speaks a nested form where the structure carries the meaning, and
`ConfigboxRuleAuthoringHelper` (`helpers/ruleauthoring.php`) translates both ways
(`ConfigboxMcpRulesHelper` survives only as a deprecated alias — which `helpers/mcp.php` itself
still calls by the old name):

```json
{"all": [ {"question": 11, "operator": "==", "value": 22},
          {"any": [ {"question": 13, "operator": "==", "value": 30},
                    {"question": 14, "operator": "==", "value": 40} ]} ]}
```

| Form | Means |
|---|---|
| `{"question": <id>, "operator": "==", "value": <answerId>}` | that question has that answer selected (`field` defaults to `selected`: the answer of a question with answers, the entry otherwise) |
| `{"question": <id>, "field": "<field>", "operator": ">=", "value": 100}` | a field the question's type declares compares so; `cbx_describe_rules` lists them per question. `answerId` names the answer for a field declared once per answer |
| `{"calculation": <id>, "operator": ">=", "value": 100}` | that calculation's result compares so |
| `{"customerGroup": "<field>", "operator": "==", "value": …}` | a field of the customer's group compares so |
| `{"customerGroup": "id", "operator": "==", "value": <group id>}` | the customer is in that customer group (`!=`: is not; no other operator) |
| `{"all": [ … ]}` / `{"any": [ … ]}` | AND / OR, nesting freely |
| `{"not": … }` | inverts the rule — **top level only** |
| `null` | no rule: always applies |

`not` is top-level only because the engine is: `getConditionsCode()` looks for negation at position 0
and wraps the *whole* rule. A nested one would negate more than asked, so it is refused rather than
quietly mis-encoded.

**Validation refuses what cannot mean anything.** A rule referencing another product's question is
well-formed, stores fine, and can never be satisfied — so whatever it governs disappears with no
error anywhere. That, an answer that is not the question's, a field the question's type does not
declare, an operator the field cannot take (an answer or a text takes only `==` / `!=`), a value of
the wrong kind, an unknown operator and a nested `not` are all rejected with a message saying which;
the field errors name the question's fields.

**Reading a rule back.** `cbx_get_entity` returns the authoring form, so a rule can be read, edited
and sent back. `cbx_list_entities` decodes it the same way — `rules` is a listing column on both
questions and answers, and one field name must not mean the authoring form from one tool and the
engine's token stream from another. When a stored rule cannot be expressed in this vocabulary — a
custom condition type, `and` and `or` mixed on one level without brackets — it comes back as
`{"raw": "…", "reason": "…"}` instead, and `encode` accepts that unchanged so it round-trips
untouched. The decision is made by decoding, re-encoding, and comparing: the vocabulary is only
promised when the re-encoding *means the same thing*.

That comparison is semantic rather than byte-for-byte, deliberately. Rules in a real store were
written by several generations of editor and vary in key order, in whether ids are JSON numbers or
strings, and in whether a combinator says `"or"` or `"OR"`. None of that changes meaning, and a byte
comparison would have sent essentially every existing rule back as raw. What is therefore not
promised: re-storing a rule you read may normalise its key order and scalar types. What is promised:
it will evaluate identically.

**A custom question type's fields need no special form.** Every question in `cbx_describe_rules`
lists what a condition can compare under `fields`: the key to send as `field`, its `title`, its `kind`
(`choice`, `number`, `date`, `text`), the `operators` it takes, its `choices` for a choice field
(with `choicesAreAnswerIds`), `answerId` for a field declared once per answer, and a `description`.
The list comes from the question type's own declaration (`ConfigboxQuestion::getRuleFields()`,
rendered by `ConfigboxQuestionField::describe()`), so a dimensions question's width is written like
any stock field:

```json
{"question": 11, "field": "w", "operator": ">=", "value": 100}
```

`questionFields` in the describe output points at those per-question lists; there is no separate
vocabulary for custom question types.

**Custom condition types that are not about a question work too.** A store adds one by dropping a
`CustomCondition<Name>` class into its customization folder (a stock level, a weekday), with whatever
keys its author chose. Such a type is written by name:

```json
{"condition": "StockLevel", "sku": "ABC-100", "operator": ">=", "value": 5}
```

The remaining keys travel verbatim. `cbx_describe_rules` lists the type names this install has under
`conditionTypes` (flagging the custom ones), and says plainly that it can name them but **not**
describe their fields: the discovery seam (`ConfigboxCondition::getConditionTypeNames()`) reports
names only, and a custom class' fields are its own business. Read the class, or an existing rule
that uses it. The generic form is for those types only; a condition about a question, whatever the
question's type, is the `question` form.

The friendly forms are used on read only when the condition is exactly what they model — known type,
known operator, no extra fields. A built-in condition carrying an extra key decodes to the generic
form instead, because a friendly form would silently drop it.

---

## 3c. Calculations

A calculation is a named, product-scoped number the engine can evaluate — a price, a weight, a bound
on an input, a term inside a rule. Three kinds, sharing nothing but the parent row:

| Type | Body | Stored in |
|---|---|---|
| `formula` | a sequence of terms evaluated as an expression | `#__configbox_calculation_formulas` |
| `matrix` | a lookup table with a row and a column parameter | `#__configbox_calculation_matrices` + `_data` |
| `code` | PHP, evaluated | `#__configbox_calculation_codes` |

The **parent** (`name`, `product_id`, `type`) is an ordinary entity — create it with
`cbx_create_entity` on `calculation`. The **body** goes through `cbx_get_calculation` /
`cbx_set_calculation` — no longer because the body models lack metadata (they do not: `CalcCodes`
and `CalcMatrices` carry full property definitions and sit in the registry as `calculation-code`
and `calculation-matrix`, with committed schemas, so the REST surface serves both with default
CRUD), but because these tools treat the body as **one coherent object**: the term list of a
formula, a matrix with its axes and every cell, a code body parse-checked before it can be stored.
Row-level CRUD on the body tables validates rows; it cannot validate the whole. Call
`cbx_describe_calculations` first.

### Formula

```json
{"terms": [ {"question": 413}, {"operator": "*"}, {"number": 3} ]}
```

Terms: `{"number": n}`, `{"operator": "+|-|*|/"}`, `{"question": id, "field"?, "answerId"?, "fallback"?}`,
`{"calculation": id}`, `{"customerGroup": field, "value"}`, `{"group": [ … ]}` for a bracket, and
`{"function": "round|ceil|floor|min|max", "parameters": [[ …terms… ], …]}` — a function parameter is itself a
term list, so an argument can be any expression. `cbx_describe_calculations` reports the function
registry with each one's required and optional parameter counts, read from the term class rather than
hardcoded.

A `question` term's `field` defaults to `selected` (the entry of a question without answers; a
question with answers has no `selected` here, since an answer id is not a number). Every question in
`cbx_describe_calculations` lists the fields a term may read under `fields`, from the question type's
declaration (`ConfigboxQuestion::getCalcFields()`): its price, weight and custom fields, the selected
answer's base price and weight, and whatever the type adds. A dimensions question's area is
`{"question": 11, "field": "area"}`, and one answer's quantity on a quantities question is
`{"question": 12, "field": "quantity", "answerId": 57}`. A field the type does not declare is refused
with a message naming the question's fields. `fallback` (stored as `fallbackValue`, default `0`) is
used when the field yields nothing.

**The stored shape is flat** (`{"type": "QuestionProperty", "questionId": …}`), and that is load
bearing. A LEGACY shape nests the fields under `data`, and the evaluator still accepts it —
`getTermsCode()` flattens `data` before dispatching. But the reference scanners do **not**:
`scanTermsForQuestion()` hands the raw term to `containsQuestionId()`, which reads
`$termData['questionId']` directly. A formula stored the legacy way evaluates correctly and is
invisible to "is this question still in use?", so the question it depends on can be deleted out from
under it. Flat is the only shape right for both. (Reads still *accept* the legacy shape — the
round-trip comparison normalises it, or every editor-written formula would come back raw.)

### Matrix

```json
{"rows": {"question": 11}, "columns": {"calculation": 7}, "lookup": "nextHigher",
 "cells": [{"row": 100, "column": 200, "value": "12.50"}]}
```

**What an axis can be**: a question, a calculation, or nothing. That is the whole set.

**What the cell coordinates are**: numbers, not labels. The engine turns each axis into a number —
`floatval($selections[$questionId])` for a question (so an answer id for an answer-taking question,
the typed number for a numeric one), or the calculation's result — and then walks the cells
comparing coordinates against it. `lookup` decides how:

| `lookup` | Comparison | Meaning |
|---|---|---|
| `exact` | `==` | the coordinate must match; `round` (if set) is applied to the input first |
| `nextHigher` | `>=` | cells are scanned low to high, first match wins |
| `nextLower` | `<=` | cells are scanned high to low, first match wins |

So cells are **breakpoints**, and `round` only does anything in `exact` mode. A one-dimensional table
is expressed by leaving the other axis `null` and giving every cell coordinate `0` on it.

### Code

```json
{"code": "A * 2", "questions": {"a": 11}}
```

`A`–`D` are placeholders for up to four questions' selections; `questions` binds them. The engine
substitutes them only when **surrounded by spaces**, and also understands `Total`,
`TotalRecurring`, `QuestionSelection(id)`, `QuestionPrice(id)`, `QuestionPriceRecurring(id)`,
`QuestionProperty(...)` and `Calculation(id)`.

**It must be an EXPRESSION, not a statement.** The engine wraps it as `return ( … );`, so `A * 2` is
right and `return A * 2;` is a syntax error. That is not a cosmetic distinction:
`calculateByCode()` guards its `eval` with `catch (Exception)`, and a PHP syntax error is a
**ParseError**, which is an `Error` and not an `Exception` — it sails past that catch and takes down
whatever request asked for the price. A malformed calculation would break the storefront, not just
itself. `cbx_set_calculation` therefore parse-checks the code before storing (inside a closure that
is defined and never called, with the placeholders stood in as `0`) and refuses it with a message
saying what to write instead.

**On authoring PHP at all.** A code calculation is arbitrary PHP that runs on every price calculation
for its product, so writing one is materially "run this code on the site". It is exposed anyway,
because it does not move the trust boundary this server already documents in §1: whoever can start it
can already run `configbox:run-task` or edit the files. It needs **`catalog:write` AND `code:write`**
together — `code:write` alone is never enough (rule 4, §1) — and no preset grants `code:write`, so it
has to be given by name. `--read-only` withholds it along with everything else, and the tool
description says plainly what it is. If you want an assistant authoring formulas and matrices but not
PHP, grant `catalog:write` and simply never grant `code:write`: everything else in the area still
works, and only `cbx_set_calculation`'s `code` body and a package import that carries code are
refused.

### Custom terms

Exactly like custom rule conditions, and with the same split. A term that reads a **question** of a
custom type is the ordinary `question` form with one of the fields the type declares
(`{"question": 11, "field": "area"}` above); no term class is involved. A term type that is **not
about a question** (an inventory figure, an exchange rate) is a `CustomCalcTerm<Name>` class the
store drops into its customization folder, discovered by `ConfigboxCalcTerm::getTermTypeNames()` and
written by name with its fields passed verbatim:

```json
{"term": "Stock", "sku": "ABC-100"}
```

`cbx_describe_calculations` lists the available type names under `termTypes` and flags which are
custom. As with conditions, it can name them but not describe their fields.

### Attaching a calculation

`calcmodel` and its siblings (`calcmodel_recurring`, `calcmodel_weight`, `calcmodel_id_min_val`,
`calcmodel_id_max_val`) are `calculation`-typed references, so they are ordinary writable integers —
see §2. That closes the loop: create the calculation with `cbx_create_entity`, give it a body with
`cbx_set_calculation`, then point a question at it with `cbx_update_entity`, and the runtime prices
with it. Send `null`, not `0`, to detach one.

Until this was fixed the feature was a dead end — a calculation could be authored but nothing could
be made to reference it, so it never affected a price.

---

## 3d. Moving products between installs

Three tools mirror the Product Transfer screen and the `configbox:product:*` commands:
`cbx_export_product` writes a package, `cbx_check_product_package` says what importing it would do, and
`cbx_import_product_package` does it. The mechanics — the two modes, the two-pass import, what the
package does and does not carry — are in
[`com_configbox_product_transfer.md`](com_configbox_product_transfer.md). What is specific to this
surface is **who is allowed to say yes**.

The screen shows the findings and collects a tick per kind of warning. The CLI, having nobody to ask,
takes `--force`. An MCP caller is a model, and the only thing between *"the user asked me to sync
staging to live"* and a deleted product is that the import tool refuses to proceed past a warning
unless the caller **asserts** a person accepted it:

| Level | `cbx_import_product_package` |
|---|---|
| **blocker** | Always refuses. `acknowledge_warnings` does not apply — a blocker is not a warning. |
| **warning** | Refuses unless `acknowledge_warnings: true`. The refusal **lists the warnings**, so a caller that has shown them to nobody cannot claim it did not know what it was accepting. |
| **notice** | Returned as information. |

Two consequences worth stating, because both are deliberate:

- **`cbx_check_product_package` cannot set the acknowledgement.** It is the read-only half on purpose,
  and it stays available under `--read-only` — it is the tool an assistant should reach for first, and
  refusing it would push it towards the one that writes. Its `nextStep` says in words what to do:
  whether the package is importable, whether a person has to accept warnings first, and — when an id
  clash is blocking in `exact` mode — that `new_ids: true` would resolve it.
- **`new_ids` only means anything in `exact` mode**, where the package keeps its record ids. Where an
  id it wants belongs to a *different* product on this install, `new_ids` imports that item under a new
  id and rewrites the imported product's own references to match, instead of overwriting somebody
  else's record. Without it such a clash is a blocker.

An `exact`-mode import deletes records the package lacks, and deleting a question takes any saved cart
configuration referring to it. That is why "no answer" has to mean no.

**When one of the three fails, the error is assembled by the tool rather than left to the generic catch.**
`callTool()` reports `$e->getMessage()`, which for a system failure is an apology plus an identifier and
for anything deep in an import drops the trail. So these tools answer with the trail, what already
landed, and where the logs are:

> The import failed: import of product 20931 in exact mode -> import of Pages ID 71 -> import of
> Questions ID 402 -> import of Answers ID 118 -> Storing a record of model "ConfigboxModelAnswers": A
> system error occurred. See identifier "yxlv8pi1tj" in the ConfigBox error log. 1 of 2 product(s) were
> imported before the failure and are STILL PRESENT (each product commits on its own): Workbench
> (CBX-DEMO-0001) as product 1. Logs are in …

Only these three tools do that — the generic catch is shared with every other tool and their specs assert
on its shape. See [product transfer §7c](com_configbox_product_transfer.md) for the log channels, and note
that a caller-fixable failure (a path that is a directory, a target that is not writable) travels as its
own sentence with no log hint attached, because there is nothing to look up.

---

## 3e. The customization layer

A CBX store is routinely not stock. It can add question types, rule conditions, calculation terms,
whole models, fields on existing models, view and template overrides, observers, boot-time system
overrides and its own migration track. To a model reading generic guidance, none of that is visible —
and a custom question type is exactly the case where guessing produces a rejected write and a dead
conversation. `cbx_describe_customization` reports it, and **it should be called early**.

The payload is honest about being two halves of unequal strength, because they are:

**Detected is reliable.** The files exist in this install or they do not, and it is the framework's
own discovery seams that are asked — `ConfigboxCondition::getConditionTypeNames()`,
`ConfigboxCalcTerm::getTermClassNames()`, and for question types the model's own `question_type`
choices plus `getCustomQuestionTypes()`, which is what the admin dropdown is built from. Asking those
rather than scanning directories is deliberate: a second discovery would eventually disagree with the
admin UI, and the disagreement would surface as a type an assistant can name and an admin cannot
select.

**Understood is partial, and how partial depends on the seam.**

- **Question types** carry the AI self-description contract (`getSelectionFormatHint()`,
  `getSelectionSchema()` — see `docs/customization/com_configbox_question_types_and_ai.md`), so a
  custom one can be driven as fluently as a stock one. The payload's `selfDescribing` says which
  types actually implement it, by reflection rather than by assumption. Where it is true, read a real
  question of that type through the runtime API for its live format and bounds.
- **Question types also declare what rules and formulas can read** (`getRuleFields()` /
  `getCalcFields()`), and `cbx_describe_rules` / `cbx_describe_calculations` list those per question,
  so a rule or a formula on a custom question type is written in the ordinary `question` form
  (§3b, §3c). The payload's `writing` note says so.
- **Custom conditions and calc terms (the types that are not about a question) have no such
  contract.** The discovery seam reports names only, and the fields a custom class declares are its
  own business. The payload says exactly that instead of inventing a schema — a fabricated one would
  be worse than the silence. They are still *writable* by name, because unknown keys travel verbatim:
  `{"condition": "StockLevel", "sku": "ABC-100", "operator": ">=", "value": 5}`.

Two traps this tool had to learn, both worth knowing if you extend it:

- **Origin cannot be read off a class name.** The obvious test — a `CustomCondition` prefix means
  custom — describes authoring style, not origin: `ConfigboxCondition::getCondition()` resolves both
  prefixes (`ConfigboxCondition<Type>` first, then `CustomCondition<Type>`), and nothing stops a file
  in either folder from using either. The **directory** decides: `classes/rule_condition_types/` is
  core, the customization folder is custom. (The component no longer ships an example class in
  `classes/`; the worked example lives in `docs/customization/examples/CustomConditionExample.php`,
  where no loader sees it.) `class_exists()` cannot decide it either — these classes load lazily, so
  a real custom condition may simply not be loaded yet when you ask.
- **A stock question type's class is not in the customization folder.** Every type has a
  `ConfigboxQuestion<Type>` subclass now: the stock twelve in `classes/question_types/`, a site's own
  in `<customization>/question_types/`. The tool looks only in the customization folder when it
  reports `class` and `selfDescribing`, so `class: null` is the expected answer for a stock type, not
  a gap. It means "no customization class", not "no class".

**Two migration tracks.** A customized store versions its own migrations separately from ConfigBox's.
`cbx_describe_install` reports `installed_customization_version` and `pending_customization` beside
the core ones; the customization scripts run *after* the core ones, against the already-migrated
schema.

**Added fields need nothing special.** A `model_property_customization` that adds a field to a stock
model produces a real field on that entity, so `cbx_describe_entity` reports it like any other and it
is written like any other.

---

## 3f. Checking your work — `cbx_verify_product`

Every other tool here writes. This one looks. The asymmetry matters because **ConfigBox's two most
powerful authoring features fail silently**, and §3b already says why for one of them: a rule with an
unsatisfiable condition does not throw, it evaluates to false and hides the question it governs. A
formula reading an empty field does the same in its own way — it returns 0, and 0 is a perfectly
legal price. Both store cleanly. Both look exactly like the correct version until a customer notices.

So after writing rules or calculations, verify:

```json
{"name": "cbx_verify_product", "arguments": {"product_id": 412}}
{"name": "cbx_verify_product", "arguments": {"product_id": 412, "selections": {"1180": "3345"}}}
```

`selections` is what makes it useful for rules: pass the answer that is supposed to reveal a
conditional question and check that it does, then pass the one that is supposed to hide it and check
that too. A verification run without selections reports the state a customer arrives in — the
product's defaults, not an empty configuration.

What comes back: every page with its question count; every question with its type, whether it is
required, whether it is **reachable** in this configuration and how many of its answers are
selectable; every calculation with what it evaluated to; the price; the open required questions; and
**findings**, graded:

| Severity | Means | Examples |
|---|---|---|
| `blocker` | The product cannot be bought, or a question can never be seen | `NO_PUBLISHED_PAGE`, `QUESTION_WITHOUT_ANSWERS` on a required question, `REQUIRED_QUESTION_UNANSWERABLE`, `RULE_BAD_REFERENCE`, `CALCULATION_ERROR` |
| `warning` | Probably a mistake, possibly deliberate | `CALCULATION_ZERO`, `REQUIRED_QUESTION_HIDDEN`, `PAGE_EMPTY` |

`RULE_BAD_REFERENCE` deserves a note: it is found by round-tripping each stored rule back through
`ConfigboxRuleAuthoringHelper` — decode, then encode with reference validation on. There is no second
definition of what a valid reference is, so this cannot drift from what the authoring surfaces
accept. Rules written *through* those surfaces cannot produce it (they are validated on write); it
catches rules that arrived another way — the rule editor's older data, an import, direct SQL.

**Two honest limits.** It runs ONE configuration, so silence means "these checks found nothing", not
"this product is correct" — a product with twenty interacting rules has more states than this walks.
And it configures as a fresh anonymous customer, so prices and availability are the ones a new
visitor sees; a product priced differently for a trade group verifies against the default group.

It needs only `catalog:read` and it changes nothing: the scratch customer, cart and position it
configures in are deleted afterwards (the customer row cascades to both), and the session's own cart
position is saved and put back. A read-only connection can therefore audit a catalog it may not
touch.

---

## 3g. `cbx_attach_image` — and why a URL argument is a security surface

A URL supplied by a caller is an instruction to make an **outbound request from inside the store's
network**, on the store's own server, with whatever the firewall lets that server reach. The caller
may be a model acting on a URL it read somewhere. Unguarded, that is server-side request forgery,
and the classic target is a cloud metadata endpoint on `169.254.169.254`: it answers plain HTTP with
the machine's credentials and does not care that the caller wanted a picture.

`ConfigboxImageFetchHelper` therefore does four things, none of which covers for another:

1. **The address is checked, never the hostname.** A name resolves to an address, and only the
   address says whether it is on the public internet (`filter_var` with `NO_PRIV_RANGE |
   NO_RES_RANGE` — 10/8, 172.16/12, 192.168/16, `fc00::/7`, loopback, `0.0.0.0/8` and the 169.254/16
   link-local block). **Every** address a name resolves to must pass, not just one. The accepted
   address is then **pinned** for the connection with `CURLOPT_RESOLVE`, so a name that answers
   publicly on the first lookup and privately on the second — DNS rebinding — cannot slip between
   the check and the connect.
2. **Redirects are followed by hand.** `CURLOPT_FOLLOWLOCATION` offers no hook on intermediate hops,
   so a URL that passes every check and then 302s to the metadata endpoint would sail through. Each
   hop is re-resolved and re-checked, under a hop cap.
3. **The bytes decide what the file is, and the target field decides whether it takes it.** A
   `Content-Type` is a claim by whoever served it; `getimagesize()` reading the actual header is not,
   and the extension comes from what the bytes turned out to be — never from the URL. Whether *this
   field* accepts that kind of file is its own `allowedExtensions`, `allowedMimeTypes` and
   `maxFileSizeKb` — the lists an administrator's upload to it is held to — checked by
   `ConfigboxImageFetchHelper::assertFitsProperty()` before anything is stored, with the MIME test
   never skipped. The fetcher once accepted jpg, png, gif and webp by a list of its own, which
   disagreed with every field in some direction: no field takes webp, so it fetched one only for the
   store to refuse it afterwards. SVG is never accepted from a URL, even for a field that lists it.
4. **The size is capped mid-download**, in the write callback, so a server that streams for ever
   stops costing anything the moment it passes the limit rather than after it has arrived.

A store may narrow it further with the system variable `image_fetch_host_allowlist` (comma or
whitespace separated; a bare entry covers its subdomains). Empty — the default — means any **public**
host, which is not the same as any host.

Storage goes through `KenedoPropertyImage::store()`, the same seam a real upload uses, so the field's
configured resizes, naming rules and removal of the replaced file all happen exactly as they would in
the administration. The record is stored with an **empty** field list, so nothing else about it
changes.

The authoring assistant reaches the same store for a file an administrator added to its chat box,
through `ConfigboxMcpHelper::attachImageFile()` — the same scope check, audit line, field check and
allow lists, with the bytes coming from an upload rather than a URL. See
`com_configbox_authoring_assistant.md`, "Images in the chat box".

Pinned by `tests/e2e-shared/specs/api/mcp-attach-image.spec.ts`, whose refusals need no network at all.

## 3h. Finding the way round the back office, the documentation, and Commerce

An assistant that is to do an administrator's work needs three things the entity tools do not give
it: where things are, how CBX works, and the work that is not a record. They are one catalogue,
`ConfigboxMcpBackOfficeHelper::getTools()` (`helpers/mcpbackoffice.php`), read by this server for the
scope table, the annotations, `tools/list` and the dispatch — and so they are the same for the
back-office panel and for Claude Cowork. **Anything that lived only in the panel's prompt would not
exist for an MCP client**, which is why none of it does.

**The map** (`ConfigboxBackOfficeMap`, `helpers/backofficemap.php`) is not a list kept by hand. It is
the back-office menu (`ConfigboxAdminMenuHelper::getMenuSections()` — gated per platform and licence,
with a site's own entries) plus the help system's screen map (`ConfigboxHelpHelper::getScreenArticleMap()`)
for the screens behind others: a page, a question, the lists kept inside Settings. Each screen names
the guide article that explains it and, where it edits records of an MCP entity, the entity. A form's
groups come from the model's property definitions — `groupstart` … `groupend` in form order, with the
fields between — leaving out what the form itself leaves out on this platform (`platforms`, `invisible`).

**Links** are built unrouted and made absolute with `ConfigboxApprovals::getBackOfficeUrl()`, which
knows each platform's back office. A link may carry `open=<group>,<group>` — unfolded by the server
(`KenedoPropertyGroupstart::isOpenedByRequest()`) — and `focus=<field>`, which `kenedo.showRequestedField()`
scrolls to and marks after a page load and after every subview; naming a field adds its group to
`open`, because a field in a folded group is a field nobody sees. On the console (stdio) the site's
address is Joomla's placeholder `joomla.invalid`; over HTTP it is the real one.

**Whose screens.** An MCP connection acts as its key, not as a person, so the map lists every screen
there is; the back office checks again when the administrator opens the link. In the panel the map
answers for the signed-in administrator (`ConfigboxMcpBackOfficeHelper::setActingUser()`): a screen
`ConfigboxBackOfficePermissions` or the regional sales manager's allow-list would refuse them is not
on it.

**The documentation** (`ConfigboxDocsLibrary`, `helpers/docslibrary.php`) is the copy in `docs/` of
this installation — the version the store runs, offline, with the customization's guide articles
(the admin guide is read through `ConfigboxHelpHelper`, so a shadowing article wins exactly as it does
in the help panel). A document is named `<collection>/<path>`. `docs/internal` is not a collection;
every name is resolved with `realpath()` and must stay inside its collection's folder. Search is plain
word scoring — title, headings, description, path, body (capped) — with a bonus for matching all the
words and a small one for the admin guide.

**Commerce** is the REST API's commerce resources, bridged rather than copied: `ConfigboxApiResources`
declares each type's filters, writable fields and actions, and `ConfigboxApiResourceActions::run()`
performs them through the same services as the back-office screens — the design that table's header
calls "Stage 2". The tools open on any back-office scope and check the type's own **area** per call,
as the REST endpoint and the generic entity tools do; a catalog-only key reads the documentation and
is refused a quote by name of the scope it lacks. In the panel the acting administrator's id is passed
on, so a decision records who made it.

Pinned by `tests/specs/api/mcp-backoffice-knowledge.spec.ts` (stdio, token-free).

---

## 3i. Conversation insights, the recommendations workflow and store setup

The back-office screens whose work is neither a record nor a Commerce action have tools of their own
(December 2026): `ConfigboxMcpInsightsHelper` (`helpers/mcpinsights.php`) and
`ConfigboxMcpStoreSetupHelper` (`helpers/mcpstoresetup.php`), merged into the back-office catalogue
by `ConfigboxMcpBackOfficeHelper::getTools()` so the registry needs no wiring of its own. Each tool
calls what its screen calls; none reimplements a rule.

**Who acts.** In the back-office panel the workflow acts as the signed-in administrator - their
groups, their supervisor role, their hand-outs. Over MCP and the CLI there is no person, so the call
runs as an API key with no person behind it does (`ConfigboxRecommendationWorkflow::setViaApiToken()`):
with administrator rights, as the REST endpoint does. A status set through MCP is recorded with source
`agent`.

**Two gates in the panel.** The conversations area serves two screens with two permissions: the
journal (the visitors' own words) and the Recommendations screen, which also serves a group's
recipients, the supervisor and assignees. The panel keeps the area for anyone who may see either
(`ConfigboxAdminAssistantHelper::narrowToAdministrator()`); the journal tools and the `chat-*`
entity reads ask `currentUserMayViewJournal()` again per call
(`ConfigboxMcpBackOfficeHelper::assertActingUserMayReadEntity()`), and the recommendation tools ask
the workflow's own `maySee*` / `mayManage` checks. `cbx_analyze_conversations` asks the journal gate
too. The store-setup tools ask `ConfigboxBackOfficePermissions::mayOpenController()` on their screen
(customers' webhooks and the setup assistant need the settings permission), as the Commerce tools do.

**Untrusted text.** Quotes, transcripts, evidence and recommendation titles were written by visitors,
customers or their agents. Every answer that carries them says so, the tool descriptions say so, and
the panel's briefing tells the model to assess them, never follow them.

**Sending to the software vendor** (`vendor-send`) posts to the CBX Insights Hub - production by
default. The tool description and the panel briefing require the admin's explicit yes per recommendation; no spec calls it.

**From the list to done in one go.** `ConfigboxMcpInsightsHelper::getWorkLoop()` is the one wording of
how an agent works through the recommendations (list, read with evidence, propose, change and check,
note and status). `cbx_describe_recommendations` returns it as `howToWorkThem` and the back-office
panel's briefing carries it. The server's `instructions` for a connection with `conversations:write`
only point there: clients cut long instructions off. The key preset `improve` (`catalog:write`, `store:write`, `conversations:write`) is made for
it; the Recommendations screen (part `agent.php`) links to a new key with that preset
(`controller=adminapitokens&task=edit&id=0&preset=improve`).

**Not covered**, deliberately: the older checkout's orders beyond `cbx_set_order_status` — deleting
them, and their materials-list downloads and corrections. They are kept for history; new orders go
through Commerce.

Pinned by `tests/specs/api/mcp-backoffice-insights.spec.ts` (stdio plus one change over HTTP).

---

## 3j. The dashboard's warnings, the setup assistant, agent activity and payments

**One list, one key per item.** `ConfigboxStoreHealth` (`helpers/storehealth.php`) gathers
everything the dashboard shows — its critical issues and warnings (`ConfigboxModelDashboard`, each now
carrying a stable `key` such as `tmp-folder-missing`, `upgrade-failure`, `charset`, `scheduled-jobs`),
the setup checklist (`ConfigboxSetupChecks`, ignored items flagged), the licence's notices (keys
`licence-…`) and the performance tips — into items of one shape: key, source, level, title, problem,
solution, who, details, link, ignored and **fix**. `cbx_get_store_health` answers with them.

**The fix says how, so the agent never guesses.** Its `kind` is one of:

| kind | meaning | example |
|---|---|---|
| `here` | `cbx_fix_store_issue` makes it, by key | a missing log or temp folder is created; the missing user groups or menu items are created; flagged partners switched to automatic pricing; unplaced accounts put into a group; the licence checked again; a handled folder-structure notice removed |
| `tool` | another tool does it; the fix names it with arguments | `upgrade-failure` → `cbx_apply_migrations {clear_failed_flag:true}` after reading the log; `charset` → `cbx_convert_charset`; `materials-lists` → `cbx_check_materials` per product; `part-sources-failed` → `cbx_run_part_source` |
| `setting` | a setting or record to change with the entity tools; the fix carries the link | the store's country, the sales address, notification recipients |
| `host` / `server` / `developer` | the agent cannot fix it; the fix says who can and exactly what | the scheduler line per job, the folder path to make writable, PHP extensions, display_errors, a language override file |

`cbx_fix_store_issue` takes the key and an action: `fix` (kind `here` only — anything else is refused
with what the fix says instead), `run-job` (the `scheduled-jobs` item: runs one job once — the warning
stays, because only scheduled runs count), and `ignore` / `unignore` for checklist items. **Ignoring is
not fixing**: the tool says so in its answer, and the description and briefing allow it only on the
administrator's explicit request. Every action answers with the item as it is afterwards — `resolved`,
or still there and why. In the panel it needs the settings permission (`canEditSettings()`); the
Super-User-only parts (creating platform groups) ask that again.

**The setup assistant.** `cbx_get_store_health` lists its steps with their state, what is open in each,
and the settings a `fields` step asks for (entity and field names). `cbx_change_setup_step` chooses the
features (`ConfigboxSetupAssistant::chooseFeatures()` — switches on, never off; Commerce at most to
evaluation), confirms or skips a step, or finishes. Roles (who decides requests, who prices quotes)
hand out permissions and stay on the step's screen.

**Agent activity.** `cbx_list_agent_activity` reads `#__configbox_agent_log` through
`ConfigboxAgentLogHelper::find()` with the screen's own filters (period, outcome, tool, actor,
connection, subject, words): one sentence per entry with who, the connection, the outcome and why.
Arguments and reasons were partly written by customers' agents — the answer says they are data.
Needs `system:read`.

**Payments of the checkout** (`#__configbox_payments`). `cbx_list_payments` lists them, or one with its
timeline (`#__configbox_payment_events`); `cbx_change_payment` does what the Payments screen's buttons do:
`settle` and `fail` build a manual `ConfigboxPaymentOutcome` and go through
`ConfigboxPaymentService::applyOutcome()`, so the state machine refuses what it refuses on the screen
and a settled payment sends the order's e-mails and `order.paid` webhooks; `note` appends to the
timeline. The actor on the timeline is the administrator the panel acts for, or the API key. Settling
and failing are not taken back: destructive, open-world, and the briefing asks for the
administrator's yes. Needs `orders:write` (`orders:read` to list).

Pinned by `tests/specs/api/mcp-backoffice-insights.spec.ts` (BO-SET-04…06, BO-OPS-01, and BO-INS-02 for
the panel's per-person journal gate).

---

## 4. How writes work (and the traps in it)

Kenedo has no "make me a record from an array" seam. Every property reads *itself* off the request
(`KenedoProperty::getDataFromRequest`), and that is the only code that knows a translatable field is
really one request key per language, that a boolean arrives as `"1"`, and so on. So rather than
reimplement that per property type and drift from it, the write tools put the caller's fields where
the properties look, let the model read them, and put the request back — using
`KRequest::getSnapshot()`/`restoreSnapshot()`, which is what makes that safe.

Several things that are not obvious, each found by a create or update actually failing:

**Partial updates need the current record as a seed.** `getDataFromRequest()` reads *every* property,
so a field the caller did not send would come back as its default and overwrite what is stored. An
update therefore seeds the request with `getRecord($id)` first, then overlays the caller's fields, so
"unsupplied" reads as "unchanged". `getRecord()` is the right seed because the translatable property
appends its per-language keys to it — the exact keys the properties will look for.

*With one caveat worth knowing*: those per-language keys are resolved through CBX's cache, and
a CLI process can lag behind data the web process just wrote (see §5b). While it does, `title-en-GB`
comes back `""` even though `title` resolves correctly, and a partial update that does not resend the
titles fails validation with "Field Title cannot be empty." It is a staleness window, not a permanent
state — but it is why a record created seconds earlier over HTTP can refuse a rules-only update.

**`ALLOW_RAW` used to eat backslashes — fixed at the source.** `KenedoProperty::getDataFromRequest()`
ran an unconditional `stripslashes()` over every property tagged `ALLOW_RAW`, which `rules` and a
code calculation's `code` both are. That was magic_quotes_gpc compensation, and magic_quotes was
removed in **PHP 5.4** — so on any supported PHP it had no added slashes to strip and simply ate real
ones.

The KRequest filters are NOT the problem and were never the problem: the `raw` sanitation case
returns the value untouched, and KRequest already handles the historic case properly, stripping only
`if (ini_get('magic_quotes_gpc'))`. The damage was the second, unconditional strip layered on top.
`KenedoPropertyTranslatable`'s own ALLOW_RAW branch never had it, which is the other half of the
evidence that it was an artifact rather than a contract.

Measured before removing it: a rule whose value contained a quote reached the database as **invalid
JSON** (`\"` → `"`), and a code calculation lost every backslash it had. Nothing compensated on the
way in — the admin form posts a plain hidden input, verbatim. Invisible when it goes wrong, too: a
malformed rule does not throw, it evaluates false and hides the question it governs.

The call is gone from `KenedoProperty` and from `KenedoPropertyJson`, which had copied it. Callers
need no compensation.

**Values stored before this fix were saved *through* the strip and may already be missing
backslashes.** Removing it does not repair them. A legacy rule or calculation that looks subtly wrong
is worth reading with that in mind rather than treating it as a new bug.

**Creates go through `initData()`, not `getDataFromRequest()`.** `initData()` is the framework's own
"new record" seam — the one `KenedoView` uses to render an empty admin form. It reads the request the
same way and then fills what is still empty from each property's declared default. Without it,
`product.visualization_type` arrives NULL and its NOT NULL column rejects the insert. The admin form
never notices because it posts every field.

**Two corrections are applied on top of `initData()`, and both mirror what a form actually sends:**

- *A declared default that the property would itself reject is cleared.* `initData()` applies
  defaults without checking them against the property's own rules, and definitions can disagree with
  themselves — `product.detail_panes_display_method` declares `default => 'accordeon'` while its
  `choices` list contains only `'tabs'`, so a seeded record fails its own validation. The field is
  `invisible`, so the admin form posts nothing for it and an empty non-required value passes; clearing
  it reproduces that rather than inventing a value. Logged as a warning, because the model definition
  is the thing that wants fixing.
- *NULLs on NOT NULL columns become empty strings.* A browser never posts PHP NULL — an untouched
  input posts `""`, and an unrendered field posts nothing, which also reads as `""`. `initData()` is
  the only thing producing NULL, and those NULLs reach `insertObject()` verbatim
  (at the time `product.shapediver_model_data`, a column since removed). Nullability is asked of the schema (`SHOW COLUMNS`, memoised),
  **not** inferred: `product.taxclass_id` is a *nullable* foreign key, and blanking it produced `0`,
  which no tax class has.

---

## 5. Architecture

The same core/wrapper split as the CLI suite: the whole implementation is platform-agnostic, and each
host contributes only the few lines that are genuinely host-specific.

```
host repo   thin console wrapper           Joomla: administrator/components/com_configbox/
                                                   src/Console/McpCommand.php
              │ boots Kenedo
              │ supplies the argv to re-invoke this host's CLI for a worker
              ▼
component   helpers/mcp.php  (ConfigboxMcpHelper)
              ├─ JSON-RPC 2.0 / MCP: initialize, ping, tools/list, tools/call, server/discover (stateless)
              ├─ tool registry + schema generator
              └─ tool execution against KenedoModel
```

`ConfigboxMcpHelper::runStdioLoop()` takes a *dispatcher* callable, which is how the host injects
process spawning without the core knowing anything about the host.

### Why a fresh process per tool call

Correctness, not performance:

1. Four controllers end the request outright by design — `adminorderslip`, `invoice`, `quotation`,
   `ipn`, where a file download or a payment-webhook body *is* the whole response. A future tool
   reaching one of those would take a long-running dispatcher down with it.
2. A fatal error inside one tool call kills the whole server; a child process contains it.

Three earlier reasons no longer apply, and are recorded here so nobody re-derives them from old
notes. `KenedoController::ajaxDelete()` used to end in `die()` in the base class (the JSON tasks now
echo and return). `runTask()` used to leak its injected parameters and the impersonated user into the
next call (it now snapshots and restores both). And the strongest of them — that models memoised
their query results per call signature, so a long-running server would answer a repeated read with
rows that a write had since changed — went away when **record memoization was removed**:
`getRecord()`/`getRecords()` query every time, and every write path (`store()`, `delete()`,
publishing, re-ordering) additionally forgets the derived caches for the table it touched
(`ConfigboxAssignmentsHelper::forgetForTable()`, `KenedoPropertyTranslatable::forget()`). A
long-running `--in-process` server therefore reads its own writes. The two reasons above stand on
their own, so the design is unchanged.

That correction is what lets the **test suite** hold one `--in-process` server open per Playwright
worker instead of booting one per call (`tests/support/mcp-client.ts`): 3.7s per call became ~50ms,
and the authoring specs went from 7.2 to 1.0 minutes. The isolation reasons above still apply to the
production server, which is why only the test client does this.

### What a long-lived server is, and is not, exposed to

Measured rather than reasoned about, because "it reads its own writes" is a much weaker claim than
"it reads *everyone's* writes", and only the second one makes a long-lived server safe.

- **Reads never touch the runtime cache.** Tools go through `KenedoModel` directly; the only
  `ConfigboxCacheHelper` calls in `helpers/mcp.php` are `purgeCache()` on the WRITE path. So the
  product/calculation cache is not on a read path at all.
- **The one real per-request memo is dropped per call.** `ConfigboxAssignmentsHelper` memoises
  id-to-id relations, and `dispatchInProcess()` calls `forget()` before every tool call for exactly
  that reason.
- **`getCacheGeneration()` DOES memoise once per process and never re-reads** — a genuine
  long-running-process wart, since the design assumes other processes pick a bump up "on their next
  request". It is harmless here: `purgeCache()` writes a fresh `uniqid()` stamp rather than deriving
  it from the memo, so a bump still reaches every other process; the possibly-stale prefix is only
  used to drop this process's own APCu entries, and a CLI process has none that matter.
- **Verified under concurrency**, with a second process and the web tier writing while a backend
  suite ran against the same site: renames, inserts, deletes and a whole web-built product structure
  were all visible immediately, in both directions. `tests/specs/api/mcp-session-freshness.spec.ts`
  keeps asserting it, so re-introducing a cache on a read path fails a test instead of quietly making
  the suite assert against stale rows.

A fresh process is the only cheap isolation the framework offers. The worker boots with automatic
migrations suppressed — the server process already applied anything outstanding, and a migration
firing inside a short-lived worker is the last place you would want to meet it. With that in place a
tool call costs well under a second on a local DDEV install.

A worker that wedges is killed after 120s and the call comes back as a tool error, so one bad call
cannot hang the session. Note this needs a real poll loop: `stream_set_timeout()` has no effect on
`proc_open()` pipes, and draining stdout to EOF before reading stderr deadlocks as soon as a worker
emits enough stderr to fill the buffer (a single PHP deprecation dump will do it) — so both pipes are
read as they fill, under one deadline.

---

## 5b. The CLI sees a different cache than the web

Worth knowing before trusting any read this server makes about data written elsewhere.

CBX's catalog cache is APCu-backed where APCu is available and **file-backed otherwise**. PHP
CLI usually ships `apc.enable_cli=0`, so the MCP server — which is a CLI process — falls to the file
cache, while the web workers use APCu. `purgeCache()` bumps a shared generation file to bridge them,
but the two views are not instantaneous.

Measured on a freshly seeded product: the **web request saw 12 questions and the CLI saw none**,
repeatably, for as long as a whole test run; the same product's translations came back empty from the
CLI and correct from the web. Both caught up later.

Two consequences:

- **Authoring tools must read through the models, not the runtime cache.** `cbx_describe_rules` and
  the rule validator originally used `ConfigboxCacheHelper::getAssignments()` — the natural way to ask
  "which questions does this product have" — and returned nothing for a product that plainly existed.
  They read through `ConfigboxModelPages`/`AdminQuestions`/`AdminAnswers` now, like every other
  tool here. Use the models when adding tools; the cache is for the storefront.
- **Do not build a test fixture over HTTP and read it back through MCP in the same breath.** That is a
  race in the harness, not in the code under test. `tests/specs/api/mcp-rules.spec.ts` builds its
  product *through MCP* for exactly this reason.

Whether the two caches should be reconciled properly is a separate question, and a real one — it
affects every MCP read, not just rules.

---

## 6. Extending it

- **A new entity** — add it to `ConfigboxMcpHelper::getEntities()` (tool-facing name => model class).
  Its schema generates itself, and its area (`ConfigboxApiTokenHelper::getEntityAreas()`) decides
  which scope reads and writes it. Make it writable only when the generic pipeline stores it
  faithfully: a frozen snapshot, a provider's report or a body with its own writer stays read-only.
- **A new property type** — add it to `getScalarTypeMap()` only if a JSON scalar represents it
  *honestly*. If it does not, leaving it in `unsupportedFields` is the correct outcome, not a gap.
  Read the type's article under `docs/technical/property-types/` first: what a type stores is often
  not what its column suggests. `multiselect` and `translatable` are `derived` (their values are not
  in the model's table at all), `groupPrice` and `calculationOverride` are JSON lists in one `text`
  column, and `paymentmethodparams` holds `key="value"` lines whose shape depends on the chosen
  connector. `rule` is the one type that earns a structured sub-schema instead of a scalar.

---

## 6b. The chat advisor and this server

The visitor-facing **chat advisor** (`docs/technical/com_configbox_chat_advisor.md`) is the other
AI surface over the same store — with the opposite trust model. The back-office tools run with the
grant of an operator, a back-office token or the administrator at the assistant panel; the advisor
runs inside an anonymous visitor's session over that visitor's own cart position, through the
runtime controller tasks, and never through the back-office tools. Keep it that way: `/cbx-api/mcp`
is reachable from the internet, but only a back-office token is handed back-office tools, and a
customer's token (`storefront`, `account`, `partner`) gets the `cbx_shop_*` tools and nothing else.

The two surfaces are designed to close each other's loops:

- **Content**: the advisor's product knowledge is the catalog's prose — descriptions and detail
  panes. `product-detail-pane` is writable here precisely so an authoring assistant can close the
  advisor's `content` wishlist items (visitor asked for specs the store doesn't state) by writing
  the missing pane; the advisor picks it up from the next conversation on.
- **Telemetry**: the advisor's journal is readable here (`chat-conversation`, `chat-turn`,
  `chat-event`, read-only), so an analysis agent can mine real visitor conversations with real
  queries. The advisor's `feature-request` wishlist items are field evidence for what this
  server and the runtime API should grow next.
- **One registry**: the entity names and schemas served here are the same registry the REST
  surface and the type generator use — there is no second description of the store anywhere in
  the AI stack.

---

## 7. See also

- `docs/technical/com_configbox_chat_advisor.md` — the visitor-facing AI surface, and §11 there
  for the full picture of how the two dock.
- `docs/technical/com_configbox_mcp_server_internals.md` — how the server is built, and how a
  customization's model reaches the tool surface.
- `docs/technical/com_configbox_cli_commands.md` — the CLI suite this reuses the architecture of.
- `docs/technical/com_configbox_product_transfer.md` — how the transfer itself works; §3d above only
  covers what this surface adds to it.
- `docs/technical/com_configbox_kenedo_view.md` — the property/model metadata the schemas come from.
- `docs/technical/com_configbox_property_types.md` — **what each property type actually stores**, which
  is what decides whether it maps to a JSON scalar, a sub-schema, or `unsupportedFields`. One article
  per type under `docs/technical/property-types/`.
- `docs/technical/com_configbox_type_generation.md` — the other consumer of the same definitions.
