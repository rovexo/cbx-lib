---
sidebar_position: 7.7
sidebar_label: Set up Redsys
description: Redsys in the Commerce checkout, step by step - what your bank gives you, the card fields in your shop (inSite), 3-D Secure in your page, Bizum, test payments, going live, refunds and what to do when something does not work.
---

# Set up Redsys

> **Audience:** store admins · **Scope:** Redsys in the Commerce checkout, and what to set up with your bank and in Redsys's portal for it · **Last reviewed:** 2026-12-21

**What this does** — Your customers pay by card, and in Spain by Bizum, through the payment terminal your bank
gives you. Redsys runs the card payments of most Spanish banks. Cards are entered right in your shop, and the
money is taken at once. It reaches your bank account the way your bank's contract says.

**Already set up, and something is wrong?** Go to [When something does not work](#when-something-does-not-work).

**On Magento** this page does not apply: Magento's own checkout takes the payments. Use a Redsys extension for Magento.

![The shop's payment page with Redsys's card fields](./img/redsys-payment-page.webp)

You can try everything right away with Redsys's public test terminal, without a contract. For real payments you
need a contract with your bank. Plan a few days for it.

This page is for stores with **Commerce** switched on. The classic checkout has no Redsys.

## What you need

| | For testing | For real payments |
|---|---|---|
| Terminal | Redsys's public test terminal (below), or the test terminal your bank gives you | Your terminal, from your bank's contract |
| Merchant code, terminal number, secret key | From this page, or from your bank | From your bank, or from Redsys's portal |
| Card fields in the shop (inSite) | Work with the public test terminal | Your bank switches them on, and you list your shop's address in Redsys's portal |
| Currency | Euros | The currency of the terminal. Most terminals are in euros |
| Your store | Reachable for your own browser | Reachable over **https** from the internet |

- **You need three things from your bank:** the **merchant code** (in Spanish *FUC*, nine digits), the **terminal
  number** (mostly 1) and the **secret key** of the terminal (*clave de firma*, 32 characters). Ask for the key
  "SHA-512" or "SHA-256": it is the same key.
- **Ask your bank to switch on inSite and the REST interface** for your terminal. Without inSite, your customers
  can still pay on Redsys's page (see [step 2](#2-enter-the-terminal-in-your-store)).
- **Bizum** needs its own agreement with your bank, for the same terminal.

## How your customers pay

| Way to pay | What happens |
|---|---|
| **Card** | The customer types the card into your payment page and clicks **Pay**. If the bank wants to check that it is them (3-D Secure), the bank's page opens inside your payment page. The money is taken at once |
| **Bizum** | The customer chooses Bizum on your payment page, confirms on Redsys's page with their phone, and comes back to your shop |

Your shop takes the money at once: nothing is reserved first, and there is nothing to collect later.

## 1. Try it with Redsys's public test terminal

Redsys publishes a test terminal that every shop may use. It needs no account and no contract:

| Field | Value |
|---|---|
| Merchant code | `999008881` |
| Terminal | `1` |
| Secret key | `sq7HjrUOBfKmC576ILgskD5srU870gJ7` |

It only works with **Test mode** on **Yes**. No money moves, and anyone may use the same terminal, so do not put
anything real into the payments you test with it.

Your bank can also give you a test terminal of your own, with access to Redsys's test portal. That is the one to
use for checking the portal's settings, such as the notification (step 5).

## 2. Enter the terminal in your store

1. In the CBX menu open **Settings**, section **Payment Methods**. Scroll to the list **Payment providers** and
   click **Add**.
2. Choose **Redsys** as **Provider**.
3. Enter the **Title**, in each of your languages. Customers read it in the checkout, so say what they can pay
   with, for example "Card or Bizum".
4. Click **Save**. **Only now Redsys's own fields appear** at the bottom of the form.
5. Enter the **Merchant code**, the **Terminal** and the **Secret key**.
6. **Customers enter their card:** leave **In the shop**. Choose **On Redsys's payment page** only if your bank
   does not offer inSite: then customers pay on Redsys's page and come back.
7. **Offer Bizum:** **Yes** only if your bank switched Bizum on for this terminal.
8. Leave **Test mode** on **Yes**, set **Published** to **Yes**, and save again.

![Redsys's settings in the store](./img/redsys-settings.webp)

Once saved, the key is stored encrypted and never shown again. To change it, click **Replace**.

## 3. Make test payments

In test mode no money moves, but the order counts as paid. **So test before the shop opens, or at a quiet time, and
don't deliver test orders.**

Use a private browser window, so that you see your shop as customers do. Prices must be in euros.

**Pay by card:**

1. Put something in the cart, go to the checkout, choose Redsys's entry and click the **Pay** button. The payment
   page opens.
2. Enter the card **4548 8100 0000 0003**, the date **12/49** and the code **123**.
3. Click **Pay**. You see the finished order. It is marked as paid.

Other test cards, all with the date 12/49 and the code 123: `4918 0191 6003 4602` (Visa, with the bank's hidden
check first), `5576 4415 6304 5037` (Mastercard). Real cards do not work in test mode, and test cards do not work
with real payments.

**Then try what customers do when things go differently:**

- **The code 172 instead of 123:** the bank declines. The payment page says so, and no money was taken. Enter the
  card again with 123 and pay: there is one order, not two.
- **Leave the card number empty and click Pay:** the page asks for the card number. Nothing goes to Redsys.
- **Bizum:** Pay opens Redsys's page, which passes you on to Bizum. Cancel there, and the checkout says that the
  payment was cancelled and no money was taken. The cart is still there, and you can pay again.

**The bank's question (3-D Secure challenge):** the card 4548 8100 0000 0003 with the code **999** makes the bank
ask. **Confirm with your bank** opens inside your payment page with the bank's page in it. With real cards that is
the customer's bank. In Redsys's test environment it is a simulator of Redsys's, which sometimes does not load: if
the frame stays empty, that is Redsys's test environment, not your shop. The same goes for Bizum's test page, which
opens after Redsys's page.

## 4. Ask your bank for what Redsys needs

Your bank sets up the terminal; most of its settings are the bank's to switch. Send it this list once, when you
sign the contract or when you switch from another payment module:

- the **merchant code** (FUC), the **terminal number** and the terminal's **secret key** (*clave de firma*,
  SHA-256), for a test terminal and for the live one;
- **inSite** and the **REST interface** switched on for the terminal;
- the **online notification** switched on as **HTTP**, synchronous or asynchronous;
- your shop's address listed under **Dominios inSite permitidos**, if you may not do it yourself;
- **Bizum** for the same terminal, if you want to offer it;
- a **user for Redsys's administration portal**, for the test terminal and for the live one.

Ready to send, in Spanish:

> Para nuestra tienda online necesitamos, para un terminal de pruebas y para el terminal real: el número de comercio
> (FUC), el número de terminal y la clave de firma SHA-256; inSite y la conexión REST activados; la notificación
> online por HTTP (síncrona o asíncrona) activada; el dominio de nuestra tienda en "Dominios inSite permitidos";
> [Bizum activado en el mismo terminal;] y un usuario para el portal de administración de Redsys.

## 5. Set up the terminal in Redsys's portal

### Sign in

Redsys's administration portal is called **AdminCanales**. Sign in with the user your bank gave you:

| | Address |
|---|---|
| Live terminals | `https://canales.redsys.es/admincanales-web/index.jsp` |
| Test terminals | `https://sis-t.redsys.es:25443/admincanales-web/index.jsp` |

The test portal says so in a yellow bar at the top: operations there move no money. To read the portal in English,
choose **EN** in the language menu above the sign-in box (it also has Spanish, Catalan, French, Portuguese and
German).

![Redsys's administration portal: the sign-in page of the test portal, in English](./img/redsys-portal-sign-in.webp)

What you see after signing in depends on what your bank set up for your user. If a setting below is not there for
you, your bank makes it: the list in step 4 asks for all of it.

### The secret key

The key is with the terminal's data. Test and live terminals have keys of their own, so copy each from its own
portal. If you cannot see the key, your bank sends it to you.

### The card fields' allowed addresses

Redsys shows its card fields only on the websites listed under **Dominios inSite permitidos**. Enter your shop's
address there, for example `www.example.com`, for the live terminal and for your test terminal. The public test
terminal (step 1) works on every address.

### The notification

Bizum and Redsys's payment page end on Redsys's side. Redsys then tells your store how the payment went, even when
the customer closes the browser. Your store gives Redsys its address with every payment: the terminal only has to
send it. Set the terminal's online notification (*notificación online*) to **HTTP**, synchronous or asynchronous.

The **Notification URL** in your store's Redsys settings shows the address, for reference. You do not have to
enter it in the portal. A card payment in your shop normally ends in your shop, without the notification. If the
connection to Redsys breaks right after the money was taken, the notification still places the order.

**Keep the notification on: for Redsys it is the only way back.** Other providers can also be asked about a
payment: the [Check on open payments](../getting-started/schedule-the-recurring-scripts.md#check-on-open-payments)
script does that every 15 minutes. Redsys offers no such question to your store, so for a payment on Redsys's page
whose customer closes the browser, only Redsys's notification places the order.

### The portal's words

Redsys's portal, its e-mails and your bank use these words, often in Spanish:

| Word | What it means here |
|---|---|
| *Comercio*, *número de comercio*, *FUC* | Your merchant code, nine digits |
| *Terminal* | The terminal number, mostly 1. Each terminal has one currency |
| *Clave de firma*, *clave SHA-256* | The secret key. Your store asks for it as "SHA-512": the same key |
| *Dominios inSite permitidos* | The websites that may show Redsys's card fields |
| *Notificación online* | Redsys's message to your store about a payment that ended on Redsys's side |
| *Pedido*, *número de pedido* | Redsys's order number: twelve digits, your store's transaction number for the payment |
| *Autorización*, *autorizada* | A payment that went through |
| *Denegada* | Declined by the customer's bank |
| *Devolución* | A refund |
| *Entorno de pruebas* | Redsys's test environment |

## 6. Go live

1. Make sure your bank switched on inSite (and Bizum, if you offer it), and that step 5 is done for the live
   terminal: your shop's address allowed, the notification on.
2. In your store open the Redsys entry. Enter the live **Merchant code** and **Terminal**, click **Replace** at
   the **Secret key** and paste the live key. Set **Test mode** to **No** and save. **Change them together:** the
   test terminal's key does not work in live mode, and the live key not in test mode.
3. Buy something small with a real card, and refund it in Redsys's portal (see [Refunds](#refunds)).

## How a payment goes

| What happens | What the customer sees | The order |
|---|---|---|
| Paid | The finished order | Placed and paid |
| The bank asks the customer (3-D Secure) | **Confirm with your bank**, with the bank's page inside your payment page | Placed and paid once the bank says yes |
| Card declined | "The card was declined. No money was taken." on the payment page. The card fields are ready again | Not placed. The customer can pay again right there |
| Cancelled on Redsys's page (Bizum) | The checkout, with a note that the payment was cancelled | Not placed. The cart is kept |
| Paid on Redsys's page, then the browser closes | Nothing more | Placed all the same: Redsys tells your store ([the notification](#the-notification)) |

Every attempt is recorded with the order. The transaction number in your store is Redsys's order number, twelve
digits: search for it in Redsys's portal to find the payment.

## When customers pay on Redsys's page

Bizum, and every payment when **Customers enter their card** is **On Redsys's payment page**, ends on Redsys's own
page. Your payment page comes first; **Pay** leads to Redsys's page, which shows your terminal and the amount:

![Redsys's payment page](./img/redsys-hosted-page.webp)

Redsys's page also shows the other ways your bank switched on for the terminal; on the public test terminal those
are PayPal and Google Pay. Your store takes whatever Redsys reports as paid.

A declined card stays on Redsys's page, which asks for another card:

![Redsys's page after a declined card](./img/redsys-hosted-declined.webp)

After **Cancel**, and after a payment that went through, Redsys shows a page of its own. **Continue** leads back to
your shop: to the checkout with a note that nothing was paid, or to the finished order.

![Redsys's page after Cancel](./img/redsys-hosted-cancelled.webp)

![Redsys's page after a payment that went through](./img/redsys-hosted-paid.webp)

Customers who close the browser instead of clicking **Continue** get their order all the same: Redsys's
notification places it ([step 5](#the-notification)).

## Card data and PCI DSS

PCI DSS is the card industry's security standard. Every shop that takes cards answers a questionnaire about it.

Each card field on your payment page is a small frame that comes from Redsys (inSite). The card number goes from the
customer's browser straight to Redsys. Your store never receives, sees or stores it: it gets a one-time reference
to charge. That keeps your part small: shops that use a provider's own fields normally fill in the **shortest
questionnaire, SAQ A**. Your bank decides which one applies to you, so ask it if it wants proof.

What stays your job: use https on the whole site, keep your site and its extensions up to date, and put only
scripts you trust on it.

## Refunds

Sign in to Redsys's portal ([step 5](#sign-in)), find the payment by its order number (the transaction number in your
store, twelve digits) and refund it there (*devolución*), in full or in part. Your store does not learn about a refund
from Redsys. Update the order in your store yourself.

## When something does not work

| What you see | Why, and what to do |
|---|---|
| There are no fields for the merchant code and key | Choose **Redsys** as **Provider** and click **Save** first. The fields appear after that |
| Redsys is not in the checkout | Open the entry in your store: is **Published** on **Yes**, are the merchant code, the terminal and the key stored? |
| The card fields stay empty or do not appear | Your shop's address is not under **Dominios inSite permitidos** ([step 5](#the-card-fields-allowed-addresses)), or your bank has not switched inSite on. Or Redsys's script did not load: an ad blocker, or a security setting of your site (Content Security Policy) that does not allow `sis.redsys.es` |
| The page says that the payment did not work, at once | Usually the key and **Test mode** do not fit together, or the merchant code, the terminal and the key are of different terminals. CBX writes Redsys's error code to the error log in the server's log folder (see [Data protection](../settings/data-protection-gdpr.md)): ask whoever runs your server to look there for the time of the payment. **SIS0042** is a wrong key |
| Bizum is not offered | Bizum is offered only for orders in euros, and only with **Offer Bizum** on **Yes** |
| Bizum is offered, but Redsys's page shows no Bizum | Your bank has not switched Bizum on for this terminal |
| A customer paid on Redsys's page, but there is no order | The notification is off ([step 5](#the-notification)), or Redsys cannot reach your store: it must be open to the internet, without a password |
| Real customers' cards are declined | The customer's bank says no, your store only passes it on. Redsys's portal shows the reason. The customer tries another card |

## Questions and answers

**Does the customer leave my shop?** Not for a card: the bank's page opens inside your payment page. For Bizum,
yes, for the confirmation on Redsys's page. It leads back by itself.

**Is the money reserved first and taken later?** No. Your shop takes it at once, as one sale.

**Can I use Redsys beside other providers?** Yes. Every published provider is a choice of its own in the checkout.

**Are Apple Pay and Google Pay included?** Not in your payment page. On Redsys's page (Bizum, or the setting **On
Redsys's payment page**) Redsys shows the ways your bank switched on for the terminal, which may include Google Pay.

**Which language do the card fields have?** The labels and the messages around the fields are your shop's. Redsys's
page for Bizum and the bank's page take the customer's language where they have it.

**Can I change the look?** The card fields take your shop's font and colors by themselves. A developer can change
them further.

`Developers: the event cbx:redsys-options and the template part redsys.php, in docs/customization/storefront/checkout-and-quotes.md (Redsys).`

**Can I test on my own computer?** Yes, with the public test terminal. Redsys cannot send its notification to a
local store, so close the browser only after you are back in the shop.

**What does Redsys cost?** Your bank charges per payment, as your contract says.
