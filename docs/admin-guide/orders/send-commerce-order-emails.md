---
sidebar_position: 4
sidebar_label: Order e-mails with Commerce
description: The e-mails a Commerce store sends about each order - to the customer and to you - switching them, your own texts, and Send again.
---

# Order e-mails with Commerce

> **Audience:** store admins · **Scope:** Settings → Order e-mails, and the e-mails on an order's page · **Last reviewed:** 2026-12-18

**What this does** — With Commerce switched on, your store tells your customers and you about every order by
itself. Nothing needs setting up: the e-mails are on from the start, in each customer's language. You can switch
each one off and write your own subject and text.

> **On Magento** this page does not apply: orders are Magento orders and Magento mails them, so Settings shows no
> **Order e-mails**. See [the Magento guide](../../platform/magento2/com_configbox_magento2_platform_guide.md#order-e-mails-on-magento)
> for what Magento sends and when.

## The e-mails

| E-mail | Goes to | When |
|---|---|---|
| **Order received** | the customer | as soon as the order exists - also when it is paid by invoice, on account or by bank transfer. It says what happens next and, when the payment is still open, how to pay. When the payment came with the order, it says so: then this is the only e-mail. |
| **Payment received** | the customer | when the payment arrives later - from the provider, or when you mark the order as paid |
| **Order shipped** | the customer | when you set the order to Shipped, or mark its parcels as shipped in [Dispatch](pack-and-ship.md) and leave the e-mail to the customer switched on. If only a part leaves, the e-mail says that a part of the order is on its way and what follows; every further part gets its own. Setting the order to Partly shipped by hand sends nothing. You can also send it when you [add a tracking number](follow-the-parcels-of-an-order.md). It names the carrier and the tracking number if you entered them. For DHL, UPS, DPD, GLS, FedEx and Austrian Post the number links to the carrier's tracking page |
| **Order cancelled** | the customer | when you set the order to Cancelled |
| **New order** | you | with every order - the subject starts with the order number |
| **Payment received** | you | when a payment arrives later |

Your e-mails go to **Email Sales** in [Store information](../settings/keep-store-information-current.md).

Each customer e-mail shows the order number, date and total at the top, a **View your order** button, then the
products with their choices, the totals, both addresses and the payment. **Order received** carries the order
confirmation as a PDF when the customer's group has **Quote PDF attachment in notification** switched on (in
[Customer groups](../commerce/set-up-customer-groups.md)).

**Who gets the customer's e-mails** — the person who placed the order:

- a sales partner's employee ordering for their customer gets them; that customer gets nothing from you;
- somebody whose order a colleague approved gets them once the approval made the order - the e-mail names who
  approved it;
- for an order an AI assistant placed, the owner of the account;
- for an order you or your staff placed for a customer, the customer;
- an order from a purchasing system (PunchOut) sends no customer e-mail - you still get yours.

An order that waits for its online payment sends nothing yet. Its e-mail comes the moment the payment goes through.

## Switch an e-mail off, or write your own text

1. Open **Settings**, section **Checkout and payments**, group **Order e-mails**.
2. Switch off the e-mails you do not want.
3. To change one, press **Change the text** under it. There is a subject and a text for each language. Left
   empty, the built-in one is sent. **Show the built-in text** puts it into the empty fields, so you can start
   from it. You can use `{order_number}`, `{name}`, `{customer}`, `{total}`
   and `{shop_name}`.
4. **Save**.

Your text replaces the sentence under the heading; the order's products, totals, addresses and payment always follow.

## See what was sent, and send again

An order's page in **Commerce → Orders** shows **E-mails about this order**: each e-mail, whether and when it went
out and to whom. **Send again** sends it once more as it is written now - for a customer who did not get it, or after
you corrected the address. It also works for an e-mail you switched off. **Send now** sends one that has not gone out
yet.

## Good to know

- **Each e-mail goes once.** A payment that is reported twice, or a provider that repeats its message, sends nothing
  more.
- **A failed e-mail never holds up the order.** The order's page says "Could not be sent"; check the site's mail
  settings, then press Send again.
- **Orders from before the update** get no e-mails afterwards.
- **The classic Notifications** ([Set up the order emails](set-up-order-emails.md)) are for stores without Commerce;
  Commerce orders do not use them.
- **Accounts the shop makes** for a customer get an e-mail with a link to choose their password. No e-mail ever
  contains a password.
