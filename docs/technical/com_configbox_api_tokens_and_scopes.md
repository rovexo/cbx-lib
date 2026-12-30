# com_configbox — Keys and what they may do

> **Audience:** developers integrating with CBX, and the admins who hand them keys · **Scope:** the one credential every caller
> presents, and what it may do · **Since:** 4.2.0 (the permissions; keys themselves since 3.7.2)

**TL;DR** — A caller of the REST API (`/cbx-api/v1/…`) or of MCP over HTTP (`/cbx-api/mcp`) presents a **key** as a bearer token; a
command runs with one too. A key holds **permissions**, the same words as the roles of the staff: `catalog:manage`,
`orders:view` ([permissions](com_configbox_permissions.md)). Manage covers view within an area, and nothing carries across areas.
Keys are made in the back office (**Automation → Keys**) or with `cbx:key:create`, shown once and revoked for good. The code calls a
key a token and its permissions scopes.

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
- **Expires** optionally, at the start of a UTC day; the date must be in the future. Prefer an expiry for anything run by an
  outside party: a token that ends by itself does not rely on anyone remembering to revoke it.
- **Ends with the customer** it acts for, when it is bound to one: while the account is blocked or suspended, and once
  it is deleted, the token is refused like an unknown one (`BoundCustomers`). It works again when the account does.
- **Revoked** permanently. The row stays, so the record of what existed survives; the caller is
  shut out on its next request.
- **Last used** is recorded (best-effort) so the "nobody uses this any more" conversation has data.

A key is for **software**. It never opens a screen of the back office.

**Four kinds:**

| Kind | Works for | May do |
|---|---|---|
| Personal key | a member of staff | what its owner may do at that moment, narrowed by what is written in the key; a year at most |
| Store key | the store | what is written in it; it names a contact person |
| Server key | the console of this server | everything, or what is written in it. The API and MCP refuse it |
| Customer key | a customer or a person of a sales partner | their own data (§13) |

## 2. Where keys are made

**In the back office** — **Automation → Keys**, with a tab per kind. The article
[Manage keys](../admin-guide/settings/manage-api-tokens.md) walks through it.

**On the command line:**

```bash
php cli/joomla.php cbx:key:create "catalog assistant" --preset=author
php cli/joomla.php cbx:key:create "fulfilment bot" -p orders:manage -p customers:view --contact=anna
php cli/joomla.php cbx:key:permissions      # the permissions and presets, from the code
php cli/joomla.php cbx:key:list
php cli/joomla.php cbx:key:revoke 12
```

The key is the last line of the output, so `… | tail -1` takes exactly it. Both ways call
`ConfigboxApiTokenHelper::mint()`, and neither makes a key that may do more than whoever makes it.

## 3. The areas

| Area | Records |
|---|---|
| `catalog` | `product`, `page`, `question`, `answer`, `product-list`, `product-list-assignment`, `calculation`, `calculation-code`, `calculation-matrix`, `product-detail-pane`, `product-media`, `example` |
| `materials` | parts, part sources, kits, materials lists (`com_configbox_materials_lists.md`) |
| `quotes` | `quote`, `quote-line`, `quote-line-config`, `quote-tax-rate` |
| `orders` | `sales-order`, `order-line`, `order-line-config`, `order-tax-rate` |
| `payments` | `payment`, `tax-exemption` |
| `customers` | `customer`, `address`, `review`, `party`, `party-relationship`, `company`, `sales-partner-product`, `sales-partner-territory`, `product-group-rate`, `regional-sales-manager` |
| `conversations` | `chat-conversation`, `chat-turn`, `chat-event`, `chat-outreach`, `chat-recommendation` with its evidence and notes |
| `settings` | `settings`, `store`, `eu-vat-rate`, `shipper`, `carrier-account`, `shipping-method`, `payment-method`, `payment-provider`, `notification`, and changing the basic lists |
| `connections` | `webhook` (read with manage: its address can be a secret), `webhook-delivery` (what was sent is empty without manage) |
| `system` | updates, repairs, system variables, orphaned texts |
| `code` | `connector`; writing a PHP calculation or a package that carries one |

**The basic lists** — `currency`, `tax-class`, `salutation`, `country`, `state`, `county`, `city`, `zone`, `customer-group`, `deal-stage` —
are read by every key of the store: the words prices and addresses are written in.

