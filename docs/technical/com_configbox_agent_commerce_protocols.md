# Agent commerce protocols: ACP, UCP, AP2 and signed agents

> **Audience:** developers and integrators · **Scope:** the store side of the Agentic Commerce
> Protocol (ACP), the Universal Commerce Protocol (UCP), AP2 mandates, and agent request signatures
> (Web Bot Auth, Visa Trusted Agent Protocol, Mastercard Agent Pay) · **Since:** migration 3.8.161 (`payload_format` repaired by 3.8.171) ·
> **Last reviewed:** 2026-12-13

**TL;DR** — An AI agent platform can check out from a CBX store with the protocol it speaks: ACP
(`/.well-known/acp.json`, `/cbx-api/acp/...`) or UCP (`/.well-known/ucp`, `/cbx-api/ucp/...`). A
checkout session always acts for **one customer account**, the one the bearer token is bound to. The
configuration is the line item. Completing a checkout sends a quote through Commerce 2, accepts it,
and places the order **on invoice with the buyer's purchase order number**, under the account's
limits and approvals - or **paid at once with a credential the buyer granted the agent** (an ACP
delegated payment token, a Google Pay token, a card network agent token), charged through the store's
payment providers into the Commerce 2 payment ledger. Which payment handlers the store offers is
derived from its published providers. Agent signatures (RFC 9421)
are checked against key directories the store trusts. The verified agent is written onto the
checkout and into the agent activity log. Each protocol has its own switch, and all of them are off
by default.

