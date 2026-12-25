---
sidebar_label: "AI in the back office"
sidebar_position: 6.5
description: "What's new for the people who run a store — an AI assistant in the back office that builds products and runs the store while you watch, the same abilities for your own AI tool through the store's MCP server, and the documentation as an MCP server that answers any question."
---

# Latest features: AI in the back office

> **Licence:** the AI Backend Assistant and the store's MCP server are part of the add-on **AI agents, procurement and API** - not in the base licence. The documentation's MCP server is free for everyone.

**Run the store by asking.** Describe a product and it is built — pages, questions, answers, texts in
every language, rules and prices — then checked the way a customer would use it. Ask for a shipping
method, a customer group, the status of yesterday's orders, and it is done. Ask how anything in CBX
works, and the answer comes from the documentation of the version you run. The pieces below make that
possible, and each works on its own.

← [Back to Latest features](README.md)

## At a glance

**Value:** The work of a back office — building the catalog, keeping it right, setting up and running
the store — done by describing the result instead of learning every screen first.

**For:** store owners and shop managers (who get the work done) · agencies and developers (who get an
agent that knows the product).

**Problem it solves:** A configurable catalog is real work: a product with ten questions, a few
rules and a price matrix is an afternoon of forms, and a new team member needs weeks before they find
their way around. Most of that work is not hard, only long.

**Key benefits:**
- **A product from a description**, built and checked in minutes, in every language the store runs.
- **You watch it happen**: the back office follows the assistant to whatever it has just built, and from CBX 4.1.0 the
  product grows on the shop's own page, hidden from visitors until you release it.
- **It cannot do more than you allow**: a reach setting for the panel, a scoped key for your own tool,
  and the same checks a form applies.
- **Mistakes can be undone**: the panel saves a copy of a product before it changes it.
- **Any question answered**, from the documentation, by the AI tool you already use.

| Piece | What it is | Admin guide |
|---|---|---|
| **AI Backend Assistant** | A chat panel on every CBX screen of the back office | [Run your store with the AI Backend Assistant](../../admin-guide/ai-assistant/run-your-store-with-the-backend-assistant.md) |
| **The builder in the shop** (from CBX 4.1.0) | The assistant beside the real product page; hidden until released | [Build a product in the shop](../../admin-guide/products/build-a-product-in-the-shop.md) |
| **Your own Claude app** (from CBX 4.1.0) | The Claude app or Claude Code works in the back office with your rights, and your screen follows | [Work from your own Claude app](../../admin-guide/ai-assistant/work-from-your-own-claude-app.md) |
| **The store's MCP server** | The same abilities for Claude, Claude Code or any MCP tool, with an API key | [Connect your own AI assistant](../../admin-guide/ai-assistant/connect-your-own-ai-assistant.md) |
| **The documentation's MCP server** | The whole documentation, searchable and readable by any AI tool, free | [Get answers with AI](../../admin-guide/ai-assistant/get-answers-with-ai.md) |

## The AI Backend Assistant: describe it, watch it being built

An **Assistant** button on every CBX screen opens a panel beside the screen. The administrator writes
what they want — *"Build a product for a made-to-measure oak desk: width, wood finish and a cable
outlet option"* — and the assistant builds it: the product, its pages, questions and answers, the
texts in every language of the store, the rules and the price calculation. Each step appears in the
panel as it happens, with a link to the record, and with **Follow along** on, the back office moves to
whatever was just built, the product tree opening at the right branch. At the end it configures the
product the way a customer would and reports what does not work — questions nobody can reach,
required questions nobody can answer, prices that come out as zero — before it says it is done.

It reaches as far as the store allows. **What the assistant may change** has three settings: the
catalog (the default), the catalog plus settings, tax, shipping and payment, or everything an
administrator can change — customers, reviews, the status of
orders, pending payments checked with the provider, API keys, and the installation's housekeeping.
**What the assistant may also read** (from CBX 4.1.0) lets it read quotes, orders and payments,
customers, or the store's health without changing them, so it can answer "how many quotes this week?"
on the narrower settings too.

What keeps it safe is built in rather than asked for:

- **A safety copy before every change to an existing product**, taken by the store, not by the
  model's judgement, and offered back in the panel with a **Restore this** button that writes the
  request for the administrator to send.
- **Big steps need words**: deleting a product with everything under it, importing over existing
  products and restoring a copy happen only when the administrator asked for exactly that.
- **The same validation as a form**, so it cannot store what an administrator could not.
- **Conversations kept per administrator** for 60 days, searchable, and resumed with their steps;
  a build that has started finishes even if the browser is closed.
- **Kept apart from visitor data**: back-office conversations never enter the visitor-conversation
  reports and are never passed to the vendor.

It keeps getting better with every release: whatever a store finds it does not do yet, we make it
do.

It runs on the provider you choose among Anthropic, OpenAI, Google Gemini and Moonshot AI (Kimi), with
the store's own key. The list is shorter than the storefront advisor's because only models that reliably
read attached images while they work are offered here.

Images work too: paste a screenshot or drop a photo on the panel and say *"use it as the product
picture"*. From CBX 4.1.0 the panel also takes other files a field of the store accepts, such as a film for the
gallery, and where a wish goes beyond the settings it names the right customization guides and writes the brief for a
developer or an AI coding agent.

