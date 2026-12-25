---
sidebar_position: 5
sidebar_label: Manage API keys
description: Create, scope, revoke and retire the access keys that let external software and AI assistants work with your store.
---

# Manage API keys

> **Audience:** store admins · **Scope:** the API Keys screen, and the same on the command line and through AI agents · **Last reviewed:** 2026-12-15

> **Add-on:** API keys are part of the add-on **AI agents, procurement and API**. Without it the screen shows a note instead, keys and webhooks you set up are kept and work again when the add-on returns. See [Your licence and add-ons](your-licence-and-add-ons.md).

**What this does** — External software — an import script, a connected shop system, an AI
assistant, an integration a developer builds for you — talks to your store through its API, and
every one of those callers must present an **API key** to be let in. The **API Keys** screen
in the CBX menu is where you create keys, decide exactly what each one may touch, see when each
was last used, and shut one off when it should no longer have access.

**Who may open it** — from CBX 4.1.0, whoever may change the CBX settings. A key works on its own and can carry the right to
change the settings, so nobody without that right can make one.

## What a key may touch: the areas

A key does not simply "have access". It has access to **areas** of your store, and for each area
it can either **read** or **read and write**. The screen shows this as a grid — one row per area,
a read box and a write box:

| Area | What is in it |
|---|---|
| **catalog** | What you sell: products, their pages, questions and answers, product lists, detail texts, examples, rules and price calculations. |
| **store** | How you charge and deliver: settings, store details, currencies, tax classes, shipping, payment methods, notifications, countries. |
| **customers** | Your customers and their addresses, reviews and contacts. Personal data. |
| **orders** | Orders, quotes and payments — who bought what. Personal data. |
| **conversations** | What visitors said to the AI advisor. Personal data in free text. |
| **code** | Price calculations written as program code. Ticking this lets the caller put code on your server. |
| **system** | The installation itself: updates, database housekeeping. |
| **materials** | Parts, bills of materials and the material lists built from them. |
| **access** | Who and what may connect: API keys and PunchOut accounts. A key with *write* here can make keys and PunchOut accounts - never a key that may do more than itself. In no preset: tick it by hand, only for a caller you trust with that. |
| **storefront** | Shopping as one customer: browse with that customer's prices, configure, fill the cart and, with *order*, place orders. |
| **account**, **partner** | One customer's own quotes, orders and company, or a sales partner's customers. These belong to the keys customers create themselves (below). |

The last three rows act as **one customer**. A key holding them must be issued for that customer
— your customers do that themselves in their account; a back-office key holds the other rows.

Three things to know about the grid:

- **Write includes read.** A key that may write the catalog can also read it — you never need
  both boxes in one row.
- **Rows are independent.** Ticking *orders* says nothing about *customers*. A key that works
  orders and needs to see who placed them gets both rows ticked.
- **Every key can read the store row.** That box shows "always" and cannot be unticked:
  currencies, tax classes and shipping methods are the words everything else is written in, and a
  key that could not read them could not make sense of a single price. Secrets stored there —
  payment provider keys, the licence key — are never handed out, whatever the key holds.

## Create a key

1. Open **Automation → API Keys** in the CBX menu and click **Add**.
2. **Name** the key after its holder — "Warehouse import", "Catalog assistant", "Agency staging"
   — so you can tell later which one to revoke. The name is for you; it grants nothing.
3. Choose its **scopes**. The quickest way is one of the **Presets** above the grid — each one
   ticks the boxes for a common job:
   - **author** — build and maintain the catalog.
   - **fulfilment** — work orders, and see the customers they belong to.
   - **production** — feed the parts catalogue from the ERP and read the materials of orders.
   - **insights** — read the catalog and the advisor's conversations, to learn what visitors ask.
   - **improve** — work through the recommendations: read the conversations, change the catalog and the
     store settings, and set recommendations to completed.
   - **production** — feed the parts catalogue from an ERP and read the materials of orders.
   - **operator** — store configuration and system housekeeping; no customer or catalog access.
   - **everything** — every row at write, **except code**.
   Then adjust the boxes by hand if the job is different. Grant only what the caller actually
   needs, and untick anything it does not.
   ![A new API key with the Presets above the grid of scopes](img/api-key-presets.webp)
4. **Code** is never part of a preset. Tick it only when you are deliberately allowing
   someone to put program code on your server, and know who that is.
5. Optionally set an **expiry date** — the key stops working at the start of that day. Leave it
   empty for a key that never expires.
