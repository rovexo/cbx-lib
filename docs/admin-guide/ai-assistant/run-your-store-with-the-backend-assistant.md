---
sidebar_label: Run your store with the AI Backend Assistant
sidebar_position: 1.5
description: The AI assistant in your back office builds products, rules and prices, sets up the store and looks after customers and orders, while you watch each step. How to switch it on, what to ask and how to stay in control.
---

# Run your store with the AI Backend Assistant

> **Audience:** store owners, shop managers and back-office staff · **Scope:** switching on the AI assistant of the back office, working with it, and staying in control of what it changes · **Last reviewed:** 2026-12-16

**What this does** — The AI Backend Assistant is a chat panel on every CBX screen of your back
office. You tell it what you want, in your own words, and it does the work: it builds a product
with its pages, questions and answers in every language your store runs, writes the rules and the
price calculations, checks that the product really works, and — if you let it — sets up taxes,
shipping and payment, looks after customers and moves orders along. While it works, your screen
follows it to whatever it has just built, so you watch the work happen in the real screens.

You do not have to learn every screen before you can get things done. Describe the result; the
assistant knows how CBX is put together and which screen, field and rule it takes.

## Before you start

- **The add-on.** The assistant comes with the **AI agents, procurement and API** add-on of your
  licence. See [Your licence and add-ons](../settings/your-licence-and-add-ons.md).
- **An API key of the model's provider.** The assistant runs on the model you pick under
  **AI Backend Assistant → Model**: Claude Sonnet 5 unless you choose another. Claude, OpenAI,
  Google Gemini and Kimi models are offered, because they reliably read the images you attach.
  The key goes into the provider's field under **Settings → AI providers**. If your storefront
  assistant already uses the same provider, there is nothing to add. See
  [Choose your AI provider](choose-your-ai-provider.md). The work the assistant does is billed to
  your account with that provider.
- **Your role.** Everyone who may manage CBX in your site's admin area can use the assistant.
  Regional sales managers, who see only their own sales partners, do not get it.

## Switch it on

1. Open **Settings** in the CBX menu and go to the section **AI assistants**.
2. In the group **AI Backend Assistant**, set **Enable the authoring assistant** to yes.
3. Choose **What the assistant may change** (next section). Start with the first choice.
4. Leave **Model** on its recommended choice unless you have a reason; smaller models lose the
   thread of a long build more often.
5. Save.

![The AI Backend Assistant settings](img/backend-assistant-settings.webp)

Every CBX screen now has an **Assistant** tab on its right edge, below the **Help** tab. It opens
the panel, headed **Authoring assistant**, beside the screen you are on. A new conversation starts
with three suggestions to click, and the panel says what the assistant may change in your store.

## Decide how far it reaches

**What the assistant may change** is the most important decision. It is deliberately separate from
what you may change yourself: a conversation about building a product should never be one misread
sentence away from changing a tax rate.

| Choice | The assistant may change | Good for |
|---|---|---|
| **Products, pages, questions, answers, rules and prices** (recommended) | The whole catalog: products and their structure, texts in every language, pictures, detail panes, product lists, rules and calculations | Building and maintaining products. Start here. |
| **The above, plus store settings, tax, shipping and payment** | Also the Settings, your store information, currencies, tax classes, shipping and payment methods, countries and regions, notifications | Setting up a new store, or a change across the store |
| **Everything an administrator can change** | Also customers and their addresses, reviews, the status of orders, checking pending payments with the payment provider, API keys and PunchOut accounts, and the store's housekeeping (database updates, caches) | Handing over the running of the store |

Whatever you choose, the assistant **reads** what it may change and your store's settings, so it can
answer questions about them. With the first two choices, your quotes, orders and customers stay
closed to it until you open them for reading (next section). With every choice it also works on the [recommendations](send-recommendations-to-your-team.md) you
yourself may see: it reads them, and sets their status, notes, deadlines and who has them.
At the widest setting it runs the whole store with you. Calculations written as program code (PHP)
are developer work, not back-office work, and orders move along by their status, the way they do
on the order screen.

### Let it read your sales

> **Available from CBX 4.1.0.**

With the first two choices, **What the assistant may also read** appears below the reach. Tick what
the assistant may read without being allowed to change it:

