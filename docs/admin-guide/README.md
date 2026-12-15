---
sidebar_label: Admin Guide home
sidebar_position: 1
description: Task-oriented, plain-language documentation for the people who set up and run a CBX store.
---

# CBX Admin Guide

> **Audience:** store owners, shop managers and back-office staff · **Scope:** setting up and running a CBX store day to day · **Last reviewed:** 2026-12-14

**TL;DR** — Plain-language, step-by-step help for building and running your CBX store: creating
configurable products, pricing them, adding conditional logic, setting up commerce (customers, taxes,
shipping, payment), and processing orders. **No developer detail** — screens, buttons, fields and
outcomes only. Pick a system below, then a task.

## What CBX is (the big picture)

CBX turns your website into a store for **configurable products** — products your customers
compose step by step (size, material, color, extras …) with a live price and, if you want, a live
2D or 3D preview. Around that configurator sits a complete e-commerce flow: cart, checkout,
quotations, invoices, order processing and transactional emails.

Everything you manage lives in one place — the **CBX menu** of your site's admin area. The
work splits naturally into three phases, and this guide is organised the same way:

1. **Build** — create products, their configuration steps, questions and answers; add rules and
   pricing; wire up the visual preview.
2. **Set up commerce** — decide who your customers are (groups, B2B/B2C), what they pay
   (currencies, taxes, discounts) and how orders reach them (shipping, payment).
3. **Operate** — process orders, send the right emails, manage customers, moderate reviews and keep
   an eye on the dashboard.

## Which platform are you on?

CBX runs inside **Joomla**, **WordPress** or **Magento 2**. The CBX screens are the
same everywhere, and on Joomla and WordPress this whole guide applies as written.

**On Magento 2, read [CBX on Magento 2](magento2/README.md) first.** There, Magento itself
is the shop — cart, checkout, orders, customers, emails, taxes, shipping and payment — and
CBX provides the configurator. Phases 2 and 3 above happen in Magento, and that page tells
you exactly which systems of this guide apply to you.

**On Joomla and WordPress**, CBX is the whole shop and every system below applies. One
article each covers where the menu lives and how your storefront pages get built:
[CBX on Joomla](getting-started/platform/cbx-on-joomla.md) ·
[CBX on WordPress](getting-started/platform/cbx-on-wordpress.md).

## Systems

- **[Getting started](getting-started/README.md)** — log in, find the CBX menu, learn the
  shared list & edit screens, set up the store with the first steps and the setup assistant, read
  the dashboard, schedule the recurring scripts and fill a demo store. **Read this first.**
- **[Products & configurator](products/README.md)** — the heart of CBX: how a configurable
  product fits together (Product → Pages → Questions → Answers), and how to build one — including
  images, the visual preview, detail panes and product lists.
- **[Rules — conditional logic](rules/README.md)** — make the configurator dynamic: show, hide or
  grey out questions and answers depending on what the customer picks.
- **[Pricing & calculations](pricing/README.md)** — where prices come from, and the three ways to
  compute them: visual formulas, code expressions and lookup matrices.
- **[Customers, taxes, shipping & payment](commerce/README.md)** — customer groups (B2B/B2C,
  discounts), currencies, taxes and the EU VAT rules, shipping and payment methods - and, with
  Commerce, companies that buy for themselves, sales partners with their territories and regional
  sales managers, approvals, manual pricing and your own prices on quotes, purchasing systems and
  PunchOut.
- **[Orders & daily operations](orders/README.md)** — the order lifecycle, quotes and their prices,
  invoices and manufacturing slips, payments, orders placed by AI agents, status-triggered emails,
  customer records and review moderation.
- **[Materials lists](materials/README.md)** — the parts a configuration needs: a catalogue synced
  from your ERP, rows that say which part is needed when, a check that catches what a list forgets,
  and every order carrying its frozen materials for production and purchasing.
- **[AI product assistant and AI agents](ai-assistant/README.md)** — the chat advisor on your
  configurator pages (setting it up, the conversation journal, the recommendations and the
  wishlist), and the AI agents that shop for your customers: who may use one, connecting
  assistants, letting AI platforms check out, and the agent activity log.
- **[Store settings](settings/README.md)** — the Settings screen and its eight sections, your store
  information (used on invoices and emails), the customer-fields matrix, time zones, the sign-in
  page and sign-in security, API keys and webhooks.
- **[CBX on Magento 2](magento2/README.md)** — for Magento-hosted stores: who does what,
  why your CBX menu is shorter, which systems above apply, and how to connect CBX to
  a Magento catalog product.

## Status

The guide is **under construction** — systems are published as they are written. Current state:

| System | State |
|---|---|
| Getting started | ✅ written |
| Products & configurator | ✅ written, incl. detail panes, copy/retire and storefront editing |
| Rules — conditional logic | ✅ written, incl. recipes |
| Pricing & calculations | ✅ written, incl. matrix and code deep-dives, recurring pricing and weight |
| Customers, taxes, shipping & payment | ✅ written, incl. companies, sales partners, approvals and quote prices |
| Orders & daily operations | ✅ written, incl. the quotation and saved-cart flows |
| Materials lists | ✅ written, incl. part sources, the check, the spreadsheet round trip and the order's materials |
| AI product assistant and AI agents | ✅ written, incl. the journal, the recommendations, the wishlist and customers' AI agents |
| Store settings | ✅ written, incl. a tour of the eight Settings sections |
| CBX on Magento 2 | ✅ written |

Where a system's landing page still lists a *Planned* topic, it means "not written yet", never
"nothing to say" — so you can see what's coming.

## What's new

Been running a store for a while and want to know what has changed? **[Latest features →
the admin](../features/latest/admin-experience.md)** covers the backend — dark mode, the on-screen
help, the API-key, product-transfer and payment screens, and the assistant's journal — and
[Latest features](../features/latest/README.md) is the whole what's-new track, one article per
surface.

---

> **Writing or updating articles?** Follow the authoring standard in
> `docs/admin-guide/_authoring-standard.md` — task-titled articles, plain language, verified
> screen labels, screenshots co-located in each system's `img/` folder.
