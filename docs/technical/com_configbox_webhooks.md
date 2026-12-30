# Outbound webhooks

How the store tells other systems what happened: the events, the envelope, the signature, the
delivery and retry model, and where each piece lives. For the admin's view see the guide's
`admin-guide/settings/connect-webhooks.md`; for the resources the events carry see
[Commerce REST resources](com_configbox_commerce_api.md). Source references are point-in-time
(component **3.8.78**); verify against the code.

> **Every event with its payload:** the generated [webhook reference](reference/webhooks/README.md) lists each
> event, the resource it carries field by field, example bodies, and signature checks in PHP, Node.js and Python.

## The rule: an event carries the resource as the API serves it

Every event is about ONE resource, and its `resource` is exactly what
`GET /cbx-api/v1/commerce/<resources>/<id>` (or the entity API's GET for products and customers)
returns at the moment the event fires - the same serializer, `ConfigboxApiRepresentation::get()`.
A receiver that knows the API knows every payload; the OpenAPI document's `webhooks` section
`$ref`s the resource schemas, and `/cbx-api/v1/schemas/resources/<type>.json` serves each one.
What only the event knows (the store's note, the order a quote became, the limit an order was
above) is under `context`; what changed is under `changes`. One exception to "as the API serves
it": a quote's `internalNote`, `internalNoteUpdatedAt` and `internalNoteUpdatedById` - the store's
own note, served to store tokens - are taken off every quote payload
(`ConfigboxWebhookEvents::getResource()`, 3.8.190). The specs
`api/commerce-webhooks.spec.ts` and `api/webhooks.spec.ts` compare payload and GET field by field.

## The pieces

| Piece | Where | Does |
|---|---|---|
| The events | `classes/ConfigboxWebhookEvents.php` | ONE table of event keys with group, resource type, label and description (`getEvents()`), the renamed keys (`getRenamedKeys()`), and `emit()` - which reads the resource through `ConfigboxApiRepresentation` and dispatches. The form's checkboxes, the property's validation, the API's vocabulary, the OpenAPI `webhooks` section and this doc read it. |
| The event docs | `classes/ConfigboxWebhookEventDocs.php` | What the generated reference says per event beyond the catalogue's line: when it fires and when not, what it is good for, its `changes` and `context` keys, related events, and the made-up record of the examples. Change it with the emit site it describes and regenerate (`configbox:docs:reference`); an event without an entry is reported by the generator. |
| A store's own events | observer `onConfigboxGetWebhookEvents(array &$events)` | Adds events to `getEvents()` (marked `origin` customization; `getStockEvents()` is the component's own). Fired with `emit()`. See [events and observers](../customization/com_configbox_events_and_observers.md#webhook-events). |
| The resources | `classes/ConfigboxApiRepresentation.php`, `classes/ConfigboxApiResourceSchemas.php` | One serializer and one JSON Schema per resource; shared with the REST API and (Stage 2) the back-office tools. |
| The observer | `observers/Webhooks.php` | Translates the Kenedo events of the classic checkout (`onConfigBoxSetStatus`, `onCbxOrderPaid`, `onCbxPaymentStateChanged`, `onCustomerRegistration`) and product saves/deletes into `emit()`s. Never throws. |
| The emitters | the Commerce services | `commerce2quote`, `commerce2mandate`, `commerce2convert`, `commerce2paymentservice`, `commerce2partner`, `commerce2customerarea`, `commerce2company`, `commerce2territory`, `agentaccess`, `invitation`, `bompush`, `ConfigboxPartSyncHelper`, and the `store()` of the quote, sales-order and company models - each emits where the state change is written, so the admin, the storefront, the partner area, the API and the agents all fire the same event. |
| The services | `src/Api/Webhooks/` | Where the work of the two classes named in this table is done: `WebhookEvents`, `WebhookEmitter`, `WebhookResources`, `ResourceChanges`, `WebhookPayloads` behind `ConfigboxWebhookEvents`; `WebhookDispatcher`, `WebhookAttempts`, `WebhookQueue`, `WebhookDeliveries`, `WebhookSignatures`, `WebhookLicence`, `WebhookTestEvents` and `WebhookTransport` (the one place that sends) behind `ConfigboxWebhookHelper`. The old static names forward to them. A store replaces one with a class of the same name under `CbxCustom\` ([service classes](../customization/com_configbox_service_classes.md)). |
| The helper | `helpers/webhooks.php` (`ConfigboxWebhookHelper`) | `dispatch()` makes one delivery per subscription and sends immediate ones after the surrounding transaction commits; `attempt()` signs, sends, records, schedules; `deliverDue()` is the pass; `sendTest()`, `retry()`, `pruneDeliveries()`. |
| The records | `src/Api/Models/WebhooksModel.php` (entity `webhook`), `src/Api/Models/WebhookDeliveriesModel.php` (entity `webhook-delivery`, read-only) | `#__cbx_webhooks` (old name `#__configbox_webhooks`), `#__cbx_webhook_deliveries` (old name `#__configbox_webhook_deliveries`). |
| The screens | `adminwebhooks` / `adminwebhook` / `adminwebhookdeliveries` / `adminwebhookdelivery` | The form's events checkboxes (grouped by resource) are `KenedoPropertyWebhookevents`; test and retry are `KenedoPropertyWebhookactions`. |
| The pass | `src/Store/Models/CleanupModel.php::deliverWebhooks()`, CLI `configbox:webhooks:deliver` | Queued deliveries and due retries. |

Code that changes a resource fires its event with one call; it never throws:

```php
ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_UPDATED, $quoteId, $changes);
ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_ACCEPTED, $quoteId, array(), array('orderId' => $orderId), 'accepted');
```

`emit($event, $id, $changes, $context, $keyPart, $before, $settled)`: `$changes` is
`field => array(from, to)` (written out as `{from, to}`); `$keyPart` makes the idempotency id
(default: the time); `$before` is the resource as it was, for removals; `$settled` overrides
fields a later observer of the same request writes (the classic order status).

Customers and sales partners can register webhooks of their own for their quotes and orders - rows
of the same table with an owner, filtered to what that person may see, queued, https and public
addresses only. They are not part of this entity or the Webhooks screen: see
`com_configbox_customer_webhooks.md`.

## Events

Grouped as the admin form shows them. Resource = the `resourceType` and what `resource` holds.

| Key | Resource | Fires when | `changes` / `context` |
|---|---|---|---|
| `quote.requested` | quote | a quote was raised - shop, sales partner or AI agent; again when the buyer sent an amended quote (3.8.190, key part `requested-r<N>`) | after an amendment `context.revision` |
| `quote.prices_released` | quote | the store released the prices of a quote on manual pricing | `context.reason` |
| `quote.declined` | quote | the store declined a quote request for good (3.8.190) | `context.message` (the store's message to the buyer) |
| `quote.returned` | quote | the store returned a quote request for changes - the buyer may amend it (3.8.190) | `context.message` |
| `quote.expired` | quote | the validity of a draft or sent quote ran out (`Commerce2QuoteService::markExpiredQuotes()`, 3.8.260, key part `expired`) | `changes.status` |
| `quote.accepted` | quote | the quote became an order | `context.orderId` |
| `quote.approval_requested` | quote | a buyer ordered above their limit; waits for an approver of the company | `context.reason`, `context.limitNet` |
| `quote.approval_decided` | quote | an approver approved or declined | `context.approved`, `context.note`, `context.orderId` |
| `quote.store_approval_requested` | quote | the store holds an AI agent's order | |
| `quote.store_approval_decided` | quote | staff approved or declined it | `context.approved`, `context.orderId` |
| `quote.updated` | quote | reference, cost centre, notes, validity or prices changed (back office, API) | `changes` |
| `quote.deal_stage_changed` | quote | a sales partner moved the deal on its quote to another stage (3.8.250) | `changes['deal.stageId']`, `['deal.stageKey']`, `['deal.probability']` |
| `quote.deal_won` | quote | the deal was marked won, or the quote became an order (3.8.250) | `changes['deal.status']` |
| `quote.deal_lost` | quote | the deal was closed as lost (3.8.250) | `changes['deal.status']`, `['deal.lostReason']` |
| `quote.deal_updated` | quote | the expected close date or probability changed, or the deal was reopened (3.8.250) | the changed `deal.*` fields |
| `order.created` | order | an order was made (Commerce), once per order: from the cart (paid online: when promoted), from a quote - `ConfigboxWebhookEvents::orderCreated()` | `context.quoteId` (`null` from the cart); materials with *include materials* |
| `order.status_changed` | order | confirmed, partly_shipped, shipped, completed, cancelled | `changes.status` |
| `order.paid` | order | the provider reported it, or somebody marked it paid | `changes.paid` |
| `payment.status_changed` | payment | a payment attempt started, was paid, failed or was cancelled | `changes.status` |
| `company.created` | company | a sales partner or direct-customer company was made | `context.accountRequestId` when from a request |
| `company.updated` | company | its details changed | `changes` |
| `company.status_changed` | company | approved, suspended, declined | `changes.status`, `context.note` |
| `member.added` | member | a person joined a company | `context.byPartyId` |
| `member.changed` | member | role or limits changed, or suspended / reactivated (`suspendedAt`) | `changes`, `context.byPartyId` (0: the store) |
| `member.removed` | member | a person left a company | `resource: null`, `context.before` |
| `account_request.created` | account-request | somebody asked for a sales partner or company account | |
| `account_request.decided` | account-request | approved or declined | `changes.status` |
| `agent_request.created` | agent-request | a customer asked to use an AI agent | |
| `agent_request.decided` | agent-request | approved or declined | `changes.status`, `context.approved` |
| `invitation.sent` | invitation | sent, or sent again (never the link) | |
| `invitation.accepted` | invitation | accepted, or an existing account was added at once | |
| `invitation.withdrawn` | invitation | withdrawn; the link stopped working | |
| `territory.assigned` | territory | a country or region assigned to a sales partner | |
| `territory.unassigned` | territory | taken back | `resource: null`, `context.before` |
| `product.saved` | product | the product record was saved | |
| `product.deleted` | product | it was deleted | `resource: null`, `context.before: {id}` |
| `materials.import_finished` | part-source | a part-source run finished | `context.run` |
| `materials.pushed` | checkout-order | an order was handed to the ERP | `context.push` |
| `checkout_order.status_changed` | checkout-order | the classic checkout set a status (first and every change) | `context.status`, `context.statusTitle`; materials with *include materials* |
| `checkout_order.paid` | checkout-order | a classic order was paid | `context.payment` |
| `checkout_payment.state_changed` | checkout-order | a classic payment changed state | `context.payment`, `context.fromState`, `context.toState` |
| `checkout_customer.registered` | customer | a customer registered | |
| `machine_access.requested` | machine-access | a company asked for a system access (purchasing or ERP system) | never a secret |
| `machine_access.decided` | machine-access | the store approved or declined it | `context.what` (approved, declined), `context.note` |
| `machine_access.created` | machine-access | its first secret was created: the system can sign in | never the secret |
| `machine_access.secret_rotated` | machine-access | a new secret, PunchOut secret or API key | `context.what` (client, punchout, api_key), `context.previousUntil` (until when the replaced one still works; null without an overlap) |
| `machine_access.revoked` | machine-access | ended by the company or the store | `resource.status` = `revoked` |
| `recommendation.created` | chat-recommendation | somebody at the store wrote a recommendation (back office or API); the analysis' own fire nothing | `context.by` |
| `recommendation.assigned` | chat-recommendation | handed to somebody (or taken away) | `changes.assigned_to_id`, `context.by` |
| `recommendation.status_changed` | chat-recommendation | open, in progress, ready for review, completed, dismissed - also reopened by the analysis | `changes.status`, `context.by`; see [the workflow](com_configbox_recommendation_workflow.md) |
| `webhook.test` | - | the test button / `--test` | `resource: null`, `context.message` |

**Renamed keys (3.8.78).** `order.status_changed`/`order.paid` used to mean the classic checkout;
they now mean Commerce orders, and the classic ones are `checkout_order.*`. The migration
`helpers/updates/3.8.78.php` rewrites stored subscriptions; the API refuses an old key with
"The event X was renamed. Use Y." (`getRenamedKeys()`): `order.status_changed` →
`checkout_order.status_changed`, `order.paid` → `checkout_order.paid`, `payment.state_changed` →
`checkout_payment.state_changed`, `customer.registered` → `checkout_customer.registered`,
`quote.released` → `quote.prices_released`, `partner.applied`/`customer.applied` →
`account_request.created`, `partner.decided` → `account_request.decided` + `company.status_changed`,
`customer.decided` → `account_request.decided`, `agent_access.*` → `agent_request.*`,
`agent_order.approval_*` → `quote.store_approval_*`.

## The envelope and the signature

```json
{
  "event": "quote.updated",
  "id": "quote.updated:5835:1797165714",
  "occurredAt": "2026-12-13T12:41:51Z",
  "site": "https://shop.example",
  "webhook": 3,
  "resourceType": "quote",
  "resourceId": 5835,
  "resource": { "...": "as GET /cbx-api/v1/commerce/quotes/5835 returns it" },
  "changes": { "customerReference": { "from": "PO-1", "to": "PO-2" } },
  "context": {}
}
```

`changes` and `context` are present only when they hold something; `materials` only with
**Include the order's materials** on `order.created`, `checkout_order.status_changed` and
`materials.pushed`. The resource is serialized for the store's own view (prices always present).

Headers: `X-CBX-Event`, `X-CBX-Delivery`, `X-CBX-Webhook`, `X-CBX-Attempt`, `X-CBX-Signature`,
`User-Agent: ConfigBox-Webhooks/1`, plus the subscription's own headers.

`X-CBX-Signature: t=<unix>,v1=<hex>` where `v1 = HMAC-SHA256(secret, "<t>.<raw body>")`
(`ConfigboxWebhookHelper::signature()`). The receiver compares with a constant-time compare and
refuses `|now - t| > 300` s. The secret is stored encrypted (`ConfigboxSecretStore`) and
`apiSensitive` - never returned by the API.

`id` is the idempotency id `<event>:<resourceId>:<part>`; every retry of a delivery sends the
same one.

## Delivery, retries, pausing

- A dispatch makes one delivery row per active subscription that lists the event, payload
  frozen. Inside a database transaction the rows roll back with it; the **immediate** attempt is
  deferred with `$db->deferUntilCommit()`, so a receiver never hears of a change that was rolled
  back, and never before it is visible to a GET. **Queued** ones wait for the pass.
- A 2xx answer is `ok`. Anything else is `failed` with `next_attempt_at` from `RETRY_SCHEDULE`
  (60 s, 5 min, 30 min, 2 h, 12 h, 24 h); after the sixth failed attempt the delivery is `dead`.
- `deliverDue()` attempts pending and failed deliveries of ACTIVE webhooks whose time has come,
  oldest first. The maintenance cleanup runs it and prunes delivered/dead rows older than 30
  days; a cron running `configbox:webhooks:deliver` every minute is the recommended setup.
- At `PAUSE_AFTER_FAILURES` (10) failures in a row the subscription pauses (`is_active = 0`,
  `paused_at`); saving it active again clears the run.
- `emit()` and `dispatch()` never throw: a webhook is never a reason for a save to fail.

## The API

Entity `webhook` (full CRUD, all of it with `connections:manage` - reading too, an address can hold a key): `title`, `url`, `secret` (write-only), `events`
(comma-separated keys; an unknown or renamed key is refused), `include_materials`,
`delivery_mode` (`immediate|queued`), `headers` (write-only), `verify_ssl`, `is_active`, `note`.
Entity `webhook-delivery` (list and read, with `system:view`) with `payload`.

## Testing

In the Joomla dev site: `tests/specs/api/webhooks.spec.ts` (signature, retries, pausing, queueing,
refusals; the classic order event == `GET /commerce/checkout-orders/{id}`) and
`tests/specs/api/commerce-webhooks.spec.ts` (each Commerce event group == its REST GET). The
suite's receiver is `testautomation::webhookReceiver` (armed by `webhookArmReceiver`);
`webhookEmit` fires an event for a given id through `emit()`.
