---
sidebar_position: 7.5
sidebar_label: Set up PostFinance Checkout
description: Take cards, PostFinance Pay, E-Finance and TWINT with PostFinance Checkout - what to create in PostFinance's back office, what to enter in CBX, how to test and how to go live.
---

# Set up PostFinance Checkout

> **Audience:** store admins, with access to your company's PostFinance Checkout account · **Scope:** PostFinance Checkout as a payment provider of Commerce · **Last reviewed:** 2026-12-21

**What this does** — Your customers pay in your shop, with the methods you switch on at PostFinance: cards,
PostFinance Pay, PostFinance E-Finance, TWINT and more. The card fields on your payment page belong to PostFinance, so
card details never reach your server. The order becomes **Paid** once PostFinance confirms that it may be delivered.

## Before you start

- **A PostFinance Checkout account** at checkout.postfinance.ch. You can set up and test everything before your
  contract is active.
- **Commerce switched on** in CBX. For payment methods without Commerce, see
  [Payment providers](./payment-providers.md#postfinance-checkout).
- **Joomla or WordPress.** On Magento, Magento's own checkout takes the payments: use a PostFinance Checkout extension for Magento.
- About 15 minutes.

**Already set up, and something is wrong?** Go to [When something doesn't work](#when-something-doesnt-work).

Names in PostFinance's back office are given in English here. The globe at the top right of its pages changes the
language.

You collect three things in PostFinance and enter them in CBX:

| What CBX asks for | Where PostFinance shows it |
|---|---|
| **Space ID** | Next to the space's name at the top of the page, while the space is open |
| **Application user ID** | **Account**, **Application Users**, column **ID** |
| **Authentication key** | Once, right after you create the application user |

And PostFinance gets one thing from CBX: the **Webhook URL**.

## Step 1: Note the space ID

A *space* is your shop inside PostFinance Checkout. Your account can have several.

1. Sign in at checkout.postfinance.ch and click **Space** on the far left.
2. Note the number after the `#` next to the name at the top, without the `#`:

   ![The space ID at the top of PostFinance Checkout, with Space open](./img/postfinance-space-id.webp)

**Account and space have different numbers.** The number at the top belongs to whatever is open: with **Account**
open it is the account's, and CBX cannot use that one.

## Step 2: Choose the payment methods

1. In the space, open **Settings** at the bottom left. On the tab **Main**, scroll down to **Suggestions** and click
   **Manage e-commerce payment methods**.
2. Click **Activate** beside each method you want to offer, then **Continue** at the top:

   ![The list of payment methods in PostFinance Checkout](./img/postfinance-payment-methods.webp)

Customers see these methods when they pay. You can change them at any time, without touching CBX. To leave one out for
your shop only, untick it in CBX under **Offer these payment methods** in the PostFinance entry.

**Card fields need a card contract.** The method **Credit / Debit Card** shows what is connected to it. While that is
only Apple Pay, customers see the Apple Pay button and no fields for a card number.

### TWINT

Activate **TWINT** in the same list. Good to know before you promise it to customers:

- **Swiss francs only.** TWINT shows on the payment page only when the order is in CHF. A shop that sells in euros
  never shows it, also not in test mode. To offer it, sell in CHF or let customers switch to CHF
  ([Currencies](#currencies)).
- **The customer pays in the TWINT app.** After **Pay**, PostFinance's TWINT page opens in place of your payment page,
  with a QR code to scan and a code to type in the app. Then they are back in your shop. This also happens with
  **Customers pay: In the shop**: TWINT has no fields that could sit in your page.
- **It needs its contract.** TWINT comes with PostFinance's contract for your space. Until that is active, TWINT can't
  take a payment, not even a test one, unless it has a test processor ([testing TWINT](#test-twint)).

## Step 3: Create the application user

The *application user* is the account your shop signs in with. Don't use a person's sign-in for this.

1. Click **Account** on the far left, then **Application Users**.
2. Click **Create application user**, enter a name such as "CBX shop" and click **Create**.
3. PostFinance now shows the **authentication key**. **Copy it right away: it is shown only this once.** Keep it as
   safe as a password and don't send it by e-mail.
4. Note the number in the **ID** column of the list. This is the **Application user ID**:

   ![The list of application users in PostFinance Checkout](./img/postfinance-application-users.webp)

5. Click the application user to open its page. Here you can also create a new key later, with **Generate new key**:

   ![The application user's page with its ID, Generate new key and Roles](./img/postfinance-application-user.webp)

6. At **Roles**, click **Manage**. Check that **Online Shop** and **Shop System** are
   listed for your space. If they are missing, add them with the **+** and click **Save Roles**:

   ![The roles of the application user](./img/postfinance-roles.webp)

## Step 4: Enter the details in CBX

1. Open **Settings** in the CBX menu, section **Payment Methods**, and go to the list **Payment providers** below
   the payment methods.
2. Click **Add** and choose **PostFinance Checkout** at **Provider**.
3. Enter a **Title** per language. It is what customers see in the checkout, for example "Card, PostFinance or TWINT".
   Name only methods you activated in step 2.
4. Leave **Test mode** on for now and click **Save**:

   ![A new payment provider in CBX, before the first save](./img/postfinance-new-provider.webp)

   **The fields for PostFinance appear only after this first save.**
5. Enter the **Space ID**, the **Application user ID** and the **Authentication key**:

   ![The settings of PostFinance Checkout in CBX](./img/postfinance-settings.webp)

6. Leave **Customers pay** at **In the shop**. The other choice, **On PostFinance's payment page**, sends them to
   PostFinance for the whole payment ([what is the difference?](#in-the-shop-or-on-postfinances-page)).
7. Copy the whole **Webhook URL** below the fields: click into it, select all and copy. You need it in the next step.
8. Switch **Published** on and click **Save and close**. The key is stored encrypted; from now on CBX only shows its
   last characters.

## Step 5: Register the webhook

With the webhook, PostFinance tells your shop about every payment. **Don't skip this step:** without it, the
payment of a customer who closes the browser too early reaches your shop late.

First the address:

1. In PostFinance, open your **Space**, then **Settings**, the tab **General**. Everything about webhooks is here:

   ![Webhook Listeners, Webhook URLs and Webhook Invocations in the space's settings](./img/postfinance-webhook-menu.webp)

2. Click **Webhook URLs**.
3. Create a webhook URL: any **Name**, and at **Url** the address you copied from CBX:

   ![The form for a webhook URL in PostFinance Checkout](./img/postfinance-webhook-url.webp)

4. Click **Create**.

Then the listener, which says what PostFinance reports:

1. In the same place, open **Webhook Listeners** and create a listener.
2. At **Entity**, choose **Transaction** and click **Continue**. Take care not to pick "Transaction Void" or
   "Transaction Group":

   ![Transaction, the first in the list of entities](./img/postfinance-webhook-entity.webp)

3. Enter a **Name** and, at **Url**, choose the webhook URL you just created.
4. At **Entity States**, choose **Fulfill**, **Failed**, **Voided** and **Decline**. Leave **Notify Every Change** off:

   ![The listener with the four states](./img/postfinance-webhook-listener.webp)

5. Click **Create**.

The address must be reachable from the internet. A shop behind a password or on a local computer gets no messages.

## Step 6: Test it

With **Test mode** on, PostFinance simulates the payment. No money moves, but the order counts as paid. **So test before
the shop opens, or at a quiet time, and don't deliver test orders.**

1. Put something in the cart, go to the checkout, choose PostFinance and click **Pay**. The payment page of your shop
   lists your payment methods:

   ![The payment page of the shop with the methods of PostFinance](./img/postfinance-shop-payment-page.webp)

2. Choose **PostFinance Pay** and click **Pay**. A page marked **Test Transaction** opens; no app or card is needed.
   The QR code is only for show. Scroll down and choose how the payment should end:

   ![The end of PostFinance's test page with Cancel, Decline and Accept](./img/postfinance-test-payment.webp)

3. Click **Accept**. You are back in the shop, and the order is paid. In CBX, the order's page shows it at **Payment**,
   with PostFinance's number of the payment:

   ![The payment of an order in CBX, paid, with its transaction number](./img/postfinance-order-paid.webp)

4. Try a second order with **Decline** and a third with **Cancel**. Each time you are back in your checkout, with the
   cart as it was, and can click **Pay** again:

   ![The checkout after a cancelled payment](./img/postfinance-cancelled.webp)

5. <a id="test-twint"></a>**TWINT**, if you offer it: switch the shop to CHF, order and choose TWINT. PostFinance's
   TWINT test page opens. It shows the QR code and the code for the app, but no app is needed: choose
   **Simulate Success** or **Simulate Failure**, or **Cancel payment** at the top left. Success makes the order paid in
   CHF; the other two bring you back to the checkout.

   ![PostFinance's TWINT test page with Simulate Success and Simulate Failure](./img/postfinance-twint-test-page.webp)

   Without an active contract the payment fails with "No applicable processor configuration". To test TWINT before the
   contract, give it a test processor in PostFinance:

   1. Open your **Space**, then **Settings**, the tab **Payment**, and click **Processors** below **Payment Options**.
   2. Click **Configure processor**:

      ![The processors of a space, with Configure processor](./img/postfinance-processors.webp)

   3. Choose **TWINT** at **Processor**, click **Continue**, give it a name such as "TWINT test", and choose
      **Sandbox** at **Operation Mode** and **Simulation** at **Sandbox Usage Mode**. Leave the IBAN empty and save.
      PostFinance connects the processor to TWINT by itself:

      ![The TWINT processor in Sandbox and Simulation, with its connector](./img/postfinance-twint-processor.webp)

   The test processor only ever takes test payments. Once the contract is active, PostFinance sets up the one for real
   payments.
6. Test the webhook: pay another order and close the browser window as soon as you clicked **Accept**. The order
   should be paid in the back office shortly after. PostFinance lists what it sent at **Settings**, **General**,
   **Webhook Invocations**.

## Step 7: Go live

1. In PostFinance, apply for the contract and wait until it is active. The back office shows the way in a notice at
   the top. Until then the space has no payment methods for real payments.
2. In CBX, open the provider and switch **Test mode** off. Space, user, key and webhook stay the same.
3. Place one real order with a small amount and check that it is paid, in CBX and in PostFinance.

## In the shop or on PostFinance's page?

| | In the shop | On PostFinance's payment page |
|---|---|---|
| Choosing the method, entering a card | On your payment page, in fields that belong to PostFinance | At PostFinance |
| PostFinance Pay, E-Finance | PostFinance's sign-in opens, then back to the shop | The same |
| A bank's check of a card payment (3-D Secure) | The bank's page can open, then back to the shop | The same |
| Declined or cancelled | Back in your checkout, ready to pay again | The same |
| Look | Your shop's, the card fields PostFinance's | Set in PostFinance |

**Card security (PCI DSS):** in both cases card details go straight to PostFinance and never touch your server. That
usually means the shortest self-assessment, SAQ A. With the fields in your shop, you also have to keep the payment page
safe from foreign scripts: keep your system up to date and add no scripts there you don't need. Your payment
contract says what you have to submit; ask PostFinance if you are unsure.

## Currencies

Each payment goes to PostFinance in the currency of the order, the one the checkout shows. PostFinance offers each
method only for the currencies it takes: TWINT only CHF, the PostFinance methods CHF and EUR, cards those of your card
contract. Before you add a currency to the shop, check in PostFinance that your methods take it.

If customers may choose the currency in your shop (**Settings > Currencies, Taxes and Salutations > Customers may
switch currency in the storefront**), they pay in the currency they chose, also as guests who get an account with their
order. The new account keeps that currency for their next visit. More in [Manage currencies](./manage-currencies.md).

## When something doesn't work

### PostFinance is missing in the checkout

- Open the provider in CBX: **Published** must be on, and **Space ID**, **Application user ID** and
  **Authentication key** must be filled in.
- The PostFinance fields are not there at all? Click **Save** once; they appear after the first save.

### "We couldn't start the payment", also in test mode

Check in this order:

1. **Space ID:** it is the space's number, not the account's (step 1).
2. **Application user ID:** it is the number from the **ID** column, not the space's (step 3).
3. **Authentication key:** copied completely, with the `=` at its end if it has one. In doubt, click **Generate new key**
   on the application user's page and enter the new key in CBX with **Replace**.
4. **Roles:** the application user has **Online Shop** and **Shop System** for this space (step 3).

### "We couldn't start the payment", only with Test mode off

PostFinance offers no payment method for real payments. Either the contract is not active yet, or none of the activated
methods takes your shop's currency. Take **Published** off until the contract is active. **Don't switch Test mode back on
in a shop that is open:** customers could then place paid orders without paying.

### The payment page opens, but says "The payment could not be started"

Something blocks PostFinance's script. Try another browser without ad blocker. If it fails for everybody, ask whoever
runs your server whether it sends a content security policy: it has to allow `https://checkout.postfinance.ch` for
scripts, frames and images.

### Apple Pay shows, but no fields for the card number

No card contract is connected to **Credit / Debit Card** in PostFinance (step 2). Ask PostFinance to activate card
payments for your space.

### TWINT or another method is missing on the payment page

The method is not activated in the space (step 2), or it doesn't take the currency or the amount of the order. With
**Test mode** off, its contract must be active as well.

**TWINT** in particular shows only for orders in Swiss francs. Check the currency of the order: in the checkout the
total reads "CHF".

### TWINT fails with "No applicable processor configuration"

TWINT has no processor in your space: its contract is not active yet. Ask PostFinance, or add a test processor to try it
out ([step 5](#test-twint)).

### The customer paid, but the order stays unpaid

1. In PostFinance, open **Transactions**, **Transactions** and click the payment. Beside its number you see its state. Only
   **Fulfill** counts as paid:

   ![A payment in PostFinance with its number, the state Fulfill and the action Trigger webhook](./img/postfinance-transaction.webp)

   **Completed** or **Authorized** means that PostFinance still holds the delivery decision, for example for a check by
   hand. The order becomes paid when PostFinance releases it.
2. The state is **Fulfill**? Then the message did not arrive. Click **Actions**, **Trigger webhook**: PostFinance sends it
   again. Look at the order in CBX after a minute.
3. Still unpaid? Open **Settings**, **General**, **Webhook Invocations**. If the list is empty, the listener is missing or
   listens to something other than **Transaction** (step 5). If it shows errors, compare the webhook URL with the one in
   CBX, letter by letter.
4. The shop must be reachable from the internet, without a password in front of it.

CBX also asks PostFinance about open payments by itself, every 15 minutes once the [Check on open payments](../getting-started/schedule-the-recurring-scripts.md#check-on-open-payments) script runs, so a missed message is made up for.

### The shop moved to a new address

The webhook URL contains your shop's address. Copy the new one from CBX and enter it in PostFinance at **Webhook URLs**.

## Questions and answers

**Do I need a second space for testing?** No. Test and real payments use the same space, user and key. Only **Test
mode** in CBX changes.

**Can I test with my own card or the PostFinance app?** No, and you don't need to. In test mode you choose the result on
PostFinance's test page.

**Who sees the card details?** Only PostFinance. They reach neither your server nor CBX.

**How do I refund a payment?** In PostFinance: open the payment, click **Refunds** on the right, enter the amount and click
**Refund Online**. A part of the amount is possible too. CBX is not told about it, so note it on the order.

**How do I find an order's payment in PostFinance?** The order's page in CBX shows a **Transaction number** at **Payment**. In
PostFinance, open **Transactions** and enter it at the filter **ID**. The name PostFinance shows, such as
P-0000AAAA0000, is not the order number: an order gets its number only once it is paid.

**Does it matter in which language PostFinance is shown?** No. This guide uses the English names; the globe at the top
right changes the language.

**Can I switch PostFinance off for a while?** Yes, take **Published** off. The settings stay, and orders already paid are
not affected. Choose a quiet moment: a payment under way right then is not recorded while PostFinance is off.

## Good to know

- **Several shops can share a space**, such as a live and a test shop. Each needs its own webhook URL and listener; a
  shop ignores the payments of the other one.
- **An unfinished payment** ends by itself after about half an hour.
- **The look of PostFinance's payment page**, with your logo and colours, is set in PostFinance.
- **Payments by AI agents** are not possible with PostFinance.
