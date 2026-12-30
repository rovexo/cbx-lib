---
sidebar_label: "The AI assistant"
sidebar_position: 7.5
description: "What's new in the configurator chat advisor — it acts through the same API the page uses, journals every action, and files what it could not do as measured demand."
---

# Latest features: the AI assistant

> **Licence:** part of the add-on **AI agents, procurement and API** - not in the base licence. It can be tried free for 4 weeks.

**An advisor from the first question to the checkout and the quote request, running on the AI provider you choose — and, behind it,
the record of everything it did and everything it could not.** It is the largest single addition of this period, and it is
deliberately not a chatbot bolted onto a product page: it is a second client of the API the page itself
runs on, which is what makes it safe and what makes it useful.

← [Back to Latest features](README.md)

## At a glance

**Value:** An expert salesperson beside every configurator, in the visitor's language — and a record
of what your customers asked for that you could not yet offer.

**For:** end customer (who gets advice) · merchant (who gets the sales and the insight).

**Problem it solves:** Configurable products have many options and visitors often do not know which
ones they need. Without help they leave, or they phone. And a store rarely learns *why* a visitor
left.

**Key benefits:**
- Visitors get answers and the configuration done for them — the assistant makes the selections,
  explains what is unavailable and adds the result to the cart.
- It goes with them to the end: in the checkout and on the quote request it fills in the details, the addresses and the
  payment method from what the visitor writes, says what is missing, and sends a quote request after a yes. Accepting the
  terms and placing the order stay with the visitor.
- A second assistant on product lists finds the right product among many and hands the visitor over.
- It can never do anything the visitor could not do themselves, and never reveals prices a customer
  group may not see.
- What it could not do becomes a ranked list of wishes, with the visitors' own words.
- Findings go to the right people — content, product, developers, the store team, the vendor — as
  work: handed out by a supervisor or taken by each group's people, with deadlines, notes, a status
  (open, in progress, ready for review, completed, dismissed), reminders and a dashboard panel; the
  vendor's ones are reviewed and redacted before they are sent, unless the store sends them
  automatically.

**Proof points:**
- **Runs on the AI provider you choose**, with the store's own account and API key: Anthropic (Claude,
  recommended), OpenAI, Google Gemini, Moonshot AI (Kimi), xAI, Mistral AI, DeepSeek or MiniMax. Only
  models that passed CBX's own live tests are offered. Keys are stored encrypted and never leave the
  server. → [Choose your AI provider](../../admin-guide/ai-assistant/choose-your-ai-provider.md)
- **The conversation and its analysis can run on different models**, also of different providers.
  → [AI providers](../../technical/com_configbox_ai_providers.md)
- **One state, two clients**: the assistant's tools are the same tasks the page's own JavaScript
  calls, in the visitor's own session. → [The concept](../../technical/com_configbox_chat_advisor.md#1-the-concept--one-state-two-clients)
- **Conversations are journaled**: each turn, each tool call, each attempted selection with its
  outcome, with a retention setting. What is said in the checkout and on the quote request is not kept.
