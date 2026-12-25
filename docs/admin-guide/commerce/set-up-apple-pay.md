---
sidebar_position: 7.45
sidebar_label: Set up Apple Pay
description: Apple Pay as a payment method of its own in the Commerce checkout, charged through Stripe or Mollie - the keys, the webhook, Mollie's domain file, how to test, how to go live, and what to do when the button does not appear.
---

# Set up Apple Pay

> **Audience:** store admins · **Scope:** Apple Pay in the Commerce checkout, charged through Stripe or Mollie · **Last reviewed:** 2026-12-22

**What this does** — Your customers choose **Apple Pay** in the checkout, press Apple's button and confirm with Face ID,
Touch ID or their code. They type no card number and do not leave your shop.

![The payment page of the shop with Apple's button](./img/applepay-payment-page.webp)

**On Magento** this page does not apply: Magento's own checkout takes the payments.

This page is for stores with **Commerce** switched on.

## Which way fits you

Apple Pay hands over a card; it does not move money itself. A payment provider does that. You need an account there,
but **no Apple Developer account and no certificates**.

| You have | Do this |
|---|---|
| Stripe | Add **Apple Pay** as a payment method of its own, charged by Stripe. Or do nothing: Stripe's own card form shows Apple Pay by itself on devices that have it |
| Mollie | Tick **Apple Pay** in the settings of your Mollie entry, beside cards and the others. Or add it as a payment method of its own, charged by Mollie |
| Neither | Open an account at one of them: [Set up Stripe](./set-up-stripe.md) or [Set up Mollie](./set-up-mollie.md) |

A payment method of its own gives Apple Pay its own line in the checkout. That is the shorter way for customers who
know that they want it.

## What you need

- Your store reachable over **https**, under the address your customers use.
- With Stripe: the secret and the publishable key.
- With Mollie: the API key, Apple Pay switched on in the Mollie dashboard, and a file on your website (below).
- For a test: an iPhone, iPad or Mac with a card in the Wallet.

## With Stripe

1. In the CBX menu open **Settings**, section **Payment Methods**. Scroll to the list **Payment providers**, click
   **Add**, choose **Apple Pay** as **Provider** and save. The other fields appear after that.
2. Leave **Charged by** on **Stripe**.
3. Enter the **Secret key** and the **Publishable key**. Both are in Stripe under **Developers**, **API keys**. Take the
   test keys first (`sk_test_`, `pk_test_`).

   ![The settings of Apple Pay in CBX, charged by Stripe](./img/applepay-settings-stripe.webp)

4. Copy the **Webhook URL** from the form. In Stripe open **Developers**, **Webhooks**, add an endpoint with this address
   and the event `payment_intent.succeeded`, and paste its signing secret into **Webhook signing secret**. This is a second
   endpoint if you already have one for the payment method Stripe: each needs its own.
5. Set **Published** to **Yes** and save.

Your store makes its address known to Stripe for Apple Pay by itself, the first time a customer pays with it.

## With Mollie

1. In the Mollie dashboard switch **Apple Pay** on: **Settings**, **Online Payments**.
2. Download [Mollie's domain file](https://www.mollie.com/.well-known/apple-developer-merchantid-domain-association). It has
   no file extension; keep it that way.
3. Put it into the folder `.well-known` in the root of your website, so that it opens at
   `https://your-shop.com/.well-known/apple-developer-merchantid-domain-association`. Ask your hosting company if you do not
   see how. If the address leads to a "not found" page of your shop, the file is in the wrong place.
4. In your store do one of these:
   - open your **Mollie** entry and tick **Apple Pay** under **Offer these payment methods**, or
   - add **Apple Pay** as **Provider**, choose **Mollie** at **Charged by** and enter the **API key**.

   ![The settings of Apple Pay in CBX, charged by Mollie](./img/applepay-settings-mollie.webp)

5. Save. There is no webhook to set up.

## Test it

With test keys no money moves, but Apple's sheet still wants a **real card in your Wallet**. It is not charged. The test card
numbers of Stripe and Mollie cannot be added to a Wallet.

1. Open your shop in Safari on a device with a card in the Wallet, put something in the cart and pay with Apple Pay.
2. Confirm in Apple's sheet. You see the finished order, marked as paid.
3. Do it again and close the sheet instead. You stay on the payment page and can press the button again.

**Mollie opens Apple Pay with a live key only.** To try it with a `test_` key, also enter your live key into **Live API key for
testing Apple Pay**. It only opens the sheet; the payment uses the test key. Take it out again when you go live.

## Go live

1. Replace the keys with the live ones and set **Test mode** to **No**. With Stripe, create the webhook endpoint in live mode,
   too, and enter its signing secret.
2. Buy something small and refund it in the dashboard of Stripe or Mollie.

## Where customers can use it

On iPhones, iPads and Macs in Safari. In other browsers on a computer Apple shows a code that the customer scans with an
iPhone (iOS 18 or later). Where Apple Pay does not work at all, the payment page says so and leads back to the checkout, where
the customer chooses something else. No order is placed.

![Apple Pay as a payment method of its own in the checkout](./img/applepay-checkout.webp)

## When something does not work

| What you see | Why, and what to do |
|---|---|
| "Apple Pay is not available here", on a device that has it | With Stripe: the address of your shop is not active for Apple Pay. In Stripe look under **Settings**, **Payment method domains**; your store's log says why Stripe refused. Also check that the publishable key belongs to the secret key. An ad blocker can stop the button, too |
| On a computer, Apple's window stays empty and then says that the time ran out | The window is cut off from your shop. CBX sends the payment page with the header `Cross-Origin-Opener-Policy: same-origin-allow-popups`; a server or a service such as CloudFlare that replaces it with `same-origin` breaks it. Give this to whoever runs your server |
| Apple Pay is not in the choice of Mollie's methods | Is it ticked in your store, and switched on at Mollie for this profile? Customers without Apple Pay on their device never see it there |
| Apple's sheet opens and closes at once, with Mollie | Mollie did not vouch for your shop. Usually the domain file does not open at its address, or the key is a `test_` key and there is no live key beside it |
| The order stays unpaid although Stripe has the money | The webhook is missing or has the wrong signing secret. Look at the endpoint in Stripe. It must be the one with Apple Pay's address. CBX also asks about open payments by itself, every 15 minutes once the [Check on open payments](../getting-started/schedule-the-recurring-scripts.md#check-on-open-payments) script runs |
| "The card was declined." | The customer's bank said no. No money was taken; the customer can press the button again with another card, or choose another way to pay |

## Questions and answers

**Can I change between Stripe and Mollie?** Yes, at any time. The keys of both stay stored. A payment that a customer has
already begun ends at the provider it began with.

**Does Apple charge anything?** No. You pay your provider's normal card fees.

**Do I get the customer's card number?** No. Neither your store nor the customer's browser page sees it.

**Refunds?** In the dashboard of Stripe or Mollie, as for cards.

## Reference

**Settings of the provider Apple Pay:** `processor` (`stripe` or `mollie`), `secret_key`, `publishable_key`, `webhook_secret`
(Stripe), `api_key`, `applepay_session_key` (Mollie).

**For developers:** change the button, the payment request or the page, or add another processor:
`docs/customization/storefront/checkout-and-quotes.md` and `docs/customization/com_configbox_events_and_observers.md`
(`onCbxApplepayIntentRequest`).
