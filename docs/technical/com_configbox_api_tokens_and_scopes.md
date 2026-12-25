# com_configbox — API tokens and scopes

> **Audience:** developers integrating with CBX, and the admins who hand them tokens ·
> **Scope:** the one credential every API caller presents, and the vocabulary that says what it
> may do · **Since:** 3.8.17 (the `<area>:<level>` vocabulary; tokens themselves since 3.7.2)

**TL;DR** — A caller of the REST API (`/cbx-api/v1/…`) or of MCP over HTTP (`/cbx-api/mcp`)
presents a **bearer token**. A token carries **scopes**, each `<area>:<level>` — `catalog:write`,
`orders:read`. Twelve areas say *what* the token may touch (seven core ones in §3, the rest after it); two levels say *how*. Write covers read
within an area; nothing carries across areas; every token can read store configuration; and
permission to run PHP (`code:write`) is never part of any bundle. Tokens are minted in the admin
(**ConfigBox → Automation → API Keys**) or on the CLI (`configbox:token:mint`), shown once, and revoked
permanently. `configbox:token:scopes` prints this whole vocabulary from the running code.

---

## 1. What a token is

```
cbx_<id>_<secret>
 |    |     |
 |    |     +-- 43 characters of CSPRNG output. Never stored - only its SHA-256 is.
 |    +-------- the row id, so verifying is one indexed read and not a table scan
 +------------- a fixed prefix, so a leaked token is RECOGNISABLE as one by a secret scanner
```

A token is presented as a standard bearer credential (RFC 6750):

```
Authorization: Bearer cbx_12_XNySf3kCGeGmN4TUkU6gzkDEzgEUWzmQwtm9fww
```

- **Shown once.** Only the hash is kept, so nothing can display it again — not the admin screen,
  not the CLI, not a support engineer with database access. Lost it? Revoke and mint another.
- **Expires** optionally, at the start of a UTC day. Prefer an expiry for anything run by an
  outside party: a token that ends by itself does not rely on anyone remembering to revoke it.
- **Revoked** permanently. The row stays, so the record of what existed survives; the caller is
  shut out on its next request.
- **Last used** is recorded (best-effort) so the "nobody uses this any more" conversation has data.

A token is for **software**. Staff log in to the admin with their own account; a token never opens
an admin screen.

## 2. Where tokens are minted

**In the admin** — **ConfigBox → Automation → API Keys → Add**. Name it after its holder, tick the scopes in
the grid (or use a button under **Presets:**), optionally set an expiry, save. The screen shows the new
token *once* in a warning panel; copy it there. The admin-guide article
`docs/admin-guide/settings/manage-api-tokens.md` walks a store admin through it in plain language,
and the same screen's help drawer shows it in place.

**On the CLI** — from the site root, under the site's own PHP:

```bash
php cli/joomla.php configbox:token:mint "catalog assistant" --preset=author
php cli/joomla.php configbox:token:mint "fulfilment bot" --scope=orders:write --scope=customers:read
php cli/joomla.php configbox:token:mint "pricing dev" --preset=author --scope=code:write --expires="+90 days"

php cli/joomla.php configbox:token:scopes      # the vocabulary, from the code
php cli/joomla.php configbox:token:list        # what exists, with last use
php cli/joomla.php configbox:token:revoke 12
```

The token is the last line of `mint`'s output, unstyled, so `… | tail -1` captures exactly it.
Both routes call the same `ConfigboxApiTokenHelper::mint()`; there is no third way to make one.

## 3. The seven areas

A scope is `<area>:<level>`. The area is what a token touches; the level is how.

