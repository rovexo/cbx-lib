---
sidebar_position: 6
sidebar_label: Connect webhooks
description: Have the store tell other systems what happened - an order placed or paid, a customer registered, a product saved - as signed JSON POSTed to a URL, retried until it arrives.
---

# Connect webhooks

> **Audience:** store admins, and the developer or integration platform on the other end · **Scope:** the Webhooks screen · **Last reviewed:** 2026-12-21

> **Add-on:** Webhooks are part of the add-on **AI agents, procurement and API**. Without it the screen shows a note instead, keys and webhooks you set up are kept and work again when the add-on returns. See [Your licence and add-ons](your-licence-and-add-ons.md).

**What this does** — A **webhook** is the store telling another system what just happened,
the moment it happens: a quote was requested or accepted, an order changed status or was paid, a
company asked for an account and was approved, an invitation was sent, a product was saved, a
parts import finished. The store POSTs the event as JSON to a URL you
name, signs it so the receiver can be sure it came from your store, retries when the receiver
is down, and keeps a record of every delivery. It is how an ERP, a CRM, a shipping tool, a
spreadsheet or an integration platform (Make, n8n, Zapier, Synesty) follows the store without
anyone pressing a button and without any code on this side.

## Steps

1. Open **CBX → Automation → Webhooks** and click **Add**.
2. Give it a **title** (the system on the other end), and the **URL** the receiver listens
   at. The URL comes from the receiver - an integration platform shows it when you create a
   "webhook" trigger there; a developer gives you theirs.
3. A **signing secret** is generated for the new webhook. Copy it to the receiver: it verifies
   every delivery with it (see *For the receiver* below). You can paste your own instead.
4. Tick the **events** the receiver should get. They are grouped by what they are about -
   quotes, orders, payments, companies, members, requests, invitations, territories, products,
   materials, and the classic checkout - and each says when it fires (*Which event do I need?*
   below helps choosing). The events about an order of the classic checkout can also carry the
   order's **materials list** - tick **Include the order's materials** for an ERP or a production
   system that wants the parts.

   ![The Webhook form](img/webhook-form.webp)

5. **Delivery**: *At once* sends the event while it happens - the checkout or the save waits a
   few seconds at most for the receiver. *Queued* holds deliveries for the next delivery pass
   (the maintenance job, or a cron running `configbox:webhooks:deliver` every minute) - pick it
   for a slow receiver, or when the store must never wait for one.
6. Save, then click **Send the test event**. The receiver gets a `webhook.test` event with a
   real signature; the form says what came back. The delivery is listed under **Deliveries**
   like any other.

## What happens next

- Every event becomes one **delivery** per webhook. A delivery the receiver answered with a
  2xx status is **Delivered**; one it did not answer, or answered with an error, is **Failed,
  retrying** - it is tried again after 1 minute, then 5, 30, 2 hours, 12 hours and a day, and
  then **Given up**. A retry sends the same payload with the same idempotency `id`, so a receiver
  that keys on it never handles an event twice.
- **Deliveries** under the webhook lists them newest first with the attempts, the receiver's
  answer and the next attempt. Open one to see the payload as it was sent and to **Send this
  delivery again** by hand - whatever the schedule says.
- A webhook that fails **ten deliveries in a row** switches itself off (its **Active** goes to
  No, and the list shows the failures). Fix the receiver, switch it back on, and retry the
  deliveries that matter; the failure count starts over.
- Deliveries older than 30 days are removed by the maintenance job.

## Which event do I need?

What you want the other system to do, and the event to tick for it. Each link opens the event's
section in the reference, with when exactly it fires and an example of what arrives.

