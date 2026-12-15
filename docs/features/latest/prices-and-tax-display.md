---
sidebar_label: "Prices & tax display"
sidebar_position: 17
description: "Each customer sees the price that is theirs — net or gross by customer group, the tax rate next to every tax amount, 'from' prices for configurable products, and prices on request where staff release them with the quote."
---

# Latest features: prices and tax display

**Each customer sees the price that is theirs, written the way their market expects.** Business
customers see net prices, consumers gross, and every tax amount names its rate. Where prices are
quoted individually, the storefront shows none at all — not even to search engines or AI assistants —
and says that the prices come with the quote.

← [Back to Latest features](README.md)

## At a glance

**Value:** The right price for the right customer on every page — net or gross, with the tax rate
spelled out, or "on request" where you quote individually.

**For:** merchant (especially stores selling to businesses and consumers at once) · B2B buyer · end
customer.

**Problem it solves:** A store that sells to trade and to consumers shows one of them the wrong figure.
A store that quotes individually still leaks list prices through the product page, its search engine
data or an AI assistant. And a configurable product whose base price is 0 reads as "free".

**Key benefits:**
- Net prices for business customers, gross for consumers — decided by the customer group.
- "VAT 19 %" next to every tax amount, one line per rate, on pages, documents and in the API.
- Prices on request: no figures anywhere until staff release them on the quote.
- Configurable products show "from € …" (what the starting configuration costs) instead of € 0.

**Proof points:**
- **One switch per customer group** (B2B or B2C) changes the display across the configurator, cart,
  checkout and the prices the AI assistants quote; a store setting shows gross prices to B2B customers
  too. → [Admin Guide: set up customer groups](../../admin-guide/commerce/set-up-customer-groups.md)
- **The tax rate travels with the tax**: every line carries its rate, totals are split per rate, and
  quotes and orders keep the exact rate they were frozen with. → [The runtime API](../../technical/com_configbox_runtime_api.md) ·
  [set up taxes](../../admin-guide/commerce/set-up-taxes.md)
- **Prices on request hide every figure**: product list, product page, configurator, cart, mini cart,
  the page's structured data (JSON-LD), `llms.txt`, the AI assistant and connected AI agents.
  → [Quotations and saved carts](../../admin-guide/orders/quotations-and-saved-carts.md)
