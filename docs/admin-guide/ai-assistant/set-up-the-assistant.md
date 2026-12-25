---
sidebar_label: Set up the assistant
sidebar_position: 3
description: Every setting in the AI Configurator Assistant group, from the API key to house rules, permissions and the journal.
---

# Set up the assistant

> **Audience:** store owners and shop managers · **Scope:** the settings that switch the
> assistant on and shape its behaviour · **Last reviewed:** 2026-12-16

All settings live in **Settings → AI Configurator Assistant**. The assistant appears on your
configurator pages as soon as the key of the chosen model's provider is saved and the feature is
enabled; no other setup is required.

## The API key

The assistant runs on the AI provider of the model you choose. Paste that provider's API key under
**Settings → AI providers** and click **Check key** to confirm it works. Keys for eight providers
are available there, among them Anthropic (Claude), OpenAI, Google Gemini and Mistral AI. The key stays on your server and is only used for the
assistant's own calls. The provider bills you per message, typically single-digit cents per
visitor message, depending on the model. [Choose your AI provider](choose-your-ai-provider.md)
explains where to get each key and where each provider processes your data.

## Choosing the models

Two model choices, two different jobs. Each picker lists the models as *Provider · Model*, and the
two may use different providers:

- **Model**: answers visitors live. Latency and cost matter most here. Claude Sonnet is the
  recommended balance; Claude Haiku is the fastest and cheapest; Claude Opus is the most capable
  and most expensive. The other providers' models are listed alongside.
- **Model for the journal analysis**: writes the per-conversation reviews and maintains the
  recommendations. These run rarely and their quality decides what your team works on, so a bigger
  model than the chat one usually pays off.

## Persona, greeting, house rules

- **Persona** sets the assistant's stance: a neutral **advisor**, a **sales agent** that moves
  towards completing the purchase, or a precise technical **consultant**.
- **Greeting** is the first message in the panel. Leave it empty for the default.
- **House rules** are your own standing instructions, one per line — shop-specific facts, what to
  emphasise, what never to promise. They outrank the built-in guidance, so this is where you put
  things like "we deliver to Austria and Germany only" or "never promise a delivery date".

## Permissions

Four switches decide how far the assistant may go. All four are on by default, and each one only
ever lets the assistant do something the visitor could already do themselves on the page.

- **Assistant may add the configuration to the cart** — with this off, it advises and selects,
  but the visitor completes the purchase themselves.
- **Assistant may navigate the configurator** — lets it switch pages and point at questions. With
  this off it can only talk.
- **Assistant may change the cart** — lets it change a line item's quantity, remove it, copy it, or
  reopen it for editing when the visitor asks — the same things the buttons on the cart page do. It
  always asks before removing anything, and it can never touch a cart that has become an order.
- **Assistant may help in the checkout** — shows it in the checkout and on the quote request. It fills in the choice
  "I'm buying as", the contact details, the addresses and the payment method from what the visitor writes, and says what is still missing. It sends
  a quote request after the visitor said yes. **Accepting the terms and placing the order always stay with the visitor.**
  What visitors write there goes to your AI provider like any other message, but is not kept in the journal. Saved
  addresses go there by name and city only. Mention it in your privacy policy, or switch it off.

**May change the cart** is its own switch on purpose: agreeing that the assistant may complete a purchase is
not the same as agreeing that it may empty the basket. Reopening and copying a line also need
**may navigate the configurator**, because both hand the visitor back to the configurator to finish
the job — with that off, the assistant tells them to use the cart's own buttons instead.

## Spend control

**Messages per visitor per hour** caps how many messages one visitor can send. It is a lid on
API spend, not a security feature.

## The journal settings

- **Keep the diagnostic journal** — records every conversation for the
  [journal](read-the-conversation-journal.md). Visitors' words are stored verbatim, so mind your
  privacy policy.
- **Journal retention days** — conversations older than this are deleted by the scheduled
  script. Retention is a promise about visitor data; the deletion only happens when
  [the script actually runs](../getting-started/schedule-the-recurring-scripts.md).
- **Analyze conversations automatically** — lets the scheduled script write a lessons-learned
  review for each conversation once it has gone quiet. You can always analyze single
  conversations by hand from their journal page instead.
- **Also write the journal to a log file** — a plain-text mirror for developers; normally off.

## Feeding the assistant knowledge

The settings above shape behaviour — but what makes the assistant *good* is product content:

1. Write real **descriptions** on products, questions and answers.
2. Fill the **detail panes** with specifications, delivery terms and warranty conditions — the
   assistant quotes them when visitors ask.
3. Watch the [wishlist](work-the-wishlist.md): every `content` item there is a visitor question
   your data could not answer, named concretely enough to fix.
