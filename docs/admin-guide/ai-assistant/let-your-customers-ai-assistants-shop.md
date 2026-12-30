---
sidebar_label: Let your customers' AI assistants shop
sidebar_position: 8
description: What to give customers and sales partners so their AI assistant can configure, quote and order - and how you hear what went wrong for it.
---

# Let your customers' AI assistants shop

> **Audience:** store owners and shop managers · **Scope:** getting customers' and sales partners'
> AI assistants connected, asking them for feedback, and reading what went wrong for them ·
> **Last reviewed:** 2026-12-29

**What this does** — A customer, or somebody at one of your sales partners, connects the AI assistant
they already use to their account in your store. The assistant gets an overview of your products,
picks and configures the right one, puts it in the cart, prepares a quote, changes it when asked and
- if the person allowed it - orders. Your store asks the assistant how that went, keeps a journal of
what went wrong for it, and shows you both where you already read your visitors' conversations.

For who may connect an assistant and whether you look at its orders first, see
[Decide who may use an AI agent](decide-who-may-use-an-ai-agent.md). For the complete record of what
an assistant did, see [See what assistants did](see-what-assistants-did.md).

## What your customers and partners need from you

Nothing you have to write. Everybody with an account finds the instructions in their own account:

- **Sales partners** - in the partner area, tab **AI agents**.
- **Customers who buy directly** - in the customer area, tab **AI agents**.

The tab shows the address to copy and a ready message to send to the assistant - the customer
gives the assistant the address and asks it to connect; an assistant that cannot set itself up says
where the address goes. Below that: what the sign-in and the permission screen mean, what they can set themselves
(limits, turning an assistant off), what your store decides, things to ask first, and what to do
when something does not work. It shows your store's actual settings - for example that you look at
orders from assistants before you accept them.

If you want to send somebody a link, send the address of that tab, or point them to
[Connect your AI assistant to the shop](../../customer-guide/connect-your-ai-assistant.md).

Software that works without a person - a purchasing system that orders at night - cannot sign in
like a person. The customer asks for a **system access** in their account, on the page **AI agents**, and you approve it
with the other account requests.

## What an assistant can find out before it connects

While **Customers' AI Assistants** is on, your shop publishes a small file for programs that know only its web address:
`/.well-known/ai-catalog.json`. It says that assistants can work with your shop, where, and gives a few sample questions made from
your shop's name and your first two products, such as *Help me configure this product: Workbench*. You do not have to do anything
for it, and it is gone when you turn the setting off.

- It has only what every visitor may see: no customer prices, no hidden products, nothing about your back office.
- The format (Agentic Resource Discovery) is new. Which assistants read it, and whether one ever suggests your shop because of it,
  is up to their makers. Do not expect more visitors from it.
- To look at it, open your shop's address with `/.well-known/ai-catalog.json` at the end. If your shop is in a folder of the website,
  put the folder first: `example.com/shop/.well-known/ai-catalog.json`. Programs do not look there by themselves; the pages of your
  shop point to it. An assistant cannot sign in to a shop in a folder yet.
- Other questions or a further entry are a small job for a developer:
  [what assistants can find out about your store](../../customization/cbx_assistant_discovery.md).

## The assistant in the visitor's browser (experimental)

Some browsers are trying out assistants that work on the page a visitor has open. With **Settings → Customers' AI Assistants (Agentic Storefront) →
Offer the configurator page to the assistant in the visitor's browser** your configurator page tells such an assistant what it can do there. It is off by
default. It does not depend on the main switch of this section.

- The assistant can read the configuration, choose answers and put the product into the cart. It cannot reach quotes, orders, payment,
  addresses, accounts or uploads.
- Visitors see every change on the page. A question comes up before other answers are changed and before anything goes into the
  cart. If the visitor says no, nothing happens.
- It can do nothing the visitor could not do by clicking: your rules apply, and prices you hide stay hidden. If you switch off **Assistants
  may use the customer's cart**, it cannot use the cart here either.

**What to expect.** This is a trial of the browsers' makers, and of ours. We tried the tools in Chrome 159 and Edge 159, where WebMCP has to be switched on
by hand. We have not found an assistant that uses them yet: ChatGPT for Mac configured our test product by clicking, as a person does. In every other browser your page stays as it is, and today almost no visitor has it. It may change or go away.

**Your trial tokens.** A browser offers it to its ordinary visitors only on websites registered for the trial. The browser's maker gives you a token
for your domain, which you enter in **Your trial tokens**. You register yourself; we do not do that for you. Such a token runs out after some time.
If a line is not a whole token, the settings are not saved and a message names the line. CBX cannot see whether a token has run out or belongs to another domain.

## Ask assistants for feedback

**Settings → Customers' AI Assistants (Agentic Storefront) → Ask AI agents for feedback before they add to the cart or a quote** - on by
default.

With it on, an assistant that wants to add a configuration to the cart, or turn a cart into a quote,
first has to say how configuring went:

