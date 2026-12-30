---
sidebar_label: Receive webhooks in your own software
description: For customers and sales partners - have the shop tell your ERP, CRM or integration platform at once when a quote or order changes, signed, with only what you see in your account.
---

# Receive webhooks in your own software

> **For:** customers of a shop that runs on ConfigBox, and people at its sales partners ·
> **Last reviewed:** 2026-12-17
>
> You find webhooks in your account: tab **AI agents** in the partner area or the customer area,
> panel **Webhooks** (the jump link at the top leads there). The panel appears once the shop lets
> your account use AI assistants and API keys, and has not switched webhooks off.

A **webhook** is the shop telling your software that something happened - a quote was sent with
its prices, an order was shipped - the moment it happens. Your software does not have to ask every
few minutes. The shop sends each event as a signed message (an HTTP POST with JSON) to an address
of yours: your ERP, a small script, or a "webhook" trigger in an integration platform such as Make,
n8n, Zapier or Power Automate.

A webhook acts as **you**: each message carries the quote or order exactly as you see it in your
account (and exactly as `GET /cbx-api/v1/my/quotes/{id}` or `/my/orders/{id}` returns it with an
[API key](use-api-keys.md) of yours) - never more.

**For your developers:** the shop serves a complete reference of what arrives - every event, every
field with its type, example bodies, the headers, the signature check with a PHP and a Node.js
receiver, and the API endpoints - at `/cbx-api/v1/docs/webhooks` on the shop's own address (for
example `https://shop.example.com/cbx-api/v1/docs/webhooks`), with an OpenAPI file at
`/cbx-api/v1/docs/webhooks/openapi.json`. The panel links to it: **Documentation for developers**.
No sign-in is needed to read it.

## Set one up

1. Open **AI agents** in your account and follow **Webhooks** at the top.
2. Press **New webhook** - the form opens under the button.
3. Enter the **address of your receiver**. It must start with `https://` and be reachable from the
   internet. Addresses in a local network, on the shop's own server or in a private range are
   refused - the shop never sends into a network that is not yours.
4. Optionally give it a **name** ("ERP orders"); otherwise the host of the address is used.
5. Tick **what your software is told about** (see the list below).
6. Press **Create webhook**.

The panel then shows the webhook's **signing secret** - **once**. Copy it into your receiver right
away; the shop cannot show it again. If you lose it, delete the webhook and make a new one.

Then press **Send test event**: the shop sends a `webhook.test` message straight away and tells you
what your receiver answered.

## The events

| Group | Event | Key | When |
|---|---|---|---|
| Quotes | A quote was created | `quote.requested` | A quote was raised - also when it is asked for again after changes. |
| | A quote was sent with its prices | `quote.prices_released` | The shop priced a quote that waited for prices; it can be accepted now. |
| | A quote was changed | `quote.updated` | Its reference, cost centre, note or prices changed; what changed is listed. |
| | A quote was accepted | `quote.accepted` | It became an order; the order's id is with it. |
| | We declined a quote request | `quote.declined` | With the shop's message to you. |
| | We returned a quote request for changes | `quote.returned` | With the shop's message; it can be amended and asked for again. |
| | A quote expired | `quote.expired` | Its validity ran out before it was accepted. |
| | A deal moved to another stage | `quote.deal_stage_changed` | *Sales partners only*, where the shop uses deal stages. |
| Approvals | An order waits for a colleague's approval | `quote.approval_requested` | Somebody in your company ordered above their limit. |
| | A colleague approved or declined an order | `quote.approval_decided` | Approved, it becomes an order - or, where you pay first, it waits for you in the checkout. |
| | An AI agent's order waits for us | `quote.store_approval_requested` | The shop looks at orders from AI agents first. |
| | We approved or declined an AI agent's order | `quote.store_approval_decided` | Approved, it becomes an order - or, where you pay first, it waits for you in the checkout. |
| Orders | An order was placed | `order.created` | From the checkout, or from an accepted or approved quote. Paid online: once the payment is in. |
| | An order was confirmed, shipped, completed or cancelled | `order.status_changed` | The status before and after are with it. Also when only some of the parcels have left (*partly shipped*). |
| | An order was paid | `order.paid` | The payment arrived, or the shop marked it paid. |

You hear about the documents you see in your account: your own, and - in a company - your
colleagues' as your company's rules allow. **Sales partners** also hear about the quotes and orders
of their customers, with their own figures. A sales partner's **customer** who sets up a webhook
gets the partner's prices only - never what the partner earns.

