---
sidebar_label: Sales tax in the US
sidebar_position: 7
description: Combined sales tax rates per state, county and city, resale and non-profit exemption certificates and their expiry, what US stores can leave off, and what CBX does not do - nexus, filing, rate updates, "Do not sell or share".
---

# Sales tax in the US and tax-exempt customers

> **Audience:** stores in the US or selling to the US · **Scope:** tax classes and the Countries/States/Counties/Cities
> lists in Settings, Tax exemptions · **Last reviewed:** 2026-12-21

> **Best effort, not legal or tax advice.** We researched these rules carefully and keep them up to date as well as we
> can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is
> legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law.
> Please have your setup checked by your own lawyer or tax adviser.
>
> **Rules last checked:** 21 December 2026 · [Why we say this](README.md#why-we-say-this)

**What this is** — The US has no federal sales tax. States, counties, cities and special districts each set their
own, and you collect it in the states where you have "nexus". CBX charges the **combined rate** you enter for the most
specific place of the delivery address and lets customers with an exemption certificate buy without tax.

## Where you must collect

- **Physical nexus:** an office, a warehouse or staff in a state.
- **Economic nexus:** since the Supreme Court's *South Dakota v. Wayfair* decision (2018), states may require remote
  sellers to collect once their sales into the state pass a threshold - often $100,000 a year, some states also count
  the number of transactions *(to be checked by an adviser for each state you sell to)*.
- Five states have no statewide sales tax (Alaska, Delaware, Montana, New Hampshire, Oregon).

CBX does not decide where you have nexus. Enter rates only for the places you must collect in.

## Enter the rates

1. **Settings › Countries**: open United States, then **States**, and enter the state rate as **Tax Override** where
   you collect.
2. Where counties or cities add their own rate, add them in **Counties** and **Cities** with the **combined** rate
   (state + county + city + district). The most specific place wins; nothing is added up.
3. To show the state and local parts separately, use **Name of the tax** and a **Second tax** on the rate (from CBX
   4.1.0). CBX still charges the total.

Details: [Set up taxes](../commerce/set-up-taxes.md), section *County and city rates*.

CBX taxes by the delivery address. **Shipping:** point your shipping methods at the tax class that fits the states you
collect in.

## Tax-exempt customers

> **Available from CBX 4.1.0.** CBX 4.0.x does not have it.

The switch **Tax-exempt customers** (Settings › Legal and tax) is recommended for US stores.

- **Resale certificates:** a reseller buying goods to resell gives you a resale certificate.
- **Exempt organisations:** non-profits, schools, government bodies with their exemption certificate.
- **Record it** on the customer (Customers › the customer › **Tax exemptions**) or on a customer group: certificate
  number, kind, the states it covers, valid from and **expires**. While valid, the customer's orders carry no tax and
  print *Tax-exempt sale - exemption certificate …*.
- **Expiry:** CBX warns on the dashboard 30 days before; after the end date tax is charged again. Ask for a renewed
  certificate in time.
- **Keep the certificates** for as long as your states require - you carry the tax if an exemption is challenged and
  you have no valid certificate.

## What you can leave off

| Feature | For a US store |
|---|---|
| Withdrawal button, VAT-free EU sales, EU One-Stop Shop | Not for your country |
| Wait for cookie consent | Your choice - not required in the US; turn it on if you sell to Europe as well |
| Invoices for checkout orders | Your choice - there is no general invoice duty; business customers usually want one |
| E-invoices | Can stay off |
| Checkout with legal texts for consumers | Recommended - proof of the terms each customer accepted |
| Record who opens customer data | Your choice |

## Data protection

California (CCPA/CPRA) and about twenty other states have privacy laws that give residents the right to know, correct
and delete their data. CBX's data protection tools answer those requests.

## What CBX does not do

- **Nexus tracking:** CBX does not count your sales per state against thresholds.
- **Rate updates:** CBX does not update US rates; check yours when states and localities change them (often on 1
  January, 1 April, 1 July, 1 October).
- **Filing:** CBX does not file sales tax returns and does not connect to tax services (Avalara, TaxJar and the like).
- **"Do not sell or share my personal information":** CBX does not sell or share customer data and offers no such
  link. If your website's advertising or analytics tools share data, the link and the opt-out are your website's.
