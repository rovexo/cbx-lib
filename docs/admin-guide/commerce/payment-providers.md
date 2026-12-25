---
sidebar_position: 7
sidebar_label: Payment providers
description: Every built-in payment provider - what it offers, which fields it needs, where its credentials come from, and how to test it.
---

# Payment providers

> **Audience:** store admins · **Scope:** the built-in providers on the payment method form · **Last reviewed:** 2026-12-20

**What this covers** — Each payment provider CBX ships with: which markets and payment types it
serves, the fields its settings block asks for, where to get the credentials, and how to test it
before going live. Set up the method itself first — see
[Set up payment methods](./set-up-payment-methods.md).

On **Magento** none of these providers is used: Magento's own checkout takes the payments, with Magento's
payment extensions. CBX's AI agents pay their Magento orders with an offline Magento method the store chooses.

Stores with Commerce switched on find the list **Payment providers** in the CBX menu under
**Commerce**, and the same list in **Settings**, section **Payment Methods**, below the payment
methods. The setup assistant's step *Payment and shipping* opens it too while Commerce is on.

## The bundled providers

All of these come bundled with CBX. There is nothing else to install:

Stripe, PayPal, Mollie, Braintree, Apple Pay, Klarna, Redsys, Adyen, Authorize.net, Square, Saferpay, PostFinance Checkout, Nexi Checkout,
PayU, Trustly, TWINT through Worldline and bank transfer with the Swiss QR-bill. **DemoPay** is the built-in provider for trying things out.

Whichever you choose, make a full test payment in its test mode before you go live.

## How providers work in general

- **Pick the provider on the payment method form**; its settings appear right below the choice.
  Required fields carry a marker; the status note under them turns green when the provider is
  ready. A method whose provider is not ready is never offered at checkout.
