---
sidebar_position: 7.65
sidebar_label: Set up Saferpay
description: Take card payments with Saferpay (Worldline) on your own payment page (Saferpay Fields) or on Saferpay's payment page - what to copy from the Saferpay Backoffice, what to enter in CBX, how to test and how to go live.
---

# Set up Saferpay

> **Available from CBX 4.1.0.** CBX 4.0.x has Saferpay only for payments from AI agents and in the classic checkout.

> **Audience:** store admins, with access to your company's Saferpay Backoffice · **Scope:** Saferpay (Worldline) as a
> payment provider of Commerce · **Last reviewed:** 2026-12-24

**What this does** — By default the customer enters their card on your own payment page. The card number, expiry and
security code are Saferpay's fields (Saferpay Fields), each in a small frame of Saferpay's inside your page, so the card
never reaches your server. When the customer presses **Pay**, CBX starts the payment at Saferpay; where the bank asks for
its 3-D Secure check, the check opens in your page. CBX then authorizes the payment, takes the money and the order becomes
**Paid**. A declined card shows the reason on your page and stays for another try; **Back to the checkout** cancels, and
nothing is taken.

If you prefer, CBX sends the customer to Saferpay's payment page instead (see *Where customers enter their card* below):
they pay there - also with other methods your contract covers - and come back to your shop.

## Before you start

- **A Saferpay account** with an *eCommerce* terminal (the one for the Payment Page). For testing, a free test account:
  [test.saferpay.com](https://test.saferpay.com) - sign up there.
- **The currencies of your contracts.** A terminal takes the currencies its acquiring contracts cover, per card brand.
  Saferpay refuses a payment in any other currency.
- **Commerce switched on** in CBX, on Joomla or WordPress. On Magento, Magento's own checkout takes the payments.

## 1. Copy the account's details

In the Saferpay Backoffice note:

- the **Customer ID** - the first part of your account number (`123456` in `123456-12345678`);
- the **Terminal ID** - under **Settings**, **Terminals**: the eCommerce terminal, 8 digits.

Then create a user for CBX: **Settings**, **JSON API basic authentication**, **Create new**. Choose a password and note
it with the user name Saferpay shows (`API_…`). Saferpay shows the password only now.

For payments on your own page, create a **Fields access token**: **Settings**, **Saferpay Fields Access Tokens**, **Create
new**. Choose the eCommerce terminal and enter your shop's address as the *source URL* (e.g. `https://www.example.com`; a
pattern such as `https://*.example.com` covers several). Saferpay Fields work only on the pages under those addresses. The
token is meant for the browser and is not secret.

## 2. Enter them in CBX

In the back office open **Commerce**, **Payment methods**, add a method and choose **Saferpay** as its provider.

| In the Saferpay Backoffice | In CBX |
|---|---|
| - | **Offer Saferpay in the checkout**: *Yes* |
| Customer ID | **Customer ID** |
| Terminal ID | **Terminal ID** |
| JSON API user name | **JSON API user** |
| JSON API password | **JSON API password** (shown once; afterwards only its last digits) |
| Fields access token | **Fields access token** |
| - | **Where customers enter their card**: *On your payment page (Saferpay Fields)* |
| The currencies of your contracts | **Currencies**, e.g. `CHF, EUR` |

**Where customers enter their card** decides the page the customer pays on:

- *On your payment page (Saferpay Fields)* - the default. Card payments only; the fields take your shop's colours, light
  and dark. It needs the **Fields access token**; without it the payment cannot start and the error log says so.
- *On Saferpay's payment page* - the customer leaves your shop to pay and comes back; other payment methods of your
  contract are offered there too. A method set up before CBX had the choice and without a Fields access token stays on
  this until you change it.

Fill in **Currencies** with the currencies your contracts cover. Customers whose order is in another currency don't see
Saferpay in the checkout. Left empty, Saferpay is offered in every currency, and Saferpay may refuse the payment.

Tick **Test mode** for the test account's details: CBX then talks to test.saferpay.com.

*Offer Saferpay in the checkout: No* keeps Saferpay for AI agents only (they pay with Google Pay, see
[Let AI platforms check out](../ai-assistant/let-ai-platforms-check-out.md)). That is how a method from before this
setting stays until you change it.

## 3. Notifications

Nothing to register. Each payment tells Saferpay where to send its notification - your shop's payment-message address with
the payment's own key. On your own page Saferpay sends it after the bank's check. When the customer's connection breaks after paying, the notification still makes the order. Your
site must be reachable from the internet for it; a site on your own computer is not (see *Public address for payment
messages* in [Payment providers](./payment-providers.md)). Without the notification, CBX's daily tidying asks Saferpay
about open payments.

## 4. Test

Publish the method, put something in the cart in one of your currencies and pay:

| Card | What happens |
|---|---|
| 9010 0031 5000 0001 | Paid |
| 9010 0049 5000 0001 | The bank's check opens (Saferpay's 3-D Secure simulator, in your page or on Saferpay's): **Process** passes it |
| 9010 4031 5315 0003 | Declined: your page says so and stays for another try (on Saferpay's page, **Back to merchant** leads to the checkout) |

Any later expiry date and any code. **Back to the checkout** on your page, or the back arrow at the top of Saferpay's page,
cancels the payment. Saferpay's test page fills in a card of its own - replace it. The payment is in the Backoffice under **Transactions**; its *Order ID*
starts with `cbx-pay-`, the payment's number in CBX.

## 5. Go live

Enter the live account's details (its own JSON API user and a Fields access token of the live Backoffice), untick
**Test mode** and check **Currencies** against your live
contracts. Make one real payment and refund it in the Backoffice.

## When something doesn't work

- **Saferpay is missing in the checkout** - the order's currency is not in **Currencies**, or *Offer Saferpay in the
  checkout* says No.
- **"Saferpay is not available for orders in …"** - the order is in a currency that is not in **Currencies**. CBX
  refuses before anything is charged.
- **"The payment could not be started"** - the details are wrong, or they belong to the other environment (the test
  account's with *Test mode* off, or the other way round). The error log (System, Logs) says what Saferpay answered.
- **The bank's check on your page never ends** - its last page goes back to your shop's payment-message address inside
  the page's frame, and browsers allow that only to a public address. A site on your own computer needs the *Public
  address for payment messages* (see [Payment providers](./payment-providers.md)); a live shop has its own name.
- **The card fields stay empty on your page** - the shop's address is not among the Fields access token's source URLs,
  or the token belongs to the other environment (test or live). The browser's console names Saferpay's refusal.
- **Saferpay shows only some card brands, or answers NO_CONTRACT** - your terminal has no contract for that brand in the
  order's currency. Ask Worldline, or take the currency out of **Currencies**.
- **The customer paid, the order waits** - the notification did not reach your site. The order is made when the customer
  comes back, or by the daily tidying. Until then the money is only reserved on the card, not taken.