| Choice | The assistant may read | So you can ask |
|---|---|---|
| **Quotes, orders and payments** | Quotes with their lines and status, orders, payments | *How many quotes came in this week? Which orders are still unpaid?* |
| **Customers, companies and their people** | Customer records, companies, the people in them and their addresses | *Which companies ordered most this year?* |
| **The store's health and the installation** | What the dashboard checks, the database updates, the system variables | *Do I need the One-Stop Shop?* or *Why is this not working?* |

Nothing is ticked at first. What the assistant may **change** is still decided by **What the
assistant may change**. With **Everything an administrator can change** the assistant reads all of
this anyway, so the field is not shown.

- **What it reads goes to your AI provider**, names and addresses included. Tick customers only if
  that is fine for you and your customers.
- **Only what the person at the panel may see.** An administrator who may not open a screen by hand
  does not get it through the assistant either.
- Without a tick, the assistant says it may not read quotes, points you to the right screen and to
  this setting.

## Work with it

1. Click **Assistant** and type what you want into the box at the bottom (*Describe a product, a
   rule, a price…*), or click one of the suggestions. Be as specific as you
   would be with a new colleague: names, options, prices, the languages you want.
2. Send. The panel lists each step as it happens — *Created*, *Updated*, *Checked* — each with a
   **Show me** link to the record. With **Follow along** on, your screen moves to whatever the
   assistant has just built, and the product tree opens at the right branch.
3. When it is done, it answers in the panel: what it built, what it checked, and anything it could
   not do. When something it needs is missing — a price, which of two ways you meant — it builds
   what it can, then stops and asks instead of guessing.
4. Carry on in the same conversation: *"Make the walnut finish 12% more expensive"*, *"Write
   the French texts too"*. It remembers what it built.

![The assistant panel](img/backend-assistant-panel.webp)

**Stop** pauses a long run after the current step, and the answer lists what was built up to then.
Closing the browser does not stop the assistant: a build that has started finishes, and the
conversation is there when you come back.

### What you can ask

**Build products**

- *"Build a product for a made-to-measure oak desk: width from 120 to 200 cm, wood finish oak or
  walnut, and a cable outlet option. Price it at 900 EUR plus 4 EUR per extra centimetre."*
- *"Add the cable outlet option to all our desks, at 35 EUR."*
- *"Here is a photo of the lamp — use it as the product picture."* (Add an image with the paperclip,
  paste a screenshot, or drop a file on the panel. From CBX 4.1.0 you can add up to five files per message, videos for the
  product gallery included.)
- *"Can this question look completely different?"* (From CBX 4.1.0 the assistant says what settings can do, and gives you the
  documentation links and a brief for a developer or an AI coding agent where it takes more.)
- *"Write detail panes for the desk: dimensions, materials, delivery time 3 weeks, 5 years warranty."*

**Prices and rules**

- *"Add a question for the drawer that only appears when the customer picks the 160 cm desk or wider."*
- *"Price the shelf with a matrix: width by height, these prices …"*
- *"Grey out the walnut finish for the outdoor version."*

**Check and tidy**

- *"Check my newest product actually works and tell me what is wrong with it."* The assistant
  configures the product like a customer would and reports questions nobody can reach, answers that
  can never be chosen, required questions that cannot be answered and prices that come out as zero.
- *"Which products have no description in German?"* · *"List the products without a picture."*

**Work through the recommendations**

- *"Go through the open recommendations and tell me what you would change."* The button **Work
  through them** on the Recommendations screen puts a message like this in the box.

**Set up and run the store** (with the wider reach)

- *"Add a shipping method for pallets, 120 EUR flat, Germany and Austria only."*
- *"Create a customer group for dealers with 15% off."*
- *"Set the orders from yesterday that are paid to In production."*
- *"Is any payment still pending? Ask the payment provider."*
- *"Run the database updates and clear the cache."*

**Ask about your store**

- *"How is the price of the desk calculated?"* · *"Which rule hides the drawer question?"* ·
  *"What does the dealer group get that retail customers do not?"*

**Ask about law and tax**

- *"Do I need the One-Stop Shop?"* · *"Can I turn off the withdrawal button? We only sell to businesses."* ·
  *"Which e-invoice format do my German customers need?"*
