---
sidebar_position: 6
sidebar_label: Connect webhooks
description: Have the store tell other systems what happened - an order placed or paid, a customer registered, a product saved - as signed JSON POSTed to a URL, retried until it arrives.
---

# Connect webhooks

> **Audience:** store admins, and the developer or integration platform on the other end · **Scope:** the Webhooks screen · **Last reviewed:** 2026-12-13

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
   materials, and the classic checkout - and each says when it fires. An order event can also
   carry the order's **materials list** - tick **Include the order's materials** for an ERP or a
   production system that wants the parts.

   ![The Webhook form](img/webhook-form.jpeg)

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
it and the order carries a list;
it is the same document the ERP hand-over sends
([Work with an order's materials](../materials/work-with-an-orders-materials.md)).

**Answer quickly with a 2xx** (an empty `200` or `204` is fine) and do the work afterwards:
the store waits five seconds at most, and anything else counts as a failure and is retried.

## Good to know

- **Customers' own webhooks** are not in this list. Customers and sales partners can set up
  webhooks for their own quotes and orders in their account; you find them under **Automation ›
  Customer webhooks** - see [Let customers set up webhooks](customer-webhooks.md). The list here
  says how many there are.

- The events and when each fires are listed on the form, and for developers in the technical
  note `technical/com_configbox_webhooks.md` and in the `webhooks` section of the store's OpenAPI
  document (`/cbx-api/v1/openapi.json`).
- **Renamed events (December 2026).** The events of the classic checkout are now
  `checkout_order.status_changed`, `checkout_order.paid`, `checkout_payment.state_changed` and
  `checkout_customer.registered`; `order.*` and `payment.*` are the Commerce orders. Webhooks you
  had were switched to the new names by the update; a receiver that checks the event name needs
  the new ones.
- Webhooks can be created and managed over the API too (entity `webhook`, in the `store` area;
  the secret and the extra headers are write-only there). The deliveries are readable as
  `webhook-delivery`.
- Payloads carry data about the thing that happened - an order with its addresses, a customer
  with theirs. Treat the receiver like the personal data it gets.
- An inbound webhook - a payment provider telling the store a payment settled - is something
  else and is set up on the payment method, not here.
