---
sidebar_label: Do I need the One-Stop Shop?
sidebar_position: 4
description: When a store in the EU must charge the VAT of its consumers' country, the EUR 10,000 threshold, registering for the One-Stop Shop, the "registered since" date, same consumer prices everywhere, the quarterly OSS return, the BZSt file for Germany and FinanzOnline in Austria.
---

# Do I need the One-Stop Shop?

> **Available from CBX 4.1.0.** CBX 4.0.x has no One-Stop Shop.

> **Audience:** store owners in the EU · **Scope:** Settings › Legal and tax › EU One-Stop Shop, the dashboard's
> threshold tile, Orders › VAT reports · **Last reviewed:** 2026-12-21

> **Best effort, not legal or tax advice.** We researched these rules carefully and keep them up to date as well as we
> can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is
> legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law.
> Please have your setup checked by your own lawyer or tax adviser.
>
> **Rules last checked:** 21 December 2026 · [Why we say this](README.md#why-we-say-this)

**The short answer** — You need it if your business is in the EU, you sell goods to **consumers in other EU
countries**, and those sales together pass **EUR 10,000** in a calendar year (or passed it last year). From the sale
that passes the threshold, the VAT of the customer's country applies. The One-Stop Shop (OSS) lets you declare that
VAT for all EU countries in one quarterly return at home instead of registering in each country.

## The rule

- **Who:** a business established in one EU member state that sells goods delivered to consumers (no VAT ID) in other
  member states - "intra-Community distance sales of goods" (EU VAT Directive, Art. 33).
- **The threshold:** EUR 10,000 a year for all such sales to all other EU countries together, plus any cross-border
  telecom, broadcasting and electronic services (Art. 59c). Below it, your own country's VAT may apply; above it, or
  once you choose to, the customer's country's VAT applies.
- **The year:** if you passed the threshold in the current or the previous calendar year, the customer's country's
  rate applies - from the very sale that passes it, not from the next quarter.
- **The One-Stop Shop** (Art. 369a-369k) is the simplification: you register once with your own tax office and file
  one return per quarter, due at the end of the month after the quarter, listing the VAT per country and rate. You pay
  it to your tax office, which passes it on.
- **Not concerned:** sales to businesses with a VAT ID (they are VAT-free under reverse charge - see
  [VAT-free sales to EU businesses](vat-free-sales-to-eu-businesses.md)), sales within your own country, and
  exports outside the EU.

## What CBX does

| Part | Where | What it does |
|---|---|---|
| **The switch** | Settings › Legal and tax › **EU One-Stop Shop** | On: the settings group *Sales to consumers in other EU countries* shows, with the mode. Off: consumers in other EU countries are taxed by the rate you entered for their country, otherwise your default rate, and nothing is counted. |
| **Mode** | the settings group | **Not registered** - your rate until the threshold is passed, then the customer's country's. **Registered for the One-Stop Shop** - always the customer's country's, from the date you are registered from. |
| **Registered since** | the settings group | The date your OSS registration applies from. Orders before it are taxed as "not registered". |
| **Threshold count** | Dashboard tile | The net sales to consumers in other EU countries this year and last, in euros. Warns at 80 % and when passed. |
| **EU VAT rate table** | the settings group, list *EU VAT rates* | The rates of all 27 member states. A tax class uses it once you choose its EU VAT rate category. A country rate you enter wins. |
| **Same consumer prices in every EU country** | the settings group | Keeps the price with VAT the same in every EU country (your margin changes instead). |
| **OSS return** | Orders › VAT reports | Per quarter: taxable amount and VAT per country and rate, in euros at the ECB rate of the quarter's last day; refunds and cancellations as corrections; exports. |

Every order records where it was taxed and whether under the OSS, so the report reads what the order showed the
customer, even after you change the setting.

## Decide

1. **Look at the dashboard tile** (or ask the AI assistant *"How far am I from the OSS threshold?"*). Below EUR 10,000
   this year and last year: you may stay with your own VAT. Choose **Not registered** so CBX counts and switches to the
   customer's rate on the sale that passes the threshold.
2. **Close to it or past it:** register for the One-Stop Shop with your tax office, then choose **Registered for the
   One-Stop Shop** and enter **Registered since**.
   - Germany: register through the BZSt online portal (BOP).
   - Austria: register through FinanzOnline; you need an Austrian VAT ID (UID).
   - Other member states: through your national tax portal.
3. **You may opt in below the threshold** - for instance to charge every customer their own country's VAT from the
   start.
4. **Decide on the prices.** With prices entered without VAT, a consumer in a country with higher VAT pays more.
   **Same consumer prices in every EU country** keeps one gross price instead.

## File the return

1. Go to **Orders › VAT reports**, choose the quarter.
2. Press **Read the rates from the ECB** if orders were in other currencies. A missing rate shows as *provisional*:
   the latest rate is used until the quarter's rate exists, then the figures are recomputed.
3. Check the rows against your bookkeeping (a sample at least, the first time).
4. Export:
   - **Germany: the BZSt file** - the CSV the BZSt online portal imports for the OSS return. The BZSt has no XML for
     this; the CSV is the official import format.
   - **Austria:** FinanzOnline accepts the return by entry or by an XML upload. CBX does not make that XML; enter the
     figures from the CSV or use your accounting software.
   - **Other countries:** the CSV, to transfer into your national portal.
5. File by the end of the month after the quarter (for example 30 April for the first quarter).

**Corrections.** An order refunded or cancelled in a later quarter appears as a correction in the quarter of the
refund, for the quarter it was first reported in - as the OSS rules ask: corrections go into a later return, not by
changing the filed one.

## Good to know

- **Goods only.** CBX handles the OSS for goods. Digital services and the Import One-Stop Shop (IOSS, for goods
  shipped from outside the EU) are not covered.
- **Rates change.** CBX ships the EU VAT rate table and updates it with releases; check the rates of your main
  destination countries yourself, especially reduced rates for your kind of goods.
