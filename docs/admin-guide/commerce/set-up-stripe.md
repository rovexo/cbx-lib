---
sidebar_position: 7.1
sidebar_label: Set up Stripe
description: Take cards, Apple Pay, Google Pay and local payment methods with Stripe - which keys you need, where to enter them, how to set up the webhook, how to test, how to go live, and what to do when something doesn't work.
---

# Set up Stripe

> **Audience:** store admins, with access to your company's Stripe account · **Scope:** Stripe as a payment provider of Commerce · **Last reviewed:** 2026-12-20

**What this does** — Your customers pay by card, Apple Pay, Google Pay and the local methods you switch on at Stripe,
either on Stripe's page or in fields on your own payment page. Card details go straight to Stripe and never reach your
server. The order is **Paid** as soon as Stripe has confirmed the money.

## Before you start

- **A Stripe account** at stripe.com. You can set up and test everything before Stripe has verified your business.
- **Commerce switched on** in CBX. Without Commerce, see [Stripe without Commerce](#stripe-without-commerce).
- **Joomla or WordPress.** On Magento, Magento's own checkout takes the payments: use a Stripe extension for Magento.
- About 15 minutes.

**Already set up, and something is wrong?** Go to [When something doesn't work](#when-something-doesnt-work).

You copy these from Stripe into CBX:

| What CBX asks for | Starts with | Where Stripe shows it |
|---|---|---|
| **Secret key** | `sk_test_` or `sk_live_` | **Developers**, **API keys** |
| **Publishable key** | `pk_test_` or `pk_live_` | The same page, at the top |
| **Webhook signing secret** | `whsec_` | On the page of the webhook, after step 4 |

And Stripe gets one thing from CBX: the **Webhook URL**.

**Test and live are two separate worlds at Stripe.** Keys, webhooks and payments of one do not exist in the other. So you
do steps 2 to 4 twice: now for testing, and again when you go live.

## Step 1: Choose the payment methods

1. Sign in at dashboard.stripe.com. Switch to test mode or a sandbox with the account menu at the top left. A bar at the
   top of the page then says that you are testing.
2. Click the gear at the top right, then **Payments**, and open the tab **Payment methods**. If Stripe lists several
   configurations, open the one marked **Your account**.
3. Turn on what you want to offer. Cards are on from the start.

Stripe shows each customer only the methods that fit the order's currency and amount and the customer's country. You can
change the list at any time, without touching CBX. To leave a method out for your shop only, untick it in CBX under
**Offer these payment methods** in the Stripe entry.

## Step 2: Copy the keys

1. In Stripe, click **Developers** at the bottom left, then **API keys**.
2. Copy the **publishable key** and the **secret key**. If there is no secret key yet, or you would like a separate one for
   your shop, click **Create secret key** and give it **full access**.

**Treat the secret key like a password:** don't send it by e-mail. Stripe shows a live secret key **only once**, when you
create it. If it is lost, create a new one.

Both keys must come from the same account and the same mode. Don't mix a test key with a live key.

## Step 3: Enter them in CBX

1. Open **Settings** in the CBX menu, section **Payment Methods**, and go to the list **Payment providers** below the
   payment methods.
2. Click **Add** and choose **Stripe** at **Provider**.
3. Enter a **Title** per language. It is what customers see in the checkout, for example "Card, Apple Pay or Google Pay".
   Name only methods you switched on in step 1.
4. Leave **Test mode** on and click **Save**. **The fields for Stripe appear only after this first save.**
5. Enter the **Secret key** and the **Publishable key**:

   ![The settings of Stripe in CBX](./img/stripe-settings.webp)

6. At **Card entry**, choose where customers pay ([what is the difference?](#on-stripes-page-or-in-your-checkout)). In doubt,
   leave it on Stripe's page.
7. Copy the whole **Webhook URL**: click into the field, select all and copy. You need it in the next step.
8. Click **Save**. Leave **Published** off until step 4 is done.

Leave **Stripe profile for AI agents** empty unless you sell through AI shopping platforms
([more about that](../ai-assistant/let-ai-platforms-check-out.md#which-payment-providers-can-take-payments-from-ai-agents)).

## Step 4: Set up the webhook

With the webhook, Stripe tells your shop about every payment. **Don't skip this step:** without it, the payment of a
customer who closes the browser too early reaches your shop late.

1. In Stripe, click **Developers** at the bottom left, then **Webhooks**, and click **Add destination**.
2. Leave **Your account** and the payload style **Snapshot** as they are. **CBX can't read the style Thin.**
3. Find these four events with the search field and tick each one:
   - `checkout.session.completed`
   - `checkout.session.async_payment_succeeded`
   - `checkout.session.async_payment_failed`
   - `payment_intent.succeeded`

   ![The events in Stripe's form, with Snapshot as payload style](./img/stripe-webhook-events.webp)

4. Click **Continue**, leave **Webhook endpoint** and click **Continue** again.
5. Paste the address you copied from CBX at **Endpoint URL**. It is longer than the field and ends in
   `provider_key=stripe`. Stripe must say that it listens to **4 events**. Click **Create destination**:

   ![The last step of Stripe's form, with the endpoint URL](./img/stripe-webhook-url.webp)

6. Stripe shows the page of the new webhook. Reveal the **signing secret** and copy it. It starts with `whsec_`.
7. In CBX, paste it at **Webhook signing secret**, switch **Published** on and click **Save and Close**.

Secret key and signing secret are stored encrypted; from now on CBX only shows their last characters. The address must be
reachable from the internet. A shop behind a password or on a local computer gets no messages.

## Step 5: Test it

With test keys, no money moves, but the order counts as paid. **So test before the shop opens, or at a quiet time, and
don't deliver test orders.**

Use Stripe's test cards with any future date, any three digits as security code and any name. Never use a real card here.

| To see | Card number |
|---|---|
| A payment that works | `4242 4242 4242 4242` |
| A declined card | `4000 0000 0000 0002` |
| The bank's confirmation (3-D Secure) | `4000 0027 6000 3184` |

1. Put something in the cart, go to the checkout, choose Stripe and click **Pay**. Pay with the first card. The order's
   page opens, and in CBX the order shows the payment with Stripe's number, which starts with `pi_`.
2. Try the declined card. The payment page says so, and you can enter another card.
3. Cancel a payment with the link back to the shop. You are in the checkout again, with the cart as it was, and no money
   was taken.
4. **Test the webhook:** in Stripe, open **Developers**, **Webhooks** and click your webhook. The payment from point 1 must
   be listed as delivered.

## Step 6: Go live

1. Finish the verification of your business in Stripe, and switch Stripe to your live account.
2. Check the payment methods there (step 1). Live has its own list.
3. Copy the **live** keys (step 2). Create a new secret key if you can't see the old one any more.
4. Create the webhook again in live mode, with the same address and the same four events (step 4). **The live webhook has its
   own signing secret.** The one from testing does not work.
5. In CBX, open the provider. Replace **all three**: click **Replace** at the **Secret key** and at the **Webhook signing
   secret**, and overwrite the **Publishable key**. Switch **Test mode** off and save.
6. Place one real order with a small amount. Check that it is paid in CBX and in Stripe, then refund it in Stripe.

**The keys decide whether money moves, not the switch Test mode.** With **Test mode** off but `sk_test_` still entered,
customers can place paid orders without paying. Check that the keys of an open shop start with `sk_live_` and
`pk_live_`.

## On Stripe's page or in your checkout?

| | On Stripe's page | In your checkout (Stripe's card fields) |
|---|---|---|
| Where customers enter the card | On Stripe's page, then back to the shop | On your payment page, in fields that belong to Stripe |
| Keys you need | Secret key | Secret key **and** publishable key |
| Look | Stripe's, with the logo and colors you set in Stripe | Your shop's colors |
| Apple Pay and Google Pay | Work right away | Only after you add your shop's domain in Stripe: gear, **Payments**, **Payment method domains**, **Add a new domain** |
| A bank's check of the card (3-D Secure) | On Stripe's page | Opens over your payment page |

**Card security (PCI DSS):** in both cases card details go straight to Stripe. That usually means the shortest
self-assessment, SAQ A. With the fields in your shop, you also have to keep the payment page safe from foreign scripts:
keep your system up to date and add no scripts there you don't need. Stripe's dashboard says what you have to submit.

## When something doesn't work

| What you see | Go to |
|---|---|
| Stripe is not offered in the checkout | [Stripe is missing](#stripe-is-missing-in-the-checkout) |
| "We couldn't start the payment." | [The payment can't be started](#we-couldnt-start-the-payment) |
| The payment page stays without card fields | [No card fields](#the-payment-page-opens-without-card-fields) |
| The money is at Stripe, the order is not paid | [The order stays unpaid](#the-customer-paid-but-the-order-stays-unpaid) |
| Stripe lists failed webhook deliveries | [Failed deliveries](#stripe-reports-failed-webhook-deliveries) |
| Orders are paid, but no money arrives | [No money](#orders-are-paid-but-no-money-arrives-at-stripe) |

### Stripe is missing in the checkout

- Open the provider in CBX: **Published** must be on and the **Secret key** stored.
- The Stripe fields are not there at all? Click **Save** once; they appear after the first save.
- You entered Stripe as a payment *method* instead? Commerce uses the list **Payment providers** below it (step 3).

### "We couldn't start the payment"

Check in this order:

1. **The secret key.** It must start with `sk_`, not with `pk_` or `whsec_`, and be copied completely. If somebody replaced
   or deleted it in Stripe, create a new one and enter it with **Replace**.
2. **The amount.** Stripe refuses very small payments, below 0.50 euros, dollars or Swiss francs or 0.30 pounds.
3. **The currency.** Your Stripe account must support it, and at least one payment method you switched on must take it.
4. **Stripe's reason.** In Stripe, open **Developers**, **Logs**. Failed requests are listed there with an explanation. If
   nothing is listed, the key is wrong or belongs to another account, or your server can't reach `api.stripe.com`.

### The payment page opens without card fields

This concerns **In your checkout** only.

1. **The publishable key** is missing, or it is not from the same account and mode as the secret key. `sk_test_` needs
   `pk_test_`, `sk_live_` needs `pk_live_`.
2. **Something blocks Stripe's script.** Try another browser without ad blocker.
3. If it fails for everybody, ask whoever runs your server whether it sends a *content security policy*. It has to allow
   `https://js.stripe.com` for scripts and frames, `https://hooks.stripe.com` for frames and `https://api.stripe.com` for
   connections.

Customers need to pay now? Switch **Card entry** to Stripe's page until it is solved.

### The customer paid, but the order stays unpaid

1. In Stripe, open **Transactions** and click the payment. Only **Succeeded** counts as paid. Bank debits and transfers
   can stay open for several days; the order is paid when the money arrives.
2. It succeeded? Open **Developers**, **Webhooks**, your webhook, and look for the payment's event.
   - **Not there:** an event is missing in the webhook. Compare with the four in step 4.
   - **Failed:** see the next section, then click **Resend** on the event. The order is paid a moment later.
   - **Delivered:** open the event and read the shop's answer. "ignored: not a payment of this store" means that the payment
     was started in another shop on the same Stripe account.

CBX also asks Stripe about open payments by itself, every 15 minutes once the [Check on open payments](../getting-started/schedule-the-recurring-scripts.md#check-on-open-payments) script runs, so a missed
message is made up for.

### Stripe reports failed webhook deliveries

Open the failed event in Stripe. It shows what your shop answered:

| Answer | What to do |
|---|---|
| **400**, "Signature verification failed" | Usually the signing secret in CBX belongs to another webhook. Reveal the secret of *this* webhook and enter it in CBX with **Replace**. Test and live have different ones. If the secret is right: open the webhook's address in a browser, only up to the domain. It must show *this* shop. On a server with several sites, the address can lead to another one, which has a secret of its own. Also check the server's clock: a message more than five minutes off is refused. |
| **400**, "No webhook signing secret in the store" | Enter the signing secret (step 4). If it is there, check that the provider is **Published**. |
| **301** or **302** | The address redirects, for example from `http` to `https` or to `www`. Copy the Webhook URL from CBX again, with the CBX back office open at your shop's final address. |
| **401** or **403** | A password, a firewall or a security plugin stops Stripe. Allow requests to this address. |
| **404** | The address is incomplete, or Commerce is switched off. Copy it from CBX again. |
| **500**, or no answer | Your server had a problem. Ask whoever runs it to look at the error log for that time. |

Stripe repeats a failed message for up to three days, in test mode for a few hours. After that, use **Resend**.

### Orders are paid, but no money arrives at Stripe

Test keys are still in use. Open the provider in CBX: the publishable key must start with `pk_live_`. Enter all three live
values (step 6). Payments made with test keys can't be collected later: ask these customers to pay again.

### "Your card was declined"

The customer's bank refused the payment, not your shop and not Stripe. The customer can use another card or ask the bank.
In Stripe, the payment shows the reason. If **every** card is declined, check that you don't use test cards with live
keys.

### A payment method is missing

- It is switched off in Stripe (step 1), in the mode you are using: test and live have separate lists.
- It is not ticked in the Stripe entry in CBX, under **Offer these payment methods**.
- It doesn't take the order's currency or amount, or isn't available in the customer's country.
- Apple Pay shows only on Apple devices with a card in the Wallet, Google Pay only in browsers signed in to Google with a
  card. With **In your checkout**, both also need your domain in Stripe
  ([see above](#on-stripes-page-or-in-your-checkout)).

### The shop moved to a new address

The webhook URL contains your shop's address. Copy the new one from CBX, and change it in Stripe on the page of your
webhook. The signing secret stays the same. With **In your checkout**, add the new domain as well.

## Questions and answers

**How do I refund a payment?** In Stripe: open the payment and refund it, in full or in part. CBX is not told about it, so
note it on the order.

**How do I find an order's payment in Stripe?** The order's page in CBX shows the transaction number at **Payment**. Enter
it in Stripe's search field.

**Why does Stripe not show the order number?** An order gets its number only once it is paid, after the payment started.
Use the transaction number.

**Is the money collected right away?** Yes, as soon as the customer pays, not when you ship.

**Why can't the customer change the e-mail address on Stripe's page?** CBX hands Stripe the address the customer typed
in the checkout or has in the account, so it isn't asked twice. If you switched on Stripe's receipts, they go there. To use another
address, the customer changes it in the checkout.

**Can several shops use one Stripe account?** Yes. Each shop needs its own webhook with its own signing secret. A shop
ignores the payments of the others.

**Somebody saw our secret key. What now?** In Stripe, open **API keys**, rotate the key, and enter the new one in CBX with
**Replace** right away.

**Can I switch Stripe off for a while?** Yes, take **Published** off. The settings stay, and paid orders are not affected.
Choose a quiet moment: a payment under way right then is not recorded while Stripe is off.

**What does Stripe cost?** Stripe charges per payment and depending on the method; see stripe.com/pricing. CBX charges
nothing on top.

## Still stuck?

Before you write to support, collect these. They save a round of questions:

- the transaction number (`pi_…`) or the time of the payment,
- the entry from Stripe's **Developers**, **Logs** or **Webhooks** with its answer,
- whether it happens with every customer, and in test mode too,
- your choice at **Card entry**, and your CBX version.

**Never send keys or signing secrets**, not even to support. The first eight characters, such as `sk_live_`, are enough.

## Stripe without Commerce

Without Commerce, Stripe is a choice on the payment *method*: **Settings**, section **Payment Methods**, **Add**, then
**Stripe** as **Payment provider**. The fields and the steps in Stripe are the same, with one difference: **the webhook URL is
another one.** Take it from the note among the fields there. If you switch to Commerce later, set up the provider as
described above and change the address in Stripe. Also set up the job that
[checks on open payments](../getting-started/schedule-the-recurring-scripts.md#check-on-open-payments).

## Related

- [Payment providers](./payment-providers.md) — all the others
- [Set up payment methods](./set-up-payment-methods.md)
- [Track payments](../orders/track-payments.md)
