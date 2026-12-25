---
sidebar_position: 13
sidebar_label: Give purchasing and ERP systems access
description: Let a company's purchasing system, ERP or own agent work in your shop without a person - approve requests, see every access, end one.
---

# Give purchasing and ERP systems access

> **Audience:** store owners and shop managers · **Scope:** requests for a system access, the
> System accesses screen, ending an access, the e-mails · **Last reviewed:** 2026-12-13

> **Add-on:** System accesses are part of the add-on **AI agents, procurement and API**. Without it their screens are hidden and their data is kept. See [Your licence and add-ons](../settings/your-licence-and-add-ons.md).

**What this does** — Some customers want software to work in your shop without a person at a
browser: an ERP that reorders spare parts at night, a purchasing system (SAP Ariba, Coupa, Dynamics
365, Oracle) whose buyers shop here through PunchOut, or an AI agent running on the customer's own
servers. Such software cannot sign in like a person. It gets a **system access** of its own: a
client ID and a secret it signs in with, and if it wants, a PunchOut account.

The customer sets the access up themselves, in their account under **AI agents**,
part **Connect your purchasing or ERP system**. For a company that buys from you, only an **administrator** of the
company account can do that; a sales partner's people can do it for their partner; a customer
without a company for their own account. You decide whether that happens at once or after your
approval, and you never see a secret: the customer creates it.

## What the access can do

The system shops as an account of its own that belongs to the company - like one more buyer:

- It sees the **company's prices** and the products the company sees.
- What it may do is chosen when it is set up: **See products and prices**, **Configure products
  and request quotes**, or **Order - within the limits below**.
- With **Order**, the company can give it a **largest single order** and a **total per calendar
  month**. An order above a limit is not placed: it waits for the company's approvers, exactly
  like a buyer's order above their limit. At a sales partner, the partner's people approve it.
- The access is bound to the company, not to a person: it stays when people come and go.
- The company can restrict it to the **addresses** its system calls from.

## Whether you approve each access

The same setting that decides about customers' AI assistants decides about systems:
**Settings** → **Customers' AI Assistants (Agentic Storefront)** → **Who may use an AI agent** (see
[Decide who may use an AI agent](../ai-assistant/decide-who-may-use-an-ai-agent.md)).

| Setting | What happens when a customer sets up a system |
|---|---|
| Every customer with an account | The access is set up at once; the customer copies the secret right away. |
| Only customers you enabled - others can send a request | The customer sends a request; you approve or decline it under **Account requests**. |
| AI agents switched off, or the account blocked | The part is not offered at all. |

## Decide a request

1. Open **Commerce** → **Account requests**. Requests for a system carry the badge
   **System access**; the filter **System accesses** shows only those. The people under
   **Who is told about requests and waiting agent orders** also get an e-mail with a link here.
2. Read the card: the name of the access, the company, who asked, which software, what it may do,
   its limits, whether it wants PunchOut, the technical contact, the expected volume and what it
   should do.
3. Write a **Message to the person** if you like - it goes into the e-mail with your decision.
4. Press **Approve** or **Decline**.

![A request for a system access under Account requests](./img/system-access-request-card.webp)

On approval, the shop makes the system's account in the company and its client ID. The person who
asked and the technical contact get an e-mail: they open the page, press **Create the secret** and
enter it with the other values in their system. Declined, they get your message.

## See every access

**Commerce** → **System accesses** lists every access and every request, newest first, with its
status, what it may do, its limits and its history: when it was asked for, when and how it was
decided, when it was ended and by whom, and when the system last signed in. Narrow the list by
**Status** or by a name, a software or a company. **Requests waiting** leads to Account requests.

![The System accesses screen](./img/system-access-list.webp)

## End an access

Press **End access** on its row and confirm. The system cannot sign in any more - its tokens stop
working at once - its PunchOut account is closed, and its account leaves the company. Its quotes and
orders stay. The customer's people are told by e-mail. The customer can end an access the same way
on their page; then you are told.

## What the customer does on their page

- **Create the secret** - after your approval. It is shown once; the customer copies it into their
  system. **New secret** replaces it; the customer chooses whether the old one stops at once or keeps
  working for 1 hour, 1 day, 3 days or 7 days, so the system can be switched without a gap. The page
  then says until when the old one works. The PunchOut secret has the same choice.
- **How the system signs in** - a client ID and secret (the usual way), a client ID and a key
  (`private_key_jwt`: the system keeps its private key, the customer registers the public key or the
  address of its key set), or an **API key** for tools that cannot fetch a token, such as Power
  Automate custom connectors (header `X-CBX-Api-Key`). Switching ends what the system used before.
- **What to enter in your system** - the token URL, the client ID, the scope, the MCP address for
  agents, and with PunchOut the PunchOut URL and the identity (cXML) or user name (OCI), with a Copy
  button each and a command line to try it.
- **Check the setup** - goes through what the system's calls need: the access is active, the client
  ID is valid, a secret was created, your shop lets the system in, the system is in the company, and
  which addresses it may call from.
- **Limits and addresses** - can be changed at any time.

## The e-mails

| When | Who gets it |
|---|---|
| A request is sent | You (the people named in the setting), and the person who asked and the technical contact as a confirmation |
| You approve or decline | The person who asked and the technical contact |
| An access is set up at once | The person who asked and the technical contact |
| A new secret is created | The person who asked and the technical contact |
| An access is ended | The person who asked and the technical contact; you too when the customer ended it |

Programs that listen to your shop's webhooks get the events **machine_access.requested**,
**machine_access.decided**, **machine_access.created**, **machine_access.secret_rotated** and
**machine_access.revoked** - never with a secret in them. The system's own calls appear in
**Agent activity** under the access's name and the company, like an assistant's (see
[Connect webhooks](../settings/connect-webhooks.md)).

## Related

- [PunchOut and purchase orders](set-up-punchout-accounts.md) - the settings of each PunchOut
  account, the purchase orders received and the documents sent back.
- [Connect SAP Business Network (Ariba)](connect-sap-business-network.md) - for buyers on SAP Ariba.
- [Companies that buy for themselves](companies-that-buy-for-themselves.md) - company accounts,
  their roles and limits.
- [Let your customers' AI assistants shop](../ai-assistant/let-your-customers-ai-assistants-shop.md)
