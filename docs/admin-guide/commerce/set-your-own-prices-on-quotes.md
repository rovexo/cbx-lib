---
sidebar_position: 14
sidebar_label: Set your own prices on quotes
description: Give a quote line a price of your own next to the calculated one, take it back, give the whole quote a discount - and decide whether sales partners may set what their customers pay.
---

# Set your own prices on quotes

> **Audience:** store admins, the people who price quotes · **Scope:** the settings *Approvers and staff may
> set their own line prices* and *Sales partners may change prices for their customers*, the pricing page,
> the back-office quote · **Last reviewed:** 2026-12-13

**What this does** — Every quote line keeps the price the product calculated: the **list price**. Next to
it you can set **your own price** for the line - freely while the quote waits for prices (manual pricing),
and on a quote the customer already has (automatic pricing, or after the release) only **lower**: the
quoted prices hold until the quote expires. A sales partner can set **its own price** for its customer on
top. Each price is kept with its tax, and with who set it and when; nothing overwrites the list price.

## Set your own price for a line

1. Open the quote: on your website the **Quotes** page (for the people with the permission
   **Price quotes**), or in the back office **Commerce › Quotes**.
2. In the table, **List price, net** is what the product calculated. Type your price into
   **Unit price, net**.
3. Click **Save prices** - or, on a quote that waits for prices, **Release prices to the customer**.
   The button shows that it is working; the totals, the tax per rate and what a sales partner earns are
   worked out again.

The line now says **Own price** (or **Own price, below the list price**) and who set it.
**Back to the list price** next to the field puts the calculated price back; save again.

**Below the list price is allowed for you - and said.** Save or release a price below the list price and
the answer reads "Saved - note that these prices are below the list price: *product*: € 75.00 instead of
€ 100.00 - € 25.00 less per piece, € 25.00 less on the line". The quote shows a yellow box **Below the list
price** with those lines for as long as they are below it. The save happens either way.

The customer sees the new price as soon as you save it - on an open quote, at once; on a quote that waits
for prices, once you release them.

## The quoted prices hold until the quote expires

Once the customer has the prices - a quote with automatic pricing from the start, a manual one from its
release - they are the offer, valid until the date under **Valid until**:

- you can still **lower** a price or **raise** the discount; raising a price (also "Back to the list
  price" above your own) or lowering the discount is refused: "The customer has these prices, and they hold
  until the quote expires ...";
- accepted on or before that day, the order is made at exactly these prices, even if the catalogue changed
  meanwhile;
- to price it again, the customer (or you, on their behalf) copies it into a new quote - see
  [Quote validity](quote-validity.md).

## Give the whole quote a discount

Enter **Discount on the quote** in percent next to the prices and save. The discount is that share of the
lines' net, after your line prices, and it is added to any customer-group discount the quote got from the
cart. It is shared out over the tax rates of the quote, shown on every document and carried onto the order.

## Who may do this

| | Who |
|---|---|
| Your own line prices and the discount | the people with **Price quotes** on the website, everybody who can open the quote in the back office - while **Settings › Quotes › Approvers and staff may set their own line prices** is **Yes** |
| Regional sales managers | only their own sales partners' quotes, and only while **Regional sales managers may: release prices** is on |
| Closed quotes (accepted, declined, expired, ordered) | nobody - their prices are final |

With the setting on **No**, quotes keep the calculated prices: a quote that waits for prices is released
at them.

## Sales partners' prices for their customers

A sales partner sees **our price** - your own price for the line, else the list price - and can enter what
its customer pays. Its earnings:

- **overage**: what it charges above our price, times its share of the overage;
- **commission**: on our price.

Example: list price 1000, your own price 900, the partner charges 1100, 2 pieces, commission 10 %, share of
the overage 20 % → overage (1100 − 900) × 2 × 20 % = **80**, commission 900 × 2 × 10 % = **180**.

**A partner cannot go below the list price** - own prices below the list price are for you and your
approvers, not for sales partners. Where your own price to the partner is below the list price, the partner
keeps the difference: its customer pays at least the list price, and its page says so ("Our price to you is
below the list price. Your customer pays at least the list price"). Where your price is above the list
price, the partner cannot go below yours. The same rule refuses a lower price on the partner's page and
over its AI assistant (MCP).

Your price cannot overtake the partner's later: a quote the customer has can only get cheaper from your
side, and a new pricing is a new quote, without the partner's prices.

**Whether a partner may set its prices at all** - the most specific level that says something counts:

| # | Level | Where you edit it |
|---|---|---|
| 1 | The sales partner | **Commerce › Companies** › the partner › *May change prices for its customers* |
| 2 | Its customer group | **Customers › Customer Groups** › the group › *Sales partners may change prices for their customers* |
| 3 | The store | **Settings › Sales partners** › *Sales partners may change prices for their customers* |

*As the level above* leaves it to the next level. Not allowed, the partner's page shows its prices without
fields and says that you set them.

## Who sees which price

| Reader | Sees |
|---|---|
| You and your staff | all three: list price, your own price, the partner's price |
| The sales partner | our price, its own price and what it earns - not the list price behind your own price |
| The partner's customer | the partner's price (else ours), with the discount you give the partner passed on as the same percentage of the partner's prices - no earnings |
| A direct customer | the price you charge - your own price, else the list price |

**The discount to a partner goes on to its customer.** If you give the partner a discount - its customer
group's discount, or **Discount on the quote** - the partner's customer sees it too, as the same share of
the partner's prices: 10 % for the partner means 10 % off what the customer pays. (A group discount set as
an amount goes on as the share of the bill it was for the partner.) Example: the partner charges 1100 × 2 and
100, 10 % discount → the customer's subtotal 2300, discount 230, net 2070. What the partner earns does not
change with it (overage and commission are worked out before any discount).

See also [Quote validity](quote-validity.md), [Which setting applies](which-setting-applies.md) and
[Decide approvals](decide-approvals.md). Technical detail: `docs/technical/com_configbox_quote_line_prices.md`.
