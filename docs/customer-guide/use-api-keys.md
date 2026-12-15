---
sidebar_label: Use API keys for your own software
description: For customers and sales partners - how to give your ERP, purchasing system or CRM its own key to the shop, and what it can do with it.
---

# Use API keys for your own software

> **For:** customers of a shop that runs on ConfigBox, and people at its sales partners ·
> **Last reviewed:** 2026-12-13
>
> You find the keys in your account: tab **AI agents** in the partner area or the customer area,
> section **API keys**. The section appears once the shop lets your account use AI assistants.

An API key lets your own software talk to the shop directly - an ERP that keeps your order status
up to date, a purchasing system that requests quotes, a CRM that sends your customers to the shop.
The key acts as **you**: it sees what you see in your account, nothing more.

## Create a key

Under the list, **How your software uses a key** unfolds the basics: the address of the API, the
header the key goes in (`Authorization: Bearer <key>`), the first call to try (`GET …/cbx-api/v1/my`),
a link to the API reference and **Download the Postman collection** - a file to import into Postman
with the shop's address already filled in and every request a key from your account can send.

1. Open **AI agents** in your account and follow the jump link **API keys** at the
   top. Press **New API key** - the form opens under the button.
2. Give the key a **name** you will recognise later - "ERP order status", "CRM sync".
3. Choose one of the **presets** - what the key may do:

   | Preset | What the software can do |
   |---|---|
   | See products and prices | Read products with your prices, and your quotes and orders with their status. Changes nothing. |
   | Configure products and fill the cart | Also configure products and put them in your cart. |
   | Configure products and request quotes | Also request quotes in your name. |
   | Order - within the limits | Also accept quotes and order in your name, within your order limits. |
   | Read my customers, their quotes and orders | *Sales partners:* your customers and their quotes and orders. |
   | Keep my customers in sync | *Sales partners:* also add and change your customers. |
   | Choose the permissions | Pick the permissions one by one. |

   Take the smallest one that does the job. You can always make a second key.
4. Say how many **days** the key works (1 to 365; 90 if you leave it). Every key expires.
5. Optionally list the **addresses** it may be used from - your server's IP address, or a range
   like `203.0.113.0/24`. A key that leaks is then useless anywhere else.
6. Click **Create key**.

The key is shown **once**. Copy it into your software right away - the shop keeps only a
fingerprint and cannot show it again. If you lose it, revoke it and create a new one.

**Company administrators** can create keys for colleagues: choose the person under **Acts as**.
Such a key stops working if you are no longer your company's administrator.

## Use it

Your software sends the key with every request, as the header
`Authorization: Bearer <key>`. A good first request is

```
GET https://<shop address>/cbx-api/v1/my
```

It answers who the key acts as, what it may do, until when, and the addresses of what it can
read: your quotes (`/my/quotes`), your orders (`/my/orders`), your company (`/my/company`) and,
for sales partners, your customers (`/my/customers`). The same key works for an AI assistant
tool that connects to the shop.

The shop's API reference (`/cbx-api/v1/docs`) describes every field. Its header shows the address
to copy, how to send the key, and the files to import into your tools.

**Trying it in Postman:** download the collection from **How your software uses a key** and import
it (Postman: **Import**, then drop the file in). Open the collection's **Variables**, paste your key
into `cbxToken` and save - every request then sends it. `baseUrl` already points at the shop. Start
with **Who this key acts as, and what it may do**. The collection holds only what a key from your
account can reach: your account, quotes, orders, company and, for sales partners, your customers.

A key is limited to 120 requests a minute.

**Rather be told than ask?** Instead of asking every few minutes, let the shop send your software a
message when a quote or order changes: see [Receive webhooks in your own software](receive-webhooks.md).
Keys made with the presets **Configure products and request quotes**, **Order - within the limits**
and **Keep my customers in sync** may also set up and remove webhooks (`/cbx-api/v1/my/webhooks`).

## Keep an eye on your keys

The list shows each key with what it may do, when it expires and when it was **last used**.
**Revoke** stops a key immediately and for good. Revoke a key when the software is retired, when
someone who knew it leaves, or as soon as you think it may have leaked.

The shop can revoke a key too - for example when it looks misused. The list then says **Revoked by
the store**, with the shop's reason if it gave one. Create a new key if you still need one, or ask
the shop.

## What a key can never do

- See other customers' quotes or orders, or another partner's customers - the shop answers as if
  they did not exist.
- Reach the shop's back office (catalog, settings, other accounts), whatever preset it has.
- Work after the shop switched AI assistants off for your account or your company. It works again
  when they are switched back on.
