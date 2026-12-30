---
sidebar_position: 13
sidebar_label: Add a language
description: Have your whole catalogue translated into another language by AI, check the texts in a list or right in your shop, and show the language to customers when you are ready.
---

# Add a language

> **Audience:** store owners and whoever looks after the texts · **Scope:** the Languages screen, the preview in the shop, your own AI agent as translator · **Last reviewed:** 2026-12-27

**What this does** — AI translates your products, pages, questions, answers, product lists, e-mails and checkout texts
into a language you choose. Customers see nothing of it until you switch the language on. Texts you wrote yourself are
never translated over. Pictures stay as they are.

The screen needs the **AI add-on** of your licence.

## Who translates, and what it costs

You choose this when you add a language, and you can change it at any time.

| | Works with | You pay |
|---|---|---|
| **Your own AI agent** | your subscription, for example Claude Pro or Max | nothing on top. A long catalogue can use up the limit of your subscription for a while; the agent goes on later |
| **CBX** | the AI key of your store | your AI provider bills the tokens. A subscription does not pay for this |

**Translate it now**, the button on a single text, always uses your store's AI key and is billed by tokens. If your own
agent translates the language, you have a second choice there: collect the texts and let the agent do them.

The screen always names the model CBX uses. **Change the model** leads to **Settings → AI assistants → Translations**.

## Add it

1. Open **CBX → Languages** and click **Add a language**.
2. Choose the language, and which one to translate from.
3. Untick what you do not want to have translated.
4. Say whether customers are addressed formally. A sentence about your shop helps the AI to find the right words.
5. Choose who translates.
6. If CBX translates, **Try it with a few texts** shows three of your own texts first.
7. Start.

### CBX translates

You see how far it is. If the [scheduled job](../getting-started/schedule-the-recurring-scripts.md#translation-of-the-catalogue)
is set up, you can close the page. Without the job, keep it open: the work pauses when you close it, and continues when
you come back.

### Your own agent translates

1. Connect it once: copy the message on the page and send it to your agent.
2. Send it the second message. It fetches the texts, translates them and hands them in.
3. The page shows how far it is. If nothing comes any more, send the message again. The agent goes on where it stopped.

**Let CBX translate the rest** changes over in the middle. What is translated is kept.

## Check the texts

### In your shop

Click **Check it in your shop**. Your shop opens in the new language, and only you see it.

- Texts to check are outlined. Click one to see the original beside it.
- **Approve** it, or write over it and click **Save and approve**.
- **Translate again** asks what should be different. Then translate it at once, or collect it for your agent.
- If the same word stands elsewhere, you are asked whether to change it there, too.
- **Use the shop** lets clicks work as usual, so that you can choose answers or go to another page.
- **Approve this page** approves everything on it at once.

The menu and the header of your website stay in the website's language. CBX does not translate them.

### In the list

Open the language on the **Languages** screen. The list is best for e-mails and checkout texts, which are on no product
page. It starts with those **worth a look**: the AI was not sure of the meaning, or its answer was damaged and left out.

You do not have to approve everything. Approving helps you keep track; customers see texts either way.

## Your words

**Languages → Your words** holds names that stay as they are, and terms you always want translated the same way. A new
word counts for texts translated from then on. After saving you can have the texts that use another word translated again.

## Show it to customers

**Switch the language on** lists what is ready and what is still open. Your website has to have the language, too:

- **Joomla:** install the language under *System → Install → Languages*, and give it a menu and a home page.
- **WordPress:** add the language in CBX Languages (**Settings → Languages** in WordPress) or in WPML, then
  switch it on here. With CBX Languages visitors see it once you tick **Visible** there, too. WordPress without such a
  plugin has one language. See
  [Languages on WordPress](../getting-started/platform/languages-on-wordpress.md).
- **Magento 2:** give a store view the language, then switch it on here. Customers reach it through that store view.

You can switch a language off again. Its texts are kept.

## When you change a text later

The translation stays until it is made again. **Languages** counts the new and the changed texts of each language. Click
**Translate … texts** there to have them translated. For a language your agent translates, send the agent its message again.
Texts you wrote or corrected yourself are not replaced.

A product, page or product list without a translated title has the web address of your default language. When its title
is translated by CBX, by your agent or by you on the review screen, the address changes to match it, if you chose
**Web addresses** for that language. The former address leads to the new one for as long as **Old Alias Lifetime** in the
[settings](tour-the-settings-sections.md) says. An address that differs from the title in your default language is never
changed. On WordPress the address stays as it is, and on Magento the addresses are Magento's.

## Translate while you fill in a form

You need not write every language yourself. In a form, only your **default language** has to be filled in
([Settings](tour-the-settings-sections.md)). It stands first, with up to three more languages below it. The others are behind
**more languages**.

1. Write the text in your default language.
2. Click **Translate** at the field. CBX fills in the other languages and marks them **AI, not saved**.
3. Read them, and change what you like. **Undo** puts back what was there before.
4. Save the form. Nothing is stored before that.

The button is there when your licence has the AI add-on and an AI key is set up. It uses the AI key of your store, billed by
tokens, also when your own agent translates the catalogue. The model is named below the form.

A language you leave empty shows the text of your default language in the shop. **Languages** counts it as missing, so you
can have it translated later together with others.

## If something is wrong

| What you see | What to do |
|---|---|
| **Paused**, with a message about the AI provider | The provider refused the request. The message says why: the key is not accepted, or the credit is used up or the model is not available. Put it right with the provider or in the AI settings, then click **Continue** |
| A yellow note that the AI provider does not answer at the moment | The provider is overloaded or cannot be reached. You need not do anything: CBX tries again and goes on by itself |
| Texts were left out | The AI damaged their formatting or lost a placeholder three times. **Try them again**, or write them yourself |
| A button of the shop is in English | CBX does not come with that language. See the check on **Switch the language on** |
| There is no button **Translate** in a form | The AI add-on is not in your licence, no AI key is set up, or the store has only one language. Web addresses have no button: CBX makes them from the title |
| The language cannot be switched on | Your website does not have it yet. Install it there first |

## Related

- [Set up the scheduled jobs](../getting-started/schedule-the-recurring-scripts.md)
- [Tour the Settings sections](tour-the-settings-sections.md)