| Area | Holds | Entities | Grantable |
|---|---|---|---|
| `catalog` | What the shop sells: products, pages, questions, answers, lists and assignments, detail panes, media gallery items, examples, rules, formula and matrix calculations. | `product`, `page`, `question`, `answer`, `product-list`, `product-list-assignment`, `calculation`, `calculation-code`, `calculation-matrix`, `product-detail-pane`, `product-media`, `example`, plus any customization model that does not say otherwise | read, write |
| `store` | How the shop charges and delivers: settings, store identity, currencies, tax classes, shippers and shipping methods, payment methods and providers, connectors, notifications, salutations, geography, customer groups. | `settings`, `store`, `currency`, `tax-class`, `shipper`, `shipping-method`, `payment-method`, `payment-provider`, `connector`, `notification`, `salutation`, `country`, `state`, `county`, `city`, `zone`, `webhook`, `webhook-delivery`, `customer-group` | write only — **every token reads it** (§4, rule 3) |
| `customers` | People and the companies they belong to: customer records, addresses, reviews, parties and their relationships, companies (sales partners and companies that buy for themselves), a sales partner's products and territories, a product's rates per customer group, regional sales managers. | `customer`, `address`, `review`, `party`, `party-relationship`, `company`, `sales-partner-product`, `product-group-rate`, `sales-partner-territory`, `regional-sales-manager` | read, write |
| `orders` | Money that moved: sales orders, quotes, their lines and tax rates, payments. Frozen checkout snapshots — readable, and changed only through operations. | `sales-order`, `order-line`, `order-line-config`, `order-tax-rate`, `quote`, `quote-line`, `quote-line-config`, `quote-tax-rate`, `payment`, `deal-stage` | read, write |
| `conversations` | What visitors said to the advisor: conversations, turns, events, recommendations, outreaches. | `chat-conversation`, `chat-turn`, `chat-event`, `chat-outreach`, `chat-recommendation`, `chat-recommendation-evidence`, `chat-recommendation-note` | read, write |
| `code` | PHP the pricing engine evaluates: *code* calculations, and transfer packages that carry them. | — (a permission, not a record set) | write only — reading a code calculation is `catalog:read` |
| `system` | The install itself: migrations, charset, system variables, orphaned strings. | — (operations, not records) | read, write |

Twelve scopes are grantable: `catalog:read`, `catalog:write`, `store:write`, `customers:read`,
`customers:write`, `orders:read`, `orders:write`, `conversations:read`, `conversations:write`,
`code:write`, `system:read`, `system:write`.

More areas were added after these seven (`ConfigboxApiTokenHelper::getAreas()` lists all twelve):

- **`materials`** (`materials:read`, `materials:write`) - parts, part sources, kits, the materials
  lists of products and the frozen materials of orders. See `com_configbox_materials_lists.md`.
- **`access`** (`access:read`, `access:write`) - API keys and PunchOut accounts: who and what may
  connect to the store. Like `code:write`, never part of a preset - a key that may mint keys is
  spelled out by hand.
- **`storefront`** (`storefront:read`, `storefront:write`, `storefront:order`) - a token that shops
  *as one customer*: it drives the configurator, the cart and quotes with that customer's prices.
  `order` is a third level that exists only here: it commits the customer to a purchase (accepting
  a quote, placing an order) and covers write and read. A token holds storefront scopes **or**
  back-office ones, never both. See `com_configbox_storefront_mcp.md`.
- **`account`** (`account:read`, `account:write`) and **`partner`** (`partner:read`, `partner:write`) - since
  3.8.160, the person's own account behind `/cbx-api/v1/my`: their quotes, orders and company
  (`account`), and a sales partner person's customers (`partner`). `account:write` (3.8.260) adds
  the person's own webhooks (`/my/webhooks`, `com_configbox_customer_webhooks.md`). Like `storefront` they act as
  one person (`getPartyAreas()`) and need a bound token. See §13.

The employees of a company are deliberately not an API entity: they are managed in the company's
form in the back office.

**Commerce resources** (`/cbx-api/v1/commerce/...`, [com_configbox_commerce_api.md](com_configbox_commerce_api.md))
use the same areas: `quote`, `order`, `payment` and `checkout-order` are `orders`; `company`,
`member`, `party`, `address`, `account-request`, `agent-request`, `agent-connection`,
`invitation`, `territory`, the rates, `regional-manager` and `punchout-account` are `customers`;
the Commerce settings are `store` (so every token reads them). Reading needs `<area>:read`; a PATCH,
a create, a delete and every action (release prices, decide a request, suspend a company) need
`<area>:write`. Since 3.8.78 the `orders` entities (`quote`, `sales-order`, their lines and tax
rates, `payment`) are list/read only - `orders:write` changes a quote or an order through its
resource, never its rows.

