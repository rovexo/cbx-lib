---
sidebar_label: "The HTTP API"
sidebar_position: 4
description: "What's new for integrators — a token-authenticated REST surface over the whole catalog, described by a generated OpenAPI 3.1 document, plus a runtime API for configuring a product headlessly."
---

# Latest features: the HTTP API

> **Licence:** part of the add-on **AI agents, procurement and API** - not in the base licence. It can be tried free for 4 weeks.

**CBX became something you can program against.** Not a webhook or two — a REST surface over the whole
catalog, authenticated with scoped bearer tokens, described by an OpenAPI 3.1 document that is built
from the same property definitions the admin forms are built from, plus a second, session-based surface
for driving a configuration to a cart without a browser.

← [Back to Latest features](README.md)

## At a glance

**Value:** Connect the store to your other systems — ERP, PIM, CRM, apps — through a documented,
standard REST API, without custom development on the store's side.

**For:** developer and integrator · merchant (who gets integrations at lower cost).

**Problem it solves:** Configurator plugins are often closed boxes: data goes in through the admin
form and comes out only as an order e-mail. Every integration then needs a custom export.

**Key benefits:**
- Read and write the whole catalog, customers, quotes, orders and webhooks over one REST API.
- Quotes, orders, companies, requests and territories in one documented shape - the same one
  webhooks send.
- Give each integration a key that reaches only what it needs.
- A machine-readable description (OpenAPI) that always matches the running store.
- Configure products and fill carts headlessly — for apps, custom storefronts and tests.

**Proof points:**
- **OpenAPI 3.1** document served by the store itself, plus JSON Schemas per entity; exportable as a
  **Postman collection** and a browsable HTML reference (`configbox:api:export`).
- **Scoped API keys**: nine areas (catalog, store, customers, orders, conversations, code, system,
  materials, storefront) × read/write; expiry, revocation, last-used stamp.
- **Keys are stored only as a SHA-256 hash** and carry a `cbx_` prefix so secret scanners recognise a
  leaked one. → [API tokens and scopes](../../technical/com_configbox_api_tokens_and_scopes.md)
- **Standards:** bearer tokens (RFC 6750), problem details for errors (RFC 9457).
  → [Evaluating CBX](../../functional/com_configbox_evaluation.md#integration-surfaces)
- **One pipeline under every surface**: a record created over the API is validated exactly like one
  saved in the admin form.

**What sets it apart:**
- The API description is generated from the same definitions as the admin forms, so it cannot list
  fields that do not exist.
- The admin, storefront, API, MCP server and CLI share one code path — not five implementations.
- The documentation states plainly what the API does not cover ("Coverage, honestly").

**Platforms:** Joomla: built and tested · WordPress: ships (same application), not separately
verified · Magento 2: ships (same application), not separately verified.

**Visuals:**
- Visual wanted: the **Automation › API Keys** screen with a key's scopes (the Admin Guide article
  [manage API keys](../../admin-guide/settings/manage-api-tokens.md) has no screenshot yet).
- Visual wanted: the generated HTML API reference open in a browser, and the Postman collection
  imported into Postman.

---

## The entity API

```
GET    /cbx-api/v1/                          what this store exposes
GET    /cbx-api/v1/{entity}                  a page of records
POST   /cbx-api/v1/{entity}                  create                      -> 201
GET    /cbx-api/v1/{entity}/{id}             one record
PATCH  /cbx-api/v1/{entity}/{id}             change some fields          -> 200
DELETE /cbx-api/v1/{entity}/{id}             delete                      -> 200
```

`{entity}` is any name the index lists — the same registry the type generator walks, so the entity list
and the shipped schemas cannot disagree. Each entity's model declares which operations make sense for
it, which is how one-row entities like the store record narrow to list/read/update rather than
pretending a second one could be created.