6. **A key for one customer's software** — a purchasing tool or an AI agent that shops for that
   customer: pick the customer under **Acts as a customer** (type a name or e-mail address) and tick
   only the **storefront** (or **account**, **partner**) rows. The key then sees that customer's
   prices and fills their cart; with *storefront: order* it may place orders, and **Orders alone up
   to** sets how much it may order by itself, net per order - a larger order waits for a person.
   Only when creating: who a key acts as cannot be changed later.
7. Click **Save and Close**.

The screen now shows the new key **once**. **Copy it immediately** and hand it to whoever runs
the calling software — it is never shown again, not even to you. The store keeps only a
fingerprint, enough to recognise the key when it is presented but not to display it. If a key
is lost before it was copied, there is nothing to recover: revoke it and create a new one.

## Use the API

Both API key screens open with **How to use the API** - everything a developer needs to start,
for this store:

- **Address of the API** - `https://<your site>/cbx-api/v1`. No language segment is needed, on a
  multilingual site too.
- **Sending the key** - on every request, as the HTTP header `Authorization: Bearer <key>`.
- **For AI agents** - the same key works at `…/cbx-api/mcp` (the Model Context Protocol); the
  key's areas decide which tools an agent may call.
- **Answers** - JSON, with the data under `data`; errors come as problem details with a code and a
  message (401 no or a wrong key, 403 the key may not touch that area, 422 a value was refused).
- **A first request** to try, with `curl`. Right after you create a key the example already
  carries it.

The API describes itself, and the panel hands that description over in three forms:

| Button | What you get | For |
|---|---|---|
| **API reference** | A page with every endpoint and every field, with explanations, opened in a new tab. | Reading - for you or the developer. |
| **Swagger UI** | The store's public interactive reference. **Authorize** takes a key; then **Try it out** sends real requests. | Trying requests in the browser. |
| **OpenAPI document** | `openapi.json`, OpenAPI 3.1, every schema included. | Swagger UI, Redoc, Insomnia, Bruno, client generators. |
| **Postman collection** | A collection ready to run, the key in one variable. | Trying requests in Postman. |

The description is **public**: programs read it from `…/cbx-api/v1/openapi.json` and anyone can
browse it at `…/cbx-api/v1/docs` (Swagger UI) without a key. It shows which endpoints and fields
exist, never your data; every request that reads or changes something still needs a key.

## Watch and retire keys

The list is the overview of **every key of the store** — the ones you made here or on the command
line, the ones your customers and the people of your sales partners made in their account, and
the API keys of system accesses (a purchasing or ERP system). Newest first, each row shows:

| Column | What it says |
|---|---|
| **Name** | What whoever made the key called it. Opens the key. |
| **Kind and permissions** | *Store key*, *Store key acting as a customer* (made here with *Acts as a customer*, on the command line or by an AI agent), *Customer key* or *System access key*; underneath what it may do (the areas, or the preset a customer picked) and the key's visible start `cbx_<number>_…`. The secret itself is never shown again after it was created. |
| **Owner** | *The store*, or the person the key works for — linked to their customer record — with the company or sales partner they belong to (linked too), or *Customer without a company*. For a system access, the system's name. |
| **Created**, **Expires**, **Last used** | When. A key that has not been used in months probably belongs to something that no longer exists; retire it. |
| **Made by** | The customer or company administrator who made it, the person who set up the system access, the back-office user, *Command line*, or *AI agent* (made through the MCP tool, below). For keys made in the back office or on the command line before 14 December 2026 this was not recorded — the column shows a dash (hover it for the note). |
| **Status** | *Active*, *Expired* or *Revoked*; a revoked key says by whom (the store, the owner, the company administrator), when, and the store's reason. |

The filter row (**Filters**) narrows the list: a search on the **name or the owner** (name,
e-mail, company), the **kind**, the **owner** (the store, customers without a company, companies,
sales partners), one **company or partner**, the **status**, and the **scopes** a key carries.

Not in the list: the short-lived sign-ins an AI agent or a system fetches every hour through its
connection. Those end with the connection — under *Agent activity* or *System accesses*.

