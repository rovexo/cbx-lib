---
sidebar_position: 7.2
sidebar_label: Set up Braintree
description: Take card payments with Braintree's Drop-in on your own payment page - what to copy from the Braintree Control Panel, what to enter in CBX, how to test and how to go live.
---

# Set up Braintree

> **Available from CBX 4.1.0.** CBX 4.0.x has Braintree only for payments from AI agents, not in the checkout.

> **Audience:** store admins, with access to your company's Braintree account · **Scope:** Braintree as a payment
> provider of Commerce · **Last reviewed:** 2026-12-23

**What this does** — Your customers pay by card without leaving your shop. The payment page shows Braintree's
Drop-in: the card's fields come from Braintree, so the card's data never reaches your store. Where the bank wants to be
sure it is the card's owner (3-D Secure), its check opens over the page. When the customer presses **Pay**, CBX charges the
card and the order becomes **Paid** at once.

## Before you start

- **A Braintree account.** A free sandbox account for testing: [sandbox.braintreegateway.com](https://sandbox.braintreegateway.com).
  The live account comes with your contract.
- **The right currency.** Each Braintree *merchant account* takes one currency. Braintree can only charge orders in a
  currency one of your merchant accounts takes - ask Braintree for one per currency you sell in.
- **Commerce switched on** in CBX, on Joomla or WordPress. On Magento, Magento's own checkout takes the payments.

## 1. Copy the keys

In the Braintree Control Panel open **Settings** (the gear), **API**. Under **API Keys** generate a key if there is none,
and click **View** under *Private Key*. Note the **Merchant ID**, the **Public Key** and the **Private Key**.

Under **Settings**, **Business**, **Merchant Accounts** you see your merchant accounts with their currency. If you sell
in one currency only, you need nothing from here.

## 2. Enter them in CBX

In the back office open **Commerce**, **Payment methods**, add a method and choose **Braintree** as its provider.

| In Braintree | In CBX |
|---|---|
| Merchant ID | **Merchant ID** |
| Public Key | **Public key** |
| Private Key | **Private key** (shown once; afterwards only its last digits) |
| A merchant account's ID (optional) | **Merchant account ID** |

Leave **Merchant account ID** empty: CBX then takes the merchant account in the order's currency, else your default
one. Fill it in only to force one account. Tick **Test mode** for the sandbox's keys.

## 3. Register the webhook

The settings show a **Webhook URL**. In the Control Panel open **Settings**, **Webhooks**, **Create new webhook**, paste
the address as *Destination URL* and tick **Transaction Settled**, **Transaction Settlement Declined** and the
**Dispute** notifications. Click **Check URL**: Braintree reports success when your site answers.

The webhook is a safety net: if the customer's connection breaks right after the charge, the order is still made when
Braintree reports the settled money. Without it, CBX's daily tidying asks Braintree about open payments.

## 4. Test

Publish the method, put something in the cart in a currency your sandbox account takes and pay:

| Card | What happens |
|---|---|
| 4111 1111 1111 1111 | Paid |
| 4000 1111 1111 1115 | Declined by the bank: the page says so, the customer tries again |
| 4000 0000 0000 1091 | The bank's check opens; the code **1234** passes it |

Any later expiry date and any code. The payment is in the Control Panel under **Transactions**; its *Order ID* starts
with `cbx-pay-`, the payment's number in CBX.

## 5. Go live

Enter the live account's keys, untick **Test mode** and register the webhook in the live Control Panel too. Make one real
payment and refund it in the Control Panel.

## When something doesn't work

- **"Card payment through Braintree is not available for orders in …"** - none of your merchant accounts takes the
  order's currency, or the account in **Merchant account ID** takes another one. CBX refuses before anything is charged.
- **"The payment could not be started"** - the keys are wrong, or they belong to the other environment (sandbox keys
  with *Test mode* off, or the other way round). The error log (System, Logs) says what Braintree answered.
- **Check URL fails** - Braintree must reach your site from the internet. A site on your own computer is not reachable;
  see *Public address for payment messages* in [Payment providers](./payment-providers.md).
