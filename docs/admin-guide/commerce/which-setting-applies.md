---
sidebar_position: 12
sidebar_label: Which setting applies
description: Settings that can be made in several places - the store, a customer group, a company, a product - and which one wins. Commission and overage, quote pricing, price display, AI agent use, tax display, limits.
---

# Which setting applies

> **Audience:** store admins · **Scope:** every Commerce setting that can be made in more than one place, and the order in which those places count · **Last reviewed:** 2026-12-13

**What this does** — Some settings are made once for the whole store and can then be changed for
one customer group, one company or one product. This page lists them, says in which order the
places count, and where each place is edited.

**You do not have to work it out yourself.** Wherever a field can leave the decision to a place
above it, the form says what applies while the field is empty, with the figure that is in effect
right now:

- a line under the field - *While empty, the store setting applies: 10 %*;
- the figure as a grey placeholder in the empty field;
- a choice that names the store setting - *Use the store setting (Yes)*, *Global setting (Automatic
  pricing)*, *As the level above (on request)*;
- where several levels take part, the whole chain under the field, the deciding level marked;
- the field's tooltip (the **?**) names the order of the places.

The figure is worked out by the same code that later prices the quote or decides what the customer
sees - what the form says is what happens.

## Commission and share of the overage

A sales partner earns a **commission** (a share of the net value of what it sells at your prices)
and keeps a **share of the overage** (a share of what it sells for above your price). Both can be
set in five places. **The most specific place that is filled in wins**, and commission and overage
are decided each on their own - a product can have its own commission and still leave the overage
share to the store.

| # | Place | Where you edit it |
|---|---|---|
| 1 | This sales partner on this product | **Commerce › Companies** › the partner › *Commission and overage overrides per product* |
| 2 | The product, for the partner's customer group | **Products** › the product › *Commission and Overage overrides* › *overrides per customer group* |
| 3 | The product | **Products** › the product › *Commission and Overage overrides* |
| 4 | The sales partner | **Commerce › Companies** › the partner › *Override the global commission* / *… share of the overage* set to **Yes** |
| 5 | The store | **Settings › Sales partners** › *Commission* / *Share of the overage* |

Good to know:

- **The product ranks above the partner.** A product's own percentage says something about the
  margin of that product; where one partner is meant to earn its own rate on such a product, place 1
  says so.
- **The customer group is the partner company's**, set on its record under *Prices and conditions* -
  not the group of the customer the partner sells to. There is no commission per customer group in
  general, only per product and group (place 2).
- **A partner's own rate counts while its switch says Yes.** Setting the switch back to No and saving
  returns the partner to the store's rate and clears its own percentage. (A percentage left in the
  record while the switch is off - written by an import, say - is ignored.)
- **Each quote and order line keeps the percentage it was raised with.** Changing a rate applies to
  documents raised afterwards; the amounts on an existing document follow its prices (when you release
  other prices or the partner sets its own), never a newer rate.
- The partner sees its general rates (places 4 and 5) on the *Company* tab of its partner area, and
  each quote and order shows what applied line by line.

## How quotes get their prices

| # | Place | Where you edit it |
|---|---|---|
| 1 | The customer group of the person raising the quote: a group that may **not see prices** always gets a request without prices | **Settings › Customer Groups** › the group › *Enable price display in configurator and cart* |
| 2 | The sales partner: *Automatic pricing* or *Manual pricing* | **Commerce › Companies** › the partner › *Pricing* |
| 3 | The customer group: *Automatic* or *On request* | **Settings › Customer Groups** › the group › *Prices in quotes* |
| 4 | The store | **Settings › Quotes** › *Pricing of new quotes* |

For a direct customer, who has no sales partner's setting, the order is 1, 3, 4.

The company's field offers *Global setting (…)* with the store's current choice in brackets, and says
under the field what is in effect - including when the company's customer group overrules every choice.

**Prices on request close the cart, not the quote.** A sales partner whose quotes end up with *Manual
pricing* - by any of the places above - cannot order straight from the cart, whatever its *May
place orders* says: the configurator offers no *Add to cart* - also while Commerce is on trial with the
classic cart buttons on, which offer neither their checkout nor saving such a cart -, the product page says
*Ask for a quote as shown*, and a checkout or an AI agent's order
from the cart is refused with *Your prices come with a quote, so this cart cannot be ordered directly. Request a
quote – once the store has released its prices, you can accept it.* It requests a quote, you release the prices, and it accepts the quote
as its order - that is what *May place orders* still allows it (switched off, it cannot accept either).
Because *May place orders* reads like more, a warning says so under it on the partner, under *Pricing of
new quotes* in **Settings › Quotes** and under the customer group's price switch, and
the dashboard's **Store setup** checklist lists the partners concerned (*Sales partners may place
orders, but get their prices on request*) - ignore the item if that is how you want it.

## Whether a sales partner must name its customers

| # | Place | Where you edit it |
|---|---|---|
| 1 | The sales partner | **Commerce › Companies** › the partner › *Sales partner must name its customers* |
| 2 | The store | **Settings › Sales partners** |

## Whether a sales partner may set what its customers pay

The most specific level that says *Allowed* or *Not allowed* counts; *As the level above* passes it on.

| # | Place | Where you edit it |
|---|---|---|
| 1 | The sales partner | **Commerce › Companies** › the partner › *May change prices for its customers* |
| 2 | The partner company's customer group | **Customers › Customer Groups** › the group › *Sales partners may change prices for their customers* |
| 3 | The store | **Settings › Sales partners** › *Sales partners may change prices for their customers* |

Your own line prices and the quote discount have one switch, no levels: **Settings › Quotes** ›
*Approvers and staff may set their own line prices*. See
[Set your own prices on quotes](set-your-own-prices-on-quotes.md).

