---
sidebar_label: "The MCP server"
sidebar_position: 6
description: "What's new for AI tooling — typed MCP tools that let an assistant read and author a CBX catalog, including conditional rules, calculations and whole-product transfer."
---

# Latest features: the MCP server

> **Licence:** part of the add-on **AI agents, procurement and API** - not in the base licence. It can be tried free for 4 weeks.

**An AI assistant can build your catalog — and run the store around it.** CBX ships a **Model Context
Protocol** server: the component exposed to an assistant as real, typed tools rather than described to
it in prose. It reads every registered entity, authors products, pages, questions and answers, writes
conditional rules and calculations, moves whole products between installs, and carries the admin
operations that have no record to write — caches, migrations, charset, order status. It runs over
stdio *and* over HTTP, where a [scoped token](http-api.md) decides what it may reach.

← [Back to Latest features](README.md)

> **The same tools, in the back office.** The [AI Backend Assistant](ai-back-office.md) is a chat
> panel on every CBX screen that uses exactly these tools, with a reach setting instead of a key, a
> safety copy before every change to an existing product, and the back office following along.

## At a glance

**Value:** Let an AI assistant do the catalog work — build products, write rules and price
calculations, check and move them — under the same checks as your admin screens.

**For:** merchant and catalog managers (working with an assistant such as Claude) · developer · agencies
building many stores.

**Problem it solves:** Building a configurable product is many small, careful steps across pages,
questions, answers, rules and prices. Assistants are good at that kind of work, but only if they can
reach the store through real tools rather than guessing through a web page.

**Key benefits:**
- An assistant reads every part of the store and authors products, rules and calculations.
- Every write passes the same validation as the admin form — the assistant cannot store what the admin
  would refuse.
- Read-only mode for audits; scoped keys for remote assistants.
- It works through the recommendations made from visitor conversations: reads them, improves the catalog
  and settings, and sets them to completed.
- Products can be checked, exported and imported between installs by the assistant.

**Proof points:**
- **70 back-office tools** — catalog and entity work, install operations, the back-office map and
  docs, Commerce, insights, store setup, payments and agent activity — every one listed with its
  arguments and answer in the [generated reference](../../technical/reference/mcp/README.md).
  → [The MCP server](../../technical/com_configbox_mcp_server.md)
- **Two transports**: stdio (with `--read-only`) and HTTP at `/cbx-api/mcp` with scoped API keys.
- **Rules in a form a model can write reliably** — nested `all` / `any` instead of the editor's token
  stream, translated both ways.
- **Tool schemas are generated** from the same definitions as the admin forms and the OpenAPI document.
- **Safety copies**: a product snapshot is taken before an assistant changes an existing product, and
  can be restored.

**What sets it apart:**
- Back-office tools and the customer shopping tools are strictly separate: one key never holds both.
- A store's own models appear in the server automatically, without writing a tool.

**Platforms:** Joomla: built and tested · WordPress: ships (per-host invocation documented), not
verified live · Magento 2: ships (per-host invocation documented), not verified live.

**Visuals:**

> **Two MCP surfaces, two audiences.** This article is the **back-office** server: tools for the
> people who build and run the store. The tools a *customer's* assistant gets — browsing, configuring,
> the cart, and with Commerce quotes and orders — are a separate set that a back-office token never
> sees: [the agentic storefront](agentic-storefront.md) and [agentic procurement](agentic-procurement.md).

---

## Two transports, one server

**Over stdio**, registered with a client rather than run by hand. It has to run **under the site's own
PHP** — the same environment a web request gets — and `--read-only` is the sensible default, because
it withholds every write tool. There is a per-host invocation for Joomla, WordPress and Magento 2.

```bash
claude mcp add configbox -- ddev exec env CBX_KEY=YOUR-KEY php docroot/cli/joomla.php configbox:mcp --read-only
```

**Over HTTP**, at `POST /cbx-api/mcp`, authenticated with the same
[scoped bearer tokens](http-api.md) the REST surface uses — so an assistant that is not on the machine
can be given exactly the areas it needs and nothing else.

Both take a key and do what it may: from the environment variable `CBX_KEY` on the server, with every request over HTTP. Both call
the same handler over the same tool registry, so they cannot drift apart.

