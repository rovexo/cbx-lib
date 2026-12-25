---
sidebar_position: 7.3
sidebar_label: Set up Klarna
description: Offer Klarna in your shop - open a test account, create the API key, enter it in CBX, make a test purchase, go live and fill in your details in Klarna's portal. With answers to the questions that come up.
---

# Set up Klarna

> **Audience:** store admins, with access to your company's Klarna account · **Scope:** Klarna as a payment provider of Commerce · **Last reviewed:** 2026-12-21

**What this does** — Your customers pay now, later or in instalments with Klarna, without leaving your shop: Klarna's
window opens over your payment page. The order becomes **Paid** as soon as Klarna has approved the purchase, also if the
customer pays Klarna later.

## Before you start

- **Commerce switched on** in CBX. Without Commerce, see [Klarna without Commerce](#klarna-without-commerce).
- **Joomla or WordPress.** On Magento, Magento's own checkout takes the payments: use a Klarna extension for Magento.
- About 15 minutes for the test. You need no contract with Klarna for it.
- **Do you make products to order, or ship later than 24 hours after the order? Ask Klarna before you go live.** CBX
  collects the money at purchase, not when you ship. Klarna allows that without asking only for goods that leave within
  24 hours, services, digital products and vouchers. For everything else you need Klarna's explicit approval for
  *automatic capture*.
- **Do you sell to companies?** Klarna is made for private customers. If the billing address has a company name, Klarna
  usually offers nothing. Offer companies another way to pay, such as invoice or card.

**Already set up, and something is wrong?** Go to [When something doesn't work](#when-something-doesnt-work).

Klarna has two separate worlds, each with its own sign-in and its own keys:

| | For | Where you sign in | In CBX |
|---|---|---|---|
| **Playground** | Testing, no money moves | `portal.playground.klarna.com` | **Test mode: Yes** |
| **Production** | Real payments | `portal.klarna.com` | **Test mode: No** |

A key from one never works in the other.

## Step 1: Open a Klarna test account

Have you got one already? Go to step 2.

1. Go to `docs.klarna.com` and click **Partner Portal** at the top right.
2. Choose **Playground** and click **Sign up**. The page is for a European test account; for the US or Australia, use the
   link on the same page.
3. Enter your e-mail address and click **Sign-up**.
4. Klarna sends you an e-mail. Click **Activate account** in it, accept the terms, choose a password and enter your name.
5. Sign in at `portal.playground.klarna.com`.

## Step 2: Create the API key

The *API key* is the username and password your shop signs in to Klarna with. It is not your own sign-in.

1. In Klarna's portal, click **Settings** on the left, then **Klarna API Keys**.
2. Click **Generate new Klarna API key**:

   ![The page Klarna API Keys in Klarna's portal, with the button Generate new Klarna API key](./img/klarna-api-keys.webp)

3. Click **Download as .txt**. **Klarna shows the password only this once.**
4. Check that the file is on your computer, switch on **I've saved the credentials on my device.** and click **Close**.

The file holds a **username** and a **password**. Keep it as safe as a password and don't send it by e-mail. Lost it?
Generate a new key; the old one can be switched off with **Disable**.

## Step 3: Enter the key in CBX

1. Open **Settings** in the CBX menu, section **Payment Methods**, and go to the list **Payment providers** below the
   payment methods.
2. Click **Add** and choose **Klarna** at **Provider**.
3. Enter a **Title** per language. It is what customers see in the checkout; "Klarna" is enough.
4. Leave **Test mode** on **Yes** and click **Save**:

   ![A new payment provider in CBX with Klarna chosen, before the first save](./img/klarna-new-provider.webp)

   **Klarna's fields appear only after this first save.**
5. Enter the **API username** and the **API password** from Klarna's file:

   ![Klarna's settings in CBX: API username, API password and Region](./img/klarna-settings.webp)

6. At **Region**, choose where your Klarna account is: **Europe**, **North America** or **Oceania**.
7. Switch **Published** to **Yes** and click **Save and close**. The password is stored encrypted; from now on CBX only
   shows its last characters.

There is no address to enter at Klarna. CBX gives it to Klarna with every payment.

## Step 4: Make a test purchase

With **Test mode** on, no money moves, but the order counts as paid. **So test before the shop opens, or at a quiet
time, and don't deliver test orders.**

**Never use real personal data for a test.** Klarna has test customers for this:

| | Austria | Germany |
|---|---|---|
| **Phone, purchase approved** | `+436762600456` | `+4917614284340` |
| **Phone, purchase declined** | `+436762600745` | `+4917610927312` |
| E-mail, approved | `customer+at@klarna.com` | `customer+de@klarna.com` |
| E-mail, declined | `customer+at+denied@klarna.com` | `customer+de+denied@klarna.com` |
| Address | Test Street 13, 1060 Wien | Test Street 13, 10178 Berlin |
| Date of birth | 10 July 1970 | 10 July 1970 |
| Code by SMS | `123456` | `123456` |

For other countries, see **Sample customer data** on `docs.klarna.com`.

1. Put something in the cart and go to the checkout. Use an address in Austria or Germany **without a company name** and
   choose **Klarna**:

   ![Klarna among the ways to pay in the checkout](./img/klarna-checkout.webp)

2. Click **Pay**. The payment page of your shop opens. Click **Pay** there too:

   ![The payment page of the shop with Klarna](./img/klarna-payment-page.webp)

3. Klarna's window opens. Enter the phone number from the table, click **Continue** and enter the code `123456`:

   ![Klarna's window asking for the phone number](./img/klarna-window-phone.webp)

4. Choose **Pay later** (German: **Später bezahlen**), go on and confirm the purchase. Klarna shows the window in the
   language of the customer's country:

   ![Klarna's window with the ways to pay, here in German](./img/klarna-window-choose.webp)

5. The window closes and your shop shows the order. In CBX, the order's page has the payment at **Payment**:

   ![The payment of an order in CBX: Klarna, Paid, with its transaction number](./img/klarna-order-paid.webp)

6. In Klarna's portal, open **Order manager** and click **Search orders**. The same order is there as **Fully Captured**,
   which means that the money is collected.

Now try what happens when it doesn't work:

- **Close Klarna's window** with its ✕. Your payment page says "You cancelled the payment." and **Pay** works again:

  ![The payment page after Klarna's window was closed](./img/klarna-window-closed.webp)

- **Use the phone number for a declined purchase** and choose **Pay later**. Klarna says no in its window. The ✕
  on that message only leads back to Klarna's other ways to pay. To stop, close the whole window, then click the ✕ at
  the top right of your darkened shop page: **Pay** works again. Or click **Back to checkout**: the cart is as it was,
  and another way to pay can be chosen.

## Step 5: Go live

1. Sign the agreement with Klarna for the countries you sell to, with the approval for automatic capture if you need it.
2. Klarna sends you an e-mail to activate your sign-in to the **production** portal.
3. Create an API key there, as in step 2.
4. In CBX, open the provider. Enter the new **API username**, click **Replace** at **API password** and enter the new
   password, and set **Test mode** to **No**. **Change all three together.**
5. Place one real order with a small amount. Check it in CBX and in Klarna's production portal, then refund it there.

Klarna pays you according to your agreement. You find the payouts in Klarna's portal under **Settlements**.

## Step 6: Fill in your details in Klarna's portal

The shop takes payments without this step. What you enter here is what your customers see in Klarna's app and
what lets your team work with Klarna. Do it in the **production** portal; in the playground nobody sees it.

### Your name and logo: Brand manager

Customers see your shop in Klarna's app, in its e-mails and on their statements. Without a name and a logo there,
a customer may not recognise a payment, and asks Klarna or their bank instead of you.

1. Click **Brand manager** on the left.
2. Enter your **Brand name**, the name customers know your shop by, and your **Homepage**.
3. At **Logo**, upload your logo: PNG or JPEG, square, at least 256 × 256 pixels. The larger picture is optional.
4. Click **Save**.

![Klarna's Brand manager with brand name, homepage and logo](./img/klarna-portal-brand-manager.webp)

### Your contact details: Customer Service Information

Customers who have a question about a purchase open Klarna's app first. With your contact details there, they reach
you directly.

1. Click **Settings**, then **Customer Service Information**.
2. At **Market**, choose **Global** to enter the details once for every country, or one country.
3. Enter at least the **Customer Service email**. Add a phone number, a contact form or chat if you have them.
4. At **Return policy information**, enter the address of your return policy and the number of days customers have
   to return goods.
5. Click **Save & publish**.

![Klarna's Customer Service Information with market and contact details](./img/klarna-portal-customer-service.webp)

### Disputes: Klarna's question when a customer complains

When a customer tells Klarna that goods didn't arrive, were wrong or were returned, Klarna opens a **dispute** and
asks you for your side, with a deadline. **A dispute you don't answer in time is decided against you**, and Klarna
takes the money back.

1. Click **Disputes** on the left. The first time, Klarna asks for the e-mail address its dispute messages go to and
   for a language. Use an address that is read every working day, such as your customer service, not a personal one.
2. Accept the terms and sign up.
3. When a dispute comes in, answer it under **Disputes**, **Open disputes**, with proof such as the tracking number
   of the parcel.

The customer was right? Refund the order in the **Order manager** (see [Refunds](#refunds)) and say so in the dispute.

### Colleagues: User manager

Everyone who works with Klarna gets their own sign-in. Don't share yours.

1. Click **User manager** on the left, then **Invite user**.
2. Enter the colleague's e-mail address and choose the store.
3. Switch on what they need, and nothing more:

   | Who | Switch on |
   |---|---|
   | Customer service | **Order manager**, **Disputes** |
   | Bookkeeping | **Settlements** |
   | Whoever looks after the shop's technology | **Settings**, **Developer logs** |
   | You, the owner | **Admin**: everything, including inviting others |

4. Click **Send invite**. The colleague gets an e-mail and chooses their own password.

![Inviting a user in Klarna's portal: e-mail address, store and permissions](./img/klarna-portal-invite-user.webp)

When someone leaves, remove their sign-in in the **User manager** the same day. The API key in CBX is not tied to a
person and keeps working.

### Your bank account: Bank account details

Klarna pays out to the account in your agreement. To change it, go to **Settings**, **Bank account details**. The page
works once Klarna has finished your onboarding; in the playground it stays empty.

### What CBX doesn't need

You can leave these parts of the portal alone. CBX works without them:

| In the portal | Why you don't need it |
|---|---|
| **Client identifier** | For Klarna's own website tools. CBX gets what Klarna's window needs with every payment. |
| **SFTP Credentials** | For downloading settlement files automatically, if your bookkeeping wants that. |
| **On-site messaging**, **Express Checkout**, **Sign in with Klarna** | Klarna's own buttons and banners. CBX doesn't show them. |
| **In-store** | Klarna in a shop with a till. |
| **Supplementary data**, **Integration guides** | For developers who build their own connection to Klarna. |
| **Webhooks or notification addresses** | There is no setting for them. CBX gives Klarna its address with every payment. |

## Countries and currencies

Klarna takes an order only if **the customer's country, its own currency and your agreement** fit together:

| Customer in | Currency of the order |
|---|---|
| Austria, Germany and other euro countries | Euro |
| Switzerland | Swiss francs |
| Sweden, Norway, Denmark | The country's krona or krone |
| United Kingdom | Pounds |

Every other country works the same way: its own currency, and an agreement with Klarna for that country.

An Austrian customer who pays in Swiss francs is not offered Klarna. It is the country of the **billing address** that
counts.

CBX shows Klarna in the checkout to every customer. Where it doesn't fit, the customer gets "Klarna is not available for
this order. Please choose another payment method." after clicking **Pay**, and stays in the checkout. So offer at least
one other way to pay.

## Refunds

Refunds are made in Klarna's portal. CBX doesn't send them and isn't told about them, so note a refund on the order.

1. In CBX, open the order and copy the **Transaction number** at **Payment**.
2. In Klarna's portal, open **Order manager**, paste it into the search field, click **Search orders** and open the order.
3. Click **Refund**:

   ![An order in Klarna's portal with the button Refund](./img/klarna-order.webp)

4. Confirm the whole amount, or click **Refund amount** to enter a part of it.

Klarna gives the customer the money back or lowers their invoice.

## When something doesn't work

### Klarna is missing in the checkout

Open the provider in CBX. **Published** must be on **Yes**, and **API username** and **API password** must be filled in.
Klarna's fields are not there at all? Click **Save** once; they appear after the first save.

### "Klarna is not available for this order"

The key works, but Klarna has nothing to offer for this order or customer. The usual reasons, in this order:

1. The billing address has a **company name**.
2. The order is not in the **currency** of the customer's country.
3. Your agreement doesn't cover the customer's **country**.
4. The **amount** is below or above what Klarna allows in that country.
5. Klarna doesn't want to serve **this customer**. Klarna doesn't tell shops why; the customer can ask Klarna.

Try it with an address in your own country, without a company name. If that works, the setup is right.

### The payment can't be started, for every order

The key and the settings don't match. Check in this order:

1. **Test mode:** **Yes** needs a key from the playground, **No** one from production.
2. **Region:** where your Klarna account is, not where the customer lives.
3. **API username and password:** both from the same file, copied completely. In doubt, generate a new key and enter both.
4. In Klarna's portal, **Settings**, **Klarna API Keys**: the key must be **Active**. Klarna switches off a key that was
   not used for two months, and deletes it once it has been switched off for ten. Klarna says so at the top of that
   page (see the picture in [step 2](#step-2-create-the-api-key)). If yours is switched off, generate a new one.

### The customer sees a dark page with "Don't see the Klarna window?"

![The payment page behind Klarna's dark layer](./img/klarna-overlay.webp)

Klarna's window is open, but behind another window, or the browser blocked it. **Continue** brings it up. The ✕ at the top
right ends the attempt, and **Pay** works again.

### Klarna's window doesn't open, or nothing happens after it closes

- Try another browser without ad blocker.
- If it fails for everybody, give these two points to whoever runs your server:
  - A *content security policy* has to allow Klarna: `https://x.klarnacdn.net` for scripts, styles, fonts, images and
    frames, `https://*.klarna.com` for scripts, frames and connections, `https://*.klarnaevt.com` for connections and
    images. Klarna's current list is on `docs.klarna.com`, page **Browser security configuration**.
  - CBX sends the payment page with the header `Cross-Origin-Opener-Policy: same-origin-allow-popups`. A server or a
    service such as CloudFlare that replaces it with `same-origin` cuts Klarna's window off from your shop.

### The customer was declined

Klarna checks every purchase by itself, also for customers who paid with Klarna before. You can't change the decision.
The customer can choose another way to pay in Klarna's window, or go back to the checkout.

### The customer paid, but the order stays unpaid

1. Look for the order in Klarna's portal, **Order manager**. **It isn't there?** Then the purchase was not finished and
   the customer owes nothing. An approval that doesn't become an order ends by itself after an hour.
2. **It is there.** Klarna may still be checking the purchase; the order becomes paid afterwards. CBX also asks Klarna
   about open payments by itself, every 15 minutes once the [Check on open payments](../getting-started/schedule-the-recurring-scripts.md#check-on-open-payments) script runs.
3. Closing the browser too early is no problem: Klarna then tells your shop about the purchase directly. For that the
   shop must be reachable from the internet with `https` and without a password in front of it. A test or staging
   site that the internet can't reach: see
   [Public address for payment messages](./payment-providers.md#a-site-the-providers-cannot-reach-public-address-for-payment-messages).

### You need to see what Klarna received

Klarna's portal keeps the last seven days under **Developer logs**. Each line is one request of your shop to Klarna:
**Create session** when the payment page opens, **Authorize** and **Create order** when the customer approves, then
**Get order** and **Capture order** for collecting the money.

![Klarna's Developer logs with the requests of one purchase](./img/klarna-portal-developer-logs.webp)

- To see one purchase, copy its **Transaction number** from the order in CBX into **Search for logs**.
- A **403** at **Capture order**, followed by a few **Get order** lines with 200, is normal: Klarna was collecting the
  money by itself already, and CBX waited for it.

## Questions and answers

**Does the customer leave my shop?** No. Klarna's window opens over your payment page and closes by itself. On a phone
it can fill the screen.

**Does my shop see card or bank details?** No. They are entered at Klarna only and reach neither your server nor CBX.
If you also take cards with another provider, its rules on card security (PCI DSS) still apply.

**Who decides between pay now, pay later and instalments?** Klarna, for each customer, country and amount. There is no
setting for it in CBX.

**When do I get my money?** Klarna pays you out on the dates in your agreement, less its fees. You see each payout under
**Settlements** in Klarna's portal. It doesn't depend on a setting in CBX.

**What if the customer never pays Klarna?** What applies is in your agreement and in Klarna's Merchant Protection Program.
Klarna recommends collecting the money when you ship to stay covered. CBX collects at purchase, so ask Klarna what that
means for you.

**Can I collect the money only when I ship?** Not with CBX. It is always collected at purchase.

**What does Klarna show the customer?** One line with the total of the order, not the single products.

**Why does Klarna show a number like P-0000AAAA0000?** It is the number of the payment attempt. An order gets its own
number only once it is paid. To find an order at Klarna, search for its **Transaction number** from CBX.

**Can I use one Klarna account for several shops?** Yes. Generate a key for each shop, so that you can switch one off
without touching the others.

**Can I switch Klarna off for a while?** Yes, set **Published** to **No**. The settings stay, and paid orders are not
affected. Choose a quiet moment: a payment under way right then is not recorded.

**Can AI agents pay with Klarna?** No. Klarna wants the buyer present.

**Does it matter in which language Klarna's portal is shown?** No. This guide uses the English names.

## Klarna without Commerce

In shops that don't use Commerce, Klarna is a choice on a payment method, and customers pay on Klarna's own page instead
of in your shop.

1. Create the key as in steps 1 and 2.
2. Open **Settings** in the CBX menu, section **Payment Methods**, and click **Add** at the payment methods.
3. Enter a **Title** and choose **Klarna** as **Payment provider**:

   ![Klarna's fields on the payment method](./img/payment-method-klarna.webp)

4. Enter the **API username**, the **API password** and the **Region**, and leave **Mode** on **Playground**.
5. Select the customer groups and countries Klarna is for, and click **Save**.
6. Test and go live as above. The switch for real payments is **Mode: Live**.

## Good to know

- For the other providers, see [Payment providers](./payment-providers.md).
- For surcharges and customer groups without Commerce, see [Set up payment methods](./set-up-payment-methods.md).
