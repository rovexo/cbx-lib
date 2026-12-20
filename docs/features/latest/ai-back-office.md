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
works, and the answer comes from the documentation of the version you run. Three pieces make that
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
- **You watch it happen**: the back office follows the assistant to whatever it has just built.
- **It cannot do more than you allow**: a reach setting for the panel, a scoped key for your own tool,
  and the same checks a form applies.
- **Mistakes can be undone**: the panel saves a copy of a product before it changes it.
- **Any question answered**, from the documentation, by the AI tool you already use.

| Piece | What it is | Admin guide |
|---|---|---|
| **AI Backend Assistant** | A chat panel on every CBX screen of the back office | [Run your store with the AI Backend Assistant](../../admin-guide/ai-assistant/run-your-store-with-the-backend-assistant.md) |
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
picture"*.

- [Run your store with the AI Backend Assistant](../../admin-guide/ai-assistant/run-your-store-with-the-backend-assistant.md)
- [Choose your AI provider](../../admin-guide/ai-assistant/choose-your-ai-provider.md)
- [How it is built](../../technical/com_configbox_authoring_assistant.md)

## Your own AI tool, through the store's MCP server

The panel is one client of the store's [MCP server](mcp-server.md). Any other works as well: Claude
Code, Claude, an editor's AI, any tool that speaks MCP, connected with an address and an API key.
The key's presets — *author*, *insights*, *fulfilment*, *operator*, *everything* — decide what it may
touch, and the store enforces them on every call. On connecting, the tool asks the store to describe
itself — its records and fields, its languages, how a product is built, what it has been customized
with — so nobody has to explain the store to it.

- [Connect your own AI assistant](../../admin-guide/ai-assistant/connect-your-own-ai-assistant.md)
- [The MCP server, in full](../../technical/com_configbox_mcp_server.md)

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
