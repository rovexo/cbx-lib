---
sidebar_label: Decide who may use an AI agent
sidebar_position: 9
description: Allow AI agents for personal accounts, company accounts and sales partners - always, on request or not at all - with overrides per customer group, company, sales partner and customer; choose who decides the requests, and see the agents a customer connected.
---

# Decide who may use an AI agent

> **Audience:** store owners and shop managers · **Scope:** the three settings "AI agents for
> personal accounts / company accounts / sales partners", the field "AI agent use" on a customer
> group, a company and a customer, "Who decides requests to use an AI agent", the requests customers
> send, and the agents a customer connected · **Last reviewed:** 2026-12-13

**What this does** — Customers can connect their own AI agents to their account, and the agents then
shop as them. You decide whether they may: **Always allowed**, **On request** (a customer sends you a
short request first) or **Not allowed**. You decide it once for each kind of customer, and can say
otherwise for a customer group, a company, a sales partner or one customer. Requests are decided by
your staff or by the customer's regional sales manager.

## How it is decided

Four levels, from the most general to the most specific:

1. **The store**, for the customer's kind - see the three kinds below.
2. **The customer group.**
3. **The company**, or **the sales partner**, the customer belongs to.
4. **The customer** themselves.

Every level below the store has the choice **As the level above**, and starts on it. **The most
specific level that says something decides.** So a company on *Always allowed* lets its people use
agents even when the store says *On request* for company accounts - and one of its people on *Not
allowed* may still not.

You never have to work it out: **every one of these fields shows the whole chain under it** - each
level with its value, the deciding one marked **decides**, and what comes of it. The **?** next to
each field explains the order in plain words.

Two things stand outside the order, and both can only say no: the switch **Let customers connect
their own AI assistant** (off: no agent for anybody), and a buying company's administrator, who can
take the permission to set up AI agents away from one of their people.

## The three kinds of customer

| Kind | Who that is |
|---|---|
| **Personal accounts** | Everybody with an account of their own who neither belongs to a company account nor works for a sales partner. |
| **Company accounts** | The members of an approved company that buys from you for itself. |
| **Sales partners** | The people who work for one of your approved sales partners, in their partner area. |

A company that is not approved yet does not count: its people are personal accounts until it is. The
customers a sales partner looks after have no account of their own, so they cannot connect an agent
at all - their sales partner works for them.

## Choose who may use an AI agent

1. Open **Settings** and unfold **Customers' AI Assistants (Agentic Storefront)**.
2. Make sure **Let customers connect their own AI assistant** is switched on. Switched off, no
   customer can use an agent and nothing else on this page applies.
3. Set **AI agents for personal accounts**, **AI agents for company accounts** and **AI agents for
   sales partners**:

   | Choice | What it means |
   |---|---|
   | **Always allowed** | Anybody of this kind who is signed in can connect an agent. |
   | **On request** | A customer first asks. Their agent works once the request is approved. |
   | **Not allowed** | Nobody of this kind can use an agent or ask for one - unless a level below says otherwise. |

   Under each setting you see how many customer groups, companies or sales partners and customers
   say something of their own.
4. Set **Who decides requests to use an AI agent** (see below).
5. Save.
6. Say who hears about a new request: **Settings › Approvals › Who decides**,
   row **AI agent use**. Left empty, the people under **Every kind** are told. See
   [Decide approvals](../commerce/decide-approvals.md).

