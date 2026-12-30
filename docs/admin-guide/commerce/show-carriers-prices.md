---
sidebar_position: 6
sidebar_label: Show carriers' prices
description: Connect your accounts with USPS, Canada Post, EasyPost or Sendcloud, so that buyers see the carrier's price for their address and their parcels.
---

# Show the prices of your carriers

> **Audience:** store admins · **Scope:** Commerce → Carriers, and the size of your products · **Last reviewed:** 2026-12-26

**What this does** — The checkout asks your carriers what the parcels of this cart cost to this address, and offers
their services with the price. Your own shipping methods stay beside them.

## Before you start

- You need an account with a carrier and its access data. Where to get them:

  | Carrier | Ships from | Where the access data are |
  |---|---|---|
  | **USPS** | United States | developers.usps.com, your app: **Consumer Key** and **Consumer Secret** |
  | **Canada Post** | Canada | Canada Post's developer programme: the API keys and your **Customer number** |
  | **EasyPost** | mostly the United States and Canada; many carriers through one account | EasyPost's dashboard, **API Keys** |
  | **Sendcloud** | most of Europe; many carriers through one account | Sendcloud's panel, **Settings → Integrations → Sendcloud API**: public and secret key |

- **Commerce** is switched on, and buyers choose the delivery method in the checkout:
  [Set up shipping](set-up-shipping.md#let-buyers-choose-the-delivery-method-in-the-checkout).
- The address of your store is in **Settings**, section **Store information**. Your parcels start there.
- Your products have a weight and a size, see the next section.

## Enter weight and size

A carrier prices a parcel by its weight and its three sides. While one of them is 0, it gives no price and buyers see
your own shipping methods only.

1. Open the product and unfold **Size and packing for shipping**. Enter **Length**, **Width** and **Height** of one
   packed piece without any choices, in the length unit of your store. The product's weight is in the same form.
2. **Pieces per parcel** — how many pieces go into one parcel. Ten pieces at four per parcel ship as three parcels.
3. **Packaging on each side** and **Weight of the packaging** — added to every parcel.
4. A choice that changes the size: open the answer and unfold **Size for shipping**. Enter what it changes, or choose a
   calculation. **Effect on the size** says how it counts:
   - **Adds to the size** — an extension of 40 cm makes the product 40 cm longer.
   - **Makes it at least this size** — a tall part beside a lower one: the product becomes as tall as the taller one.
5. A question the buyer answers with a number, such as a width: choose the calculation on the question itself, beside
   the weight calculation.

## Add a carrier

1. Go to **Commerce → Carriers** and press **Add a carrier**. The card **Before carriers can give a price** names what
   is still missing in your store, with a link to each.
2. Enter a **Name** (for you only), choose the **Carrier** and enter its access data.
3. **Test mode** — for trying the carrier out. Buyers see the test prices, which are not real, so switch it off before you
   sell. What it does depends on the carrier:

   | Carrier | How to test |
   |---|---|
   | **USPS** | Tick **Test mode**: CBX then asks the test system of USPS. |
   | **Canada Post** | Enter the keys for testing: the key decides, not the tick. The test system answers every request with the same example. |
   | **EasyPost** | Enter the test key: the key decides, not the tick. Labels bought with it cannot be used to send a parcel. |
   | **Sendcloud** | There is no test system; leave **Test mode** off. Asking for prices costs nothing, a label does. |

   With every carrier the tick also marks the account as **Test mode** in the list, and is noted at the delivery of each
   order. Tick it with a test key too, so that nobody forgets it.
4. **Try it** — enter an address and a weight and press **Get prices**. You see every service, the carrier's price and
   what buyers pay. It uses the settings as they are in the form, saved or not.
5. Tick the **Services offered**. With none chosen, buyers can choose every service the carrier has a price for.
6. **Your price** — **Markup in percent** on the carrier's price, and **Markup per order** on top, before tax. A
   negative number is a discount. The **Tax Class** says how the delivery is taxed.
7. **Save and Close**. The list says under **Prices** whether the carrier answers, and under **Shipment status** whether
   it can tell you where parcels are.

## What happens next

- Buyers see the services with name, delivery time and price as soon as they have entered their address. The price they
  chose holds when they order.
- The order keeps the service, the carrier's own price at the time and the parcels, in its box **Delivery**.
- On a quote the same services are offered in the box **Delivery**.
- To follow the parcels, see [Follow the parcels of an order](../orders/follow-the-parcels-of-an-order.md).

## Good to know

- **A carrier does not answer?** The checkout leaves it out and shows the others. The list of carriers says what it
  answered: **Settings refused** means that the access data are wrong or no longer valid.
- **Another currency:** the carrier's price is changed into your store's currency with your exchange rate. Without a
  rate its prices are not shown, and the card in the list says so.
- **Several parcels** are priced together. Buyers see one price.
- **Two accounts with one carrier** are possible, for example one per contract. Buyers see the services of both.
- **An order in the checkout orders nothing from the carrier.** You buy the label when you pack, in **Commerce → Dispatch** where the carrier
  offers it, or where you do it today: see [Pack and ship orders](../orders/pack-and-ship.md).
- On Magento the checkout and its shipping are Magento's own; the prices of carriers are not offered there.
