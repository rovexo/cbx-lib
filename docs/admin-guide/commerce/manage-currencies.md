---
sidebar_position: 3
sidebar_label: Manage currencies
description: Base vs default currency, exchange multipliers, and adding a new currency safely.
---

# Manage currencies

> **Audience:** store admins · **Scope:** the Currencies manager · **Last reviewed:** 2026-12-13

**What this does** — Controls which currencies customers can shop in and how amounts convert.
Two distinct roles matter here, and mixing them up is the classic mistake:

- **Base** — the currency you *author* in. Every price you type anywhere in CBX (products,
  answers, calculations, shipping) is in the base currency.
- **Default** — the currency a visitor *sees first*. Customers can switch between the active
  currencies.

## Steps

1. Open **Settings** in the CBX menu. In the section **Currencies, Taxes and Salutations** (it is
   open already), find the list **Currencies**:

   ![The Currencies manager](./img/currencies.webp)

2. To add a currency: **Add**, then fill **Title**, **Currency Symbol** (€, $), **Currency Code**
   (ISO, e.g. `EUR`), and the **Multiplier** — the conversion factor *from the base currency*
   (base itself is always `1`). With EUR as base and a rate of 1 € = 1.38 $, USD's multiplier is
   `1.38`.
3. Set **Active** to Yes to offer it to customers.
4. Use the list's action buttons on a ticked row: **Make Default** (what visitors see first) and
   **Make Base** (what prices are authored in).

## What happens next

Every displayed amount — configurator, cart, checkout, order emails — converts through the
multiplier, unless a product/answer carries an explicit **price override** for that currency
(overrides beat conversion; use them for "pretty" round prices in a foreign currency).

## Good to know

- **Multipliers are not live exchange rates.** They stay where you set them — review them on a
  schedule if you sell in multiple currencies seriously.
- **Think twice before changing the base currency** on a running store: every entered price keeps
  its number but changes meaning. Changing the *default* is harmless.
- Orders snapshot the currency and rate at purchase time — old orders don't move when you update
  a multiplier.
- **A currency that quotes, orders or payments are in cannot be deleted.** Set **Active** to No
  instead: nobody can choose it any more, and the documents keep it (lists and forms show it with
  "(disabled)").

## The currency of a quote or an order

Every quote and order is in one currency, with every amount (lines, discount, tax, totals, what a
sales partner earns) in it. It is fixed when the document is made: the currency the customer was
looking at, the preferred currency of the customer a sales partner quotes for, or the one asked for
over the API.

- **A quote that is still a draft** can change currency: open it under **Commerce > Quotes** and
  choose another one in **Currency** (only active currencies are offered). The prices are worked out
  again in the new currency at its multiplier - not just relabelled.
- **Once the quote has been sent or requested**, the field is shown greyed out with the reason under
  it. Orders never change currency.
- Approval limits of companies stay in your base currency; a quote in another currency is converted
  for the comparison.

## Preferred currency

Companies, a sales partner's customers and customer accounts can have a **Preferred currency**:

| Where it is set | Who |
|---|---|
| **Commerce > Companies**, the company's record (section *Prices and conditions*) | you; a regional sales manager only where you allow them to change conditions |
| **Commerce > Customers** (a sales partner's customers) and the customer accounts | you |
| The customer area (*Company* for a member of a company account, *Addresses* for a customer without one) and the partner area (*Company*), card **Your currency** / **Your company's currency** | the company's administrators for the company, a customer without a company for themselves |
| The partner area's customer form | the sales partner, for each of its customers |
| Registration, the company account request and the sales partner application | the customer; it carries over when you approve the request |

What it does: once the customer signs in, the shop shows prices in that currency - catalog,
configurator, cart and new quotes. A sales partner quoting for a customer starts in the customer's
currency. **Store default** leaves it to your default currency.

If you disable a currency that somebody prefers, they see your default currency instead, and the
dashboard's setup checklist lists them under *Customers prefer a currency you disabled*.

### Customers may switch currency

**Settings > Currencies, Taxes and Salutations > Customers may switch currency in the storefront**
(on by default):

- **Yes** - the currency switcher is shown; a customer's choice there counts until they sign in
  again (signing in switches to their preferred currency).
  A guest whose account is made with their order is the exception: the order and its payment are in
  the currency they chose, and the new account gets it as its preferred currency.
- **No** - no switcher. Signed-in customers see their preferred currency (their company's, else
  their own), everybody else your default currency.

Quotes and orders keep the currency they were made in either way.
