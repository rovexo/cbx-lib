---
sidebar_position: 16
sidebar_label: Legal texts and withdrawal
description: Your terms, privacy notice, withdrawal policy and model withdrawal form in the shop, the checkbox at the checkout, the withdrawal button for consumers and products made to the customer's specification.
---

# Legal texts and the right of withdrawal

> **Available from CBX 4.1.0.** CBX 4.0.x does not have it.

> **Audience:** store owners · **Scope:** Store information (the texts), Settings › Legal texts and right of
> withdrawal, the product field *Made to the customer's specification*, the order page · **Last reviewed:** 2026-12-21

> **Best effort, not legal or tax advice.** We researched these rules carefully and keep them up to date as well as we
> can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is
> legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law.
> Please have your setup checked by your own lawyer or tax adviser.
>
> **Rules last checked:** 21 December 2026 · [Why we say this](../legal-and-tax/README.md#why-we-say-this)

**What this does** — The checkout links your terms, privacy notice and withdrawal policy, and the customer ticks a
box to accept them before the order button. Each order keeps when they accepted and which version of your texts.
The order confirmation carries your company details, the terms, the withdrawal policy and the model withdrawal
form. A consumer can withdraw from an order with a button on its page while the withdrawal period lasts; you get
an e-mail and see it on the order.

**The texts are yours.** ConfigBox shows them and records what each customer accepted, but it ships no legal texts of
its own. The setup assistant's step *Legal texts and withdrawal* offers a template for each text, with your company
details filled in and the places you must complete marked **[fill in]**. With the AI helper connected, **Let the
assistant draft it** writes a first version from what it knows about your store. A template or a draft is only a
starting point and not legal advice: have your texts checked for your country by your lawyer.

**Not on Magento 2.** There the checkout is Magento's own: the terms box, the record of what was accepted, the
withdrawal button and the setup step *Legal texts and withdrawal* are not part of CBX. Use Magento's own settings, or
an extension, for them.

## 1. Write your texts

**Store information** has a field for each, in every language of your shop:

- **Terms and conditions**
- **Privacy notice** — gets a page of its own.
- **Withdrawal policy** — your customers' right of withdrawal: the period, how to withdraw, what happens then, the
  exceptions.
- **Model withdrawal form** — leave it empty to use the statutory EU model form with your shop's address. It has a
  printable page and goes with every order confirmation to a consumer.
- **Delivery information** — delivery costs, countries and times. The checkout links to it.
- **Imprint** (legal notice) — optional. Most websites have their imprint in their own pages already; then leave it
  empty, and nothing in the shop shows or asks for it. Written here, it gets a page of its own, and the checkout's
  legal links and the footer of every e-mail link to it. The setup assistant has a template that fills in your
  company details from Store information (name, address, contact, managing director, company register, VAT ID).
  Link the page from your site's footer: on Joomla with a menu item of the type **Imprint Page**, on WordPress with
  the address the setup assistant shows under **Open the page**.

A text you leave empty is not linked. Fill in your company details too (address, VAT ID, commercial register,
e-mail, phone): the order confirmation names them.

## 2. Choose the settings

**Settings › Legal texts and right of withdrawal:**

| Setting | What it does |
|---|---|
| Customers accept the terms at the checkout | Yes (default): the checkbox appears and an order without it is refused. |
| Withdrawal button in the customer area | Yes (default): consumers withdraw on the order's page. Required in the EU since 19 June 2026. |
| Withdrawal period | Days, 14 by default. |
| The period starts | When the customer receives the goods, or when the order is placed (services, digital content). For goods CBX counts from the day the order is marked shipped, plus the days for delivery. Until it is marked shipped the customer can withdraw all the same. |
| Days for delivery | For goods only: how many days the way to the customer takes, 7 by default. They are added to the shipping day before the period starts. |
| Products are made to the customer's specification | The default for all products. A new store starts with yes; a store updated from an older version starts with no. |
| Delivery costs in the checkout | Included in the prices, or "plus shipping" with a link to your delivery information. |

The order button says **Order with obligation to pay**, as EU law asks.

## 3. Products made to the customer's specification

Goods made to the customer's specification or clearly personalised have no right of withdrawal. On a product,
**Made to the customer's specification** (tab *Others*) says yes, no or "the store's default". Such products are
named in the checkout before the order; the order keeps that the customer was told, and the withdrawal leaves them
out. Choose yes only if it is really the case.

## 4. When a customer withdraws

- The customer presses **Withdraw from contract** on the order's page, may add a message and confirms.
- They get a confirmation by e-mail at once; you get an e-mail to your sales address.
- The order's page in the back office shows the withdrawal with its date, and whether the confirmation went out.
- Refunds and returns are yours to arrange; ConfigBox does not refund.

Business customers (a VAT ID or company in the billing address, company accounts, sales partners) do not see the
button: the right of withdrawal is for consumers.

## Which countries need what

Both features have a switch in **Settings › Legal and tax**: **Checkout with legal texts for consumers** and, under it, the
**Withdrawal button** (it needs the legal checkout). What the law asks depends on your country and whether you sell
to consumers. More: [Which legal and tax features your store needs](../legal-and-tax/README.md).

| Your business is in | Legal checkout | Withdrawal button | Made to the customer's specification |
|---|---|---|---|
| **Germany, Austria, any EU country** - selling to consumers | Required by law: pre-contract information and confirmation on a durable medium (Directive 2011/83/EU, Art. 6 and 8); in Germany the button must say "order with obligation to pay" (§ 312j BGB) | Required by law since **19 June 2026** (Directive 2023/2673, new Art. 11a): a function labelled "withdraw from contract here" or an equally clear wording, then a confirmation step, and a confirmation to the consumer on a durable medium | The exception of Art. 16(c): goods made to the consumer's specifications or clearly personalised have no right of withdrawal |
| **United Kingdom** - consumers | Required (Consumer Contracts Regulations 2013) | Not required - but consumers have **14 days** to cancel; you may leave the button on to let them do it online *(to be checked by an adviser)* | The same exception exists in the UK regulations |
| **Switzerland** | Recommended (proof of your terms) | Can stay off - no statutory right of withdrawal for online purchases | - |
| **Canada** | Recommended; Québec and Ontario require clear disclosure before an online contract | Can stay off - cancellation mainly when the disclosure was missing *(to be checked by an adviser)* | - |
| **United States** | Recommended (proof) | Can stay off - no general right of withdrawal for online orders | - |
| **Businesses only** (any country) | Recommended (proof) | Not needed - business buyers have no right of withdrawal | - |

**Choosing "made to specification".** A configurator often sells goods built to the customer's choices, so the
exception matters. But it is an exception *you* claim: saying "yes" for a product that is not really made to order
takes a right away from the customer, and a court may disagree. Typical "yes": furniture cut to the customer's
dimensions, engraved goods, a machine built from the configuration. Typical "no": a standard product in a colour you
keep in stock, a choice between finished variants. New stores start with "yes" as the store default, stores updated
from an older version with "no" - check it per product.

The period is 14 days in the EU and the UK; for goods it starts when the consumer receives them. If you never gave
the consumer the withdrawal information, the period is extended by up to 12 months (Art. 10) - one more reason to keep
the legal checkout on.

**How many days for delivery?** Your shop does not know when a parcel arrives, so it adds your estimate to the day you
mark the order shipped. No law sets this number - not the EU directive (Art. 9(2)(b) 2011/83/EU), nor Germany
(§ 356(2) BGB), Austria (§ 11(2) FAGG) or the UK (reg. 30 Consumer Contracts Regulations 2013): the period starts on the
day the customer, or a person they name (not the carrier), actually receives the goods, and if a customer disputes it
you need to be able to show when that was. So err on the customer's side: take your slowest usual delivery, weekends
and deliveries abroad included. Too few days close the button while the customer may still withdraw; too many only
accept a few late withdrawals. Several parcels for one order: the period starts with the last one. A developer can
take the real delivery day from the carrier instead (event `onConfigboxWithdrawalDeliveryDays`).

## 5. Checking what a customer accepted

The order's page in the back office shows **Terms accepted** with the date, how the order came (checkout, classic
checkout, AI assistant, integration) and the version of the texts. An order an AI assistant placed for a customer
is recorded as accepted for them: the assistant was told that your terms apply.
