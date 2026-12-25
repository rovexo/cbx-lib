---
sidebar_position: 7.68
sidebar_label: Set up Square
description: Take card payments with Square's card form on your own payment page - what to copy from the Square Developer Console, what to enter in CBX, the webhook, how to test and how to go live.
---

# Set up Square

> **Available from CBX 4.1.0.** CBX 4.0.x has Square only in the classic checkout.

> **Audience:** store admins, with access to your company's Square account · **Scope:** Square as a payment provider of
> Commerce · **Last reviewed:** 2026-12-23

**What this does** — Your customers pay by card without leaving your shop. The payment page shows Square's card form:
its fields come from Square, so the card's data never reaches your store. Where the bank wants to be sure it is the
card's owner (3-D Secure), Square opens the bank's check over the page. When the customer presses **Pay**, CBX charges
the card and the order becomes **Paid** at once.

## Before you start

- **A Square account** and an application in the [Square Developer Console](https://developer.squareup.com/apps). Every
  application has a sandbox with test keys of its own; you need no second account for testing.
- **The right currency.** A Square *location* takes the currency of its country (a US location: US dollars). Square can
  only charge orders in that currency - an order in another currency is refused before anything is charged, and the
  customer chooses another way to pay.
- **Commerce switched on** in CBX, on Joomla or WordPress. On Magento, Magento's own checkout takes the payments.

## 1. Copy the keys

In the Developer Console open your application, **Credentials**. Switch between **Sandbox** and **Production** at the
top. Note the **Application ID** and the **Access token** of the environment you want.

Under **Locations** you see your locations with their ID. If you have one location, you need nothing from here.

## 2. Enter them in CBX

In the back office open **Commerce**, **Payment methods**, add a method and choose **Square** as its provider.

| In Square | In CBX |
|---|---|
| Application ID | **Application ID** |
| Access token | **Access token** (shown once; afterwards only its last characters) |
| A location's ID (optional) | **Location ID** |
| The webhook subscription's signature key (step 3) | **Webhook signature key** |

Leave **Location ID** empty: CBX then books payments to your first active location. Tick **Test mode** for the
sandbox's keys - the sandbox's application ID starts with `sandbox-`.

## 3. Subscribe the webhook

The settings show a **Webhook URL**. In the Developer Console open **Webhooks**, **Subscriptions**, **Add subscription**
(for the same environment), paste the address as *URL* exactly as shown and choose the events **payment.created** and
**payment.updated**. Save, open the subscription and copy its **Signature key** into **Webhook signature key** in CBX.

Square signs every notification over the address it sends it to: if the address in the subscription differs from the one
CBX shows by a single character, CBX refuses the notifications. If your site moves or you set a *Public address for
payment messages*, update the subscription.

The webhook is a safety net: if the customer's connection breaks right after the charge, the order is still made when
Square reports the payment. Without it, CBX's daily tidying asks Square about open payments.

## 4. Test

Publish the method, put something in the cart in your location's currency and pay:

| Card | What happens |
|---|---|
| 4111 1111 1111 1111 | Paid |
| 4000 0000 0000 0002 | Declined by the bank: the page says so, the customer tries again |
| 4310 0000 0020 1019 | The bank's check opens; the code **123456** passes it |

Any later expiry date, the code 111 and any postcode. The payment is in the sandbox's Square Dashboard (Developer
Console, **Sandbox test accounts**, **Open in Square Dashboard**) under **Transactions**; its reference ID starts with
`cbx-pay-`, the payment's number in CBX.

![The payment page with Square's card form](img/square-payment-page.webp)

## 5. Go live

Enter the production application ID and access token, untick **Test mode** and add the webhook subscription in
production too, with its own signature key. Make one real payment and refund it in the Square Dashboard.

## When something doesn't work

- **"Card payment through Square is not available for orders in …"** - your location takes another currency than the
  order's. CBX refuses before anything is charged.
- **"The payment could not be started"** - the access token is wrong, or it belongs to the other environment (sandbox
  keys with *Test mode* off, or the other way round), or the location ID is not one of the account's. The error log
  (System, Logs) says what Square answered.
- **The card form does not appear** - the application ID belongs to the other environment, or a script blocker stops
  Square's script (`web.squarecdn.com`).
- **Notifications are refused** - the log says *the signature does not match*: the subscription's address is not exactly
  the Webhook URL CBX shows, or the signature key belongs to another subscription.
