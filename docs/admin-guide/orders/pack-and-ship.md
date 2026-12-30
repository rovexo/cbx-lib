---
sidebar_position: 10
sidebar_label: Pack and ship
description: See which orders have to go out, pack them, print pick lists, packing slips and labels, and hand them over.
---

# Pack and ship orders

> **Audience:** store admins, warehouse and back-office staff · **Scope:** Commerce → Dispatch · **Last reviewed:** 2026-12-26

**What this does** — **Dispatch** lists every order that is paid or on account and still has something to ship. You pack it,
print the papers, and mark it as shipped. The customer gets one e-mail about it.

You do not need an account with a carrier. If you have one that can make labels, you buy and print them here too.

## Before you start

- Enter the size and weight of your products, see
  [Enter weight and size](../commerce/show-carriers-prices.md#enter-weight-and-size). CBX then suggests how
  many parcels an order needs. Without sizes it suggests one parcel.
- For labels add an account with EasyPost or Sendcloud under **Commerce → Carriers**, see
  [Show the prices of your carriers](../commerce/show-carriers-prices.md).
- Text for the packing slip: **Settings → Dispatch → Text on the packing slip**.

## The quick way: everything at once

1. Open **Commerce → Dispatch**. The orders that wait longest are at the top.
2. Tick the orders and press **Print pick list** to fetch the goods, and **Print packing slips** for the parcels.
3. When the parcels are gone, tick the orders again and press **Mark as shipped**.

## Pack an order parcel by parcel

1. Click the order's number.
2. Check what is in each parcel. Change the pieces, or move an item to another parcel under **Other parcel**. With a barcode
   scanner, scan the items' SKU or configuration code into **Scan an item**: every scan ticks one piece.
3. Something is missing? Lower its pieces. It stays on the list and is shipped later.
4. Enter **Carrier** and **Tracking number** if you have them.
5. Press **Mark as shipped** if the parcels leave now, or **Mark as packed** if the carrier comes later.

The name or street is wrong? Open **Correct the address**. The country stays, because the tax was worked out with it.

## Hand over packed parcels

1. Open the tab **Packed**. The parcels are grouped by carrier.
2. Press **Print hand-over list** and let the driver sign it.
3. Tick what the carrier takes and press **Handed over**.

Pressed too early? Open the order and press **Not handed over yet** at the parcel. The e-mail is out by then.

## Buy labels

These parts show only while an active carrier account can make labels.

1. Tick orders and press **Get labels**, or open one order.
2. Look at the service and the price. What the buyer chose in the checkout is chosen here too, otherwise the cheapest.
3. Press **Buy the label for …**. The carrier charges the amount to your account with it. If the price has risen
   meanwhile, nothing is bought, and you see the new one.
4. Press **Print label**. In the carrier's account you choose between a label printer (10 × 15 cm) and A4.

A label you do not need: open the order and press **Cancel label**. The carrier decides about the refund.

A parcel that crosses a customs border needs the **Customs details** first: a tariff number and the country each item was
made in. CBX can remember them for the product. Ask your customs adviser for the right number.

With carriers that offer it, **Book a pick-up** on the tab **Packed** asks for a day and time and, where the carrier names one, shows the price
before you book.

## What happens next

- The order becomes **Partly shipped** while something is still to come, then **Shipped**. An order that is picked up becomes
  **Completed**.
- The customer's e-mail says what is in the parcels, their tracking numbers, and what follows.
- With an account that tells where parcels are, Dispatch also has the tabs **On the way** and **Needs attention**, and
  **Commerce → Orders** shows the state in the column **Shipments** (called **Delivery** when your checkout offers no delivery methods). See
  [Follow the parcels of an order](follow-the-parcels-of-an-order.md).

## Good to know

- Orders older than 90 days are not shown at first. The line below the list brings them up.
- An order that waits for its payment is not listed. Mark it as paid, and it is.
- You ship outside CBX? Switch **Settings → Dispatch** off, and the menu entry goes away.
