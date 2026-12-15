---
sidebar_position: 17
sidebar_label: Deal stages
description: The stages your sales partners move the deals on their quotes through - names, order, win probability - and where you see a partner's deal.
---

# Deal stages

> **Audience:** store admins · **Scope:** **CBX › Commerce › Deal stages**, the deal on a sales
> partner's quote · **Last reviewed:** 2026-12-14

**What this does** — A sales partner's quote is the partner's offer to its own customer. Next to the
quote's status (awaiting acceptance, ordered, expired ...), the partner keeps track of where it stands
with that customer: the **deal**. A deal is **Open**, **Won** or **Lost**, sits in one of your **stages**
while it is open, has an **expected close date**, and a lost one keeps the reason the partner gave. You
decide which stages there are.

The deal is the partner's own tracking - it does not change the quote, its prices or what the customer
sees. The partner's customer never sees it.

## The stages

**CBX › Commerce › Deal stages** (shown while sales partners are switched on). A new store has four,
modelled on Pipedrive's default pipeline:

| Stage | Key | Win probability |
|---|---|---|
| Qualified | `qualified` | 10 % |
| Offer sent | `offer_sent` | 30 % |
| Negotiation | `negotiation` | 60 % |
| Verbal agreement | `verbal_agreement` | 80 % |

Each stage has:

- **Stage** - its name, one per language of your store. Partners see it in their area.
- **Key** - a short fixed name in small letters, digits and underscores. Connected systems such as a
  CRM recognise the stage by it. Keep a key once deals use the stage; change the name instead.
- **Win probability** - in percent. A deal gets it when it moves to the stage. Won is always 100 %,
  lost 0 %.
- **Active** - switched off, partners can no longer move deals there. Deals already in it stay.

Drag the rows in the list to change the order. Partners see the stages left to right in that order.

**Removing a stage** leaves the deals that were in it without a stage. Switch it off instead while
deals still use it.

## How deals move

- A new quote of a sales partner starts **Open** at the first active stage.
- The partner moves it on the quote page: a click on a stage, **Won**, or **Lost** with an optional
  reason; a closed deal can be reopened.
- When the quote **becomes an order** - however it is accepted - the deal is **Won**, and stays won.
- The partner's button to accept is labelled **Customer accepted - place the order**: it places a
  binding order with you and wins the deal.

## Where you see a deal

- **CBX › Commerce › Quotes**, open a sales partner's quote: the sales partner card shows **The
  partner's deal with its customer** - status, stage, win probability, the value to the customer, the
  expected close date, since when it is in its stage, and for a lost one when and why.
- **The API**: every quote carries `deal`, the list filters `dealStatus` and `dealStageId`, the action
  `deal` changes it, and the webhooks `quote.deal_stage_changed`, `quote.deal_won`, `quote.deal_lost`
  and `quote.deal_updated` report every change - see
  [the deal pipeline](../../technical/com_configbox_deal_pipeline.md) for how it maps to Pipedrive and
  Salesforce.

## Related

- [Work with sales partners](work-with-sales-partners.md)
- For partners: [Keep track of your deals](../../customer-guide/keep-track-of-your-deals.md)