| It tells you | |
|---|---|
| How easy it was | 1 to 5 |
| Whether the product had what the person asked for | yes, partly, no |
| What got in its way | in its own words - required when it was not easy |
| What was missing | in its own words |
| How sure it is that this is what the person wanted | 1 to 5 |

Without that the step is refused and the assistant is told exactly what to send, so it costs the
assistant one more sentence. Your customer notices nothing; the cart and the price do not depend on
the answer.

Keep in mind what this is: an AI model's own words about its experience. It is very good at
showing you questions that are unclear, limits that are not stated and rules that surprise - and it
is not a customer survey.

Turned off, assistants may still send feedback but do not have to.

## Keep a journal of what goes wrong

**Settings → Customers' AI Assistants (Agentic Storefront) → Keep a journal of what goes wrong for AI agents** - on by default.

For each connected assistant and day your store keeps the whole exchange: every request the
assistant made and, in short, what your store answered - which cart, which line, which quote, the
price, what was still open - or the refusal. With it: where the assistant went in circles, the
feedback it gave, and the problems it reported itself - an assistant can tell your store "I could
not attach the logo" at any time. Stored is what the assistant did and wrote, its name and the
account it acted for; no addresses, no names and no notes of a buyer. The sessions are deleted after
the same number of days as your journalled conversations.

### Your store checks its own answers

An assistant does not always notice when something goes wrong, and it is polite: it may rate a
session 4 out of 5 while its changes went nowhere. So your store checks every answer it gives an
assistant, on the spot and without AI:

- **Answers that do not add up** - a change that went into a cart which had already become a quote,
  a cart that does not show the line just added, prices that do not sum up, a quote that reads
  differently from when it was made.
- **An answer lacks something** - a product without a description or a link, a question that does
  not say how to answer it, an empty article number, a refusal that does not say what to do instead.
- **The assistant seemed lost** - going back and forth between two products, a long session that
  never reached the cart, working on a line of an old cart.

What a check notices is marked **Serious**, **Worth a look** or **Minor**, listed at the top of the
session with links to the requests it is about. The list finds such sessions under **What happened** →
**Your store noticed something odd**. The same thing noticed several times is one entry that names every
request it happened in. A session with such a finding is reviewed first - whatever the assistant said about it.

## What an assistant is told about your products

An assistant that shops for a customer reads the same product information as your own AI
assistant: the description, the long description and the detail panes of the product page, the
product's page and picture, article numbers, delivery time, weight, and what you wrote under
**AI advice** on the product. Fill those in once and both use them.

**Prices.** An assistant never tells a customer that a product costs 0. A product without a price
says "pricing is not available yet" and points to a quote. And where you price quotes yourself -
**Manual pricing** in the quote settings, or for a sales partner - neither an assistant nor
your own AI assistant is given a single figure: they tell the customer that prices are given in a
quote, and the assistant can request one.

**Quotes and orders an assistant made** are marked in the customer's area and the partner area:
"You, via Claude" instead of "You". The links an assistant hands its person lead into that area
(`.../customer-area/quotes/12`), where the customer signs in.

**A quote is fixed once it is requested.** The cart it was made from is used up, and the customer
continues in a new, empty cart. An assistant that wants to change a quote puts its items back into
the cart, changes them and requests a new quote; the first one stays valid until it expires.

## Read it

You read all of it where your visitors' conversations already are:

- **AI Assistant → Conversations** has a tab **Customers' AI agents**: for which customer, which
  assistant, how many steps, and how it ended. Open one to read it like a conversation - what the
  assistant looked for, what it chose, what your store refused and why, the feedback it gave. The quote
  or the order it ended up with is a link. **Every request, word for word** has the rest.
- **AI Assistant → Recommendations** has what to do about it. An entry that came from an assistant
  is marked **AI agent**, one that both visitors and assistants ran into **Humans and AI agents**,
  and the quotes below it say who said them.

The regular review that writes your recommendations reads the agent sessions too, with your own AI
key, within the same limit per run. If you send recommendations for the software vendor to the
vendor, they now say whether they came from visitors, assistants or both.

## Try it yourself

Connect an assistant to a test account and ask it:

1. *Which products does this shop have, and what are they for?*
2. *Configure the one that fits best and tell me what you chose and why.*
3. *Put it in the cart and get me a quote.*
4. *Change that quote: make it one size larger.*

Then open Conversations, choose the tab **Customers' AI agents**, and read what your store looked like from
the other side.

## Good to know

- An assistant cannot hand over a file, but it can answer a file upload question (a logo, a drawing)
  with the web address of the file. Your store downloads it and checks it like an uploaded file: the
  question's file types and size limit apply. The address has to be reachable on the public internet
  without signing in; a file the customer has only on their own device is still theirs to add on the
  product's page. The activity list shows where each such file came from. Without an address the
  assistant leaves the question open and says so; the customer adds the file in the shop.
- Feedback is asked once per configuration. Taking a quote back to change it, or ordering the same
  again, asks for none.
- A sales partner's assistant has to name the customer a quote is for, like the partner does.
