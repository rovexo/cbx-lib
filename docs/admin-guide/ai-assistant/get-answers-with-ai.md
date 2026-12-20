---
sidebar_label: Get answers with AI
sidebar_position: 1.6
description: Ask an AI anything about CBX and your store, in your own words. The documentation is an MCP server any AI tool can read, and the store answers about itself.
---

# Get answers with AI

> **Audience:** store owners, shop managers, back-office staff and the developers who help them · **Scope:** getting answers about CBX and about your own store from an AI assistant · **Last reviewed:** 2026-12-16

**What this does** — You never have to search this guide by hand. Ask an AI in your own words —
*"How do I give dealers their own prices?"*, *"Why can a customer not pick walnut for the outdoor
bench?"* — and it answers from the documentation of the CBX version you run, and from your store's
own data. Two sources, both readable by AI:

| Source | Answers questions like | How to reach it |
|---|---|---|
| **The CBX documentation** — this guide, the feature pages, the technical reference and the customization guides | *How does …?* *Where do I set …?* *What is the difference between …?* *Can CBX …?* | Any AI tool that speaks MCP, free and without sign-in (below) |
| **Your store** — its products, rules, prices, settings, customers and orders | *Which products …?* *Why does this rule …?* *What does this customer group get?* | The [AI Backend Assistant](run-your-store-with-the-backend-assistant.md) in your back office, or your own AI tool [connected to the store](connect-your-own-ai-assistant.md) |

Put the two together — your own AI tool connected to both — and it knows how CBX works **and** what
your store contains. That is the assistant that can answer anything and then do the work.

## Ask the documentation from your AI tool

The whole CBX documentation is an **MCP server**: a door AI tools use to search and read it. Add it
to your AI tool once, and from then on it looks things up for you, reads the right pages in full and
names the pages its answer came from. No account, no key, no cost.

The address:

```text
https://docs.cbx-configurator.com/api/mcp
```

- **Chat apps** (for example Claude): open the app's connector settings and add a custom connector
  — the wording varies, look for "MCP server" or "connector". Name it *CBX docs*, paste the address
  and leave authentication empty. Switch it on in a conversation and ask.
- **Claude Code** (for developers): one command in any project:

  ```bash
  claude mcp add --transport http cbx-docs https://docs.cbx-configurator.com/api/mcp
  ```

- **Other AI tools and editors:** any tool that connects to MCP servers over HTTP uses the same
  address. [Use these docs from your AI agent](https://docs.cbx-configurator.com/ai-agents) has the
  details for each kind of tool.

### Things to ask

- *"How do I set up a price matrix with quantity breaks?"*
- *"Customers in Switzerland see the wrong tax. Which settings decide that?"*
- *"What is the difference between a quote and a saved cart?"*
- *"Walk me through connecting our ERP's parts catalogue to the materials lists."*
- *"We want customers to approve orders over 5,000 EUR. Can CBX do that, and where?"*
- *"Which event fires when an order is paid?"* (a developer's question — the same server answers it)

The documentation describes the current CBX version. It does not know your store's data: for that,
ask the store (next section).

## Ask your store

- **In the back office**, the [AI Backend Assistant](run-your-store-with-the-backend-assistant.md)
  reads your whole store and answers questions about it — *"How is the price of the desk
  calculated?"*, *"Which rule hides the drawer question?"* — and then does the work if you ask it to.
- **From your own AI tool**, connect it to the store's MCP server with an API key, as
  [Connect your own AI assistant](connect-your-own-ai-assistant.md) describes. An *insights* key
  lets it read the catalog and the visitor conversations without changing anything — a safe way to
  start asking.

Both come with the **AI agents, procurement and API** add-on.

## Ask the guide in the back office

This guide is also built into your back office: **Help** in the CBX menu opens it, with a search
across every article, and the help button on each screen opens the part about that screen. It is
the same text as on the documentation site, for the version installed on your store.

## Good to know

- **No MCP in your tool?** The documentation is also published as plain text for AI tools: an index
  of every page at `https://docs.cbx-configurator.com/llms.txt`, the whole documentation in one file
  at `https://docs.cbx-configurator.com/llms-full.txt`, and a **Copy as markdown** button under each
  page's title, to paste a page into any chat.
- **For developers:** the documentation also ships inside every installation, as plain text in the
  CBX component's `docs/` folder, so a coding agent working on your site reads exactly the installed
  version. The [customization guides](../../customization/README.md) start with how to set an agent up.
- **Answers name their sources.** When an answer matters, open the page it names and check.
