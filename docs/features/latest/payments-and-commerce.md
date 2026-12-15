---
sidebar_label: "Payments & commerce"
sidebar_position: 8
description: "What's new in payments and commerce — a payment ledger, an explicit state machine, settlement by return, webhook or poll, a roster of fourteen providers with their verification status stated, and a commerce module for quotes, orders, companies and sales partners."
---

# Latest features: payments and commerce

**Taking money is a subsystem now, not a folder of connectors.** The payment layer was designed from
requirements rather than grown from the old connector code: a payment is a record, every fact about it
is an event, exactly one class may change its state, and providers declare what they need rather than
carrying their own admin plumbing.

← [Back to Latest features](README.md)

## At a glance

**Value:** Take payment through the providers your customers use, see every payment's full history,
and sell to businesses with quotes, approvals and orders in one place.

**For:** merchant · end customer · B2B buyer.

**Problem it solves:** Payment plugins tend to be a loose set of connectors: when a payment goes
wrong nobody can tell what happened. And B2B selling runs on quotes and approvals, which a consumer
checkout does not have.

**Key benefits:**
- Local payment methods per market, not one card processor for everyone.
- Every payment has a timeline: each state change, provider call and webhook is on record.
- A forged "paid" link changes nothing — the money state is never taken from the browser.
- Card numbers never touch the store: on-site card entry is always the provider's own form. (The one
  exception is opt-in: card network agent tokens from AI agents — see
  [Payments from AI agents](#payments-from-ai-agents).)
- Quotes that become orders, with or without prices, as PDFs, for companies and sales partners.

**Proof points:**
- **Fourteen providers** in the payment subsystem (thirteen real ones plus DemoPay for tests): Stripe,
  PayPal, Mollie, Klarna, Adyen, Authorize.Net, Saferpay, Nexi, PayU, Square, Trustly, PostFinance and
  the Swiss QR-bill. Verification status per provider is stated in the roster — Stripe is
  live-verified, nine are unverified. → [Provider roster](../../technical/com_configbox_payments.md#9-provider-roster)
- **Settlement three ways** — return, signed webhook, scheduled poll (`configbox:payments:poll`).
- **Webhooks are de-duplicated by a unique key**, so a replayed notification is harmless.
- **Provider secrets are encrypted at rest** and never shown again in the admin form.
- **Swiss QR-bill with a generated QR image** and an ISO-11649 creditor reference per order.

**What sets it apart:**
- One service alone may change a payment's state and checks the amount against the order.
- A provider is one self-contained folder that declares its settings; the admin form builds itself.
- The quote-and-order module (Commerce) can be evaluated next to the classic checkout before it goes
  live.

**Platforms:** Joomla: built and tested · WordPress: ships, not separately verified · Magento 2: not
used — Magento owns cart, checkout and payment.

**Status:** Of the fourteen providers, only Stripe (live), DemoPay and the Swiss QR-bill (end to end)
are tested; Mollie and PayPal are shipped without their end-to-end runs; nine are built from the
providers' documentation only.

**Visuals:**
- [The payment ledger](../../admin-guide/orders/img/payments-ledger.jpeg) — dark version too
- [A payment method form that leads with the provider](../../admin-guide/commerce/img/payment-method-provider.jpeg) — dark version too
- [A quote in the back office](../../admin-guide/orders/img/commerce-quote.jpeg) — dark version too
- [The quotes list](../../admin-guide/orders/img/commerce-quotes.jpeg) — dark version too
- Visual wanted: a payment's event timeline opened from the ledger; a Swiss QR-bill page of an
  invoice; the A4 quote PDF.

---

## The five ideas

1. **A payment is a first-class record.** One row per attempt against an order — provider, flow, state,
   amount in minor units, currency, the provider's reference. An order can have several attempts and
   the ledger shows them all.
2. **Every fact is an event.** An append-only log of every state change, API call and response, webhook
   (verified or refused) and admin action, with redacted payloads. Nothing about a payment is ever
   knowable only from a file on disk.
3. **One state-writer.** A single service enforces the legal transitions, verifies amounts against the
   order, and deduplicates webhooks by a unique key — replay-safe by schema, not by discipline.
   Providers never touch the database.
4. **Providers declare, the framework renders.** A provider is one self-contained directory: identity,
   declarative config fields (the admin form renders itself), the flow it runs and the settlement
   channels it supports.
5. **The customer's money state is never taken from the request.** A return URL carries ids, never
   outcomes. A forged `?state=paid` does nothing.

- [The payment subsystem, in full](../../technical/com_configbox_payments.md#1-the-five-ideas)

## Three flows, and a taxonomy behind them

What the customer experiences comes in exactly three shapes — `redirect` (we send the browser to the
PSP and it comes back), `onsite` (the PSP's own JS renders the payment UI into our page; the card
number never touches CBX) and `instructions` (no interactive step — payment instructions with a
structured reference, settlement arrives later).

Every PSP form factor maps onto one of those three. New form factors get a mapping, not a fourth flow.
And on-site card entry is *always* the PSP's JS rendering into our page — nothing that would put a card
number through CBX is ever in scope for the customer's checkout. (Agent payments are separate; their
one card-number-shaped credential, the network agent token, is opt-in and off by default — see
[Payments from AI agents](#payments-from-ai-agents).)

- [Flows, form factors, states and transitions](../../technical/com_configbox_payments.md#2-flows-what-the-customer-experiences)

## Settlement arrives three ways

Return-verify, signed webhook, and polling — because in practice a provider gives you some subset of
those and never quite the one you planned on. `configbox:payments:poll` is the scheduled half, for
providers whose truth only becomes available by asking.

- [Settlement channels](../../technical/com_configbox_payments.md#6-settlement-channels) ·
  [`configbox:payments:poll`](../../technical/com_configbox_cli_commands.md#4-command-reference-summary)
- [Schedule the recurring scripts](../../admin-guide/getting-started/schedule-the-recurring-scripts.md)

## Fourteen providers — and their real status

The roster is deliberately geographic: one integration per market where a local rail is what customers
actually use, rather than one global card processor and a shrug. It covers Stripe, PayPal, Mollie,
Klarna, Adyen, Authorize.Net, Saferpay, Nexi, PayU, Square, Trustly, PostFinance, the Swiss QR-bill,
and DemoPay — the fake, for development, demos and end-to-end tests.

**The documentation states each provider's verification status rather than implying it.** As of
the last review: **Stripe** is verified against the live API; **DemoPay** and the **Swiss QR-bill**
are tested end to end; **Mollie** and **PayPal** are shipped and wait for test credentials for their
end-to-end runs; the other **nine** are wired to the provider's documented API and have never seen
merchant credentials. Read the roster before promising a client a rail. (These fourteen are the new
payment subsystem; the older connector folders still in the code base are not counted.)

- [The provider roster, with each one's status](../../technical/com_configbox_payments.md#9-provider-roster)
- [Admin Guide: choose a payment provider](../../admin-guide/commerce/payment-providers.md) ·
  [set up payment methods](../../admin-guide/commerce/set-up-payment-methods.md)

## Provider secrets are handled properly

Settings a provider declares as secret are **encrypted at rest**, with the key derived from the host
platform's own secret — so a database dump alone cannot decrypt them; it takes the config file too.
Secrets are **write-only**: after saving, the field shows *Stored - ends in ‧‧‧‧1234* with a
**Replace** button, the value is never shown again in the form nor returned by the API, and leaving the
field untouched keeps the stored value. Those two halves are one design — shipping only the no-echo
field would make every save wipe the API key.

The same now holds for the **classic payment connectors** of the classic checkout, and secrets are
kept **off the orders**: an order used to freeze a copy of its payment method's settings, keys
included; now it keeps none, and the connector reads the method's current, encrypted settings when it
needs them. An update encrypted the plaintext keys already stored and cleaned them out of existing
orders. On the way, logging that could expose payment data was removed — the classic Stripe and
Paymill forms no longer print card details to the browser console, and IPN handlers no longer write
settings into the payment log. **`configbox:secrets:rotate`** re-encrypts every stored secret after the
site's own secret key changed, and the dashboard's Store setup card lists orders that could no longer
be paid because their method is gone.

- [Settings at rest: one writer, encrypted secrets](../../technical/com_configbox_payments.md#8b-provider-settings-at-rest--one-writer-encrypted-secrets)
- [Payment secrets kept off orders, and rotation](../../technical/com_configbox_payment_secrets.md) ·
  [Admin Guide: what CBX does with your keys (PCI)](../../admin-guide/commerce/set-up-payment-methods.md#what-cbx-does-with-your-keys-pci)

## Payments from AI agents

AI shopping platforms that check out through ACP or UCP can pay at once, with a credential the buyer
gave the agent. **There is no token every provider accepts** — each credential can be charged only by
the provider it was made for — so the store offers exactly what its published providers can charge
and routes each credential back to that provider. PSPs that had only a classic integration got a thin
**agent-only** provider, marked *(AI agents)*, that never shows in the human checkout.

| Provider | Card tokens from ACP platforms | Google Pay | Card network agent tokens | 3-D Secure | Tested how |
|---|---|---|---|---|---|
| Stripe | Shared Payment Tokens | yes | no | yes | Google Pay live (test mode); SPT against the documented API |
| Braintree | vault token | yes | no | no | Google Pay against the documented API; vault built only |
| Adyen *(AI agents)* | vault token | yes | yes | yes | Google Pay + 3-D Secure against the documented API; rest built only |
| PayPal *(AI agents)* | no (use Braintree) | "Agent Ready" accounts | yes | yes | Google Pay against the documented API; network token built only |
| Mollie, PayU *(AI agents)* | no | yes | no | yes | against the documented API |
| Authorize.net, Saferpay *(AI agents)* | no | yes | processor- / acquirer-dependent | no | Google Pay against the documented API; network token built only |

"Against the documented API" means run in the suite against a copy of the PSP's documented requests
and answers — **not yet verified with a live account**. Nexi, PostFinance Checkout, Klarna, Square and
Trustly cannot take agent payments; invoice, bank transfer and the Swiss QR-bill are not card payments,
and agents use *invoice with purchase order number* instead.

**The token routes add no card data to the store**: Shared Payment Tokens, Google Pay tokens and PSP
vault tokens reach it only as opaque references it passes on, so PCI DSS scope usually stays where
the human checkout puts it (the acquirer decides). **Card network agent tokens** (token
number, expiry, cryptogram) pass through the store's server, so that option is off by default and
documented as a scope decision for the acquirer.

- [Admin Guide: which providers take agent payments](../../admin-guide/ai-assistant/let-ai-platforms-check-out.md#which-payment-providers-can-take-payments-from-ai-agents) ·
  [PCI DSS: what this means for you](../../admin-guide/ai-assistant/let-ai-platforms-check-out.md#pci-dss-what-this-means-for-you)
- [Agent payments, per PSP](../../technical/com_configbox_agent_commerce_protocols.md#per-psp-what-works-what-cannot) ·
  [Agentic procurement](agentic-procurement.md)

## The admin side

A filterable payment ledger with a full event timeline per payment, the provider's references, and the
actions an operator needs — mark settled, mark failed, add a note, check with the provider. Plus a
recent-events view for when a webhook misbehaves, and a payment-methods form that leads with the
provider and swaps its fields live.

- [Admin surfaces](../../technical/com_configbox_payments.md#8-admin-surfaces) ·
  [Admin Guide: track payments](../../admin-guide/orders/track-payments.md) ·
  [the admin round-up](admin-experience.md)

## Adding a provider

There is a conformance checklist, an explicit server-side contract, and a client-side contract for
on-site flows — and the invariants the framework guarantees are each stated as something tested or
testable rather than asserted.

- [What providers implement, and the conformance checklist](../../technical/com_configbox_payments.md#10-what-providers-implement-server-side)
- [Writing a payment connector](../../customization/com_configbox_payment_connectors.md)

## Commerce: quotes, orders, companies

Beside the classic cart-and-checkout flow, CBX has a second commerce module — in the menu simply
**Commerce** — built for business selling: **quotes** that become **orders**, **companies** with
several people on one account, **sales partners** who sell for you, and buying by software. It is
switched on per store and is off by default; a store can evaluate it alongside the classic checkout
before making it the live one.

What it adds:

- **Quotes with or without prices.** A quote has **automatic pricing**, or — per store (**Pricing of
  new quotes**), per sales partner, or because the customer's group may not see prices — **manual
  pricing**: raised with the status **Price requested** and priced by staff, who see each line's list
  price, can set their own, and release the prices; the buyer then gets the e-mail *Your quote … has
  its prices*. → [Quotations and saved carts](../../admin-guide/orders/quotations-and-saved-carts.md)
- **Line prices in layers.** Every quote line keeps its **list price**; staff can set **their own
  price** next to it (while the buyer holds the prices, only lower), and give the whole quote a **discount** in percent; a sales
  partner sets **its price to its customer** on top. Each layer is kept with who set it and when, and
  each reader sees only the layer that is theirs.
  → [Set your own prices on quotes](../../admin-guide/commerce/set-your-own-prices-on-quotes.md)
- **Quote validity.** A quote is valid until a day in the store's time zone; after it, it can no
  longer be accepted and is marked expired.
  → [Quote validity](../../admin-guide/commerce/quote-validity.md)
- **Tax by the document's addresses and documents in the customer's currency.**
  → [Prices and tax display](prices-and-tax-display.md#who-pays-vat)
- **Quote and order documents** as PDF, including a partner layout and a customer's copy, with the
  configuration code and an optional cost centre printed on them.
- **Companies** — a company record behind every business customer, with roles, spending limits and
  approvals. → [Companies and B2B accounts](b2b-companies.md)
- **Sales partners** — account requests, commission and overage, a partner area, territories on a
  map. → [Sales partners](sales-partners.md)
- **Buying by assistants and purchasing systems** — quotes and orders over MCP within a mandate, and
  PunchOut (OCI and cXML). → [Agentic procurement](agentic-procurement.md)
- **One customer list**, **All customers**, that says whose customer each one is.

With Commerce on, the payment ledger moves into the Commerce group of the menu, next to the quotes
and orders it pays.

- [Admin Guide: work with sales partners](../../admin-guide/commerce/work-with-sales-partners.md)
- [Webhooks for quotes, approvals and partner decisions](../../technical/com_configbox_webhooks.md)

## Where the set-up screens went

Payment methods, shipping (shippers, zones, methods) and countries (with states, counties and cities)
are set up once and rarely touched, so they are no longer menu entries of their own: they are lists
inside **Settings**, each opening its entries in a dialog. On Magento 2, where Magento owns checkout,
these lists are not shown.

- [Admin Guide: tour the settings sections](../../admin-guide/settings/tour-the-settings-sections.md)

## The rest of commerce

Not new in this period, but the ground the above stands on, and worth the link from here:

- [Commerce setup: groups, currencies, tax, geography, shipping, payment](../../functional/com_configbox_commerce_setup.md)
- [Running the shop: orders, customers, reviews, notifications](../../functional/com_configbox_operations.md)
- [Admin Guide: set up taxes](../../admin-guide/commerce/set-up-taxes.md) ·
  [shipping](../../admin-guide/commerce/set-up-shipping.md) ·
  [currencies](../../admin-guide/commerce/manage-currencies.md) ·
  [customer groups](../../admin-guide/commerce/set-up-customer-groups.md)
- [Process an order](../../admin-guide/orders/process-an-order.md) ·
  [set up order emails](../../admin-guide/orders/set-up-order-emails.md) ·
  [quotations and saved carts](../../admin-guide/orders/quotations-and-saved-carts.md)

---

*Next: [sales partners](sales-partners.md) · [companies and B2B accounts](b2b-companies.md) ·
[catalog operations](catalog-operations.md) ·
[platform & extensibility](platform-and-extensibility.md) ·
[back to Latest features](README.md)*
