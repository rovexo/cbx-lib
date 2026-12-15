---
sidebar_label: "Webhooks"
sidebar_position: 12
description: "What's new for integrations — the store tells other systems what happened: signed JSON, retried until it arrives, every delivery on record."
---

# Latest features: webhooks

> **Licence:** part of the add-on **AI agents, procurement and API** - not in the base licence. It can be tried free for 4 weeks.

← [Back to Latest features](README.md)

## At a glance

**Value:** The store tells your other systems what happened the moment it happens — no polling, no
code on the store's side.

**For:** merchant (who connects Make, n8n, Zapier or Synesty themselves) · developer and integrator
(ERP, CRM, fulfilment).

**Problem it solves:** Without events, every integration has to ask the store again and again whether
something changed — or someone copies orders into the ERP by hand.

**Key benefits:**
- Pick a URL and the events you want; the store sends each one as JSON.
- Events grouped by what they are about: quotes, orders, payments, companies, members, account and
  AI-agent requests, invitations, territories, products, materials and the classic checkout.
- Every event carries the record exactly as the HTTP API returns it - one shape to learn.
- Orders can carry their materials list for production.
- Deliveries that fail are retried on a schedule and can be re-sent by hand.
- Every delivery is signed, so the receiver knows it came from your store.

**Proof points:**
- **Signed with HMAC-SHA256** (`X-CBX-Signature: t=…,v1=…`) over the timestamp and body, with a
  five-minute replay window; the secret is stored encrypted. → [Webhooks, technically](../../technical/com_configbox_webhooks.md)
- **Retries after 1 minute, 5, 30, 2 hours, 12 hours and a day**; a webhook that fails ten times in a
  row switches itself off.
- **40 event types** plus a test event (since 3.8.145 also the five of a purchasing system's access), each about one record (`resourceType`, `resourceId`,
  `resource`), with `changes` listing what changed. → [Commerce REST resources](../../technical/com_configbox_commerce_api.md)
- **Declared in the OpenAPI document**: its `webhooks` section names every event and points at the
  same schema the REST API uses for the record.
- **An idempotency key per event**, the same on every retry, so the receiver never handles an event
  twice.

**What sets it apart:**
- Every attempt is on record with the receiver's answer, visible in the admin.
- Also manageable through the HTTP API, the MCP server and the command line.

**Platforms:** Joomla: built and tested · WordPress: ships · Magento 2: ships (Commerce events only
where CBX's own Commerce runs).

**Visuals:**
- [The webhook form: URL, events, test button](../../admin-guide/settings/img/webhook-form.jpeg) — dark version too
- Visual wanted: the delivery log of a webhook with a failed and a retried delivery.

**What it is for.** An ERP, a CRM, a shipping tool, a spreadsheet, an integration platform (Make,
n8n, Zapier, Synesty) - anything that should react to the store without polling it and without a
line of code on the store's side. A **webhook** names a URL, a signing secret and the events it
wants; the store POSTs each event as JSON the moment it happens.

**The events.** They are grouped by the record they are about. *Quotes:* requested, prices
released, accepted, waiting for a company approver and decided, waiting for the store's approval of
an AI agent's order and decided, changed. *Orders:* created, status changed, paid; *payments:*
status changed. *Companies* (sales partners and direct customers): created, changed, status changed;
*members:* added, changed, removed. *Requests:* somebody asked for a [sales partner](sales-partners.md)
or company account, or to use an AI agent, and the store decided. *Invitations:* sent, accepted,
withdrawn. *Territories:* assigned, taken back. *Products:* saved, deleted. *Materials:* a parts
import finished, an order was handed to the ERP. *Classic checkout:* an order changed status or
was paid, a payment changed state, a customer registered - and a test event from the button.

**One shape.** Every event carries its record (`resource`) exactly as `GET /cbx-api/v1/commerce/...`
returns it, with `changes` (what changed, before and after) and `context` (what only the event
knows - the store's note, the order a quote became). An integration that reads the API reads every
event. An order event can carry the order's frozen **materials list**, the same document the ERP
hand-over sends, so a production system gets the parts with the order.

**Trust.** Every delivery is signed: `X-CBX-Signature: t=<unix>,v1=<HMAC-SHA256>` over the
timestamp and the raw body, with a five-minute replay window; the secret is stored encrypted and
never leaves through the API. Every envelope carries an idempotency `id` that is the same on every
retry, so a receiver never handles an event twice.

**Reliability.** A delivery the receiver did not answer 2xx is retried after 1 minute, 5, 30, 2
hours, 12 hours and a day, then given up; every attempt is on record with the receiver's answer,
and any delivery can be sent again by hand. A webhook that fails ten times in a row switches
itself off rather than hammering a dead endpoint. *At once* delivery sends while the event
happens (the store waits five seconds at most); *Queued* leaves it to the delivery pass - the
maintenance job, or `configbox:webhooks:deliver` on a cron.

**Surfaces.** CBX → Webhooks (the form with the events, the test button, the delivery log with
retry); the entity API (`webhook`, `webhook-delivery`) and the MCP server; the CLI.

- [Admin Guide: connect webhooks](../../admin-guide/settings/connect-webhooks.md)
- [For developers: the envelope, the signature, the events](../../technical/com_configbox_webhooks.md)

**Who it is for.** Store owners who connect an integration platform themselves, and developers
who wire the store to an ERP, CRM or fulfilment system.

**Requirements and limits.** Part of the CBX application on Joomla, WordPress and Magento 2. The
receiver must answer over HTTP(S) within the time allowed; *Queued* delivery and the retries need
the maintenance job or the `configbox:webhooks:deliver` command on a schedule. Webhooks announce
what happened - they do not accept commands; for that, use the [HTTP API](http-api.md).

*Next: [the HTTP API](http-api.md) · [materials lists](materials-lists.md) ·
[back to Latest features](README.md)*