- **Revoke** — the button in the key's row, or tick several keys and click **Revoke** in the
  toolbar. A dialog names the keys and their owners and asks for an optional **reason**; the
  keys stop working at once (the next call gets *401*). The owner of a customer key sees it in
  their account as *Revoked by the store*, with your reason. Revoking is **permanent**: a revoked
  key cannot be turned back on, only replaced by a new one. The row stays in the list, so you keep
  the record of what existed, when it was cut off and by whom. (Setting **Revoked** to Yes in the
  key's form does the same, without a reason.) Revoking a **system access key** ends the whole
  system access — exactly as ending it under *System accesses* does: the system cannot sign in any
  more, and the customer is told by e-mail. The dialog says so next to such a key.
- **Remove** — deletes the row entirely. The key stops working just the same; you only lose
  the audit trail. Prefer revoking first and removing revoked leftovers later.

### From the command line, or through an AI agent

The same, for scripts: `configbox:token:mint`, `configbox:token:list`, `configbox:token:revoke` (a
system access key ends its access there too) - see [the CLI reference](../../technical/reference/cli/README.md).
A key that **acts as one customer** is `--for-customer=<id>` there, with `--order-limit`.

The back-office assistant (reach *Everything*) and an outside AI agent whose key holds **access:
write** can list, make and revoke keys with the tools `cbx_list_api_keys`, `cbx_create_api_key` and
`cbx_revoke_api_key`. Such an agent can only make a key that does **no more than it may do itself** -
asking for more is refused - and a key acting as a customer also needs *customers: write*. The new key
is in the agent's answer once; the list shows it as made by *AI agent*, and the agent activity log
records it without the key.

## Keys your customers create

Customers and the people of your sales partners can create API keys of their own, for their own
software — an ERP that keeps order status up to date, a purchasing tool that requests quotes, a
partner's CRM that sends its customers to you. They do it on the **AI agents** page of their
account (in the partner area: the **AI agents** tab), in a section **API keys**. The page explains
it to them in their words; the customer guide page *Use API keys* is the long version.

What such a key can and cannot do:

- It **acts as one person** and sees what that person sees in their account — never more. A
  sales partner's key sees the partner's own customers and their quotes, nothing of other
  partners.
- It works on the customer part of the API (`/cbx-api/v1/my`) and on the AI assistant tools of
  the shop. **Every back-office endpoint refuses it** — catalog, commerce, materials, settings —
  whatever it holds.
- It **always expires** (after at most 365 days, 90 by default), may be **limited to addresses**
  (IP addresses or ranges), and is limited to 120 requests a minute.
- It follows the same permission as AI assistants: when you switch assistants off for the store,
  for an account or for a company, that customer's keys stop working too (and start again when
  you switch them back on).
- A company's **administrator** may create keys for colleagues; such a key stops working when the
  person who made it is no longer the company's administrator.

The customer chooses one of these **presets** — the same steps as the AI assistant permissions:

| Preset | What it allows |
|---|---|
| See products and prices | Products with the customer's prices; their quotes and orders with status. Changes nothing. |
| Configure products and fill the cart | Also configures products and fills the cart. |
| Configure products and request quotes | Also requests quotes in the customer's name. |
| Order - within the limits | Also accepts quotes and orders, within the customer's order limits. |
| Read my customers, their quotes and orders | Sales partners: their customers and those customers' quotes and orders. |
| Keep my customers in sync | Sales partners: also adds and changes their customers. |
| Choose the permissions | The permissions one by one. |

**In this screen** the customer keys appear with the others, as *Customer key*, with the person
and their company or partner under **Owner** and who made it under **Made by**. Filter by
**Kind: Customer key**, by **Owner** or by one company to see only those, and revoke them like any
key (see above) — the customer sees *Revoked by the store* and your reason. You cannot give a
customer's key back-office areas, and a back-office key cannot hold the customer areas.

## If a key leaks

Treat a key like a password: whoever has it can do whatever its scopes allow. If one ends up
in the wrong hands — pasted in a ticket, committed to a code repository — **revoke it right
away** and create a replacement for the legitimate caller. Revocation takes effect on the next
request.

## Keys created before the areas existed

Older keys were made with three broad permissions — read, write, admin. Updating the store
translated each of them into the new grid without taking anything away: a former "read" key now
reads every area, a former "admin" key writes the store, customers, orders and system rows, and a
former "write" key writes the catalog **and has the code row ticked**, because that is what
"write" used to allow. Open each of those keys once and untick what its holder does not need —
the code row first.

## Good to know

- Keys are for **software**, not people. Staff who work in the admin log in with their own
  account; a key never grants access to these admin screens.
- The same key works for the store's API and for an AI assistant connected to the store; what
  it may do is the same in both places.
- Creating a key does not change anything for shoppers — the storefront works entirely
  without keys.
- Expiry dates are a good habit for integrations run by outside parties: a key that ends by
  itself does not rely on anyone remembering to revoke it.
- A developer with command-line access can create keys there too, with the same areas and the
  same preset names; the result is identical.