## Product display: "Use the store setting"

A product's price overview (*Show prices*, *Show configurator pages*, *Show taxes*, the cart button,
…), its page navigation and its reviews each have the choice **Use the store setting (…)**, which
names what the store setting currently is. Any other choice on the product wins over the store's.
The store settings are in **Settings › Selection overview on configurator pages** (with *Regular
Prices* and *Recurring Prices*), **Settings › Configurator** and **Settings › Reviews**.

## Seeing prices at all: two switches that must both allow it

Not a cascade - **both** have to say yes:

- the customer group's *Enable price display in configurator and cart*, and
- the product's *Show prices* (or the store setting it uses).

Either one hides the prices. The configurator, the cart and the API leave the prices out, not just
the page. A cart with one product that hides its prices shows no total, as the total would give that
price away; its other lines keep their prices.

**Nobody orders at a price they were not shown.** Where either switch hides a price, the cart has no
**Checkout**; the customer asks for a quote, and you name the price. Without quotes the cart says "Please contact
us". See [Handle quotations and saved carts](../orders/quotations-and-saved-carts.md#when-the-prices-are-hidden).

*Show question prices* goes one step less far: the product's total shows, but not what each answer adds,
nor the subtotal of a configurator page.
*Recurring prices* have the same two switches of their own.

A saved cart in the customer's account follows the same two switches. A quotation the store sent and an
order that was placed keep the prices they name.

## Gross or net prices

A customer group in **B2C** mode always sees gross prices. In **B2B** mode it sees net prices with
the tax added on top - unless the store setting **Show gross prices to B2B customers too** is on, then
B2B groups see gross prices as well. The group's *Tax display mode* field says which applies with
the store setting as it is now.

## Whether an AI agent may act for a customer

Four levels, from the most general to the most specific. Each one below the store says **As the level
above**, **Always allowed**, **On request** or **Not allowed**. **The most specific level that says
something decides** - a level on *As the level above* leaves it to the one before it.

| # | Level | Where you edit it |
|---|---|---|
| 1 | The store, for the customer's kind: *AI agents for personal accounts* / *for company accounts* / *for sales partners* | **Settings › Customers' AI Assistants (Agentic Storefront)** |
| 2 | The customer group | **Customers › Customer Groups** › the group › *AI agent use* |
| 3 | The company, or the sales partner | **Commerce › Companies** › the company › *AI agent use* |
| 4 | The customer | **Customers** › the customer › *AI agent use* |

Two things stand outside the order, and both can only say no:

- the store switch **Let customers connect their own AI assistant** - off means no agent for anybody;
- a buying company can take the permission to set up AI agents away from one of its people (*May set
  up AI agents* - its administrator in the customer area under **Company**, or you in **Commerce ›
  Companies** › the company › *Employees* › **Change**). That counts even where a level above says *Always allowed*.

**The kind of customer** is *sales partners* for the people of an approved sales partner, *company
accounts* for the members of an approved company that buys for itself, and *personal accounts* for
everybody else with an account. A company that is not approved does not count: its people are
personal accounts until it is.

**The customer group** is the company's group where the company names one, otherwise the customer's
own.

**On request** means: not until a request is approved. Approving a request sets the customer's own
level to *Always allowed*.

**Every one of the four fields shows the chain** under it - each level with its value, the one that
decides marked, and what comes of it. The customer's own page tells them in one sentence why they may
or may not, without your internal names ("We allow AI agents for your company.").

### A worked example

Muster GmbH is an approved company account in the customer group *Dealers*.

| Level | Value | |
|---|---|---|
| Store setting for company accounts | On request | |
| Customer group "Dealers" | As the level above | |
| Company "Muster GmbH" | Always allowed | **decides** |
| Anna Muster's own record | As the level above | |

Anna may use an AI agent: the company is the most specific level that says something. The customer
form shows exactly this list under her *AI agent use*, ending with *Result: allowed (decided by:
Company "Muster GmbH")*. Set Anna's own record to *Not allowed* and she may not - her own record is
more specific than the company. Set the company back to *As the level above* and the store's *On
request* decides again: Anna can send a request.

The company's choice comes last: it can only take away what the store and the customer's own
setting allow. A member the company does not allow is turned away - also by agents they connected
before - until it is allowed again. Next to the choice, the form says what applies for that person
now (for example *Applies now: this person may not set up AI agents.*).

## Order limits: the lowest one counts

Order limits do not fall back to each other. Every limit that is set applies, and **the lowest one
wins**:

- what a buying company allows a member per order and per month (the company's customer area);
- what the customer allowed an AI assistant when connecting it, and what they set for it later
  (their account);
- for a connection the store made, the limit you gave it.

Above a limit nothing is refused - the order waits for approval. See
[Companies that buy for themselves](companies-that-buy-for-themselves.md).

## Store-only settings

Some settings exist only once, for the whole store, and are not overridden anywhere - for example
what a regional sales manager may change (*Regional sales managers may: …*, **Settings › Sales
partners**) and how long a quote is valid (**Settings › Quotes**). There is no payment-terms setting
per company or customer group.

## For developers

Each place is read by one function: commission and overage by
`Commerce2CommissionService::resolveRates()`, quote pricing by `Commerce2QuoteService::pickPricingMode()`,
customer disclosure by `ConfigboxCommerce2Partner::getCustomerDisclosure()`, agent use by
`ConfigboxAgentAccess::mayUseAgents()`, the tax display by `ConfigboxPrices::groupShowsNet()`, limits
by `ConfigboxCommerce2Mandate::getMandate()` and `ConfigboxAgentAccess::getEffectiveLimits()`. The
form hints come from `ConfigboxInheritedValues` through the property definition key
`inheritedValue` - see `docs/technical/com_configbox_property_definition_settings.md`, section 14.