![The Customers' AI Assistants settings with the choices per kind of customer](img/agent-access-settings.webp)

## Say otherwise for a customer group, a company or a sales partner

- **A customer group:** **Customers › Customer Groups**, open the group, **AI agent use** (under
  *Permissions*). It counts for every customer in the group, whatever their kind. For the people of a
  company that names a customer group, the company's group counts.
- **A company or a sales partner:** **Commerce › Companies**, open it, **AI agent use** (under
  *Prices and conditions*). It counts for all its people.

Choose **As the level above** to leave it to the levels before; the choice says what they come to
right now, for example *As the level above (on request)*.

## Who decides the requests

| Choice | What happens |
|---|---|
| **Store staff** | The people under **Who decides** get the e-mail; your staff decide under **Account requests** or on the website's **Approvals** page. |
| **The customer's regional sales manager** | The regional sales manager of the customer's company gets the e-mail, sees the request on their dashboard and under their own **Account requests**, and decides there. For the people of a sales partner that is the sales partner's manager. |

When the company has no regional sales manager, or the manager has no e-mail address, the request
goes to the people under **Who decides** and your staff decide it. Whoever
holds the permission **Decide approvals** can always decide any request. A regional sales manager
also needs the permission **Approve and decline account requests** (Sales partners › Regional
sales managers may).

## Handle a request

A customer finds the request form on the tab **AI agents** of their customer area - sales partners
find it as a tab of the partner area. They tell you which agent they want to use, what it should be
able to do, and what for. The one who decides gets an e-mail, and the customer a confirmation.

1. Open **Account requests** in the CBX menu. The number next to it counts what is waiting.
2. Find the request marked **AI agent use** - the buttons above the list narrow it to that kind. It
   shows who asks, the kind of customer, their company, the agent, what it should be able to do,
   their own words, and - when a regional sales manager decides - that it is theirs.
3. Write a **message to the customer** if you want to. It goes into the e-mail.
4. Choose **Approve** or **Decline**.

![A request to use an AI agent in the Account requests list](img/agent-access-request.webp)

**Approve** sets the customer's own **AI agent use** to *Always allowed*. The customer gets an e-mail with the steps to connect their agent.
**Decline** leaves the account as it was; the customer reads your message and can send a new request
later.

## Allow or refuse one customer yourself

You do not need a request. Open the customer under **Customers** and set **AI agent use**:

| Choice | What it means |
|---|---|
| **As the level above** | The levels above decide. The choice says what they come to, for example *As the level above (on request)*. |
| **Always allowed** | The customer may use an AI agent, whatever the levels above say. |
| **On request** | The customer may not until a request is approved. |
| **Not allowed** | The customer may not use an AI agent, whatever the levels above say. |

Under the field the whole chain is listed, for example:

1. Store setting for company accounts: On request
2. Customer group "Dealers": As the level above
3. Company "Muster GmbH": Always allowed **decides**
4. The person's own account: As the level above

*Result: allowed (decided by: Company "Muster GmbH").*

![The field AI agent use on the customer form, with the chain of levels](img/agent-access-customer-field.webp)

The customer list can be filtered by this field.

## What the customer sees

The customer's **AI agents** page says in one sentence why they may or may not use an agent, without
your internal names - for example *We allow AI agents for your company.* or *We enable AI agents for
accounts like yours on request.*

## The agents a customer connected

A customer can connect several agents - say one in Claude and one in ChatGPT, or one for each
colleague's computer. Each gets a name of its own: the name of the software, numbered from the
second one on ("Claude", "Claude 2"). The consent card asks the customer for a name right away, and
an agent connected without one asks for it on their **AI agents** page, where they can also rename it.
The name is what the activity lists, the approval e-mails and the quotes and orders the agent made
show. Access keys you minted for a customer keep the name you gave them.

**What each agent may do** is the customer's choice too, per agent, in four steps that each include
the ones before: *See products and prices*, *Configure products and fill the cart*, *Configure
products and request quotes*, *Order - within the limits*. What you decide here is the ceiling: a
customer whose group has no cart, a store without Commerce, or a company or sales partner that may
only ask for quotes cannot give a step above that - it is greyed out with the reason. New agents get
the highest step allowed unless the customer picks a lower one. Your store checks the step at every
call and records a refusal in the agent activity. Systems you connect yourself (*Machine access*) use
the same words for what they may do.

On the customer's record in the back office, **Connected AI agents** lists the agents by name, when
each was last used and whether it is turned off; **See what it did** opens the agent activity
narrowed to that agent. On their own page the customer has the same button for each agent.

## What happens when you take the permission away

The customer's agent is turned away the next time it tries something, with a sentence that says
why. The connection itself stays. When you allow it again, the agent works again - the customer does
not have to connect it a second time.

To end a connection for good, the customer uses **Turn off** on their **AI agents** page.

## Related

- [Let customers use their own assistant](let-customers-use-their-own-assistant.md)
- [Approve orders placed by AI agents](../orders/approve-orders-placed-by-ai-agents.md)
- [See what assistants did](see-what-assistants-did.md)
- [Which setting applies](../commerce/which-setting-applies.md)
