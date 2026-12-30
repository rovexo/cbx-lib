---
sidebar_position: 6.5
sidebar_label: Let customers set up webhooks
description: Customers and sales partners can have their own software told when their quotes and orders change. How you allow it, how many each may have, and the Customer webhooks screen to watch, pause and delete them.
---

# Let customers set up webhooks

> **Audience:** store admins · **Scope:** Settings › Customers' AI Assistants, and Automation ›
> Customer webhooks · **Last reviewed:** 2026-12-14

> **Add-on:** Customer webhooks are part of the add-on **AI agents, procurement and API**. Without it the screen shows a note instead, keys and webhooks you set up are kept and work again when the add-on returns. See [Your licence and add-ons](your-licence-and-add-ons.md).

**What this does** — Besides your own [webhooks](connect-webhooks.md), customers and the people of
your sales partners can set up webhooks **for themselves**, in the tab **AI agents** of their
customer or partner area (or with their own API key). Their ERP, CRM or integration platform then
hears at once when one of their quotes or orders changes - a quote sent with its prices, accepted
or expired, an order placed, shipped or paid, an approval waiting - instead of asking every few
minutes. What customers see is described in the customer guide:
[Receive webhooks in your own software](../../customer-guide/receive-webhooks.md).

Their developers find everything about the messages - every event and field, the headers, the
signature check with sample code, what their receiver answers - in a reference your shop serves
itself at `/cbx-api/v1/docs/webhooks` (no sign-in needed; it names your shop and leaves out
everything that only you see). The customer's panel links to it as **Documentation for
developers**. To change it, see [The webhook reference](../../customization/storefront/webhook-reference.md).

What a customer's webhook carries is decided by the store, not by the customer:

- **Only their own business.** A delivery carries the quote or order exactly as that account sees
  it in its area - its own documents and, in a company, its colleagues' as the company's rules allow;
  for a sales partner also its customers' documents with the partner's figures. A sales partner's
  customer gets the partner's prices only, never what the partner earns. Your internal notes, list
  prices beside your own, who released a price and why, are never in it.
- **Only events about their quotes and orders** - never store events such as products, companies,
  requests, territories, materials or payments. Which events they may choose is the last column of
  the [webhook overview](../../technical/reference/webhooks/README.md#the-events); each event's
  section there says when it fires and what its `context` holds for a customer.
- **Only to the internet.** The address must be `https://` and on the public internet; addresses in
  your network, on the store's own server or in a private range are refused, when the webhook is
  made and again before every delivery.
- **Never in the way of an order.** Customers' deliveries are queued and sent by the delivery run
  (the same scheduled job as your queued webhooks - see *Schedule webhook deliveries* on the
  Webhooks screen), so a slow receiver of a customer never slows down a checkout.

## Allow it

1. Open **Settings**, unfold **Customers' AI Assistants (Agentic Storefront)** and find the part
   **Webhooks of customers and sales partners** at its end.
2. **Customers and sales partners may set up webhooks** - **Yes** (the default) or **No**.
3. **Webhooks per person** - how many one person may have (1 to 50, default 5).
4. Press **Save**.

**Who gets the panel:** the same accounts that may use AI assistants and API keys - see
[Decide who may use an AI agent](../ai-assistant/decide-who-may-use-an-ai-agent.md). An account you
switch off for AI agents keeps its webhooks listed but gets no deliveries; switching webhooks off
here stops every customer's deliveries and nobody can add one. Your own webhooks are not affected.

## Watch, pause and delete them

Open **Automation › Customer webhooks**. The list shows every customer webhook with the customer
(and their company), the address, the events, whether it is **Active** or **Paused** (and by whom),
and the last delivery.

- **Pause** stops its deliveries. A webhook **you** paused cannot be switched on again by the
  customer - their panel says "We paused this webhook. Please contact us".
- **Switch on again** resumes it. Its events were kept while it was paused and go out with the next
  delivery run, oldest first. A delivery that could not go out within 3 days is dropped and shows
  as not sent in the customer's log. To keep them longer (or shorter, at least 2 days), define
  `CBX_CUSTOMER_WEBHOOK_HOLD_DAYS` in a system override - see
  [The webhook reference](../../customization/storefront/webhook-reference.md).
- **Delete** removes it with its delivery log.

**Expected result:** the row shows its new state at once; a deleted one is gone, and the customer's
panel no longer lists it.

The store's own **Webhooks** list never shows customer webhooks; it says how many there are and
links here.

## Good to know

- A customer webhook that fails **10 times in a row** is paused by the system, and its owner gets
  an e-mail saying so. They switch it on again themselves once their receiver works.
- Deliveries are signed exactly like your own webhooks (`X-CBX-Signature`, HMAC-SHA256 with the
  webhook's secret), retried on the same schedule and pruned after 30 days.
- Customers can manage webhooks with their API keys too (`/cbx-api/v1/my/webhooks`); making and
  deleting needs the permission `account:manage`, which the presets **Configure products and request
  quotes**, **Order - within the limits** and **Keep my customers in sync** carry.
- For developers: [Customers' own webhooks](../../technical/com_configbox_customer_webhooks.md), and the
  [webhook reference](../../technical/reference/webhooks/README.md) with every event and its payload.
