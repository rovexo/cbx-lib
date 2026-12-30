---
sidebar_position: 2
sidebar_label: Set up customer groups
description: B2B vs B2C, who may buy vs quote, and automatic volume discounts — all per customer group.
---

# Set up customer groups

> **Audience:** store admins · **Scope:** the customer group form · **Last reviewed:** 2026-07-20

**What this does** — Customer groups are where your commercial policy lives. One form decides, per
segment: do they see tax-inclusive or net prices, may they buy or only request quotes, and which
volume discounts apply. Typical setups: one group ("everyone buys"), or a consumer/trade split
where consumers check out and trade customers get quotes and negotiated discounts.

## Before you start

- Decide your segments and what each may do. Fewer groups is better — every group is a pricing
  and permissions surface you'll maintain.
- Know which platform (site) user group corresponds to each segment — that link is how logged-in
  users land in the right CBX group.

## Steps

1. Open **Settings** in the CBX menu and click the heading **Customer Groups** to open that
   group - it is in the section **Customers and sales partners**, after **Sales partners**. Click a group or press
   **Add**:

   ![The customer group form](./img/customer-group-edit.webp)

2. In the top section:
   - **Name** — for the back office only.
   - **Platform Group** — the site user group that maps here. A logged-in customer's CBX
     group follows their site account; visitors without an account fall into the **default
     customer group** chosen in the Settings section **Checkout**.
   - **Tax display mode** — **B2C** (prices shown tax-inclusive) or **B2B** (net prices, tax
     added at checkout). This one switch changes price display store-wide for the group — the
     configurator, the cart, checkout, and the prices AI agents and the assistant quote. To show
     gross prices to B2B groups as well, switch on **Show gross prices to B2B customers too** in the
     Settings section **Checkout**.
3. In **Permissions**, shape what the group can do — each is a plain Yes/No:
   - **Enable price display in configurator and cart** — turn off for a browse-only group: its
     people see no prices. They cannot check out either, whatever **Enable checkout** says, as they would
     order at a price they never saw; they can ask for a quote. To show "Prices on request" in the shop
     as well, leave this on and choose **Manual pricing** for new quotes in Settings, section **Quotes**.
   - **Enable checkout** — may they place real orders?
   - **Enable Save Order** — may they save a cart for later?
   - **Enable Quotation Request** — may they ask for a quote instead of buying? With Commerce on this gives
     direct customers and company buyers **Add to a quote** in the configurator as well, for a new quote or
     one of their own open ones.
   - **Prices in quotes** (Commerce) — how this group's quotes get their prices: **Use the store's
     setting** follows Settings › Quotes, **Automatic** shows calculated prices at once, **On request** leaves
     them to you (the group then sees no prices in the shop either). A sales
     partner's own choice goes first; a group without price display always gets its prices from you.

   Somebody who is signed in sees only the buttons that apply to them: without checkout no **Add to cart**,
   without quotes no **Add to a quote**, and the cart's button says **Checkout**, **Request a quote** or both.
   Where neither is on, a sentence stands in their place and asks them to contact you. **Visitors who are
   not signed in count as the default customer group:** what it may do is what they are offered, *Buy* in
   the product list included. Switch quotes or checkout off there and visitors do not see it; after
   signing in their own group decides.

   A permission that is off holds for the address as well: somebody who opens the page of a hidden button
   is sent back to the cart with the reason.

   The three hold for the newer checkout too (Commerce: the cart's **Checkout** and **Request a quote**,
   "Check out now", "Add to a quote" and AI assistants ordering in the shop). A group without price
   display or without checkout gets no "Check out now" there - its people request a quote (a group
   without price display orders by accepting it once the store priced it; a group without checkout does
   not order online at all, see below); a group without price display gets quotes the store prices first. The same goes for a
   product whose own **Show prices** is off: it is not ordered straight from the cart, and its quote is
   priced by the store.

   **A group without checkout orders nothing online - not by accepting a quote either.** Its people
   request quotes and see them; where the quote would offer **Accept** it says "To
   order, please contact us.", and assistants and the API are refused the same way. The order then
   happens outside the shop. For a sales partner's quote the **customer's** group decides when the
   customer has one (their account's or their company's), otherwise the partner's own group. A partner cannot order such a customer's cart directly either.
   - **Automated quotation download** / **Quote PDF attachment in notification** — whether a
     requested quote is instantly downloadable and/or attached to the email. With the download switched off, the
     customer's account offers no PDF of a quote; staff and approvers still have it.
4. In **Discount Levels**, add up to five volume tiers — each is "for net order totals starting
   at X: a percentage or a fixed amount off, with a label the customer sees". Regular and
   recurring totals have separate tiers. The **highest tier the cart qualifies for** applies
   automatically. Enter the size of the discount: **10 means 10 % off** (or 10 off as an amount).
   Negative numbers are refused ("... cannot be negative"); a percentage goes up to 100. Groups saved
   with a negative discount in ConfigBox 3 were turned into the same discount as a positive
   number.
5. **Save**.

## What happens next

Every visitor and customer in the group immediately gets its pricing mode, permissions and
discounts — configurator, cart and checkout included. The form's "in use" list at the bottom
shows which customers currently sit in the group.

## A worked example — consumer/trade split

- *Retail* (default group): B2C · checkout on · quotations off · no discounts.
- *Trade*: B2B · checkout on · quotations on with PDF attachment · tiers "from €1,000: 5%",
  "from €5,000: 10%".

A trade login sees net prices, can order or request a quote, and the cart shows "Volume discount
10%" by itself once the total crosses €5,000.

## Good to know

- **A group cannot add a surcharge.** Its tiers only ever take something off; price a surcharge into
  the product or a calculation.
- **On a quote or order with several tax rates**, the group's discount is shared out over the rates
  in proportion to their net amounts, so every rate's tax is worked out on its discounted amount.
  The quote and order PDFs show the subtotal and the discount as lines of their own.
- **On Magento, discounts start in the cart.** The product page shows the regular price; Magento's cart,
  checkout, order and invoice take the discount off in their "Discount" line, and quotes and orders by
  AI agents carry it, too. It is on the whole line, Magento's own product price included, and that whole
  price counts towards "for net order totals starting at". Magento products that are not configured with
  ConfigBox neither get the discount nor count. Cart price rules of the shop come first; the group's
  discount is taken from what they leave.
- **Moving many customers at once.** Tick them in **Commerce › Companies** or **Commerce › All
  customers** and press **Set customer group** - see [Several companies or people at once](./work-with-sales-partners.md#several-companies-or-people-at-once).
- **The default group serves guests.** Whatever you set there is your store's public face — check
  it first when "everyone" reports a pricing oddity.
- Prices can also be **pinned per group** (price overrides on products and answers) — use
  overrides for a few special prices, discounts for across-the-board percentages.
- Payment methods can be **restricted per group** (e.g. invoice payment for trade only) — that's
  on the [payment method form](set-up-payment-methods.md).
- Rules can read the customer's group — so even the *configurator* can differ per segment (see
  [Rules](../rules/README.md)).
