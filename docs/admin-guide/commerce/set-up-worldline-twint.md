---
sidebar_position: 7.6
sidebar_label: Set up TWINT (Worldline)
description: Take TWINT payments on your own payment page with Worldline Direct - what to create in Worldline's Merchant Portal, what to enter in CBX, how to test and how to go live.
---

# Set up TWINT (Worldline)

> **Audience:** store admins, with access to your company's Worldline Direct account · **Scope:** TWINT through
> Worldline Direct as a payment provider of Commerce · **Last reviewed:** 2026-12-23

**What this does** — Your customers pay with the TWINT app without leaving your shop. On your payment page they press
**Pay**, a QR code and a short code appear, and they scan the QR code with the TWINT app or type the code into it. They
confirm in the app, and the page moves on to the order by itself. The order becomes **Paid** as soon as Worldline reports
the money as collected.

TWINT takes **Swiss francs only**. The checkout offers it for orders in CHF and leaves it out for orders in any other
currency.

## Before you start

- **A Worldline Direct account** with TWINT. A free test account is made in a few minutes at
  [signup.direct.preprod.worldline-solutions.com](https://signup.direct.preprod.worldline-solutions.com/). TWINT itself
  is switched on by Worldline's support, also in the test account (step 2).
- **Swiss francs (CHF)** as a currency of your shop, published, and customers who order in CHF: their preferred
  currency, or the currency switcher in the storefront.
- **Commerce switched on** in CBX.
- **Joomla or WordPress.** On Magento, Magento's own checkout takes the payments.
- About 15 minutes, plus the time Worldline's support takes to switch TWINT on.

**Already set up, and something is wrong?** Go to [When something doesn't work](#when-something-doesnt-work).

**TWINT through PostFinance or Mollie instead?** Both offer TWINT too, with the QR code on their own page: the customer
leaves your shop to pay. See [Set up PostFinance Checkout](./set-up-postfinance-checkout.md) and
[Set up Mollie](./set-up-mollie.md). Choose Worldline when the payment should stay on your page.

You collect four things in Worldline's Merchant Portal and enter them in CBX:

| In Worldline | In CBX |
|---|---|
| Your **PSPID** (shown at the top right of every page) | **Merchant ID (PSPID)** |
| The **API key** | **API key** |
| The **Secret key** of the API key | **API secret** |
| The **Webhook key** and its **Secret** (optional, recommended) | **Webhook key**, **Webhook secret** |

Test and live accounts are separate, each with its own PSPID and keys. Set up the test account first.

## 1. Sign in to the Merchant Portal

Test account: [merchant-portal.preprod.worldline-solutions.com](https://merchant-portal.preprod.worldline-solutions.com).
Live account: the address Worldline gave you with the contract. Your **PSPID** is shown at the top right of the pages
(in the pictures below it reads `yourshop`).

The portal's menu on the left has everything this page needs: **Developer** (API keys and webhooks), **Business**
(payment methods) and **Transactions** (payments and refunds).

## 2. Have TWINT switched on

Open **Business**, **Payment methods**. The list is long and alphabetical: scroll down to **TWINT** and open it with
the arrow on the right. Until it is active, it says **Fill in your details to activate**:

![TWINT in the Merchant Portal's payment methods, not yet active](./img/worldline-twint-activate.webp)

Click **submit a request to our support team** and ask for TWINT on your PSPID. Write it like this, so that support
switches on the right thing:

> Please activate TWINT (payment product 5407) for PSPID *yourshop* in the test environment, for server-to-server
> payments with the QR code shown on our own page (SHOW_FORM), and the TWINT simulator for testing.

For a live account, Worldline may ask you to sign a TWINT contract. Once TWINT shows **Active** with its switch on, go
on.

You can do steps 3 to 6 while you wait.

## 3. Create an API key

Open **Developer**, **Payment API**. The list shows the keys you have, with their status and expiry date:

![The Merchant Portal's Payment API page with one API key](./img/worldline-api-keys.webp)

Click **Add API key**. Give it a **Label** you recognise, for example the shop's name, choose the **Validity (years)**
and click **Create**:

![Creating an API key: label and validity](./img/worldline-create-api-key.webp)

The window then shows the **API key** and its **Secret key**. **Copy the secret key now**: Worldline shows it once. Keep
the window open until step 5, or put the key in your password manager. The API key itself stays in the list, with a
copy button next to it.

Note the **Expiration Date**. Before it, make a new key and enter it in CBX; payments stop on the day the old key
expires.

## 4. Create the webhook keys (recommended)

With webhooks Worldline tells your shop about a payment by itself, so a payment arrives even when the customer closes the
browser before the page moved on.

Open **Developer**, **Webhooks**:

![The Merchant Portal's Webhooks page: keys at the top, endpoints below](./img/worldline-webhooks.webp)

1. Click **Generate a new webhook key** and **Confirm**. The page shows the **Webhook ID** and the **Secret webhook key**.
   Copy both right away: the secret is shown only once, and only for about a minute. In CBX the Webhook ID goes into
   **Webhook key** and the secret into **Webhook secret**. You don't need **Save my webhook key**: it is for a key pair
   of your own and asks for an API key.
2. Click **Add webhook endpoint**, paste the **Webhook URL** that CBX shows in the payment method's settings (step 5) as
   **Endpoint url** and click **Confirm**:

   ![Adding the shop's webhook address as an endpoint](./img/worldline-webhook-endpoint.webp)

Worldline can only reach a shop that is on the internet with `https://`. CBX also sends this address along with every
payment it starts, so payments are reported even before the endpoint is added; the endpoint keeps it working for
everything else Worldline reports, such as refunds made in the portal. A new pair of webhook keys replaces the old pair
at once: enter the new ones in CBX right away.

## 5. Add the payment method in CBX

1. Open the payment methods: **Settings**, **Payment Methods**, section **Payment providers**, **Add**.
2. Choose **TWINT (Worldline)** and click **Save**. Its fields appear.
3. Enter a **Title** per language. It is what customers read in the checkout, for example "TWINT".
4. Enter **Merchant ID (PSPID)**, **API key** and **API secret**, and the **Webhook key** and **Webhook secret** if you
   made them in step 4.
5. **Test mode** on for the test account, off for the live account. Test mode decides which of Worldline's two
   environments CBX talks to, so it must match the account the keys come from.
6. **Published** on, **Save**.

![The form of TWINT (Worldline) in CBX after the first save](./img/worldline-new-provider.webp)

The secrets are stored encrypted. After saving the form shows **Stored**, with the last characters, instead of the key.
To change a key, use **Replace**.

## 6. Pay once in test mode

1. In the storefront, switch to CHF (or sign in as a customer whose preferred currency is CHF), put a product in the cart
   and open the checkout. **TWINT** is among the payment methods.
2. Choose it and click **Pay**. The payment page opens in your shop and says what happens next.
3. Click **Pay** there. A QR code and a code appear.
4. In the test environment Worldline's TWINT simulator answers instead of a phone: within a minute the payment is
   approved by itself and the page moves on to the order, which shows **Paid**. The code is always the same there.

![The shop's payment page with Worldline's QR code and the code to type in](./img/worldline-shop-payment-page.webp)

Worldline's simulator decides by the amount, so a test order for one of these totals ends differently:

| Order total in CHF | What the simulator does |
|---|---|
| 43,200.00 | The customer cancels in the app |
| 42,200.00 | The code expires |
| 41,200.00 | The payment is declined |
| any other | Approved |

These totals work on a new test account without any setting. If one does not behave as listed, ask Worldline's support.

## 7. Go live

1. Get your live PSPID and do steps 2 to 4 in the live Merchant Portal.
2. In CBX, enter the live PSPID and keys with **Replace**, switch **Test mode** off and save.
3. Pay a small real amount with your own TWINT app, then refund it (below).

## Refunds

Refund in the Merchant Portal: **Transactions**, **Online**, open the payment, **Refund**. Worldline takes full, partial
and several refunds for one payment, and sends the money back to the customer's TWINT account. Your store does not learn
about a refund from Worldline. Update the order in your store yourself.

## What the customer sees

- **On a computer:** the QR code next to the code. They scan the QR code with the TWINT app on their phone.
- **On a phone:** the code first. They open the TWINT app, choose to enter a code and type it in. The QR code is still
  there for a second device.
- While they confirm, the page says it is waiting. After five minutes without an approval the code counts as expired: the
  page offers **Show a new code**, and CBX ends the old payment at Worldline before it makes a new one.
- Declined or cancelled in the app: the page says that no money was taken, and **Pay** makes a new code.
- **Back to checkout** at the top leads back to the checkout, where the customer can choose another payment method.

## When something doesn't work

### TWINT is missing in the checkout

- The order is not in Swiss francs. TWINT is offered for CHF only: check the currency the customer sees.
- Open the payment method in CBX: **Published** must be on, and **Merchant ID**, **API key** and **API secret** filled in.
- The fields are not there at all? Click **Save** once; they appear after the first save.

### "The payment could not be started"

Look at the error log in CBX (**System**, **Logs**, channel `error`): it names what Worldline answered.

1. **ACCESS_TO_MERCHANT_NOT_ALLOWED** or **403**: the PSPID, the API key and the secret don't belong together, or they
   are from the other environment. Check **Test mode** (step 5), and copy the PSPID from the top right of the Merchant
   Portal.
2. **The API key expired** (a year after it was made): make a new one (step 3) and enter it with **Replace**.
3. **TWINT is not active** for the PSPID: see step 2.
4. The server's clock is more than five minutes off: Worldline refuses requests with a wrong time. Ask whoever runs
   your server to sync it.

### The customer approved in the app, but the order stays unpaid

1. In the Merchant Portal open **Transactions**, **Online** and the payment. Its status **Captured** means the money was collected.
2. The page keeps asking Worldline while the customer waits. A customer who closed the page is caught by the webhook
   (step 4), and without it by CBX's own housekeeping, which asks Worldline about open payments by itself.
3. With webhooks: open **Developer**, **Webhooks** and compare the endpoint with the **Webhook URL** in CBX, letter by
   letter. The **Webhook key** and **Webhook secret** in CBX must be the ones of the current webhook keys; a new pair
   replaces the old one at once.

### The QR code does not appear, the page sends the customer to Worldline instead

Worldline answered with a page of its own instead of the code. The payment still works: the customer pays on
Worldline's TWINT page and comes back. If it happens every time, ask Worldline's support to enable the TWINT QR code for
server-to-server payments on your PSPID.

## For developers

A store changes the request to Worldline with the observer event `onCbxWorldlinePaymentRequest(&$request, $ctx)`, the
payment page part with an override of `templates/commerce2payment/worldlinetwint.php` in the customization folder, and
listens to `cbx:twint-code-shown` / `cbx:twint-code-expired` in the browser. Details:
[Payment connectors](../../customization/com_configbox_payment_connectors.md).
