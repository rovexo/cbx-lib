---
sidebar_label: Work from your own Claude app
sidebar_position: 1.6
description: Connect your own Claude app to your store's back office. You type in Claude, it does the work with your rights, and your screen follows along. No API key, no extra AI bill for the store.
---

# Work from your own Claude app

> **Audience:** everybody who works in the back office · **Scope:** connecting your own Claude app, working with it, pausing and disconnecting it · **Last reviewed:** 2026-12-23

**What this does** - You type in the Claude app or in Claude Code, and it works in your store: it builds products, changes
prices and texts, looks things up and checks its work. The back office you have open follows it. It opens the screens it
works on, scrolls, points at things, refreshes what has changed and proposes values in the form in front of you. It can do
what the [AI Backend Assistant](run-your-store-with-the-backend-assistant.md) can do.

- **It runs on your own Claude subscription.** The store needs no key from an AI provider, and nothing is billed to one.
- **It has your rights and no others.** What your account may not open or change, the app may not either. When your account
  is blocked, the app is locked out at once.

## Before you start

- The **AI agents, procurement and API** add-on. See [Your licence and add-ons](../settings/your-licence-and-add-ons.md).
- A Claude subscription with which you can use Claude Code, in the desktop app or in a terminal.
- **Settings > AI assistants > Administrators' own Claude apps** must be on. It is, unless somebody turned it off.
- Regional sales managers cannot connect an app.

## Connect it

You do this once per app and computer. It then works in the back office and in the product builder.

1. Open **AI Assistant > Backend assistant** in the menu. **Is everything ready?** says what is still missing, with a link to
   where you change it. **Check again** looks once more. The same steps are in the assistant at the side of any CBX screen.
2. Choose how you want to do it:

   | Way | For whom | What you do |
   |---|---|---|
   | **Claude app** | You chat in the desktop app or on claude.ai | Add a connector with the values below. Your store has to be reachable from the internet, with https. |
   | **Claude Code** | You use **Code** in the desktop app, or Claude Code in an editor | Send it the message shown. Claude sets itself up. If one step is left for you, it says which. |
   | **Terminal** | You use Claude Code in a terminal | Paste the two commands shown. |
   | **Another AI app** | You use an app that is not Claude | Add the address shown as an MCP server of the type HTTP, with OAuth as the sign-in. The app has to run on your computer. |

3. Your browser opens the back office and asks whether the app may work for you. Check that you started this yourself, and
   press **Connect**.

The page shows your app as soon as it is connected. Start a new chat in Claude and say what you want. Claude asks before it
uses a tool for the first time: allow it.

### The values for Claude's connector window

In Claude, open **Plugins > Add > custom connector**. In a company account an owner may have to add it first.

| Field in Claude | What to enter |
|---|---|
| **Server URL** | the address shown on the page. It ends in `/cbx-api/backoffice/mcp` |
| **Name** | any name; the page suggests one |
| **Sign-in method** | **OAuth**. You sign in with your own account; there is no key to paste |
| **OAuth client** | leave it as it is. Claude registers itself with your store |
| **Other options** | leave them empty |

Press **Add**, and then **Connect** if Claude shows it.

## Work with it

Keep the back office open next to Claude and say what you want, for example *"Add a garden bench in three kinds of wood to
my store"*. The panel shows:

- **Your Claude Code** with **Working now**, **Connected** or **Paused**.
- **Follow along** - on, your screen goes where the app works. Off, you stay where you are.
- **What it did** - every step with its time, and a link to the record.

Values it proposes in a form are marked **Proposed by your Claude Code**. You accept or undo each one, and save the form
yourself. Everything else it changes takes effect at once.

**Unsaved changes are safe.** When the app wants to open another screen while you have unsaved changes, the screen stays
and the panel asks you: **Open anyway** drops your changes, **Stay here** keeps them.

## Let it take you to the product builder

Keep the back office open next to Claude and write *"Take me to the product builder"*, or name a product: *"Open the garden bench
in the builder"*. Your tab changes to the shop with the builder open, and follows there too: it goes to the product, the page
and the question Claude works on, and shows new prices. *"Take me back to the back office"* brings you back. More about it under
**AI Assistant > Product builder assistant**.

If no back office is open, Claude gives you a link instead. You can also ask for it: *"Give me the link to the builder"*. It keeps
working, and asks you to sign in to the back office first.

If Claude says that a tool is missing, it still has the tools from the day you connected it. Disconnect and connect it again in
Claude, then start a new chat.

## Pause or disconnect it

- **Pause** stops it at its next step. It cannot read or change anything until you press **Let it go on**.
- **Disconnect** ends the connection. Press it twice. To use the app again, connect it again.

What it did so far stays in both cases.

## See and stop everybody's apps

Whoever may change the settings sees all connected apps under **Settings > AI assistants > Administrators' own Claude
apps**: whose they are, since when, when they were last used, and whether that person may open the settings. Each one can be
paused and disconnected there. Turning off **Administrators may connect their own Claude app** stops every app until it is
on again. Nobody has to connect again afterwards.

## Good to know

- What the app reads goes to Anthropic under the terms of **your** Claude account. It can read what you can read, orders and
  customers included. Check that this agrees with your company's rules on data protection.
- Unless you are a full administrator, the app has to ask you before it deletes anything and before it changes an order,
  a payment or a customer.
- To give an assistant only a part of the store, or one that works without a person in front of the screen, use a key
  instead: [Connect your own AI assistant](connect-your-own-ai-assistant.md).
- In the [builder in the shop](../products/build-a-product-in-the-shop.md) the app works the same way.