- [Running it, per host and per transport](../../technical/com_configbox_mcp_server.md#1-running-it)
- [API tokens and scopes](../../technical/com_configbox_api_tokens_and_scopes.md)
- [The CLI suite it belongs to](cli.md)

## What the tools do

Reads cover **every registered entity** — the same registry the [HTTP API](http-api.md) serves, so
anything the REST surface lists can be described, listed and read here under the same name; that
includes companies, regional sales managers, a sales partner's product rates and territories, quotes
and orders. Writes stay curated to the authoring entities.

| Tool | For |
|---|---|
| `cbx_describe_entity` | The fields, their JSON types, which are required and read-only, the listing columns, the filters, the active languages — **and, named explicitly, the fields this server cannot represent yet** |
| `cbx_list_entities` / `cbx_get_entity` | A page of records with the unfiltered total; one full record |
| `cbx_create_entity` / `cbx_update_entity` / `cbx_delete_entity` | Authoring, one record at a time; an update takes only the fields you want changed |
| `cbx_delete_product_deep` | A product and its whole graph, with a `dry_run` that reports the same plan and blockers and changes nothing |
| `cbx_describe_rules` / `cbx_describe_calculations` | Everything needed to author one: the vocabulary, its schema, the operators, worked examples, and the product's questions and answers **with ids and titles** |
| `cbx_search_products` | Find products by name, SKU, material or option through the store's own site search, in every language; drafts by name and SKU |
| `cbx_get_calculation` / `cbx_set_calculation` | A calculation body as one coherent object |
| `cbx_export_product` / `cbx_check_product_package` / `cbx_import_product_package` | [Product transfer](catalog-operations.md), end to end |
| `cbx_describe_authoring` / `cbx_verify_product` | How to author in this store, and a read-only check of a product: it configures a scratch cart position of its own and deletes it again |
| `cbx_resolve_materials` / `cbx_check_materials` | The [materials list](materials-lists.md) of a configuration, and the list's own checks |
| `cbx_attach_image` | An image on a record, which the generic entity tools cannot carry |
| `cbx_list_product_snapshots` / `cbx_restore_product_snapshot` | The automatic safety copies taken before an assistant changes an existing product, and putting one back (an exact-mode import: what was added since is removed) |
| `cbx_describe_install` / `cbx_describe_customization` | What this install *is* — version, host, languages — and what a customization has added across every seam |
| `cbx_clear_cache`, `cbx_apply_migrations`, `cbx_unblock_migrations`, `cbx_convert_charset`, `cbx_purge_orphaned_strings`, `cbx_set_system_var`, `cbx_set_order_status`, `cbx_poll_payments`, `cbx_analyze_conversations` | The admin **operations** — the things with no record to write, one tool each |

- [The tools, in full](../../technical/com_configbox_mcp_server.md#2-the-tools)

## Writes run the real pipeline

A record written through MCP goes through `prepareForStorage` → `validateData` → `store` — the model's
own pipeline, the same one an admin form runs. A rejection carries the same wording an operator would
see ("Field Title cannot be empty."). That is not a nicety: it is why an assistant cannot put data in
the catalog that the admin UI would have refused.

Worth reading before granting write access: writes go straight to the live store — **no staging**, and the only undo is a product
snapshot where one was taken. What stands between a tool and the data is the scope check, and it is the same one on both
transports.

- [How writes work, and the traps in it](../../technical/com_configbox_mcp_server.md#4-how-writes-work-and-the-traps-in-it)
- [Where the surfaces converge](../../technical/com_configbox_api_surfaces.md#2-where-they-converge)

## The schemas are generated, not written

The tool schemas come from the same property definitions the admin forms and the OpenAPI document come
from. A hand-written tool schema drifts from the model the first time somebody adds a field; a
generated one cannot. This is also why `cbx_describe_entity` can state what it *cannot* represent —
the generator knows.

- [Schemas are generated, not written](../../technical/com_configbox_mcp_server.md#3-schemas-are-generated-not-written)
- [Type generation](../../technical/com_configbox_type_generation.md)

## Rules and calculations, in a form a model can actually emit

This is the part that took real design. CBX stores a rule as an **infix token stream** — conditions
alternating with combinator items, brackets as bare nested arrays, negation as a positional sentinel.
That is fine for an editor building a rule left to right and hostile to a model emitting one: every
combinator is positional, a missing one changes the meaning silently, and a malformed rule **does not
throw — it evaluates to false**, which quietly hides the question it governs. Authored wrongly, it
looks exactly like authored correctly until a customer notices a missing option.

So the MCP surface speaks a nested form where the structure carries the meaning, and translates both
ways:

```json
{"all": [ {"question": 11, "operator": "==", "value": 22},
          {"any": [ {"question": 13, "operator": "==", "value": 30},
                    {"question": 14, "operator": "==", "value": 40} ]} ]}
```

Calculations get the same treatment: the parent row is an ordinary entity, but the **body** — a
formula's term list, a matrix with its axes and every cell, a code body parse-checked before it can be
stored — moves as one coherent object, because row-level CRUD can validate rows and not the whole.

- [Rules over MCP](../../technical/com_configbox_mcp_server.md#3b-rules) ·
  [the engine underneath](../../technical/com_configbox_rule_engine.md) ·
  [how an admin authors the same thing](../../functional/com_configbox_rule_authoring.md)
- [Calculations over MCP](../../technical/com_configbox_mcp_server.md#3c-calculations) ·
  [the engine underneath](../../technical/com_configbox_calculation_engine.md) ·
  [how an admin authors the same thing](../../functional/com_configbox_calculation_authoring.md)

## Moving products, and reading the assistant's journal

Two more things the server reaches: the [product transfer](catalog-operations.md) tools, so an
assistant can lift a product from one install and check what importing it elsewhere would do before
doing it — and the [chat advisor's](ai-assistant.md) conversations, turns and events as read-only
entities, which is what lets an analysis agent read a store's assistant traffic as data.

- [Moving products between installs](../../technical/com_configbox_mcp_server.md#3d-moving-products-between-installs)
- [Where the chat advisor and this server meet](../../technical/com_configbox_chat_advisor.md#11-where-the-mcp-server-docks-in)

## Extending it

A customization that adds a model to the registry gets MCP coverage without writing a tool — the same
registration that puts it on the [HTTP API](http-api.md).

- [Extending the server](../../technical/com_configbox_mcp_server.md#6-extending-it)
- [Extending stock models](../../customization/com_configbox_extending_stock_models.md) ·
  [custom properties](../../customization/com_configbox_custom_properties.md)

---

*Next: [the AI assistant](ai-assistant.md) · [payments & commerce](payments-and-commerce.md) ·
[back to Latest features](README.md)*