- **Tax by place**: a rate per tax class with overrides per country, state, county and city.
- **EU VAT rules built in**: VAT-free intra-Community supplies to business customers with a VAT ID of
  their own EU country, VAT-free exports outside the EU (Northern Ireland counted as EU), VAT on
  domestic sales and on consumers in other EU countries - with the exemption note on the documents.
  Decided from the document's own addresses and recorded on each quote and order.
  → [Admin Guide: who pays VAT](../../admin-guide/commerce/set-up-taxes.md#who-pays-vat)
- **Up to five volume discount tiers per customer group**; a discount on a document with several tax
  rates is shared out over the rates.
- **Documents in the customer's currency**, fixed once the document is sent.
  → [Admin Guide: the currency of a quote or an order](../../admin-guide/commerce/manage-currencies.md#the-currency-of-a-quote-or-an-order)

**What sets it apart:**
- Hiding prices is done in the data, not by styling: a figure that is never sent cannot leak.
- One price policy for every channel — shop page, sales partners, the on-site assistant and customers'
  own AI assistants.

**Platforms:** Joomla: built and tested · WordPress: ships (same application), not separately verified
· Magento 2: prices on request replace the price box of CBX products; Magento's own cart and checkout
still show prices, and taxes come from Magento.

**Visuals:**
- [A customer group: tax display mode and permissions](../../admin-guide/commerce/img/customer-group-edit.jpeg) — dark version too
- [The quote screen where staff release prices](../../admin-guide/orders/img/commerce-quote.jpeg) — dark version too
- Visual wanted: the configurator with "Prices on request – you receive them with your quote" in place
  of the price; a product card reading "from € …"; a cart with "VAT 19 %" next to the tax amount.

---

## What you can do with it

### Net or gross, by customer group

A customer group's **tax display mode** is **B2B** (net prices, tax added at checkout) or **B2C** (prices
include tax). The one switch governs the configurator, the cart, checkout and the figures the AI
assistants quote. **Show gross prices to B2B customers too** (Settings › Checkout) shows business
customers the gross figure as well. With [companies](b2b-companies.md), the group comes from the
company, so everybody who buys for it sees the same prices.

### The tax rate next to every tax amount

Wherever a tax amount appears — cart, checkout, quote and order pages, the customer and partner areas,
the back-office quote and order views, the documents — its rate stands next to it ("VAT 19 %"), one
line per rate when a document carries several. The API carries the same: `taxRate` on each line and
`totals.taxes` per rate. Documents keep the exact rate they were frozen with.

### Who pays VAT

Every quote, order and cart is given a **tax treatment**: **domestic** (VAT), **intra-Community
supply** (VAT-free: a business buyer whose VAT ID matches its billing country in another EU country),
**export** (VAT-free: delivery outside the EU) or **standard** (VAT, for example a consumer in another
EU country). It is decided from the document's own billing and delivery addresses — not from whoever
holds the cart, so a sales partner quoting for a German company gets the German company's treatment —
and recorded on the quote and the order, which show it in the back office. A GB address with a `BT`
postcode is treated as Northern Ireland, inside the EU for goods. VAT-free documents carry the
exemption note; the cart and checkout say which address the tax was worked out for ("Tax for delivery
to …"). Orders placed before this change keep the rule they were made with.
→ [Admin Guide: set up taxes](../../admin-guide/commerce/set-up-taxes.md#who-pays-vat) ·
[the tax treatment, technically](../../technical/com_configbox_tax_treatment.md)

### Discounts on documents with several tax rates

A customer group's discount is a size — 10 means 10 % off; a negative figure is refused. On a
document whose lines carry different tax rates, the discount is shared out over the rates in
proportion to each rate's net, so the tax per rate is right. The PDF shows **Subtotal** and
**Discount** rows, the API a discount per rate, and checkout shows the same discounted figures the
order will charge. Staff can add a **Discount on the quote** in percent on top.
→ [Admin Guide: set your own prices on quotes](../../admin-guide/commerce/set-your-own-prices-on-quotes.md#give-the-whole-quote-a-discount)

### Documents in the customer's currency

A quote or order keeps the currency it was made in, with the rate of that moment; staff can change a
quote's currency only until it is sent, and an order's never. Companies, people and accounts can
have a **preferred currency**, which the storefront switches to when they sign in; **Customers may
switch currency in the storefront** decides whether the currency selector is shown at all. Approval
limits stay in the base currency.
→ [Admin Guide: manage currencies](../../admin-guide/commerce/manage-currencies.md#preferred-currency) ·
[document currency, technically](../../technical/com_configbox_document_currency.md)

### Prices on request

When quotes have **manual pricing** — for the whole store (**Pricing of new quotes**), for one sales
partner, or because the customer's group may not see prices — the storefront shows those customers no
prices at all and says **"Prices on request – you receive them with your quote."** The cart offers only
**Request a quote**; checkout is not available. The quote waits as **Price requested**; staff see each
line's list price, can set their own, and release the prices. The customer gets an e-mail that the
quote has its prices, and from then on sees them on the quote, its PDF and its e-mail, and can accept
it.

### "From" prices and "price on request" on product cards

A configurable product whose own price is 0 shows **from € …** — what the configuration a customer
starts with costs — or **Price on request** when it has no starting configuration. Customers who may
not see prices see neither; AI assistants and search engines get the same figure.

### Hiding prices from a customer group

Separately from all of the above, a customer group can have price display switched off entirely — for
a browse-only catalog — and per-product switches can show the total without what each option adds.
Both are enforced in the API as well as on the page.
→ [Where prices come from](../../admin-guide/pricing/where-prices-come-from.md)

## Requirements, limits and platform availability

- Prices on request are part of **Commerce** (the quote-and-order module), which is switched on per
  store.
- Tax rates come from CBX's tax classes and its countries and regions on Joomla and WordPress; on
  Magento 2 from Magento.
- The VAT check of a VAT ID against VIES runs when the address is saved and lets the ID through if VIES
  cannot be reached; the price path checks only its prefix and shape.
- Built and tested on **Joomla**.

## Where to read more

- [Admin Guide: set up customer groups](../../admin-guide/commerce/set-up-customer-groups.md) ·
  [set up taxes](../../admin-guide/commerce/set-up-taxes.md) ·
  [quotations and saved carts](../../admin-guide/orders/quotations-and-saved-carts.md) ·
  [where prices come from](../../admin-guide/pricing/where-prices-come-from.md)
- [Commerce setup: groups, currencies, tax, geography](../../functional/com_configbox_commerce_setup.md)

---

*Next: [accounts and sign-in](accounts-and-sign-in.md) · [documents and branding](documents-and-branding.md) ·
[back to Latest features](README.md)*