**Separate permissions**, in no area and in no preset: `customers:approve`, `orders:approve`, `quotes:price`,
`customers:privacy`.

**A customer's key** holds other areas: `shop` (`view`, `manage`, `order`), `account` (`view`, `manage`), `company` (`view`) and
`partner` (`view`, `manage`). They act as one person and need a key bound to that person. A key holds these **or** permissions of the
store, never both. `shop:order` commits the customer to a purchase.

The employees of a company are not an API record: they are managed in the company's form.

**Commerce resources** (`/cbx-api/v1/commerce/...`, [com_configbox_commerce_api.md](com_configbox_commerce_api.md)) use the same
areas. Reading needs `view`; a PATCH, a create, a delete and every action need `manage`, or the separate permission where the
action decides a request or sets a price. The records of quotes, orders and payments are list and read only: they change
through their resource, never by their rows.

## 4. The rules

They live in `ScopeGrants` (`ConfigboxApiTokenHelper::grantIncludes()`), which REST, MCP and the console all ask.

1. **Manage includes view** in the same area. A key is stored with the highest level per area.
2. **Nothing across areas.** `orders:manage` says nothing about customers.
3. **Fields with credentials are never returned**, whatever a key holds: they are `apiSensitive`. A model that adds a secret must
   mark it.
4. **`code:manage` is not enough on its own.** Writing a PHP calculation or importing a package that carries one also needs
   `catalog:manage`. `cbx_check_product_package` says so before anything is written.
5. **A personal key is asked again at every request:** its owner's rights now, and what is written in the key.

## 5. Presets

A preset is expanded when the key is made and then forgotten. A preset that changes later changes no key.

| Preset | Permissions | For |
|---|---|---|
| `author` | `catalog:manage` | Building and maintaining the catalogue |
| `fulfilment` | `orders:manage`, `customers:view` | Working orders |
| `erp` | `quotes:view`, `orders:manage`, `payments:manage`, `customers:manage` | Exchange with the ERP |
| `website` | `catalog:view` | Products and prices for a website |
| `reading` | `view` on every area except connections, system and code | Reports |
| `production` | `materials:manage`, `orders:view` | The parts catalogue from the ERP, the materials of orders |
| `insights` | `catalog:view`, `conversations:view` | What visitors ask, against what the catalogue offers |
| `improve` | `catalog:manage`, `conversations:manage`, `settings:manage` | Working through the recommendations |
| `translate` | `catalog:manage`, `settings:manage` | Translating the store |
| `operator` | `settings:manage`, `system:manage` | Updates, repairs, configuration |
| `everything` | `manage` on every area except connections and code | A supervised session |

`--preset` combines with `--permission`: `--preset=author -p code:manage` may write PHP calculations.

## 6. The same key on both surfaces

Over REST a request needs the area of the record: `GET` asks for `view`, `POST`, `PATCH` and `DELETE` for `manage`. Over MCP each tool
names what it needs, and the tools for records are checked per record: a key sees only the tools and records it may use. The tools
with their permissions: `reference/mcp/README.md`.

`GET /cbx-api/v1/` lists only the records the key may read. `openapi.json`, the schemas and `/docs` are public: they describe
structure, not data.

## 7. Refusals

| Situation | REST | MCP |
|---|---|---|
| No token / bad token | `401` with `WWW-Authenticate: Bearer`, one message for missing, malformed, revoked and expired | `401` at the HTTP layer, before any JSON-RPC conversation |
| Token lacks the scope | `403 INSUFFICIENT_SCOPE`, naming the permission the key does not hold | A tool error the model can act on: `Reading "customer" needs the "customers:view" scope, and this connection carries only: catalog:manage.` |
| A tool the token is not offered, called by name | — | Refused just the same — listing is a hint, the gate is next to the work |
| Code body without `code:manage` | — | `Writing a code calculation is running PHP on this server, and needs the "code:manage" scope on top of catalog:manage. …` |

403 rather than 401 when the token is valid but too narrow, because retrying with the same
credentials can never help — that distinction is what a client's retry logic reads.

## 8. The audit trail

Every MCP `tools/call` writes one line to `configbox_authorization.log` (the `authorization` KLog
category, alongside every other who-was-allowed-what decision): the tool name, the caller (a token's
id and name over HTTP, `stdio` on the CLI), and the granted scopes — **never the arguments**, which
can carry a customer's address. `Last used` on the token row is the coarse version of the same
record.

