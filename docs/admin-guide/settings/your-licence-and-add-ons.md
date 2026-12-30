---
sidebar_position: 1.5
sidebar_label: Your licence and add-ons
description: What your CBX licence includes, the three add-ons, free 4-week previews, what happens when an add-on ends, and the Licence screen with Check now.
---

# Your licence and add-ons

> **Audience:** store admins · **Scope:** the Licence and add-ons screen, the licence notices · **Last reviewed:** 2026-12-14

**What this does** — Your CBX licence decides which parts of CBX run in your store. Everything is
part of the base licence except three **add-ons** you can add to it. The **Licence and add-ons**
screen shows what your licence includes, lets you check it at once, and links to the client portal
where you order an add-on or try one free for 4 weeks.

## What the base licence includes

The configurator (products, rules, calculations), the shop with cart, checkout, payments, shipping
and taxes, quotes and orders with the deal pipeline, company accounts with approvals, documents and
PDFs, all languages (with the translations you write yourself), site search, and the command line for deployments and maintenance. One live
address plus three test addresses.

## The three add-ons

| Add-on | What it adds |
|---|---|
| **Sales partner portal** | Sales partners with their own area, commission and partner prices, regional sales managers, sales territories and the map. |
| **AI agents, procurement and API** | The store's REST API and webhooks (for example an ERP or CRM sync), the AI assistant on your website and the conversation insights, the AI tools for your back office, [the translation of your catalogue by AI](add-a-language.md), your customers' own AI agents, purchasing systems (PunchOut, purchase orders), AI checkout platforms, and API keys and webhooks for your customers. |
| **Bill of materials** | Materials lists per product, parts from your ERP, the materials of every order and the production sheet, and the hand-over to your ERP. |

Some parts need two add-ons: the materials part of the API and of webhooks needs **Bill of
materials** and **AI agents, procurement and API**; the sales partner part of the API needs **Sales
partner portal** and **AI agents, procurement and API**.

## The Licence and add-ons screen

Open it from the licence card on the **Dashboard** (**Licence and add-ons**), or from a menu entry
marked **Not in your licence**.

- **Your licence** — the end of your licence key, the licence holder, the term, which address this
  site is (**Live site**, **Test site** or **Development site**) and when the licence was last
  checked.
- **Check now** — asks the licence server at once. Use it after you ordered an add-on and it has not
  appeared yet. It works once a minute.
- **Add-ons** — each add-on with **In your licence** or **Not in your licence**, how you have it
  (**Ordered**, **Free preview**, **Included free of charge**) and until when. Buttons lead to the
  client portal: **Try free for 4 weeks**, **Order**, **Keep it** during a preview.
- **Licence key** — enter a new key here. A new key is checked right away.

## When an add-on is not in your licence

Its screens are not in the menu. Instead there is one muted entry per add-on, for example **Bill of
materials · Not in your licence**, that leads to the Licence screen. Opening one of its screens
directly shows a card saying the add-on is not part of your licence, with **Order** and, if you
have not tried it yet, **Try free for 4 weeks**. Its settings groups are replaced by one line that
says the same. In the setup assistant the feature shows the tag **Not in your licence** instead of
a checkbox.

Before a licence key is entered, or before it was checked for the first time, the same places say
**Needs a licence** instead: nothing says yet what your licence holds. Orders work without a licence;
only the add-ons wait for it.

Your shop's visitors never see any of this: for them the feature is simply not there, as if you had
switched it off.

## Try an add-on free for 4 weeks

Each add-on can be tried once per licence, for 28 days. **Try free for 4 weeks** opens the client
portal; start the preview there. Your shop picks it up within a minute. If it does not, click
**Check now**.

While it runs, the dashboard and the add-on's screens say **You are trying … – 21 days left** with
the end date and a **Keep it** button. Keeping it continues without interruption.

## When an add-on ends

Nothing is deleted. The add-on's screens are hidden again and its data is kept; when the add-on
returns, everything is back as it was.

- 30 days before an add-on ends with your licence term, the dashboard tells you. For **AI agents,
  procurement and API** it also says when your customers' purchasing systems or API keys, or your
  own connections (API keys and webhooks), stop working with it.
- For 90 days after the end, the Licence screen offers **Download the data of this add-on** - a ZIP
  file with everything the add-on stored (never passwords or keys).
- When **Bill of materials** comes back, the dashboard offers once to add the materials to the
  orders placed while it was off. They are worked out with the current materials lists and marked
  as added later.
- Quotes a sales partner already sent stay valid; agent orders waiting for your approval can still
  be decided.

## If the licence cannot be checked

CBX checks your licence once a day in the background. No visitor waits for it, and your shop never
goes offline because of the licence.

- If a check fails, nothing changes. CBX tries again an hour later.
- From the second day without a successful check, the dashboard shows **CBX could not check your
  licence since …** with **Check now**.
- After three days without a successful check, the add-ons pause until the next successful check.
  The shop and everything in the base licence keep running.
- If your licence has expired, the add-ons keep working for 14 days. After that they are off and
  products can no longer be changed until you renew. The shop keeps selling and orders can still be
  processed.

If your store is not on PHP-FPM, schedule the licence check as described in
[Schedule the recurring scripts](../getting-started/schedule-the-recurring-scripts.md#licence-check).

## Test and development sites

Your three test addresses get the same add-ons as your live site and do not count as installations.
Local development addresses (localhost, addresses ending in .local, .test or .ddev.site, and a few
others) need no registration.
