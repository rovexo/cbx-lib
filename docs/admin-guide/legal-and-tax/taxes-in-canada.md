---
sidebar_label: Taxes in Canada
sidebar_position: 6
description: GST, HST, PST and QST per province with worked examples, how to enter a second tax on a rate, PST exemptions, what an invoice must show, and what CBX does not do for Canadian stores.
---

# Taxes in Canada: GST, HST, PST and QST

> **Available from CBX 4.1.0.** CBX 4.0.x has neither the second tax on a rate nor tax-exempt customers.

> **Audience:** stores in Canada or selling to Canada · **Scope:** tax classes and the Countries/States lists in
> Settings, Tax exemptions, invoices · **Last reviewed:** 2026-12-21

> **Best effort, not legal or tax advice.** We researched these rules carefully and keep them up to date as well as we
> can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is
> legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law.
> Please have your setup checked by your own lawyer or tax adviser.
>
> **Rules last checked:** 21 December 2026 · [Why we say this](README.md#why-we-say-this)

**What this is** — Canada charges a federal sales tax everywhere, and most provinces add their own - either merged
with the federal one (HST) or as a separate tax (PST, QST). CBX charges the combined rate and shows each tax as a line
of its own, by the province of the delivery address.

## The rates

Sales tax is charged by the province the goods are delivered to. Rates as published by the Canada Revenue Agency and
Revenu Québec:

| Province or territory | Taxes | Total |
|---|---|---|
| Alberta, Northwest Territories, Nunavut, Yukon | GST 5 % | 5 % |
| British Columbia | GST 5 % + PST 7 % | 12 % |
| Manitoba | GST 5 % + RST 7 % | 12 % |
| Saskatchewan | GST 5 % + PST 6 % | 11 % |
| Québec | GST 5 % + QST 9.975 % | 14.975 % |
| Ontario | HST 13 % | 13 % |
| Nova Scotia | HST 14 % (since 1 April 2025) | 14 % |
| New Brunswick, Newfoundland and Labrador, Prince Edward Island | HST 15 % | 15 % |

**No tax is charged on another tax.** Since 1 January 2013 the QST is calculated on the price **without** the GST,
as is every PST today. The option *Charged on the price plus the first tax* exists for rare cases elsewhere; leave it
off for Canada.

Some goods are zero-rated or exempt, and provinces exempt different goods from PST *(to be checked by an adviser for
your products)*.

## Enter the rates in CBX

1. **Settings › Tax classes**: give your class the federal rate as default only if you deliver mostly to GST-only
   provinces; otherwise enter each province.
2. **Settings › Countries**: open Canada, then its **States** (the provinces). For each province, enter its **Tax
   Override** and fold open **Name of the tax and a second tax**:

| Province | Rate | Name of the tax | Second tax | Rate of the second tax | What a $100 net order pays |
|---|---|---|---|---|---|
| British Columbia | 5 | GST | PST | 7 | GST 5.00 + PST 7.00 = 12.00 |
| Saskatchewan | 5 | GST | PST | 6 | GST 5.00 + PST 6.00 = 11.00 |
| Manitoba | 5 | GST | RST | 7 | GST 5.00 + RST 7.00 = 12.00 |
| Québec | 5 | GST | QST | 9.975 | GST 5.00 + QST 9.98 = 14.98 |
| Ontario | 13 | HST | - | - | HST 13.00 |
| Nova Scotia | 14 | HST | - | - | HST 14.00 |
| Alberta | 5 | GST | - | - | GST 5.00 |

The cart, checkout, order e-mail, documents and the API then show *Plus GST 5% on 100.00* and *Plus PST 7% on 100.00*
as two lines. More on the fields: [Set up taxes](../commerce/set-up-taxes.md).

## Who must register

- **GST/HST:** a business must register once its taxable sales pass **$30,000** over four consecutive calendar
  quarters (the small supplier threshold); below it, registering is voluntary.
- **PST and QST for sellers from other provinces:** British Columbia, Saskatchewan, Manitoba and Québec ask sellers
  from outside the province to register once their sales into the province pass a threshold (Québec: $30,000 under
  its specified registration system) *(to be checked by an adviser)*.

CBX does not track these thresholds or file returns.

## Tax-exempt customers

The switch **Tax-exempt customers** (Settings › Legal and tax) is recommended for Canadian stores.

- **PST exemptions:** a reseller buying for resale, or a business buying production equipment, can be exempt from PST
  with its PST number or a certificate. Record the exemption on the customer or customer group with **Exempt from:
  the second tax only** - they pay GST but no PST.
- **Expiry:** when the end date passes, tax is charged again; the dashboard warns 30 days before.

## What an invoice must show

A GST/HST registrant's invoice to a customer who wants to claim input tax credits carries your **GST/HST
registration number**; Québec adds the **QST registration number**. Enter both numbers in **Store information**.

CBX's e-invoices (EN 16931) are a European standard and cannot carry a PST or QST; Canadian invoices get the PDF.

## Data and consent

- **PIPEDA** (federal) and **Québec's Law 25** give customers the right to see and correct their data; Québec also to
  have it deleted in some cases. The data protection tools are built in.
- Québec's Law 25 asks that tracking that can identify or profile a person be **off by default** - turn on **Wait for
  cookie consent** if you have customers in Québec and use analytics *(to be checked by an adviser)*.
- Canada has no general right of withdrawal for online purchases; Ontario, Québec and other provinces require clear
  disclosure before an online contract and allow cancellation when it was missing *(to be checked by an adviser)*.

## Good to know

- **Keep records** for six years from the end of the year they relate to (CRA) *(to be checked by an adviser)*.
- Shipping charges are generally taxed like the goods they ship - point your shipping methods at the same tax class.
- **Not covered:** filing GST/HST, PST and QST returns; the threshold counts above; connecting to tax services.
