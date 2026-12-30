---
sidebar_position: 5
sidebar_label: Set up shipping
description: Shippers, zones, and weight-band shipping methods — what the customer is offered and charged.
---

# Set up shipping

> **Audience:** store admins · **Scope:** the three lists in the Shipping section of Settings, and the delivery methods in the checkout · **Last reviewed:** 2026-12-26

**What this does** — Decides which delivery options a customer is offered and at what cost. The
model is simple and worth internalizing before filling forms:

> The customer's **country** selects the **zone** · the cart's **weight** selects the band ·
> every **shipping method** matching zone + band is offered, with its price and delivery time.

## Before you start

- Shippers, zones and shipping methods are lists inside **Settings** - there are no menu entries
  for them.

- Sketch your zones (e.g. *Domestic*, *EU*, *Rest of World*) and your price logic per zone
  (flat? weight brackets?).
- If prices depend on weight, make sure your answers carry **Weight** values — cart weight is
  the sum of the base weight and the selected answers, times the quantity of each product.

## Steps

1. Open **Settings** in the CBX menu and click the heading **Shipping**. The section holds three
   lists, one below the other; an entry opens in a dialog over Settings:

   ![The Shipping section of Settings with its three lists](./img/shipping-methods.webp)

2. **Shippers** — **Add** your carriers ("DHL", "UPS"). These are labels that group methods;
   beyond the **Title** and **Active** there is nothing to configure.
3. **Zones** — **Add** each zone, give it a **Name** and tick its member **Countries**. (A country
   can also be assigned to zones from its own form.)
4. **Shipping Methods** — one entry per offer the customer can pick:

   ![The shipping method form](./img/shipping-method-edit.webp)

   - **Title** per language — what checkout shows.
   - **Shipper** and **Zone** — who carries it, where it applies.
   - **Minimum / Maximum Weight** — the cart-weight band (kg) this method covers.
   - **Delivery Time** — a plain "5 days" style promise, shown to the customer.
   - **Price** and **Tax Class** — what it costs and how that cost is taxed.
   - **Note for the buyer** per language — one short line under the method's name in the checkout
     ("The driver unloads at the kerb.").
   - **This is a pick-up** — the buyer collects the order. Enter the **Pick-up address** and an
     **Opening note** ("Monday to Friday, 8 am to 4 pm").
   - **Active** on, **Save and Close**.

   For weight brackets, create several methods with the same title and adjoining bands
   (0–5 kg €10, 5–20 kg €25 …) — the cart weight picks the right one automatically.

## Let buyers choose the delivery method in the checkout

By default the checkout of a store that uses Commerce says "Delivery: Included" or "plus shipping" and
charges nothing for delivery. To have buyers choose a method and pay for it with the order:

1. Open **Settings**, section **Shipping**, and switch **Offer delivery methods in the checkout** on.
   The setting **Delivery costs in the checkout** (section **Legal texts and right of withdrawal**) is no
   longer shown from then on: it applies only while the switch is off.
2. Choose the **Method chosen at first**:
   - **The cheapest delivery** — the default.
   - **The first in my list** — the order of your shipping methods decides.
   - **None - the buyer must choose** — the checkout asks for a choice before the order can be placed.

   A pick-up is never chosen for the buyer, whatever you set here.
3. Choose what happens **When no method fits the address**:
   - **Offer a quote request and the contact link** — the default. The order cannot be placed online.
   - **Take the order and tell the cost later** — the buyer can order. The order has no delivery cost
     yet; you tell the buyer the cost before you ship.
4. Read **Ready to go?** under these settings. It is worked out each time the page opens:
   - "7 methods are active in 3 zones, covering 27 countries." — your active methods, the zones they
     belong to and the countries of those zones.
   - **Countries you sell to without a method** — click the row to see them. The countries you sell
     to are your active countries (Settings, **Countries**): a buyer can choose only those in the
     checkout. For each of them, add a zone with a method (**Add a zone**), or switch the country off.
     With more than ten countries a search box narrows the list.
   - "23 products have no weight and count as 0 kg." — **Show them** lists the products; each name
     opens the product. A cart of such products weighs 0 kg, so only methods whose weight band
     starts at 0 are offered for it. Enter a weight on the product or on its answers, or leave it
     for things that are not shipped, a service contract for example.
