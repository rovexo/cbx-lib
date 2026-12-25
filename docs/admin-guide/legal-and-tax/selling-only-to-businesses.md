---
sidebar_label: Selling only to businesses
sidebar_position: 3
description: A store that sells only to businesses (B2B) can leave the withdrawal button, the One-Stop Shop and the consumer notices off - what still applies (terms as proof, cookie consent, invoices, e-invoices) and how CBX tells a business order from a consumer's.
---

# Selling only to businesses (B2B): what you can leave off

> **Available from CBX 4.1.0.** CBX 4.0.x has no Settings › Legal and tax.

> **Audience:** store owners · **Scope:** Settings › Legal and tax, the setup assistant's answer *Who buys from
> you? Businesses* · **Last reviewed:** 2026-12-21

> **Best effort, not legal or tax advice.** We researched these rules carefully and keep them up to date as well as we
> can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is
> legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law.
> Please have your setup checked by your own lawyer or tax adviser.
>
> **Rules last checked:** 21 December 2026 · [Why we say this](README.md#why-we-say-this)

**What this is** — Most consumer law protects consumers only. If your store really sells to businesses alone, the
features made for consumers can stay off. Some duties apply to every sale, though - and a store that *mostly* sells
to businesses still owes consumers their rights on the orders that come from consumers.

## Who is a consumer, for CBX

CBX decides per order, not per customer group:

- An order **without a VAT ID and without a company name** in the billing address is a consumer's.
- Orders of **company accounts**, **sales partners** and **purchasing systems (PunchOut)** are always a business's.
- The customer group's B2B setting only says whether prices show with or without VAT; it does not make a buyer a
  business.

So "we sell only to businesses" is a fact about your customers, not a setting. If private persons can register and
order, some of your orders are consumers' and their rights apply to those orders.

## What you can leave off

| Feature | Why it can stay off | What happens if it stays on anyway |
|---|---|---|
| **Withdrawal button** | Business buyers have no right of withdrawal under EU consumer law (Directive 2011/83/EU, Directive 2023/2673) | Nothing for your business customers: they never see the button. It appears only on orders that look like a consumer's. Leaving it on costs you nothing and protects you on the odd consumer order. |
| **EU One-Stop Shop** | The OSS is for sales to consumers in other EU countries | Nothing changes for business orders. |
| Consumer notices (made-to-specification notice, withdrawal policy PDF) | They are for consumers | They show only on consumer orders. |

## What still applies

| Feature | Why |
|---|---|
| **Checkout with legal texts for consumers** - recommended | The terms box and the record of what each buyer accepted, and which version, is your proof of the contract - with businesses too. For business buyers the box uses the business wording. |
| **VAT-free sales to businesses in other EU countries** - recommended for an EU store | VAT-free deliveries to EU businesses need a VIES-confirmed VAT ID. See [VAT-free sales to EU businesses](vat-free-sales-to-eu-businesses.md). |
| **Wait for cookie consent** - required in the EU and the UK with analytics, maps or videos; on by default in Switzerland | Cookie rules protect every visitor, business or not. |
| **Invoices** and **e-invoices** | Business buyers need proper invoices; in Germany e-invoices between businesses are required for issuing from 2027/2028 and for receiving already. See [E-invoicing](../orders/e-invoicing.md). |
| Data protection tools | Contact people at your customers are persons with data rights. |

## Steps

1. In the setup assistant's step **Your country and the law**, answer *Who buys from you?* with **Businesses**. The
   list moves the withdrawal button and the One-Stop Shop to *Not needed*.
2. In **Settings › Legal and tax**, turn off what you decided to leave off. A switch that the rules mark as required
   for consumer sales asks you to confirm that you checked with your adviser.
3. Check your registration form: if private persons can sign up, think about requiring a company name or VAT ID.

## Good to know

- Ask the back-office AI assistant *"How many of my orders this year look like a consumer's?"* - it counts the orders
  without a VAT ID and company name, so you can judge whether "businesses only" is true for your store.
- In Germany, Austria and most of the EU a sole trader buying for their business is a business; a private person
  buying for themselves is a consumer even if they own a company.
