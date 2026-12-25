---
sidebar_position: 7.67
sidebar_label: Set up PayU
description: Take card payments with PayU's fields on your payment page - what to copy from PayU's merchant panel, what to enter in CBX, notifications, how to test and how to go live.
---

# Set up PayU

> **Available from CBX 4.1.0.** CBX 4.0.x has PayU only for payments from AI agents and in the classic checkout.

> **Audience:** store admins, with access to your company's PayU merchant panel · **Scope:** PayU as a payment provider of
> Commerce · **Last reviewed:** 2026-12-23

**What this does** — On your payment page the customer enters their card in PayU's fields (PayU's Secure Form). The
fields are frames of PayU's: the card goes to PayU, never through your site. When the customer presses **Pay**, CBX makes
the order at PayU with the card. Where the bank wants the customer to confirm (3-D Secure), the bank's page opens in your
payment page instead of the form; afterwards the customer lands on their order, which is **Paid**. CBX never takes the
browser's word for it: it reads the order at PayU. A declined card leaves the form open for another try; **Back to
checkout** brings the customer back, and nothing is taken.

## Before you start

- **A PayU account.** For testing, a free sandbox account: [registration.sandbox.payu.com](https://registration.sandbox.payu.com).
  The sandbox has its own merchant panel at merch-prod.snd.payu.com.
- **Its currency.** A PayU point of sale (POS) takes one currency, e.g. Polish złoty or euros. Orders in any other
  currency can't be paid with it.
- **Commerce switched on** in CBX, on Joomla or WordPress. On Magento, Magento's own checkout takes the payments.

## 1. Copy the keys

In the merchant panel open **Online payments**, **My shops**, your shop, and its **POS** (point of sale). Under
*Configuration keys* you find:

- the **POS ID** (pos_id);
- the **Second key (MD5)**: it signs PayU's notifications;
- the **OAuth client_id** and **client_secret**.

The POS must be of the type *REST API (Checkout)*.

## 2. Enter them in CBX

In the back office open **Commerce**, **Payment methods**, add a method and choose **PayU** as its provider.

| In the merchant panel | In CBX |
|---|---|
| - | **Offer PayU in the checkout**: *Yes* |
| POS ID (pos_id) | **POS ID** |
| OAuth client_id | **Client ID** |
| OAuth client_secret | **Client secret** (shown once; afterwards only its last digits) |
| Second key (MD5) | **Second key (MD5)** (the same) |
| The POS's currency | **Currency**, e.g. `PLN` or `EUR` |

Customers whose order is in another currency than **Currency** don't see PayU in the checkout. Left empty, every order is
offered PayU, and PayU refuses a currency its POS does not take: the customer is told so and chooses another method.

Tick **Test mode** for the sandbox's keys: CBX then talks to the sandbox (secure.snd.payu.com).

*Offer PayU in the checkout: No* keeps PayU for AI agents only (they pay with Google Pay, see
[Let AI platforms check out](../ai-assistant/let-ai-platforms-check-out.md)). That is how a method from before this setting
stays until you change it.

## 3. Notifications

PayU tells your shop about a payment even when the customer closes the browser after paying. There is nothing to register
in the merchant panel: CBX gives PayU its address with every order. It needs the **Second key (MD5)**: CBX accepts a
notification only with PayU's signature, and then reads the order at PayU itself.

Your site must be reachable from the internet for it; a site on your own computer is not (see *Public address for payment
messages* in [Payment providers](./payment-providers.md)). Without notifications, the customer's way back makes the order,
and CBX's daily tidying asks PayU about payments nobody heard of.

**Automatic collection.** A POS normally takes the money as soon as the card is approved. If yours waits for you
(*automatic collection* off), CBX collects each payment itself once it has checked the amount.

## 4. Test

Publish the method, put something in the cart in the POS's currency and pay on your payment page. In test mode the page
shows the test cards:

| Card | Expiry, code | What happens |
|---|---|---|
| 4444 3333 2222 1111 | 12/29, 123 | Paid |
| 5000 1050 1812 6595 | 12/29, 123 | Declined: the form says so and stays for another try |
| 4245 7576 6634 9685 | 12/29, 123 | The bank asks: its test page offers *Challenge positive* (paid) and *Challenge negative* (declined) |

The order is in the merchant panel under **Transactions**; its *Order ID in shop* (extOrderId) starts with `cbx`, followed by
the payment's number in CBX.

## 5. Go live

Enter the production POS's POS ID, Client ID, Client secret and Second key, untick **Test mode** and check **Currency**.
Make one real payment and cancel or refund it in the merchant panel.

## When something doesn't work

- **PayU is missing in the checkout** - the order's currency is not **Currency**, or *Offer PayU in the checkout* says No.
- **"Card payment through PayU is not available for orders in …"** - the order is in another currency than the POS's.
- **"The payment could not be started"** - the Client ID or Client secret is wrong, or they belong to the other
  environment (the sandbox's with *Test mode* off, or the other way round). The error log (System, Logs) says what PayU
  answered.
- **The card fields don't appear** - the **POS ID** is wrong, or a browser extension blocks PayU's frames.
- **The customer paid, the order waits** - the customer closed the window and no notification reached your site. Check
  the **Second key** (a notification with a wrong signature is refused and PayU tries again later) and that your site can
  be reached from the internet. The daily tidying makes the order in any case.

For developers: the part `commerce2payment/tmpl/payu.php`, the script `configbox/payments/payusecureform` and the events
`onCbxPayuOrderRequest` and `onCbxPayuNotification` are described in
[Checkout and quotes](../../customization/storefront/checkout-and-quotes.md).
