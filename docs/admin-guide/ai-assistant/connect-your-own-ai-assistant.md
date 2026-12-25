---
sidebar_label: Connect your own AI assistant
sidebar_position: 8
description: Let an AI assistant you already use — Claude, Claude Code, or any tool that speaks MCP — build the catalog and run the store through the store's MCP server, with a key that says exactly what it may touch.
---

# Connect your own AI assistant

> **Audience:** store owners, shop managers and the developers who help them · **Scope:** giving an
> AI assistant of your own access to the store, and deciding what it may do · **Last reviewed:**
> 2026-12-16

**What this does** — Your store has its own **MCP server**: a door through which an AI assistant
you already use — Claude Code, Claude, an AI tool in your editor, or any tool that speaks the Model
Context Protocol — works inside the store with real tools. Through it the assistant builds and tidies
products, writes the texts, rules and price calculations, checks that a product really works, sets
up the store, works orders and customers, reads what visitors asked your storefront assistant, and
keeps the installation healthy — whichever of those its key allows. It is the same set of abilities
the [AI Backend Assistant](run-your-store-with-the-backend-assistant.md) in your back office has,
from the tool of your choice.

```mermaid
flowchart LR
  YOU["You, in your AI tool"] --> AI["The assistant"]
  AI -- "one address + one key" --> STORE["Your store"]
  STORE --> T1["reads the whole catalog\nand the settings"]
  STORE --> T2["builds and changes products,\nrules, prices — if the key allows"]
  STORE --> T3["works orders, customers,\nsettings, housekeeping — if allowed"]
```

The assistant never sees your database directly and never bypasses the store's own checks: every
change it makes goes through the same validation a person saving a form goes through, and it can
only reach the areas its key was given.

> **From CBX 4.1.0 there is a way without a key:** you connect your own Claude app, it has the rights of your account, and
> your screen follows it. See [Work from your own Claude app](work-from-your-own-claude-app.md).

## What you need

- The **AI agents, procurement and API** add-on — see
  [Your licence and add-ons](../settings/your-licence-and-add-ons.md).
- A store on a web address the assistant's computer can reach. For an assistant running on the
  same server as the store, a developer can connect it locally instead.
- An **API key** for the assistant — see [Manage API keys](../settings/manage-api-tokens.md).
  The key decides what the assistant may touch, so choose it deliberately (next section).
- An AI tool that can connect to an MCP server over the web and send a key with each request (a
  "bearer token", or an "Authorization" header). Claude Code does; so do many editors and desktop
  tools. Its own documentation says where the address and the key go. Chat apps whose connectors
  only offer a sign-in, with no field for a key, cannot connect this way.

## Give it exactly the access the job needs

Open **Automation → API Keys** in the CBX menu, click **Add**, name the key after the assistant
("Catalog assistant", "Claude — Anna"), and use one of the **Presets** above the grid:

| Preset | The assistant may … | It cannot … |
|---|---|---|
| **author** | Build and maintain the catalog: products, pages, questions, answers, texts in every language, pictures, detail panes, product lists, rules and prices. **Start with this one.** | See a single customer or order |
| **insights** | Read the catalog and the visitor conversations, and tell you what people ask that your store does not answer | Change anything |
| **improve** | Work through the [recommendations](send-recommendations-to-your-team.md): read the visitor conversations, change the catalog and the store settings, and set recommendations to completed | See a customer or an order |
| **fulfilment** | Work orders — move them along by status, check pending payments with the payment provider — and see the customers they belong to | Touch the catalog |
| **production** | Feed the parts catalogue of the materials lists from your ERP, and read the materials of orders | Touch the catalog or customers |
| **operator** | Change store settings, taxes, shipping and payment, and do the installation's housekeeping (database updates, caches) | See customers, orders or the catalog's structure |
| **everything** | All of the above, at once — the whole store | — |

Then adjust the boxes if the job is different, and save. **Copy the key from the screen right
away** — it is shown once.

Two boxes deserve a moment's thought before you tick them:

- **customers** and **orders** are personal data. Give an assistant those rows only when its job is
  about customers or orders, and prefer *read* unless it really has to change them.
- **code** lets the assistant write price calculations as program code — program code running on
  your server. No preset ticks it. Tick it yourself, only for an assistant a developer is
  supervising, and untick it again when that work is done.

An expiry date is a good habit for an assistant used for one project: the access ends by itself.

## Connect it

Every assistant asks for the same two things:

- **The address**: your store's web address followed by `/cbx-api/mcp` — for example
  `https://www.example.com/cbx-api/mcp`.
- **The key**, sent as a bearer credential.

In **Claude Code**, one command adds the store (put in your own address and key):

```bash
claude mcp add --transport http my-store https://www.example.com/cbx-api/mcp --header "Authorization: Bearer YOUR-KEY"
```