- [Run your store with the AI Backend Assistant](../../admin-guide/ai-assistant/run-your-store-with-the-backend-assistant.md)
- [Choose your AI provider](../../admin-guide/ai-assistant/choose-your-ai-provider.md)
- [How it is built](../../technical/com_configbox_authoring_assistant.md)

## Your own Claude app works in the back office

> **Available from CBX 4.1.0.** CBX 4.0.x does not have it.

An administrator connects the Claude app they already have, the desktop app or Claude Code. They type there, and the app does
in the store what the panel's assistant can do. The open back office follows it: screens open and refresh, the page scrolls,
parts are outlined, and values are proposed in the form.

- **On the administrator's own Claude subscription.** The store needs no key from an AI provider.
- **With the administrator's rights and no others**, checked on every call. Blocking the account locks the app out.
- **It takes you to the product builder.** Write *"Take me to the product builder"* and the open tab changes to the shop, with the
  builder open and following along. The same way back.
- **Easy to connect**: a page in the menu checks whether the store is ready and gives the exact values for Claude's connector
  window, or a message to send to Claude Code, which sets itself up.
- **Three pages under AI Assistant**: Backend assistant, Product builder assistant and Shop assistant. Each says what it is for,
  checks what it needs and shows how to use it.
- **Under control**: every step is listed with its time; Pause and Disconnect are in the panel, and whoever may change the
  settings sees and stops everybody's apps. Unsaved input on the screen is never lost without asking.

- [Work from your own Claude app](../../admin-guide/ai-assistant/work-from-your-own-claude-app.md)
- [How it is built](../../technical/com_configbox_assistant_app.md)

## Build a product in the shop, on the real page

> **Available from CBX 4.1.0.** CBX 4.0.x does not have it.

The assistant also works in the shop itself. **Open the builder** opens the storefront with the assistant beside it: describe
a product, and the real product page grows in front of you, in the shop's own design. Nothing is public until you say so.

- **Hidden until released.** What the assistant adds is seen by the back office's own people only. Visitors, search
  engines, the sitemap and the shop's search do not get it, and it cannot be bought. Only a person releases, with a button;
  the assistant has no way to do it.
- **Try it or point at it.** Configure the page like a customer, or click a question, an answer or a product and say what
  should change there. **View as a visitor** shows it without the builder.
- **Your pictures and files.** Drop up to five on the panel and say what they are for. Each field's own rules on file type
  and size apply.
- **Page layouts, shown instead of described.** Ask which layout suits the product, and see it on the page.
- **Change a public product in peace.** Work on a hidden copy while visitors keep the product as it is. The release lists
  what changes, and it stays the same product: links, carts, quotes and orders keep working. Or change it directly, with a
  backup taken first.
- **A check before the release.** Can it be bought, does it have a price, are translations missing? A store adds rules of
  its own as warnings, which an administrator may override.
- **Start from an import.** A product package can arrive hidden, as the work in progress the builder goes on with.

Where it stops: *Point at it* needs a screen wider than a phone.

- [Build a product in the shop](../../admin-guide/products/build-a-product-in-the-shop.md)
- [Customize the builder: product checks, events, styles](../../customization/com_configbox_storefront_builder_customizing.md)
- [How it is built](../../technical/com_configbox_storefront_builder.md)

## Your own AI tool, through the store's MCP server

The panel is one client of the store's [MCP server](mcp-server.md). Any other works as well: Claude
Code, Claude, an editor's AI, any tool that speaks MCP, connected with an address and an API key.
The key's presets — *author*, *insights*, *improve*, *fulfilment*, *operator*, *everything* — decide what it may
touch, and the store enforces them on every call. On connecting, the tool asks the store to describe
itself — its records and fields, its languages, how a product is built, what it has been customized
with — so nobody has to explain the store to it.

- [Connect your own AI assistant](../../admin-guide/ai-assistant/connect-your-own-ai-assistant.md)
- [The MCP server, in full](../../technical/com_configbox_mcp_server.md)

## From what visitors asked to a better store, in one go

[Conversation insights](ai-assistant.md#what-it-could-not-do-becomes-data) turn what visitors asked for
and did not get into recommendations. Now an assistant can work through them: the panel in the back
office, or your own agent over MCP. It reads each recommendation with the conversations behind it, says
what it would change in the catalog or the store settings, does it when you agree, checks the result
and sets the recommendation to completed. The Recommendations screen shows both ways above the list: the
button for the assistant, and the MCP address for your own agent, with a key preset made for it and the
message to give it. Tick a few recommendations to have only those worked on.

- [Work through the recommendations](../../admin-guide/ai-assistant/connect-your-own-ai-assistant.md#work-through-the-recommendations)

## Any question answered: the documentation is an MCP server

The whole CBX documentation — the admin guide, the feature pages, the technical reference and the
customization guides — is a public MCP server at `https://docs.cbx-configurator.com/api/mcp`. Add it
to any AI tool, free and without sign-in, and ask in your own words: the tool searches, reads the
right pages in full and names them. Connected next to the store's own server, the same tool knows
how CBX works and what the store contains. For developers, the same documentation ships inside every
installation as plain text, so a coding agent reads exactly the installed version; the
[customization guides](../../customization/README.md) start with how to set one up.

- [Get answers with AI](../../admin-guide/ai-assistant/get-answers-with-ai.md)
- [Use these docs from your AI agent](https://docs.cbx-configurator.com/ai-agents)

---

*Next: [the MCP server](mcp-server.md) · [the AI assistant on the storefront](ai-assistant.md) ·
[back to Latest features](README.md)*
