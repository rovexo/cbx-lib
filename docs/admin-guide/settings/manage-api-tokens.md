---
sidebar_position: 5
sidebar_label: Manage keys
description: Make, limit and revoke the keys that let programs and AI tools work with your store.
---

# Manage keys

> **Audience:** store admins and staff who use scripts or AI tools · **Scope:** the Keys screen · **Last reviewed:** 2026-12-27

> **Add-on:** Keys for the API and for AI tools are part of the add-on **AI agents, procurement and API**. Without it, keys you made are
> kept and work again when the add-on returns. See [Your licence and add-ons](your-licence-and-add-ons.md).

**What this does** — A key lets a program work with CBX: an import script, your ERP, an AI tool. You decide what each key may do,
see when it was last used, and revoke it when it is no longer needed.

## Which key to take

| Key | For | What it may do |
|---|---|---|
| **Personal key** | Your own scripts and AI tools | Never more than you may. It stops when your account does. |
| **Store key** | Systems that keep running when somebody leaves: ERP, website sync, warehouse | What you tick. It has a **contact person** to ask about it. |
| **Server key** | Commands and scheduled jobs on your server | Everything. They use it by themselves; nobody enters it. It never works over the internet. |
| **Customers' keys** | Customers and sales partners, for their own systems | Only their own data. They make them in their account. |

The screen has a tab for each, and **Claude apps** for staff who connected Claude to the back office. Everybody who may use keys sees
**My keys**. The other tabs need **Connections** ([who may do what](decide-who-may-do-what.md)).

## What a key may do

A key has the same areas as the roles of your staff, each with **View** or **Manage**: catalogue, materials, quotes, orders, payments,
customers, conversations, settings, connections and system. Manage includes view, and no area includes another.

The rights to approve, to price quotes, to export and erase personal data and to write PHP code are in no preset. Tick them only
for a caller you trust with exactly that. You can give a key only rights you have yourself.

## Make a key

1. Open **Automation > Keys**, choose the tab and click **New personal key** or **New store key**.
2. Say **what it is for**, for example "Warehouse import".
3. Choose what it may do. A preset ticks the areas for a common job; change them as needed. A personal key can also
   have everything you may do, now and later.
4. Choose when it **ends**. A personal key lives a year at most.
5. For a store key, choose the **contact person**.
6. Click **Create key** and **copy the key now**. It is not shown again. If it is lost, revoke it and make another.

## Use a key

- **In a program**, send it with every request: `Authorization: Bearer <key>`. The address of the API is
  `https://<your site>/cbx-api/v1`.
- **In an AI tool**, use the address `https://<your site>/cbx-api/mcp` with the same key.
- **On the command line**, set the environment variable `CBX_KEY` before the command. Do not write the key into the command itself.

**How to use the API** on the screen has the address of your store, a first request to try, and the description of the API: a page
to read, an interactive page to try requests, and files for developers. The description is public. It shows which fields exist,
never your data.

## Watch and revoke keys

The lists show what each key may do, whom it belongs to, when it was last used and when it ends. A key nobody has used for months can
usually go. **Revoke** ends a key at once and for good. The entry stays, so you can see later what existed and who
ended it.

Revoking the key of a **system access** ends the whole system access, and the customer is told by e-mail. The dialog says so.

A key works like a password. If one got into the wrong hands, revoke it right away and make another.

## The server key

Commands and scheduled jobs on your server use this key by themselves. You need to do nothing. Two things are possible:

- **A job that may do less:** make a key for it with **New key for a job** and set it as `CBX_KEY` for that job.
- **A new server key:** when somebody saw it, or when the database was copied from another site, run
  `cbx:key:server --reset` on the server.

## Keys your customers make

Customers and the people of your sales partners make keys in their account, on the page **AI agents**. Such a key acts as this one
person and sees what they see in their account. It never opens the back office, always ends after a year at the latest, and
stops when you switch off AI agents for the store, the company or the person. You see and revoke these keys under
**Customers' keys**.

| Preset | What it allows |
|---|---|
| See products and prices | Products with the customer's prices; their quotes and orders. Changes nothing. |
| Configure products and fill the cart | Also configures products and fills the cart. |
| Configure products and request quotes | Also requests quotes in the customer's name. |
| Order - within the limits | Also accepts quotes and orders, within the customer's order limits. |
| Read my customers, their quotes and orders | Sales partners: their customers and those customers' quotes and orders. |
| Keep my customers in sync | Sales partners: also adds and changes their customers. |
| Choose the permissions | The permissions one by one. |

## Good to know

- The update to version 4.2 ended the keys made before it, because they did not know the new areas. The list says so. Make new
  ones for the programs you still use.
- A key never opens the screens of the back office.
- On the command line the same is done with `cbx:key:create`, `cbx:key:list` and `cbx:key:revoke`: see
  [the CLI reference](../../technical/reference/cli/README.md).
- An AI tool whose key holds Connections on Manage can make keys too, but never one that may do more than itself.
