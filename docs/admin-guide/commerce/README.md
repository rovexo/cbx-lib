---
sidebar_label: Customers, taxes, shipping & payment
sidebar_position: 1
description: Who pays what, how it's taxed, how it ships and how it's paid — the commerce setup.
---

# Customers, taxes, shipping & payment

> **Audience:** store admins · **Scope:** the commercial rules around the configurator · **Last reviewed:** 2026-12-12

**TL;DR** — Four questions decide every checkout: **who** is buying (customer group → B2B/B2C
mode, permissions, discounts), **in what currency**, **how it's taxed** (tax class × the
customer's place), and **how it ships and gets paid** (country → zone → shipping methods;
group/country → payment methods). Each has its own screen; this page explains how they interlock.

> **Platform note (Magento 2):** this whole system does **not apply** on Magento-hosted stores —
> customers, currencies, taxes, shipping and payment are set up in Magento, and the CBX
> screens described here are hidden there. See [CBX on Magento 2](../magento2/README.md).

## Articles

1. **[Set up customer groups](set-up-customer-groups.md)** — B2B/B2C, buy-vs-quote permissions,
   volume discounts.
2. **[Manage currencies](manage-currencies.md)** — base vs default, multipliers, adding a
   currency.
3. **[Set up taxes](set-up-taxes.md)** — tax classes, place-based overrides, the EU VAT flags.
4. **[Set up shipping](set-up-shipping.md)** — shippers, zones, weight-band methods.
   **[Show the prices of your carriers](show-carriers-prices.md)** — live prices of USPS, Canada Post, EasyPost and
   Sendcloud, and the size of your products.
5. **[Set up payment methods](set-up-payment-methods.md)** — providers, surcharges, availability
   limits.
6. **[Payment providers](payment-providers.md)** — every provider's fields and where its
   credentials come from. Nine have a guide of their own, step by step, in the provider's back office and in CBX:
   **[Set up Stripe](set-up-stripe.md)**, **[Set up PayPal](set-up-paypal.md)**, **[Set up Klarna](set-up-klarna.md)**,
   **[Set up Mollie](set-up-mollie.md)**, **[Set up Apple Pay](set-up-apple-pay.md)**,
   **[Set up PostFinance Checkout](set-up-postfinance-checkout.md)**, **[Set up Redsys](set-up-redsys.md)**,
   **[Set up Square](set-up-square.md)** and
   **[Set up Nexi Checkout](set-up-nexi-checkout.md)**.
7. **[Work with sales partners](work-with-sales-partners.md)** — account requests, approval,
   employees, commission, territories.
8. **[Companies that buy for themselves](companies-that-buy-for-themselves.md)** — the company
   account, its members and roles, spending limits and approvals.
