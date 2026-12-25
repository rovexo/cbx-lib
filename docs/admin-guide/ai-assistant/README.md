---
sidebar_label: What the assistant is
sidebar_position: 1
description: A chat advisor on your configurator pages that explains the product, makes selections for the visitor, and reports what your store is missing.
---

# The AI product assistant

> **Audience:** store owners and shop managers · **Scope:** what the assistant is, what it can and
> cannot do, and what running it involves · **Last reviewed:** 2026-08-11

> **Add-on:** The AI assistant and its insights are part of the add-on **AI agents, procurement and API**. Without it their screens are hidden and their data is kept. See [Your licence and add-ons](../settings/your-licence-and-add-ons.md).

The AI product assistant is a chat panel on your configurator pages, on the cart, in the checkout and on the quote request. Visitors ask
questions in their own words — and their own language — and the assistant answers from your
product data, makes selections for them, and guides them to a finished configuration. In the checkout and on the quote
request it fills in the form from what they write ([permissions](set-up-the-assistant.md#permissions)); on Magento the
checkout is Magento's own, without the assistant.

It opens from one button that floats in a corner of the page; which corner is your choice, in the setting
**Corner of the product advisor**. When the assistant links to a page of the shop and the visitor opens it, the conversation is open there
too; on the other pages of your website as well when the **product finder** is on (on Joomla; on another host
the page needs a small script, see the technical documentation). With the **product finder** on, the button is also on the product list and the
product pages.

It is off until you configure it; see [Set up the assistant](set-up-the-assistant.md).

> **AI works on both sides of your store.** This page is about the assistant your *visitors* talk
> to. Two more work for *you*:
>
> - **[Run your store with the AI Backend Assistant](run-your-store-with-the-backend-assistant.md)**
>   — a chat panel on every CBX screen that builds products, rules and prices, sets up the store and
>   looks after customers and orders while you watch.
> - **[Connect your own AI assistant](connect-your-own-ai-assistant.md)** — Claude, Claude Code or
>   any tool that speaks MCP does the same work through your store's MCP server.
>   Your own Claude app can also work in the back office **with your account's rights and without a key**, while your screen
>   follows along: **[Work from your own Claude app](work-from-your-own-claude-app.md)** (from CBX 4.1.0).
>
> From CBX 4.1.0 the menu **AI Assistant** has a page for each assistant - **Backend assistant**, **Product builder assistant**,
> **Shop assistant** - that checks whether everything is ready and shows how to connect and use it.
>
> And any question about CBX gets an answer from an AI that has read the whole documentation:
> **[Get answers with AI](get-answers-with-ai.md)**. All of them read the same thing — your
> catalogue — so start with **[Get your catalogue ready for AI](get-your-catalogue-ready-for-ai.md)**.

## What it knows

The assistant is briefed from what your store already contains — it does not invent product facts:

- The product's **pages, questions and answers**, with their prices as your store calculates them.
- The **descriptions** you write on products, questions and answers.
- The product's **detail panes** — this is where it learns specifications, delivery terms,
  warranty conditions and anything else you put there. A well-filled set of detail panes is the
  single best way to make the assistant genuinely helpful.
- The visitor's **live configuration**: what is selected right now, what a rule currently allows,
  what is still open, and the running total.

When a visitor asks something your data does not answer, the assistant says so honestly — and
files the gap on [the wishlist](work-the-wishlist.md) so your team learns what is missing.

## What it can do

- **Explain and advise**: compare options, explain why something is unavailable, answer
  "what would happen if…" questions without changing anything.
- **Configure**: make selections the visitor asks for, respecting every rule your product
  defines. Selections the rules forbid are refused, never forced.
- **Guide the page**: switch configurator pages and point at a question when the visitor asks to
  be shown something. The visitor sees the page move and the question highlighted.
- **Finish the purchase**: put the completed configuration in the cart — only when the visitor
  clearly asks for it, and only if you allow it in the settings.
- **Work the cart**: on the cart page it can change a line's quantity, remove a line, copy one so
  the visitor can configure a second that differs, or reopen a line for editing — the same things
  the buttons on the cart page do, and only if you allow it. It reads the basket first, so a visitor
  with several lines can talk about any of them, not just the one they came from.
- **Help through the checkout and the quote request**: fill in the contact details, the addresses and the payment method
  from what the visitor writes, say what is missing, and send a quote request after the visitor said yes. Only if you
  allow it.

When a visitor with more than one line says something that fits several of them, the assistant does
not pick for them: it puts one button per line on screen and lets them tap the one they meant.

## What it never does

- It never sees or invents prices — every figure comes from your store's own calculation.
- It never does anything a visitor could not do themselves on the page. It has no access to your
  administration, your orders, or other visitors' data.
- It never confirms a change on the visitor's behalf when a question is set to "let the customer
  confirm" — the visitor is always asked.
- It never pushes to the cart uninvited, and it respects the permissions you set.
- It never removes a line without asking first and being told yes in a later message, and the
  question always names the line it is about to remove — so a visitor with several lookalike rows
  can see which one is at stake.
- It never touches a line that is not in the cart in front of it: not another shopper's, and not
  one of the same visitor's own older carts. Once a cart has become an order it can only be read.
- It never accepts your terms and never places an order: the visitor ticks the box and presses the button.

## What running it involves

- **An API key of your chosen AI provider** — Claude is the recommended model, and seven other
  providers are available; see [Choose your AI provider](choose-your-ai-provider.md). You pay the
  provider per message, in the range of cents; a rate limit per visitor keeps spend bounded. The key never leaves your
  server.
- **A scheduled script** if you keep the conversations — it writes the per-conversation
  reviews and enforces the retention period. See
  [Schedule the recurring scripts](../getting-started/schedule-the-recurring-scripts.md).

## Where you see what it did

Every conversation is recorded in the [list of conversations](read-the-conversation-journal.md):
what the visitor asked, what the assistant answered, every selection it made and why it took each
action. What is said in the checkout and on the quote request is not recorded. The [wishlist](work-the-wishlist.md) collects what your store was missing,
[Recommendations](send-recommendations-to-your-team.md) turns all of it into work for your
people — handed out by a supervisor or taken by each group's people, with deadlines, notes and a
status, see [Decide who acts on recommendations](decide-who-acts-on-recommendations.md) and
[Review what goes to the software vendor](review-what-goes-to-the-software-vendor.md).

The assistant above works for your visitors. The store can also open a door to an AI assistant that
works for **you** — one you already use, given an API key that says exactly what it may touch, so it
can build products, write texts and rules, or read what visitors asked for. See
[Connect your own AI assistant](connect-your-own-ai-assistant.md).

## Your customers' own AI assistants

Customers and sales partners can also shop your store through the AI assistant they already use:

- [Let customers use their own AI assistant](let-customers-use-their-own-assistant.md) — what it
  can do, the sign-in and consent the customer goes through, the settings.
- [Decide who may use an AI agent](decide-who-may-use-an-ai-agent.md) — everyone, or only the
  accounts you enabled, and the requests of those who ask.
- [Let your customers' AI assistants shop](let-your-customers-ai-assistants-shop.md) — what to give
  customers, the feedback the store asks for, and reading what went wrong for the assistants.
- [Let AI shopping platforms check out](let-ai-platforms-check-out.md) — the checkout protocols of
  OpenAI (ACP) and Google (UCP), and how agents pay through your payment providers.
- [See what assistants did](see-what-assistants-did.md) — **AI Assistant → Agent activity**, every
  action an assistant took and how it ended.
- [Approve orders placed by AI agents](../orders/approve-orders-placed-by-ai-agents.md) — hold
  assistants' orders until you approved them.