**Why areas and not verbs.** The first vocabulary was `read` / `write` / `admin`. It split by what a
token *does*, and the boundaries that matter run by what it *touches*: a catalog browser must not
dump customer addresses, an order-fulfilment token must not run migrations, and authoring a product
must not include writing PHP the engine evaluates. Every one of those is a subject boundary a verb
vocabulary cannot express. The pattern is Shopify's (`read_products` / `write_products`) and Stripe's
restricted keys (a matrix of resources × none/read/write) — the closest prior art for a shop.

## 4. The four rules

These are the entire model. They live in one function, `ConfigboxApiTokenHelper::grantIncludes()`,
which the REST controller and the MCP server both consult — so HTTP tokens and stdio runs cannot
disagree about what a grant means.

```mermaid
flowchart LR
  REST["REST\nGET /cbx-api/v1/customer/7"] -- "customers:read ?" --> G
  MCPH["MCP over HTTP\ncbx_get_entity customer"] -- "customers:read ?" --> G
  STDIO["MCP over stdio\n--preset=fulfilment"] -- "customers:read ?" --> G
  G["grantIncludes(granted, scope)\n1 write ⊇ read within the area\n2 nothing across areas\n3 store:read is the floor"]
  G -- "yes" --> OK["the model runs"]
  G -- "no" --> NO["403 INSUFFICIENT_SCOPE\nor a tool error naming the scope"]
```

1. **Within an area, write implies read.** `catalog:write` can describe, list and get the catalog. A
   token is stored as the highest level per area: minting `catalog:read,catalog:write` stores
   `catalog:write`.
2. **Across areas, nothing implies anything.** Seven independent switches. `read,admin`-style
   ladders are gone: `orders:write` says nothing about the catalog, and `customers:write` nothing
   about orders.
3. **`store:read` is the floor.** Every token has it, ungranted and unrevokable — it is not a scope
   `mint` accepts. Currencies, tax classes, shipping methods and countries are the vocabulary every
   other area is expressed in; a token that could not read them could not make sense of a price, a
   product or an address. The floor is safe **only because credential-bearing fields are
   `apiSensitive`** and never returned by any read — a payment method's provider parameters, a
   payment provider's settings, the licence key, the AI and MaxMind keys. A model that adds a
   secret to a store-area entity must mark it, or the floor hands it to every token.
4. **`code:write` is never enough on its own.** Writing a *code* calculation needs `catalog:write`
   **and** `code:write`; importing a transfer package that carries code calculations needs both too.
   `cbx_check_product_package` reports `carriesCode` and the scopes still needed before anything is
   written. No preset includes `code:write` — it is always spelled out by hand.

## 5. Presets

A preset is a name `mint` expands to a scope list **and then forgets**. The token row stores the
explicit scopes, so a preset can be renamed or retired without touching a token, and there is never
a second vocabulary to keep in sync.

| Preset | Scopes | For |
|---|---|---|
| `author` | `catalog:write` | Building and maintaining the catalog. |
| `fulfilment` | `orders:write`, `customers:read` | Working orders, and seeing who they belong to. |
| `insights` | `catalog:read`, `conversations:read` | Learning from the advisor: what visitors ask, against what the catalog offers. |
| `improve` | `catalog:write`, `store:write`, `conversations:write` | Working through the recommendations in one go. |
| `production` | `materials:write`, `orders:read` | Feeding the parts catalogue from the ERP and reading the materials of orders. |
| `operator` | `store:write`, `system:write` | Keeping the install healthy: migrations, charset, shipping and tax configuration. |
| `everything` | every area but code, at write | A supervised session. Still cannot write PHP. |

