---
sidebar_label: Admin Guide home
sidebar_position: 1
description: Task-oriented, plain-language documentation for the people who set up and run a CBX store, grouped by common tasks and by area of the back office, with AI that can do the work alongside you.
---

# CBX Admin Guide

> **Audience:** store owners, shop managers and back-office staff · **Scope:** setting up and running a CBX store day to day · **Last reviewed:** 2026-12-16

**TL;DR** — Plain-language, step-by-step help for building and running your CBX store: creating
configurable products, pricing them, adding conditional logic, setting up commerce (customers, taxes,
shipping, payment), and processing orders. **No developer detail** — screens, buttons, fields and
outcomes only. Find your task below, or the area of the back office you are working in. And you do
not have to do all of it by hand: AI can do the work with you, from the first product on.

## Let AI do the work with you

> **Everything this guide describes can be done by asking.** CBX has an AI assistant for the
> back office, and your store can open its own door to the AI assistant you already use. Tell
> either one what you want, in your own words — *"Build a product for a made-to-measure oak desk:
> size, wood finish and a cable outlet option"*, *"Add a question that only appears when the
> customer picks steel"*, *"Check my newest product actually works and tell me what is wrong with
> it"* — and it does the work through the same checks a form you save goes through. Products,
> pages, questions, answers, rules and prices; store settings, taxes, shipping and payment;
> customers, reviews and the status of orders: what it may touch is your decision. The back-office
> assistant even moves your screen along, so you watch each step happen.
>
> CBX's AI keeps getting better with every release. If you find something it does not do yet,
> write to support@cbx-configurator.com: we make it so.

| Helper | What it does for you | Where to start |
|---|---|---|
| **AI Backend Assistant** | A chat panel in the CBX back office. It builds and edits products, pages, questions, answers, rules and prices, moves your screen to whatever it just changed, and checks the result before it says it is done. You decide how far it reaches: the catalog only, the catalog plus store settings, taxes, shipping and payment, or everything an administrator can change. | [Run your store with the AI Backend Assistant](ai-assistant/run-your-store-with-the-backend-assistant.md) |
| **Your own AI assistant** | Claude, or any AI tool that speaks MCP, connects to your **store's own MCP server** with an API key. The key decides exactly what it may touch: building the catalog, reading visitor conversations, working orders, or looking after the store. Every change goes through the same checks as a form you save. | [Connect your own AI assistant](ai-assistant/connect-your-own-ai-assistant.md) · [Manage keys](settings/manage-api-tokens.md) |
| **The documentation, as an MCP server** | Your AI assistant can also read this whole guide for you. Add `https://docs.cbx-configurator.com/api/mcp` to it once, then ask how something is done; it answers from these pages. Free, no sign-in. | [Get answers with AI](ai-assistant/get-answers-with-ai.md) |

The back-office assistant and your store's MCP server come with the **AI agents, procurement and
API** add-on ([Your licence and add-ons](settings/your-licence-and-add-ons.md)). The back-office
assistant lists every step it takes in its panel, with a link to the record; what an assistant
connected from outside did is listed under **AI Assistant → Agent activity**
([See what assistants did](ai-assistant/see-what-assistants-did.md)). Two things to know before you
hand over work: changes take effect in the live store at once, so start with the catalog-only reach
or an *author* key; and the better your product texts and detail panes, the better every assistant
works ([Get your catalogue ready for AI](ai-assistant/get-your-catalogue-ready-for-ai.md)).

## Which platform are you on?

CBX runs inside **Joomla**, **WordPress** or **Magento 2**, or in an application of your own built on
**Laravel** or **Symfony**. The CBX screens are the same everywhere, and everywhere but on Magento this
whole guide applies as written.

**On Magento 2, read [CBX on Magento 2](magento2/README.md) first.** There, Magento itself
is the shop — cart, checkout, orders, customers, emails, taxes, shipping and payment — and
CBX provides the configurator. Those parts happen in Magento, and that page tells you exactly
which parts of this guide apply to you.

**On Joomla, WordPress, Laravel and Symfony**, CBX is the whole shop and everything below applies. One
article each covers how you sign in, where the menu lives and how your storefront pages get built:
[CBX on Joomla](getting-started/platform/cbx-on-joomla.md) ·
[CBX on WordPress](getting-started/platform/cbx-on-wordpress.md) ·
[CBX on Laravel](getting-started/platform/cbx-on-laravel.md) ·
[CBX on Symfony](getting-started/platform/cbx-on-symfony.md).

