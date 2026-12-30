---
sidebar_label: "AI translations"
sidebar_position: 9.5
description: "New in 4.2 - add a language and have the whole catalogue translated by AI, with the store's own AI key or by an AI agent you already pay for, check the texts in the shop itself or in a list, and show the language to customers when it is ready."
---

# Latest features: AI translations

**New in 4.2: add a language, and AI translates the catalogue into it.** Products, pages, questions, answers, product
lists, e-mails and checkout texts are translated from a language the store has. Customers see nothing of it until
somebody switches the language on, and a text a person wrote is never translated over.

> **Licence:** part of the add-on **AI agents, procurement and API** - not in the base licence. It can be tried free for
> 4 weeks. Writing translations by hand, one input per language, stays in the base licence.

← [Back to Latest features](README.md)

## At a glance

**Value:** Sell in another language without typing every product text again.

**For:** merchant (store owner, whoever looks after the texts) · developer (whose own fields are translated too) · AI
agent (as the translator).

**Problem it solves:** A configurator has a lot of short texts: every question and every answer needs a name in every
language. Copying them into a translation tool by hand is slow, and the tool does not know where each one stands.

**Key benefits:**
- One screen, **Languages**, from adding a language to showing it to customers.
- You choose who translates: CBX with your store's AI key, or your own AI agent on its subscription.
- The texts are checked where they stand, in the shop, while only you see them.
- Your own texts and your corrections stay as they are.
- **Languages** counts the texts that are new or changed since, and translates them when you say so.

**Proof points:**
- **Seven kinds of texts are ticked at first**: products, pages and questions, answers, product lists, e-mails,
  checkout texts and the texts of your own extensions. Web addresses are made from the translated titles. Legal texts are
  offered too and are **not** ticked. → [Add a language](../../admin-guide/settings/add-a-language.md)
- **The formatting stays.** The translator gets the words only; HTML tags are put back from the original, and a
  translation that lost a placeholder such as `{order_id}` is refused.
  → [What stays as it is](../../customization/com_configbox_catalogue_translation.md#7-what-stays-as-it-is)
- **The translator is told where a text stands**: its question, page and product, the other answers beside it, and what
  the store sells. → [What the translator is told](../../customization/com_configbox_catalogue_translation.md#4-what-the-translator-is-told)
- **Six MCP tools** for an agent that translates, and a key preset, `translate`, that opens just what it needs.
  → [Translating over MCP](../../technical/com_configbox_mcp_server.md#3k-translating-the-catalogue)

**What sets it apart:**
- The store does not have to pay for tokens: an agent such as Claude Code can do the work on a subscription you have.
- A store's own translatable fields take part without being registered.

**Platforms:** Joomla: built and tested · WordPress and Magento 2: ships, not tested yet. How a language gets to the
customers differs, see [Platform by platform](#platform-by-platform).

---

## Who translates, and who pays

| | Works with | You pay |
|---|---|---|
| **CBX** | the AI key of your store | your AI provider bills the tokens |
| **Your own AI agent** | your subscription, for example Claude Pro or Max | nothing on top; a long catalogue can use up the subscription's limit for a while |

You choose per language and can change over in the middle; what is translated is kept. The screen names the model CBX
uses, and **Settings → AI assistants → Translations** changes it. **Try it with a few texts** shows three of your own
texts first. **Translate it now**, the button on a single text, always uses the store's AI key.

- [Admin Guide: who translates, and what it costs](../../admin-guide/settings/add-a-language.md#who-translates-and-what-it-costs)

## Checking the texts

- **In the shop.** The shop opens in the new language, for you alone. Texts to check are outlined; a click shows the
  original beside the translation. Approve it, write over it, or have it translated again and say what should be
  different. If the same word stands elsewhere, you are asked whether to change it there too.
- **In a list.** Best for e-mails and checkout texts, which are on no product page. It starts with the texts worth a
  look: those whose meaning the AI was not sure of, and those left out because the answer was damaged.
- **Your words.** Names that stay as they are, and terms that are always translated the same way.

Approving is there to keep track. Customers see texts that nobody approved too, once the language is switched on.

- [Admin Guide: check the texts](../../admin-guide/settings/add-a-language.md#check-the-texts)

## Showing and hiding a language

**Switch the language on** lists what is ready and what is still open before you confirm. A language can be switched off
again, apart from the store's main one, and its texts are kept.

- [Admin Guide: show it to customers](../../admin-guide/settings/add-a-language.md#show-it-to-customers)

### Platform by platform

Adding a language, having it translated and checking the texts does not need the language in the website. Showing it to
customers does.

| | Joomla | WordPress | Magento 2 |
|---|---|---|---|
| **Translating and checking the texts** | works, tested | the same screens and code; not tested yet | the same screens and code; not tested yet |
| **Where the website's languages come from** | the languages installed in Joomla | CBX Languages or WPML. Without one of them the website has one language, and no other can be switched on | the languages of the store views |
| **Showing the language to customers** | **Switch the language on**; tested | the language plugin switches it on in CBX when you add the language there. With CBX Languages visitors see it once **Visible** is ticked. Together with AI translation not tested yet | **Switch the language on**, or **Settings → Store basics → Languages**; not tested yet |
| **Web addresses from the translated titles** | made | made; not tested yet | not made, Magento has its own |

## When texts change later

A translation stays until it is made again. **Languages** counts the new and the changed texts of each language, and
**Translate … texts** there has them translated. For a language your agent translates, send the agent its message again. A
translation somebody corrected is not replaced.

While CBX translates, the scheduled job `configbox:translation:run` goes on when the page is closed. It starts nothing by
itself.

- [Schedule the translation job](../../admin-guide/getting-started/schedule-the-recurring-scripts.md#translation-of-the-catalogue) ·
  [`configbox:translation:run`](../../technical/reference/cli/translation-run.md)

## For developers

Fields added to CBX's models, fields of your own models and your own translatable property types are found by themselves.
Two optional keys of a field say what it is for and which kind of text it counts as, or keep it out. Events change a
translation before it is stored, add to what the translator is told, or react when a language is switched on or off.

- [Customization: translating the catalogue](../../customization/com_configbox_catalogue_translation.md)

## Requirements and limits

- **The add-on**, and either an [AI provider's key](../../admin-guide/ai-assistant/choose-your-ai-provider.md) or an
  agent connected to the store.
- **The website needs the language too** before customers can choose it, on Joomla with a menu and a home page. What is
  tested on which platform: [Platform by platform](#platform-by-platform).
- **Without the scheduled job** CBX translates only while the page with the progress is open.
- **Not translated:** pictures, and the website around the shop (menu, header, articles).
- **Web addresses** are made on Joomla and WordPress. Magento has addresses of its own.
- **Buttons and messages** of the shop come with CBX in twenty languages. In any other language they are English.
  → [Platforms and languages](../platforms-and-languages.md#languages-currencies-and-taxes)
- **Legal texts** translated by AI are a draft. Have a lawyer check them.

---

*Next: [platforms and languages](../platforms-and-languages.md) · [the MCP server](mcp-server.md) ·
[catalog operations](catalog-operations.md) · [back to Latest features](README.md)*
