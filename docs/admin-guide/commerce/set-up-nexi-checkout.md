---
sidebar_position: 7.8
sidebar_label: Set up Nexi Checkout
description: Take card payments with Nexi Checkout (formerly Nets Easy) - where to find the keys in Nexi's portal, what to enter in CBX, how to test and how to go live.
---

# Set up Nexi Checkout

> **Audience:** store admins, with access to your company's Nexi Checkout portal · **Scope:** Nexi Checkout as a payment provider of Commerce · **Last reviewed:** 2026-12-21

**What this does** — Your customers pay in your shop: Nexi's checkout sits in your payment page, with the methods
Nexi's card fields and Nexi's own **Pay** button. Customers pay by card, with the card brands your Nexi account
accepts (Visa, Mastercard and others). Card
details go straight to Nexi and never reach your server. The money is taken right away, and the order becomes **Paid**
once Nexi confirms the charge.

Nexi Checkout was formerly called **Nets Easy**. Its portal and its pages still carry the name Nets in places.

## Before you start

- **A Nexi Checkout account.** A test account is free and ready at once: portal.dibspayment.eu, "Create a test
  account". You can set up and test everything before your contract for real payments is signed.
- **Commerce switched on** in CBX. For payment methods without Commerce, see
  [Payment providers](./payment-providers.md#nexi-checkout).
- **Joomla or WordPress.** On Magento, Magento's own checkout takes the payments: use a Nexi extension for Magento.
- **A terms and conditions page** in your shop. Nexi links it in its checkout and refuses payments without one.
- About 10 minutes.

**Already set up, and something is wrong?** Go to [When something doesn't work](#when-something-doesnt-work).

You collect two keys in Nexi's portal and enter them in CBX:

| What CBX asks for | Where Nexi's portal shows it | In the German portal |
|---|---|---|
| **Secret key** | **Company**, **Integration**, *Secret key* | **Firma**, **Integration**, *Geheimer Schlüssel* |
| **Checkout key** | **Company**, **Integration**, *Checkout key*, right below | **Firma**, **Integration**, *Checkout Schlüssel* |

Nothing has to be entered in Nexi's portal: CBX tells Nexi where to send its **payment messages** with every payment.

## Step 1: Copy the keys

1. Sign in at portal.dibspayment.eu.
2. Open **Company** (German: *Firma*) on the left, then **Integration**.
3. There are two boxes: **Live** and **Test**. Each has its own pair of keys. For now you need the **Test** pair. The
   live pair appears only once your account is approved for real payments.

   ![The page Integration in Nexi's portal, with the test keys](./img/nexi-portal-integration.webp)

   The picture shows the portal in German; the table above names the English labels next to the German ones.

4. Click the eye beside **Secret key** to show it, or the copy icon to copy it. Do the same for the **Checkout key**.

**Keep the secret key as safe as a password.** Whoever has it can charge and refund payments on your account. Don't
send it by e-mail. The checkout key is not a secret: it is visible in your shop's pages anyway.

## Step 2: Enter the details in CBX

1. Open **Settings** in the CBX menu, section **Payment Methods**, and go to the list **Payment providers** below
   the payment methods.
2. Click **Add** and choose **Nexi Checkout** at **Provider**.
3. Enter a **Title** per language. It is what customers see in the checkout, for example "Credit or debit card".
4. Leave **Test mode** on for now and click **Save**. **The fields for Nexi appear only after this first save.**
5. Enter the **Secret key** and the **Checkout key** of the test pair.
6. Leave **Customers pay** at **In the shop**. The other choice, **On Nexi's payment page**, sends them to Nexi for the
   whole payment ([what is the difference?](#in-the-shop-or-on-nexis-page)).
7. At **Terms and conditions page**, enter the full address of your terms page, starting with `https://`. Left empty,
   CBX uses the terms you wrote in **Store information**, or else your shop's home page. So if your terms are a page of
   their own (an article or page of your site), enter its address here.

   ![The settings of Nexi Checkout in CBX](./img/nexi-settings.webp)

8. Switch **Published** on and click **Save and close**. The secret key is stored encrypted; from now on CBX only shows
   its last characters.

**Test mode and keys belong together.** With **Test mode** on, CBX talks to Nexi's test environment and needs the test
keys; with it off, the live environment and the live keys. Keys of the wrong pair make every payment fail to start.

**Payment messages** shows the address Nexi sends its payment messages to. You don't enter it anywhere: CBX hands it to
Nexi with every payment. It must start with `https://` and be reachable from the internet, or Nexi sends nothing (the
payment still goes through, see [below](#a-payment-shows-as-paid-at-nexi-but-not-in-cbx)).

## Step 3: Test it

With **Test mode** on, Nexi simulates the payment. No money moves, but the order counts as paid. **So test before the
shop opens, or at a quiet time, and don't deliver test orders.**

1. Put something in the cart, go to the checkout, choose Nexi Checkout and click **Pay**. Your shop's payment page
   shows Nexi's checkout:

   ![The payment page of the shop with Nexi's checkout](./img/nexi-payment-page.webp)

2. Tick **I accept the Purchase Terms**, then enter the test card **4268 2700 8737 4847**, any expiry date in the future,
   any three digits as the CVC and any name. Click Nexi's **Pay** button.
3. Nexi's **3D Secure simulator** opens over the page. Click **Approve payment**. You are on the order's page, and the
   order is paid. In CBX, the order's page shows it at **Payment**, with Nexi's payment ID. Nexi's portal lists the
   payment at **Payments** (switch the portal to **TEST** at the top right).
4. Try another order and click **Reject payment** in the simulator. Nexi says the payment failed, no money is taken,
   and the customer can click **Pay** again right there.
5. Try **Back to checkout** above the payment: the checkout opens with the cart as it was, and **Pay** starts a new
   payment.

Other test cards: Mastercard **5213 1998 0345 3465**; a Visa whose reservation always fails, **4925 0000 0000 0087**.

## Step 4: Go live

1. In Nexi's portal, finish the registration. The portal shows the way in a notice at the top. When your account is
   approved, the **Live** box at **Company**, **Integration** gets its keys.
2. In CBX, open the provider, switch **Test mode** off and enter the **live** secret key and checkout key. The
   terms page stays the same.
3. Place one real order with a small amount and check that it is paid, in CBX and in Nexi's portal (switched to
   **LIVE**).

## In the shop or on Nexi's page?

| | In the shop | On Nexi's payment page |
|---|---|---|
| Choosing the method, entering a card | On your payment page, in Nexi's checkout | At Nexi |
| The bank's check of a card payment (3-D Secure) | Over your payment page | Over Nexi's page |
| Rejected | Pay again right there | Pay again at Nexi |
| Cancelled | **Back to checkout**: the checkout, ready to pay again | **Go back** at Nexi: your checkout, ready to pay again |
| Needs the checkout key | Yes; without it, customers go to Nexi's page | No |
| Look | Your shop's page; Nexi's checkout takes your button colour, outlines and corners | Set in Nexi's portal (**Checkout-Styler**) |

**Card security (PCI DSS):** in both cases card details go straight to Nexi and never touch your server. That usually
means the shortest self-assessment, SAQ A. With the checkout in your shop, you also have to keep the payment page safe
from foreign scripts: keep your system up to date and add no scripts there you don't need. Your payment contract says
what you have to submit; ask Nexi if you are unsure.

**Nexi's Pay button replaces the shop's.** In the shop, the payment is started with the **Pay** button inside Nexi's
checkout, so your payment page shows no **Pay** button of its own.

## When something doesn't work

### Nexi Checkout is missing in the checkout

- Open the provider in CBX: **Published** must be on, and the **Secret key** must be filled in.
- The Nexi fields are not there at all? Click **Save** once; they appear after the first save.

### "The payment could not be started"

The customer sees this when Nexi refused to start the payment. Check, in this order:

1. **The secret key.** Copy it again from Nexi's portal. With **Test mode** on it must be the key of the **Test** box,
   with Test mode off the one of the **Live** box. A key of the other box is refused every time.
2. **The terms page.** If you entered one at **Terms and conditions page**, open it in your browser: it must be a full
   address starting with `https://`.
3. **Only with In the shop, and only for some customers or never:** Nexi refuses very long addresses of the payment
   page (more than 256 characters). That happens only with very long shop addresses. Choose **On Nexi's payment page**
   at **Customers pay** instead.

Still failing? Whoever looks after your website finds Nexi's exact answer in CBX's error log.

### The payment page shows no checkout, only an empty box

- The **Checkout key** is missing or belongs to the other pair. Without a checkout key CBX sends customers to Nexi's
  page instead; with a wrong one, Nexi's checkout stays empty.
- Something in the browser blocks Nexi's script (an ad blocker, a content security policy of your site). Nexi's
  checkout loads from `checkout.dibspayment.eu` (live) and `test.checkout.dibspayment.eu` (test).

### A payment shows as paid at Nexi but not in CBX

Usually it catches up by itself: the customer's page asks Nexi until the payment is charged, and Nexi reports it to
the **Payment messages** address as well. If neither happened (the customer closed the browser at once, and your shop
cannot be reached from the internet), CBX asks Nexi about a payment that has stayed open for 30 minutes, once the job
that [checks on open payments](../getting-started/schedule-the-recurring-scripts.md#check-on-open-payments) is set up.
The job runs every 15 minutes, so such an order turns paid 30 to 45 minutes after the payment. You
can also mark the order paid by hand.

Check that your shop address starts with `https://` and is reachable without a password: Nexi only sends to such
addresses.

### The payment stays "Pending" after the bank's check

Nexi first reserves the amount and then charges it, usually within seconds. CBX counts only the charge, so for a short
time the payment is reserved but not paid. If it stays like that, look the payment up at **Payments** in Nexi's
portal: a reservation Nexi could not charge is shown there.

## Questions and answers

**Does CBX capture payments later, at shipping?** No. Nexi charges the amount as soon as it is reserved.

**How do I refund a payment?** In Nexi's portal: open **Payments** (German: *Zahlungen*), click the payment and refund
the whole amount or a part of it. CBX is not told about it, so note it on the order.

**Can I switch Nexi off for a while?** Yes, take **Published** off. The settings stay, and orders already paid are not
affected. Choose a quiet moment: a payment under way right then is not recorded while Nexi is off.

**Can customers pay with MobilePay, Vipps, Swish, Apple Pay or Klarna?** Not yet: CBX offers Nexi's card payment only,
even when your Nexi account has more methods switched on. The other methods have not been tested with CBX. (For
developers: a store can open them up with the event `onConfigboxCommerceNexiPayment`.)

**Which currencies?** Those your Nexi account accepts; the portal lists them. Each order is charged in its own
currency.

**Which languages does Nexi's checkout speak?** English, German, Danish, Swedish, Norwegian, Finnish, Dutch, French,
Italian, Spanish, Polish, Slovak, Latvian and Lithuanian. CBX passes the shop's language; others get English.

**Can I offer Nexi twice, for example with two accounts?** Yes, as two providers with their own keys. Payment
messages are matched to the first published Nexi provider, though, so the second one's payments are confirmed by the
customer's page and the check on open payments rather than by Nexi's messages.

**Where do I change the look of Nexi's checkout?** In the shop it takes your shop's button colour, outline colour and
corner rounding, and the colour around its form. Nexi's form itself stays white, with Nexi's own text colour and font,
in the dark scheme too: Nexi's current checkout does not change those. A theme set at **Checkout-Styler** in Nexi's
portal wins over all of this. (For developers: the page part and its script can be overridden;
see `docs/customization/storefront/checkout-and-quotes.md` in the component.)

## Good to know

- **Payments by AI agents** are not possible with Nexi Checkout: its API takes no agent payment tokens.
- **Test orders count as paid.** Don't deliver them; cancel them in CBX after testing.
- **Your shop's name on Nexi's page** ("I accept the Purchase Terms for …") is the company name in Nexi's portal, not
  CBX's store name. Correct it in the portal if it is wrong.
- **English on Nexi's page is always British English** (en-GB), the only English Nexi has. Languages Nexi does not
  offer fall back to it as well.

## Still stuck?

Before you write to support, collect these. They save a round of questions:

- Nexi's payment ID (shown on the order's page at **Payment**) or the time of the payment,
- the payment as Nexi's portal shows it at **Payments**,
- whether it happens with every customer, and in test mode too,
- your choice at **Customers pay**, and your CBX version.

**Never send the secret key**, not even to support. Its last characters are enough.