## Start here

New to CBX? Three articles get you from an empty store to a working one:

1. [Log in and find CBX](getting-started/log-in-and-find-cbx.md) — where the CBX menu is, and the
   **Help** that has this guide inside the back office.
2. [Set up the store: the checklist](getting-started/set-up-the-store-the-checklist.md) — what to
   decide and fill in before the first sale, with
   [the setup assistant, step by step](getting-started/setup-assistant-step-by-step.md).
3. [How a product fits together](products/how-a-product-fits-together.md) — Product → Pages →
   Questions → Answers, the one idea everything else builds on.

Want something to look at first? [Fill a demo store with example data](getting-started/fill-a-demo-store.md).

## Common tasks

Pick what you want to do.

### Build your products

| You want to … | Guide |
|---|---|
| Create a configurable product | [Add a product](products/add-a-product.md) |
| Add the steps and the choices | [Add pages and questions](products/add-pages-and-questions.md) · [Add answers to a question](products/add-answers.md) |
| Show a live picture of the configuration | [Set up the visual preview](products/set-up-the-visual-preview.md) |
| Show each configuration in 3D, or as an image a program draws | [Show generated images and 3D models](products/show-generated-images.md) |
| Add specifications, delivery terms, pictures and videos | [Add product detail panes](products/product-detail-panes.md) · [Add a media gallery](products/product-media-gallery.md) |
| Fix something while looking at the live page | [Edit from the storefront as a manager](products/edit-from-the-storefront.md) |
| Copy a product, retire one, or move it to another site | [Copy and retire products](products/copy-and-retire-products.md) · [Move products between sites](products/move-products-between-sites.md) |

### Prices and rules

| You want to … | Guide |
|---|---|
| Understand where a price comes from | [Where prices come from](pricing/where-prices-come-from.md) |
| Calculate a price from what the customer picked | [Build a calculation](pricing/build-a-calculation.md) · [Price with a lookup matrix](pricing/price-with-a-matrix.md) |
| Give quantity breaks or charge every month | [Prices by quantity](pricing/quantity-based-pricing.md) · [Recurring prices](pricing/recurring-pricing.md) |
| Show, hide or grey out choices depending on other choices | [Build a rule](rules/build-a-rule.md) · [Rule recipes](rules/rule-recipes.md) |

### Sell: customers, taxes, shipping and payment

| You want to … | Guide |
|---|---|
| Give groups of customers their own prices and terms | [Set up customer groups](commerce/set-up-customer-groups.md) |
| Charge the right tax and shipping | [Set up taxes](commerce/set-up-taxes.md) · [Set up shipping](commerce/set-up-shipping.md) |
| Take payments | [Set up payment methods](commerce/set-up-payment-methods.md) · [Payment providers](commerce/payment-providers.md) · [Set up PayPal](commerce/set-up-paypal.md) |
| Sell through sales partners or to companies | [Work with sales partners](commerce/work-with-sales-partners.md) · [Companies that buy for themselves](commerce/companies-that-buy-for-themselves.md) |
| Find out which setting wins | [Which setting applies](commerce/which-setting-applies.md) |

### Legal and tax

| You want to … | Guide |
|---|---|
| Know which legal and tax features your store needs in your country | [Which legal and tax features your store needs](legal-and-tax/README.md) |
| Switch a feature on or off, or leave consumer features off when you sell only to businesses | [Turn legal and tax features on and off](legal-and-tax/turn-legal-and-tax-features-on-and-off.md) · [Selling only to businesses](legal-and-tax/selling-only-to-businesses.md) |
| Decide about the EU One-Stop Shop and VAT-free sales to EU businesses | [Do I need the One-Stop Shop?](legal-and-tax/do-i-need-the-one-stop-shop.md) · [VAT-free sales to EU businesses](legal-and-tax/vat-free-sales-to-eu-businesses.md) |
| Sell from or to Canada, the US, Switzerland or the UK | [Taxes in Canada](legal-and-tax/taxes-in-canada.md) · [Sales tax in the US](legal-and-tax/sales-tax-in-the-us.md) · [Selling from Switzerland or the UK](legal-and-tax/selling-from-switzerland-or-the-uk.md) |
| Write your terms, privacy notice and withdrawal policy, and let consumers withdraw online | [Legal texts and withdrawal](commerce/legal-texts-and-withdrawal.md) |
| Answer a customer who asks for their data or wants it deleted, wait for cookie consent, see who opened customer data (GDPR) | [Data protection (GDPR) - and around the world](settings/data-protection-gdpr.md) |
| Make your storefront usable for everyone | [Make your store accessible](settings/make-your-store-accessible.md) |

