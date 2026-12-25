---
sidebar_label: VAT-free sales to EU businesses
sidebar_position: 5
description: The reverse charge for deliveries to businesses in other EU countries, why the VIES check of the customer's VAT ID is part of it, what happens when VIES cannot be reached, consultation numbers, the EC Sales List and Northern Ireland.
---

# VAT-free sales to EU businesses and the VIES check

> **Available from CBX 4.1.0.** CBX 4.0.x makes these sales VAT-free too, but with a simpler VAT ID check: without
> the switch, the consultation number and the EC Sales List.

> **Audience:** store owners in the EU · **Scope:** Settings › Legal and tax › VAT-free sales to businesses in other
> EU countries, Settings › VAT ID check, the order's VAT ID panel, Orders › VAT reports › EC Sales List ·
> **Last reviewed:** 2026-12-21

> **Best effort, not legal or tax advice.** We researched these rules carefully and keep them up to date as well as we
> can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is
> legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law.
> Please have your setup checked by your own lawyer or tax adviser.
>
> **Rules last checked:** 21 December 2026 · [Why we say this](README.md#why-we-say-this)

**What this does** — A delivery of goods from your EU country to a business in **another** EU country is free of
VAT: the customer accounts for the VAT in their own country ("reverse charge"). CBX gives that exemption only when
the EU's VIES service confirms the customer's VAT ID, keeps the confirmation as your proof, prints the exemption note
on the documents and lists the sales for your EC Sales List.

## The rule

- **The exemption** (EU VAT Directive, Art. 138): goods delivered to another member state, to a buyer registered for
  VAT there, who gives you a **valid VAT ID from another member state**.
- **The proof:** the check of the VAT ID in VIES (VAT Information Exchange System). A *qualified* check - made with
  your own VAT ID - returns a **consultation number** that shows you checked, and when.
- **The EC Sales List** (Art. 262): you report each EU business customer's VAT ID and the total of the VAT-free
  deliveries to them - Germany: *Zusammenfassende Meldung* to the BZSt; Austria: *Zusammenfassende Meldung* through
  FinanzOnline.
- **If the conditions are not met** - wrong or invalid VAT ID, no proof - the tax office may charge you the VAT you
  did not charge.

## What CBX does

| The customer | VAT | Documents |
|---|---|---|
| Business in another EU country, VAT ID of that country, **VIES confirms** | Not charged | Exemption note (Art. 138), both VAT IDs, the consultation number and date |
| Business in another EU country, VIES says **invalid** | Charged | The customer reads why in the order summary |
| Business in another EU country, **VIES cannot be reached** | per *When VIES cannot be reached*: charged (default) or left out on condition | Marked **VAT ID not verified**; checked again in the background |
| Same country as your store, VAT ID or not | Charged | Domestic sale |
| No VAT ID, or one of another country than the delivery | Charged | - |

- **When CBX asks VIES:** when the customer saves a VAT ID, and again when a quote or order would be VAT-free and the
  last confirmation is older than *Check a confirmed VAT ID again after (days)* (30 by default).
- **Without your own VAT ID** in Store information the check still runs, but without a consultation number. Enter
  yours to get the proof.
- **The name** VIES returns is compared to the company name; a difference is a hint for you, not a refusal.
- **Check the VAT ID again** on the order, quote, address or customer asks at once. The tax of a placed order is
  never changed by a later answer - correct the invoice if needed.
- **The EC Sales List** is in **Orders › VAT reports**: per month or quarter, summed per customer VAT ID, as CSV.

## Why the check has no switch of its own

The switch **VAT-free sales to businesses in other EU countries** turns the exemption and its check on and off
together. There is no exemption without a check: a VAT-free sale on an unverified ID is exactly the risk the check
protects you from.

- **On** (recommended for an EU store that sells to businesses abroad): the exemption with the check, as above.
- **Off:** every EU business customer pays VAT like a consumer. That is safe tax-wise but costs your business customers
  money - they must reclaim the VAT in their own country.

## When VIES cannot be reached

VIES and the member states' services behind it are down now and then. **Settings › VAT ID check › When VIES cannot be
reached**:

- **Charge VAT and mark the order** (default, the safe choice): the customer pays VAT; the order is marked. If VIES
  later confirms the ID, you may issue a corrected invoice.
- **Leave VAT out and mark the order:** the order is VAT-free on condition. You carry the risk if the ID turns out to
  be invalid.

Either way the dashboard lists unverified orders, and the scheduled job *Check of VAT IDs again* asks VIES again.

## Northern Ireland

For goods, Northern Ireland is treated like an EU member state: a business there with a VAT ID starting with **XI**
and a delivery address in Northern Ireland (postcode **BT**) gets the exemption. Other UK addresses are exports
(VAT-free, Art. 146) - see [Selling from Switzerland or the UK](selling-from-switzerland-or-the-uk.md).

## Good to know

- **Greek VAT IDs start with EL**, not GR.
- **A VAT ID of your own country never makes a sale VAT-free** - a domestic business pays VAT and deducts it.
- **Stores outside the EU** (Switzerland, the UK, Canada, the US) do not see this switch: the EU exemption is for
  stores established in the EU.
- **Keep the proof** with the invoice: CBX prints the consultation number on it and keeps it on the order.