## 9. The update to 4.2

The update ends every key of the store and of customers made before it; the list says so. Access of systems (OAuth clients) keeps working, with
its permissions under the new names. The names `read`, `write`, `admin` and the areas `store`, `access` and `storefront` are not accepted
any more.

## 10. For customization authors

A model that opts into the API with `getEntityName()` names its area with `getApiArea()`. **A record that names none is closed**: no
key opens it, and the answer (`403`) says why. An area of the store's own works here too. See
`../customization/com_configbox_permissions.md` and
`../customization/com_configbox_overriding_controllers_and_models.md`.

## 11. Where the pieces live

| What | Where |
|---|---|
| The vocabulary — areas, scopes, floor, presets, entity map, `grantIncludes()` | `src/Api/Tokens/` (`TokenScopes`, `ScopeGrants`, `ScopePresets`, `EntityAreas`); `helpers/apitokens.php` (`ConfigboxApiTokenHelper`) forwards |
| Make / check / revoke a key | `src/Api/Tokens/` (`NewTokens`, `TokenRevocation`, `TokenSecrets`) |
| Personal, store and server keys, the console's gate | `src/Api/Keys/` |
| REST enforcement per entity | `src/Api/Controllers/ApiV1Controller.php` (`authenticateForEntity()`) |
| MCP enforcement per tool and per entity, tool annotations | `helpers/mcp.php` (`getToolScopes()`, `getToolAnnotations()`, `getModelForEntity()`) |
| The screens | `src/Api/Views/Admin/ApiTokensView.php` and its siblings, one per tab |
| The CLI | `cbx:key:create`, `key:list`, `key:revoke`, `key:permissions`, `key:server` — `com_configbox_cli_commands.md` §1.10 |
| Customer and partner keys, `/v1/my` | `helpers/customerapikeys.php` (`ConfigboxCustomerApiKeys`), `helpers/apimy.php` (`ConfigboxApiMyHelper`) - §13 |
| Tests | `tests/php/unit/Api/` |

## 12. Beyond the scope: order ceilings, machine clients, rate limits

**A scope says WHAT a token may do; a ceiling says HOW MUCH.** A storefront token, an OAuth
connection and a machine client can each carry `order_limit_net` - what they may order by
themselves, net per order. It is set at mint time (`--order-limit`), on the consent screen (the
customer types it next to *Allow*; it rides through code, access and refresh token), or on the
machine client. Above it nothing is refused: the order is parked as a quote and a person decides.
`ConfigboxApiTokenHelper::mint()` takes 0 (and nothing) as "no ceiling"; an amount above 0 that rounds to
0.00 (0.004, say) is refused - stored, it would be a ceiling of nothing. A token of the OAuth flow
(`mintForOauth()`) is checked like every other customer's token: only scopes that act as one person
(`shop:*`, `account:*`, `partner:*`), and the customer has to exist.
The rules live in the services under `src/Customer/Mandates/`, `src/Customer/BuyingCompanies/` and `src/Sales/Approvals/Company/` (old names: `ConfigboxCommerce2Mandate` in `helpers/commerce2mandate.php`); `com_configbox_storefront_mcp.md` §9a has the
whole picture, including company roles and limits.

**Machine clients** (`configbox:client:create`) are OAuth clients with a secret, bound to one
customer, using the `client_credentials` grant at `/cbx-api/oauth/token` (secret by POST or HTTP
Basic). Their ids start `cbxm_`. Permissions of `shop` only. The customer sees one on their account
page like any other connection, and **Turn off** there switches the client off: its tokens stop and
its secret gets no new one (`invalid_client`), exactly as `configbox:client:create --revoke=<client id>` does.

**Revoking ends a connection, not a token.** A token the OAuth flow issued belongs to a connection -
one client acting for one customer (`ConfigboxApiTokenHelper::getConnectionKey()`). Revoking such a
token, by the customer (*Turn off*) or by an operator (`cbx:key:revoke`, the Keys screen),
revokes every access token and refresh token of that connection and any authorization code not yet
exchanged; for a machine client it switches the client off. A hand-minted token has no client and is
revoked by itself, as before.