On Magento 2 the checkout, its legal parts, the tax and the
invoices are Magento's own. These pages are our best effort, based on careful research - not legal or tax advice.

### Daily operations

| You want to … | Guide |
|---|---|
| Work an order from placed to shipped | [Process an order](orders/process-an-order.md) |
| Handle quotes and saved carts | [Handle quotations and saved carts](orders/quotations-and-saved-carts.md) |
| Send invoices and see what is paid | [Issue invoices](orders/issue-invoices.md) · [E-invoicing](orders/e-invoicing.md) · [Track payments](orders/track-payments.md) |
| Send the right e-mail at the right moment | [Order e-mails with Commerce](orders/send-commerce-order-emails.md) · without Commerce: [Set up the order emails](orders/set-up-order-emails.md) |
| Look after customers and reviews | [Manage customers](orders/manage-customers.md) · [Moderate reviews](orders/moderate-reviews.md) |
| See how the store is doing | [Read the dashboard](getting-started/check-the-dashboard.md) |

### AI for you and on your website

| You want to … | Guide |
|---|---|
| Build products and run the store by describing what you want | [Run your store with the AI Backend Assistant](ai-assistant/run-your-store-with-the-backend-assistant.md) · [Work from your own Claude app](ai-assistant/work-from-your-own-claude-app.md) · [Connect your own AI assistant](ai-assistant/connect-your-own-ai-assistant.md) |
| Get an answer to any question about CBX | [Get answers with AI](ai-assistant/get-answers-with-ai.md) |
| Put an AI advisor on your configurator pages | [Set up the assistant](ai-assistant/set-up-the-assistant.md) |
| Learn what visitors ask and your store does not answer | [Work on recommendations](ai-assistant/send-recommendations-to-your-team.md) · [Work the wishlist](ai-assistant/work-the-wishlist.md) |
| Let customers shop with their own AI assistant | [Let customers use their own assistant](ai-assistant/let-customers-use-their-own-assistant.md) · [Decide who may use an AI agent](ai-assistant/decide-who-may-use-an-ai-agent.md) |
| Approve an order an AI agent placed | [Approve orders placed by AI agents](orders/approve-orders-placed-by-ai-agents.md) |

## Areas of the back office

Everything you manage lives in the **CBX menu** of your site's admin area. Each area has its own
part of this guide, with a landing page that lists its tasks.

- **[Getting started](getting-started/README.md)** — log in, find the CBX menu, learn the
  shared list & edit screens, set up the store with the setup assistant, read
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
- **[AI assistants & agents](ai-assistant/README.md)** — the chat advisor on your
  configurator pages (setting it up, the conversation journal, the recommendations and the
  wishlist), the AI agents that shop for your customers, the AI Backend Assistant, connecting your
  own assistant to the store, and getting answers with AI.
- **[Store settings](settings/README.md)** — the Settings screen and its eight sections, your store
  information (used on invoices and emails), the customer-fields matrix, time zones, the sign-in
  page and sign-in security, data protection (GDPR), API keys and webhooks.
- **[Legal and tax](legal-and-tax/README.md)** — which legal and tax features your store needs in your
  country, switching them on and off, the EU One-Stop Shop, VAT-free sales to EU businesses, and taxes
  in Canada, the US, Switzerland and the UK.
- **[CBX on Magento 2](magento2/README.md)** — for Magento-hosted stores: who does what,
  why your CBX menu is shorter, which parts of this guide apply, and how to connect CBX to
  a Magento catalog product.

## What's new

Been running a store for a while and want to know what has changed? **[Latest features →
the admin](../features/latest/admin-experience.md)** covers the backend — dark mode, the on-screen
help, the API-key, product-transfer and payment screens, and the assistant's journal — and
[Latest features](../features/latest/README.md) is the whole what's-new track, one article per
surface.
