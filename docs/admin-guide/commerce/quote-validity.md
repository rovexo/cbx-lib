---
sidebar_position: 15
sidebar_label: Quote validity
description: A quote's prices hold until its Valid until date; after it the quote cannot be accepted, only copied into a new quote that is priced again.
---

# Quote validity

> **Audience:** store admins, the people who price quotes · **Scope:** *Valid until* on every quote, the
> setting *A quote is valid for* (Settings › Quotes) · **Last reviewed:** 2026-12-13

**What this does** — Every quote with prices has a **Valid until** date. Until the end of that day the
quoted prices are the offer: the customer can accept them, and the order is made at exactly those prices.
After it the quote **expires**: it can no longer be accepted, only copied into a new quote, which is priced
again from today's catalogue.

## Where the date comes from

- **Automatic pricing**: the day the quote is made, plus the store's number of days (Settings › Quotes,
  30 by default).
- **Manual pricing**: set when you release the prices - the **Valid until** field next to *Release prices*
  (prefilled with the same number of days). It cannot be in the past.

The day counts in **your store's time zone** (Settings › Time zones, else the website's): a quote valid
until 31 January can be accepted until midnight at the end of 31 January there, wherever the customer is.

## Before the date: the prices hold

- Accepted on or before the date, the order gets the quote's prices - also if a product's price changed
  meanwhile. Nothing is recalculated.
- You can still **lower** a price or **raise** the discount on the quote, never the other way (see
  [Set your own prices on quotes](set-your-own-prices-on-quotes.md)).
- An acceptance that came in time but waits for somebody's approval - the customer's approver (order
  limits), or your own look at an order an AI agent placed - still goes through after the date, at the
  quoted prices, once it is approved.

## After the date: copy, not accept

An expired quote:

- shows the badge **Expired on** *date* - on the customer's and the partner's quote page, on the back-office
  quote and on the Quotes pricing page - and the status **Expired** in every quote list;
- cannot be accepted: not on the website, not by the customer's AI assistant, not over the API, not by a
  purchase order from a purchasing system. The customer reads "This quote expired on *date* and can no
  longer be accepted. Copy it into a new quote - its prices are then worked out again.";
- offers **Copy into a new quote** as the main button.

**The copy** puts the quote's lines into a new cart, each configured as it was, and a new quote is made from
it - with a new number, at today's list prices. Prices you set (your own line prices, the discount on the
quote) and the sales partner's prices are **not** copied, and it is not released: under manual pricing it
waits for prices again and the people who price quotes are told, as for any new request. The old quote
stays as it was.

**Amend** (a quote you returned for changes) keeps its number and goes to the next revision, but it too is
priced afresh: the lines come from the customer's cart at today's prices, your own prices and your discount
on the quote go, and it waits for prices again.

## Finding expired quotes

- The quote lists (back office, the Quotes pricing page, the customer and partner areas) filter by the
  status **Expired**; the pricing page's **Past their validity only** shows them too.
- Over the API, `status=expired` on `GET /commerce/quotes`; each quote carries `expired` and `validUntil`.

Quotes get the status Expired the next time anybody lists quotes, opens the quote, or the scheduled cleanup
runs - there is nothing to do by hand.

Technical detail: `docs/technical/com_configbox_quote_validity.md`.
