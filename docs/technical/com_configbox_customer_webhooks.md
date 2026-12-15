# Customer webhooks (3.8.260)

Webhooks that customers and the people of sales partners register for themselves - in the AI agents
tab of their area or over `/cbx-api/v1/my/webhooks` - so their own software is told when their
quotes and orders change. Built on the store's webhooks (`com_configbox_webhooks.md`): same table,
same deliveries, same signature, same retries; what differs is **who owns it, what it may hear and
where it may send**.

| | |
|---|---|
| Helper | `helpers/customerwebhooks.php` - `ConfigboxCustomerWebhooks` (+ `ConfigboxCustomerWebhookMail`) |
| Delivery | `helpers/webhooks.php` - `ConfigboxWebhookHelper::dispatch()` / `send()` / `noteOnSubscription()` branch on `isOwned()` |
| Storefront | `views/agentaccess/tmpl/webhooks.php`, tasks `createWebhook`, `testWebhook`, `pauseWebhook`, `resumeWebhook`, `deleteWebhook` of `controllers/agentaccess.php` |
| API | `ConfigboxControllerApiv1::handleMyWebhooks()`; OpenAPI in `ConfigboxOpenApiHelper::buildAccountPaths()` |
| Back office | Automation › Customer webhooks - `controllers/admincustomerwebhooks.php`, `views/admincustomerwebhooks`, `assets/javascript/admincustomerwebhooks.js` |
| Settings | `customer_webhooks` (default 1), `customer_webhooks_max` (default 5, 1-50) in the Commerce key/value store, group *Customers' AI Assistants* |
| Migration | `3.8.260` |
| Specs | `tests/specs/frontend/customer-webhooks.spec.ts` (FE-CWH-01…06), `tests/specs/api/customer-webhooks-api.spec.ts` (API-CWH-01/02) |

## Storage

A customer webhook is a row of `#__configbox_webhooks` with `owner_cb_user_id` set (3.8.260):

| Column | |
|---|---|
| `owner_cb_user_id` | The person it belongs to and acts as (`#__configbox_users.id`, FK, on delete cascade). NULL = a store webhook. |
| `with_partner` | 1 = it also sees the sales partner's customers' documents. Frozen when made: the page sets it for a sales partner person; the API only when the key has `partner:read` (a webhook never hears more than the key that made it could GET). |
| `paused_by` | `auto` (10 failed attempts in a row), `owner`, `store`. A `store` pause can only be lifted by the store. |

Fixed for every customer row: `delivery_mode = queued`, `verify_ssl = 1`, `payload_format = cbx`,
`include_materials = 0`, no extra headers. The deliveries live in `#__configbox_webhook_deliveries`
like any other (FK cascade - deleting the webhook deletes its log).

**The store's model never sees them.** `ConfigboxModelWebhooks::getAccessWheres()` adds
`owner_cb_user_id IS NULL`, so the Webhooks list, form and the `webhook` entity of the API answer a
customer row like one that does not exist; `prepareForStorage()` and `canDelete()` refuse an id that
is one, and a store write always stores the three columns empty.

## The events

The keys are the store's own (`ConfigboxWebhookEvents`) - one emit, every listener. The customer
catalogue is `ConfigboxCustomerWebhooks::getEvents()`:

| Key | Customer label |
|---|---|
| `quote.requested` | A quote was created |
| `quote.prices_released` | A quote was sent with its prices (release sets the status `sent`) |
| `quote.updated` | A quote was changed |
| `quote.accepted` | A quote was accepted |
| `quote.declined` / `quote.returned` | We declined / returned a quote request |
| `quote.expired` | A quote expired - **new store event** in 3.8.260, emitted per quote by `Commerce2QuoteService::markExpiredQuotes()` (key part `expired`, changes `status`) |
| `quote.deal_stage_changed` | A deal moved to another stage - **sales partners only**; listed only once the store's table knows the key (job F's deal stages); `isKnown()` keeps it out until then |
| `quote.approval_requested` / `quote.approval_decided` | A colleague's approval (company limits) |
| `quote.store_approval_requested` / `quote.store_approval_decided` | An AI agent's order waits for / was decided by the store |
| `order.created`, `order.status_changed`, `order.paid` | Order placed; confirmed/shipped/completed/cancelled; paid |

**Left out on purpose** (store-only): `payment.status_changed` (a payment attempt's provider data;
the order's `order.paid` is what a customer acts on), companies and members (the account's own
company changes are not something a buying system automates, and member data includes colleagues'
limits), account requests, agent requests, invitations (the person asking has no webhook yet, and
the resources are the store's business - `ConfigboxApiRepresentation::filter()` returns null for
them), territories, catalog, materials, the classic checkout, machine accesses. Each would need a
projection of its own; none has a customer use case today.

`partner account request decided` from the brief is therefore not offered: the applicant has no
partner account (and so no webhook with partner visibility) before the decision, and the request
resource has no party view. The decision reaches them by e-mail.

## What a delivery carries

`ConfigboxWebhookHelper::dispatch()` calls `ConfigboxCustomerWebhooks::scopeData()` for every owned
subscription and **never passes the store's data on** - it rebuilds the payload from
`resourceType` / `resourceId` alone:

1. The event must be in the customer catalogue, the owner must still pass `mayUse()` (store switch
   `customer_webhooks` and `ConfigboxCustomerApiKeys::mayUseKeys()` = the AI agent access of the
   account), partner-only events need `with_partner` and a sales partner person.
2. Only `quote` / `order` resources; `ConfigboxApiMyHelper::mayReadDocument($type, $id, $partyId,
   $with_partner)` must say yes - the same rule as `GET /my/quotes`: own and colleagues' documents,
   with partner visibility the partner's customers'.
