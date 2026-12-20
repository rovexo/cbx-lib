---
sidebar_label: "The agentic storefront"
sidebar_position: 7
description: "Customers can now shop your store through their own AI assistant — headless, over MCP, with per-customer pricing, standards-based OAuth 2.1 consent, and a revoke button the customer controls."
---

# Latest features: the agentic storefront

> **Licence:** part of the add-on **AI agents, procurement and API** - not in the base licence. It can be tried free for 4 weeks.

**Your customers' AI assistants can now shop your store.** Not a chatbot bolted onto the page — a
**headless** surface where the assistant a customer already uses browses your catalog, configures a
product through its real rules, watches the price move, and fills their cart. Over the **Model Context
Protocol**, with no browser and no rendered page anywhere in the loop.

It is one endpoint. A customer points their assistant at `https://your-store/cbx-api/mcp`, signs in
once in their own browser, approves what the assistant may do, and from then on they can say *"find me
a linear luminaire for a 24-foot run, 4000K, and put it in my cart."*

← [Back to Latest features](README.md)

## At a glance

**Value:** Your customers can shop your configurable products through the AI assistant they already
use — at their own prices, with the same rules as your shop page.

**For:** end customer and B2B buyer (who bring the assistant) · merchant (who gets a new sales
channel at no inference cost) · AI agent.

**Problem it solves:** Buyers increasingly ask an assistant to find and specify products. A
configurable product is hard for an assistant to get right from a web page; without a proper
interface it guesses, and offers combinations that cannot be built.

**Key benefits:**
- A new way to buy, with nothing to install: the endpoint ships with CBX.
- The assistant configures correctly — every choice passes your real rules and prices.
- Each customer sees their own prices; a customer who may not see prices gets none.
- The customer stays in control: they approve access in their browser, see what the assistant did,
  and can switch it off.
- You pay for no AI model: the customer's assistant does the thinking.

**Proof points:**
- **Model Context Protocol (MCP)** endpoint at `/cbx-api/mcp`, with **OAuth 2.1** sign-in: PKCE
  (S256), exact redirect matching, rotating refresh tokens, audience-restricted tokens (RFC 8707),
  client self-registration (RFC 7591) and discovery metadata (RFC 8414, RFC 9728). → [The storefront MCP server](../../technical/com_configbox_storefront_mcp.md)
- **Re-reading what is still selectable costs 9.5 kB instead of 100.8 kB** on a real 21-question
  product — cheap enough that an assistant actually checks. (Measured on the demo catalog; see the
  section below.)
