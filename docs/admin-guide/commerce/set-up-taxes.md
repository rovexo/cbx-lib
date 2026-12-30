---
sidebar_position: 4
sidebar_label: Set up taxes
description: Tax classes, place-based rate overrides, who pays VAT under the EU rules, the One-Stop Shop and the EU rate table, a second tax (Canada), tax-exempt customers and the VAT reports.
---

# Set up taxes

> **Audience:** store admins · **Scope:** tax classes and the Countries section of Settings · **Last reviewed:** 2026-12-30

> **Best effort, not legal or tax advice.** We researched these rules carefully and keep them up to date as well as we
> can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is
> legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law.
> Please have your setup checked by your own lawyer or tax adviser.
>
> **Rules last checked:** 21 December 2026 · [Why we say this](../legal-and-tax/README.md#why-we-say-this)

**What this does** — Sets what tax is charged, where. Two pieces cooperate: **tax classes** (named
rate buckets like *Standard* and *Reduced* that products, shipping and payment surcharges point
at) and the **geography records** (which can override a class's rate per place). For most stores
this is a fifteen-minute, set-once job. Both pieces are lists inside **Settings** - neither has
a menu entry.

## How the rate is found

> **The most specific place wins: a city rate replaces the county, state and country rate for addresses in that city; it is not added. For US sales tax, enter the combined rate (state + county + city) on the most specific place.**

For each order line, CBX takes the line's **tax class** and looks for that class's rate at the
customer's place, most specific first, and uses the first one it finds:

> **City → County → State → Country → the class's default rate.**

| Rates set for the class | Address | Rate charged |
|---|---|---|
| Default 19 %, United States 0 %, California 7.25 % | Fresno, California | 7.25 % (the state's) |
| … plus Los Angeles County 9.5 % | Pasadena, Los Angeles County | 9.5 % (the county's - not 7.25 + 9.5) |
| … plus the city of Santa Monica 10.25 % | Santa Monica, Los Angeles County | 10.25 % (the city's - not added to the county's or the state's) |
| … the same | Fresno, California | 7.25 % (no county or city rate set there: the state's) |
| … the same | Austin, Texas | 0 % (no rate for Texas: the country's) |
| Default 19 %, the state of Oregon 0 % | Portland, Oregon | 0 % (0 is a rate: no tax in Oregon) |

So on a county or a city you enter the **whole** rate a customer there pays (state + county + city
share), never just the local share.

**An empty rate and a 0 are two different things**, on every one of these forms:

- **Empty** - the place has no rate of its own; the broader place's rate applies, or the class's
  default. An empty field stays empty when you save.
- **0** - customers there pay no tax for that tax class, whatever the state or country charges.

The same rate applies to products, to delivery and payment fees, and to the order.

> **Updating a store?** Until now a 0 on a state, county or city was ignored. The update turns every
> such 0 into an empty field, so nothing becomes tax-free by itself. If you did mean 0 %, open the
> place and enter 0 again. A country's 0 % stays as it is.

(Until 4.0.x county and city rates were run together as text and state rates never applied; both are
fixed.)

## Who pays VAT

Before any rate is looked up, CBX decides whether the customer pays VAT at all. When your company
country (**Store Information**) is in the EU, the EU rules for selling goods apply. The country the
goods are **delivered** to decides (the billing country when there is no delivery address):

| The customer | VAT | What the order and its documents say |
|---|---|---|
| In your own country, with or without a VAT ID | **Charged** | Domestic sale - VAT charged |
| In another EU country, with a VAT ID of that country **that VIES confirms** | **Not charged** | Intra-Community supply - VAT-free; the quote, order and invoice print the exemption note (Article 138 of the EU VAT Directive) with your and the customer's VAT ID and the VIES consultation number |
| In another EU country, with a VAT ID that VIES says is not valid | **Charged** | VAT charged; the customer is told why at the checkout |
| In another EU country, without a VAT ID - or with one of another country | **Charged** | VAT charged |
| Outside the EU (Switzerland, Norway, Great Britain ...), VAT ID or not | **Not charged** | Export outside the EU - VAT-free; the documents print the export note (Article 146) |

- **The VAT ID must belong to the customer's country.** A German customer needs a VAT ID starting
  with DE; a German address with a French VAT ID pays VAT. Greek VAT IDs start with **EL**, not GR.
- **Northern Ireland counts as EU** for goods: a United Kingdom address with a **BT** postcode and a
  VAT ID starting with **XI** gets the intra-Community exemption; other UK addresses are exports.
- **CBX asks the EU's VIES service** whether the VAT ID is valid - when the customer saves it, and
  again when a quote or order would be VAT-free and the last answer is older than the days you set.
  It asks with your own VAT ID from **Store Information**, so VIES returns a **consultation number**:
  your proof that you checked. The quote, order and invoice print it with the date, and the order
  screen shows it under **VAT ID check**. Without a VAT ID of your own the check still runs, only
  without a consultation number.
- **When VIES does not answer** (it or a member state's service is down now and then), the setting
  **Settings → VAT ID check → When VIES cannot be reached** decides:
  - *Charge VAT and mark the order* (the default): the order is charged VAT and marked **VAT ID not
    verified**.
  - *Leave VAT out and mark the order*: the order is VAT-free on condition and marked the same way.
    You carry the risk if the ID turns out to be invalid.

  Either way CBX asks VIES again in the background (the recurring script *Check of VAT IDs again*),
  the **Dashboard** lists the orders that are not verified, and **Check the VAT ID again** on the
  order, quote, address or customer asks at once. The tax of a placed order is never changed by a
  later answer - correct the invoice if needed.
- **When VIES says the ID is not valid**, VAT is charged and the customer reads why in the order
  summary, in plain words, so they can correct it.
- **A confirmed VAT ID is reused** for the number of days set in *Check a confirmed VAT ID again after
  (days)* (30 by default), so VIES is not asked for every price.
- **Customers in other EU countries without a VAT ID** pay the rate of the product's tax class for
  their country - add a **Tax Override** on that country if you charge the destination country's
  rate; otherwise they pay your default rate - unless you use the One-Stop Shop, which picks the customer's
  country's rate for you (see [below](#sales-to-consumers-in-other-eu-countries-one-stop-shop) and
  [Do I need the One-Stop Shop?](../legal-and-tax/do-i-need-the-one-stop-shop.md)).
- **Quotes and orders go by their own addresses.** With Commerce on, a quote or order is taxed for
  the customer and addresses it is made out to - not for whoever builds the cart. A sales partner in
  Austria quoting for a German company with its VAT ID raises a VAT-free quote; a staff member with a
  VAT ID of their own raising one for a customer in Austria raises one with VAT. In the checkout the
  order summary follows the address the buyer picks: no VAT and the export note for a delivery outside
  the EU, VAT for one in your country - the order then records what the summary showed.
- **Every order and quote records how it was taxed** - the order screen shows it in the customer
  block (**VAT**), a quote and a sales order under their totals, the invoice with the note and both
  VAT IDs.
- **Orders placed before you updated to CBX 4** keep the tax they were placed with.
- **Is your company outside the EU?** Then nothing of this applies: the two country flags below
  decide. **To charge tax at home, open your own country in the list Countries and turn off VAT free**
  - the list comes with it turned on for nearly every country outside the EU.

The two country flags **VAT free** and **In EU VAT Area** only matter for a store outside the EU
(or one without a company country): there, **VAT free** means no VAT for orders to that country, and
a customer with a VAT ID in a country marked **In EU VAT Area** (other than yours) pays no VAT. A
delivery in your own country is taxed whether the customer has a VAT ID or not, unless you marked your
country **VAT free**.

## Steps

1. **Define the classes.** Open **Settings** in the CBX menu. In the section **Currencies, Taxes
   and Salutations** (it is open already), find the list **Tax Classes** and **Add** a class or
   click one. Each class has a **Name** and a **Default Tax** rate — used where no place has a rate of its own. One
   *Standard* class is enough for many stores; add *Reduced* etc. only if you sell mixed-rate
   goods.
2. **Set place-specific rates where needed.** Still in **Settings**, click the heading
   **Countries**. The section holds four lists - **Countries**, **States**, **Counties** and
   **Cities**:

   ![The Countries section of Settings](./img/countries.webp)

   Click a country; it opens in a dialog over Settings:

   ![The country form with its Tax Override section](./img/country-edit.webp)

   - **Tax Override** — enter this country's full rate for any class (leave empty to use the
     class default). It is replaced, not added to, by a state, county or city rate of the address.
   - **VAT free** / **In EU VAT Area** — the flags described above (a store outside the EU only).
   - **Zones** — which shipping zones the country belongs to (that's for
     [shipping](set-up-shipping.md), managed here for convenience).
   - The same section exists on the entries of the **States**, **Counties** and **Cities** lists,
     for region-level taxes (US-style setups). Each takes the **full** rate for that place - the
     most specific place wins, nothing is added up. Populate only the levels you actually need —
     the address form shows only populated levels. How an address finds its county and city is
     described [below](#county-and-city-rates).
3. **Point things at classes.** Products (per pricing section), shipping methods and payment
   surcharges each carry a **Tax Class** field — that's the whole wiring.

## What happens next

Checkout resolves each line's rate from the buyer's address (before an address is known, the
**Default Country** from the Settings section **Checkout** is assumed — set it to your home market so
walk-in visitors see the right prices). Whether prices *display* net or gross follows the
customer group's **B2B/B2C** mode (and the setting **Show gross prices to B2B customers too** in the
Settings section **Checkout**); the resolution above decides what is *charged*.

Wherever a tax amount is shown — the cart, checkout, the quote and order pages of the customer and
partner areas, and the quote and order views here in the admin — its rate stands next to it ("VAT
19%"), one line per rate when a document carries several. An order shows the rates it was made with,
even after you change them here. A quote that is not ordered yet follows a changed rate.

## County and city rates

A quote or an order is taxed for the county or city of its delivery address. CBX finds the place like this:

1. **The county the customer chose.** As soon as you enter a rate for a county or a city, new addresses have a
   field **County** in the checkout and in the address book. It appears once a state with counties is chosen.
2. **The city the customer typed.** CBX looks it up in your list **Cities**, capital letters or not, among the cities of
   the chosen state - and county, if one was chosen. The city's rate applies, or its county's if it has none.
3. **If neither leads to a place**, the state's rate applies. This is also the case for a city whose name is there in
   two counties of the state, as long as the customer hasn't chosen the county.

- **Enter the cities your customers live in**, also those without a rate of their own: that is how CBX knows
  their county when the customer leaves the field empty.
- **The city is typed** in these forms. Only if you show **County** yourself (**Settings > Customer Fields**, column
  **Account**) does the address book offer your list of cities for the chosen county instead. List all cities then.
- **The county is optional**, because you may have listed only the counties with a special rate. If all counties of
  your states are listed, make **County** required in **Settings > Customer Fields** (column **Account**).
- **Addresses saved before** work the same way: the city decides until the customer chooses a county.
- A customer who moves to another city or state in their address book chooses the county again.

## Sales to consumers in other EU countries (One-Stop Shop)

When your company country is in the EU, a private customer (no VAT ID) in **another** EU country is taxed
either at **your** VAT rate or at the rate of **their** country. Which one is set in **Settings**, section
**Quotes and prices**, group **Sales to consumers in other EU countries**, field **VAT on sales to consumers in other EU countries**:

| Choice | Which VAT applies |
|---|---|
| **Not set up** (the default, how CBX always worked) | the rate entered for the delivery country (its **Tax Override**), otherwise the class default - nothing is counted |
| **Not registered** | your own country's rate, until your sales to consumers in other EU countries pass **EUR 10,000** in the current or the previous calendar year - from then on the customer's country's rate |
| **Registered for the One-Stop Shop** | always the customer's country's rate |

Every quote and order records **where it was taxed** (the taxation country), the delivery country and
whether it falls under the One-Stop Shop. That is what the VAT reports read, and an order keeps it when you
change the setting later.

**The EUR 10,000 threshold.** CBX adds up the net amounts of orders to consumers in other EU countries, per
calendar year, converted to euros on the day of the order. The **Dashboard** shows a tile with the current and the
previous year's total; it turns into a warning at 80 % and when the threshold is passed. Once passed, the next
order is already taxed in the customer's country - you need to register for the One-Stop Shop with your tax
office from that day.

**Same consumer prices in every EU country.** If your prices are entered **without** VAT, a consumer in Hungary
(27 %) pays more than one in Austria (20 %). Switch on **Same consumer prices in every EU country** and CBX
lowers the net price for Hungary so the price with VAT is the same as at home (and raises it for a country with
lower VAT). **Effect on your margin:** you keep less on sales to countries with higher VAT than yours and more on
those with lower VAT - for a EUR 120 gross price from Austria, the net is EUR 100.00 at home and EUR 94.49 in
Hungary. Off by default. It applies only to sales taxed under the One-Stop Shop.

## The EU VAT rate table

CBX ships the VAT rates of all 27 member states - standard, reduced, second reduced, super-reduced, zero and
parking rates, each with the date it applies from - and keeps them current with its updates. You find them in
**Settings**, section **Quotes and prices**, group **Sales to consumers in other EU countries**, list **EU VAT rates**, where you can correct or
add a rate (a rate you changed is kept by later updates).

A tax class uses the table once you choose its **EU VAT rate** (on the tax class: *Standard rate*, *Reduced rate*
and so on). Left on *Not used*, the class works as before. With a category chosen, the rate for an EU country
is found in this order:

> **City → County → State → Country (your Tax Override) → the EU VAT rate table → the class's default rate.**

So a rate you enter for a country always wins over the table. Where a country has no rate of that kind (Finland
has no zero rate, for example), its standard rate applies - enter a country rate if your product is taxed
differently there. A few entries are marked as uncertain in their note (some parking rates); check them against
your tax adviser's figures if you sell such goods.

## Two taxes on one rate (Canada and others)

Some places charge two taxes on the same sale. In Canada, British Columbia charges **GST 5 %** and **PST 7 %**;
Quebec charges **GST 5 %** and **QST 9.975 %**, both on the net price; Ontario charges one
**HST 13 %**. Every rate - the class default and every country, state, county and city rate - can carry a second
tax:

1. Open the tax class (**Settings** > **Tax Classes**), or the country or state in **Settings** > **Countries**.
2. Fold open **Name of the tax and a second tax** under the rate.
3. Enter the rate and its **Name of the tax** (GST), then the **Second tax** (PST) and the **Rate of the second
   tax** (7). Rates take up to three decimals (9.975). **Second tax calculated on** stays at **The net price**
   for every Canadian province today; **The net price plus the first tax (compounded)** is for a tax charged on
   top of the first one, as Quebec did until 2013.

| Province | Rate | Name | Second tax | Rate of the second tax | Plus the first tax | What a EUR 100 net order pays |
|---|---|---|---|---|---|---|
| British Columbia | 5 | GST | PST | 7 | no | GST 5.00 + PST 7.00 = 12.00 |
| Ontario | 13 | HST | - | - | - | HST 13.00 |
| Quebec | 5 | GST | QST | 9.975 | no | GST 5.00 + QST 9.98 (9.975 % of 100.00) = 14.98 |

The cart, the checkout, the order e-mail, the quote and order PDFs and the API show each tax as a line of its own
(*Plus GST 5% on 100.00*, *Plus PST 7% on 100.00*). A rate without a name and without a second tax shows exactly as
before (*Plus 20% tax*). **Name of the tax** alone is also useful: an Ontario rate named HST prints as *HST 13%*.

**How the two taxes are rounded.** Each tax is worked out on its own and rounded to the cent on its own, half a cent
and more up - as Canada requires: GST is the federal tax (Excise Tax Act, section 165.2), PST and QST are the
provinces' own, each on the price without the GST. Like the VAT, this happens for each line of the order (its whole
quantity), and the order adds the lines up. Three shelves at a net of 824.49 in British Columbia pay GST 41.22
(41.2245) and PST 57.71 (57.7143), 98.93 in all - not 12 % in one go, which would be 98.94. In Quebec: GST 41.22 and
QST 82.24, 123.46. The cart, the checkout, the order, its documents and e-mails and the API all show these amounts,
and the order's total is the net plus them. A rate with one tax (HST, VAT) is rounded as before.

## Tax-exempt customers

A customer who shows you an exemption certificate - a reseller, a public body, a charity - pays no tax, or only no
second tax (a reseller in British Columbia pays GST but no PST). Record the certificate:

- **For one customer:** open the customer (**Customers**) and add it under **Tax exemptions**.
- **For a whole customer group:** open the group and add it under **Tax exemptions**. A customer's own exemption
  comes first.
- All exemptions are listed under **Tax exemptions** in the CBX menu.

Fill in the **Certificate number**, the **Kind of exemption** and the **Reason**, who **issued** it (e.g. British
Columbia), what it is **exempt from** (all taxes or only the second tax), the **Countries** and **States or provinces**
it covers (empty: everywhere), and when it is **valid from** and **expires**. While it is valid, the customer's
quotes and orders carry no tax (or no second tax) and print *Tax-exempt sale - exemption certificate …* with the
number. The **Dashboard** warns 30 days before a certificate expires. Exemptions are set up by you only - customers
cannot enter them.

## VAT reports

**Orders** > **VAT reports** (in the Commerce menu, or the shop menu with Commerce off) gives you, per quarter:

- **The One-Stop Shop return:** the taxable amount and the VAT in euros per member state and rate, from all orders
  taxed under the One-Stop Shop. Orders in another currency are converted at the **European Central Bank's rate of
  the quarter's last day**, as the OSS rules require. Press **Read the rates from the ECB** to fetch them, or enter a
  rate by hand. Until the ECB has published that rate - during the quarter, and on its last day until the
  afternoon - orders in other currencies are converted at the latest published rate and the return is marked
  **Provisional**: don't file it yet. Downloads ask you to confirm first and are named `…-provisional`; the CSV
  starts with a warning row. The return is recalculated by itself once the rate is published.
  An order cancelled or refunded in a later quarter shows as a **correction** of the quarter it was
  reported in. **Export CSV** downloads the figures for your tax office's OSS portal.
- **The EC Sales List:** your VAT-free deliveries to businesses in other EU countries, summed per customer VAT ID,
  per month or quarter, also as CSV.
- **The threshold:** how far your sales to consumers in other EU countries are from EUR 10,000.

A quarter or month begins and ends at midnight in your store's time zone
([Set the time zones](../settings/set-the-time-zones.md)). The reports are counted from the orders each time you open them, so
keep the CSV of what you filed. After the update to CBX 4.2, and after changing the store's time zone, compare the orders
of the first and last hours of the period you filed last with your return, once.

The report reads what each order recorded when it was placed - check a sample against your bookkeeping before you
file the first return.

## Good to know

- **Check your company country** in **Store Information** if you sell in the EU - it decides which
  sales are domestic. A test order to another EU country with that country's VAT ID should come out
  VAT-free, with the intra-Community note; one to your own country with a VAT ID should carry VAT.
- **What VIES returns** - status, consultation number, date, and the registered name where the member
  state discloses it - is kept with every check. When that name differs from the customer's company,
  the order screen shows a hint; it does not change the tax.
- The customer's VAT ID lives on their [customer record](../orders/manage-customers.md); whether
  the field is shown/required per flow is the **Customer Fields** matrix.
- For a **company account** the VAT ID of the company counts for every order its people place. A VAT ID
  on the billing or delivery address comes first, then the person's own, then the company's.
- A changed rate applies at once to **carts** and to **quotes that are not ordered yet**: their net prices
  stay, the tax and the total change. Placed orders, and declined or expired quotes, keep their tax. A quote
  PDF you sent before still shows the old total, so tell the customer or send it again. A quote
  follows the rates of its tax class, country, state, county and city. One without an address follows those of its
  tax class and country. On Magento 2 the same holds for CBX's quotes, which are taxed by the rates set here;
  Magento's cart and orders are taxed by Magento's own tax rules (**Stores > Tax Rules**), so change a rate in both.
- A missing shop country (fresh installs) is flagged on the **Dashboard** — fix that before
  anything else tax-related.