- **The customer pays on the provider's own page** (or, with Stripe, PayPal, Mollie, Braintree, Square, Klarna, PostFinance and Redsys in the Commerce checkout, in
  fields or a window the provider renders into your page). Card data never touches your store — that is what keeps your
  PCI DSS scope small. You still confirm compliance once a year in the way your provider or acquirer
  asks; see [PCI DSS: what this means for you](../ai-assistant/let-ai-platforms-check-out.md#pci-dss-what-this-means-for-you).
- **You choose which payment methods of a provider you offer.** In the **Payment providers** list, Stripe, Mollie and
  PostFinance Checkout have the tick list **Offer these payment methods**. Everything is ticked at first (Apple Pay at Mollie
  is not, it needs a file on your website). Untick what you do not want, for example iDEAL. The list only takes away: a method
  also has to be switched on in the provider's dashboard. PayPal has **Take cards in your shop, too**, and Redsys **Offer
  Bizum**. At Stripe, Mollie and PostFinance a method that is not in the list is offered as the provider offers it.
- **Every provider has a test mode.** Keep it on while trying things out: payments run against
  the provider's sandbox with test cards, and the payment records are marked as test. Switch to
  live only after a full test round trip.
- **Secrets stay secret.** API keys, client secrets, webhook secrets and passwords can be entered
  but never read back. They are stored encrypted. After you save, the field shows **Stored - ends in
  ‧‧‧‧1234** with a **Replace** button. Leave it untouched to keep the
  stored value; click **Replace** and enter the new one to change it. The value is never shown again,
  neither in the form nor through the API.
- **Webhooks** are the provider calling your store the moment money moves. Providers that need
  the webhook address registered in their dashboard show the exact URL as a note among their
  settings; copy it over. Providers without that note handle it automatically. Either way the
  store also re-checks pending payments on its own, so a missed call never loses a payment. With PayPal in
  Commerce the webhook matters more: see [Set up PayPal](./set-up-paypal.md#6-add-the-webhook).

## A site the providers cannot reach: Public address for payment messages

A provider can only send its webhook if it can reach your website from the internet. A test or staging
server behind a firewall, or a site that the internet reaches only through a forwarding service (a relay or
tunnel such as `https://pay-relay.example.com`), is not reachable under its own address.

For that case, go to **Settings**, section **Payment Methods**, and fill in **Public address for payment
messages** with the address that leads to your website from outside - for example `https://pay.example.com`,
or with a folder, `https://example.com/shop`. It must start with `https://` (or `http://`) and have nothing
after `?` or `#`; a slash at the end is removed when you save.

- It changes **only the start of the webhook address**: what CBX hands to a provider with each payment
  (Mollie, Klarna and the others) and the address the settings show for registering at a provider (Stripe,
  PayPal, PostFinance, Redsys). The rest of the address stays as it is.
- **Customers are not affected.** The addresses a provider sends the customer's browser to after paying or
  cancelling keep your website's own address.
- **Leave it empty** (the default) on a website the internet reaches under its own address. Providers then
  use that address, as always.
- After changing it, register the new webhook address again at the providers that need it registered.

From the command line: `php cli/joomla.php configbox:config:set payment_public_address https://pay.example.com`
(on WordPress `wp configbox config:set …`); an empty value `""` switches it off. A value that is not a full
address is refused, as in the form.

## Name a method in every language

In the list **Payment providers** (Commerce) each method has a **Title**, one field per language. Customers
read it at checkout in their language. Leave a language empty and the name of your store's main language
shows; without any name the provider's own is used. Existing names were copied into all your languages with
the update. Orders keep the payment method they were placed with.

## DemoPay (test provider)

The built-in fake provider. It moves no money, needs no account, and can simulate every checkout
experience — hosted page, on-site card fields, wallet button, vouchers, even payment
confirmations that arrive late. Use it to try the whole order flow end to end, demo the store, or
train staff. The card number decides the outcome on its fake payment page (for example a card
ending in 0002 declines).

- Fields: **Flow to simulate**, **Shared webhook secret** (any random string), and a note that
  DemoPay never moves real money.

## Stripe

Cards, wallets and many local methods across the US, Canada and Europe. Two ways to present it:
the hosted Stripe page, or Stripe's card fields rendered inside your checkout.

- Fields: **Secret key** (required), Publishable key (needed for the card entry in your shop), Card entry, Webhook
  signing secret.
- The hosted page has the customer's e-mail address filled in already, the one of their account or the one they
  typed in the checkout.
- Credentials: dashboard.stripe.com → Developers → API keys. Test keys start with `sk_test_` and `pk_test_`. The keys
  decide whether real money moves.
- Webhook: add the URL shown among the settings at Stripe → Developers → Webhooks; the signing secret it gives you goes
  into the Webhook signing secret field.
- Step by step, with test cards, going live and troubleshooting: [Set up Stripe](./set-up-stripe.md).

## PayPal

The most widely recognized wallet in the US and Europe. Customers pay
in your shop: with PayPal's button, whose login opens in a small window of PayPal, or by card in PayPal's
card fields. Or you send them to PayPal's page.

- Fields: **Client ID** (required), **Client secret** (required), test mode. In the Commerce list also
  **Offer PayPal in the checkout**.
- Credentials: developer.paypal.com → Apps & Credentials → create a REST app. Sandbox and live
  are separate apps with separate credentials.
- Webhook (Commerce): add the URL shown below the settings to your app at PayPal. Without it, the order of
  a customer who confirms at PayPal and closes the browser before coming back is not placed.

Everything to set up at PayPal, step by step, with a test purchase and what to do when something does not
work: [Set up PayPal](./set-up-paypal.md).

## Mollie

One account covering the common European methods — iDEAL, Bancontact, EPS, cards and more. You switch
methods on in your Mollie dashboard; in the Commerce settings you can leave some of them out. In the Commerce checkout customers
enter their card in your shop and choose iDEAL, EPS and the like there; in the classic checkout they do
both on Mollie's page.

- Fields: **Offer Mollie in the checkout** (Commerce only), **API key** (required), **Profile ID** (only for
  AI agents), test mode.
- Webhook: nothing to register. CBX gives Mollie the address with every payment.
- Credentials: my.mollie.com → Developers → API keys → Create API key. You create a test key and a
  live key per website; each is shown only once. The test key starts with `test_`.
- Step by step, from the account to going live: [Set up Mollie](./set-up-mollie.md).

## Braintree

> **Available from CBX 4.1.0.** CBX 4.0.x has Braintree only for payments from AI agents, not in the checkout.

Cards through Braintree (a PayPal service). In the Commerce checkout customers enter their card in Braintree's Drop-in on
your payment page; where the bank asks for 3-D Secure, its check opens over the page. CBX charges the card when the customer
presses **Pay**, and voids at once anything Braintree took in another currency.

- Fields: **Merchant ID**, **Public key**, **Private key** (all required), **Merchant account ID** (optional),
  **Tokenization key** (only for AI agents paying with Google Pay), test mode (Braintree's sandbox).
- **One currency per merchant account.** Left empty, CBX uses the merchant account in the order's currency, else your
  default one. An order in a currency none of your merchant accounts takes cannot be paid with Braintree: the customer is
  told so before anything is charged and chooses another method.
- Webhook: in the Braintree Control Panel under **Settings, Webhooks**, add the URL shown below the settings with
  **Transaction Settled**, **Transaction Settlement Declined** and the dispute notifications. A payment whose answer the
  shop never heard (the connection broke after the charge) then still makes its order; without the webhook the daily
  tidying finds it.
- Credentials: Control Panel → Settings → API → API Keys. The sandbox (sandbox.braintreegateway.com) has its own account
  and keys.
- Step by step: [Set up Braintree](./set-up-braintree.md).

## Apple Pay

Apple's button as a payment method of its own in the Commerce checkout. Stripe or Mollie charges the card; you need an
account at one of them, and none at Apple.

- Fields: **Charged by**, then with Stripe the **Secret key**, **Publishable key** and **Webhook signing secret**, with Mollie
  the **API key**.
- With Mollie, a file of Mollie's has to be on your website.
- Step by step: [Set up Apple Pay](./set-up-apple-pay.md).

## Klarna

Pay now, pay later and financing, strongest in German-speaking and Nordic markets. Klarna
decides which of its products the customer sees, based on your merchant agreement.

- Fields: **API username** (required), **API password** (required), Region, test mode.
- Credentials: the Klarna Partner Portal → Settings → Klarna API Keys. "Playground" credentials are
  the test ones.
- In Commerce, customers pay in your shop: Klarna's window opens over the payment page.
- CBX collects the money at purchase. For products made to order Klarna has to approve that first.
- Step by step, from the test account to going live: [Set up Klarna](./set-up-klarna.md).

## Redsys

The card processor of most Spanish banks, with Bizum. Your bank gives you the terminal. Commerce checkout only.
Customers enter their card in your shop (Redsys's inSite fields), and the bank's 3-D Secure page opens inside the
payment page. The money is taken at once. Bizum, and the option to pay on Redsys's page, go to Redsys's page.

- Fields: **Merchant code** (required), **Terminal** (required), **Secret key** (required), **Customers enter their
  card** (in the shop or on Redsys's page), **Offer Bizum**, test mode.
- Credentials: from your bank, with the contract; also in Redsys's administration portal. For trying it out,
  Redsys's public test terminal needs no contract.
- Notification: nothing to register. CBX gives Redsys the address with every payment; the terminal's online
  notification has to be on.
- Step by step, from the test terminal to going live: [Set up Redsys](./set-up-redsys.md).

## Authorize.net

> **Available from CBX 4.1.0.** CBX 4.0.x has Authorize.net only for payments from AI agents and in the classic checkout.

The long-established US and Canada card gateway.

**With Commerce switched on**, customers pay on Authorize.net's payment form and come back to your shop. Follow the
step-by-step guide: [Set up Authorize.net](./set-up-authorizenet.md). It also helps when a payment doesn't work. The rest
of this section is about the payment method without Commerce.

- Fields: **API login ID** (required), **Transaction key** (required), Signature key, mode.
- Credentials: the Authorize.net merchant interface → Account → API Credentials & Keys. A free
  sandbox account is available at developer.authorize.net.
- Webhook: register the URL from the settings note under Account → Webhooks, and store the
  signature key so the calls can be verified. Without it, the store still confirms payments by
  re-checking, just a little later.

## Square

> **Available from CBX 4.1.0.** CBX 4.0.x has Square only in the classic checkout.

Popular with US small and mid-size merchants.

**With Commerce switched on**, customers pay by card in Square's card form on your payment page (Square's Web Payments
SDK); where the bank asks for 3-D Secure, Square opens its check over the page. CBX charges the card when the customer
presses **Pay**, and refunds at once anything Square took in another currency. Follow the step-by-step guide:
[Set up Square](./set-up-square.md). It also helps when a payment doesn't work.

- Fields: **Application ID**, **Access token** (both required), **Location ID** (optional), **Webhook signature key**,
  test mode (Square's sandbox).
- **One currency per location.** Left empty, CBX uses your first active location. An order in a currency the location
  does not take cannot be paid with Square: the customer is told so before anything is charged and chooses another
  method.
- Webhook: in the Developer Console under **Webhooks, Subscriptions**, subscribe the URL shown below the settings,
  exactly as shown, to **payment.created** and **payment.updated**, and copy the subscription's signature key into the
  settings. Square signs the address together with the message, so a subscription with a different address is refused.
  A payment whose answer the shop never heard then still makes its order; without the webhook the daily tidying finds it.
- Credentials: developer.squareup.com → your application → Credentials, sandbox or production.

Without Commerce, the classic checkout's Square sends the customer to a page hosted by Square (a payment link); its
fields are **Access token** and **Location ID** (both required), Webhook signature key and mode.

## Payments from AI agents

AI shopping platforms (ACP, UCP) can pay for the orders they place with a card token, Google Pay or a
card network's agent token. The **Payment providers** list then has a few more entries: Stripe and
Braintree take agent payments alongside the checkout, and so do PayPal, Mollie and Saferpay once you switch on **Offer PayPal
in the checkout**, **Offer Mollie in the checkout**, **Offer Saferpay in the checkout**, **Offer Authorize.net in the checkout** or **Offer PayU in the checkout**. **Adyen (AI agents)** takes
payments from agents only - your customers never see it in the checkout.

| Provider | Card tokens from ACP platforms | Google Pay | Card network agent tokens |
|---|---|---|---|
| **Stripe** | Yes (Shared Payment Tokens; enter the **Stripe profile for AI agents**) | Yes | No |
| **Braintree** | Yes | Yes (enter the **Tokenization key**) | No |
| **Adyen (AI agents)** | Yes | Yes | Yes |
| **PayPal** | No | "Agent Ready" accounts only | Yes |
| **Mollie** (enter the **Profile ID**), **PayU** | No | Yes | No |
| **Authorize.net**, **Saferpay** | No | Yes | Where the provider enabled it |

**Nexi, PostFinance Checkout, Klarna, Redsys, Square and Trustly**
cannot take payments from agents. Invoice, bank transfer and the Swiss QR bill are not card
payments; agents order on invoice with a purchase order number instead.

The full table with 3-D Secure and the limits, the settings involved, and what
agent payments mean for PCI DSS:
[Let AI shopping platforms check out](../ai-assistant/let-ai-platforms-check-out.md#which-payment-providers-can-take-payments-from-ai-agents)
and [PCI DSS: what this means for you](../ai-assistant/let-ai-platforms-check-out.md#pci-dss-what-this-means-for-you).
Leave **Card network agent tokens** off unless your acquirer or provider has confirmed you may use them.

## Adyen

The enterprise-grade European provider with global card and local-method coverage; the customer
pays on Adyen's hosted checkout page.

- Fields: **API key** (required), **Merchant account** (required), Webhook HMAC key, Live URL
  prefix (live mode only), test mode.
- Credentials: the Adyen Customer Area → Developers → API credentials. The merchant account is
  the account code payments run through.
- Webhook: create a "standard webhook" in the Customer Area with the URL from the settings note;
  it issues the HMAC key. Going live additionally needs the live URL prefix shown in the
  Customer Area.

## Saferpay (Worldline)

> **Available from CBX 4.1.0.** CBX 4.0.x has Saferpay only for payments from AI agents and in the classic checkout.

The incumbent gateway in Switzerland, France, Germany and Benelux.

**With Commerce switched on**, customers pay on Saferpay's payment page and come back to your shop. Follow the
step-by-step guide: [Set up Saferpay](./set-up-saferpay.md). It also helps when a payment doesn't work. The rest of this
section is about the payment method without Commerce.

- Fields: **Customer ID** (required), **Terminal ID** (required), **JSON API username**
  (required), **JSON API password** (required), mode.
- Credentials: the Saferpay Backoffice shows customer and terminal id; create a "JSON API user"
  there for the username/password. A self-serve sandbox exists at test.saferpay.com.

## PostFinance Checkout

Switzerland's house solution: PostFinance Card, PostFinance Pay, TWINT, E-Finance and cards.

**With Commerce switched on**, customers pay on your shop's own payment page. Follow the step-by-step guide with
pictures: [Set up PostFinance Checkout](./set-up-postfinance-checkout.md). It also helps when a payment doesn't work. The rest of this section is about the payment
method without Commerce, where customers pay on PostFinance's page.

- Fields: **Space ID** (required), **Application user ID** (required), **Authentication key**
  (required), mode.
- Credentials: sign up at checkout.postfinance.ch; every account includes a test space. Create
  an application user with access to the space — it shows its authentication key once, at
  creation.
- Webhook: add a webhook for transactions in the space settings using the URL from the settings
  note.

## TWINT (Worldline)

TWINT, Switzerland's mobile payment app, paid on your shop's own payment page: the customer scans a QR code or types a
short code into the TWINT app, and the page moves on by itself. It goes through Worldline Direct, needs Commerce and is
offered for orders in Swiss francs only. Step by step: [Set up TWINT (Worldline)](./set-up-worldline-twint.md).

PostFinance Checkout and Mollie offer TWINT too, on their own pages: the customer leaves your shop to pay.

## Nexi Checkout

Nexi Checkout (formerly Nets Easy): cards, MobilePay, Vipps, Swish and more, in the Nordics, Germany, Austria
and Italy.

**With Commerce switched on**, customers pay by card in your shop: Nexi's checkout sits in your payment page, and card
details go straight to Nexi. Nexi's other methods are not offered there yet. Follow the step-by-step guide with pictures: [Set up Nexi Checkout](./set-up-nexi-checkout.md). The
rest of this section is about the payment method without Commerce, where customers pay on Nexi's page.

- Fields of the payment method without Commerce (the Commerce provider's fields are another set, see the guide):
  **Secret key** (required), **Terms URL** (required here — a link to your store's payment terms page, which Nexi's
  page displays), Webhook secret, test mode.
- Credentials: the Nexi Checkout portal (portal.dibspayment.eu), **Company**, **Integration**, has a test and a live
  pair of keys.
- Webhook: optional — invent a random string as the webhook secret and the store registers the
  notification automatically with each payment.

## PayU

> **Available from CBX 4.1.0.** CBX 4.0.x has PayU only for payments from AI agents and in the classic checkout.

Cards through PayU, Poland's leading provider and a CEE staple. In the Commerce checkout customers enter their card in
PayU's fields on your payment page (PayU's Secure Form): number, expiry and code are frames of PayU's, so the card never
passes through your site. When the customer presses **Pay**, CBX makes the order at PayU with the card's token. PayU asks the
bank for 3-D Secure; where the bank wants the customer to confirm, its page opens in your payment page instead of the form.
A declined card leaves the form open for another try.

- Fields: **Offer PayU in the checkout**, **POS ID**, **Client ID**, **Client secret** (all required), **Second key (MD5)**,
  **Currency**, test mode (PayU's sandbox, secure.snd.payu.com).
- **One currency per POS.** Enter it under **Currency** (e.g. `PLN` or `EUR`): orders in other currencies don't offer PayU.
- Notifications: CBX gives PayU its address with each order, so there is nothing to register. With the **Second key**
  CBX accepts PayU's notifications (it checks their signature, then reads the order at PayU itself): a customer who closes
  the browser after paying still gets their order. Without it, the daily tidying asks PayU about open payments.
- PayU's own methods besides cards (BLIK, Polish bank transfers) are not offered in the checkout.
- Step by step: [Set up PayU](./set-up-payu.md).

## Trustly

Direct bank payments (open banking), strongest in Scandinavia and growing across Europe. No
cards involved — the customer pays straight from their bank account.

- Fields: **Username** (required), Password, **Merchant private key** (required), **Trustly
  public key** (required), test mode.
- Credentials: no self-serve signup — Trustly's integration team provides test credentials and
  exchanges security keys with you during merchant onboarding.

## Bank transfer (Swiss QR-bill)

Not an online provider: the thank-you page shows your account details, a structured payment
reference and the official Swiss QR code the customer can scan in their banking app. You mark
the payment as settled when it appears on your bank statement — see
[Track payments](../orders/track-payments.md).

- Fields: **IBAN** (required), **Account holder** (required), street, postal code and city,
  country code.