- It answers from the guide's [Legal and tax](../legal-and-tax/README.md) pages and your store's own figures (your
  sales to consumers in other EU countries, your orders by kind of buyer), recommends one choice and links the page
  and the switch. Every such answer ends with *Best effort, not legal or tax advice - please check with your
  adviser.* It switches a legal or tax feature only after your explicit yes, and never turns off one that the law
  requires for your country - it gives you the link instead.
- It needs your store's figures for that: it has them when it may change the store settings, or when you ticked
  **The store's health and the installation** under **What the assistant may also read**.

## Stay in control

- **Safety copies.** Before the assistant changes a product that already exists, it saves a copy of
  the whole product first — automatically, not because it was asked to. If a change goes wrong, the
  step list shows the copy with a **Restore this** button. The button does not restore by itself: it
  writes the request into the box, so you read it and send it. A restore makes the product exactly
  like the copy, so pages, questions and answers added since are removed again. **Safety copies to
  keep per product** sets how many are kept (10 by default).
- **It asks in words before the big steps.** Deleting a product with everything under it, importing
  a product package over existing products and restoring a copy happen only when you asked for
  exactly that in the conversation.
- **Same checks as a form.** Everything it saves goes through the checks a form you save goes
  through; what a form would refuse, the assistant cannot store either.
- **Changes are live.** What it changes takes effect in the store at once, like your own edits. Try
  a large job on a copy of the store, or start with the catalog-only reach.
- **Everything is on record.** Each step stays listed under the message that caused it, with a
  link to the record, and the conversation keeps it (next section). Assistants that connect from
  outside, through the store's MCP server, are listed under **AI Assistant → Agent activity**
  instead ([See what assistants did](see-what-assistants-did.md)).

![A build in the panel: each step with a Show me link, the product open beside it, and the assistant asking for the prices it still needs](img/backend-assistant-build.webp)

## Your conversations

The **Your conversations** button in the panel's header opens the list of every conversation you had
with the assistant, newest first, with a search over everything said in them. Open one to carry on
where you left off, with its steps. Conversations are your own (other administrators do not see
them) and are deleted 60 days after their last message; you can delete one earlier. The panel says
how long they are kept. **Start a new conversation** clears the panel for a new job.

## Good to know

- **It keeps getting better.** CBX's AI keeps getting better with every release. If you find something it does not do yet,
  write to support@cbx-configurator.com: we make it so.
- **Your own AI tool works too.** If you would rather work from Claude, Claude Code or another AI
  tool you already use, connect it to the store's MCP server with an API key: it gets the same
  abilities, limited by the key. See [Connect your own AI assistant](connect-your-own-ai-assistant.md).
- **The better your texts, the better it works.** The assistant writes, but it builds on what is
  there. [Get your catalogue ready for AI](get-your-catalogue-ready-for-ai.md) says what pays off first.
- **It is separate from the storefront assistant.** The AI Configurator Assistant talks to your
  visitors; this one works for you. They may share a provider and its key, and each can be on without the other.
  Your back-office conversations are kept apart: they are never mixed into the reports on visitor
  conversations, and never passed on to the software vendor.
- **Questions about how CBX works** — a setting, a screen, a feature — are answered best from the
  guide itself; see [Get answers with AI](get-answers-with-ai.md).

## Troubleshooting

- **There is no Assistant button.** Check that the add-on is part of your licence, that **Enable the
  authoring assistant** is on and saved, and that the key of the chosen model's provider is set under
  **AI providers**. Then reload the page.
- **It says it may not change something.** The reach does not cover it. Widen **What the assistant
  may change**, or do that step yourself.
- **It says it may not read quotes or orders.** Tick **Quotes, orders and payments** under **What
  the assistant may also read**.
- **A link in its answer does nothing.** **Show me** links outline a part of the screen the answer
  was about; a folded section opens for it. If you have left that screen since, the link brings it
  back first. Links to other screens open them beside the panel; links to other sites open a new tab.
- **A long build stops with nothing done, or a step is cut off.** Raise **Maximum reply length**: it
  limits one step of the work, and a step that writes several records at once needs room.
- **It stopped after a long run.** Very long jobs pause on their own (*Paused after a long run*).
  Send *"carry on"* and it continues where it stopped.
