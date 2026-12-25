---
sidebar_position: 7.66
sidebar_label: Set up Authorize.net
description: Take card payments with Authorize.net on your own payment page (Accept.js) or on Authorize.net's payment form - what to copy from the Merchant Interface, what to enter in CBX, the webhook, how to test and how to go live.
---

# Set up Authorize.net

> **Available from CBX 4.1.0.** CBX 4.0.x has Authorize.net only for payments from AI agents and in the classic checkout.

> **Audience:** store admins, with access to your company's Authorize.net Merchant Interface · **Scope:** Authorize.net as a
> payment provider of Commerce · **Last reviewed:** 2026-12-24

**What this does** — By default the customer enters their card on your own payment page. When they press **Pay**,
Authorize.net's script (Accept.js) sends the card straight from the browser to Authorize.net and gives your shop a
one-time payment code in return; CBX charges that code and the order becomes **Paid**. The card never reaches your server.
A declined card shows the reason on your page and stays for another try; **Back to the checkout** cancels, and nothing is
taken.

If you prefer, CBX sends the customer to Authorize.net's payment form instead (Accept Hosted, see *Where customers enter
their card* below): they enter their card there, see Authorize.net's receipt and come back to their order. CBX never takes
the browser's word for it: it asks Authorize.net about the payment either way.

## Before you start

- **An Authorize.net account.** For testing, a free sandbox account: [developer.authorize.net](https://developer.authorize.net)
  (Sandbox account). The sandbox has its own Merchant Interface at sandbox.authorize.net.
- **Its currency.** An Authorize.net account takes exactly one currency, usually US dollars (Canadian dollars, pounds,
  euros or Australian dollars on accounts opened there). Orders in any other currency can't be paid with it.
- **Commerce switched on** in CBX, on Joomla or WordPress. On Magento, Magento's own checkout takes the payments.

## 1. Copy the keys

In the Merchant Interface open **Account**, **Settings**, **Security Settings**, **API Credentials & Keys**:

- the **API Login ID**;
- a **Transaction Key**: choose *New Transaction Key*. Authorize.net shows it only now.
- a **Signature Key**: choose *New Signature Key* on the same page. It signs the webhooks (step 3).
- the **Public Client Key**, for payments on your own page: **Account**, **Settings**, **Security Settings**, **Manage
  Public Client Key**; create one if there is none. It is meant for the browser and is not secret.

## 2. Enter them in CBX

In the back office open **Commerce**, **Payment methods**, add a method and choose **Authorize.net** as its provider.

| In the Merchant Interface | In CBX |
|---|---|
| - | **Offer Authorize.net in the checkout**: *Yes* |
| API Login ID | **API login ID** |
| Transaction Key | **Transaction key** (shown once; afterwards only its last digits) |
| Signature Key | **Signature key** (the same) |
| Public Client Key | **Public client key** |
| - | **Where customers enter their card**: *On your payment page (Accept.js)* |
| The account's currency | **Currency**, e.g. `USD` |

**Where customers enter their card** decides the page the customer pays on:

- *On your payment page (Accept.js)* - the default. The card fields (number, expiry, code and the billing postcode) are
  on your shop's payment page, in your shop's colours, light and dark. It needs the **Public client key**; without it the
  payment cannot start and the error log says so.
- *On Authorize.net's payment form* - the customer leaves your shop to pay and comes back. A method set up before CBX had
  the choice and without a public client key stays on this until you change it.

Customers whose order is in another currency than **Currency** don't see Authorize.net in the checkout. Left empty, CBX
asks Authorize.net for the account's currency when a payment starts and refuses others with a message.

Tick **Test mode** for the sandbox's keys: CBX then talks to the sandbox (apitest.authorize.net, test.authorize.net).

*Offer Authorize.net in the checkout: No* keeps Authorize.net for AI agents only (they pay with Google Pay, see
[Let AI platforms check out](../ai-assistant/let-ai-platforms-check-out.md)). That is how a method from before this
setting stays until you change it.

## 3. The webhook

Authorize.net tells your shop about a payment even when the customer closes the browser on the receipt. In the Merchant
Interface open **Account**, **Webhooks**, **Add Endpoint**:

- **Endpoint URL**: the **Webhook URL** shown under the settings in CBX, e.g.
  `https://www.example.com/cbx-api/commerce2payment/webhook.html`. Authorize.net takes no address with a `?` in it, so
  this one has none; CBX recognises Authorize.net's messages by their signature.
- **Events**: *authcapture.created*, *capture.created*, *void.created*, *refund.created*, *fraud.held*,
  *fraud.approved* and *fraud.declined* (all under *Payment events*).
- **Status**: Active.

CBX accepts a webhook only with a correct signature (the **Signature key**) and then asks Authorize.net about the
transaction itself. Your site must be reachable from the internet for it; a site on your own computer is not (see
*Public address for payment messages* in [Payment providers](./payment-providers.md)). Without webhooks, the customer's
answer to the payment on your page (or **Back to the shop** on Authorize.net's receipt) makes the order, and CBX's daily
tidying asks Authorize.net about payments nobody heard of.

## 4. Test

Publish the method, put something in the cart in the account's currency and pay:

| Card | Billing postcode | What happens |
|---|---|---|
| 4111 1111 1111 1111 | any, e.g. 98004 | Paid |
| 4111 1111 1111 1111 | 46282 | Declined: the page (or Authorize.net's form) says so and stays for another try |

Any later expiry date and any code. On your own page the billing postcode is the field below the card; it starts with the
order's billing postcode. The payment is in the Merchant Interface under **Transaction Search**,
**Unsettled Transactions**; its *Invoice Number* starts with `P`, followed by the payment's number in CBX.

## 5. Go live

Enter the production account's API Login ID, a new Transaction Key and Signature Key, its own Public Client Key, untick
**Test mode**, check
**Currency**, and add the webhook in the production Merchant Interface too. Make one real payment and void it in the
Merchant Interface.

## When something doesn't work

- **Authorize.net is missing in the checkout** - the order's currency is not **Currency**, or *Offer Authorize.net in
  the checkout* says No.
- **"Authorize.net is not available for orders in …"** - the order is in another currency than the account's. CBX refuses
  before anything is charged (Authorize.net would answer error 39).
- **"The payment could not be started"** on your own page - the **Public client key** is missing, or belongs to another
  account or environment than the API login ID. Accept.js refuses the key (error E_WC_21) and the page says the payment
  could not be started. The error log names the missing key.
- **"The payment could not be started"** - the keys are wrong, or they belong to the other environment (the sandbox's
  with *Test mode* off, or the other way round). The error log (System, Logs) says what Authorize.net answered.
- **The customer paid, the order waits** - the customer closed the window on the receipt and no webhook reached your
  site. Check the webhook's address and the **Signature key**; the Merchant Interface lists failed deliveries under
  **Webhooks**. The daily tidying makes the order in any case.
- **A payment is "held for review"** - Authorize.net's Fraud Detection Suite holds it. The order waits until you approve
  or decline it in the Merchant Interface; the *fraud.approved* webhook then makes it paid.
