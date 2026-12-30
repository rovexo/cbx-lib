---
sidebar_label: "Shipping"
sidebar_position: 8.5
description: "New in 4.2 - carriers' live prices in the checkout (USPS, Canada Post, EasyPost, Sendcloud), a Dispatch screen to pack orders and print labels and papers, several parcels per order with their status, partly shipped orders, and one e-mail to the customer."
---

# Latest features: shipping

**New in 4.2: from the carrier's price in the checkout to the parcel at the door.** The Commerce checkout can ask your
carriers what a cart costs to ship. **Dispatch** lists what has to go out, and you pack it, print the papers and hand it
over. The customer gets an e-mail and sees every parcel on the order's page.

← [Back to Latest features](README.md)

## At a glance

**Value:** Charge what shipping costs, and get the day's orders out of the door from one screen.

**For:** merchant (store owner, warehouse and back-office staff) · end customer and B2B buyer · sales partner (who sees
the parcels of their customers' orders) · developer.

**Problem it solves:** A made-to-order product has no fixed size, so one shipping price for it is a guess. And once an
order is sold, packing lists, labels and tracking numbers live in other tools, and the customer asks where the order is.

**Key benefits:**
- Buyers see the carrier's price for their address and for the size they configured.
- Your own shipping methods stay beside the carriers' services.
- Packing works without any carrier account: pick list, packing slips, hand-over list.
- An order can leave in several parcels and on several days.
- Customers see where each parcel is without asking you.

**Proof points:**
- **Four carrier connections**: USPS, Canada Post, EasyPost and Sendcloud. The last two reach many carriers through one
  account. → [Show the prices of your carriers](../../admin-guide/commerce/show-carriers-prices.md)
- **The size follows the choices.** An answer can add to the product's length, width or height, or make it at least a
  certain size, by a number or by a calculation.
  → [Enter weight and size](../../admin-guide/commerce/show-carriers-prices.md#enter-weight-and-size)
- **The price a buyer chose holds when they order.**
  → [How a price comes about](../../customization/cbx_carriers_and_shipments.md#how-a-price-comes-about)
- **Seven states of a parcel**, from *Announced* to *Returned*, the same words for every carrier.
  → [What the states mean](../../admin-guide/orders/follow-the-parcels-of-an-order.md#what-the-states-mean)

**What sets it apart:**
- Weight and size come from the configuration, not from a product variant.
- Another carrier is one PHP class in the customization folder, for prices, status, labels and pick-ups.

**Platforms:** Joomla: built and tested · WordPress: ships, not verified · Magento 2: not used - checkout, orders and
shipping are Magento's own.

**Status:** Prices were asked from USPS, EasyPost and Sendcloud. Canada Post was tried with its test system only, which
answers with example prices. Labels were tried with EasyPost's test system. Labels through Sendcloud, booked pick-ups
and the status of a real parcel have not been proven with a live carrier yet: try them with your own account first.

---

## Prices of carriers in the checkout

This builds on the [delivery methods in the checkout](payments-and-commerce.md#delivery-methods-in-the-checkout), which
have to be switched on. Under **Commerce → Carriers** you add an account with its access data, try it with an address
and a weight, tick the services buyers may choose, and add a markup in percent or per order.

| Carrier | Ships from | Prices | Status of parcels | Labels and pick-ups |
|---|---|---|---|---|
| **USPS** | United States | yes, retail prices | yes | no |
| **Canada Post** | Canada | yes | yes | no |
| **EasyPost** | mostly the United States and Canada | yes | yes | yes, where the carrier offers it |
| **Sendcloud** | most of Europe | yes | only parcels with a label from there, or registered there | yes, where the carrier offers it |

There is no direct connection to other carriers, such as UPS, FedEx or DHL. A carrier that does not answer is left out,
and the others are shown. On a quote the same services are offered to the person who prices it.

- [Admin Guide: show the prices of your carriers](../../admin-guide/commerce/show-carriers-prices.md)
- [Admin Guide: set up shipping](../../admin-guide/commerce/set-up-shipping.md)

## Dispatch: pack, print, hand over

**Commerce → Dispatch** lists the orders that are paid or on account and still have something to ship, those that wait
longest first.

- **All at once:** tick the orders, print the pick list and the packing slips, and mark them as shipped.
- **Parcel by parcel:** CBX suggests the parcels from the products' sizes. Move items, scan them with a barcode scanner,
  or leave some for later.
- **Hand over:** packed parcels are grouped by carrier, with a list for the driver to sign.
- **Labels:** with an EasyPost or Sendcloud account you see the services and prices, buy the label and print it, for a
  label printer (10 × 15 cm) or on A4. A parcel that crosses a customs border asks for the customs details first. The
  carrier charges your account.
- **Pick-ups:** book one where the carrier offers it.

Dispatch is on after the update in stores that sell through Commerce. **Settings → Dispatch** switches it off, for
stores that ship outside CBX.

- [Admin Guide: pack and ship orders](../../admin-guide/orders/pack-and-ship.md)

## Partly shipped orders

An order has a new status, **Partly shipped**, while some of its pieces have left and others are still to come. The rest
stays on the Dispatch list. With the last parcel the order becomes **Shipped**; one the buyer picks up becomes
**Completed**. The API and the webhook `order.status_changed` know the new status (`partly_shipped`), so an ERP
connection with a fixed list of statuses has to learn it.

- [What reports and connections have to know](../../customization/cbx_services_breaking_changes.md#bc-order-lines)

## Parcels, their status and the e-mail

An order holds any number of parcels, each with its carrier and tracking number, entered by hand or made in Dispatch.

- **The status** is asked at once and then about every two hours, until the parcel has arrived or for 60 days at most.
  It needs an account with a carrier that tells it. Without one the customer sees the number, and a link to the
  carrier's page where there is one.
- **The customer** sees every parcel on the order's page: the step it is at, the day it should arrive and what happened
  so far. Sales partners see the same for their customers' orders.
- **The e-mail** says what is in the parcels, gives their tracking numbers and says what follows later. Dispatch sends
  one each time parcels of an order leave, not one per parcel.

- [Admin Guide: follow the parcels of an order](../../admin-guide/orders/follow-the-parcels-of-an-order.md)
- [Customer Guide: the e-mails about your order](../../customer-guide/your-order-emails.md)
- [`configbox:shipments:update`](../../technical/reference/cli/shipments-update.md), the hourly job

## For developers

A carrier module is found by its place in the customization folder and then stands in the list of carriers. Events change
what a carrier is asked, what buyers pay, how an order is packed and what happens when parcels leave. Screens, papers and
the e-mail are templates.

- [Carriers and shipments](../../customization/cbx_carriers_and_shipments.md) ·
  [Dispatch](../../customization/cbx_dispatch.md)

## Requirements and limits

- **Commerce** switched on. For carriers' prices also the delivery methods in the checkout, an account with the carrier,
  your store's address, and products with weight, length, width and height. While one of these is 0, the carrier gives no
  price and buyers see your own methods.
- **Labels are deleted** 90 days after their parcel left.
- **Pieces of different order lines** are not suggested together in one parcel for the price. A store can bring its own
  way of packing.
- **A carrier's price in another currency** needs an exchange rate in the store. Without one it is not shown.
- **No add-on is needed.** Reading or changing carrier accounts over the API needs *AI agents, procurement and API*, like
  the rest of the API.

---

*Next: [payments and commerce](payments-and-commerce.md) · [webhooks](webhooks.md) ·
[sales partners](sales-partners.md) · [back to Latest features](README.md)*
