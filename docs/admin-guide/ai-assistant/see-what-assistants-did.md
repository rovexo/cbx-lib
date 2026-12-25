---
sidebar_label: See what assistants did
sidebar_position: 8
description: Agent activity lists every action an AI assistant took in your store — who it acted for, what it did, and how it ended.
---

# See what assistants did

> **Audience:** store owners and shop managers · **Scope:** reading the Agent activity list, choosing
> what is recorded and for how long · **Last reviewed:** 2026-12-13

**What this does** — When a customer's AI assistant shops in your store, or an assistant works in
your back office, each thing it does is written down as one line: *"Added Workbench to the cart"*,
*"Placed order O-000001 – € 1,710.00 net"*. **AI Assistant → Agent activity** in the CBX menu shows these lines for
the whole store. Each customer sees their own lines in their account.

## Read the list

Open **AI Assistant → Agent activity** in the CBX menu. The entries are grouped by day, the newest
day on top; within a day they read from top to bottom in the order they happened, so a
customer's visit reads like a story. **Show earlier entries** at the bottom brings the days before.

![The Agent activity list with an order waiting for approval unfolded](img/agent-activity.webp)

Each entry shows:

- **When** it happened.
- **What** the assistant did, as a sentence. A quote or order number in the sentence opens that
  record. A product, a question, an answer or another record of your catalog is named by its title,
  with its number in brackets ("Changed question “Door” (728229)"), also after it was deleted - and
  in the language you read the back office in, whatever language the assistant worked in.
- **The amount**, for quotes and orders.
- **How it ended**, when it did not simply work: **Refused** (your store said no), **Failed**
  (something went wrong), or **Waiting for approval** (an order above what the assistant may spend
  by itself). Below it you read what the assistant was told. An entry
  that was refused or failed starts with **Not done**.
- **For whom** and **through which connection** — the customer, their company, and the name of the
  assistant.

**Notable entries stand out**, whatever you choose to show: what binds somebody — an order placed, a
quote requested or accepted, an approval, a request for a company account, something deleted — and
anything that did not simply go through (refused, failed, waiting for approval). They carry a coloured
bar on the left, a small flag, and their sentence in bold.

**Details** unfolds an entry: the exact time, how long it took, the tool the assistant called, what
it sent and what your store answered in short. Names, addresses and other personal details are left
out of these details on purpose.

## Narrow the list

| Filter | Use it to |
|---|---|
| **When** | Show the last day, week, month or three months, or pick your own days. |
| **Show** | Tick the kinds of action you want to see (see below). |
| **Notable only** | Show only the notable entries. |
| **How it ended** | Find what was refused, what failed, or what waits for an approval. |
| **For whom** | Show one customer or one company. |
| **Agents** | Tick the assistants you want to see; each is named with the customer it acts for. Choosing someone under **For whom** leaves only their assistants. **Find an agent** narrows a long list. |
| **Search** | Find a product, a quote or order number, or a name. |

The list updates as soon as you change a filter. Your choice in **Show**, **Notable only** and
**Agents** is remembered while you are signed in. **Clear filters** goes back to the start.

### The Show menu

![The Show menu open](img/agent-activity-show-menu.webp)

**Show** opens a list of checkboxes, grouped:

| Group | Kinds |
|---|---|
| Buying | Orders, quotes and approvals · Looking at orders and quotes · Cart changes · Viewing the cart and comparing configurations |
| Configuring | Starting and changing configurations · **Configurator selections** (each answer chosen, each preview, each question asked about) |
| Looking up product info | Product list and search · Product details · Product information and documents |
| Account | Customers and addresses · Account and use of AI agents · Connection turned off or limited · Feedback and problem reports |
| Back office | Back office records · Back office maintenance · The store's own tools |

**Configurator selections** are not ticked at first: an assistant makes one per answer, and they
would drown everything else. Tick them when you want to follow a configuration step by step.
**Looking up product info** ticks or unticks its three sub-items at once; tick them one by one to see,
for example, only which documents were read. A kind your store does not record at the moment says
*not recorded*. **Select all** ticks everything; **Only what changed something** keeps orders, the
cart, configurations, customers, the account, connections and the back office.

Notable entries always show, even of a kind you unticked — a refused selection stays in the list.

## See what led to a quote or an order

![What led to a quote](img/agent-activity-led-to.webp)

When an assistant requests a quote or places an order, everything it did on the way there is tied to
that quote or order: the product search and the product details it looked at, starting the
configuration, each selection and each question it asked about, adding to the cart. Each of those
entries then says **Led to quote Q-…** (or **Led to order …**), and the number opens the quote or
order. An order made from a quote gets everything that led to the quote, and the accepting and
approving of the quote as well.

On a quote's or an order's record, **What the agent did for this** opens the list with only those
entries — configurator selections included, whatever your **Show** menu says. The button appears only
when an assistant did something for it. Your customers find the same link on their quote's and
order's page.

What counts as leading to it: the steps of the same assistant on the lines of the cart it quoted or
ordered, and its product look-ups of those products from two hours before it started, back to its
previous quote or order. Quotes and orders from before this came are linked once by the update.

## Choose what is recorded

Open **Settings** and unfold the section about customers' AI assistants (the **Settings** button on
the Agent activity screen takes you there).

**What is recorded of what assistants do** has three choices:

| Choice | Records |
|---|---|
| **Orders, quotes, approvals, account requests and deletions only** | What binds somebody: orders, quotes, approvals, requests for a company account, customers saved, records deleted. |
| **Also cart changes, configurations started and other changes** | Also the cart, configurations started or built from a code, addresses, and records written in the back office. This is the default. |
| **Everything, also each configurator selection and every look-up** | Also each single selection and preview, and every look-up — product lists, product details, information and documents, the cart, orders and quotes looked at. This is a lot — choose it while you look into something. |

Refused and failed attempts follow the same choice. The **Show** menu then decides what you see of
what was recorded. The setting works from the moment you save it; it
does not add or remove earlier entries.

## Choose how long entries are kept

In the same section:

- **Keep agent activity for this many days** — 90 unless you change it. Older entries are removed by
  the store's regular clean-up, from your list and from the customers' lists. **0** keeps them for
  good.
- **Agent activity data retention time** — in days, 14 unless you change it. It applies to the
  single selections and what an assistant merely looked at.
  These finest entries are many and rarely asked about later, so they can go sooner. **0** keeps
  them as long as everything else.

Quotes and orders themselves are never removed by this.

## What your customers see

A customer who connected an assistant finds **Agent activity** on their account page, below
**Connected assistants**. Sales partners find it as a tab in the partner area. It is the same list,
with only their own entries, and the same **Show** menu (without the back office kinds), **Notable
only**, how it ended and — with more than one — **Agents**. Nobody sees another customer's entries.
A link to the list with `agents[]=<id>` (as the agent list's **See what it did** sends) opens it for
that one assistant. **What the agent did for this** on their quote's or order's page opens their own
list narrowed to what led to it.

## Good to know

- Visitors' assistants that browse your catalog without signing in are not recorded — there is
  nobody to show it to.
- What the AI Backend Assistant does for you in the back office is listed too, as the connection
  **AI Backend Assistant** with your name beside it - one per administrator, so you can pick just your
  own in **Agents**. Its conversations themselves stay in the panel.
- Regional sales managers do not have this screen: it shows every customer.

## See also

- [Let customers use their own AI assistant](let-customers-use-their-own-assistant.md)
- [Connect your own AI assistant](connect-your-own-ai-assistant.md)
