---
sidebar_label: Let AI shopping platforms check out
sidebar_position: 11
description: Switch on the checkout protocols of OpenAI (ACP) and Google (UCP), let agents pay by card, Google Pay or card network token through your payment providers, see which provider takes what and what it means for PCI DSS, decide who may order on invoice, and recognise signed agents from Visa, Mastercard and ChatGPT.
---

# Let AI shopping platforms check out

> **Audience:** store owners and shop managers · **Scope:** the agent commerce settings, payments by
> AI agents, which payment providers take them, PCI DSS, the addresses you give a platform, and order
> webhooks for platforms · **Last reviewed:** 2026-12-13

**What this does** — AI shopping platforms use standard checkout protocols to buy for their users:
the **Agentic Commerce Protocol** (ACP, from OpenAI and Stripe) and the **Universal Commerce
Protocol** (UCP, from Google and partners). Switch one on, and a platform that a customer connected
to their account can put configured products in a checkout and place the order - **on invoice with
the customer's purchase order number**, or **paid at once** with a payment method the customer gave
the agent: a card token, Google Pay, or a card network's agent token (Visa Intelligent Commerce,
Mastercard Agent Pay). The payment goes through your own payment provider. The order lands in the
customer's account like any other. The customer's limits and your approval of agent orders apply as
usual.

## Before you start

- On **Magento**, an agent's checkout ends in a Magento order. Under **Orders placed by AI agents**, first
  switch on **AI agents may place shop orders** and choose a payment and a shipping method. Agents order
  **on invoice only** there: the parts of this page about paying by card, Google Pay or network token do not
  apply. The agent sees the shop's shipping charge before it orders.