9. **[Invite a sales partner's employee or a customer](invite-a-sales-partners-employee-or-a-customer.md)** —
   one e-mail with a link that works once; the person chooses a password and is signed in.
10. **[PunchOut and purchase orders](set-up-punchout-accounts.md)** — a customer's purchasing
   system (OCI or cXML) sends its users into your shop, takes the cart back, sends the purchase order
   and gets confirmations, ship notices and invoices. **[Connect SAP Business Network
   (Ariba)](connect-sap-business-network.md)** — your supplier account once, the buyer's ANID per
   customer.
11. **[A regional sales manager's own view](give-a-regional-sales-manager-their-own-view.md)** — a
   back-office sign-in that sees only the sales partners that manager looks after.
12. **[Which setting applies](which-setting-applies.md)** — settings made in several places (store,
   customer group, company, product) and which one wins: commission and overage, quote pricing,
   price display, AI agent use, tax display, limits.
13. **[Decide approvals](decide-approvals.md)** — who may decide requests and waiting orders, who is
   told, the Approvals page on your website, and the website groups.
14. **[Set your own prices on quotes](set-your-own-prices-on-quotes.md)** — a price of your own on a
   quote line next to the calculated one, a discount on the whole quote, and whether sales partners
   may set what their customers pay.
15. **[Quote validity](quote-validity.md)** — a quote's prices hold until its **Valid until** day;
   after it the quote cannot be accepted, only copied into a new quote that is priced again.
16. **[Give purchasing and ERP systems access](give-purchasing-systems-access.md)** — a company's
   purchasing system, ERP or own agent working in your shop without a person: approve requests, see
   every access, end one.
17. **[Deal stages](set-up-deal-stages.md)** — the stages your sales partners move the deals on
   their quotes through, their win probability, and where you see a partner's deal.
18. **[Set up the dealer locator](set-up-the-dealer-locator.md)** — a public page with your sales
   partners on a map, search by postal code or location, partner logos and a contact form; its
   tracking hooks for conversion measurement.
19. **[Legal texts and withdrawal](legal-texts-and-withdrawal.md)** — your terms, privacy notice and
   withdrawal policy in the checkout, the box customers tick, the withdrawal button for consumers and
   products made to the customer's specification.

> **Where the lists are:** payment methods, shipping (shippers, zones, methods) and countries
> (with states, counties and cities) are set up once and rarely touched, so they live inside
> **Settings**, each in a section of its own - not in the CBX menu. Currencies and tax classes
> are in the Settings section **Currencies, Taxes and Salutations**; customer groups have the
> section **Customer Groups**, right below it.

## Customer groups — the policy hub

**Settings**, section **Customer Groups**. A customer
belongs to one group (guests get the default group set in **Settings**, section **Checkout**);
the group decides:

- **Tax display mode** — **B2C** (tax-inclusive prices) or **B2B** (net prices).
- **Permissions** — whether the group sees prices at all, can check out, can save carts, can
  request quotations (and whether quote PDFs download or come attached to the email). This is how
  you run "consumers buy, trade requests quotes" setups.
- **Volume discounts** — up to five tiers ("from €X net order value: Y% off"), separately for
  regular and recurring totals; the highest qualifying tier applies automatically in the cart.

![The customer groups list](./img/customer-groups.webp)

## Currencies

The **Currencies** list is in the Settings section **Currencies, Taxes and Salutations**.
**Base** currency is what you author
every price in; other currencies convert via their
**multiplier**. **Default** is what visitors see first. Symbol, code and active flag per currency.

![Currencies](./img/currencies.webp)

## Taxes and geography

**Tax Classes** (also in **Currencies, Taxes and Salutations**) hold a name and a **default
rate**; products, shipping and payment surcharges reference a class. The lists in the Settings
section **Countries and regions** (Countries, States, Counties, Cities) can override any class's rate per
place — the most specific place wins (a city's rate replaces the county's, state's and country's; rates
are not added). Countries also
carry the **VAT free** and **EU VAT area** flags that drive B2B reverse-charge handling for valid
VAT IDs.

![The Countries section of Settings](./img/countries.webp)

## Shipping

Three lists in the Settings section **Shipping**: **Shippers** (the carrier names), **Zones**
(country groups like "EU", "Domestic"), and **Shipping Methods** — the actual options offered at checkout,
each tied to a zone, a **cart-weight band** (min/max), a price, a delivery-time text and a tax
class. The customer's country picks the zone; the cart weight picks the band. Shipping can be
disabled store-wide in **Settings**, section **Checkout**, for digital/service products.

![The Shipping section of Settings](./img/shipping-methods.webp)

## Payment methods

The list is in the Settings section **Payment Methods**. Each method names its payment provider and its configuration, an optional **surcharge** (fixed
and/or percentage, clamped by min/max, taxed per its tax class), and can be restricted to certain
**customer groups** and **countries** — only methods valid for the buyer are offered.

While Commerce is switched on, the same section holds a second list below the methods,
**Payment providers** — the providers that Commerce's quotes and orders are paid through. The same
list is in the CBX menu under **Commerce › Payment providers**.

![The Payment Methods section of Settings](./img/payment-methods.webp)

## How it combines at checkout

1. The customer's **group** sets pricing mode, permissions and discounts.
2. Their **currency** converts all amounts.
3. Each line's **tax class** rate resolves by their place, the most specific one with a rate winning (city → county → state → country →
   default), with VAT-free/EU rules applied.
4. Their **country → zone** plus cart **weight** select the shipping options.
5. Their **group + country** select the payment options; the chosen one adds its surcharge.