Once connected, the assistant sees a list of tools — only the ones its key allows — and starts by
asking the store to describe itself: which kinds of records exist, which fields they have, which
languages the store runs, how a product is built, and what this store has been customized with. You
do not have to explain any of that; it learns it from the store.

**Add the documentation too.** The CBX documentation is a second MCP server, free and without a key:
`https://docs.cbx-configurator.com/api/mcp`. With both connected, the assistant knows how CBX works
*and* what your store contains, so it can answer a how-to question and then do it. See
[Get answers with AI](get-answers-with-ai.md).

## Work through the recommendations

What visitors asked your storefront assistant and did not get becomes a list of
[recommendations](send-recommendations-to-your-team.md). An assistant of your own can take that list
from top to bottom in one go: it reads each recommendation with the conversations behind it, looks at
the catalog and the settings as they are, and tells you what it would change. When you agree, it makes
the change, checks it, leaves a note saying what it did and sets the recommendation to completed.

1. Open **AI Assistant → Recommendations**. Above the list is the address of your store's MCP server.
   Click **Use your own agent** next to it.
2. Click **Create a key for this**: a new key opens with the preset **improve** ticked. Name it and
   save it, and copy the key.
3. Click **Copy the Claude Code command** and put your key into it, or enter the address and the key
   in another tool.
4. Click **Copy the message**, paste it to your assistant and answer what it proposes.

Status changes e-mail the people a recommendation belongs to, as they do on the screen. What needs a
developer or the software vendor stays open, with a note. With the preset **insights** instead, an
assistant can read and advise but change nothing.

The AI Backend Assistant does the same without a key: click **Work through them** on that screen.

## Manage the whole store

With the right key, an assistant can take over all the work this guide describes. Ask in your
own words:

| Job | Example | Key it needs |
|---|---|---|
| Build a product | *"Build a configurable garden shed: width 2–4 m, roof type, door position, floor yes/no. Prices: …"* | author |
| Check a product | *"Configure the shed like a customer would and tell me what is broken."* | author |
| Maintain texts | *"Write German and French texts for every answer that has none."* | author |
| Rules and prices | *"Hide the floor question when the customer picks the base-plate kit."* · *"Make the roof 8% dearer for widths over 3 m."* | author |
| Move a product | *"Export the shed as a package for the live store."* | author |
| Learn from visitors | *"What did visitors ask the storefront assistant this month that we could not answer?"* | insights |
| Improve the store | *"Go through the open recommendations, tell me what you would change, and do it when I agree."* | improve |
| Set up the store | *"Add express shipping, 49 EUR, within Germany."* · *"Create a tax class for books at 7%."* | operator |
| Run the orders | *"Set yesterday's paid orders to In production."* · *"Is any payment still pending?"* | fulfilment |
| Look after customers | *"Change the delivery address of the customer who just called: …"* · *"Publish the reviews from this week that have 4 stars or more."* | everything, or customers at write |
| Keep it healthy | *"Are database updates pending? Run them and clear the cache."* | operator |

The store's MCP server keeps getting better with every release. If you find a job it does not do
yet, write to support@cbx-configurator.com: we make it so.

## What it asks first, and how you stay in control

- **Destructive steps are marked.** Deleting a product and everything under it, importing a product
  package over existing products, restoring a copy, database housekeeping: an assistant that
  respects those marks asks you before using one.
- **The key is enforced, not requested.** A tool the key does not allow is refused even if the
  assistant tries it by name, and the refusal says which permission was missing.
- **Checks like a form.** Every record goes through the checks a form you save goes through. Orders
  change only through their status, and a payment only by asking the payment provider, never by
  typing it in.
- **No automatic safety copies.** Those are taken by the AI Backend Assistant in the back office.
  From your own tool, ask for an export of a product before a large change, or work on a copy of the
  store first.

## Keep an eye on it

- **AI Assistant → Agent activity** lists what assistants did in the back office, one line per step,
  under *Back office records* and *Back office maintenance* — see
  [See what assistants did](see-what-assistants-did.md).
- **Automation → API Keys** shows when each key was last used. An assistant key that has gone quiet
  can be revoked.
- If a key leaks, revoke it and create a new one; the assistant reconnects with the replacement.

## Good to know

- The same key works for the store's ordinary API too — one credential, one meaning.
- The assistant's changes land immediately and there is no undo, exactly as if a person had saved
  the form.
- **Developers** can also run the store's MCP server on the server itself, without a key, through
  the CBX command line — see the [MCP server reference](../../technical/com_configbox_mcp_server.md).
- This is separate from the AI product assistant on your configurator pages and from your customers'
  own AI agents: [Let customers use their own assistant](let-customers-use-their-own-assistant.md)
  is about those.
