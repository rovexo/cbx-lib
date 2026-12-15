---
sidebar_label: Let customers use their own AI assistant
sidebar_position: 7
description: Your customers can shop and configure through the AI assistant they already use — with your prices, your rules, and an off switch they control.
---

# Let customers use their own AI assistant

> **Audience:** store owners and shop managers · **Scope:** letting customers shop your store through
> their own AI assistant, and what you and they can see and control · **Last reviewed:** 2026-12-13

**What this does** — Your customers can hand your store to the AI assistant they already use, and say
things like *"find me a linear luminaire for a 24-foot run in 4000K and put it in my cart."* The
assistant browses your catalog, works through the product's questions, respects every rule you have
written, sees the price *their* customer group is allowed to see, and fills their cart. Then it gives
them a link to open that cart in your shop and pay.

This is the opposite direction from the [AI product assistant](README.md) on your configurator pages.
That one is yours — your model, your prompt, your bill. This one is theirs: they bring the assistant,
they pay for it, and your store is simply one of the things it can use.

```mermaid
flowchart LR
  CUST["Your customer,\nin their own AI tool"] --> AI["Their assistant"]
  AI -- "one address" --> STORE["Your store"]
  STORE --> B1["browses your catalog\nat their group's prices"]
  STORE --> B2["configures a product\nthrough your rules"]
  STORE --> B3["fills their cart\nand hands back a link"]
```

## What you need

- A store on a public web address, reachable over **https**.
- Nothing else. The door ships with CBX and is **already open** — there is nothing to install and
  nothing to switch on. The settings below exist to narrow it, not to enable it.

## What to give a customer

One web address:

```
https://your-store.example/cbx-api/mcp
```

That is all. Their assistant works out the rest by itself: it asks the store how to get permission,
sends the customer to a sign-in page, and takes it from there.

## What the customer goes through, once

