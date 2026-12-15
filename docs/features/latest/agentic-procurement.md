---
sidebar_label: "Agentic procurement"
sidebar_position: 15
description: "Software that buys — a customer's AI assistant can find products, request quotes and place orders within a spending mandate, machine clients order without a person present, and purchasing systems PunchOut into the shop and send their purchase orders (cXML, OCI) - four end to end, two more for the cart."
---

# Latest features: agentic procurement

> **Licence:** part of the add-on **AI agents, procurement and API** - not in the base licence. It can be tried free for 4 weeks.

**A store that software can buy from.** Three kinds of buyer that are not a person at a browser can
now complete a purchase of a configured product: the customer's own **AI assistant**, a **machine
client** that orders unattended, and a **purchasing system** (SAP Ariba, Coupa, Oracle, Dynamics 365,
SAP S/4HANA, Jaggaer) that sends its user into the shop, takes the cart back as a requisition and then
sends the purchase order. All three go through the same configurator rules, the same customer prices
and the same spending limits as a person would.

← [Back to Latest features](README.md)

## At a glance

**Value:** Business customers can buy your configured products the way they already buy — through
their AI assistant, an unattended system, or their purchasing system — within limits they control.

**For:** B2B buyer (purchasing departments, operations teams) · AI agent · merchant · integrator.

**Problem it solves:** Many business purchases never pass through a shop's checkout: they go through
SAP Ariba or Coupa, or are delegated to an assistant or a replenishment job. A configurable product
that cannot be specified and ordered that way is left out of the purchase.

**Key benefits:**
- An assistant can find, specify, quote and order — under a permission level the customer grants
  separately.
- Spending mandates: limits per order and per month, and anything above waits for a person instead
  of failing.
- PunchOut and purchase orders: purchasing systems take a configured cart back, send the purchase
  order for exactly that cart, and get the confirmation, ship notice and invoice.
- Companies set up their purchasing system or ERP themselves - a system access with its own limits.
- A plain-words activity log for the store, the customer and the sales partner.
- The store can hold every agent order for staff approval.

**Proof points:**
- **On Joomla with Commerce, works with four purchasing systems end to end** - SAP Ariba (SAP Business Network), Coupa, Oracle Fusion Procurement and Microsoft Dynamics 365 Supply Chain Management - via cXML PunchOut and purchase orders, with order confirmations, ship notices and invoices sent back; **plus the PunchOut cart for SAP S/4HANA / SAP SRM** (OCI, including secure OCI 5.0) **and Jaggaer** (its sign-in and order channel inferred, not sourced). Tested against the cXML 1.2 and OCI 4.0/5.0 standards these systems use, not against a live instance; one purchase order per PunchOut cart, with the cart's quantities. → [PunchOut and purchase orders](../../technical/com_configbox_punchout.md),
  [the compatibility matrix](../../technical/com_configbox_machine_access.md#6-compatibility-matrix-38145)
- **cXML OrderRequest** new, change and cancel, answered with the cXML status codes, every document
  taken once; **SAP Business Network** through one supplier account; **secure OCI 5.0**; edit and inspect.
- **System sign-in** by client secret (with an overlap of up to 7 days when it is replaced),
  `private_key_jwt` (PEM or JWKS) or an API key for Power Automate.
- **Three consent levels** — read, write, order (`storefront:order`) — and **idempotency keys** on
  document-creating calls, so a retry never orders twice.
- **Product identifiers purchasing systems understand**: GTIN, manufacturer part number, brand,
  ECLASS, UNSPSC, order unit.
- **Machine discovery**: `/llms.txt`, an MCP server card at `/.well-known/mcp.json`, and an `Offer` in
  the product page's structured data.
- **Configuration codes** turn back into the configuration, and **reorder** repeats an order at
  today's prices.

**What sets it apart:**
- Configured products, not just SKUs: the line a purchasing system or assistant receives stands for a
  full configuration.
- "May this assistant buy?" has a graded answer — up to an amount, and a person above it.
- Nothing depends on a prompt: hidden prices are absent from the data and limits are enforced on the
  server.

**Platforms:** Joomla: built and tested · WordPress: the endpoint ships; buying tools, discovery and
PunchOut not verified · Magento 2: an agent's accepted quote can become a Magento order (off by
default, tested); discovery and PunchOut not verified.

