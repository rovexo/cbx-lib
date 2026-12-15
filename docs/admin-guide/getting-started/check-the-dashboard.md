---
sidebar_position: 6
sidebar_label: Read the dashboard
description: The health-check screen — what its warnings mean and which ones need action.
---

# Read the dashboard

> **Audience:** store admins · **Scope:** the CBX Dashboard screen · **Last reviewed:** 2026-12-13

**What this does** — The Dashboard is the store's front page: what has been happening on one
side, CBX's health check on the other. It is the first place to look when something misbehaves,
and worth a glance after any bigger change to your site.

![The CBX dashboard](./img/dashboard.jpeg)

## What the panels tell you

- **Store at a glance** — four tiles across the top: **Orders — last 30 days** (with the change
  against the 30 days before), **Order value (net) — last 30 days**, **Customers** (with an
  **Open customers** link) and **Published products** (of how many in total). Beside them,
  **Activity — last 12 weeks** charts carts, quotations and orders per week.
- **Account requests** — people who asked for a sales partner account and are waiting for your
  decision: up to five of them, with the number waiting, a **Decide** button per person and
  **All requests**. With nobody waiting it says *Nobody is waiting for a sales partner account.*
  The card is there only while Commerce and sales partners are switched on — see
  [Work with sales partners](../commerce/work-with-sales-partners.md).
- **Store setup** — what your store should have set up and has not: who is told about requests,
  user groups, menu items. Each item is **Important** or **Recommended**, says why, and fixes
  itself with one click or opens the setting; items you do not want can be ignored. With nothing
  left it says *Everything is set up.* See
  [Set up the store: the checklist](set-up-the-store-the-checklist.md).

  ![The Account requests card on the dashboard](./img/dashboard-account-requests.jpeg)

- **Commerce** — with Commerce switched on, a full-width panel under *Store at a glance* (it takes
  the place of *Recent orders*):
  - **Quotes** and **Orders** — one tile per status with how many there are and what they are
    worth: quotes *Price requested*, *Made in the shop*, *Awaiting acceptance* (with how many are past their validity),
    *Accepted*, *Declined*, *Expired*, *Converted*; *Made in the shop* are the quotes customers, sales
    partners or AI assistants put together themselves in the shop, with the prices the shop
    calculated — nobody at the store has to send them, and the customer can order one as it is until
    it runs out (the quotes list marks them *Draft*; point at the tile to read this on screen); orders *Waiting for your approval* (orders AI
    agents placed that wait for the store), *Pending*, *Confirmed*, *Shipped*, *Completed*,
    *Cancelled*, and *Not paid* / *Paid*. **Click a tile** and the list opens showing exactly those
    — any other filter you had set there is lifted. Tiles that need you are marked in amber.
  - **Trend** — choose **30 days** (by day), **12 weeks** or **12 months**. Four figures: *Order
    value*, *Orders*, *Quotes* and *Conversions* (the share of the quotes that were turned into an
    order), each against the same length of time before. Where you work with sales partners each
    figure also splits into *Own sales* and *Through sales partners*. Two charts show order value
    and quotes per day, week or month — point at a column, or tab to a chart and use the arrow
    keys, to read its figures — and **Show as table** lists every number.
  - **Latest quotes and orders** — the newest six, with customer, the sales partner they came
    through, date, status and value. **Click a number** and the quote or order opens in a window
    over the dashboard; **Esc** or the close button brings you back, and **Open the full record**
    opens it in the usual screen (so does a click with Ctrl/Cmd held, in a new tab).

  Values are **net** when your store shows net prices (its default customer group is in B2B
  mode), otherwise gross, and only in the base currency. Days count in the store's time zone, which
  the panel names. Cancelled orders stay out of the trend.

  ![The Commerce panel on the dashboard](./img/dashboard-commerce.jpeg)

  A **regional sales manager** sees the same panel on *My sales partners*, with their own sales
  partners' quotes and orders only. With Commerce switched off, the dashboard shows **Recent
  orders** instead — the latest orders of the classic checkout with customer, date, status and net
  value; **All orders** opens the full list. While Commerce is on, the first two tiles of *Store at
  a glance* say *Classic checkout* — they count the classic checkout's orders, not Commerce orders.
- **Catalog** — how many products, pages, questions, answers and calculations the store holds.
- **News** — release announcements from the CBX team. The newest five show; **Show older news**
  unfolds the rest.
- **Health** — problems, warnings and suggestions in one list, the serious ones first. Each
  entry opens to **Problem**, **Solution** and **Who can fix it**. Typical entries: a missing
  shop country, folders the server can't write to (uploads and PDFs fail silently without this),
  too little PHP memory, a missing or expired license, a halted update, or URL rewriting switched off
  (purchasing systems, the AI advisor and the API cannot reach the shop - see
  [Switch on URL rewriting](switch-on-url-rewriting.md)). With nothing to
  report it reads *All checks passed.* **If customers report something broken, read this list
  first.**
- **System** — the installed CBX version and whether a newer release exists, your **License
  Key** and its status, the server's cache and memory usage (useful to your hosting or support
  contact), and a link to the **Online Manual**. An expired or missing license shows a warning
  but does **not** switch your store off.

In a narrow window the two columns stack, the store's figures above the health check.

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
