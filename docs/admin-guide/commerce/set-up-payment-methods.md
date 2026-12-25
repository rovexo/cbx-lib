---
sidebar_position: 6
sidebar_label: Set up payment methods
description: Payment options at checkout - pick a provider, enter its credentials, add surcharges, restrict by group or country.
---

# Set up payment methods

> **Audience:** store admins · **Scope:** the payment method form · **Last reviewed:** 2026-12-13

**What this does** — Defines how customers can pay: which payment provider handles each option,
what surcharge (if any) it adds, and who gets offered it. A store typically runs a handful — say
bank transfer, PayPal and a card provider.

## Before you start

Payment methods are a list inside **Settings** - there is no menu entry for them.

## Steps

1. Open **Settings** in the CBX menu and click the heading **Payment Methods** to open that
   section:

   ![The Payment Methods section of Settings](./img/payment-methods.webp)

2. Click a method's title to open it, or **Add** for a new one. The method opens in a dialog over
   Settings:

   ![A payment method bound to a provider](./img/payment-method-provider.webp)

3. The essentials:
   - **Title** per language — what checkout shows ("Bank transfer").
   - **Payment provider** — who handles the money. Choosing one immediately shows that
     provider's own settings right below, no save needed. Fields marked as required are what the
     provider needs before it can take a payment — see
     [Payment providers](./payment-providers.md) for every provider's fields and where its
     credentials come from, and [Set up PayPal](./set-up-paypal.md) for PayPal step by step.
   - The **status note** under the provider's fields tells you where you stand: an orange note
     names what is still missing, a green one confirms the provider is ready.
   - **Active** — offered or not.
4. Optional surcharge — use sparingly, and mind local law:
   - **Static extra charge** plus **Extra charge percentage** of the order; the combined result
     is clamped between **Minimum** and **Maximum Extra Charge**, and taxed per the method's
     **Tax Class**.
5. Optional availability limits:
   - **Available for these customer groups** — e.g. "payment on invoice" for the trade group
     only.
   - **Available for these countries** — the country list is collapsed behind a counter; expand
     it, or type in the filter box to find countries quickly. **Select All** and **Deselect All**
     apply to what the filter currently shows.
6. **Save and Close** - you are back in the list. Drag the methods by their grip into the order
   checkout should present them in.

## What happens next

Checkout offers each active method whose group and country restrictions match the buyer — but
**only if its provider is fully configured**. A half-configured method saves fine (handy while
you wait for credentials) and is simply not shown to customers until the status note turns
green.

When a customer pays, the order first waits on **Awaiting payment**; the provider's confirmation
flips it to **Paid** (or to *Incorrect amount paid* if the amounts disagree). Every attempt is
recorded — see [Track payments](../orders/track-payments.md).

## Good to know

- **The Save button of Settings is not involved.** A method is saved in its own dialog.
- **While Commerce is switched on, the section holds a second list, Payment providers**, below
  the payment methods: the providers that Commerce's quotes and orders are paid through. It
  used to be an entry of the **Commerce** menu; with Commerce switched off the list is not
  shown.

- **Credentials are stored encrypted** and are never shown again: a saved key displays as
  "Stored - ends in ‧‧‧‧1234" with **Replace** (and, on legacy connectors, **Remove**). Leave it
  alone to keep it; click Replace and type a new value to change it.
- Some providers show a note with a **webhook URL to register** in the provider's own dashboard.
  Doing that lets payment confirmations arrive even when the customer closes the browser right
  after paying — worth the two minutes.
- **Test the full round trip** for every online provider in their sandbox/test mode before going
  live: order → pay → order lands on *Paid* → the *Paid* notification email arrives.
- The **Legacy connector** choice remains for methods set up before the provider system; new
  methods should always pick a provider.

## What CBX does with your keys (PCI)

Card-payment rules (PCI DSS) ask a shop to keep as few copies of its payment keys as possible and to
protect each one. CBX does it like this:

- **One copy, encrypted.** Your keys and passwords are stored only on the payment method, encrypted
  with your site's secret. A copy of the database alone does not reveal them.
- **Orders keep no keys.** An order remembers how it was to be paid (the method, test or live mode,
  the fees) but not the keys. When a customer pays - or the payment service confirms a payment - the
  shop reads the keys from the payment method at that moment.
- **Replacing a key works at once.** Because orders keep no copies, a key you replace on the method
  is used from the next payment on, also for orders placed before.
- **Deleting a method ends online payment for its open orders.** An unpaid order whose payment
  method you deleted (or switched to another payment service) cannot be paid online any more. The
  dashboard's setup checklist lists such orders under *Unpaid orders whose payment method is gone* -
  ask those customers to pay another way, or cancel the orders.
- **Never shown, never logged.** The form shows only the last four characters of a stored secret key
  or password. They do not appear in any page, in log files, in the API or in webhooks. (A
  *publishable* key is meant to be public - the card payment page uses it.)
- **Card numbers never reach your server.** They go from the customer's browser straight to the
  payment service. With the payment providers (Stripe, Mollie, PayPal, ...) the customer types them
  on the payment service's own page or fields. The two legacy card connectors (Stripe and Paymill)
  show the card form on your shop's page and hand the number to the payment service's script in the
  browser - that keeps it off your server, but the page itself is then part of your PCI scope
  (SAQ A-EP instead of SAQ A). Prefer the Stripe payment provider for new setups.
- **Changing the site secret.** If your developer changes the site's secret (in Joomla's
  configuration.php; on Magento: the encryption key in app/etc/env.php), the stored keys have to be encrypted again with the new one - with the command
  `configbox:secrets:rotate`. Sign-in backup codes stop working then and people make new ones;
  passkeys keep working.

Updating from an older version removes the keys that older orders kept - nothing to
do on your side.
