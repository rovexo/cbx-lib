---
sidebar_position: 5.9
sidebar_label: Let customers share a configuration
description: Links that open the configurator with a customer's selections in it, long or short, and the settings for them.
---

# Let customers share a configuration

> **Audience:** store admins · **Scope:** Settings › Configurator › Links to a configuration · **Last reviewed:** 2026-12-24

> **Available from CBX 4.1.0**, the next minor release. CBX 4.0.x does not have it.

**What this does** — Gives customers a link to what they are configuring. Whoever opens it gets the configurator with the
same selections. Customers use it to continue on another device, to ask a colleague, or to send your team a question.

## The three ways to a link

| | What customers see | How long it works |
|---|---|---|
| **The address bar** | The address in the browser changes with every selection. A bookmark or a copied address opens the same selections | It does not expire |
| **Copy link** | A button under **Share this configuration** in the selection overview. It copies this address and then says **Link copied** | It does not expire |
| **Create short link** | A button beside it that makes a short address, copies it, says **Link copied** and names its last day | 28 days, or as you set it |

The first two are long, because the link holds the selections itself. The short link is better for a printout, a phone call or
a message.

## Settings

1. Open **Settings** and the group **Configurator**, and go to **Links to a configuration**.
2. Switch on or off what you want to offer: **Selections in the address bar**, **“Copy link” button**, **“Create short link” button**.
   All three are on to begin with.
3. Under **Short links and uploaded files are kept for**, enter the number of days. It also counts for the files behind the
   long links, so it stays when short links are off.
4. **Save**.

## What happens when somebody opens a link

- They get a configuration of their own. A configuration they were working on, and their cart, stay as they are.
- Prices are today's prices for this visitor, not those of the sender.
- **The product has changed since?** Selections that no longer exist or no longer fit are left out, and a note above the
  questions names them and leads to each question. New questions start with their default answer.
- **The short link has expired?** The product opens without the selections, with a note that says so. A year after it
  expired, the link leads nowhere any more.

## Good to know

- **Uploaded files come along.** The new configuration gets its own copy of the file. Whoever has the link can see the file, so
  the link is as private as the people it is sent to.
- **Expired links are tidied up by a scheduled job.** It lets go of the configuration and the files of an expired short link.
  Without it the routine cleanup does that, less often - see
  [Schedule the recurring scripts](../getting-started/schedule-the-recurring-scripts.md#expired-short-links).
- **Files are kept for the links.** A short link keeps its files until it expires. For the long links, files are
  kept for the same number of days after nobody uses them in a cart, quote or order. After that the link still works, without the
  file, and the note names the question. A file the customer removes or replaces is gone at once, unless a short link needs it.
- **Switching a button off** does not break links that customers already have.
- **The same configuration, the same short link.** Creating it again starts its time anew.
- **Personal text.** What customers type into text questions is part of the link.
- **Configurator for signed-in customers only?** A short link leads through the sign-in and on to the configuration.
- Developers can place the buttons elsewhere, change their look and react to opened links -
  [links to a configuration](../../customization/com_configbox_configuration_links.md).

## Troubleshooting

- **"The link could not be copied."** The browser did not allow it. Browsers allow copying only on pages with `https://`.
- **"This link does not work."** A part of it is missing. Mail programs sometimes break long links; send a short one.
- **No buttons in the configurator.** Both are switched off, or your store has its own version of the configurator page that
  does not place them yet; ask your developer.