- [The entity API — endpoints, records, translations, coverage](../../technical/com_configbox_entity_api.md#2-the-endpoints)
- [How a request becomes a record, from the inside](../../technical/com_configbox_http_api.md)

The registry grows with the product: companies (sales partners and companies that buy for
themselves), regional sales managers, a sales partner's product rates and territories, quotes, orders
and webhooks are entities like any other.

## Commerce resources: one shape per record

```
GET    /cbx-api/v1/commerce                          the resources this token may read
GET    /cbx-api/v1/commerce/{resources}?filter[...]  a page, filtered (incl. updatedSince)
GET    /cbx-api/v1/commerce/{resources}/{id}         one record
POST   /cbx-api/v1/commerce/{resources}              create (where the resource allows it)
PATCH  /cbx-api/v1/commerce/{resources}/{id}         change the writable fields
POST   /cbx-api/v1/commerce/{resources}/{id}/{action}  release prices, decide a request, suspend...
```

Quotes, orders, payments, companies, members, parties, addresses, account and AI-agent requests,
invitations, territories, rates, regional managers, PunchOut accounts, classic checkout orders and
the Commerce settings each have **one** representation: a quote is a quote document with its lines,
money as `{net, tax, gross, currency}` and ISO 8601 times, not the rows it is stored in. Webhooks
carry the same representation, and every resource has a JSON Schema
(`/cbx-api/v1/schemas/resources/{type}.json`). Writes and actions run through the services the back
office and the storefront use - the same checks, the same events - and each resource is
guarded by its area's scope (`orders:write`, `customers:write`, ...). The raw quote and order rows
stay readable as entities but are no longer writable there.

- [Commerce REST resources](../../technical/com_configbox_commerce_api.md)

## One pipeline under five surfaces

This is the part worth understanding before anything else. The admin UI, the storefront, the HTTP API,
the [MCP server](mcp-server.md) and the [CLI](cli.md) converge on **shared code, not merely shared
behaviour** — one entity registry, one store pipeline, one model. A record created over HTTP is
validated exactly like one saved from an admin form, and a rejection carries the wording an operator
would have seen.

- [The four ways in, and where they converge](../../technical/com_configbox_api_surfaces.md#1-the-four-surfaces)
- [The response envelope every surface answers with](../../technical/com_configbox_api_contract.md)

## Tokens with scopes, and a format built to be caught

Bearer tokens (RFC 6750), minted from the [admin screen](admin-experience.md) or
`configbox:token:mint`. A scope is **`<area>:<level>`** — `catalog:write`, `orders:read`: nine areas
say *what* a token may touch (catalog, store, customers, orders, conversations, code, system,
materials and storefront), the levels read and write say *how*. Write covers read inside an area,
nothing carries across areas, and permission to run PHP (`code:write`) is never part of any preset.
The `storefront` area is the one for a token that shops *as one customer*; it alone has a third level,
`order`, for committing to a purchase — see [agentic procurement](agentic-procurement.md). Optional expiry,
revocation, and a last-used stamp so a token that has been dead weight for months is visible.

**Customers and sales partners make keys of their own**, for their own software, from their account
(the **API keys** section of the AI agents page). They pick a preset — *See products and prices*,
*Configure products and request quotes*, *Order - within the limits*, or for partners *read* and
*keep my customers in sync* — optionally limit the key to IP addresses, and the key acts as that one
person: `/cbx-api/v1/my` gives their own account, quotes, orders and company (with the preferred
currency), and a partner key the partner's customers. Outside `/v1/my`, the shop's MCP tools and the
API root, a customer key is refused.
→ [Customer and partner keys](../../technical/com_configbox_api_tokens_and_scopes.md#13-customer-and-partner-keys-38160)

That vocabulary replaced a blunt `read` / `write` / `admin` triple, which could only say how much a
caller could do and never what it could reach — so an integration that needed to read orders had to
be trusted with the catalog too.

Two details that matter operationally: only the SHA-256 is stored, so a token is shown once and
nothing can show it again; and the token carries a `cbx_` prefix specifically **so a secret scanner
can recognise a leaked one** — a bare random string looks like nothing to a scanner.

- [API tokens and scopes](../../technical/com_configbox_api_tokens_and_scopes.md) — the areas,
  the rules that govern them, the presets, and where tokens are minted
- [Authentication, expiry, and the stance on CORS and rate limiting](../../technical/com_configbox_entity_api.md#5-authentication)
- [Admin Guide: manage API keys](../../admin-guide/settings/manage-api-tokens.md) ·
  `configbox:token:scopes` prints the whole vocabulary from the running code

## The description is generated, so it cannot lie

`GET /cbx-api/v1/openapi.json` (public, no key) returns an **OpenAPI 3.1** document assembled per
request, and `GET /cbx-api/v1/docs` renders it with Swagger UI, where "Try it out" takes a key. The
document `$ref`s the JSON Schemas the API itself serves. 3.1 rather than 3.0 because 3.1 uses JSON Schema 2020-12
unchanged — which is exactly what CBX ships — so nothing is lossily converted on the way out.

Three schemas per entity, and the distinction is deliberate: `<Entity>Read` (a full record),
`<Entity>Write` (what a create or update may send), `<Entity>ListRow` (a listing row — the listing
columns only). `ListRow` is derived from the same method the admin list uses, so a collection read and
its description cannot drift.

The document endpoints are the **one deliberate exception** to the response envelope: an OpenAPI
document and a JSON Schema have their own root-level contracts, and their consumers are other people's
tools, which do not unwrap envelopes.

- [Discovery: why 3.1, why per-request, and why these two endpoints answer bare](../../technical/com_configbox_entity_api.md#6-discovery)
- [Type generation — the single pass that produces schemas and PHP record classes together](../../technical/com_configbox_type_generation.md)

## Take the description with you

`configbox:api:export` writes the same description to disk in three shapes: the **OpenAPI document**, a
**Postman collection**, and a **browsable HTML reference**. Useful when the people who need the API are
not the people who have a token for the live store.

- [`configbox:api:export`, and the `--live-site` caveat](../../technical/com_configbox_cli_commands.md#1-the-commands)
- [The four ways in](../../technical/com_configbox_api_surfaces.md#1-the-four-surfaces) — which also
  ships the same map as a diagram, `technical/com_configbox_api_wiring.html`, in the component itself

## The runtime API: a configuration without a browser

A different surface with different rules, and the one to reach for if you are building a client that
*configures* rather than *authors*. Fetch the configuration, set a selection, preview one without
committing it, ask why a question is unavailable, add the result to the cart — all with an HTTP client
and a cookie jar, no HTML parsing.

It is the same code the configurator page runs on, which is why the [chat advisor](ai-assistant.md)
could be built as just another client of it.

- [The runtime API](../../technical/com_configbox_runtime_api.md)
- [The headless configurator, normatively](../../technical/com_configbox_api_contract.md)
- [How the storefront's own JavaScript talks to the server](../../technical/com_configbox_frontend_requests.md)

## Where the surface stops

The entity API's documentation includes a section titled *Coverage, honestly* — what is exposed, what
is not, and why. Worth reading before scoping an integration against it.

- [Coverage, honestly](../../technical/com_configbox_entity_api.md#8-coverage-honestly)

---

*Next: [the CLI](cli.md) · [the MCP server](mcp-server.md) ·
[back to Latest features](README.md)*
