---
sidebar_position: 7.4
sidebar_label: Set up Mollie
description: Mollie in the Commerce checkout, step by step - the Mollie account, cards, EPS, iDEAL and more, the API key, test payments, going live, refunds and what to do when something does not work.
---

# Set up Mollie

> **Audience:** store admins · **Scope:** Mollie in the Commerce checkout, and everything to set up at Mollie for it · **Last reviewed:** 2026-12-20

**What this does** — Your customers pay by card, EPS, iDEAL, Bancontact and more through one Mollie
account. Cards are entered right in your shop. The money goes to your Mollie account.

**On Magento** this page does not apply: Magento's own checkout takes the payments. Use a Mollie extension for Magento.

![The shop's payment page with Mollie's payment methods](./img/mollie-payment-page.webp)

Plan about 20 minutes for steps 1 to 5. They use Mollie's test mode, where no real money moves. You go live
in step 6, once Mollie has checked your business. That check can take some days, so start the account early.

This page is for stores with **Commerce** switched on. For the classic checkout see
[Mollie in the classic checkout](#mollie-in-the-classic-checkout).

**Already set up, and something is wrong?** Go to [When something does not work](#when-something-does-not-work).

## What you need

| | For testing | For real payments |
|---|---|---|
| Mollie account | Any Mollie account, even while Mollie is still checking it | Checked and approved by Mollie |
| API key | The test key. It starts with `test_` | The live key. It starts with `live_` |
| Currency | Euro only | Euro, and for cards many others |
| Your store | Reachable for your own browser | Reachable over **https** |

- **There is no separate test account.** You use your normal account with a test key.
- **You need one thing from Mollie: the API key.** No webhook, no app and no profile ID.
- **Mollie accepts registered businesses only.** Have ready: your company registration and VAT number, the ID of
  the legal representative, the details of everyone who owns more than 25%, your business IBAN and your website's
  address.

## How your customers pay

| Way to pay | What happens |
|---|---|
| **Card** | The customer types the card into your payment page. If the bank wants to check that it is them (3-D Secure), the bank's page opens and leads back to your shop |
| **EPS, iDEAL, Bancontact, TWINT, PayPal and others** | The customer chooses the method on your payment page, confirms at the bank or in the app, and comes back to your shop |

The step at the bank cannot happen inside a shop: customers sign in to their bank there.

## 1. Open the Mollie account

1. Sign up at [mollie.com](https://www.mollie.com). The dashboard opens at `my.mollie.com`.
2. Open **Setup guide** (the rocket) in the side menu and work through it: company details, stakeholders, what you
   sell, the registration and ID documents, and your bank account. You confirm the bank account with a small
   payment.
3. While Mollie checks your details, the guide shows **In review**. You do not have to wait: go on with step 2.

Mollie also looks at your website. What you sell and your contact details must be on it.

**Do you run several shops?** Mollie calls each website a **profile**. Open **Settings** (click the icon at the top left
first), then **Profiles**, and click **Create profile** for each shop. Every shop gets its own key.

![Your websites in Mollie's settings](./img/mollie-profiles.webp)

## 2. Switch on the payment methods

A method has to be switched on here before customers can choose it. In your store you can leave some of them out again
(**Offer these payment methods** in the Mollie entry).

1. In Mollie's **Settings** open **Online Payments**.
2. With several profiles, choose the right one at the top right.
3. Click the **plus sign** on each method you want and follow the steps. By requesting a method you agree to
   Mollie's additional terms for it.

![Mollie's list of payment methods](./img/mollie-payment-methods.webp)

Each tile names the country the method is for. A good start:

| You sell to | Switch on |
|---|---|
| Everywhere | Cards, PayPal |
| Austria | EPS |
| Netherlands | iDEAL |
| Belgium | Bancontact, KBC/CBC, Belfius |
| Switzerland | TWINT |
| Poland | BLIK |

A **yellow triangle** means that Mollie has not approved the method yet. With a test key it works anyway.

**These methods do not appear in your shop, even when they are on at Mollie:** SEPA Bank Transfer, SEPA Direct
Debit, Klarna, in3, Billie, Riverty, gift cards and vouchers. Offer Klarna as
[a payment provider of its own](./payment-providers.md#klarna).

## 3. Create the test key

1. In Mollie's side menu click **Developers** at the bottom, then **API keys**, then **Create API key**.
2. Enter a **Description** that you will recognize, for example "CBX store, test".
3. Leave **Token type** on **Standard API key**. The advanced access token does not work here.
4. Choose your website as **Profile** and leave **API mode** on **Test**.
5. Create the key and copy it at once. **Mollie shows it only this one time.** If you lose it, create a new one.

![Mollie's form for a new API key](./img/mollie-create-api-key.webp)

Treat keys like passwords: do not send them by e-mail, and revoke keys that you no longer use.

## 4. Enter the key in your store

1. In the CBX menu open **Settings**, section **Payment Methods**. Scroll to the list **Payment providers** and
   click **Add**. Is there a **Mollie** entry already? Then open that one.
2. Choose **Mollie** as **Provider**.
3. Enter the **Title**, in each of your languages. Customers read it in the checkout, so say what they can pay
   with, for example "Card or EPS".
4. Click **Save**. **Only now Mollie's own fields appear** at the bottom of the form.
5. Leave **Offer Mollie in the checkout** on **Yes**.
6. Paste the test key into **API key**. Leave **Profile ID** empty.
7. Leave **Test mode** on **Yes**, set **Published** to **Yes**, and save again.

![Mollie's settings in the store](./img/mollie-settings.webp)

Once saved, the key is stored encrypted and never shown again. To change it, click **Replace**.

> **Was "Mollie (AI agents)" in your list already?** Then it stays out of the checkout until you change
> **Offer Mollie in the checkout** to **Yes**. Change its title too.

## 5. Make test payments

Use a private browser window, so that you see your shop as customers do. Prices must be in euros: Mollie's test
mode takes no other currency.

With the test key no money moves, but the order counts as paid. **So test before the shop opens, or at a quiet time,
and don't deliver test orders.**

**Pay by card:**

1. Put something in the cart, go to the checkout, choose Mollie's entry and click the **Pay** button. The payment
   page opens.
2. Choose **Card**. Enter any name, the card **4543 4740 0224 9996**, any date in the future and any three digits.
3. Click **Pay**. In test mode a page of Mollie opens instead of the bank's. Choose **Paid** and continue.
4. You see the finished order. It is marked as paid, and the payment is in your Mollie dashboard, too.

![A card payment from the payment page to the finished order](./img/mollie-card-payment.webp)

On Mollie's test page you decide how the payment ends. Your customers never see this page: with the live key, the
bank's own page opens here, if the bank wants to check anything at all.

![Mollie's test page, where you choose how the payment ends](./img/mollie-test-page.webp)

Other test cards: Mastercard `2223 0000 1047 9399`, American Express `3782 822463 10005`. Real cards do not
work in test mode, and test cards do not work with real payments.

**Then try what customers do when things go differently:**

- **Choose EPS or another bank method, and cancel on Mollie's page.** The checkout says that the payment was
  cancelled and no money was taken. The cart is still there, and you can pay again.
- **Choose Failed on Mollie's page.** The checkout says that the payment did not work. You can pay again.
- **Choose Expired.** Mollie keeps you on its own page. Go back to the shop with your browser and pay again.
- **Pay again** after that. There is one order, not two.

![The checkout after a cancelled payment](./img/mollie-cancelled.webp)

## 6. Go live

1. Check in Mollie that the **Setup guide** is complete, the profile is verified and your methods have no yellow
   triangle any more.
2. Create a second key as in step 3, this time with **API mode** on **Live**.
3. In your store open the Mollie entry. Click **Replace** at the **API key**, paste the live key, set **Test mode**
   to **No** and save. **Change both together:** a live key does not work in test mode, and a test key not in live
   mode.
4. Buy something small with a real card, and refund it in Mollie (see [Refunds](#refunds)).

## How a payment goes

| What happens | What the customer sees | The order |
|---|---|---|
| Paid | The finished order | Placed and paid |
| Cancelled on Mollie's page | The checkout, with a note that the payment was cancelled | Not placed. The cart is kept |
| Card declined | "The card was declined. No money was taken." on the payment page, or in the checkout after the bank's page | Not placed. The customer can pay again right there |
| Bank payment failed | The checkout, with a note that no money was taken | Not placed. The customer can pay again or choose another method |
| The bank has not decided yet | A page that says the payment is being processed. It changes by itself | Placed as soon as the money is there |
| Paid, then the browser closes | Nothing more | Placed all the same: Mollie tells your store |

**You do not have to set up a webhook.** Your store gives Mollie the address with every payment. Keep the
[recurring scripts](../getting-started/schedule-the-recurring-scripts.md#check-on-open-payments) running: they ask Mollie again if such a
message got lost.

Nothing is reserved first, and nothing is taken for a cancelled payment. Every attempt is recorded with the order.
The transaction number in your store starts with `tr_`; search for it in Mollie to find the payment.

## Card data and PCI DSS

PCI DSS is the card industry's security standard. Every shop that takes cards answers a questionnaire about it.

Each card field on your payment page is a small frame that comes from Mollie. The card number goes from the
customer's browser straight to Mollie. Your store never receives, sees or stores it. That keeps your part small:
shops that use a provider's own fields normally fill in the **shortest questionnaire, SAQ A**. Mollie or your bank
decides which one applies to you, so ask them if they want proof.

What stays your job: use https on the whole site, keep your site and its extensions up to date, and put only
scripts you trust on it.

## Refunds

Open the payment in your Mollie dashboard and refund it there, in full or in part. Mollie pays it from your
balance. If the balance is too low, the refund waits.

Your store does not learn about a refund from Mollie. Update the order in your store yourself.

## When something does not work

| What you see | Why, and what to do |
|---|---|
| There is no field for the API key | Choose **Mollie** as **Provider** and click **Save** first. The fields appear after that |
| Mollie is not in the checkout | Open the entry in your store: is **Published** on **Yes**, is **Offer Mollie in the checkout** on **Yes**, is a key stored? |
| The checkout says that the payment did not work, at once, before any payment page | Usually the key and **Test mode** do not fit together: `test_` needs **Yes**, `live_` needs **No**. Or the key was revoked, or copied incompletely. Or no method is switched on at Mollie for this profile, currency and amount |
| It works with the test key, but not with the live key | Mollie has not approved your account, the profile or the methods yet. Look at the **Setup guide** and at **Online Payments** |
| A method is missing on the payment page | Is it ticked in the Mollie entry of your store? Then check it at Mollie under **Online Payments**, for the profile the key belongs to. Many methods work only in one country, one currency, or from or up to a certain amount. Some never appear: see [step 2](#2-switch-on-the-payment-methods) |
| No payment page: Pay leads straight to the bank | Only one method is available for this order, and it is a bank method. So there is nothing to choose. This is right |
| Test payments fail in dollars, pounds or Swiss francs | Mollie's test mode takes euros only. Test with prices in euros |
| The card fields stay empty or do not appear | Mollie's script did not load. Usually an ad blocker, or a security setting of your site (Content Security Policy) that does not allow `js.mollie.com` |
| Real customers' cards are declined | The customer's bank says no, your store only passes it on. The payment in Mollie shows the reason. The customer tries another card |
| A customer paid, but there is no order | Look for the payment in Mollie. If it is **Paid** there, open **Payments** in your store and click **Check with provider**. If that happens often, Mollie cannot reach your store: it must be open to the internet, without a password |

What your store asked and what Mollie answered is in the Mollie dashboard under **Developers**, **API logs**. Your
store writes refusals to its own log, too.

## Questions and answers

**Does the customer need a Mollie account?** No. Customers mostly do not notice Mollie at all.

**Does the customer leave my shop?** For a card only if the bank wants to check who is paying. For EPS, iDEAL and
similar methods, for the step at the bank. Both lead back by themselves.

**Can I have the card payment without Mollie's other methods?** Yes. In your store open the Mollie entry and leave only
**Credit and debit cards** ticked under **Offer these payment methods**.

**Can I use Mollie beside other providers?** Yes. Every published provider is a choice of its own in the checkout.

**Can I switch Mollie off for a while?** Yes, set **Published** to **No**. The settings and the key stay, and paid orders
are not affected. Choose a quiet moment: a payment under way right then is not recorded while Mollie is off.

**Can I connect two Mollie accounts?** Use one Mollie account for the checkout. Two Mollie entries with the same API key
are fine, for example one for the checkout and one for AI agents. With two different accounts, a payment made with the
second one is confirmed at once when the customer comes back to your shop. If the customer closes the browser at the
bank, Mollie's message about the payment is read with the first account's key and gets nowhere. The
[recurring scripts](../getting-started/schedule-the-recurring-scripts.md) then ask Mollie with the right account and
place the order, only later. Without them the order stays open until you click **Check with provider** in **Payments**.

**In which order do the methods appear?** In Mollie's order. A developer can change it.

**Which language do the card fields have?** The language of your shop's page, where Mollie has it, otherwise English.

**Are Apple Pay and Google Pay included?** Apple Pay, yes: tick it in the Mollie entry and put Mollie's domain file on your
website, see [Set up Apple Pay](./set-up-apple-pay.md#with-mollie). Google Pay is not in the checkout with Mollie. Stripe
offers both: see [Payment providers](./payment-providers.md#stripe).

**Can I test on my own computer?** Yes. Mollie cannot send messages to a local store, so close the browser only
after you are back in the shop.

**Can I change the look?** The card fields take your shop's colors by themselves.

**What does Mollie cost?** Mollie charges per payment, by method. See Mollie's price list.

## AI agents

AI shopping assistants can pay through the same entry with Google Pay. For that, also enter the **Profile ID**. It
starts with `pfl_`: open the profile at Mollie under **Settings**, **Profiles** and copy it from the end of the address
in your browser. To let only agents use Mollie, set **Offer Mollie in the checkout** to **No, AI agents only**. More in
[Let AI shopping platforms check out](../ai-assistant/let-ai-platforms-check-out.md#which-payment-providers-can-take-payments-from-ai-agents).

## Mollie in the classic checkout

Without Commerce, Mollie is a choice on a payment method, and customers pay completely on Mollie's page.

1. Do steps 1 to 3 above.
2. Open **Settings**, section **Payment Methods**, and click **Add** at the payment methods.
3. Enter a **Title**, choose **Mollie** as **Payment provider**, paste the **API key** and leave **Mode** on **Test**.

   ![Mollie's fields on the payment method](./img/payment-method-mollie.webp)

4. Choose the customer groups and countries that may use it, and save. The note below the fields tells you if
   something is missing.

**When a customer does not pay:** with **Previous page** on Mollie's page they come back to your shop and can go back to the
checkout. After a payment that failed, Mollie offers its methods again, so they can pay another way right there. If they leave
then, your shop says **Your payment is being processed**: Mollie could still take it. That ends once Mollie closes the
payment.

To go live, change the key and **Mode** together. Here **SEPA Bank Transfer** works, too: the order waits on
**Awaiting payment** for up to two weeks and changes to **Paid** by itself. Switch it off at Mollie if you do not want
to wait.

## Related

- [Payment providers](./payment-providers.md) — all the others
- [Set up payment methods](./set-up-payment-methods.md)
- [Track payments](../orders/track-payments.md)

For developers → `docs/customization/storefront/checkout-and-quotes.md` (Mollie's part and options) and
`docs/customization/com_configbox_events_and_observers.md` (`onCbxMollieMethods`, `onCbxMolliePaymentRequest`)