3. `resource` = `ConfigboxApiRepresentation::filter($type, get($type, $id), ConfigboxApiViewer::party($partyId))`
   - exactly the body of `GET /v1/my/quotes/{id}` / `/my/orders/{id}`: no `internalNote*`, no
   `listTotal`, no `releasedById`, no line `prices` / overrides, no prices before release, and the
   `partner` blocks (commission, overage, the price to the partner) only on the partner's own
   documents - a partner's end customer sees the partner's prices (`atPartnerCustomerPrices`).
4. `changes` keep a field only when its `to` equals the value in that filtered resource (a figure
   that differs is the store's view - dropped).
5. `context` keeps only `getContextKeys($event)`: `revision`; `orderId`; `message` (decline/return);
   `reason` (approval requested); `approved`, `note`, `orderId` (approval decided); `quoteId`
   (order created). Dropped e.g.: the staff's release `reason`, `limitNet`, `providerKey`,
   `transactionId`, `byPartyId`, the test seam's `seam`. On a quote a sales partner raised, the
   store's decline/return `message` (written to the partner) is dropped for the partner's customer.
6. A customer row failing to build is logged and skipped - the loop goes on to the others and the
   store's own webhooks.

The envelope is the store's (`event`, `id` = idempotency key, `occurredAt`, `site`, `webhook`,
`resourceType`, `resourceId`, `resource`, `changes?`, `context?`); `webhook.test` carries the test
data. Headers and signature: `X-CBX-Event`, `X-CBX-Delivery`, `X-CBX-Webhook`, `X-CBX-Attempt`,
`X-CBX-Signature: t=<unix>,v1=<hex HMAC-SHA256(secret, "<t>.<raw body>")>`.

## Where it may send (SSRF)

- **Made:** `checkUrl()` - `https://` only, then `ConfigboxRemoteFileHelper::checkPublicUrl()`: no
  credentials in the URL, no port below 1024 but 443/80, numeric host spellings refused, every
  address the host resolves to must be public (loopback, RFC 1918, link-local / metadata, CGNAT,
  reserved, IPv4-in-IPv6 unwrapped).
- **Every attempt:** `send()` runs the same check again and connects to the address it checked
  (`CURLOPT_RESOLVE host:port:ip`, `CURLOPT_PROTOCOLS = HTTPS`) - DNS rebinding cannot slip in
  between; redirects are not followed; the certificate is verified. A refused address is a failed
  attempt with the reason as the excerpt.
- The suite's receiver is the site itself: `remote_file_allow_own_host = 1` (set and reset by the
  `customerWebhookProbe` seam) lets the site's own host name through while `HTTP_HOST` names it -
  never a literal address, never in production.

## Delivery, limits, pausing

- **Queued**: an event only creates the delivery row; `ConfigboxWebhookHelper::deliverDue()` (the
  scheduled job `webhooks_deliver`, the maintenance job, `configbox:webhooks:deliver`) sends it.
  A customer's tarpit receiver never runs inside the request that fired the event. The test event
  (`sendTest()`) goes out at once.
- **Retries**: the store's schedule (1 min, 5 min, 30 min, 2 h, 12 h, 1 day, then dead).
- **Max per person**: `customer_webhooks_max` (default 5). Per person, not per company - a company
  admin's colleagues each have their own (the webhook acts as its owner, like a key).
- **Auto-pause**: 10 failed attempts in a row (`PAUSE_AFTER_FAILURES`, the store's number) pause it;
  `noteOnSubscription()` calls `onAutoPaused()`: `paused_by = auto` and the e-mail
  `CWH_MAIL_PAUSED_*` to the owner (never throws; from a console run without a site address it names
  the tab in words instead of linking it). Switching it on (owner or store) clears the run;
  the waiting deliveries go with the next pass.

## The API

| Route | Scope | |
|---|---|---|
| `GET /v1/my/webhooks` | `account:read` | `{type, items, events, max}` - `events` = what this person may subscribe to |
| `POST /v1/my/webhooks` | `account:write` | `{url, events[], name?}` → 201 with `secret` (once). 422 for http / private / unknown event; 403 `WEBHOOKS_NOT_ALLOWED` when the store or account does not allow it |
| `GET /v1/my/webhooks/{id}` | `account:read` | One, with `deliveries` (newest 20) |
| `PATCH /v1/my/webhooks/{id}` | `account:write` | `events`, `name`, `status` (`active`/`paused`); 409 `PAUSED_BY_STORE`. The URL cannot change - make a new webhook |
| `DELETE /v1/my/webhooks/{id}` | `account:write` | With its log |
| `POST /v1/my/webhooks/{id}/test` | `account:write` | `{delivered, delivery}` |

Someone else's id is 404. `GET /v1/my` lists `links.webhooks` for a key with `account:read`. `account:write` is new in 3.8.260 and carried by the presets `quotes`,
`orders` and `partner_sync` (`com_configbox_api_tokens_and_scopes.md` §13).

No MCP tools: the storefront MCP server has no account-management tools to follow (keys and
connections are managed on the page and over `/my`), so webhooks are not one either.

## Testing seams

`testautomation` `customerWebhookProbe`: `setup` (arms the receiver, own-host exception on,
`customer_webhooks` on, `max`), `teardown` (deletes the named accounts' webhooks, exception off),
`endCustomer` (makes an account one of a partner's customers and freezes a partner quote for it),
`release` (a quote's prices released as the store does), `deliver` (the forced delivery pass with
the e-mails it sent), `webhooks`, `payload`.