**Rate limits** (`helpers/ratelimit.php`, table `#__cbx_rate_limits` (old name `#__configbox_rate_limits`)) count requests per fixed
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
`signin` (300 / 600 s), `staff_signin` (20 / 900 s, per user name) and `signin_second_step` (10 / 900 s, per account), and the dealer locator's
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
| Customer's ERP | Keeps prices and its own quote / order status up to date | `read` - See products and prices | `shop:view`, `account:view` |
| Company admin's sync script | Reads the company and its people | `read` | `shop:view`, `account:view` (people and limits stay a form - see "Not covered") |
| Buyer's purchasing tool | Configures products, requests quotes, registers its webhooks | `quotes` - Configure products and request quotes | `shop:manage`, `account:manage` |
| Buyer's agent with authority | Orders within the order limits | `orders` - Order - within the limits | `shop:order`, `account:manage` |
| Sales partner's report / CRM | Catalog with partner prices, its customers and their quotes / orders | `partner_read` | `shop:view`, `account:view`, `partner:view` |
| Sales partner's CRM or shop | The above, pushes its end customers, registers its webhooks | `partner_sync` | `shop:view`, `account:manage`, `partner:manage` |
| Anything else | The scopes one by one | `custom` | any of the party-side scopes |
| Agency building a partner's website configurator | The headless runtime | none | the runtime API is session-based and public; no key |

The first four presets carry the names of the agent levels (`helpers/agentpermission.php`: See
products and prices < Configure products and fill the cart < Configure products and request quotes
< Order - within the limits); `configure` (`shop:manage`, `account:view`) is the second.
`configure` and `quotes` hold the same scopes today; the preset is stored in `level` so the MCP
tool narrowing by agent level can tell them apart.

### Preset to scope matrix

| Preset | `shop:view` | `shop:manage` | `shop:order` | `account:view` | `account:manage` | `partner:view` | `partner:manage` |
|---|---|---|---|---|---|---|---|
| `read` | x | | | x | | | |
| `configure` | (x) | x | | x | | | |
| `quotes` | (x) | x | | (x) | x | | |
| `orders` | (x) | (x) | x | (x) | x | | |
| `partner_read` | x | | | x | | x | |
| `partner_sync` | x | | | (x) | x | (x) | x |

`account:manage` came into `quotes`, `orders` and `partner_sync` with 3.8.260 (keys made before keep
`account:view`; a new key carries it): the presets that change something may register webhooks.

(x) = covered by a higher level of the same area. The partner presets are offered only to a
person of an approved sales partner; "Order" only when Commerce takes orders.

### The checks, in order

1. **Router gate** (`ConfigboxControllerApiv1::authenticateAnyScope()`, the one place every REST,
   commerce, materials and MCP request authenticates): a `kind = 'customer'` token is refused
   `403 CUSTOMER_KEY_NOT_ALLOWED` unless the route is `/v1/my...`, the API root or the MCP
   endpoint. Default deny: a new route is closed to customer keys until it opts in.
2. **Address list** - `403 ADDRESS_NOT_ALLOWED` when `allowed_ips` is set and `REMOTE_ADDR` is not
   in it (IPv4 / IPv6 addresses and CIDR ranges, at most 20).
3. **The holder** - is not a temporary customer (`403 KEY_HOLDER_GONE`; an account that is gone or blocked is
   refused with `401` in step 1, see "Ends with the customer" above);
   `ConfigboxAgentAccess::mayUseAgents()` still allows it - store switch, account block, company
   denial (`403 API_ACCESS_NOT_ENABLED`); a key a company admin made for a colleague stops when the
   maker is no longer that company's admin (`403 KEY_ISSUER_NOT_ADMIN`).
4. **Rate limit** `customer_key`, per key, 120 / 60 s, with `RateLimit-Limit` / `RateLimit-Remaining`.
5. **Scopes** - each `/my` route needs its scope (`INSUFFICIENT_SCOPE` otherwise).
6. **Rows** - `/my/quotes` and `/my/orders` read through `ConfigboxApiRepresentation` with the
   party viewer: the person's own and their colleagues' documents, and for `partner:view` the
   partner's customers' (`Commerce2QuoteService::visibilityCondition`). Anything else is `404` -
   never `403`, so a key does not learn that a number exists. `/my/customers/{id}` is `404` unless
   `ConfigboxCommerce2Party::agentOwnsCustomer()`.

