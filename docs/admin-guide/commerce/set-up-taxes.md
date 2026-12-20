---
sidebar_position: 4
sidebar_label: Set up taxes
description: Tax classes, place-based rate overrides on the geography records, and who pays VAT under the EU rules.
---

# Set up taxes

> **Audience:** store admins · **Scope:** tax classes and the Countries section of Settings · **Last reviewed:** 2026-12-17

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
| In another EU country, with a VAT ID of that country | **Not charged** | Intra-Community supply - VAT-free; the quote, order and invoice print the exemption note (Article 138 of the EU VAT Directive) with your and the customer's VAT ID |
| In another EU country, without a VAT ID - or with one of another country | **Charged** | VAT charged |
| Outside the EU (Switzerland, Norway, Great Britain ...), VAT ID or not | **Not charged** | Export outside the EU - VAT-free; the documents print the export note (Article 146) |

- **The VAT ID must belong to the customer's country.** A German customer needs a VAT ID starting
  with DE; a German address with a French VAT ID pays VAT. Greek VAT IDs start with **EL**, not GR.
- **Northern Ireland counts as EU** for goods: a United Kingdom address with a **BT** postcode and a
  VAT ID starting with **XI** gets the intra-Community exemption; other UK addresses are exports.
- **The VAT ID is checked when the customer saves it**, against the EU's VIES service. When VIES
  cannot be reached the ID is accepted as entered, so check unusual IDs yourself before you deliver.
- **Customers in other EU countries without a VAT ID** pay the rate of the product's tax class for
  their country - add a **Tax Override** on that country if you charge the destination country's
  rate (for example under the EU's One-Stop Shop); otherwise they pay your default rate. CBX has no
  One-Stop-Shop switch of its own and does not track the EU distance-selling threshold.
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

   ![The Countries section of Settings](./img/countries.jpeg)

   Click a country; it opens in a dialog over Settings:

   ![The country form with its Tax Override section](./img/country-edit.jpeg)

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

## Good to know

- **Check your company country** in **Store Information** if you sell in the EU - it decides which
  sales are domestic. A test order to another EU country with that country's VAT ID should come out
  VAT-free, with the intra-Community note; one to your own country with a VAT ID should carry VAT.
- The customer's VAT ID lives on their [customer record](../orders/manage-customers.md); whether
  the field is shown/required per flow is the **Customer Fields** matrix.
- For a **company account** the VAT ID of the company counts for every order its people place. A VAT ID
  on the billing or delivery address comes first, then the person's own, then the company's.
- A changed rate applies at once to **carts** and to **quotes that are not ordered yet**: their net prices
  stay, the tax and the total change. Placed orders, and declined or expired quotes, keep their tax. A quote
  PDF you sent before still shows the old total, so tell the customer or send it again. A quote
  follows the rates of its tax class, country, state, county and city. One without an address follows those of its
  tax class and country.
- A missing shop country (fresh installs) is flagged on the **Dashboard** — fix that before
  anything else tax-related.