1. They add your store's address to their AI tool.
2. Their browser opens a **sign-in card** from your store. They sign in with the same e-mail and
   password they use in your shop. If they do not have an account yet, they make one in the shop
   first.

   ![The store's own sign-in card, naming the assistant that is asking](img/agent-sign-in.jpeg)

3. They see a short **consent screen**. It asks them to **give the assistant a name** (filled in
   with what the assistant calls itself) and to choose **what it may do** - one of four steps, each
   including the ones before it:

   | Step | What the assistant may do |
   |---|---|
   | **See products and prices** | Browse and see the customer's prices. Nothing of their account. |
   | **Configure products and fill the cart** | Configure, work the cart, read the customer's account, quotes and orders, and send the customer a link to a configuration. |
   | **Configure products and request quotes** | Also request and revise quotes and keep addresses. |
   | **Order - within the limits** | Also accept quotes and place orders - binding purchases. |

   The highest step this customer may give is chosen; steps above it are greyed out with the reason:
   without Commerce nothing goes beyond configuring, a customer group without the cart stops there
   too, and a sales partner or company that may only ask for quotes cannot let an assistant order.
   Because the steps build on each other, a combination such as quoting without configuring cannot
   be chosen. With Commerce on, the customer can also set a limit per order on that screen.

   ![The consent screen, naming what the assistant will be able to do](img/agent-consent.jpeg)

4. That is it. From then on the assistant can shop for them until they turn it off.

Both screens say what the assistant **calls itself** and where it **will send the customer back to**
when they have decided. The name is the assistant's own claim - anybody can connect software under
any name, so the screens say that your store has not checked it. The address is what your store does
know: the permission is only ever handed to that address.

**Their assistant never sees their password.** The sign-in happens in their own browser, between them
and your store.

## What the assistant may and may not do

**It may** browse your products, configure them, see prices, and use that one customer's cart — add
lines, change quantities, copy a line, reopen one to change it, remove one, and save a cart for later.

**It may not** reach anything else in your store. It cannot see your other customers, your orders,
your settings, your catalog behind the scenes, or anything a shopper would not see. That is not a
matter of asking it nicely: a customer's access and a back-office access are two different kinds of
key, and a key is only ever one of the two.

**It may only do what its step allows.** Your store checks the step at every call, not only when
the customer connects: an assistant above its step is refused with a sentence naming the step it
would need, it does not see those tools in the first place, and the refusal is recorded under
[Agent activity](see-what-assistants-did.md). A customer who lowers a step later does not have to
reconnect - the next call is refused.

**Without the Order step it cannot check out.** The assistant takes the customer as far as a filled
cart or a quote, and can **send the customer a link** to a configuration it prepared - opening it in
the customer's browser, at that configuration or at the cart line it changed, with *Prepared by your
agent* and the assistant's name. The link works only for that customer's account (they sign in first
if needed), for 7 days, and making and opening it both show in the agent activity. Addresses,
delivery, payment and the order itself stay on your pages, where the customer does them personally.

## Your prices stay your prices

Everything the assistant is told about price comes from the same rules your storefront uses:

- The customer's **group pricing** applies, exactly as it does when they browse the shop themselves.
- If their group is not allowed to see prices, the assistant is not told the prices — not shown zero,
  not shown a placeholder. It simply never receives them, so it has nothing to repeat.
- If a product is set to show its total but not what each option adds, that holds here too.
- Net or gross, whichever your store shows that customer, is what the assistant sees.

There is nothing extra to configure and nothing that can drift out of step with your shop, because it
is the same pricing, read the same way.

## What the customer can see and switch off

On their account page in your shop, each customer sees:

- **Connected assistants** — which assistants they have given access to, under the name they gave
  each, with its step, when it was connected and last used. The page says plainly that several can
  be connected, offers **Connect another agent** above the list, and lets them **rename** each one
  and change **what it may do** in place. An assistant connected without a name asks for one.
- **Agent activity** — what each one has been doing, in plain words: *"Started configuring Workbench"*,
  *"Added Workbench to the cart"*, with how each one ended. You see the same entries for all customers
  under [Agent activity](see-what-assistants-did.md), where you also choose how much is recorded.
- **Turn off** — one button per assistant. It takes effect on that assistant's very next attempt,
  and it is final: the assistant cannot renew its access by itself. To use it again, the customer
  connects it again and approves it again. (A connection you set up for a customer's purchasing
  system stays off until you set up a new one.)

An assistant is listed once, however often it renewed its access. Where the assistant named itself,
the list says **Name given by the application itself**.

![The customer's account page: connected assistants, what each has done, and a Turn off button](img/connected-assistants.jpeg)

You do not have to do anything for this; it is on their account page already.

The account page also leads to the page **AI agents** — sales partners find it as a tab of the
partner area. It explains what an assistant can do, shows the address to connect to with a Copy
button, and lists the connected assistants. There the customer can set **limits** for an assistant
that may place orders: a largest single order and a total per calendar month. Both are optional.
An order above a limit is not placed; it waits until the customer approved it themselves. Your
store sets no limit of its own.

## What you can see

In **Automation › API Keys** you can see every access that exists, including the ones customers granted to
their assistants, and you can revoke any of them yourself. Each row names the assistant, the customer
it acts for, and what it is allowed to do.

## The settings

**CBX → Settings → Customers' AI Assistants (Agentic Storefront)**. Everything here ships set the way
the feature already behaved, so you only need this section if you want to narrow something.

![The Customers' AI Assistants settings group](img/agent-settings.jpeg)

| Setting | What it does |
|---|---|
| **Let customers connect their own AI assistant** | The main switch. Turning it off closes the door for everyone: existing connections stop working on their next attempt, and no new one can be granted. It does not touch the assistant on your own configurator pages, nor an assistant you connect to the back office. |
| **Allow browsing without a customer account** | Lets an assistant that is not signed in as anybody look at your catalog, priced as your default customer group is allowed to see it. Always read-only — everyone browsing anonymously shares one account, so configuring or using a cart would let them see each other's work. Turn it off to require a signed-in customer for everything. |
| **Assistants may use the customer's cart** | With this off an assistant can still browse, configure and say what something costs, but adding to the cart and everything after it is withheld. The customer finishes in the shop themselves. |
| **Extra note on the consent screen** | Your own sentence, shown to the customer under the standard explanation when they approve an assistant. One per language, because a customer reads it. Leave empty for the standard text alone. |
| **House rules for customers' assistants** | Your instructions to every connecting assistant — shop facts, what to emphasise, what never to promise. One per line. Applies on top of the **Advice for AI assistants** you can set on an individual product. |
| **AI agents for personal accounts** / **for company accounts** / **for sales partners** | Always allowed, On request, or Not allowed - for each kind of customer. A customer group, a company or sales partner and the customer can each say otherwise; the most specific one decides. See [Decide who may use an AI agent](decide-who-may-use-an-ai-agent.md). |
| **Who decides requests to use an AI agent** | Your store staff, or the customer's regional sales manager. |
| **Orders placed by AI agents are** | Accepted automatically, or held until you approve them. See [Approve orders placed by AI agents](../orders/approve-orders-placed-by-ai-agents.md). |
| **Days a connection lasts** | How long an approved assistant stays connected. It renews quietly while in use, so this is really how long an *unused* connection survives before the customer approves it again. |
| **What is recorded of what assistants do** | Orders, quotes, approvals, account requests and deletions only; also cart changes, configurations started and other changes (the default); or everything, also each configurator selection and every look-up. See [See what assistants did](see-what-assistants-did.md). |
| **Keep agent activity for this many days** | How long entries stay in your Agent activity list and in the customers' lists. 90 unless you change it; 0 keeps them for good. |
| **Agent activity data retention time** (days; single selections and what was looked at) | The finest entries can go sooner. 14 unless you change it; 0 keeps them as long as the rest. |

Who is told about AI agent requests and agent orders that wait is set in **Settings › Approvals ›
Who decides**, rows **AI agent use** and **Orders placed by AI agents** (or
**Every kind**) - see [Decide approvals](../commerce/decide-approvals.md).

Two things worth knowing about the two text fields:

- **The house rules are not per language, on purpose.** An assistant reads them, not a customer, and
  it applies instructions written in one language while speaking another to the person it is helping.
  If you want it to answer in the customer's language, write that as one of the rules.
- **A change to the house rules reaches an assistant the next time it connects**, not in the middle of
  a conversation it is already having.

## Good to know

- **One customer, one basket.** An assistant works the same cart the customer sees when they open your
  shop. Nothing lives in a separate place.
- **Reopening a line takes it out of the cart** until the assistant puts it back. If a customer says
  "my item disappeared while the assistant was changing it", that is why — it comes back when the
  change is finished.
- **A saved cart is not a copy.** It stays live, so later changes show up in it.
- **Access does not last forever.** An assistant's permission is short-lived and quietly renewed while
  it is in use; if a customer stops using it, it lapses on its own.

## Related

- [Set up the AI product assistant](set-up-the-assistant.md) — the one on *your* configurator pages
- [Connect your own AI assistant](connect-your-own-ai-assistant.md) — an assistant that works for you,
  in the back office
- [Where prices come from](../pricing/where-prices-come-from.md)