- [The research the design rests on](#the-protocols-as-of-2026-12-13)
- [Compatibility table](#compatibility-table)
- [How it maps onto CBX](#how-it-maps-onto-cbx)
- [Endpoints](#endpoints)
- [Settings](#settings)
- [Signatures](#agent-signatures)
- [AP2](#ap2-mandates)
- [Webhooks](#webhooks)
- [Agent payments](#agent-payments-delegated-credentials)
- [Per PSP: what works, what cannot](#per-psp-what-works-what-cannot)
- [Code map and tests](#code-map-and-tests)

## The protocols as of 2026-12-13

All sources were read on 2026-12-13; the table names the documents, the wire details are pinned by the code and the spec.

| Protocol | State | Source |
|---|---|---|
| **ACP** (OpenAI + Stripe) | The open spec is alive. Its latest release is **2026-04-17** (discovery at `/.well-known/acp.json`, `PaymentData.purchase_order_number` / `payment_terms`, Merchant-Signature webhooks, idempotency per RFC §6). OpenAI's merchant docs **no longer mention ACP or Instant Checkout**. ChatGPT now points merchants to feeds, plugins (MCP plus a `continue_url` handoff), ChatGPT Wallet through the merchant's own checkout, and Web Bot Auth. | github.com/agentic-commerce-protocol/agentic-commerce-protocol (spec/2026-04-17, rfcs, changelog); developers.openai.com/commerce and its llms-full.txt; digitalcommerce360.com 2026-11-16 (second-hand) |
| **UCP** (Google + partners) | Release **v2026-08-25**. It has a profile at `/.well-known/ucp` with signing keys, a REST checkout (`/checkout-sessions`, complete, cancel), orders, identity linking (OAuth), a **payment terms extension**, merchant-defined payment handlers, and webhooks the business signs with RFC 9421. | github.com/Universal-Commerce-Protocol/ucp at tag v2026-08-25; ucp.dev |
| **AP2** (Google) | **v0.2.0, 2026-04-28.** The merchant signs the checkout (a detached ES256 JWS over JCS). The buyer's Checkout Mandate (SD-JWT plus a key-binding JWT) binds `checkout_hash` to exactly that checkout. The Payment Mandate goes to the PSP. Designed as a UCP extension (`dev.ucp.common.payment.ap2_mandate`). | github.com/google-agentic-commerce/AP2 (docs/ap2/specification.md, checkout_mandate.md, payment_mandate.md); ap2-protocol.org |
| **Web Bot Auth** | IETF `draft-ietf-webbotauth-httpsig-protocol-01` (2026-10-29). RFC 9421 signatures with `tag="web-bot-auth"`. The `Signature-Agent` header is a dictionary (`sig1="https://…"`) and no longer carries `;type=`. ChatGPT still sends the legacy bare string. | datatracker.ietf.org/wg/webbotauth; rfc-editor.org RFC 9421 |
| **Visa Trusted Agent Protocol** | RFC 9421, tags `agent-browser-auth` / `agent-payer-auth`, at most 8 minutes of validity, a nonce, keys from Visa's directory. Body objects (consumer recognition, payment container) are for the PSP. | developer.visa.com/docs/trusted-agent-protocol; github.com/visa/trusted-agent-protocol |
| **Mastercard Agent Pay** | RFC 9421, tag `agent-pay-auth`, Mastercard's key directory, plus agentic tokens that a PSP processes. | developer.mastercard.com agentic commerce guide; blog.cloudflare.com/secure-agentic-commerce (2025-10-24, updated 2026-07-15) |

The finding that shaped the design: **identity, cart and order are cheap to support on every
protocol. Payment is where every protocol assumes a PSP.** The B2B hooks are ACP's
`purchase_order_number`, UCP's payment terms with a merchant-defined handler, and the `continue_url`
handoff to the store's own checkout. CBX builds on those three.

## Compatibility table

| | ACP 2026-04-17 | UCP 2026-08-25 | Notes |
|---|---|---|---|
| Discovery | ✅ `/.well-known/acp.json` | ✅ `/.well-known/ucp` (profile with `keys[]`) | Both answer 404 while the protocol is off |
| Product feed | ✅ `/cbx-api/acp/feed.jsonl` (OpenAI file-feed fields; `?format=acp` for ACP Feed API items) | — (UCP has no feed) | Public prices, starting configuration. The ACP Feed API push model is not used |
| Create / get / update | ✅ `POST /checkout_sessions`, `GET`, `POST /{id}` | ✅ `POST /checkout-sessions`, `GET`, `PUT /{id}` | Lines: `product-<id>` (default configuration) or `configuration-<cartPositionId>` (built over MCP) |
| Complete | ✅ `POST /{id}/complete` | ✅ `POST /{id}/complete` | On invoice with a PO number: Commerce 2 quote → accept → order |
| Cancel | ✅ | ✅ | |
| Order | ✅ in the completion and the webhooks | ✅ `GET /orders/{id}` | |
| Idempotency | ✅ `Idempotency-Key`: replay with `Idempotent-Replayed: true`, another body = **422** | ✅ the same, conflict = **409** | Scoped per protocol, connection, user, method and path. 5xx answers are not kept |
| Required headers | `API-Version` (2026-01-30, 2026-04-17) | `UCP-Agent: profile="https://…"` | `Request-Id` is echoed |
| Errors | flat `{type, code, message, param}` | `{code, content}`. Business outcomes are HTTP 200 with `messages[]` | |
| Account linking | Bearer token for one customer (OAuth or an API key bound to the customer) | `dev.ucp.common.identity_linking` pointing at the store's OAuth server | **`buyer.email` never selects an account** |
| B2B: PO number | ✅ `payment_data.purchase_order_number` → the order's customer reference | ✅ invoice handler, PO as the instrument's credential token | |
| B2B: payment terms | ✅ `payment_terms` (a longer term than the store's is refused) | ✅ `dev.ucp.common.payment.terms` (one term, selectable) | The setting announces terms; it does not change invoices |
| B2B: company, cost centre | ✅ `buyer.company` → the quote's note and reference | ✅ | Invoice by default only for company and sales-partner accounts |
| Limits and approvals | ✅ `pending_approval` | ✅ `complete_in_progress` | The same customer limits and store approval as orders over MCP |
| Prices the store names itself | ✅ `not_ready_for_payment` + a message, the quote is requested | ✅ `requires_escalation` + `continue_url` | Complete again once prices are released |
| Delegated payment | ✅ `dev.acp.tokenized.card` per provider (Stripe SPT, Adyen / Braintree vault tokens) | ✅ `com.google.pay`, `com.stripe.payments`, `<store>.network_token` | Handlers derived from the published payment providers ([Agent payments](#agent-payments-delegated-credentials)); the order is placed and charged at once |
| Decline | ✅ 200, `ready_for_payment`, message `payment_declined` (+ decline code), order placed and unpaid | ✅ 200, `ready_for_complete`, message `payment_declined` | Completing again with another credential charges the same order |
| 3-D Secure / SCA | ✅ `requires_escalation` + `continue_url` (the in-band `authentication_required` handshake is not done) | ✅ `requires_escalation` + `continue_url` | The buyer confirms at the PSP; the order is paid on return |
| Refund | ✅ `order.adjustments[]` type `refund`, `amount_refunded` total, `order_update` webhook | ✅ `adjustments[]` type `refund` on the order | Triggered by the store (`configbox:agentpay:refund`); neither protocol lets the agent ask for one |
| Webhooks to the platform | ✅ `order_create` / `order_update`, `Merchant-Signature` | ✅ the full order, signed with RFC 9421 by the store's ES256 key | A webhook of format ACP or UCP |
| AP2 | — | ✅ merchant authorization on every checkout; the checkout mandate is verified on completion | The payment mandate is kept with the payment (its hash in the ledger) and forwarded nowhere: no PSP takes AP2 v0.2 mandates in a charge API yet |
| Agent signatures | ✅ | ✅ | Web Bot Auth, Visa TAP, Mastercard Agent Pay; Ed25519, ES256, RSA-PSS, RSA v1.5 |
| Platform profile fetch / capability intersection (UCP) | — | ❌ not done | The store announces what it supports and accepts any https profile URL |
| ACP over MCP binding | ❌ | — | MCP is already served as CBX's own storefront tools |

## How it maps onto CBX

- **Who is buying.** The token's bound customer. The checkout goes through the same front door as
  the storefront MCP endpoint (`ConfigboxControllerApiv1::openAgentConnection()`): token audience and
  scopes, the storefront context, "may use AI agents", the acting agent, and its limits. An unbound
  token gets `401 requires_sign_in`.
- **Every step is a storefront tool.** `ConfigboxMcpHelper::runToolForAgent()` runs the same tool an
  MCP client calls, with the same scope gate, agent log and journal. So an ACP checkout and an MCP
  conversation leave the same trail.
- **Line items.** `product-<id>` starts the product's default configuration (`cbx_shop_start_configuration`
  + `cbx_shop_add_to_cart`). `configuration-<cartPositionId>` takes a configuration the agent built
  with the MCP tools. A quantity change is `cbx_shop_set_cart_quantity`; a line left out of an update is removed (`cbx_shop_remove_cart_line`). A line that is no longer in the
  cart is reported, not silently dropped.
- **Completing.** The steps run in this order:
  1. The address is saved when one was sent.
  2. The session's positions are moved into a cart of their own, so the rest of the customer's
     cart is not ordered.
  3. `cbx_shop_request_quote` runs with the shipping and billing address, the PO number as the
     reference, the cost centre and a note naming the protocol and session.
  4. The other positions go back into the customer's cart.
  5. `cbx_shop_accept_quote` runs with the store's published `invoice` payment method. When there
     is none, the order is placed unpaid and the store arranges payment. With a delegated credential
     the quote is accepted without a payment method and the order is then charged
     (`Commerce2PaymentService::chargeDelegated()`, see [Agent payments](#agent-payments-delegated-credentials)).

  The result maps as follows: `orderId` → completed; `awaitingApproval` / `awaitingStoreApproval`
  → pending approval; prices not released → awaiting prices; `checkoutUrl` → escalated, with
  `continue_url`.
- **Prices, tax and discount.** Before a quote exists the session's lines are priced as the order will be
  (`ConfigboxAgentCommerce::preview()` → `Commerce2FreezeService::figuresForTreatment()`): taxed for the
  address the quote will get - the one the agent sent, else the customer's default delivery address;
  billed to the customer's default billing address, else the agent's - and with the customer group's
  discount on the whole, split over the tax rates as the order splits it. A VAT-free export or
  intra-Community supply adds an `info` message with the note (Article 146 / 138). The lines stay at
  their regular price; the discount is a total of its own:

  | | ACP (`ConfigboxAgentCommerceAcp::documentTotals()`) | UCP (`ConfigboxAgentCommerceUcp::documentTotals()`) |
  |---|---|---|
  | lines at their regular price (what the line subtotals add up to) | `items_base_amount` | `subtotal` |
  | the group discount (only when there is one) | `discount` | `discount` |
  | after the discount | `subtotal` | - |
  | delivery (checkout only, 0: arranged by the store) | `fulfillment` | `fulfillment` |
  | tax, total | `tax`, `total` | `tax`, `total` |

  The same shape for the quote and order phases (the document's `total_discount`) and the ACP / UCP
  order resources, so the total the agent is told before completing is the order's `total_gross`.
  Type names: ACP 2026-04-17 `Total.type` enum; UCP's well-known types.
- **States.** The neutral status is translated per protocol:

  | CBX | ACP | UCP |
  |---|---|---|
  | open | not_ready_for_payment | incomplete |
  | ready | ready_for_payment | ready_for_complete |
  | awaiting_prices | not_ready_for_payment | requires_escalation |
  | pending_approval | pending_approval | complete_in_progress |
  | completed | completed | completed |
  | canceled / expired | canceled / expired | canceled |
  | escalated | requires_escalation | requires_escalation |

- **Storage.** `#__cbx_agent_checkout` holds one row per session: public id, protocol, status,
  customer, party, token, connection, cart, quote, order, the protocol-neutral state (JSON), the
  verified agent, and the AP2 mandates. When an order is made later from the session's quote (an
  approval), the row is found through `origin_quote_id`.

## Endpoints

| | |
|---|---|
| ACP discovery | `GET /.well-known/acp.json` |
| ACP checkout | `/cbx-api/acp/checkout_sessions[/{id}[/complete\|/cancel]]` |
| ACP feed | `GET /cbx-api/acp/feed.jsonl` (also `/feed`) |
| UCP profile | `GET /.well-known/ucp` |
| UCP checkout | `/cbx-api/ucp/checkout-sessions[/{id}[/complete\|/cancel]]` |
| UCP order | `GET /cbx-api/ucp/orders/{id}` |
| Invoice handler spec | `GET /cbx-api/ucp/handlers/invoice.json` |
| ACP card handler spec | `GET /cbx-api/acp/handlers/card(.json)` |
| UCP network token handler spec | `GET /cbx-api/ucp/handlers/network_token(.json)` |

The Joomla system plugin routes `/.well-known/acp(.json)` and `/.well-known/ucp(.json)` to
`controller=agentcommerce` (tasks `acpDiscovery`, `ucpProfile`), and `/cbx-api/acp|ucp/…` to its
tasks `acp` / `ucp`. The WordPress plugin (`configbox_cb_api_inject_params()`) does the same.
On Magento 2 the module's router (`Controller/Router.php`) names the same four tasks. Read request
headers with `KRequest::getHeader()`: WordPress adds slashes to `$_SERVER`, which breaks the quoted
ones (`UCP-Agent`, `Signature-Input`). The settings
screen lists the addresses for the platform (the "Addresses for agent platforms" panel).

### On Magento 2: the order is Magento's

Magento runs checkout, so completing a session places a **Magento order** (through `accept()`, as for an
agent on MCP - see [the platform guide](../platform/magento2/com_configbox_magento2_platform_guide.md)).
What follows from that:

- `ConfigboxAgentCommerce::isEnabled()` also needs `agentsMayPlaceHostOrders()`: a checkout nobody could
  finish is not announced. Otherwise everything answers 404, and the settings say why.
- **Invoice only.** `ConfigboxAgentPaymentHandlers::derive()` offers nothing where the host owns checkout:
  money taken through ConfigBox's providers would leave the Magento order unpaid. The three payment settings
  are not shown.
- The session's lines live in the customer's **ConfigBox** cart, which Magento's cart knows nothing about.
  The cart tools, withheld from assistants there, are open to the session's own steps only
  (`ConfigboxStorefrontCommerceHelper::withCheckoutCart()`).
- **Shipping is in the totals** from the first look on, and what Magento would refuse (no state in a US
  address, a product the shop does not sell, a tax that differs) is an error message in the session, before
  the agent completes: `KenedoPlatform::previewHostOrder()` builds the Magento cart unsaved
  (`AgentOrderPlacer::preview()`). After the order, the figures are the Magento order's
  (`getHostOrderCharges()`), and the customer's order page shows Magento's number and the shipping too.
- `order_number` (ACP) and `label` (UCP) are Magento's order number; `GET /orders/{id}` finds the order by
  either. The session sends the buyer's phone number and the state along with the address: Magento wants both.
- A Magento that cannot answer right now is a 503, which is not kept under the Idempotency-Key.

Spec: `tests/e2e/specs/agent-commerce-protocols.endpoint.spec.ts` in cbx-magento (API-AGC-M2-01 to 11).

## Settings

All are kept in the Commerce settings store (`#__cbx_commerce2_sysvar`). They appear under
**Settings → Customers' AI Assistants (Agentic Storefront)**.

| Key | Values | Default |
|---|---|---|
| `acp_enabled` | 0 / 1 | 0 |
| `ucp_enabled` | 0 / 1 | 0 |
| `ap2_enabled` | 0 / 1 (UCP only) | 0 |
| `agent_invoice_for` | `companies`, `everyone`, `nobody` | `companies` |
| `agent_payment_terms` | `immediate`, `net_15`, `net_30`, `net_60`, `net_90` | `net_30` |
| `agent_signatures` | `off`, `verify`, `require` | `off` |
| `agent_key_directories` | https URLs, one per line; `{keyid}` is replaced | empty |
| `agent_signing_key` | the store's ES256 key, encrypted (`ConfigboxSecretStore`) | made on first use |
| `agent_card_payments` | 0 / 1: agents may pay with a delegated credential | 1 |
| `agent_network_tokens` | 0 / 1: offer `<store>.network_token` (PCI DSS scope) | 0 |
| `google_pay_merchant_id` | the Google Pay merchant id (needed live) | empty |

The Stripe provider has one more setting, `agent_profile` (the Stripe profile agents grant Shared
Payment Tokens to); the agent-only providers declare theirs in `getFields()`.

The protocols also need the storefront MCP to be on (`ConfigboxStorefrontMcpHelper::isEnabled()`).

## Agent signatures

`ConfigboxAgentSignature` verifies RFC 9421 signatures in this order:

1. The first label present in both `Signature-Input` and `Signature`.
2. `created` / `expires` checks. Visa and Mastercard tags allow at most 8 minutes and need a
   nonce, and a nonce is used only once.
3. The covered components. `@method`, `@authority`, `@path`, `@target-uri`, `@scheme` and header
   fields are supported, including dictionary members (`;key="sig1"`). `content-digest` is checked
   against the body.
4. The key. It is taken **only from the trusted directories**: the one `Signature-Agent` names when
   it is trusted, then each trusted entry. Keys match by `kid` or by RFC 7638 thumbprint.
   Supported: Ed25519, ES256 (P-256), RSA-PSS SHA-256/512 and RSA v1.5.

An agent whose directory is not trusted is **never fetched** (no SSRF). It is recorded as
"claims <host>". The scheme is read from the tag: `web-bot-auth`, `agent-browser-auth` /
`agent-payer-auth` (Visa), or `agent-pay-auth` (Mastercard).

| Mode | Signed, verified | Signed, fails | Signed, unknown agent | Unsigned |
|---|---|---|---|---|
| off | not checked | not checked | not checked | ok |
| verify | recorded | **401 signature_invalid** | recorded as a claim | ok |
| require | recorded | **401** | **401** | **401 signature_missing** |

The outcome is written onto every agent activity row of the request (`agent_protocol`,
`agent_identity`, `agent_verified`). This happens for MCP calls too, whenever signatures are
checked. It is also stored on the checkout session.

## AP2 mandates

With `ap2_enabled`, every UCP checkout the store hands out carries `ap2.merchant_authorization`. That
is a detached ES256 JWS (`kid` = the profile key) over the JCS-canonical checkout without `ap2`. The
store keeps the hashes of the last 20 it issued per session. A completion needs
`ap2.checkout_mandate`, an SD-JWT. The store checks:

- the disclosures;
- `exp`;
- that `checkout_hash` / `checkout_jwt` is one the store issued for this session;
- the key-binding JWT against `cnf.jwk`.

A completion without a valid mandate is not done: the answer is the checkout with an error message,
as UCP specifies business outcomes. The mandate is stored on the session and logged as
`agent_commerce_mandate`. **Verifying the Payment Mandate is the PSP's job and is not done here.**
The end-to-end suite covers the merchant authorization and the refusal. A positive mandate round has
not been run against a real AP2 wallet.

## Webhooks

A webhook gets a **Format** (field `payload_format`: `cbx` by default, or `acp`, `ucp`). The two protocol formats send only
the order events, and only for orders placed through that protocol:

- **ACP**: `{type: "order_create" | "order_update", data: Order}`, signed
  `Merchant-Signature: t=<ts>,v1=<hmac-sha256 of "t.body">` with the webhook's secret, plus
  `Request-Id` and `Timestamp`.
- **UCP**: the full order, with `Webhook-Id`, `Webhook-Timestamp`, `UCP-Agent: profile="<store
  profile>"`, `Content-Digest`, and an RFC 9421 `Signature-Input` / `Signature` made with the store's
  ES256 key.

Delivery, retries and the delivery log are the normal webhook machinery (`com_configbox_webhooks.md`).

## Agent payments (delegated credentials)

An agent pays with a credential the buyer granted it. **There is no PSP-neutral agent token**: every
credential can be charged only at the PSP (or vault) that made it, or - for Google Pay - only by the
gateway the token was encrypted for. So the store announces, per protocol, exactly the handlers its
published payment providers can charge, and routes each credential back to that provider.

**Which stack.** Agent checkouts make Commerce 2 orders (`#__cbx_order`), so their payments are
Commerce 2 payments: providers under `payment_providers/<key>/` (`Commerce2PaymentProvider`), the
ledger `#__cbx_payment`, and the `payment.status_changed` webhook from `ledgerChanged()`. The classic
payments subsystem (`payments/core`, `payments/providers/*`, `#__cbx_classic_payments` (old name `#__configbox_payments`) /
`#__cbx_classic_payment_events` (old name `#__configbox_payment_events`)) settles classic `cbcheckout` orders and cannot settle a Commerce 2 order,
so it is not used here. PSPs that until now had only a classic integration got a thin **agent-only**
Commerce 2 provider (`Commerce2DelegatedProviderBase`): published like any other, never shown in the
human checkout (`ConfigboxModelPaymentProvider::getEnabledProviders()` leaves them out unless asked for
agents), with its few settings declared in `getFields()`. A field marked `secret` there is returned by
`getSecretSettingKeys()` and so stored encrypted and shown as "Stored - ends in ‧‧‧‧1234" like every
Commerce 2 provider secret (`Commerce2ProviderSecrets`, see [`secret`](property-types/secret.md)).

**The contract.** A provider that can charge delegated credentials implements
`Commerce2DelegatedPaymentProvider`:

| Method | |
|---|---|
| `getDelegatedCredentialTypes($settings)` | which of `shared_payment_token`, `google_pay`, `network_token` it can charge with these settings |
| `getDelegatedHandlerConfig($type, $settings)` | what the handler announces (ACP `psp` / `merchant_id`; the Google Pay gateway and its merchant id) |
| `chargeDelegatedCredential($ctx, $credential)` | one server-side charge: `paid`, `requires_action` (+ URL), or `declined` (+ decline code) |
| `refundDelegatedPayment($payment, $settings)` | full refund at the PSP |
| `cancelDelegatedPayment($payment, $settings)` | cancel one still waiting for the buyer |

**Idempotency keys.** A provider that sends one takes it from `Commerce2PaymentService::getRequestKey($ctx->paymentId)`, or
with a second argument for another request (`'capture'`, `'refund'`). It holds the payment's id and a random part stored
with the payment (`#__cbx_payment.request_key`, since 3.8.374): the same on a repetition, never the same in another store.
The id alone is not enough - two stores on one provider account reach the same id, and the provider then refuses the
second store's payment or answers with the first one's. A provider of your own should use it too.

**Derivation** (`ConfigboxAgentPaymentHandlers`, used by the Settings panel, both discovery documents
and every session, so they cannot disagree):

| Handler | Protocol | Offered when |
|---|---|---|
| `dev.acp.tokenized.card`, id `card_<provider>` | ACP | the provider takes `shared_payment_token` (Stripe with an agent profile, Adyen, Braintree) |
| `com.stripe.payments`, id `stripe_<provider>` | UCP | Stripe with an agent profile |
| `com.google.pay`, id `gpay_<provider>` | UCP | the **first** published provider that takes Google Pay - a token is encrypted for exactly one gateway |
| `<reverse store domain>.network_token`, id `ntok_<provider>` | UCP | `agent_network_tokens` is on and a provider takes network tokens (first one) |
| invoice | both | as before - needs no provider |

`agent_card_payments = 0` removes every delegated handler. Unpublishing a provider removes its handlers
from Settings, `/.well-known/acp.json` and `/.well-known/ucp` at once (API-AGPAY-01).

**Completing with a credential** (`ConfigboxAgentCommerce::complete()`):

1. The acting agent needs the level **Order** (`ConfigboxAgentPermission::getPaymentRefusal()`);
   otherwise 403, logged as refused.
2. The handler is found by id or name, the credential read from the instrument
   (`readCredential()`: ACP `payment_data.instrument.credential.token` or the older flat token; UCP
   `payment.instruments[0].credential`; network tokens need number, expiry and cryptogram).
3. The quote is accepted **without** a payment method; the order is placed.
4. `Commerce2PaymentService::chargeDelegated()` writes a ledger row (`initiated`), checks the
   credential type, its expiry and an ACP allowance (max amount, currency), and charges through the
   provider. The answer's amount is checked against the order like every other payment
   (`applyOutcome()`).
5. Paid: the session is completed. `requires_action`: the session is `requires_escalation` with
   `continue_url` (the PSP's 3-D Secure page); the ledger row is `pending` and the order is paid when
   the buyer comes back (`handleCallback()` asks the PSP). Declined: the order stays placed and unpaid
   (`payment_due`), the answer is HTTP 200 with a `payment_declined` message and the decline code;
   completing again with another credential charges **the same order**.
6. Quotes waiting for prices or approval are **not** charged: the credential would expire before the
   order exists. The answer says so; the agent completes again with a fresh credential.

**Never stored, never logged.** The ledger keeps the PSP's answer with the credential scrubbed out
(also its base64 and JSON-escaped forms) and a description (`brand •••• 4242, google_pay`); an AP2
Payment Mandate only as a hash. The test mock records requests with `Authorization` / `x-api-key`
redacted.

**Refunds.** `configbox:agentpay:refund <payment_id>` (or `--cancel`) refunds through the provider;
the ledger row becomes `refunded`, `payment.status_changed` goes out, and ACP / UCP webhooks send an
`order_update` whose order carries a `refund` adjustment (and ACP an `amount_refunded` total).

**Agent activity.** Each charge is an `agent_commerce_payment` entry: "Paid {amount} for order {order}
with {method}" (ok), "Paying … - the customer confirms the payment" (parked), "Tried to pay for
checkout {checkout} with {method}" (error / refused).

**Testing without accounts.** `Commerce2DelegatedHttp` serves canned answers instead of calling the
PSP when the guarded testautomation seam `agentPaymentMock` armed a file for that host
(`<data store>/imports/agent-payment-mock.json`); it is inert otherwise. The sandbox provider takes all
three credential types (`decline`, `insufficient`, `3ds` in the token steer it).

## Per PSP: what works, what cannot

Read on 2026-12-13 from each PSP's documentation (sources below).

| PSP | ACP delegated token | Google Pay (UCP) | Card network agent token | 3-D Secure | Refund | Note |
|---|---|---|---|---|---|---|
| **Stripe** (checkout provider) | ✅ Shared Payment Token: `payment_method_data[shared_payment_granted_token]`, `Stripe-Version: 2026-09-30.preview`; needs the Stripe agent profile | ✅ gateway `stripe` (the token holds a `tok_`) | ❌ Stripe charges only its own tokens; other networks' tokens go through Stripe's Resolve API to another PSP (private preview) | ✅ `requires_action` → `redirect_to_url` | ✅ `/v1/refunds` |  |
| **Adyen** (agent-only) | ✅ Adyen's ACP vault token as `storedPaymentMethodId` | ✅ `googlePayToken`, gateway `adyen` | ✅ `networkToken` + `mpiData` (TAVV, ECI) - Adyen enables it per account | ✅ `RedirectShopper` → `action.url`; `redirectResult` redeemed on return | ✅ `/payments/{psp}/refunds`; cancel `/cancels` |  |
| **Braintree** (checkout provider) | ✅ Braintree's ACP vault nonce (`tokencc_…`) via GraphQL `chargePaymentMethod` | ✅ gateway `braintree` (nonce inside the token) | ➖ possible ("bring your own token", `tokenizeNetworkToken`) but needs account enablement - not built | ❌ client-side only: an issuer that insists declines | ✅ `reverseTransaction` (void or refund) |  |
| **PayPal** (checkout provider with `checkout` = 1, else agent-only) | ❌ PayPal's ACP path is Braintree's vault (use Braintree) | ✅ `payment_source.google_pay.token`, gateway `paypalppcp` - **Agent Ready accounts only** (setting) | ✅ `payment_source.card.network_token` {number, expiry, cryptogram, eci_flag, token_requestor_id} | ✅ `PAYER_ACTION_REQUIRED` → `payer-action` link; captured on return | ✅ `/v2/payments/captures/{id}/refund` |  |
| **Mollie** (checkout provider with `checkout` = 1, else agent-only) | ❌ no delegate_payment | ✅ `googlePayPaymentToken`, method creditcard, gateway `mollie` | ❌ no network token or card number by API | ✅ `_links.checkout` | ✅ `/v2/payments/{id}/refunds`; cancel `DELETE` |  |
| **Authorize.net** (agent-only) | ❌ | ✅ `opaqueData` `COMMON.GOOGLE.INAPP.PAYMENT`, gateway `authorizenet` | ➖ `creditCard.isPaymentToken` + `cryptogram`; no ECI field - processor-dependent (setting) | ❌ no redirect in the API (a held transaction waits for review) | ✅ `refundTransaction`, `voidTransaction` before settlement |  |
| **Saferpay** (agent-only) | ❌ | ✅ `PaymentMeans.GooglePay.PaymentToken`, gateway `worldlinesaferpay` | ✅ `PaymentMeans.SchemeToken` (Worldline acquiring) | ❌ AuthorizeDirect has none (an issuer that insists declines) | ✅ `Transaction/Refund` + capture |  |
| **PayU** (Europe; checkout since 2026-12-23) | ❌ | ✅ `payMethods.payMethod {type PBL, value ap, authorizationCode}`, gateway `payu` | ❌ no field for it | ✅ `WARNING_CONTINUE_3DS` → `redirectUri` | ✅ `/orders/{id}/refunds` |  |
| **Nexi** | ❌ | ➖ XPay has `orders/googlepay`, Paygate a Google Pay token - three different Nexi APIs, and the store's classic Nexi integration is Nexi Checkout, which has none | ❌ | | | not built |
| **PostFinance Checkout** | ❌ | ❌ no endpoint takes an encrypted Google Pay token | ➖ `process-card-details` with `panType SCHEME_TOKEN` exists, but needs direct card tokenization, PCI attestation and has no documented 3-D Secure redirect | | | not built |
| **Klarna** | ❌ | ❌ | ❌ | | | not possible: Klarna authorizes only in its own widget; no server-side credential |
| **Square** | ❌ | ❌ Google Pay only through its own SDK nonce | ❌ | | | not possible |
| **Trustly** | ❌ | ❌ | ❌ | | | not possible: pay-by-bank needs the buyer's bank login |
| Invoice, bank transfer, Swiss QR bill | | | | | | not applicable: no credential; agents use the invoice handler |

**AP2.** No PSP documents accepting an AP2 v0.2 Payment Mandate in a charge API (Adyen, PayPal and
Worldline announced AP2 work, none publishes a field). The store verifies the checkout mandate itself
and keeps the payment mandate's hash with the payment.

**Sources** (read 2026-12-13): ACP spec 2026-04-17 and RFCs (github.com/agentic-commerce-protocol);
UCP v2026-08-25 payment guide and tokenization (github.com/Universal-Commerce-Protocol/ucp);
developers.google.com/pay/api/universal-commerce-protocol/google-pay-payment-handler; AP2 v0.2.0
(github.com/google-agentic-commerce/AP2); docs.stripe.com agentic-commerce (sellers/one-time-payments,
concepts/shared-payment-tokens, protocols/ucp/stripe-payments-handler), api/payment_intents, api/refunds;
docs.adyen.com online-payments/agentic-commerce (ACP, UCP), payment-methods/google-pay/api-only,
online-payments/network-tokenization; developer.paypal.com agent-ready (ACP, UCP with PayPal and with
Braintree), docs/checkout/advanced/3rd-party-token-processing, api/orders/v2; docs.mollie.com
direct-integration-of-google-pay; developer.authorize.net api/reference/features/in-app;
docs.saferpay.com integration-guide/payment-methods/google-pay, saferpay.github.io/jsonapi;
developers.payu.com/europe digital-wallets/google-pay; developer.nexi.it orders/googlepay;
checkout.postfinance.ch doc/api/web-service; docs.klarna.com; developer.squareup.com;
amer.developers.trustly.com; developer.visa.com Visa Intelligent Commerce; developer.mastercard.com
agentic commerce guide.

## Code map and tests

| File | What |
|---|---|
| `src/Agents/Controllers/AgentCommerceController.php` | Routing, headers, signature gate, token, idempotency, feed, error shapes |
| `helpers/agentcommerce.php` | `ConfigboxAgentCommerce`: settings, sessions, lines, completion, neutral view |
| `helpers/agentcommerceacp.php` | ACP translation (discovery, CheckoutSession, Order) |
| `helpers/agentcommerceucp.php` | UCP translation (profile, checkout, order, terms) and `ConfigboxAgentCommerceAp2` |
| `helpers/agentcommercekeys.php` | Store signing key, JWS/JCS, RFC 9421 signing, protocol webhooks |
| `helpers/agentsignature.php` | RFC 9421 verification, key directories, nonces, log annotation |
| `helpers/agentpaymenthandlers.php` | `ConfigboxAgentPaymentHandlers`: the handlers derived from the providers, credential parsing, handler specs |
| `helpers/commerce2delegatedpayment.php` | The `Commerce2DelegatedPaymentProvider` interface, `Commerce2DelegatedCredential` (redaction), `Commerce2DelegatedHttp` (curl + the test mock) |
| `helpers/commerce2delegatedproviderbase.php` | Base of the agent-only providers (settings from `getFields()`, 3-D Secure return) |
| `helpers/commerce2paymentservice.php` | `chargeDelegated()`, `refundDelegated()`, `cancelDelegated()` |
| `payment_providers/{stripe,braintree,sandbox}` | Checkout providers that also take delegated payments |
| `payment_providers/{adyen,authorizenet,payu,saferpay}` | Agent-only providers |
| `payment_providers/paypal` | Agent payments, and with the setting `checkout` the customers' checkout (redirect, captured on return or by webhook) |
| `payment_providers/mollie` | Agents and the checkout: the row's setting `checkout` decides (`isAgentOnly($settings)`) |
| `payment_providers/postfinance` | Checkout provider only, no delegated payments ([events](../customization/com_configbox_events_and_observers.md)) |
| `src/Payment/Commands/AgentPaymentRefundCommand.php` | `configbox:agentpay:refund` |
| `helpers/updates/3.8.161.php` | Tables `#__cbx_agent_checkout`, `#__cbx_agent_signature_nonce`, `#__cbx_agent_key_directory`; agent log columns; webhook `payload_format` |
| `helpers/updates/3.8.171.php` | Renames a webhook `format` column left by an early 3.8.161 to `payload_format` |
| `tests/support/agent-commerce-client.ts` (project) | An agent platform: discovery, sessions, Ed25519 request signing |
| `tests/specs/api/agent-commerce-protocols.spec.ts` (project) | API-AGC-01 to API-AGC-07 |
| `tests/specs/api/agent-commerce-payments.spec.ts` (project) | API-AGPAY-01 to API-AGPAY-11: derivation, pay, decline/retry, 3-D Secure, network token, level, refund, every PSP against its mocked API, Stripe test mode live, the Settings screen |