5. Write your page about delivery: **Settings**, section **Store information**, text **Delivery
   information** (costs, destinations, delivery times), in every language. The Delivery section
   links to it under the methods, and so does the order page. Without the text there is no link.

What the buyer sees:

- A section **Delivery** between the addresses and the payment. Before an address is entered it says
  "Enter your delivery address to see delivery options".
- The methods for the delivery country and the weight of the cart, each with its carrier, delivery
  time, your note and its price. A single method shows as a plain line.
- The chosen method in the order summary and in the total. When the address changes, the methods and
  the total are worked out again; if the chosen method is not offered for the new address, the section
  says so and names the method that takes its place.
- **Pick-up:** the delivery address is still asked for. The order says "Pick-up at" with your pick-up
  address and opening note.
- **No method for the country:** the order cannot be placed. The section offers "Request a quote
  instead" and a contact link.
- **No method for the country, and you take the order** ("Take the order and tell the cost later"):
  the section says "We work out the delivery to Switzerland after your order", the summary says
  "plus shipping" and the total reads "Total without delivery". The order page and the order
  e-mail say the same, and that the buyer learns the cost before you ship and can still cancel then.
- **Delivery information** — the link to your page about delivery, under the methods. It opens in a
  new tab, so the checkout stays as it is.

What you see: the method is a line of the order ("Delivery: Pallet freight, kerbside") with its own
net amount and tax. It is on the confirmation page, in the order mail, on the invoice, and in the box
**Delivery** on the order in the back office (method, carrier, ship to or pick-up at, weight, cost).

The list **Commerce → Orders** has a column **Delivery** and a filter by method (**Filters**), for
example to see everything that waits for pick-up. Two methods of the same name are told apart by their
zone in the filter.

An order you took without a method shows **Cost told later** in that column. Its box **Delivery** says
"None of your methods covers this address" and "Not in the order. Tell the buyer the delivery cost
before you ship." The order's total and its invoice are without delivery: agree the cost with the
buyer and charge it separately. There is no function that adds the delivery to a placed order.

Good to know:

- **Tax** on the delivery follows the order: the delivery country's rate, none where the order is
  free of VAT. A pick-up is taxed for your store's country.
- **Discounts** of a customer group or a sales partner, and the discount in percent on a quote, apply to the
  goods, not to the delivery.
- **Company buyers** in a group with net prices see the delivery net, with "plus VAT".
- **Quote requests** ask nothing about delivery. Add it when you price the quote: open the quote, and
  in the box **Delivery** choose one of your methods for the quote's address or **Another delivery,
  in my own words** with a net price. The buyer's checkout of the quote shows it fixed, marked
  "As quoted".
- There is no free-delivery threshold. For free delivery above an order value, add a method through
  the customization folder ([Delivery methods](../../customization/com_configbox_delivery_methods.md)).
- On Magento the checkout and its shipping are Magento's own; the switch has no effect there.

## Live prices of carriers

Instead of prices you keep yourself, or beside them, the checkout can ask your carriers what the parcels of a cart cost
to the buyer's address: [Show the prices of your carriers](show-carriers-prices.md). Where the parcels of an order
are: [Follow the parcels of an order](../orders/follow-the-parcels-of-an-order.md).

## What happens next

Checkout offers every active method whose zone contains the customer's country and whose band
contains the cart weight. The chosen method's price and delivery time land on the order (and in
the live overview earlier, if **Show delivery option** is on in **Settings**).

## Good to know

- **A customer sees no shipping options?** Their country is in no zone, or the cart weight falls
  outside every band — those are the only two causes. Make bands overlap-free but gapless (end
  one at 5, start the next at 5).
- **Digital or service products:** switch shipping off entirely with **Disable Shipping** in the
  Settings section **Checkout** — the whole step, address fields included, disappears.
- Weight itself can be computed per question/answer via a **weight calculation** — see
  [pricing](../pricing/where-prices-come-from.md); the same mechanism feeds the shipping weight.
- **External ID** is for integrations that map methods to an outside system; leave it empty
  otherwise.