- **What the checkout form holds stays in the shop**: the AI provider gets what the visitor writes in the chat, and of the
  form only which fields are filled, empty or wrong; saved addresses by name and city.
  → [What reaches the AI provider](../../technical/com_configbox_chat_advisor.md#14-the-checkout-and-the-quote-request-checkout-quoterequest)
- **Price hiding is enforced in the data**, not just in the prompt: a group that may not see prices
  gets no price fields at all. → [Where prices come from](../../admin-guide/pricing/where-prices-come-from.md)
- **Four separate permissions** (may add to cart, may drive the page, may change the cart, may help in the checkout) and a
  per-session rate limit.

**What sets it apart:**
- An assistant that *acts* in the configurator, rather than a chat window that only talks.
- Unmet demand is measured, not guessed: a wish filed with a visitor's own request is kept apart from
  one the assistant noticed itself.
- Your product knowledge (manuals, technical data) can be plugged in, and the same knowledge reaches
  your customers' own AI assistants.

**Platforms:** Joomla: built and tested · WordPress: ships (shared application); the checkout and the quote request are
tested there · Magento 2: ships on the configurator page; the checkout is Magento's own, so the assistant is not in it,
and its help on CBX's quote request page is not separately verified.

**Visuals:**
- [One conversation: what was said, chosen and refused](../../admin-guide/ai-assistant/img/conversation.webp) — dark version too
- [The conversations](../../admin-guide/ai-assistant/img/journal.webp) — dark version too
- [A conversation that became a quote and an order](../../admin-guide/ai-assistant/img/conversation-order.webp) — dark version too
- [One recommendation](../../admin-guide/ai-assistant/img/recommendation-detail.webp) — dark version too
- [Recommendations, in the order to do them](../../admin-guide/ai-assistant/img/recommendations.webp) — dark version too
- [The assistant's settings](../../admin-guide/settings/img/settings-ai-assistant.webp)

---

## What the visitor gets

A floating chat panel beside the configurator. The assistant knows the product — structure, answers,
prices, descriptions, detail panes, and **how the calculated prices come about**: which questions and
answers are priced by a formula, a matrix or code, and what that calculation reads, so "a shorter run
would be cheaper" is reasoned from the catalogue and the exact figure comes from a what-if — talks in
the visitor's language, and **acts**: makes selections, explains why an option is unavailable, runs
what-ifs without committing them, scrolls the page to the question it is discussing, opens a cart
configuration for editing, and adds the finished configuration to the cart.

And on the **product list and product pages**, a second assistant with a different job: it knows the whole catalog
rather than the product in front of it, asks what the visitor's job actually needs, narrows the range,
and then **hands them over** — opening the right product's configurator, or putting a
non-configurable product straight into the cart. It has its own switch, because a single-product
store has nothing to advise on and a store with thin catalog copy would rather not have an assistant
improvising about it; everything else (key, model, persona, house rules, rate limit, journal) is
shared with the configurator advisor.

### In the checkout and on the quote request

From the cart the assistant opens the checkout or the quote request, and stays. The visitor writes *"to our office in Graz,
Mrs Huber, by invoice"*, and it fills in the form with the page's own controls:

- private or company, contact details, the delivery and billing address (new or saved), the payment method, the reference and
  the note. It asks for what is missing and does not make anything up: a value the visitor did not write is refused.
- **A quote request** it sends itself, after the visitor said yes in a message of their own.
- **An order** it only prepares. The box that accepts the terms and the order button are the visitor's; the assistant has no
  tool for them. Nor for signing in and passwords.

It has its own permission, on by default, and works in the Commerce checkout, not in the classic one.

- [How it works, and what reaches the AI provider](../../technical/com_configbox_chat_advisor.md#14-the-checkout-and-the-quote-request-checkout-quoterequest)
- [Change it for your store](../../customization/storefront/checkout-and-quotes.md#the-assistant-on-these-pages)

While the store runs its [dealer locator](sales-partners.md#send-buyers-to-the-partner-near-them-the-dealer-locator),
every assistant also finds the sales partners near the visitor - "is there a dealer near Linz?" -
and gives their address, phone, website and the link to their details; asked to, and after the
visitor has confirmed the message, it passes it to the partner's team.

The conversation keeps up with the visitor: the cursor is back in the input after every answer, and a link to a
page of the shop opens that page with the conversation open - without a trace of it in the address. With the
product finder on, the same holds for the website's other pages.

- [The configurator chat advisor, in full](../../technical/com_configbox_chat_advisor.md)
- [The product finder](../../technical/com_configbox_chat_advisor.md#13-the-product-finder-the-productlist-surface)
- [Admin Guide: set up the assistant](../../admin-guide/ai-assistant/set-up-the-assistant.md)

## One state, two clients — why it is safe

The assistant's tools are thin wrappers over the **same controller tasks the page's own JavaScript
calls**, executed in the visitor's own request and session. So:

- There is **one** configuration state — the session's cart position.
- There is **one** validation path: the same ownership, product, selectable and confirmation guards
  that protect the page protect the assistant.
- There is **one** refresh mechanism — after the assistant acts, the panel re-renders from the server,
  so its work looks exactly like the visitor's own clicks.

The consequence is the whole security story: the assistant **can never do anything the visitor could
not do themselves**. No admin surface, no catalog write, no other customer's data behind any tool. Even
prompt injection is bounded by it — visitor text goes into messages, never the system prompt, so a
hostile conversation can at worst call the visitor-scope tools.

- [The concept, and the security stance it produces](../../technical/com_configbox_chat_advisor.md#1-the-concept--one-state-two-clients)
- [The runtime API both clients use](../../technical/com_configbox_runtime_api.md)

## Honesty is configured, not hoped for

The prompt guardrails encode failure modes the journal actually caught, which is worth knowing before
deciding whether to switch it on:

- **Never claim an unverified change** — a selection that did not stick is a failed selection whatever
  the engine said.
- **Live state outranks conversation history** — the visitor clicks between messages.
- **Preset defaults are not the visitor's choices.**
- **Pricing language follows the visitor's customer group** — no figure is called net or gross unless
  the data's own fields say so for that figure, and a group that
  [may not see prices](../../admin-guide/pricing/where-prices-come-from.md) is not told them.
- **The hard rule:** saying "I can't" without filing a wishlist item in the same turn is forbidden.

- [The behavioral contract](../../technical/com_configbox_chat_advisor.md#6-the-behavioral-contract-prompt-guardrails)

## What it could not do becomes data

The assistant files what it could not deliver, categorized: missing product information, a missing
capability, an observed bug, a translation gap, UX friction. An item filed **with** a visitor's
triggering request counts as measured demand; one filed without is a gap the assistant noticed itself,
and the two are kept apart on purpose.

Three layers sit over that:

- **The demand ledger** — every wish carrying a visitor's own words, aggregated live by category over a
  selectable window. Plain SQL, no analysis run, no tokens: it is current the moment a visitor asks for
  something the shop cannot do.
- **Per-conversation lessons** — a review of the full transcript: what worked, what went wrong, every
  wishlist item judged in context, and the gaps the runtime tagging missed.
- **A durable recommendation backlog** — one row per distinct problem, owned by one stakeholder, with a
  status lifecycle (open, in progress, ready for review, completed, dismissed). It replaced snapshot
  reports because a frozen duplicate of a self-maintaining list only invites reading a stale copy. New
  evidence against a *completed* recommendation opens it again, marked **Came back**: the fix did not
  hold.
- **A screen that says what to do first** — the open recommendations in order: waiting for your review, do
  first, worth doing, can wait. Each has a page of its own with what to do, the visitors' words, who has it
  and what happened so far. Changes save in place with their messages next to the field, and several can be
  handed to the assistant or dismissed at once. Your own AI agent can deal with all of them over
  [MCP](mcp-server.md).
- **A workflow for people** — each group's people as user accounts, optionally one
  supervisor who hands items out with a deadline, a notes thread and a history per item, daily
  reminders, a dashboard panel, recommendations written by people next to the analysis' ones, and a
  review before the vendor's ones leave the store.

- [The wishlist, the journal and the analysis layers](../../technical/com_configbox_chat_advisor.md#7-the-wishlist)
- [Admin Guide: work the wishlist](../../admin-guide/ai-assistant/work-the-wishlist.md) ·
  [work on recommendations](../../admin-guide/ai-assistant/send-recommendations-to-your-team.md) ·
  [decide who acts on them](../../admin-guide/ai-assistant/decide-who-acts-on-recommendations.md) ·
  [review what goes to the vendor](../../admin-guide/ai-assistant/review-what-goes-to-the-software-vendor.md)
- [The recommendation workflow](../../technical/com_configbox_recommendation_workflow.md)

## The conversations

The store sees how far each conversation got: asked, configured, in the cart, on to checkout or quote, with a link to the quote or
the order that came out of it. Its page reads like the conversation, and tells what the visitor chose from what the assistant chose.

Behind it lies the full record:

Every conversation up to the cart, every turn, and every event inside a turn (what is said in the checkout and on the quote
request is not recorded): the model's stated reasoning, each tool
call with its payload and outcome, each attempted selection with its previous value and whether it was
accepted, each page action **with the reason the model gave**, each refused confirmation, each error.
One card per action — a tool call and what it meant are two rows by design, and the timeline pairs them
back so a selection reads *Battery capacity: 750 Wh (was 625 Wh)* rather than three ids.

It is gated **stricter than the admin area** — it shows visitors' words verbatim — and pruned by a
retention setting.

- [The journal's tables and event taxonomy](../../technical/com_configbox_chat_advisor.md#8-the-journal)
- [Admin Guide: read the conversations](../../admin-guide/ai-assistant/read-the-conversation-journal.md)

## Getting the findings to the people who can act

The same findings, seen one audience at a time — content managers, the product owner, developers, the
vendor, the store team — each with its own contact settings and a way out of the admin: an approved
email, recorded with its exact text, flipping the covered items to *sent*.

- [Admin Guide: send recommendations to your team](../../admin-guide/ai-assistant/send-recommendations-to-your-team.md)
- [The outreach layer](../../technical/com_configbox_chat_advisor.md#9-the-analysis-layers)

## Running it

Settings live in the store settings' **AI Configurator Assistant** group: **two enable switches** —
one for the configurator advisor, one for the product finder on list and product pages — the corner its button floats in, API key, chat model,
analysis model, persona, greeting, house rules, four separate permissions (may add to cart, may drive
the page, may change the cart, may help in the checkout), a per-session rate limit, journal switches and retention. The API key
never leaves the server.

The product finder's switch defaults **off**, including on installs already running the advisor: it is
visitor-facing and billed per conversation, so it is a decision rather than something an update makes
for you.

Two commands support it: `configbox:chatadvisor:analyze` runs the lessons sweep and enforces journal
retention; `configbox:chatadvisor:relay` handles pending relays. Both want a cron entry.

- [Configuration](../../technical/com_configbox_chat_advisor.md#2-configuration) ·
  [the commands](../../technical/com_configbox_cli_commands.md#1-the-commands) ·
  [scheduling them](../../admin-guide/getting-started/schedule-the-recurring-scripts.md)

**Rolling it out to some visitors first** — staff, one customer group, one country — is an observer
rather than a setting, because who should see an assistant is a policy no setting can anticipate.
`onConfigboxChatAdvisorIsAvailable($surface)` returns `false` to withhold it, and it withholds
properly: the panel does not render, its assets do not load, and the endpoint refuses. A CSS rule
would leave a live API in front of anyone who reads the page source. The surface it receives is
`configurator`, `cart`, `productlist`, `checkout` or `quoterequest`, so each can be rolled out separately.

- [Events & observers → AI assistant](../../customization/com_configbox_events_and_observers.md)

## Teaching it what the product *is*

Everything above is about what can be **chosen**. The advisor holds the configurator — pages,
questions, answers, prices, what applies — and that is the whole of what it knows, which means a
question like *"is 2,400 lm enough for a 4-metre ceiling?"* gets answered from whatever a
general-purpose model believes about your product category. It does not decline. That is the failure
mode worth designing against: a confident wrong answer about a technical product is more expensive than
no answer.

So a store can plug its own knowledge in — photometrics, installation sheets, certifications, a spec
database — as content that rides along in the prompt, or as something the advisor **fetches when the
conversation turns that way**. The same registry feeds your customers' own agents over the
[agentic storefront](agentic-storefront.md), so both doors answer from the same material.

- [Product information sources](../../customization/com_configbox_product_information_sources.md)

## Giving it something to *do*

The same argument one step further. What the advisor can DO is a fixed list — set a selection, add to
the cart, open a configurator — and in a great many installs the thing the person in front of the
configurator is actually working is not a cart: it is a quote, a project, a reservation. That work is
already built in the store's own code, and an assistant that cannot reach it has to end every useful
conversation with "now go and do it yourself".

So a store declares its own **tools**. One declaration is picked up by the panel and by your
customers' own agents over the [agentic storefront](agentic-storefront.md), the callback runs as the
customer it is about, and a tool can finish by taking the visitor to the page where the rest of the job
lives.

- [Custom assistant tools](../../customization/com_configbox_custom_tools.md)

## Making a custom question type legible to it

A stock question type needs no help. A custom one — especially one whose selection is a JSON object —
is a black box to a model, which guesses at the payload, gets rejected by the store, and the
conversation dies. The framework lets a type *state* what a client would otherwise have to guess.

- [Question types the AI understands and controls](../../customization/com_configbox_question_types_and_ai.md)

## Two AI surfaces, two trust models

The assistant and the [MCP server](mcp-server.md) are both AI surfaces over the same store, and they
are deliberately not the same thing: the assistant is driven by an anonymous visitor and scoped to that
visitor's own cart position; the MCP server is driven by an operator's assistant — over the command
line, over HTTP with an API key scoped to what that job needs, or as the back-office assistant panel
in the admin, which runs the same tools for the administrator at it and never more than they may do
by hand.

- [Where the MCP server docks in](../../technical/com_configbox_chat_advisor.md#11-where-the-mcp-server-docks-in)

---

*Next: [payments & commerce](payments-and-commerce.md) · [catalog operations](catalog-operations.md) ·
[back to Latest features](README.md)*
