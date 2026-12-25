---
sidebar_position: 6
sidebar_label: Read the dashboard
description: Your start page - what waits for you, how the store is doing, and what its health check says.
---

# Read the dashboard

> **Audience:** store admins · **Scope:** the CBX Dashboard screen · **Last reviewed:** 2026-12-23

:::note CBX 4.0 looks different
This guide shows CBX 4.1. CBX 4.0 has the older dashboard: cards side by side instead of one list - *Store at a
glance* on top, *Account requests*, *Store setup*, the *Commerce* panel open, then *Catalog*, *News*, *Health* and
*System*. They tell you the same things, but every card shows to everyone who opens the dashboard, and there is
no box to ask the assistant.
:::

**What this does** — The Dashboard is your start page. It lists what waits for **you** — what you
may decide or fix, nothing else — and shows how the store is doing beside it. At the bottom, a line
sums up the store itself: setup, health, licence, server and catalog. It is the first place to look
in the morning, and when something misbehaves.

![The CBX dashboard](./img/dashboard.webp)

## What is on it

- **The headline** — how many things wait for you, and how many of them today, with the order
  value of the last 30 days against the 30 days before.
- **Ask about your store** — a box for questions to the back office's assistant, with a few
  questions to start from. It is there only when the assistant is set up (the *AI* add-on, the
  assistant switched on and connected) — see [Run your store with the back-office assistant](../ai-assistant/run-your-store-with-the-backend-assistant.md). A regional
  sales manager does not get it.
- **Waiting for you** — one list, in three groups: **Today**, **This week** and **When you have
  time**. Above it, tabs narrow it to **Sales**, **Accounts** or **Store**. Each row says what it is,
  how long it has been waiting, and has one button to deal with it; a row with an arrow opens to
  the details. The list holds only what *you* may act on, and the counts follow it — an employee
  who is not an approver sees no requests to decide, and only those who may change the settings
  see the setup and the health check:
  - **To decide** — account requests (sales partners, companies), AI agent use, access for
    systems, changed company details and quotes waiting for prices, one row per kind, with the
    people behind it when you open it. See [Decide approvals](../commerce/decide-approvals.md).
  - **Orders** not confirmed yet, **Payments** still open, **Quotes** sent and not answered.
  - **Recommendations** your store's assistant drew from visitors' conversations.
  - **Store setup** — what your store should have set up and has not; it opens to the checklist.
    Required items count for today, the rest can wait. See
    [Set up the store: the checklist](set-up-the-store-the-checklist.md).
  - **Health** — problems for today, warnings for this week, tips for when you have time. Each opens
    to **Problem**, **Solution** and **Who can fix it**. Typical entries: folders the server can't
    write to (uploads and PDFs fail silently without this), too little PHP memory, a halted update,
    URL rewriting switched off (see [Switch on URL rewriting](switch-on-url-rewriting.md)), or
    private folders the web server hands out (see
    [Protect the private folders](protect-the-private-folders.md)). **If customers report
    something broken, look here first.**
  - **Tax exemptions** that expired or are about to.

  With nothing left it says *Nothing waits for you. Well done.*
- **Last 30 days** — with Commerce switched on: order value, orders, quotes and the share of quotes
  that became orders, each with its trend and the figure of the 30 days before. **All figures**
  opens the full Commerce panel under the list (below).
- **Open work, by stage** — how many quotes and orders stand where, and what they are worth:
  waiting for a price, waiting for the customer, ordered and not confirmed, to ship, not paid.
- **Who sells, last 12 months** — where you work with sales partners: their share against your
  own sales. **Open the map** opens the sales territories map.
- **All figures** — the Commerce panel, folded under the list:
  - **Quotes** and **Orders** — one tile per status with how many there are and what they are
    worth. **Click a tile** and the list opens showing exactly those.
  - **Trend** — **30 days**, **12 weeks** or **12 months**, with charts of order value and quotes;
    **Show as table** lists every number.
  - **Latest quotes and orders** — the newest six; **click a number** and it opens in a window over
    the dashboard.

  Values are **net** when your store shows net prices (its default customer group is in B2B
  mode), otherwise gross, and only in the base currency. Cancelled orders stay out of the trend. A
  **regional sales manager** sees their own sales partners' quotes and orders only. With Commerce
  switched off, the dashboard shows the classic checkout's **Store at a glance** and **Recent
  orders** instead.
- **Your store** — a line at the bottom: the setup's progress, the health check's count, your
  **licence** and its add-ons, the server's busiest figure and the catalog's size; a note when a
  newer CBX version is out. **System** unfolds the server's cache and memory figures (useful to
  your hosting or support contact) and a link to the **Online Manual**; **News** unfolds the CBX
  team's release announcements. An expired or missing licence shows a warning but does **not**
  switch your store off.

In a narrow window the figures move under the list.

## Good to know

- The dashboard only *reports* — nothing on it changes your store. It is always safe to look.
- A **"failed update detected"** warning means a database update didn't complete and further
  updates are paused until it's resolved — contact whoever maintains your site; don't ignore it,
  as parts of the admin can misbehave until it's fixed.
- **Scheduled jobs - … are not running** names the recurring jobs your store needs that the
  server is not running — the import from your part sources, the delivery of webhooks, the check
  on open payments, the review of the assistant's conversations. Each line says what does not
  happen meanwhile; [Schedule the recurring scripts](./schedule-the-recurring-scripts.md) has
  the lines to add. The entry disappears once the server has run every job it lists.
- Warnings about PHP settings, folder permissions and database privileges are for your **hosting
  provider or developer** — forward the exact wording; it names precisely what needs changing.
