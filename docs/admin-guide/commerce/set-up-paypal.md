---
sidebar_position: 7.2
sidebar_label: Set up PayPal
description: PayPal in the Commerce checkout, step by step - PayPal's button and card fields in your shop, the API app, card payments, test purchases, the webhook, going live and what to do when something does not work.
---

# Set up PayPal

> **Audience:** store admins · **Scope:** PayPal in the Commerce checkout, and everything to set up at PayPal for it · **Last reviewed:** 2026-12-20

**What this does** — Your customers pay with their PayPal account or by card, without leaving your
shop. The money goes straight to your PayPal account.

**On Magento** this page does not apply: Magento's own checkout takes the payments. Use a PayPal extension for Magento.

![PayPal's button and card fields on the shop's payment page](./img/paypal-payment-page.webp)

Plan about half an hour. Steps 1 to 5 use PayPal's test world, where no real money moves. You go live in
step 9.

This page is for stores with **Commerce** switched on. In the classic checkout PayPal is a
[payment method](./set-up-payment-methods.md) with the same client ID and secret: steps 1 to 4 apply
there too.

**Already set up, and something is wrong?** Go to [When something does not work](#when-something-does-not-work).

## What you need

| | For testing | For real payments |
|---|---|---|
| PayPal account | Any PayPal login. PayPal gives you a sandbox with a test shop and a test customer | A **Business** account that PayPal has verified |
| API app at PayPal | Under **Sandbox** | Under **Live** |
| Client ID and secret | The sandbox app's | The live app's |
| Your store | Reachable for your own browser | Reachable over **https**, with a valid certificate |

**PayPal uses several logins, and mixing them up is the most common stumbling block:**

- **developer.paypal.com** — your normal PayPal login. Here you make the API apps and the test accounts.
- **www.sandbox.paypal.com** — the test world. Only the made-up sandbox accounts work here, never your
  normal login.
- **www.paypal.com** — your real account, with the real money.

You need the **client ID** and the **secret** of a REST API app. The older *API username, password and
signature* (NVP/SOAP) do not work here, and neither does the email address and password of an account.

## How your customers pay

| Way to pay | What happens |
|---|---|
| **PayPal** | The customer presses PayPal's yellow button. A small window of PayPal opens over your page. There the customer signs in and confirms. The login is always in PayPal's own window: PayPal does not allow it anywhere else |
| **Pay Later** | A second PayPal button. It shows by itself where PayPal offers it, depending on the country, the amount and your account |
| **Card** | The customer types the card into your payment page. If the bank wants a confirmation (3-D Secure), it opens over the page |

For the card fields in your shop's look, switch on card payments at PayPal: see
[step 2](#2-switch-on-card-payments). If you would rather
send customers to PayPal's website, choose **On PayPal's page** under **Where customers pay** in step 3.

## 1. Get the test credentials

1. Open [developer.paypal.com](https://developer.paypal.com), choose **Log in to Dashboard** and sign in with
   your normal PayPal account.
2. Switch the toggle at the top left to **Sandbox** and open **Apps & Credentials**.
3. Use the **Default Application** in the list **REST API apps**. Or choose **Create App**: enter an **App Name**
   you will recognize, leave the type on **Merchant** and choose a **Sandbox Account**. This is the business
   account that plays your shop, so choose one from your own country.
4. Open the app. Under **API credentials** copy the **Client ID** and **Secret key 1**, each with the copy
   button beside it.
5. Further down, **Sandbox account info** shows which sandbox account the app belongs to. The money of your test
   payments arrives there.

![The API credentials of an app at PayPal](./img/paypal-api-credentials.webp)

Treat the secret like a password. Don't send it by email or chat.

## 2. Switch on card payments

Skip this step if you only want the PayPal button, or if another provider takes your cards.

1. Stay on the page of your app and scroll down to **Features**.
2. Under **Payment methods** tick **Expanded checkout**. PayPal then ticks **Advanced Credit and Debit Card
   Payments** by itself.
3. Click **Save Changes** at the bottom.

![Expanded checkout, ticked in the features of the app](./img/paypal-expanded-checkout.webp)

PayPal offers this in 37 countries, among them every EU country but Croatia, the UK, Norway, the US, Canada,
Mexico, Australia and Japan, but not Switzerland. PayPal decides when your account gets it, in the test world, too: the tick alone does not always
bring the card fields at once. For real payments PayPal checks your business first: see
[step 8](#8-prepare-your-real-paypal-account).

**How to tell:** your payment page shows fields for card number, expiry date and security code. As long as you see
the black button described below instead, PayPal has not enabled card payments for the account yet. You can carry
on with the other steps; the fields appear by themselves later.

Without it, customers can still pay by card where PayPal offers it, but in PayPal's look: a black button
**Debit or Credit Card** opens PayPal's own form on your payment page. It asks for the billing address, phone
number and email once more. With the card fields the customer only enters the card.

![Without step 2: PayPal's own card form on the payment page](./img/paypal-own-card-form.webp)

## 3. Add PayPal to your store

1. Open **Settings** in the CBX menu, section **Payment Methods**, and there the list **Payment providers**.
2. Click **Add**, choose **PayPal** as the **Provider** and save once: PayPal's own fields appear after that.
   If PayPal is in the list already, open it.
3. Fill in the form:

   | Field | What to enter |
   |---|---|
   | **Title** | The name customers read in the checkout, in every language. "PayPal" is the name they look for |
   | **Offer PayPal in the checkout** | **Yes**. With **No, AI agents only** customers never see PayPal |
   | **Where customers pay** | **In your shop**: PayPal's button and card fields on your payment page. **On PayPal's page**: your customers are sent to PayPal's website and come back |
   | **Take cards in your shop, too** | **Yes** shows the card fields, once step 2 is done. **No** if another provider takes your cards |
   | **Client ID**, **Client secret** | From step 1 |
   | **Test mode** | On, for now |
   | **Merchant ID**, **Card network agent tokens**, **Google Pay for AI agents** | Leave them as they are. They are only for [payments from AI agents](./payment-providers.md#payments-from-ai-agents) |

4. Set **Published** to **Yes** and save.

![PayPal's settings in the store](./img/paypal-settings.webp)

Once saved, the secret is stored encrypted and never shown again.

> **PayPal was in your list already, for AI agents?** Then it stays out of the checkout until you change
> **Offer PayPal in the checkout** to **Yes**. Change its title too: it may still say "PayPal (AI agents)".

## 4. Find your test customer

1. On developer.paypal.com open **Testing Tools > Sandbox Accounts**. PayPal made two accounts for you: a
   **business** account (your shop) and a **personal** account (your customer).
2. Click the **personal** account. Under **Login Info** you find its **Email** and **Password**, each with a
   copy button. **Change password** sets a new one.

![The test shop and the test customer at PayPal](./img/paypal-sandbox-accounts.webp)

To test with a customer from another country, choose **Create account** there, then the type
**Personal** and the country.

## 5. Make test purchases

In PayPal's test world no money moves, but the order counts as paid. **So test before the shop opens, or at a quiet
time, and don't deliver test orders.**

**With PayPal:**

1. Open your store in a private browser window, put something in the cart and go to the checkout.
2. Choose **PayPal** and click the **Pay** button. The payment page opens.

   ![PayPal chosen in the checkout](./img/paypal-checkout.webp)

3. Press the yellow **PayPal** button. PayPal's window opens.
4. Sign in with the **personal** sandbox account from step 4 and confirm. The window closes.
5. You see the finished order. It is marked as paid.
6. Sign in to [www.sandbox.paypal.com](https://www.sandbox.paypal.com) with the **business** sandbox
   account: the payment is there, too.

**By card**, if your payment page shows the card fields: use PayPal's test card **4012 8888 8888 1881**, any date in the future and any
three digits as the security code. More test cards, also for other brands, are on developer.paypal.com under
**Testing Tools**. Real cards do not work in test mode, and test cards do not work with real payments.

**Then try what customers do when things go differently:**

- **Close PayPal's window.** You are still on the payment page and can pay again.
- **Click "Back to checkout".** The checkout says that you cancelled the payment and that no money was taken.
  The cart is still there, and you can choose another method.
- **Pay again** after that. There is one order, not two.

![The checkout after a cancelled payment](./img/paypal-cancelled.webp)

## 6. Add the webhook

PayPal only takes the customer's confirmation. Your store then collects the money, a moment later. If the
browser closes or the connection breaks in exactly that moment, only PayPal knows of the confirmation. The
webhook is PayPal's message to your store about it, and your store then collects the money and places the order.

**Without the webhook such an order is not placed, and no money is taken.** The store works without it, but
you lose the orders of those customers. So add it.

1. In your store open the PayPal entry under **Payment providers** and copy the **Webhook URL** below its
   settings.
2. On developer.paypal.com open **Apps & Credentials**, choose **Sandbox** or **Live**, and open your app.
   Scroll down to **Sandbox Webhooks** or **Live Webhooks** and click **Add Webhook**.
3. Paste the address into **Webhook URL**. It has to start with `https://`, and PayPal only calls addresses on
   the standard port 443.

   ![The store's address in PayPal's window for a new webhook](./img/paypal-webhook-url.webp)

4. Under **Event types** click the arrow of a group to unfold it, and tick these five events. The list is long and
   sorted by name:

   | Group | Event | Why |
   |---|---|---|
   | **Checkout** | **Checkout order approved** | The customer confirmed. **The important one** |
   | **Payments & Payouts** | **Payment capture completed** | Money that PayPal held back has arrived |
   | **Payments & Payouts** | **Payment capture pending** | PayPal holds the money back for now |
   | **Payments & Payouts** | **Payment capture declined** and **Payment capture denied** | PayPal refused the payment after all |

   ![The five events, ticked](./img/paypal-webhook-events.webp)

5. Save.

There is no webhook ID or webhook secret to copy into your store. The store believes nothing in the message
itself: it takes it as a hint and asks PayPal what really happened.

**To check it:** set **Where customers pay** to **On PayPal's page** for a moment. Buy something in the sandbox,
confirm at PayPal and close the tab at once. The order should be in your store as paid a moment later. Then set
**Where customers pay** back. A store on your own computer, or behind a password, cannot be
reached by PayPal, so there this check does not work.

## 7. Schedule the check on open payments

**Needed when you take cards in your shop.** A customer types their card into PayPal's fields on your payment
page; PayPal checks the card and then waits for your store to take the money. If the browser closes in exactly
that moment, PayPal tells nobody: there is no webhook for it. Your store's job **Check on open payments** finds
such a payment and takes the money, with the same checks as the payment page. The order is then placed, at most
about 45 minutes later.

**Without the job such a payment is never charged.** The customer believes they paid, and there is no order.

- **Joomla:** add the job to your server's scheduler (cron). The setup assistant's step **Scheduled jobs** shows
  the line already filled in for your site.
- **WordPress:** nothing to add while WP-Cron runs.
- The dashboard warns when the job does not run. How to set it up, also for a server without WP-Cron:
  [Schedule the recurring scripts](../getting-started/schedule-the-recurring-scripts.md#check-on-open-payments).

The job also settles payments PayPal held back and released later, when their webhook did not arrive.

## 8. Prepare your real PayPal account

Sign in at [www.paypal.com](https://www.paypal.com) with your business account.

- **Verification.** PayPal gives live credentials to verified accounts only. Finish everything PayPal asks
  for: email address, bank account, proof of the business.
- **Currencies.** If you sell in a currency that your account does not hold, PayPal keeps such payments
  **pending** until you accept each one by hand. To avoid that, open **Account Settings**, then
  **Payment preferences**, then **Update** next to **Block payments**, and choose there how to treat payments
  in a currency you don't hold. Or add the currency to your account.
- **The name customers see.** PayPal shows the business name of your account in its window. Check that your
  customers know it.
- **Card payments.** PayPal has to approve your business for them. On developer.paypal.com switch to **Live**,
  open your app and look for **Expanded checkout** under **Features**: PayPal leads you from there through its
  questions about your business. Until it is approved, customers do not see the card fields. Card payments have
  their own fees, so look them up at PayPal first.

## 9. Go live

1. On developer.paypal.com open **Apps & Credentials** and switch the toggle to **Live**. Create an app there.
   **The sandbox app does not work for real payments**; live has its own client ID and its own secret.
2. In your store open the PayPal entry under **Payment providers**. Enter the **live** client ID, click
   **Replace** at the secret and enter the **live** secret.
3. Switch **Test mode** off and save. Change all three together: live credentials fail in test mode, and test
   credentials fail in live mode.
4. Add the webhook again, this time to the **live** app (step 6). The check on open payments (step 7) needs nothing new.
5. If you take cards, check that **Expanded checkout** is on in the **live** app, too.
6. Buy something small with a real PayPal account, and refund it. Use another PayPal account than your
   business account: you cannot pay yourself.

## How a payment goes

| What happens | What the customer sees | The order |
|---|---|---|
| Confirmed | The finished order | Placed and paid |
| PayPal's window closed, or the bank's check closed | Still the payment page | Not placed. The customer can pay again right there |
| "Back to checkout" clicked, or cancelled on PayPal's page | The checkout, with "You cancelled the payment." | Not placed. The cart is kept |
| PayPal or the bank refuses the payment | A note that no money was taken | Not placed. The customer can try again, use another card or choose another method |
| The bank cannot confirm that the card belongs to the customer (3-D Secure) | The same note | Not placed, and the card is not charged |
| The order's total changed after the customer confirmed | The checkout, with a note that no money was taken | Not placed. The customer can pay the new total |
| PayPal holds the money back | A page that says the payment is being processed | Placed as soon as PayPal releases the money |
| Confirmed with a PayPal account, then the browser closes | Nothing more | Placed through the webhook |
| Card details sent, then the browser closes before the page finishes | Nothing more | Placed by the [check on open payments](#7-schedule-the-check-on-open-payments), within about 45 minutes. PayPal sends no message for this, so the webhook cannot help. Without the check: not placed, and the card is not charged |

Every attempt is recorded with the order. The transaction number in your store is the one you find in your
PayPal account.

## Card data and PCI DSS

PCI DSS is the card industry's security standard. Every shop that takes cards answers a questionnaire about it.

Each card field on your payment page is a small frame that comes from PayPal. The card number goes from the
customer's browser straight to PayPal. Your store never receives, sees or stores it. That keeps your part
small: shops that use a provider's own fields normally fill in the **shortest questionnaire, SAQ A**. Which one
applies to you is decided by PayPal or your bank, so ask them if they want proof.

What stays your job: use https on the whole site, keep your site and its extensions up to date, and put only
scripts you trust on it. With the PayPal button alone, or with **On PayPal's page**, no card is typed into your
shop at all.

## Refunds

Make refunds in your PayPal account: open **Activity**, choose the payment and then the refund. PayPal allows
this for 180 days after the payment, in full or in part. PayPal keeps the fees of the original payment.

The store does not learn about a refund from PayPal. Update the order in your store yourself.

## Currencies

PayPal takes these currencies: AUD, BRL, CAD, CHF, CNY, CZK, DKK, EUR, GBP, HKD, HUF, ILS, JPY, MXN, MYR, NOK,
NZD, PHP, PLN, RUB, SEK, SGD, THB, TWD and USD. Payments in any other currency fail.

- **HUF, JPY and TWD** have no decimals at PayPal. Your store rounds the amount for PayPal.
- **BRL, CNY and MYR** are for PayPal accounts in that country only.

## When something does not work

| What you see | Why, and what to do |
|---|---|
| PayPal is not in the checkout | Check the entry: is **Published** on **Yes**, is **Offer PayPal in the checkout** on **Yes**, are client ID and secret filled in? |
| "We couldn't start the payment" | Mostly the credentials. Test mode needs the **Sandbox** app's, live the **Live** app's. Copy both again, without spaces, and save. Otherwise check that PayPal takes your currency |
| The payment page shows a black button **Debit or Credit Card** instead of the card fields, or no cards at all | Look at step 2: **Expanded checkout** has to be on for the app whose client ID you use, and for real payments PayPal has to approve your business. Check **Take cards in your shop, too** as well. If all that is right, PayPal has not enabled card payments for your account yet: ask PayPal's support. Until then customers pay with the black button |
| No PayPal button, only "We couldn't start the payment" on the payment page | PayPal's script did not load. A wrong client ID is the usual reason. Otherwise an ad blocker, or a security setting of your site (Content Security Policy) that does not allow `www.paypal.com` and `*.paypal.com` |
| PayPal's window does not open | The browser blocks pop-ups. Allow them for your shop. In the browsers inside apps such as Instagram or Facebook, open the shop in the normal browser |
| A test card is refused | Use PayPal's test cards, with **Test mode** on |
| Real customers' cards are refused | The customer's bank or PayPal says no, your store only passes it on. The customer tries another card or pays with PayPal. Your PayPal account shows the reason |
| PayPal's window does not accept your login | In test mode only the **personal sandbox account** works, not your normal PayPal account. Sign out of PayPal first, or use a private window |
| PayPal says you cannot pay | You signed in with the business account that receives the money. Use the personal one |
| You confirmed, but the store says the payment is still being processed | PayPal holds the money back. Look at the payment in your PayPal account: PayPal says why, and whether you have to accept it. Often it is a currency your account does not hold |
| A customer says they confirmed, but there is no order and no money | The customer closed the browser before coming back, and neither the webhook nor the check on open payments settled it. Check steps 6 and 7. The customer was not charged and can order again |
| The webhook does not arrive | Compare the URL with the one in your store, check that the webhook belongs to the right app (Sandbox or Live), and that your store is reachable from the internet without a password. PayPal lists what it sent under **Event logs** on developer.paypal.com |
| The webhook arrives, but nothing happens | Your store writes every message it does not act on to its payment log, with the event type, PayPal's event id and the reason: an event the store does not use, a payment of another shop on the same PayPal account, or a payment that is already closed |

If PayPal refuses something, your store writes the reason to its log, together with PayPal's **debug id**.
PayPal's support asks for that number.

## Questions and answers

**Does the customer need a PayPal account?** Not for a card payment. For the PayPal button, yes.

**Does the customer leave my shop?** No. Only the PayPal login opens in a window of PayPal on top of your page. With
**On PayPal's page** customers do leave it and come back.

**Can I have PayPal and another card provider?** Yes. Set **Take cards in your shop, too** to **No** and publish the
other provider beside PayPal.

**Can the payment really not happen inside my page completely?** Card payments do. The PayPal login does not: PayPal
requires its own window, so that customers can see that they give their password to PayPal.

**Are Apple Pay and Google Pay included?** Not in the checkout with PayPal. Stripe offers both: see
[Payment providers](./payment-providers.md#stripe).

**When is the money taken?** In the moment the order is placed. Nothing is reserved first, and nothing is taken for a
cancelled payment.

**I only have an API username, password and signature.** Those are PayPal's old credentials. Create an app as in step 1.

**I used PayPal in the classic checkout. Can I keep the credentials?** Yes, the same client ID and secret work. Enter
them in the PayPal entry under **Payment providers**.

**Can I switch PayPal off for a while?** Yes, set **Published** to **No**. The settings stay, and paid orders are not
affected.

**Where do I change the look?** The yellow button is PayPal's. The card fields take your shop's colours by themselves.

## Related

- [Payment providers](./payment-providers.md) — all the others
- [Set up payment methods](./set-up-payment-methods.md)
- [Let AI shopping platforms check out](../ai-assistant/let-ai-platforms-check-out.md)
- [Track payments](../orders/track-payments.md)

For developers → `docs/customization/storefront/checkout-and-quotes.md` (PayPal's options) and
`docs/customization/com_configbox_events_and_observers.md` (`onCbxPaypalOrderRequest`)
