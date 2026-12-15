---
sidebar_label: Receive webhooks in your own software
description: For customers and sales partners - have the shop tell your ERP, CRM or integration platform at once when a quote or order changes, signed, with only what you see in your account.
---

# Receive webhooks in your own software

> **For:** customers of a shop that runs on ConfigBox, and people at its sales partners ·
> **Last reviewed:** 2026-12-14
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
| | A colleague approved or declined an order | `quote.approval_decided` | Approved, it became an order. |
| | An AI agent's order waits for us | `quote.store_approval_requested` | The shop looks at orders from AI agents first. |
| | We approved or declined an AI agent's order | `quote.store_approval_decided` | Approved, it became an order. |
| Orders | An order was placed | `order.created` | From an accepted or approved quote. |
| | An order was confirmed, shipped, completed or cancelled | `order.status_changed` | The status before and after are with it. |
| | An order was paid | `order.paid` | The payment arrived, or the shop marked it paid. |

You hear about the documents you see in your account: your own, and - in a company - your
colleagues' as your company's rules allow. **Sales partners** also hear about the quotes and orders
of their customers, with their own figures. A sales partner's **customer** who sets up a webhook
gets the partner's prices only - never what the partner earns.

## What arrives, and how your receiver checks it

**How your receiver checks a delivery** at the bottom of the panel shows this with a short code
sample.

- A `POST` with a JSON body: `event`, `id` (the same every time the same event is sent again -
  handle each id once), `occurredAt`, `resourceType` (`quote` or `order`), `resourceId`, `resource`
  (the document), and for some events `changes` (field, from, to) and `context` (for instance the
  order id of an accepted quote, or the shop's message).
- Headers: `X-CBX-Event` (the event), `X-CBX-Webhook` (which webhook), `X-CBX-Attempt` (the try),
  and `X-CBX-Signature: t=<time>,v1=<signature>`.
- **The signature:** `v1` is an HMAC-SHA256 in hex, made with your signing secret over the time `t`,
  a dot and the raw body exactly as it arrived. Compute it yourself and compare; refuse a message
  whose time is more than 5 minutes off.
- Answer with any `2xx` status within 5 seconds. Otherwise the shop tries again after 1 minute,
  5 minutes, 30 minutes, 2 hours, 12 hours and a day, then gives the message up.

Messages are sent within a few minutes of the event, not in the same second - the shop sends
them in its regular delivery run, so a slow receiver never slows down your orders.

## Keep an eye on it

Each webhook shows whether it is **Active** or **Paused**, its address, its last delivery and how
many messages are still waiting. **Delivery log** unfolds the last 20 messages: when, which event,
what your receiver answered, and whether the shop will try again.

- **Pause** stops the messages. Events are kept meanwhile and sent once you press **Switch on
  again**.
- **Delete** removes the webhook and its log.
- **After 10 failed tries in a row** the shop pauses the webhook by itself and sends you an e-mail.
  Fix your receiver, send the test event, then switch it on again - what waited is sent then.
- If the shop paused a webhook, only the shop can switch it on again - please contact them.

You can have up to 5 webhooks (the shop may allow more or fewer).

## With an API key

Your software can manage its webhooks itself, with an [API key](use-api-keys.md) of yours:
`GET`/`POST /cbx-api/v1/my/webhooks`, `GET`/`PATCH`/`DELETE /cbx-api/v1/my/webhooks/{id}` and
`POST /cbx-api/v1/my/webhooks/{id}/test`. Listing needs a key that may read your account; making,
changing and deleting needs the preset **Configure products and request quotes**, **Order - within
the limits** or **Keep my customers in sync** (permission `account:write`). The answer to `POST`
carries the signing secret - once. A webhook made with a key never hears more than that key could
read: a sales partner's webhook includes the customers' documents only when the key may read them.