`--preset` combines with `--scope`: `--preset=author --scope=code:write` is the whole ceremony for a
token that may author PHP calculations, and it is exactly enough.

## 6. What each token actually gets

The same token means the same thing on both surfaces. Over REST, an entity endpoint needs the
entity's area at the request's level (`GET` → `<area>:read`, `POST`/`PATCH`/`DELETE` →
`<area>:write`); over MCP, the generic entity tools are opened by *any* scope at their level and then
gated per entity, and every entity enum a token is handed lists only what that token may touch.

| Token | Over REST | Over MCP |
|---|---|---|
| `catalog:write` (`author`) | Full CRUD on the catalog entities; `GET` on store entities; 403 on customers, orders, conversations | The catalog and back-office tools; the write enums list the writable catalog entities (`mcp-http-transport.spec.ts` pins them); refused reading a customer (`customers:read`) and writing a code body (`code:write`) |
| `orders:write` + `customers:read` (`fulfilment`) | `GET` on orders, customers, store; 403 on products | 19 tools — describe/list/get, `cbx_set_order_status`, `cbx_poll_payments`, `cbx_list_payments` / `cbx_change_payment` (the Payments screen's manual actions), `cbx_clear_cache`, the back-office map, docs and Commerce tools, customer fields and customers' webhooks (pinned in `mcp-http-transport.spec.ts`); the generic writers are withheld because no order entity is writable |
| `catalog:read` + `conversations:read` (`insights`) | `GET` on catalog, conversations, store | The read tools with both areas in their enum; no writers |
| `store:write` + `system:write` (`operator`) | CRUD on store entities; 403 on the catalog | `cbx_apply_migrations`, `cbx_convert_charset`, …; refused `cbx_get_entity product` |
| `everything` + `code:write` | Everything | Every back-office tool except the `access` ones (keys and PunchOut accounts need `access:*`) — the list is `reference/mcp/README.md` |
| only the floor (e.g. `conversations:read`) | `GET /tax-class` 200; `GET /payment-method/1` 200 **without** `params` | Store entities readable; no credentials in any of them |

**The discovery index is filtered too:** `GET /cbx-api/v1/` lists only the entities the presenting
token may read. Any valid token may call the index; `openapi.json`, the schemas and the Swagger UI
page `/docs` are public (no token) — they describe structure, not data.

## 7. Refusals

| Situation | REST | MCP |
|---|---|---|
| No token / bad token | `401` with `WWW-Authenticate: Bearer`, one message for missing, malformed, revoked and expired | `401` at the HTTP layer, before any JSON-RPC conversation |
| Token lacks the scope | `403 INSUFFICIENT_SCOPE` naming the exact scope: `This token does not carry the "orders:read" scope.` | A tool error the model can act on: `Reading "customer" needs the "customers:read" scope, and this connection carries only: catalog:write.` |
| A tool the token is not offered, called by name | — | Refused just the same — listing is a hint, the gate is next to the work |
| Code body without `code:write` | — | `Writing a code calculation is running PHP on this server, and needs the "code:write" scope on top of catalog:write. …` |

403 rather than 401 when the token is valid but too narrow, because retrying with the same
credentials can never help — that distinction is what a client's retry logic reads.

## 8. The audit trail

Every MCP `tools/call` writes one line to `configbox_authorization.log` (the `authorization` KLog
category, alongside every other who-was-allowed-what decision): the tool name, the caller (a token's
id and name over HTTP, `stdio` on the CLI), and the granted scopes — **never the arguments**, which
can carry a customer's address. `Last used` on the token row is the coarse version of the same
record.

## 9. The legacy names, and migration 3.8.17

`read`, `write` and `admin` are accepted by `mint` for **one release**, expanded with a printed
notice, and never stored:

| Legacy | Expands to | Why this mapping |
|---|---|---|
| `read` | `catalog:read`, `customers:read`, `orders:read`, `conversations:read`, `system:read` | It was "everything readable". Narrow it afterwards. |
| `write` | `catalog:write`, `code:write` | A `write` token could author PHP calculations; keeping that is what makes the migration lossless. **Revoke `code:write` from tokens that do not need it — most.** |
| `admin` | `store:write`, `customers:write`, `orders:write`, `system:write` | The grab-bag, unpacked into its four jobs. |

Migration `3.8.17` widens the `scopes` column to `VARCHAR(512)` and rewrites every stored token
through the same normalisation, idempotently. It logs a **warning** naming each token that came out
holding `code:write`, because that is the one line an admin should act on. A `write` token that had
no `read` widens slightly — `catalog:write` now reads the catalog, by rule 1.

## 10. For customization authors

A model that opts into the API with `getEntityName()` belongs to an area. The central map
(`ConfigboxApiTokenHelper::getEntityAreas()`) covers every stock entity and falls back to `catalog`
for one it does not know — right for the customization models that exist today (product content
such as summary-panel images), and wrong for a custom model holding customer data, which would then
be readable by any catalog token. Override `getApiArea()` on the model and return one of
`ConfigboxApiTokenHelper::AREA_*`. See `customization/com_configbox_overriding_controllers_and_models.md`.

## 11. Where the pieces live

| What | Where |
|---|---|
| The vocabulary — areas, scopes, floor, presets, entity map, `grantIncludes()` | `helpers/apitokens.php` (`ConfigboxApiTokenHelper`) |
| Mint / verify / revoke, the token format | same file |
| REST enforcement per entity | `controllers/apiv1.php` (`authenticateForEntity()`) |
| MCP enforcement per tool and per entity, tool annotations | `helpers/mcp.php` (`getToolScopes()`, `getToolAnnotations()`, `getModelForEntity()`) |
| The admin screen | `models/apitokens.php`, property type `apitokenscopes` (the grid) |
| The CLI | `configbox:token:mint`, `token:list`, `token:revoke`, `token:scopes` — `com_configbox_cli_commands.md` |
| The migration | `helpers/updates/3.8.17.php` |
| Customer and partner keys, `/v1/my` | `helpers/customerapikeys.php` (`ConfigboxCustomerApiKeys`), `helpers/apimy.php` (`ConfigboxApiMyHelper`) - §13 |
| The pinning tests | `tests/e2e-shared/specs/api/mcp-http-transport.spec.ts` (shared by all platforms); cbx-joomla's `entity-api.spec.ts`, `cli/cli-commands.spec.ts` |
| Customer keys (§13) | `tests/specs/api/customer-api-keys.spec.ts` (API-KEY-01..06), `tests/specs/frontend/customer-api-keys-area.spec.ts` (FE-APIKEY-01..02) |

## 12. Beyond the scope: order ceilings, machine clients, rate limits

**A scope says WHAT a token may do; a ceiling says HOW MUCH.** A storefront token, an OAuth
connection and a machine client can each carry `order_limit_net` - what they may order by
themselves, net per order. It is set at mint time (`--order-limit`), on the consent screen (the
customer types it next to *Allow*; it rides through code, access and refresh token), or on the
machine client. Above it nothing is refused: the order is parked as a quote and a person decides.
The rules live in `helpers/commerce2mandate.php`; `com_configbox_storefront_mcp.md` §9a has the
whole picture, including company roles and limits.

**Machine clients** (`configbox:client:create`) are OAuth clients with a secret, bound to one
customer, using the `client_credentials` grant at `/cbx-api/oauth/token` (secret by POST or HTTP
Basic). Their ids start `cbxm_`. Storefront scopes only. The customer sees one on their account
page like any other connection, and **Turn off** there switches the client off: its tokens stop and
its secret gets no new one (`invalid_client`), exactly as `configbox:client:create --revoke=<client id>` does.

**Revoking ends a connection, not a token.** A token the OAuth flow issued belongs to a connection -
one client acting for one customer (`ConfigboxApiTokenHelper::getConnectionKey()`). Revoking such a
token, by the customer (*Turn off*) or by an operator (`configbox:token:revoke`, the API Keys screen),
revokes every access token and refresh token of that connection and any authorization code not yet
exchanged; for a machine client it switches the client off. A hand-minted token has no client and is
revoked by itself, as before.

**Rate limits** (`helpers/ratelimit.php`, table `#__configbox_rate_limits`) count requests per fixed
window and answer `429` with `Retry-After`. Each is a system variable `rate_limit_<name>` holding
`<hits>/<seconds>`; `0` switches one off, anything unreadable means the default.

| Limit | Counted per | Default |
|---|---|---|
| `mcp_public` | address - MCP requests without a token | 60 / 60 s |
| `mcp_token` | connection - MCP requests with a token. The client and the customer it acts for, so a new access token (an hourly renewal, a machine client asking again) does not start a new count; a hand-minted token is counted by itself | 600 / 60 s |
| `oauth_token` | address - the token endpoint | 60 / 60 s |
| `oauth_register` | address - dynamic client registration | 10 / 3600 s |
| `punchout_setup` | address - PunchOut entries (OCI and cXML) | 30 / 60 s |
| `catalog_feed` | address - `llms.txt` and the server card | 30 / 60 s |
| `customer_key` | key - every request with a customer or partner key (§13) | 120 / 60 s |

The same table also counts what is not the API: `invitation` (an invitation's landing page, 30 / 600 s),
`signin` (300 / 600 s) and `signin_second_step` (10 / 900 s, per account), and the dealer locator's
`locator_search` (60 / 300 s) and `locator_contact` (5 / 3600 s), and `review` (product reviews written on the
storefront, 5 / 3600 s). `ConfigboxRateLimitHelper::DEFAULTS` is the list.

The address is `REMOTE_ADDR` and nothing else: a forwarded-for header is the caller's to write. A
store behind a proxy that does not pass the client address through sees one caller and should raise
or switch off the per-address limits.

## 13. Customer and partner keys (3.8.160)

Customers and sales partner people make API keys for their own software in their account (the
section **API keys** of the AI agents page, `views/agentaccess`). They are rows of the same table
with `kind = 'customer'`, bound to one person (`cb_user_id`), made by `ConfigboxCustomerApiKeys::issue()`
- which calls `mint()` - and checked by the same `verify()`. Migration 3.8.160 adds `kind`, `level`
(the preset), `allowed_ips` and `issued_by_user_id`.

### Use cases and the presets they need

| Who | Uses the key for | Preset | Scopes |
|---|---|---|---|
| Customer's ERP | Keeps prices and its own quote / order status up to date | `read` - See products and prices | `storefront:read`, `account:read` |
| Company admin's sync script | Reads the company and its people | `read` | `storefront:read`, `account:read` (people and limits stay a form - see "Not covered") |
| Buyer's purchasing tool | Configures products, requests quotes, registers its webhooks | `quotes` - Configure products and request quotes | `storefront:write`, `account:write` |
| Buyer's agent with authority | Orders within the order limits | `orders` - Order - within the limits | `storefront:order`, `account:write` |
| Sales partner's report / CRM | Catalog with partner prices, its customers and their quotes / orders | `partner_read` | `storefront:read`, `account:read`, `partner:read` |
| Sales partner's CRM or shop | The above, pushes its end customers, registers its webhooks | `partner_sync` | `storefront:read`, `account:write`, `partner:write` |
| Anything else | The scopes one by one | `custom` | any of the party-side scopes |
| Agency building a partner's website configurator | The headless runtime | none | the runtime API is session-based and public; no key |

The first four presets carry the names of the agent levels (`helpers/agentpermission.php`: See
products and prices < Configure products and fill the cart < Configure products and request quotes
< Order - within the limits); `configure` (`storefront:write`, `account:read`) is the second.
`configure` and `quotes` hold the same scopes today; the preset is stored in `level` so the MCP
tool narrowing by agent level can tell them apart.

### Preset to scope matrix

| Preset | `storefront:read` | `storefront:write` | `storefront:order` | `account:read` | `account:write` | `partner:read` | `partner:write` |
|---|---|---|---|---|---|---|---|
| `read` | x | | | x | | | |
| `configure` | (x) | x | | x | | | |
| `quotes` | (x) | x | | (x) | x | | |
| `orders` | (x) | (x) | x | (x) | x | | |
| `partner_read` | x | | | x | | x | |
| `partner_sync` | x | | | (x) | x | (x) | x |

`account:write` came into `quotes`, `orders` and `partner_sync` with 3.8.260 (keys made before keep
`account:read`; a new key carries it): the presets that change something may register webhooks.

(x) = covered by a higher level of the same area. The partner presets are offered only to a
person of an approved sales partner; "Order" only when Commerce takes orders.

### The checks, in order

1. **Router gate** (`ConfigboxControllerApiv1::authenticateAnyScope()`, the one place every REST,
   commerce, materials and MCP request authenticates): a `kind = 'customer'` token is refused
   `403 CUSTOMER_KEY_NOT_ALLOWED` unless the route is `/v1/my...`, the API root or the MCP
   endpoint. Default deny: a new route is closed to customer keys until it opts in.
2. **Address list** - `403 ADDRESS_NOT_ALLOWED` when `allowed_ips` is set and `REMOTE_ADDR` is not
   in it (IPv4 / IPv6 addresses and CIDR ranges, at most 20).
3. **The holder** - the account still exists and is not a temporary one (`403 KEY_HOLDER_GONE`);
   `ConfigboxAgentAccess::mayUseAgents()` still allows it - store switch, account block, company
   denial (`403 API_ACCESS_NOT_ENABLED`); a key a company admin made for a colleague stops when the
   maker is no longer that company's admin (`403 KEY_ISSUER_NOT_ADMIN`).
4. **Rate limit** `customer_key`, per key, 120 / 60 s, with `RateLimit-Limit` / `RateLimit-Remaining`.
5. **Scopes** - each `/my` route needs its scope (`INSUFFICIENT_SCOPE` otherwise).
6. **Rows** - `/my/quotes` and `/my/orders` read through `ConfigboxApiRepresentation` with the
   party viewer: the person's own and their colleagues' documents, and for `partner:read` the
   partner's customers' (`Commerce2QuoteService::visibilityCondition`). Anything else is `404` -
   never `403`, so a key does not learn that a number exists. `/my/customers/{id}` is `404` unless
   `ConfigboxCommerce2Party::agentOwnsCustomer()`.

The MCP endpoint needs no extra rule: a customer key holds only party-side scopes, so only the
`cbx_shop_*` tools are listed and every back-office tool refuses for want of scope.

### The `/my` routes

| Route | Scope | |
|---|---|---|
| `GET /v1/my` | any | The person, company (with role), sales partner, the key (preset, scopes, expiry) and links |
| `GET /v1/my/quotes`, `/my/quotes/{id}` | `account:read` | Own and colleagues' quotes; with `partner:read` also the partner's customers' |
| `GET /v1/my/orders`, `/my/orders/{id}` | `account:read` | The same for orders |
| `GET /v1/my/company` | `account:read` | The person's company record |
| `GET /v1/my/customers`, `/my/customers/{id}` | `partner:read` | A sales partner's customers |
| `POST /v1/my/customers`, `PATCH /v1/my/customers/{id}` | `partner:write` | Add / change a customer of the partner |
| `GET /v1/my/webhooks`, `/my/webhooks/{id}` | `account:read` | The person's own webhooks (one: with its last 20 deliveries) |
| `POST /v1/my/webhooks`, `PATCH`/`DELETE /my/webhooks/{id}`, `POST /my/webhooks/{id}/test` | `account:write` | Register (the secret once), change / pause, delete, test - see `com_configbox_customer_webhooks.md` |

Lists take `limit` (1-200, default 50) and `offset`.

### The back office

API Keys is the overview of every key: the store's, the customers' and the API keys of system
accesses (`#__cbx_machine_access.api_key_token_id`). The hourly OAuth access tokens of agent and
system connections (`client_id` set, not an access's API key) are left out - they end with their
connection. An edit never changes `kind` or `cb_user_id` (the model keeps the stored values), and
refuses a mixed grant: a bound key holds only party-side scopes, an unbound key none.

The columns that are not columns of the table are **facets** (`KenedoPropertyApitokenfacet`,
`external/kenedo/properties/apitokenfacet.php`): an SQL expression selected with the record and
filtered in the same query (a `loadValue` callback gets no WHERE), over four joins the model
declares once (`ConfigboxModelApiTokens::getFacetJoins()`):

| Facet | Value | Joins |
|---|---|---|
| `key_kind` | `store`, `store_customer` (bound, made on the CLI), `customer`, `system` | `tok_access` |
| `owner_type` | `store` (unbound), `partner`, `company`, `customer` (no company) | `tok_owner`, `tok_company` |
| `owner_company` | the `#__cbx_company` id (filter only) | `tok_company` |
| `made_by` | display only - `created_via` + the maker | `tok_maker`, back-office user names |
| `status` | `active`, `expired`, `revoked` | - |
| `search` | filter only: name, owner name/e-mail/company, access name | all |

`tok_company` is the company the owner works at (`works_at`, valid), a sales partner first, or whose
own party the owner is.

**Who made it, who revoked it (migration 3.8.255).** `created_via` (`backoffice`, `cli`, `customer`,
`system`; `''` = not recorded) and `created_by_user_id` (the back-office user's platform id) are
written by `ConfigboxApiTokenHelper::recordMaker()` right after each path that makes a KEY (back
office, CLI, customer area, a system access's API key) - not for the hourly OAuth access tokens,
which are not in the overview. The migration fills `customer` and `system` for older keys, which is
knowable. Back-office and
CLI keys made before it stay `''` and show a dash with "Not recorded for keys made before 14 Dec
2026". `revoke()` takes `$by` (`store`, `owner`, `company_admin`), `$byUserId` (platform
id for the store, cb user id otherwise) and the store's `$reason`, and writes `revoked_at`,
`revoked_by`, `revoked_by_user_id`, `revoke_reason` once (a second revoke keeps the first's facts).
The form's Revoked box records the store too (`ConfigboxModelApiTokens::afterStore()`). The customer
area shows "Revoked by the store" and the reason.

The back-office ids are `ConfigboxBackOfficeAccounts::getCurrentUserId()` and are named with
`ConfigboxBackOfficeAccounts::getFullName()`: `created_via` `backoffice` and `revoked_by` `store` already
say that the id is a back-office user's, so no other column is needed. On **Magento** that is an admin
user, apart from the customers (until 4.1 the storefront's customer - nobody in the admin - was recorded,
and the list named nobody; those keys keep no name).

**Revoke from the list.** Row button and the toolbar task `revokeKeys`, both through
`configbox/adminApiTokens`: `revokePreview` (the active keys among the ids, by name and owner, and
the dialog's words) then `revokeKeys` (ids, reason). A system access's API key is a token of the
access's OAuth client, and `revoke()` of a client token ends the client (`endConnection()`) - which
would leave an access that says active and cannot sign in. So `revokeKeys` records the key's
who/why (`markRevoked()`) and then ends the ACCESS (`ConfigboxMachineAccess::revoke($id, 'store')`,
with its existing "access ended" mail); the dialog says so next to such a key. There is no mail for
a revoked customer key - none existed to reuse.

### Not covered yet

- Company admin **write** (people, order limits) over the API - would come under `account:write`, which so far opens only the person's own webhooks.
- A partner creating **quotes for a customer** over REST - possible today through the storefront
  MCP tools with a `quotes` key acting for the partner person, not through `/my`.
- `/my/addresses`, commission figures.

Related reading: `com_configbox_api_surfaces.md` (the four ways in), `com_configbox_entity_api.md`
(using REST), `com_configbox_mcp_server.md` (using MCP), `admin-guide/settings/manage-api-tokens.md`
(the store admin's view of the same screen).
