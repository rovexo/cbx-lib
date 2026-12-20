---
sidebar_position: 3
sidebar_label: Tailor the customer fields
description: Decide, per flow, which address/customer fields appear and which are required.
---

# Tailor the customer fields

> **Audience:** store admins · **Scope:** the Customer Fields matrix · **Last reviewed:** 2026-07-20

**What this does** — Controls exactly what personal data you collect, and when. For every
customer/address field, you decide separately in each of four flows whether it is **shown** and
whether it is **required** — so checkout can demand more than a quick quotation request, and the
profile can stay lean.

![The Customer Fields matrix](./img/customer-fields.jpeg)

## How to read the matrix

Each row is a field (company, salutation, name, address lines, ZIP, the country/state chain,
VAT number, phone, language, newsletter …). The columns pair **show** and **require** for each
flow:

- **Checkout** — the buying flow (billing and delivery sections).
- **Quotation** — the request-a-quote flow.
- **Save Order** — saving a cart for later.
- **Profile** (headed **Account** on the screen) — the account-editing screen, and with it the
  storefront's own customer forms: the **customer area's address book** (company, second address
  line, postal code, state, county) and the **partner area's customer form** (e-mail, phone, VAT
  number and the address). There street, city and country of an address are always asked for; a
  customer of a sales partner always needs a name; and where you do not require the street, a
  partner's customer may be saved without any address. A state or county is only required where the
  chosen country has states, or the state counties. The billing rows count for these forms.

Tick *show* to render the field in that flow; tick *require* to block submission while it's
empty. A field can be required at checkout, optional in the profile, and absent from quotations —
that's the point.

The form tells customers which is which: a required field has a star, an optional one says
*optional*. Whoever leaves a required field empty reads what to enter right under it.

## Steps

1. Go to **Customer Fields** — in the **Commerce** group while Commerce is on.
2. Walk each flow column asking one question: *do we truly need this, here?* Every required
   field costs conversion; quotations especially deserve a short form (name + email often
   suffices — you're starting a conversation, not shipping a parcel).
3. **Save**, then run each flow on the storefront once to feel the result.

## Worked examples

- **B2B store:** require *Company* and *VAT IN* at Checkout; show both, required, in Quotation;
  hide the salutation everywhere.
- **Consumer store:** hide *Company* and *VAT IN* everywhere; require only name, address and
  email at Checkout; Quotation shows name + email only.

## Good to know

- **Delivery-address fields** appear when the customer unticks "same as billing" — their
  show/require switches live in the same matrix. Whether the delivery block starts expanded is
  the **Settings → Classic checkout** switch **Show delivery address fields by default** (classic
  checkout only).
- The country → state → county → city dropdowns only offer **populated, active** geography
  records — if a state dropdown looks empty, that's the [geography screens](../commerce/set-up-taxes.md),
  not this matrix.
- **The matrix has no column per customer type.** A partner's customer is a *Company* or a
  *Personal account*, but both get the same fields; a VAT number required in the Account column is
  required for private persons too.
- **Salutation options** (Mr/Ms/…) are managed in the embedded Salutations manager in
  **Settings**; this matrix only decides whether the field shows.
- Requiring the VAT number is what enables clean EU B2B reverse-charge handling — pair it with
  the country flags from [taxes](../commerce/set-up-taxes.md).