**Status:** Built and tested against the published cXML and OCI protocols; not yet run against a live
instance of any purchasing system. Purchase orders by IDoc or EDIFACT (SAP without Ariba) are not taken,
and a purchase order must be the whole PunchOut cart at its quantities.

**Visuals:**
- [The consent screen with its permission levels](../../admin-guide/ai-assistant/img/agent-consent.jpeg)
- [Agent orders waiting for the store's approval](../../admin-guide/orders/img/agent-orders-waiting.jpeg)
- [Who may use an AI agent: the settings](../../admin-guide/ai-assistant/img/agent-access-settings.jpeg)
- [A customer's request to use an AI agent](../../admin-guide/ai-assistant/img/agent-access-request.jpeg)
- [The agent activity log](../../admin-guide/ai-assistant/img/agent-activity.jpeg) — needs retaking with curated data
- [PunchOut and purchase orders in the back office: the documents sent back](../../admin-guide/commerce/img/punchout-documents.jpeg)
- [The supplier network account (SAP Ariba)](../../admin-guide/commerce/img/punchout-network.jpeg)
- [A system access on the customer's page](../../customer-guide/img/system-checked.jpeg)
- Visual wanted: a PunchOut round trip — the purchasing system, the shop with "Transfer cart to
  purchasing system", and the requisition that comes back.

---

## Who it is for, and the problem it solves

Stores whose **business customers do not buy by clicking through a shop**: companies with a
purchasing system and an approval chain, customers who hand routine ordering to an assistant, and
integrators who want a configured product to arrive in another system as a line with a part number
and a price.

The [agentic storefront](agentic-storefront.md) already took an assistant as far as a filled cart.
What was missing was everything after it — the quote, the order, the question of *how much* an
assistant may spend, and the bridge to purchasing systems that never check out in a shop at all.

## What you can do with it

### Let an assistant find the right product

- **Search and page the catalogue** by words in the title, an identifier or the description.
- **Identifiers a purchasing system understands** on each product: GTIN, manufacturer part number,
  brand, ECLASS, UNSPSC and the order unit — filled in on the product form, returned only where the
  store filled them in — plus description, address, image, dispatch time and base weight.
- **A catalogue without a token**, if you opt in: the read tools answer a caller that has not signed
  in, at public prices, read-only and rate limited.
- **Signposts machines look for**: `/llms.txt` with the endpoint, how to authenticate and the products;
  an MCP server card at `/.well-known/mcp.json`; and an `Offer` with identifiers in the product page's
  structured data, shown only to a visitor who may see the price.

### Let it specify in one step

- **Apply several answers at once**, with a report per answer: accepted, refused (with the store's
  reason), changed by a later answer, or skipped.
- **Turn a configuration code back into a configuration.** The code is the product's code pattern
  filled in from the answers; it is frozen onto quote and order lines and printed on the documents.
  A code resolves only against the caller's own or their company's documents.
- **Compare** two to five configurations side by side, question by question, with prices.
- **Reorder** an earlier order at today's prices; a line whose answers are no longer accepted is left
  out and named.

### Let it buy: quotes and orders

- **Request a quote** from the cart, read quotes and orders, read and save addresses.
- **Accept a quote** or **place an order** — binding acts, behind their own permission level
  (`storefront:order`), above the one that fills a cart. A customer who connects an assistant chooses
  how far it may go.
- **Document-creating calls take an idempotency key**, so a retry after a timeout does not order twice.
  The key belongs to one connection: two assistants of one person never get each other's answer.
- **A cost centre** travels with the quote and the order and is printed on the documents; the order's
  confirmation is available as a PDF.
- **For sales partners**: an approved partner's assistant can list and save the partner's customers,
  raise documents for them and set the partner's own prices to its customer. Somebody who is not a
  partner yet can apply through the assistant.

### Decide how much software may spend: mandates

- **No limit unless somebody sets one.** The store does not cap what an assistant orders, and the
  consent screen asks for no figure.
- **Optional limits per connection, set by the customer** — a largest single order and a total per
  calendar month, both net, on the customer's "AI agents" page (or right on the consent screen). The
  store can still give a token it mints or a machine client a ceiling of its own.
- **The buyer's company limits apply too** — per order and per month — and the lowest of the three wins.
  See [companies and B2B accounts](b2b-companies.md).
- **Above a limit the order is parked, never refused.** It waits as a quote, the approvers are told,
  and the assistant gets back that it waits, why, and the address where a person approves.
- **An assistant can also work approvals** for an approver: list what waits and decide it — within that
  person's own limit, and never their own request.
- **A connection's ceiling is lifted only by the customer in person**, never by the connection.
- **The store can hold every agent order** until staff approved it (Settings → Customers' AI Assistants). The assistant is
  told the order waits for the store; staff approve or decline it with a message under *Commerce ›
  Agent orders to approve*. The customer's own limit comes first, the store second.

### Decide who may use an agent at all

Per kind of customer — personal accounts, company accounts, sales partners — the store chooses
**Always allowed**, **On request** or **Not allowed**; a customer group, a company or sales partner
and the single customer can each say otherwise, and the most specific level decides. On request, the
customer sends a request from their "AI agents" page, and **store staff or the customer's regional
sales manager** (the store's choice) approve or decline it under *Account requests*; both are
e-mailed. Staff can enable or block a single account at any time; taking the permission away turns
the assistant away at its next call without ending the connection.

Each connected agent has **a name** and **a permission level** of its own — *See products and
prices*, *Configure products and fill the cart*, *Configure products and request quotes*, *Order -
within the limits* — chosen by the customer below the ceiling the store, the group and the company
allow (a company that may only ask for quotes cannot give *Order*). The levels sit on top of the
OAuth scopes above and are checked at every call. See
[decide who may use an AI agent](../../admin-guide/ai-assistant/decide-who-may-use-an-ai-agent.md) and
[agent access and order approval](../../technical/com_configbox_agent_access_and_order_approval.md#permission-levels).

### Order with nobody present: system accesses

A company's administrator sets up a **system access** for its purchasing system, ERP, integration flow
or own agent on the "AI agents" page - at once, or after the store approved it, as the store decides.
The system shops as one more buyer of the company, at the company's prices, with its own largest order
and monthly total; above them the company's approvers decide (at a sales partner, the partner's
people). It signs in with the OAuth `client_credentials` grant and a secret, with `private_key_jwt`, or
with an API key for tools that cannot fetch a token (Power Automate). A replaced secret can keep working
for up to seven days, the company can restrict it to its own addresses, it is listed as a "System" on
the company tab, and its calls are in the agent activity log. See
[Give purchasing and ERP systems access](../../admin-guide/commerce/give-purchasing-systems-access.md)
and [the customer's guide](../../customer-guide/connect-your-purchasing-system.md).

### Meet purchasing systems where they are: PunchOut

- **OCI and cXML**, the two formats purchasing systems use to "punch out" into a supplier's shop.
- The purchasing system signs in with a **PunchOut account** that is bound to one shop customer, so
  everyone arriving through it sees that customer's prices.
- The user configures and fills the cart as usual. The cart page then offers **Transfer cart to
  purchasing system** in place of the checkout, and the lines go back as a requisition: description,
  quantity and unit, net unit price and currency, the configuration code (or the SKU) as the supplier
  part number, the answers as long text, and dispatch days, classification and manufacturer part number
  where the product has them.
- **The purchase order comes back** (cXML `OrderRequest`) once the buyer approved the requisition in
  their system, and becomes an order - only if it is exactly the cart that went back, line by line,
  with the same configurations and prices. Changes of the reference and addresses and cancellations
  are taken; a resend never orders twice. By default the company's limits are not applied again: the
  buyer's system ran its own approval.
- **The documents go back**: order confirmation, ship notice with carrier and tracking number, and the
  invoice, queued and retried, every attempt on record in the back office.
- **SAP Ariba** through one supplier account on SAP Business Network, the buyer's network ID picking
  the customer; **secure OCI 5.0** for SAP; the buyer's system can **reopen** a transferred line
  (edit, inspect).
- **Four purchasing systems work end to end** (SAP Ariba, Coupa, Oracle Fusion Procurement, Dynamics 365
  SCM); SAP S/4HANA / SRM and Jaggaer for the PunchOut cart - see the count under *At a glance*.

### Let AI shopping platforms check out: ACP, UCP, AP2

- The store speaks the two **agent checkout protocols**: the **Agentic Commerce Protocol** (ACP,
  OpenAI and Stripe, release 2026-04-17) and the **Universal Commerce Protocol** (UCP, Google and
  partners, release 2026-08-25). A platform finds the store at `/.well-known/acp.json` or
  `/.well-known/ucp`, reads the product feed, and checks out for the customer account it linked.
- The **configured product is the line item**, and completing a checkout places the order **on
  invoice with the buyer's purchase order number** and the store's payment terms, or paid at once
  (below). It runs through
  the same quote, limits and approvals as every other agent order. The totals the platform sees are
  the ones the order will charge: the buyer's group discount as a total of its own, and tax worked out
  for the delivery address (a VAT-free export or intra-Community supply says so).
- **AP2 mandates** (v0.2): the store signs each checkout it offers and completes only with the
  buyer's mandate for exactly that offer.
- **Signed agents**: requests signed under Web Bot Auth, the **Visa Trusted Agent Protocol** or
  **Mastercard Agent Pay** are verified against the key directories the store trusts, and the agent
  appears by name in the activity log.
- Order webhooks go to the platform in its own format and signature.
- **Agents can pay at once** with a credential the buyer gave them — a card token from an ACP
  platform, Google Pay, or a card network agent token (Visa Intelligent Commerce, Mastercard Agent
  Pay) — charged through the store's own payment provider. The agent needs the *order* level; a
  declined card leaves the order placed and unpaid, and 3-D Secure sends the buyer to the bank's page.
- One switch per protocol, all off by default. → [Agent commerce protocols](../../technical/com_configbox_agent_commerce_protocols.md)

#### Which payment providers take agent payments

| Provider | Card tokens from ACP platforms | Google Pay | Card network agent tokens | Tested how |
|---|---|---|---|---|
| Stripe | Shared Payment Tokens | yes | no | Google Pay live (test mode); SPT against the documented API |
| Braintree | vault token | yes | no | against the documented API / built |
| Adyen *(AI agents)* | vault token | yes | yes | against the documented API / built |
| PayPal *(AI agents)* | no | "Agent Ready" accounts | yes | against the documented API / built |
| Mollie, PayU *(AI agents)* | no | yes | no | against the documented API |
| Authorize.net, Saferpay *(AI agents)* | no | yes | where enabled | against the documented API / built |

Only Stripe's Google Pay path has run against a real account; the rest are **not yet verified with a
live account**. Nexi, PostFinance Checkout, Klarna, Square and Trustly cannot take agent payments.
Card network agent tokens pass through the store's server and are off by default — see
[PCI DSS: what this means for you](../../admin-guide/ai-assistant/let-ai-platforms-check-out.md#pci-dss-what-this-means-for-you)
and the [full table](../../admin-guide/ai-assistant/let-ai-platforms-check-out.md#which-payment-providers-can-take-payments-from-ai-agents).

### See what it did: the agent activity log

- **Every action of an assistant is one line** in plain words - "Added Workbench to the cart",
  "Placed order O-000001 - € 1,710.00 net" - with who it acted for, through which connection, and how
  it ended: done, refused (with what the assistant was told), failed, or waiting for an approval.
- **The store sees all of it** under Agent activity, with filters for the days, the kinds of action
  (a menu of checkboxes - configurator selections off until wanted, product look-ups split by what was
  looked up), "Notable only", the outcome, the customer or company, the agents and free text. Notable
  entries - orders, quotes, approvals, deletions, anything refused, failed or waiting - stand out. **Each customer sees their own**
  in their account, and sales partners in the partner area.
- **You choose how much is recorded** - orders, quotes, approvals and deletions only, also changes (the default), or everything
  down to each single selection - and **for how long** (90 days by default, the finest entries 14).

## How it works, at a glance

- **One endpoint.** The assistant-facing tools are part of the store's MCP endpoint
  (`/cbx-api/mcp`) — the same one the [agentic storefront](agentic-storefront.md) describes, with the
  same OAuth 2.1 consent and the same customer-controlled off switch.
- **Three levels of consent**: read (browse), write (configure, fill the cart, ask for quotes — all
  revocable, none binding) and order (commit to a purchase).
- **The multi-step tools are composed from the single-step ones**, so every answer passes the same
  rules and calculations as a click in the browser.
- **PunchOut is a serializer over the cart** — there is no second catalogue and no second price list
  to keep in step. The transferred cart is frozen as a quote; the purchase order is checked against it.

## What makes it different

- **Configured products, not just SKUs.** A purchasing system or an assistant receives a line that
  stands for a full configuration, identified by a code that can be turned back into that
  configuration.
- **Spending authority is part of the design.** The question "may this assistant buy?" has a graded
  answer — up to this amount, and a person above it — rather than yes or no.
- **Refusals explain themselves**, in the store's own words, so an assistant can correct course
  without a person in the loop.
- **Nothing depends on a prompt.** Prices a customer may not see are absent from the data; limits are
  enforced on the server.

## Requirements, limits and platform availability

- **Quotes, orders, mandates and purchase orders are part of Commerce**, the store's module for quotes, orders,
  companies and customers, which is switched on per store and is off by default. The catalogue search,
  the identifiers and the specification tools belong to the MCP endpoint itself.
- **Platforms.** Built and tested on **Joomla**. The MCP endpoint ships with CBX on every host. On
  **Magento 2**, an assistant's accepted quote can become a real **Magento order** (off by default,
  with an offline payment method and a shipping method chosen for agent orders; tested by the
  Magento suite) — see the
  [Magento platform guide](../../platform/magento2/com_configbox_magento2_platform_guide.md#ai-agents-placing-shop-orders-3865).
  The discovery addresses, PunchOut and system accesses have **not been verified on WordPress or
  Magento 2**, nor the buying tools on WordPress.
- **The purchasing systems are tested against their published protocols**, not against a live
  instance; nothing is certified. Not taken: purchase orders by IDoc or EDIFACT (SAP S/4HANA without
  Ariba), a purchase order that combines carts, orders part of one or changes a quantity, and separate
  identities for the users inside one PunchOut account.
- The public catalogue and the rate limits are system variables, without a screen.
- **Dispatch time is one figure per product**, not per configuration; there is no stock information.
- **The newest MCP revision (2026-07-28) is implemented from the published specification**, beside the
  three earlier revisions with a handshake; it has not been tested against a reference client, and its
  `Origin` validation and method-header checks are not implemented.
- **Agent checkout protocols (ACP, UCP)**: Joomla only so far (the addresses are routed by the Joomla
  plugin). Delegated card payments need a payment provider that can charge the credential (see the
  table above); only Stripe's Google Pay path is verified against a live account. No PSP documents
  taking an AP2 payment mandate yet: the store verifies the checkout mandate itself and keeps a hash of
  the payment mandate with the payment. UCP platform profiles are not fetched to narrow the
  capabilities.
- **The on-site chat advisor does not have the buying tools**; they are for a customer's own assistant.
- **A PunchOut session** returns one cart, lasts eight hours at most, and its start link works once.

## Where to read more

- [The storefront MCP server](../../technical/com_configbox_storefront_mcp.md) — every tool, the
  catalogue, discovery, limits and approvals
- [PunchOut and purchase orders](../../technical/com_configbox_punchout.md) — addresses, fields, the
  order rules, the cXML status codes, the documents back, what holds and what is not built
- [System accesses](../../technical/com_configbox_machine_access.md) — the model, sign-in methods and
  the compatibility matrix with the count
- [Admin Guide: PunchOut and purchase orders](../../admin-guide/commerce/set-up-punchout-accounts.md) ·
  [connect SAP Business Network](../../admin-guide/commerce/connect-sap-business-network.md)
- [API tokens and scopes](../../technical/com_configbox_api_tokens_and_scopes.md#12-beyond-the-scope-order-ceilings-machine-clients-rate-limits)
  — order ceilings, machine clients, rate limits
- [The CLI commands](../../technical/com_configbox_cli_commands.md) ·
  [webhooks](../../technical/com_configbox_webhooks.md)
- [Admin Guide: let customers use their own AI assistant](../../admin-guide/ai-assistant/let-customers-use-their-own-assistant.md)

---

*Next: [the agentic storefront](agentic-storefront.md) · [companies and B2B accounts](b2b-companies.md) ·
[back to Latest features](README.md)*
