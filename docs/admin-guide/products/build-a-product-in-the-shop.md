---
sidebar_label: Build a product in the shop
sidebar_position: 9.5
description: Describe a product to the assistant right in your shop, watch the page grow, try it like a customer, and release it when it is ready.
---

# Build a product in the shop

> **Audience:** store owners and shop managers · **Scope:** building and changing products with the assistant on the shop's own pages · **Last reviewed:** 2026-12-22

> **Available from CBX 4.1.0.** CBX 4.0.x does not have it.

**What this does** — You open your shop with the assistant beside it. You say what you want, the assistant builds it, and
the page shows it at once. Everything it adds is **hidden from your visitors** until you release it.

## What you need

- The add-on **AI agents, procurement and API**. See [Your licence and add-ons](../settings/your-licence-and-add-ons.md).
- Somebody to build with, one of the two:
  - [your own Claude app](../ai-assistant/work-from-your-own-claude-app.md), on your own subscription, without a key, or
  - the **AI Backend Assistant**, switched on, with your own key from Anthropic, OpenAI, Google Gemini or Moonshot AI (Kimi).
    See [Run your store with the AI Backend Assistant](../ai-assistant/run-your-store-with-the-backend-assistant.md).
- An account that may use the back office's CBX screens.

**AI Assistant > Product builder assistant** checks all of it and says what is missing.

## Open the builder

**From your own Claude app:** keep the back office open next to Claude and write *"Take me to the product builder"*, or name the
product you want to work on. The tab changes to the shop, with the builder open.

**Yourself:**

1. In the back office, open the assistant.
2. Click **Open the builder**. The shop opens in a new tab. If you were editing a product, you land on that product.

The link works once. The builder stays open in that browser for up to 12 hours, or until you close it with the **X** at the top.

![The shop with the builder open: the new product on the left, the assistant on the right](img/builder-open.webp)

## Build

Write what you want: *"Build a planter box out of larch: 80, 120 and 160 cm, with an optional trellis for 60 euros."* The
assistant looks at your similar products first and follows how they are made. New questions carry the tag **New**.

- **Try it** — the page works like the live product: choose answers, see the price, go through the pages.
- **Point at it** — click a question, an answer, a product or the page's title to say which one you mean. Then ask the assistant, open it in
  the back office, move it up or delete it.
- **View as a visitor** — opens a new tab with the shop as visitors will see it after the release, without the builder. Reload that tab to see later
  changes. **Back to building** brings the builder into it.

![A question picked with Point at it, with its buttons below](img/builder-point-at-it.webp)

What is hidden cannot be put into the cart, not even by you.

## Choose the page layout

Ask *"Which page layout suits this product? Show it to me."* The assistant recommends one, says why, and sets it, so that you see it on
the page. You can also ask for single things: *"Hide the overview on phones"*, *"Put the questions on the left"*, *"Show these
answers one per row"*. The choices are the same as under **Configurator page layout** in the product and **How the answers are
laid out** in the question.

## Change a product that is already public

You have two ways, and the assistant asks which one you want:

- **Directly** — visitors see each change at once. A backup is made first.
- **In a working copy** — click **Work on a copy**. You change a hidden copy in peace while visitors keep seeing the
  product as it is. **Release…** then puts your changes into the product. It stays the same product: its address, and
  the carts, quotes and orders that contain it, keep working. **Discard** throws the copy away.

While there is a working copy, the product itself cannot be changed in the builder; **Open the working copy** leads there.
Changes made to the product in the back office meanwhile are lost with the release. The dialog warns you.

You can also start from a file: when you [import a product package](move-products-between-sites.md), tick **Keep them hidden until I
release them in the builder**, then click **Open the builder**. You can give the assistant a package in the shop too.

## Add pictures and files

Click the paperclip, paste a picture, or drop files on the assistant, up to five per message. Then say what they are for:
*"Use these for the three colours"*, *"This is the product picture"*, *"Put the film in the gallery"*. The assistant sees
pictures and matches them to the answers; name your files clearly where the pictures look alike.

- Every field keeps its own limits for file type and size, the same as in the back office. The assistant tells you when a
  file does not fit.
- Answers show a picture to click when the question's type is **Images**. The assistant changes the type if needed.
- SVG files are added in the back office only.

## When you want something no setting offers

Ask anyway: *"Can this question look like a colour wheel?"* The assistant says what the settings can do. For the rest, a web
developer or an AI coding agent can customize CBX. The assistant links the right pages of the
[customization documentation](https://docs.cbx-configurator.com/docs/customization/) and writes a brief you can hand over.

## Release

Only this button makes things public. The assistant cannot do it.

1. Click **Release…**.
2. Read what was checked: whether it can be bought, whether it has a price, and whether translations are missing. For a
   working copy you also see what changes. If your store has rules of its own for products, the dialog says which of them
   are not met; you can still click **Release anyway**.
3. For a new product, tick the product lists it should appear in.
4. Click **Release now**.

![The release dialog with its checks and the product lists](img/builder-release.webp)

## Good to know

- **Without a working copy, changes to something visitors already see take effect at once.** Only what the assistant *adds*
  stays hidden.
- Everybody with access to the CBX back office can use the builder.
- A product or question you switched off yourself stays off, in the builder and after a release.
- On a phone the assistant is at the bottom of the screen. *Point at it* needs a wider screen.
