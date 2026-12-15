---
title: API Keys
article: settings/manage-api-tokens.md
---

The access keys external software and AI assistants present to use the store's API. Creating
one reveals it a single time — copy it then, because only a fingerprint is kept. Revoking is
permanent and takes effect on the caller's next request.

- **Name** — free text naming the holder, so the right key can be picked out when it is time
  to revoke one.
- **Made by / Acts as** (list only) — *Back office* for the keys made here or on the command line,
  *Customer* for the keys customers and sales partners create in their own account, with the
  account such a key acts as. Filter by *Customer* to find and revoke those.
- **Scopes** — a grid of the store's **areas** (catalog, store, customers, orders,
  conversations, code, system, materials, and the customer-side storefront, account and partner),
  each with a **read** and a **write** box. Write includes read; rows are independent of each
  other; the store row's read box is "always" because every key reads store configuration. The
  **Presets** buttons tick the boxes for a common job — none of them ticks **code**, which lets a
  caller put program code on the server and is only ever granted by hand.
- **Expires** — the key stops working at the start of this day; empty means it never expires.
- **Revoked** — one-way switch that shuts the key off for good.
- **Created / Last used** — when it was made and when it last authenticated a request; a key
  unused for months is a retirement candidate.