- **Price hiding is a data guarantee**: for a group that may not see prices, the price fields are left
  out of every answer, checked across eleven tools by an automated test that is proven to fail when
  the gate is broken. → [Pricing stays yours](#pricing-stays-yours)
- **Nine cross-customer attacks** (reading, writing, saving, removing, copying, reopening and
  re-pricing another customer's things) are refused, pinned by automated tests.
- A store can add its **own tools** to the same set in a few lines of code.
  → [Custom assistant tools](../../customization/com_configbox_custom_tools.md)

**What sets it apart:**
- Built for configurable products: the assistant can ask *why* an option is unavailable and preview a
  choice before making it.
- Shopping and back-office access can never be mixed in one token, so a customer's assistant cannot
  reach your catalog internals or other customers.
- Customer-facing controls (connected assistants, activity in plain words, a switch-off) on the
  customer's own account page.

**Platforms:** Joomla: built and tested · WordPress: the endpoint ships, not verified · Magento 2: the
endpoint ships; the account-page controls belong to CBX's own customer account, which Magento replaces
— check before promising them.

**Visuals:**
- [The sign-in step an assistant sends the customer to](../../admin-guide/ai-assistant/img/agent-sign-in.jpeg)
- [The consent screen: what the assistant may do](../../admin-guide/ai-assistant/img/agent-consent.jpeg)
- [Connected assistants on the customer's account page](../../admin-guide/ai-assistant/img/connected-assistants.jpeg)
- [Agent activity, in plain words](../../admin-guide/ai-assistant/img/agent-activity.jpeg)

---

## Why this is different from a chatbot

CBX already has an [AI advisor beside the configurator](ai-assistant.md) — a panel on your storefront,
your model, your prompt, your bill. That is a feature of *your* store.

This is the other direction. The customer brings their own assistant, in whatever surface they already
work in, and your store is one of the tools it can reach. You pay for no inference. You prompt no
model. **Your store is the thing being used, not the thing doing the using** — which is exactly why
the guarantees below sit in the data and the permission layer rather than in a prompt.

| | The chat advisor | The agentic storefront |
|---|---|---|
| Where it runs | your storefront page | the customer's own assistant |
| Who pays for the model | you | the customer |
| Who controls the prompt | you | not you — so nothing may depend on it |
| What it is | a feature of your store | your store as a **capability** of theirs |

---

## What an assistant can actually do

Typed tools — not an API a model has to be *described* in prose, but real tools with real schemas it
can call. The shopping set:

- **Browse and search** the catalog, with prices as *that customer's group* sees them, and read the
  extra product information a store publishes (manuals, technical data, certifications).
- **Configure** a product: start it, answer questions, get the running price, and ask *why* an option
  is unavailable — the rule taken apart into its conditions and what would satisfy them.
- **Preview** a choice before committing: what the price would become and which questions would open
  or close, changing nothing.
- **Work the cart**: add, change quantity, copy a line ("the same again but in blue"), reopen one for
  editing, remove, save the cart for later — and hand the customer a **URL** to open it in your shop.
- **Answer a file question** (a logo, a drawing) with the file's web address: the store downloads it
  inside its own network rules and checks it like an upload.
- **Find a dealer** (while the store runs its dealer locator): the sales partners nearest to a place,
  their details, and - for an agent signed in for a customer - a message passed to the partner's team.
- **Take a quote back to change it** (`revise_quote`, in a store that runs Commerce): its lines
  return to the cart, the quote is not edited behind anybody's back.

**Buying is a separate, higher permission.** With the shopping permissions alone, the assistant takes
the customer to a filled cart and gives them the link; addresses, delivery and payment stay on your
pages. In a store that runs Commerce, an assistant can also request quotes and — where the customer
may order, and within a spending limit they can set on the consent screen — accept a quote or place
an order. A connection always gets everything its person is permitted, no more and no less, and the
consent screen lists all of it, the binding part marked as binding. What an assistant did reads
*"You, via Claude"* on the customer's quotes and orders. That is its own subject:
[agentic procurement](agentic-procurement.md).

**And whatever your store adds.** The stock tools are shopping, which is the same everywhere. What a
particular store lets a customer do beyond it — work a quote, reserve dates, order against a project
number — is declared in your own code and merged into the same set, with the same scope rules and the
same impersonation. One declaration, and the on-site assistant gets it too.

- [The storefront MCP server, in full](../../technical/com_configbox_storefront_mcp.md)
- [Custom assistant tools](../../customization/com_configbox_custom_tools.md)
- [Admin Guide: let customers use their own AI assistant](../../admin-guide/ai-assistant/let-customers-use-their-own-assistant.md)
- [Agentic procurement](agentic-procurement.md) — quotes, orders, spending limits, system accesses,
  PunchOut and purchase orders

---

## The part that matters: it configures *correctly*

A product configurator is not a catalog with a shopping cart. Answers interact — choosing a direct
luminaire makes every indirect lumen output, colour temperature and lens impossible — and an assistant
that does not keep up will confidently offer a customer something the rules already ruled out.

CBX solves this in the surface itself, not in prompt advice:

**The rules run for real.** Every selection goes through the same engine, the same validation and the
same recalculation the browser storefront uses. There is no second implementation to drift.

**Availability is re-readable cheaply.** After each selection an assistant can ask what is still
selectable and get back just that — the answers that remain, and the ones that no longer do. On a real
21-question product that costs **9.5 kB** where re-reading the product structure costs **100.8 kB**.
That ten-fold difference is the whole feature: a re-read that expensive is one an assistant will skip,
and skipping it is precisely how it ends up offering the impossible.

**When something is refused, the refusal explains itself.** Not "invalid selection" — the governing
rule, which of its conditions currently fail, and the selections that would satisfy them. An assistant
can course-correct without a human in the loop.

---

## Pricing stays yours

Pricing in CBX is a **customer-group** property, and the agentic surface inherits it whole. Every tool
call runs *as one specific customer*, so their group's pricing simply applies:

- A customer whose group may not see prices gets the same tools with the **price keys absent** — not
  zeroed, absent. There is nothing to leak and nothing to argue a model out of.
- Per-product price switches (show the total but not what each option adds) are honoured identically.
- B2B net-price mode is honoured identically.

This is a **data** guarantee, not a prompt guarantee. That distinction is the point: a rule in a prompt
is a suggestion a determined visitor can talk a model out of. A figure that was never sent cannot be
leaked, whatever anyone says to the model.

- [Where prices come from](../../admin-guide/pricing/where-prices-come-from.md)

---

## Consent, and the customer's off switch

Access is **OAuth 2.1** — the standard the MCP authorization spec names, implemented properly rather
than approximated:

- The store hosts its own **authorization server**, because CBX is platform-neutral and none of its
  hosts ships one to borrow. Clients discover it: the `401` names the metadata document, which names
  the server, which names the endpoints.
- **PKCE is mandatory** (S256), redirect URIs are matched **exactly** (no open redirect), `state` is
  round-tripped, and a per-request nonce guards the consent step against CSRF.
- Access tokens are short-lived; refresh tokens **rotate** on use. Both are opaque and stored
  server-side, so revocation is immediate rather than eventual.
- Tokens are **audience-restricted** to your MCP endpoint and the server checks it — an agent cannot
  bring a token minted for somebody else's store.
- Clients register themselves (RFC 7591). **The assistant never sees the customer's password**: they
  sign in and consent in their own browser.

And then the half that customers actually feel — on their account page:

- **Connected assistants**: which agents hold access, and since when. A customer can connect several
  — one in Claude and one in ChatGPT, say — and each has **a name of its own** (asked for on the
  consent card, renamable), which the activity, approval e-mails and the documents it made show.
- **What each agent may do**, chosen per agent in four steps that each include the ones before:
  *See products and prices*, *Configure products and fill the cart*, *Configure products and request
  quotes*, *Order - within the limits*. Steps the store, the customer group or the company does not
  allow are greyed out with the reason. The step is checked at every call, tools above it are not even
  listed, and changing it needs no reconnect.
- **Hand-off links**: the agent can give the customer a link (`cbx_shop_get_handoff_link`) that opens
  a cart line or a configuration it prepared, in the customer's own signed-in session, with a banner
  "Prepared by your agent …". The link is valid for seven days and works only for that account.
- **Agent activity**, in their words, not the tool's: *"Started configuring Workbench"*, *"Added
  Workbench to the cart"*, with how each one ended. The store chooses how much is recorded — from
  orders, quotes and approvals only to every single selection and every look-up; the customer chooses
  what to see in a menu of checkboxes, and the notable entries stand out.
- **Turn off**, which bites on that assistant's very next call and ends the connection for good — the
  assistant cannot renew itself; the customer connects it again if they change their mind.

Who may connect an agent at all is the store's choice, per kind of customer — personal accounts,
company accounts, sales partners: **Always allowed**, **On request** or **Not allowed**, which a
customer group, a company or partner and the single customer can each say otherwise. Requests are
decided by store staff or by the customer's regional sales manager.
→ [Admin Guide: decide who may use an AI agent](../../admin-guide/ai-assistant/decide-who-may-use-an-ai-agent.md) ·
[named connections, permission levels and hand-off links, technically](../../technical/com_configbox_agent_access_and_order_approval.md#named-connections)

## The store hears what went wrong for the agent

An assistant's failed attempts are the most honest usability test a store gets. Each connection's
day is kept as a session in the **conversation journal**, marked *AI agent*: every request, what
the store answered, what was refused and where it went in circles, with rule-based checks (a cart
written to after it became a quote, for example) flagged before any model reads it. Before an
assistant adds to the cart or asks for a quote, the store can ask it for **feedback** — was it
easy, did it find what was needed, what was missing. The same scheduled review that reads visitor
conversations turns all of it into recommendations; a switch on both screens shows **Humans**,
**Agents** or **Both**.

- [Admin Guide: let your customers' AI assistants shop](../../admin-guide/ai-assistant/let-your-customers-ai-assistants-shop.md)
- [The agent journal and the feedback gate](../../technical/com_configbox_agent_journal_and_feedback.md)

---

## Why you can trust it with a customer's account

A standing credential that acts as one customer is a serious thing to hand out, and the design treats
it that way.

**Isolation is bidirectional and absolute.** A shopping token holds storefront scopes **or**
back-office scopes — never both, enforced when the token is minted. A customer's assistant is never
even *offered* the tools that read your catalog internals, your other customers, or your settings; and
a back-office token never sees the shopping tools. Neither is a subset of the other. Without this rule
a token acting as one customer could read every customer's data — the classic confused-deputy hole,
foreclosed by construction rather than patched.

**Ownership is re-checked on every single call.** A cart or configuration belonging to someone else is
refused, not merely hidden.

**And it has been driven hard, not just written.** The guarantees above are pinned by an automated
suite, and several of them exist *because* driving the surface as a real client broke it first:

- Nine different cross-customer attacks — reading, writing, saving, removing, copying, reopening and
  re-pricing another customer's things — all refused.
- The price gate walked across **eleven** tools, reads and writes alike, and **mutation-verified**:
  deliberately breaking the gate makes the test fail. A leak test that has never failed proves nothing.
- Two statefulness bugs found and fixed — both of which *reported success* while doing nothing, the
  worst shape a bug can take. Their tests now read back in a later request, because a spec that
  trusted the write's own response passed against the broken build.
- A tool result that came back empty is now reported as an error rather than as a success, because an
  assistant reads "success with nothing" as "it worked" and builds on it.

That record is offered deliberately. Anyone can list features; what should persuade you is that the
surface was attacked, measured and corrected before it was documented.

---

## Getting started

1. **It is already there.** The endpoint ships with CBX; there is nothing to install.
2. **Give a customer the URL** — `https://your-store/cbx-api/mcp` — and their assistant does the rest.
3. **For your own integrations**, mint a token directly:
   `configbox:token:mint "Concierge bot" --scope=storefront:write --for-customer=1234`.

## Requirements and platform availability

- The endpoint is part of the CBX application and ships on **Joomla, WordPress and Magento 2**. The
  account-page controls (connected assistants, activity, turn off) are part of CBX's own customer
  account; on Magento 2, where Magento owns the customer account, check the platform guide before
  promising them.
- A store can switch the whole surface off, and can decide whether a caller without a customer may
  browse at public prices.
- The customer needs an assistant that speaks MCP and supports OAuth sign-in.
- Search uses the store's [site search](site-search.md) where the host has one (Joomla today) and a
  built-in search elsewhere.

- [Admin Guide: let customers use their own AI assistant](../../admin-guide/ai-assistant/let-customers-use-their-own-assistant.md)
- [The full technical reference](../../technical/com_configbox_storefront_mcp.md)
- [API tokens and scopes](../../technical/com_configbox_api_tokens_and_scopes.md)
