---
sidebar_position: 9
sidebar_label: Follow the parcels
description: Enter the tracking numbers of an order, see where every parcel is, and what the customer and the sales partner see of it.
---

# Follow the parcels of an order

> **Audience:** store admins, back-office staff · **Scope:** the card Shipments on an order in Commerce → Orders · **Last reviewed:** 2026-12-26

**What this does** — You enter the tracking number of each parcel. ConfigBox asks the carriers where the parcels are and
shows it to you, the customer and the sales partner, whichever carriers you use.

## Before you start

- For the status of a parcel you need an account with its carrier under **Commerce → Carriers**, see
  [Show the prices of your carriers](../commerce/show-carriers-prices.md). The list says under **Shipment status**
  whether it can tell it.
- Without an account you can enter the number all the same. The customer then sees the number, and the link to the
  carrier's own page where there is one.
- Sendcloud and EasyPost know parcels of many carriers. Sendcloud tells the status only of parcels whose label was made there, or
  that are registered there.

## Steps

1. Open the order under **Commerce → Orders**. The card **Shipments** is below the order and its
   form.
2. Under **Add a shipment** choose the **Carrier** or type its name, enter the **Tracking number**, and press **Add**.
   One entry per parcel.
3. **Tell the customer by e-mail** sends the e-mail "on its way" with all tracking numbers of the order. For several
   parcels, leave it ticked at the last one only.
4. The status is asked at once and then about every two hours. **Update now** asks straight away.
5. Click a carrier's name to see every step of that parcel. A parcel that needs attention is open already.
6. Entered the wrong number? **Remove** takes the parcel off the order.

## What happens next

- **The customer** sees a card with every parcel on the order's page: the step it is at, the day it should arrive, and
  all events. The list of orders shows the state of the whole order.
- **The sales partner** sees the same for the orders of their customers.
- When all parcels have arrived or gone back, ConfigBox stops asking. It also stops 60 days after a parcel was entered.

## What the states mean

| State | What it means |
|---|---|
| **Announced** | The carrier knows of the parcel and does not have it yet |
| **On its way** | The carrier has it |
| **Out for delivery** | It arrives today |
| **Ready for pick-up** | It waits for the customer at a shop or a locker |
| **Delivered** | It has arrived |
| **Needs attention** | Refused, damaged, lost or held: ask the carrier |
| **Returned** | It is on its way back to you, or is back |

## Good to know

- The order's own fields **Carrier** and **Tracking number** still work. They are the first shipment of the card.
- Entering a shipment here does not change the order's **Status**. [Dispatch](pack-and-ship.md) does: it packs the order,
  sends the e-mail and sets the status.
- The regular check runs with the store's scheduled jobs. Without them, statuses are also brought up to date while people use the shop, only
  less often.