- **Send an order to the ERP or the accounting tool when it is placed** - [`order.created`](../../technical/reference/webhooks/orders-and-payments.md#order-created). It is sent once
  for every order: placed in the checkout (on account or by invoice at once; paid online once the
  payment is in, just before `order.paid`), placed by an AI agent, or made from a quote that was
  accepted or approved. An order that waits for an approval is sent when it is approved.
  With the classic checkout: [`checkout_order.status_changed`](../../technical/reference/webhooks/classic-checkout.md#checkout-order-status-changed).
- **Produce or ship only once the money is in** - [`order.paid`](../../technical/reference/webhooks/orders-and-payments.md#order-paid); with the classic checkout [`checkout_order.paid`](../../technical/reference/webhooks/classic-checkout.md#checkout-order-paid).
- **Tell a shipping tool, or the customer's ERP, that an order was confirmed, partly shipped, shipped or
  cancelled** - [`order.status_changed`](../../technical/reference/webhooks/orders-and-payments.md#order-status-changed).
- **Book payments and follow failed ones in accounting** - [`payment.status_changed`](../../technical/reference/webhooks/orders-and-payments.md#payment-status-changed); with the classic checkout [`checkout_payment.state_changed`](../../technical/reference/webhooks/classic-checkout.md#checkout-payment-state-changed).
- **Tell the CRM a company was approved** - [`company.created`](../../technical/reference/webhooks/companies-and-their-people.md#company-created) (an approved request that makes a new company)
  and [`account_request.decided`](../../technical/reference/webhooks/requests-and-invitations.md#account-request-decided) (every decision on a request, also into an existing company).
- **Tell the CRM about a new sales partner or company application** - [`account_request.created`](../../technical/reference/webhooks/requests-and-invitations.md#account-request-created).
- **Block a customer elsewhere when you suspend their company** - [`company.status_changed`](../../technical/reference/webhooks/companies-and-their-people.md#company-status-changed).
- **Keep a company's details and contacts in step in the CRM** - [`company.updated`](../../technical/reference/webhooks/companies-and-their-people.md#company-updated), [`member.added`](../../technical/reference/webhooks/companies-and-their-people.md#member-added), [`member.changed`](../../technical/reference/webhooks/companies-and-their-people.md#member-changed), [`member.removed`](../../technical/reference/webhooks/companies-and-their-people.md#member-removed).
- **Follow quotes in the sales pipeline** - [`quote.requested`](../../technical/reference/webhooks/quotes.md#quote-requested), [`quote.prices_released`](../../technical/reference/webhooks/quotes.md#quote-prices-released), [`quote.accepted`](../../technical/reference/webhooks/quotes.md#quote-accepted), [`quote.expired`](../../technical/reference/webhooks/quotes.md#quote-expired); a sales partner's own pipeline:
  [`quote.deal_stage_changed`](../../technical/reference/webhooks/quotes.md#quote-deal-stage-changed), [`quote.deal_won`](../../technical/reference/webhooks/quotes.md#quote-deal-won), [`quote.deal_lost`](../../technical/reference/webhooks/quotes.md#quote-deal-lost).
- **Remind somebody that an order waits for an approval** - [`quote.approval_requested`](../../technical/reference/webhooks/quotes.md#quote-approval-requested) (a colleague's approval), [`quote.store_approval_requested`](../../technical/reference/webhooks/quotes.md#quote-store-approval-requested) (the
  store's approval of an AI agent's order).
- **Keep a PIM, a marketplace feed or a search index up to date** - [`product.saved`](../../technical/reference/webhooks/catalog.md#product-saved) and [`product.deleted`](../../technical/reference/webhooks/catalog.md#product-deleted).
- **Know when a parts import failed, or whether the ERP took an order's materials** - [`materials.import_finished`](../../technical/reference/webhooks/materials.md#materials-import-finished), [`materials.pushed`](../../technical/reference/webhooks/materials.md#materials-pushed).
- **Keep an IT log of the purchasing and ERP systems that may order** - [`machine_access.requested`](../../technical/reference/webhooks/purchasing-and-erp-systems.md#machine-access-requested), [`machine_access.decided`](../../technical/reference/webhooks/purchasing-and-erp-systems.md#machine-access-decided), [`machine_access.created`](../../technical/reference/webhooks/purchasing-and-erp-systems.md#machine-access-created), [`machine_access.secret_rotated`](../../technical/reference/webhooks/purchasing-and-erp-systems.md#machine-access-secret-rotated), [`machine_access.revoked`](../../technical/reference/webhooks/purchasing-and-erp-systems.md#machine-access-revoked).
- **Turn recommendations from the AI assistant's conversations into tickets** - [`recommendation.created`](../../technical/reference/webhooks/recommendations.md#recommendation-created), [`recommendation.assigned`](../../technical/reference/webhooks/recommendations.md#recommendation-assigned), [`recommendation.status_changed`](../../technical/reference/webhooks/recommendations.md#recommendation-status-changed).
- **Check that the receiver works** - [`webhook.test`](../../technical/reference/webhooks/testing.md#webhook-test), with the button on the webhook.

One action often sends several events - a payment that settles an order sends
`payment.status_changed`, `order.paid` and `order.status_changed`. Tick the one you act on; each
event's section lists the ones that come with it.

## For the receiver

Every delivery is a `POST` with `Content-Type: application/json` and these headers:

| Header | Holds |
|---|---|
| `X-CBX-Event` | the event key, e.g. `quote.accepted` |
| `X-CBX-Delivery` | the delivery's id - one per attempt series |
| `X-CBX-Webhook` | the webhook's id |
| `X-CBX-Attempt` | 1 on the first try, counting up on retries |
| `X-CBX-Signature` | `t=<unix time>,v1=<hex>` - see below |

**Verify the signature.** Compute HMAC-SHA256 with the signing secret over the string
`<t>.<raw request body>` (the timestamp, a dot, the body exactly as received) and compare it
to `v1`. Refuse a `t` older than five minutes - that stops a captured delivery being replayed.

```php
[$t, $v1] = explode(',', $_SERVER['HTTP_X_CBX_SIGNATURE']);
$t = substr($t, 2); $v1 = substr($v1, 3);
$body = file_get_contents('php://input');
$ok = hash_equals(hash_hmac('sha256', $t.'.'.$body, $secret), $v1) && abs(time() - (int) $t) < 300;
```

**The body** is one envelope:

```json
{
  "event": "order.status_changed",
  "id": "order.status_changed:1234:shipped:1765620000",
  "occurredAt": "2026-12-13T10:00:00Z",
  "site": "https://shop.example.com",
  "webhook": 3,
  "resourceType": "order",
  "resourceId": 1234,
  "resource": { "id": 1234, "number": "O-2026-0042", "status": "shipped", "total": { "net": "1290.00", "currency": "EUR" }, "lines": [] },
  "changes": { "status": { "from": "confirmed", "to": "shipped" } }
}
```

`resource` is the record exactly as the HTTP API's `GET /cbx-api/v1/commerce/orders/1234` returns
it - every event carries its record in the API's shape, so a receiver that reads the API reads
every event. `changes` lists what changed (before and after), `context` what only the event knows
(the store's note, the order a quote became). `id` is the idempotency id - the same on every retry
of one event, different for every new event. `materials` is present only when the webhook includes
it and the event is about a classic checkout order that carries a list;
it is the same document the ERP hand-over sends
([Work with an order's materials](../materials/work-with-an-orders-materials.md)).

**Answer quickly with a 2xx** (an empty `200` or `204` is fine) and do the work afterwards:
the store waits five seconds at most, and anything else counts as a failure and is retried.

## Good to know

- **Customers' own webhooks** are not in this list. Customers and sales partners can set up
  webhooks for their own quotes and orders in their account; you find them under **Automation ›
  Customer webhooks** - see [Let customers set up webhooks](customer-webhooks.md). The list here
  says how many there are.

- Every event is described in the [webhook reference](../../technical/reference/webhooks/README.md): the
  [overview](../../technical/reference/webhooks/README.md#the-events) lists them all, and each event's section says exactly when
  it fires and when not, what it is good for, every `changes` and `context` key, the events that
  come with it, and shows an example body; the payload pages describe every field of the record.
  Your store also publishes them in the `webhooks` section of its OpenAPI document
  (`/cbx-api/v1/openapi.json`) - including events your store's customization adds. For developers:
  [Webhooks](../../technical/com_configbox_webhooks.md).
- **Renamed events (December 2026).** The events of the classic checkout are now
  `checkout_order.status_changed`, `checkout_order.paid`, `checkout_payment.state_changed` and
  `checkout_customer.registered`; `order.*` and `payment.*` are the Commerce orders. Webhooks you
  had were switched to the new names by the update; a receiver that checks the event name needs
  the new ones.
- Webhooks can be created and managed over the API too (entity `webhook`, with a key
  that may write `store`; the secret and the extra headers are write-only there). The deliveries are readable as
  `webhook-delivery` with a key that may read `system`.
- Payloads carry data about the thing that happened - an order with its addresses, a customer
  with theirs. Treat the receiver like the personal data it gets.
- An inbound webhook - a payment provider telling the store a payment settled - is something
  else and is set up on the payment method, not here.