The MCP endpoint needs no extra rule: a customer key holds only party-side scopes, so only the
`cbx_shop_*` tools are listed and every back-office tool refuses for want of scope.

### The `/my` routes

| Route | Scope | |
|---|---|---|
| `GET /v1/my` | any | The person, company (with role), sales partner, the key (preset, scopes, expiry) and links |
| `GET /v1/my/quotes`, `/my/quotes/{id}` | `account:view` | Own and colleagues' quotes; with `partner:view` also the partner's customers' |
| `GET /v1/my/orders`, `/my/orders/{id}` | `account:view` | The same for orders |
| `GET /v1/my/company` | `account:view` | The person's company record |
| `GET /v1/my/customers`, `/my/customers/{id}` | `partner:view` | A sales partner's customers |
| `POST /v1/my/customers`, `PATCH /v1/my/customers/{id}` | `partner:manage` | Add / change a customer of the partner |
| `GET /v1/my/webhooks`, `/my/webhooks/{id}` | `account:view` | The person's own webhooks (one: with its last 20 deliveries) |
| `POST /v1/my/webhooks`, `PATCH`/`DELETE /my/webhooks/{id}`, `POST /my/webhooks/{id}/test` | `account:manage` | Register (the secret once), change / pause, delete, test - see `com_configbox_customer_webhooks.md` |

Lists take `limit` (1-200, default 50) and `offset`.

### The back office

API Keys is the overview of every key: the store's, the customers' and the API keys of system
accesses (`#__cbx_machine_access.api_key_token_id`). The hourly OAuth access tokens of agent and
system connections (`client_id` set, not an access's API key) are left out - they end with their
connection. An edit never changes `kind` or `cb_user_id` (the model keeps the stored values), and
refuses a mixed grant: a bound key holds only party-side scopes, an unbound key none.

The columns that are not columns of the table are **facets** (`KenedoPropertyApitokenfacet`,
`src/Framework/Properties/Types/ApitokenfacetProperty.php`): an SQL expression selected with the record and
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
knowable. Keys made before it stay `''` and show a dash with "Not recorded for keys made before 14 Dec
2026". `revoke()` takes `$by` (`store`, `owner`, `company_admin`), `$byUserId` (platform
id for the store, cb user id otherwise) and the store's `$reason`, and writes `revoked_at`,
`revoked_by`, `revoked_by_user_id`, `revoke_reason` once (a second revoke keeps the first's facts).
The form's Revoked box records the store too (`ConfigboxModelApiTokens::afterStore()`). The customer
area shows "Revoked by the store" and the reason.

The back-office ids are `ConfigboxBackOfficeAccounts::getCurrentUserId()` and are named with
`ConfigboxBackOfficeAccounts::getFullName()`: `created_via` `backoffice` and `revoked_by` `store` already
say that the id is a back-office user's, so no other column is needed. On **Magento** that is an admin
user, apart from the customers (keys made or revoked before 4.1 name nobody there).

**Revoke from the list.** Row button and the toolbar task `revokeKeys`, both through
`configbox/adminApiTokens`: `revokePreview` (the active keys among the ids, by name and owner, and
the dialog's words) then `revokeKeys` (ids, reason). A system access's API key is a token of the
access's OAuth client, and `revoke()` of a client token ends the client (`endConnection()`) - which
would leave an access that says active and cannot sign in. So `revokeKeys` records the key's
who/why (`markRevoked()`) and then ends the ACCESS (`ConfigboxMachineAccess::revoke($id, 'store')`,
with its existing "access ended" mail); the dialog says so next to such a key. There is no mail for
a revoked customer key - none existed to reuse.

### Not covered yet

- Company admin **write** (people, order limits) over the API - would come under `account:manage`, which so far opens only the person's own webhooks.
- A partner creating **quotes for a customer** over REST - possible today through the storefront
  MCP tools with a `quotes` key acting for the partner person, not through `/my`.
- `/my/addresses`, commission figures.

Related reading: `com_configbox_api_surfaces.md` (the four ways in), `com_configbox_entity_api.md`
(using REST), `com_configbox_mcp_server.md` (using MCP), `admin-guide/settings/manage-api-tokens.md`
(the store admin's view of the same screen).
