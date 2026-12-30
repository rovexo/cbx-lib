# com_configbox — the commerce API: one canonical shape per resource

Orders, quotes, companies, their people, sales partners, territories, rates, account requests,
invitations and the rest of Commerce 2 — served by the REST API in ONE shape per resource, and that
same shape is what a webhook carries and what an AI agent or the back-office assistant is handed.
This document is the inventory (what existed before), the design, and the plan for the agent side
(Stage 2).

Source references are point-in-time (component **3.8.70**, December 2026); verify against the code.

---

## 1. The rule

**The REST representation is the norm.** For every commerce resource there is exactly one
serializer, `ConfigboxApiRepresentation::get($type, $id)`, and every surface that shows that resource
calls it:

| Surface | Uses the representation how |
|---|---|
| REST `GET /cbx-api/v1/commerce/{resources}/{id}` | returns it under `data` |
| REST `GET /cbx-api/v1/commerce/{resources}` | returns a page of them under `data.items` |
| Webhooks | `resource` in the envelope **is** the `data` of the GET, built by the same call |
| Storefront agent tools (Stage 2) | the representation, passed through `ConfigboxApiRepresentation::filter()` for the viewer |
| Back-office assistant / MCP (Stage 2) | the representation, store viewer, plus write tools over the same actions |

A surface may **filter** (drop fields or rows the viewer may not see) and may **wrap** (an agent tool
adds `next`, `note`, `url` around it). It may not **reshape**: no renamed key, no second money format,
no field that exists only in a webhook. Filtering is one function over the canonical shape, never a
second serializer — so a field added to the representation reaches REST, webhooks and agents in one
change, and a redaction rule is written once.

The schema of each representation is declared once, in PHP (`ConfigboxApiResourceSchemas`), and
`configbox:generate-types` writes it to `generated/schemas/resources/<type>.json` (and the TypeScript
declarations to `generated/js/resources.d.ts`). The OpenAPI document `$ref`s those components; the
webhook payload schemas `$ref` the same components. `--check` fails when the committed files drift
from the declaration, and `tests/specs/api/commerce-api.spec.ts` validates real responses against
the served schema.

### Two layers, and why both stay

`/cbx-api/v1/{entity}` (the entity API, `com_configbox_entity_api.md`) is **storage-level**: one
record per table row, the model's column keys in snake_case, generated from the property definitions,
writable through the same pipeline as the admin form. That is the right shape for authoring — the
catalog (product / page / question / answer / calculation, §7) is authored as records, and the
records ARE the canonical representation of catalog data.

A commerce document is not a row. A quote is its row plus its lines, each line's configuration, its
frozen tax rates, the parties it names, its approval state and money in a currency; a company is its
row plus its people, roles and limits. Those composed shapes live under
**`/cbx-api/v1/commerce/`**. The two layers are named apart on purpose so nobody confuses them:

- `/cbx-api/v1/quote/42` — the `cbx_quote` **row**, for diagnosis and tooling that already reads it.
  **Read-only since 3.8.78**: a quote or an order is changed by its service, which keeps the status,
  the totals and the events together. Writes go through the actions below.
- `/cbx-api/v1/commerce/quotes/42` — **the quote**: the canonical representation.

The configuration-like commerce entities (`company`, `sales-partner-territory`,
`sales-partner-product`, `product-group-rate`, `regional-sales-manager`, `address`, `party`,
`party-relationship`) keep their entity CRUD in Stage 1 — the back-office screens and existing
integrations write them that way, and those writes already run through the model pipeline the admin
form uses. The commerce resources' own writes for them call that same pipeline
(`ConfigboxEntityApiHelper::update()`), so there is still one rule set.

---

## 2. Inventory (before this change)

"Entity API" = `/cbx-api/v1/{entity}`. "Agent" = the storefront MCP tools (`cbx_shop_*`, helpers
`storefrontmcp.php` / `storefrontcommerce.php` / `storefrontspec.php`). "MCP" = the back-office MCP
server / assistant (`helpers/mcp.php`, generic `cbx_*_entity` tools).