- **Let customers connect their own AI assistant** must be on (see
  [Let your customers' AI assistants shop](let-your-customers-ai-assistants-shop.md)). A checkout
  always acts for one customer account.
- Decide who may use an agent at all: [Decide who may use an AI agent](decide-who-may-use-an-ai-agent.md).

## Switch a protocol on

1. Open **Settings** and unfold **Customers' AI Assistants (Agentic Storefront)**.
2. Switch on **Agentic Commerce Protocol (ACP)**, **Universal Commerce Protocol (UCP)**, or both.
3. Choose **Who may buy on invoice through these protocols**:

   | Choice | What it means |
   |---|---|
   | **Company and sales partner accounts** | The usual choice for a business store. Other customers can prepare a checkout and finish the order in the shop. |
   | **Every customer account** | Any account may order on invoice through a platform. |
   | **Nobody - agents only prepare orders** | A platform fills the checkout; the customer always places the order in the shop. |

4. Choose the **Payment terms announced to agents**, for example **30 days net**. Platforms show
   these terms to the buyer. Your invoices do not change because of this setting.
5. Save.

## Let agents pay

Agents pay through the payment providers you already have. You do not set up payment methods for
agents separately: what your published providers can charge is what the platforms are offered.

1. Open **Settings**, section **Payment Methods**, and in the list **Payment providers** publish a
   provider that takes payments from AI agents, and enter its keys. Which provider takes what is in
   the table [below](#which-payment-providers-can-take-payments-from-ai-agents). Use the provider's
   test mode until you have tried it.

   Methods marked **(AI agents)** take payments from agents only. Your customers never see them in
   the checkout.
2. In **Settings**, under **Customers' AI Assistants (Agentic Storefront)**, check that **AI agents
   may pay** is on (it is by default).
3. For Google Pay in live mode, enter your **Google Pay merchant ID** from the Google Pay and Wallet
   Console.
4. Leave **Card network agent tokens** off (the default) unless you have read
   [PCI DSS: what this means for you](#pci-dss-what-this-means-for-you) and your acquirer or payment
   provider has confirmed in writing that you may take them. With it on, the token number, its expiry
   and a one-time code pass through your server on their way to the provider.
5. Save. The panel **Payment methods for AI agents** shows, per protocol, what is now offered and
   which provider charges it.

To pay, an agent needs the level **Order** from its customer (see
[Decide who may use an AI agent](decide-who-may-use-an-ai-agent.md)). An agent that may only prepare
quotes is refused, and the refusal shows in **AI agent activity**.

What happens when an agent pays:

- **Paid** - the order is placed and paid at once.
- **Declined** - the order is placed and waits for payment. The agent is told the card was declined
  and can pay with another one; the same order is then paid.
- **The bank wants the customer to confirm** (3-D Secure) - the agent sends the customer to the
  bank's page. The order is paid as soon as they confirm.
- **The order needs prices or an approval first** - nothing is charged yet. Once the order is
  approved, the agent pays with a fresh payment method.

To refund a payment an agent made, run `php cli/joomla.php configbox:agentpay:refund <payment id>`.
The money goes back through the provider, and the platform is told about the refund.

## Which payment providers can take payments from AI agents

An agent's payment method can be charged only by the payment provider it was made for. There is no
token that every provider accepts. So what agents can pay with depends on which providers you
publish.

The columns:

- **Card tokens from ACP platforms** - ChatGPT and other platforms using the Agentic Commerce Protocol
  hand the store a token for the buyer's card, made by your payment provider.
- **Google Pay** - an encrypted Google Pay token made for your payment provider; the store passes it
  on as it is.
- **Card network agent tokens** - a token from Visa Intelligent Commerce or Mastercard Agent Pay,
  with a one-time code (cryptogram). Read [PCI DSS](#pci-dss-what-this-means-for-you) before you use
  them.
- **3-D Secure** - whether the buyer's bank can ask the buyer to confirm the payment.
- **Tested how** - **Live**: charged and refunded against the provider's test mode. **API copy**:
  run in our test suite against a copy of the provider's documented API, not yet verified with a live
  account. **Built**: built to the provider's documentation, not yet run.

| Provider | Card tokens from ACP platforms | Google Pay | Card network agent tokens | 3-D Secure | Tested how |
|---|---|---|---|---|---|
| **Stripe** | Yes - Stripe Shared Payment Tokens (1) | Yes | No (2) | Yes | Google Pay: **Live**. Shared Payment Tokens: **API copy** |
| **Braintree** | Yes - from Braintree's vault (3) | Yes - enter the **Tokenization key** | No (4) | No (5) | Google Pay: **API copy**. Card tokens: **Built** |
| **Adyen (AI agents)** | Yes - from Adyen's vault | Yes | Yes (6) | Yes | Google Pay with 3-D Secure: **API copy**. Card tokens, network tokens: **Built** |
| **PayPal (AI agents)** | No - use Braintree (3) | Yes, on "Agent Ready" accounts only (7) | Yes (6) | Yes | Google Pay: **API copy**. Network tokens: **Built** |
| **Mollie (AI agents)** | No | Yes - enter the **Profile ID** | No | Yes | **API copy** |
| **Authorize.net (AI agents)** | No | Yes - enter the **Payment gateway ID** | Depends on your processor (6) | No (8) | Google Pay: **API copy**. Network tokens: **Built** |
| **Saferpay (AI agents)** | No | Yes | Yes, with Worldline as acquirer (6) | No (5) | Google Pay: **API copy**. Network tokens: **Built** |
| **PayU (AI agents)** | No | Yes | No | Yes | **API copy** |

Only Stripe's Google Pay payments have been run against a real provider account so far. Use the test
mode of any other provider, and make a test payment and a refund, before you switch it to live.

1. Enter your **Stripe profile for AI agents**. Shared Payment Tokens are a preview at Stripe: your
   Stripe account needs access to Stripe's agentic commerce for sellers.
2. Stripe charges only tokens that Stripe made.
3. PayPal's route for ChatGPT and other ACP platforms is Braintree's vault, so publish Braintree for
   card tokens from those platforms.
4. Braintree can take network tokens once Braintree enables them for your account. The store does
   not use this yet.
5. These providers have no 3-D Secure step for payments made from a server. When the buyer's bank
   insists on 3-D Secure, the payment is declined. The agent is told and can pay another way.
6. Needs two switches: **Card network agent tokens** in **Customers' AI Assistants (Agentic
   Storefront)**, and the provider's own **Card network agent tokens** field. The provider must also
   have enabled network tokens for your account.
7. Switch on **Google Pay for AI agents** and enter your **Merchant ID**. This works only on PayPal
   accounts that PayPal made "Agent Ready".
8. Authorize.net has no 3-D Secure step. A payment that Authorize.net holds for review waits until you
   decide it there.

A Google Pay token is made for exactly one provider, and so is the route for network tokens. When
several published providers could take them, only one is offered. The panel **Payment methods for AI
agents** shows which one.

**Providers that cannot take payments from AI agents:**

- **Nexi** - the Nexi API the store uses (Nexi Checkout) cannot take a Google Pay token or a network
  token from a server.
- **PostFinance Checkout** - no PostFinance API takes an encrypted Google Pay token. Network tokens
  would need direct card handling with its own PCI DSS proof, and there is no 3-D Secure step for it.
- **Klarna** - Klarna approves a payment only in its own window, with the buyer present.
- **Square** - takes Google Pay only through its own browser component, not from a server.
- **Trustly** - a bank payment needs the buyer to sign in to their bank.
- **Invoice, bank transfer and Swiss QR bill** - these are not card payments. Agents order on
  invoice with the customer's purchase order number instead; see **Who may buy on invoice through
  these protocols** above.

## PCI DSS: what this means for you

> **This is general information, not legal or compliance advice.** Which questionnaire applies to
> your store, and what you must do, is decided by your acquirer (the bank that accepts card payments
> for you) or your payment provider. Ask them before you go live, and follow what they say.

PCI DSS is the card industry's security standard. It applies wherever card data is stored, processed
or sent on. Every store that takes card payments must comply with it and confirm that, usually once a
year. Most small and mid-size stores confirm with a **self-assessment questionnaire (SAQ)**. Which
one depends on how card data reaches you. Your payment provider or acquirer tells you which one, often
in its dashboard.

How much of PCI DSS lands on your store depends on what reaches your server when an agent pays.

### Card tokens from ACP platforms, Google Pay and provider vault tokens

What reaches your server: a token that only your payment provider can use. Stripe's Shared Payment
Token is a reference to a card held by Stripe, limited to an amount and a time. A Google Pay token is
encrypted for your provider; your store passes it on as it is and does not decrypt it (it holds no key
for that). The vault tokens of Adyen and Braintree are references to a card held by them. Your store never sees a card number. It
keeps only the card brand and the last four digits.

What this means:

- These payments add no card data to your server. So the questionnaire your normal checkout puts you
  in usually stays the same. For a store whose customers pay on the provider's page or in the
  provider's card fields, that is often **SAQ A**, the shortest one.
- This is not certain. SAQ A was written for online stores that hand payment handling entirely to a
  provider, so that the store itself stores, processes and sends on no card data at all. Agent
  payments are made from your server to the provider, a case the SAQ A criteria do not describe. PCI's
  own guidance also notes that encryption alone does not take card data out of scope, which matters
  for the encrypted Google Pay token. **Your acquirer or provider decides** whether these payments
  keep you on SAQ A. Ask them and keep their answer.

What you still have to do, whatever the questionnaire:

- Complete the yearly self-assessment your provider or acquirer asks for, and any scans it asks for.
- Serve the whole site over HTTPS.
- Keep Joomla, ConfigBox, PHP, the server and every extension up to date.
- Give every administrator their own account with a strong password and two-factor authentication.
  Keep the number of administrator accounts small, and remove accounts nobody uses.
- Let only the people who need it see and change the payment settings.
- Use the provider's test mode and test keys until you are ready to take real money.

### Card network agent tokens

What reaches your server when **Card network agent tokens** is on: the token number, its expiry date
and a one-time code (cryptogram). Your store sends them on to the provider at once and does not keep
them. But they do pass through your server.

How PCI treats them:

- The PCI Security Standards Council says that a payment token made and used as the card networks'
  token specification (EMVCo) describes is **not** card data for a merchant. Systems that also handle
  real card numbers stay in scope.
- In practice that is not where it ends. A token number looks exactly like a card number, and your
  server cannot tell the two apart. A real card number sent the same way would be card data passing
  through your server.
- Payment providers are careful with these credentials. When Stripe hands card-network credentials
  to a store for use with another provider, it encrypts those within PCI scope unless the store has
  filed proof of PCI DSS compliance. Providers also enable network tokens per account.

So expect your acquirer or provider to treat this option as handling card data. That usually means
**SAQ D**, the full questionnaire, or whatever they require instead. In practice SAQ D means the whole
PCI DSS - Stripe counts more than 300 security controls. Among other things:

- a network and servers set up and maintained to PCI's rules (the systems involved are usually kept
  apart from the rest, to limit what is in scope);
- vulnerability scans of your servers from inside, and every three months from outside by an
  Approved Scanning Vendor (ASV);
- penetration tests, at least once a year and after big changes;
- a log of every access to the systems involved, reviewed regularly;
- access only for people who need it, each with their own account and two-factor authentication;
- written security policies, security training for staff, and an incident response plan;
- depending on your payment volume and the card brands' rules, a Qualified Security Assessor (QSA)
  who signs your questionnaire or, for the largest stores, carries out the assessment instead.

The list is a summary for orientation; the SAQ D for Merchants document in the PCI document library is
the authority.

**Our recommendation:** leave **Card network agent tokens** off. Switch it on only when your acquirer
or provider has confirmed that they accept network tokens from you, and your store is ready for the
scope that comes with it. Prefer card tokens from ACP platforms and Google Pay: they ask far less of
your store.

### What never to do

- **Never log the content of agent checkouts or payment provider calls.** The store already removes
  card details and tokens from its own records. The risk is logging you add: web server or proxy
  request logs with bodies, debugging extensions, error reporting tools that capture requests.
- **Never write card or token details into order notes, custom fields or emails.**
- **Never paste API keys or secrets into support tickets, chats, emails or screenshots.** If it
  happened, replace the key at the provider.
- **Never use live keys on a test site, a staging site or a copy of your store.** Use the provider's
  test keys there.

### Sources

PCI Security Standards Council:

- Document library (PCI DSS v4.0.1, SAQ A, SAQ D for Merchants, tokenization guidelines):
  https://www.pcisecuritystandards.org/document_library/
- FAQ 1326, How does PCI DSS apply to EMVCo Payment Tokens?:
  https://www.pcisecuritystandards.org/faq/articles/Frequently_Asked_Question/how-does-pci-dss-apply-to-emvco-payment-tokens
- FAQ 1385, Which types of tokens are addressed by the PCI SSC tokenization documents?:
  https://www.pcisecuritystandards.org/faq/articles/Frequently_Asked_Question/which-types-of-tokens-are-addressed-by-the-pci-ssc-tokenization-documents
- FAQ 1086, How does encrypted cardholder data impact PCI DSS scope?:
  https://www.pcisecuritystandards.org/faq/articles/Frequently_Asked_Question/how-does-encrypted-cardholder-data-impact-pci-dss-scope
- Updates for merchants validating to SAQ A (January 2025):
  https://blog.pcisecuritystandards.org/important-updates-announced-for-merchants-validating-to-self-assessment-questionnaire-a

Payment providers and card networks:

- Stripe, integration security guide: https://docs.stripe.com/security/guide
- Stripe, guide to PCI compliance (merchant levels, who signs): https://stripe.com/guides/pci-compliance
- Stripe, Shared Payment Tokens for sellers (section "Meet PCI requirements"):
  https://docs.stripe.com/agentic-commerce/concepts/shared-payment-tokens?agent-seller=seller
- Adyen, PCI DSS compliance guide: https://docs.adyen.com/development-resources/pci-dss-compliance-guide
- Google Pay, payment handler for the Universal Commerce Protocol:
  https://developers.google.com/merchant/ucp/guides/google-pay-payment-handler
- Mastercard, agentic commerce guide for merchants:
  https://developer.mastercard.com/merchant-cloud/documentation/tutorials-and-guides/agentic-commerce-guide/21/

## Give the platform your addresses

Below the settings, **Addresses for agent platforms** lists what a platform asks you for: the
discovery document, the checkout address, the product feed (ACP), the business profile (UCP) and
the address where accounts are linked. Each row shows whether its protocol is on.

A platform links a customer's account in one of two ways:

- the customer signs in and approves the connection (the platform does this for you), or
- you issue an API key bound to the customer under **Automation → API Keys**.

## Tell the platform about orders

A platform expects to hear when an order it placed is created or changes.

1. Open **Webhooks** and add a webhook.
2. Enter the address the platform gave you and the secret you agreed on.
3. Set **Format** to **Agentic Commerce Protocol (ACP)** or **Universal Commerce Protocol (UCP)**.
4. Tick the order events and save.

A webhook with a protocol format only sends orders that were placed through that protocol. Other
events and other orders are left out.

## Recognise signed agents

Visa (Trusted Agent Protocol), Mastercard (Agent Pay) and ChatGPT sign the requests their agents
send, so you can tell who is calling.

1. Set **Signed AI agents** to **Check signed agents and record who they are**.
2. Under **Agent key directories you trust**, enter one address per line: where the keys of the
   agents you recognise are published. For ChatGPT that is
   `https://chatgpt.com/.well-known/http-message-signatures-directory`. Visa and Mastercard give you
   theirs when you join their programmes.
3. Save.

From then on, a correctly signed agent is shown with its name in **AI agent activity**. A request
whose signature does not match is refused. An agent you have not listed still gets through, and is
recorded as unconfirmed.

Choose **Require a signed agent for checkouts through a protocol** to accept checkouts only from
agents with a valid signature.

## Require the buyer's mandate (AP2)

With UCP on, **Require AP2 mandates for UCP checkouts** makes the store sign every checkout it
offers. It then completes a checkout only when the platform presents the buyer's mandate for exactly
that offer. The mandate is the proof that the buyer allowed the agent to buy, and it is kept with the
order. Leave this off unless the platforms you work with send AP2 mandates.

## What happens to an order

- The order appears in **Orders** and in the customer's account, with the purchase order number as
  the customer's reference and a note naming the protocol.
- When the order is above the customer's limit, it waits for the customer's approver. When you hold
  agent orders for approval, it waits for you. The platform is told that the order is pending.
- When the store sets this customer's prices itself, a quote request reaches you first. Once you
  release the prices, the platform completes the checkout again.
- When the agent paid, the payment shows on the order with the provider that charged it.
  **AI agent activity** shows each payment, each declined attempt and each payment waiting for the
  customer's confirmation.