## What arrives, and how your receiver checks it

**How your receiver checks a delivery** at the bottom of the panel shows this with two complete
receivers (PHP and Node.js); the developer reference has every field.

- A `POST` with a JSON body: `event`, `id` (the same every time the same event is sent again -
  handle each id once), `occurredAt`, `resourceType` (`quote` or `order`), `resourceId`, `resource`
  (the document), and for some events `changes` (field, from, to) and `context` (for instance the
  order id of an accepted quote, or the shop's message).
- Headers: `X-CBX-Event` (the event), `X-CBX-Webhook` (which webhook), `X-CBX-Delivery` (the
  delivery - the same on every try of it), `X-CBX-Attempt` (the try: 1 to 7 on the automatic schedule, higher when the shop sends it again by hand), and
  `X-CBX-Signature: t=<time>,v1=<signature>`; also `Content-Type` and `Accept: application/json` and
  `User-Agent: ConfigBox-Webhooks/1`.
- **The signature:** `v1` is an HMAC-SHA256 in hex, made with your signing secret over the time `t`,
  a dot and the raw body exactly as it arrived. Compute it yourself and compare; refuse a message
  whose time is more than 5 minutes off.
- Answer with any `2xx` status within 5 seconds. What your answer says is not read (the shop keeps
  its first 500 characters for the log). **Redirects are not followed** - a `301` or `302` counts as
  failed, so give the final address. A failed try is also no answer in time, no connection, a
  certificate that does not check out, or an address that is no longer on the public internet.
- After a failed try the shop tries again after 1 minute, 5 minutes, 30 minutes, 2 hours, 12 hours
  and a day - 7 tries in all, each the earliest time - then gives the message up. The shop's staff can still send
  any message again by hand, a given-up or dropped one too; such a try counts on, so `X-CBX-Attempt` can be above 7.
- The same message can arrive twice - for instance when your answer came too late. Its `id` stays
  the same: store the ids you handled and skip a known one.
- **The order of arrival is not promised.** A retry arrives after newer messages, and each message
  holds the document as it was at the event. Compare `occurredAt`, or read the current state with
  an API key (`GET /cbx-api/v1/my/quotes/{id}`) when the order matters.

Messages are sent within a minute or two of the event where the shop runs its scheduled jobs every
minute (else later), not in the same second - the shop sends them in its regular delivery run, so a slow receiver never slows down your orders. The test event
goes out at once.

## Keep an eye on it

Each webhook shows whether it is **Active** or **Paused**, its address, its last delivery and how
many messages are still waiting. **Delivery log** unfolds the last 20 messages: when, which event,
what your receiver answered, and whether the shop will try again.

- **Pause** stops the messages, but **the events are kept for 3 days** (the store may set another
  number): once you press **Switch on again** they are sent, oldest first. A message that could not
  go out within that time - because the webhook stayed paused, or your receiver kept failing - is dropped; the delivery log
  shows it as not sent. Read the current state through the API to catch up on those.
- **Delete** removes the webhook and its log.
- **After 10 failed tries in a row** the shop pauses the webhook by itself and sends you an e-mail.
  A failed test event counts as a failed try but never pauses by itself. Fix your receiver, send
  the test event, then switch it on again - what waited is sent then (up to 3 days back, or the store's number).
- If the shop paused a webhook, only the shop can switch it on again - please contact them.

You can have up to 5 webhooks (the shop may allow more or fewer).

## With an API key

Your software can manage its webhooks itself, with an [API key](use-api-keys.md) of yours:
`GET`/`POST /cbx-api/v1/my/webhooks`, `GET`/`PATCH`/`DELETE /cbx-api/v1/my/webhooks/{id}` and
`POST /cbx-api/v1/my/webhooks/{id}/test`. Listing needs a key that may read your account; making,
changing and deleting needs the preset **Configure products and request quotes**, **Order - within
the limits** or **Keep my customers in sync** (permission `account:manage`). The answer to `POST`
carries the signing secret - once. A webhook made with a key never hears more than that key could
read: a sales partner's webhook includes the customers' documents only when the key may read them.

The developer reference on the shop's address (see the top of this page) lists these endpoints with
their answers and every error code (`401`, `403`, `404`, `405`, `409`, `422`, `429`).