### Commerce

| Resource | Table(s) | Entity API | Webhooks | Agent tools | Back-office MCP |
|---|---|---|---|---|---|
| Quote (+ lines, config, tax rates) | `cbx_quote`, `cbx_quote_line`, `cbx_quote_line_config`, `cbx_quote_tax_rate` | `quote`, `quote-line`, `quote-line-config`, `quote-tax-rate`: CRUD on rows (read-only since 3.8.78) | `quote.requested`, `quote.released`, `quote.accepted`, `quote.approval_requested`, `quote.approval_decided`, `agent_order.approval_requested`, `agent_order.approval_decided` — payload `Commerce2QuoteService::projectQuote()` (own camelCase shape) | `cbx_shop_request_quote`, `_list_quotes`, `_get_quote`, `_accept_quote`, `_set_quote_details`, `_set_customer_prices`, `_revise_quote`, `_list_approvals`, `_decide_approval` — `projectQuote()` | read rows; not writable |
| Order (+ lines, config, tax rates) | `cbx_order`, `cbx_order_line*`, `cbx_order_tax_rate` | `sales-order`, `order-line`, `order-line-config`, `order-tax-rate`: full CRUD on rows | **none** (the `order.*` events were the classic checkout's) | `cbx_shop_place_order`, `_list_orders`, `_get_order`, `_reorder` — `projectOrder()` | read rows; not writable |
| Order materials (BOM) | `cbx_order_line_bom` | no (the `/materials/order/{id}` resource reads the classic checkout's) | `materials.pushed` | no | `cbx_resolve_materials` (classic) |
| Payment | `cbx_payment` | `payment`: full CRUD on rows | **none** (`payment.state_changed` was the classic `#__cbx_classic_payments` (old name `#__configbox_payments`)) | payment methods in `cbx_shop_get_account` | read |
| Payment provider | `cbx_payment_provider` | `payment-provider` CRUD (credentials `apiSensitive`) | none | none | read |
| Party (person / organization, a partner's customers) | `cbx_party` | `party` CRUD | none | `cbx_shop_get_account` (`customer`), `_list_customers`, `_save_customer` — `projectParty()` / `projectCustomer()` | read |
| Address | `cbx_address` | `address` CRUD | none | `_list_addresses`, `_save_address`, `_delete_address`, `_set_default_address` | read + write |
| Company (direct customer or sales partner) | `cbx_company` | `company` CRUD (no DELETE) | `partner.decided` (status change of a partner company, `partnerData()`) | `cbx_shop_get_account` (`salesPartner`, `company`) | read |
| Member (person in a company: role, limits) | `cbx_party_relationship` (role, `order_limit_net`, `order_limit_month_net`) + `cbx_company_user` | `party-relationship` CRUD on rows | none | `cbx_shop_get_account` (`company.role`, `orders.mandate`) | read |
| Account request (sales partner application, company account request) | `cbx_company_user` (`request_type`, `status`) | none | `partner.applied`, `partner.decided`, `customer.applied`, `customer.decided` — `partnerEmployeeData()` | `cbx_shop_apply_as_sales_partner`, `_request_company_account` | none |
| Agent request (customer asks to use an AI agent) | `cbx_agent_request` | none | `agent_access.requested`, `agent_access.decided` | none | none |
| Agent connection (per-connection order limits) | `cbx_agent_connection` | none | none | (limits shown in `cbx_shop_get_account`) | none |
| Invitation | `cbx_invitation` | none | `invitation.sent`, `invitation.accepted` — `invitationData()` | none | none |
| Regional sales manager | `cbx_regional_sales_manager` | `regional-sales-manager` CRUD | none | none | read |
| Territory | `cbx_sales_partner_territory` | `sales-partner-territory` CRUD | none | none | read |
| Partner-product rate | `cbx_sales_partner_product` | `sales-partner-product` CRUD | none | (resolved rates in `cbx_shop_get_account`) | read |
| Customer-group product rate | `cbx_product_group_rate` | `product-group-rate` CRUD | none | none | read |
| PunchOut account / session | `cbx_punchout_account`, `cbx_punchout_session` | none | none | none | none |
| Commerce settings | `cbx_commerce2_sysvar` + settings | `settings` (some keys) | none | facts in `cbx_shop_get_account` | `settings` |
| Company change requests | (job Q, not landed at the time of writing) | — | — | — | — |
| Classic checkout order | `#__cbcheckout_order_*` | none | `order.status_changed`, `order.paid` (`orderData()`) | none | `cbx_set_order_status` |
| Classic payment | `#__cbx_classic_payments` | none | `payment.state_changed` | none | `cbx_poll_payments` |
| Classic customer account | `#__cbx_users` (old name `#__configbox_users`) | `customer` CRUD | `customer.registered` | (the session) | read + write |

**What the inventory says:** five different payload builders, two of them for the same quote
(`projectQuote` in webhooks and agents, the flat row in REST); Commerce 2 orders and payments fire no
webhook at all; and six commerce things (account requests, agent requests, agent connections,
invitations, PunchOut, settings) have no API.

### Catalog (point 4 of the brief)

| Entity | REST read | REST write | Webhooks | MCP |
|---|---|---|---|---|
| `product` | yes | yes | `product.saved`, `product.deleted` | read + write |
| `page` | yes | yes | none | read + write |
| `question` | yes | yes (incl. rules via the authoring vocabulary) | none | read + write |
| `answer` | yes | yes (incl. rules) | none | read + write |
| `calculation` | yes, with its `body` (formula, matrix with cells, code) | yes, with its `body` in the same request (a code body needs `code:manage`) | none | read + write; body via `cbx_set_calculation` |
| `calculation-matrix`, `calculation-code` | yes (rows) | no — read-only since 3.8.160; write the whole body through `calculation.body` | none | read; written as a whole with `cbx_set_calculation` |
| calculation formulas (`calcformulas` model) | no entity — the formula is `calculation.body.formula` | through `calculation.body` | none | read + write |
| `product-list`, `product-list-assignment`, `product-detail-pane`, `product-media`, `example` | yes | yes | none | read + write |

The catalog is covered for read and write, calculation bodies included: `calculation.body` carries
the formula, the matrix with its cells or the code in the same authoring vocabulary MCP uses
(`com_configbox_entity_api.md` §7b).

---

## 3. The representations

### Conventions (all resources)

- **Keys are camelCase** — the runtime surface's convention (`com_configbox_api_contract.md` §5b),
  and the shape agents already read. The storage layer keeps snake_case; the two never mix in one
  document.
- **`id` is the resource's own id**, always an integer. A reference to another resource is
  `<thing>Id` (`companyId`, `quoteId`), or, where a reader nearly always needs the name too, a
  **party reference** `{id, kind, name, email, phone, taxId, companyId}`.
- **Money is a money object**: `{"net": "100.00", "gross": "119.00", "tax": "19.00", "currency":
  "EUR"}` — decimal strings, the document's own frozen currency. `gross`/`tax` are `null` where only
  the net is known. There is **no `formatted`** in a document's money: it would depend on who looks
  (net or gross, the session's currency), and the representation must be identical in a webhook built
  on a cron and in a GET made by a token. A percentage is a decimal string (`"19.00"`).
- **Dates are ISO 8601 in UTC** (`2026-12-13T09:41:00Z`); a calendar date (`validUntil`) is
  `YYYY-MM-DD`. Stored times are normalized UTC (`KenedoTimeHelper`).
- **Enums are codes**, never labels (`status: "requested"`). The labels are the admin's business.
- **Nulls are present.** A key that is missing means the field does not exist for that resource.
- **No URLs, no prose.** A representation carries no absolute URL (it would carry the console's
  placeholder host when built by a cron) and no translated sentence. Agent tools add those around it.

### The resources

| Type | Path under `/cbx-api/v1/commerce/` | Area | Read | Writes (actions) |
|---|---|---|---|---|
| `quote` | `quotes` | orders | list (filters below), get | `POST {id}/release` (prices released, optionally changed) · `POST {id}/decline` (`message` required, `outcome` `declined` \| `returned` - a quote waiting for prices answered without prices, 3.8.190) · `POST {id}/internal-note` (`note`; '' removes it, 3.8.190) · `POST {id}/store-approval` (approve/decline an agent's order held for the store) · `PATCH` customerReference, costCenter, buyerNote |
| `order` | `orders` | orders | list, get | `PATCH` status, paid (the order model's pipeline; `paid: true` goes on through `Commerce2PaymentService::markPaidByHand()`, see below) |
| `payment` | `payments` | orders | list, get | — (the provider reports, nobody writes) |
| `company` | `companies` | customers | list, get | `POST` create · `PATCH` · `POST {id}/status` (approved / suspended, with note) |
| `member` | `members` | customers | list, get | `PATCH` role, orderLimitNet, orderLimitMonthNet |
| `party` | `parties` | customers | list, get | `PATCH` name, email, phone, taxId |
| `address` | `addresses` | customers | list, get | `POST`, `PATCH`, `DELETE` |
| `account-request` | `account-requests` | customers | list, get | `POST {id}/decision` (approve / decline, note, companyId) |
| `agent-request` | `agent-requests` | customers | list, get | `POST {id}/decision` |
| `agent-connection` | `agent-connections` | customers | list, get | — (Stage 2) |
| `invitation` | `invitations` | customers | list, get | `POST` invite · `POST {id}/resend` · `POST {id}/withdraw` |
| `territory` | `territories` | customers | list, get | `POST` assign · `DELETE` unassign |
| `partner-product-rate` | `partner-product-rates` | customers | list, get | `POST`, `PATCH`, `DELETE` |
| `group-product-rate` | `group-product-rates` | customers | list, get | `POST`, `PATCH`, `DELETE` |
| `regional-manager` | `regional-managers` | customers | list, get | `POST`, `PATCH`, `DELETE` |
| `punchout-account` | `punchout-accounts` | customers | list, get | — (the secret is never shown; created in the back office) |
| `checkout-order` | `checkout-orders` | orders | list, get | — (the classic checkout's orders, so its webhooks have a GET too) |

**Every write goes through the service the admin and storefront use** — `Commerce2QuoteService::release()`
/ `decline()`, `ConfigboxQuotePricing::setInternalNote()`,
`ConfigboxAgentAccess::decideStoreApproval()`, `ConfigboxCommerce2Partner::setStatus()` /
`decideEmployee()`, `ConfigboxCommerce2CustomerArea::decide()`, `ConfigboxAgentAccess::decideRequest()`,
`ConfigboxInvitationHelper::invite()` / `resend()` / `withdraw()`, `ConfigboxCommerce2Territory::assign()`
/ `unassign()`, and for plain field changes `ConfigboxEntityApiHelper` (the admin form's pipeline). A
write answers the resource's representation after the change, like a GET would.

**Lists** take `limit` (default 50, at most 200), `offset`, `filter[<name>]=<value>` with the filters
each resource declares (e.g. quotes: `status`, `customerId`, `salesPartnerId`; every resource:
`updatedSince`, an ISO 8601 time), and answer `{data: {type, items: [...]}, meta: {total, offset,
limit, returned}}`. A list item is the full representation — commerce documents are read one page
at a time by integrations that need all of it, and a second, thinner shape is exactly the drift this
layer exists to remove.

**Permissions**: `quotes`, `orders`, `payments` and `customers`, each `view` to read and `manage` to change; deciding a request
needs `customers:approve` or `orders:approve`, a price `quotes:price`. `com_configbox_api_tokens_and_scopes.md` lists them.

**Marking an order paid by hand has one door.** `Commerce2PaymentService::markPaidByHand()` is called by
the order screen's *Mark paid*, and by the sales order model's `store()` whenever an unpaid order is
stored with `paid` set - the order form's Paid box, `PATCH /v1/orders/{id}`, the entity API's
`sales-order` and the back-office assistant all end there. It settles a manual ledger row, moves a
pending order on to confirmed, sets the transaction id (`manual-<order id>`) and sends `order.paid`
through `applyOutcome()`, exactly like a provider's report - the column is never written alone.

### Viewer filter (`ConfigboxApiRepresentation::filter($type, $data, ConfigboxApiViewer $viewer)`)

REST tokens and webhooks see the **store's** view: everything. Stage 2 hands agents the same shape
filtered for a **party** viewer. The rules, per resource, in one place:

- **quote / order**: a party sees a document only when it is the author, the customer, or a colleague
  in the same company (`Commerce2QuoteService::visibilityCondition()`); a quote whose prices are not
  released for that viewer loses `lines[].unitPrice`, `lines[].lineTotal`, `lines[].selections[].price`,
  `total`, `discount`, `taxes`; the partner block (`partner`: commission, overage, partner prices) is
  kept only for the sales partner that raised it; `releasedBy` is dropped; `internalNote`,
  `internalNoteUpdatedAt` and `internalNoteUpdatedById` (the store's own note) are dropped for every
  party - and for webhooks too, which otherwise get the store's view.

**Quote fields of 3.8.190** (manual pricing, [`com_configbox_quote_pricing.md`](com_configbox_quote_pricing.md)):
`releasedBy` (the name of who released), `requestedAt`, `revision`, `storeMessage`, `declinedAt`,
`declinedById`, and for the store only `internalNote`, `internalNoteUpdatedAt`,
`internalNoteUpdatedById`. `status` may also be `returned` (sent back for changes).
- **company / member**: a party sees its own company and its colleagues; limits only for itself unless
  it is the company's admin; partner rates only for the partner itself.
- **party / address**: own, colleagues', and a sales partner's own customers.
- Everything else (requests, invitations, territories, rates, managers, settings): store only.

---

## 4. Webhooks

### The envelope

```json
{
  "event": "quote.prices_released",
  "id": "quote.prices_released:42:2026-12-13T09:41:00Z",
  "occurredAt": "2026-12-13T09:41:00Z",
  "site": "https://shop.example.com/",
  "webhook": 3,
  "resourceType": "quote",
  "resourceId": 42,
  "resource": { "…": "exactly the data of GET /cbx-api/v1/commerce/quotes/42" },
  "changes": { "status": { "from": "requested", "to": "sent" } },
  "context": { }
}
```

- `id` is the idempotency key: the same for every retry of one event (it was called `key`).
- `resource` is `ConfigboxApiRepresentation::get(resourceType, resourceId)` at the moment of the
  event — the GET body. A receiver that wants the newest state GETs it.
- `changes` names what changed, where the event is a change (`{field: {from, to}}`, field names as in
  the representation).
- `context` carries what the event knows and the resource cannot: the limit an order was above, the
  decision note, the agent that placed it. Never a second copy of the resource.
- A deleted resource (`*.deleted`, `territory.unassigned`) carries `resource: null` and the
  last-known representation under `context.before`.
- `materials` (subscription option *Include the order's materials*) still rides along on order
  events.

Signature, headers, retries and pausing are unchanged (`com_configbox_webhooks.md`).

### The events, by resource

| Group | Event | Fires when | `changes` / `context` |
|---|---|---|---|
| Quotes | `quote.requested` | a quote was raised (storefront, agent, partner area), or an amended quote was sent again | after an amendment `context.revision` |
| | `quote.prices_released` | the store released the prices of a quote on manual pricing | `status` |
| | `quote.declined` | the store declined a quote request for good | `context.message` |
| | `quote.returned` | the store returned a quote request for changes | `context.message` |
| | `quote.accepted` | a quote was accepted and became an order | `context.orderId` |
| | `quote.approval_requested` | an order above a buyer's limit was parked for a colleague's approval | `context.reason`, `context.limitNet` |
| | `quote.approval_decided` | a colleague approved or declined it | `context.approved`, `context.orderId` |
| | `quote.store_approval_requested` | an AI agent's order waits for the store | `context.agent` |
| | `quote.store_approval_decided` | the store approved or declined it | `context.approved`, `context.orderId` |
| | `quote.updated` | reference, cost centre or note changed | the changed fields |
| | `quote.deal_stage_changed` | a sales partner's deal moved to another stage | `deal.stageId`, `deal.stageKey`, `deal.probability` |
| | `quote.deal_won` | the deal was won (marked, or the quote became an order) | `deal.status` |
| | `quote.deal_lost` | the deal was lost | `deal.status`, `deal.lostReason` |
| | `quote.deal_updated` | expected close date, probability, reopened | the changed `deal.*` fields |
| Orders | `order.created` | an order was made - once per order: the checkout (paid online: once paid), an agent, a quote accepted or approved | `context.quoteId` (`null` from the cart) |
| | `order.status_changed` | the order's status changed | `status` |
| | `order.paid` | the order was marked paid (provider or by hand; by hand carries `context.markedByHand`) | `paid` (and `status` when a pending order became confirmed) |
| Payments | `payment.status_changed` | a payment attempt changed status | `status` |
| Companies | `company.created` | a company was made (approved request, back office, API) | — |
| | `company.updated` | a company's details changed | the changed fields |
| | `company.status_changed` | approved / suspended | `status`, `context.note` |
| Members | `member.added` | a person was added to a company | — |
| | `member.changed` | a member's role or limits changed, or they were suspended or reactivated (`suspendedAt`) | the changed fields |
| | `member.removed` | a person was taken out of a company | `resource: null`, `context.before` |
| Account requests | `account_request.created` | somebody asked for a sales partner or company account | — |
| | `account_request.decided` | the store approved or declined it | `status`, `context.companyId` |
| Agent requests | `agent_request.created` | a customer asked to use an AI agent | — |
| | `agent_request.decided` | the store decided | `status` |
| Invitations | `invitation.sent` | an invitation was sent, or sent again | `context.again` |
| | `invitation.accepted` | it was accepted (or the person was added right away) | — |
| | `invitation.withdrawn` | the store withdrew it | `status` |
| Territories | `territory.assigned` | a sales partner got a territory | — |
| | `territory.unassigned` | a territory was taken away | `resource: null`, `context.before` |
| Catalog | `product.saved`, `product.deleted` | as before; `resource` is the entity record (`GET /cbx-api/v1/product/{id}`) | — |
| Materials | `materials.import_finished`, `materials.pushed` | as before | — |
| Classic checkout | `checkout_order.status_changed`, `checkout_order.paid`, `checkout_payment.state_changed`, `checkout_customer.registered` | the classic (non-Commerce-2) checkout, as `order.*` / `payment.state_changed` / `customer.registered` did | `status` / `state` |
| System accesses | `machine_access.requested`, `.decided`, `.created`, `.secret_rotated`, `.revoked` | a purchasing or ERP system's access, from request to end (`com_configbox_machine_access.md`) | never a secret |
| Testing | `webhook.test` | the button | — |

**What changed for receivers** (nobody subscribed yet, so this is allowed — but it is a break):
`order.status_changed`, `order.paid`, `payment.state_changed` now mean **Commerce 2** orders and
payments; the classic checkout's became `checkout_*`. `quote.released` → `quote.prices_released`;
`agent_order.approval_*` → `quote.store_approval_*`; `partner.applied` / `customer.applied` →
`account_request.created`; `partner.decided` / `customer.decided` → `account_request.decided` (a
person) and `company.status_changed` (a company); `agent_access.*` → `agent_request.*`;
`customer.registered` → `checkout_customer.registered`. `data` → `resource` (+ `changes`, `context`);
`key` → `id`; `createdAt` → `occurredAt`. A stored subscription naming a retired key is migrated
to its successor by migration 3.8.78.

### Delivery inside a transaction

Some services dispatch inside a database transaction (raising a quote, approving a request). An
immediate delivery could then reach a receiver before the transaction commits — a receiver that GETs
the resource at once could still see the old state, and a rolled-back change would have been
announced. `ConfigboxWebhookHelper::dispatch()` therefore **defers immediate attempts until the
outermost transaction has committed** (it records them and sends them from
`KenedoDatabase::deferUntilCommit()`; without an open transaction it sends at once, as before). The
delivery rows are written inside the transaction, so a rollback removes them with everything else, and
the deferred attempt finds nothing to send.

---

## 5. OpenAPI

`GET /cbx-api/v1/openapi.json` gains:

- `components.schemas.<Type>Resource` — inlined from `generated/schemas/resources/<type>.json`
  (`QuoteResource`, `OrderResource`, …), plus `Money`, `PartyRef`, `WebhookEnvelope`.
- `paths` `/v1/commerce/{resources}`, `/v1/commerce/{resources}/{id}` and the action paths, tag
  *Commerce*.
- `webhooks` (OpenAPI 3.1's top-level section): one entry per event, request body = the envelope with
  `resource` `$ref`-ing the resource component. No copy of any resource schema.

---

## 6. Where the code is

| Piece | File |
|---|---|
| The registry (types, paths, areas, filters, actions, events per resource) | `classes/ConfigboxApiResources.php` |
| The serializers + the viewer filter + money/date helpers | `classes/ConfigboxApiRepresentation.php` |
| The schemas, declared once | `classes/ConfigboxApiResourceSchemas.php` |
| Who is looking | `classes/ConfigboxApiViewer.php` |
| The REST surface | `src/Api/Controllers/ApiV1Controller.php` → `handleCommerce()` |
| Webhook events and the envelope | `classes/ConfigboxWebhookEvents.php`, `helpers/webhooks.php` |
| Generated artifacts | `generated/schemas/resources/*.json`, `generated/js/resources.d.ts` |

---

## 7. Stage 2 — agents and the back-office assistant (a thin layer by construction)

What Stage 2 has to do, and nothing else:

1. **Storefront tools return the representation.** `cbx_shop_get_quote` / `_list_quotes` /
   `_get_order` / `_list_orders` / `_accept_quote` / `_place_order` / `_decide_approval` /
   `_list_customers` / `_save_customer` / `_list_addresses` / `_get_account` call
   `ConfigboxApiRepresentation::filter($type, ConfigboxApiRepresentation::get($type, $id),
   ConfigboxApiViewer::party($partyId))` instead of `projectQuote()` / `projectOrder()` /
   `projectCustomer()` / `projectAddresses()`. Tool names stay. The prose and affordances they add
   today (`next`, `note`, `url`, `documentUrl`, `approveUrl`, `whyNotAcceptable`) move into a tool
   envelope **around** the representation (`{quote: <representation>, url, next}`), never into it.
   The list tools page with the same `items/total` shape.
2. **Delete `projectQuote()`, `projectOrder()`, `projectLines()`, `projectParty()`,
   `projectCustomer()`** once the PDF and the e-mails read the representation (the PDF reads
   `projectQuote()` for its lines and totals today).
3. **The back-office assistant gets resource tools**, generic over the registry like the entity tools:
   `cbx_list_resources {type, filters}`, `cbx_get_resource {type, id}`, `cbx_write_resource {type, id?,
   fields}` and `cbx_run_resource_action {type, id, action, arguments}` — the actions are the ones in
   §3, declared in `ConfigboxApiResources`, so the assistant can release prices, decide requests,
   approve agent orders, suspend a company, change limits, assign territories with no per-action tool
   code. `cbx_describe_resource {type}` returns the schema and the actions. Scope checks as for REST.
4. **Retire the commerce rows from the entity API's write path** for the configuration-like entities
   once the assistant writes them through the resource tools (company, territory, rates, managers,
   members, parties, addresses) — then the resource is the only door.

### Breaking changes Stage 2 will make for storefront MCP clients

| Tool | Today | Then |
|---|---|---|
| `cbx_shop_get_quote`, `_list_quotes` | `quoteId`, `quoteNumber`, money as decimal strings (`unitPriceNet`, `totals.net`), dates `Y-m-d H:i:s`, `raisedBy`, `note`, `orderId` | `id`, `number`, money objects (`unitPrice.net`, `total.net`), ISO 8601 dates, `author`, `buyerNote`, `orderId` unchanged; `pricingMode`, `status`, `validUntil`, `lines[].selections` unchanged |
| `cbx_shop_get_order`, `_list_orders` | `orderId`, `orderNumber`, `placedBy`, `fromQuoteId`, `paidOn`, `totals` | `id`, `number`, `author`, `quoteId`, `paidAt`, `total` |
| `cbx_shop_list_customers`, `_save_customer` | `customerId`, `addresses` inline | `id` (a `party` representation), addresses via `_list_addresses` |
| `cbx_shop_list_addresses` | own address shape | the `address` representation |
| `cbx_shop_get_account` | assembled facts | unchanged envelope; `customer` becomes a `party` representation, `company` a `company` representation filtered for the viewer |

Stage 1 changes **no** storefront tool output.

---

## 8. Breaking changes in Stage 1 (REST, webhooks)

- Entity API: `quote`, `quote-line`, `quote-line-config`, `quote-tax-rate`, `sales-order`,
  `order-line`, `order-line-config`, `order-tax-rate`, `payment` are **list/read only**. A `POST`,
  `PATCH` or `DELETE` answers `422` naming the commerce resource that writes it. (MCP never could
  write them.)
- Webhooks: the renames and the new envelope of §4.

---

## 9. Not covered yet

- PunchOut sessions (short-lived, carry a return URL and a buyer cookie) — not exposed.
- Commerce settings are a read (`commerce/settings`); writing them stays with `settings` and the
  back office.
- Order and quote **lines** are not writable over REST (the entity rows are read-only, see §8):
  changing a quantity or a price without recalculating totals, tax and commission would leave the
  document inconsistent. Line edits stay with the quote service (storefront, partner area, back
  office); a `quote` action for them comes with Stage 2 if the assistant needs it.
- Company change requests (job Q) — add as `company-change-request` when it lands: a resource,
  `created` / `decided` events, a `decision` action.

## 9b. The customer's own view: `/v1/my` (3.8.160)

The commerce resources are the back office's view: a token reads every quote its scope allows.
Customers and sales partners get their own, narrower door - `GET /v1/my`, `/my/quotes`,
`/my/orders`, `/my/company`, `/my/customers` - for the API keys they make in their account. The
documents are the same representations, filtered by the party viewer to what that person may see.
A customer key is refused on every `/v1/commerce/...` path (`403 CUSTOMER_KEY_NOT_ALLOWED`). Routes,
scopes, presets and checks: `com_configbox_api_tokens_and_scopes.md` §13.

## 10. See also

`com_configbox_entity_api.md` · `com_configbox_api_contract.md` · `com_configbox_webhooks.md` ·
`com_configbox_api_tokens_and_scopes.md` · `com_configbox_storefront_mcp.md` ·
`com_configbox_mcp_server.md`
