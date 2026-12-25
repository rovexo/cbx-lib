---
sidebar_label: Choose your AI provider
sidebar_position: 2.5
description: Pick the AI provider and model for each assistant, get an API key, check it with one click, and read where each provider processes your data.
---

# Choose your AI provider and add its key

> **Audience:** store owners and shop managers · **Scope:** which AI providers your assistants can
> use, getting and checking their API keys, and the data protection notes · **Last reviewed:** 2026-12-16

**What this does:** your AI assistants run on the provider and model you choose: the chat advisor
on your configurator pages, the journal analysis and the Backend Assistant. Each one can use a
different provider. You need an account and an API key only with the providers you actually use.

## Before you start

- You need access to **Settings**.
- If your settings show one key field only, for Anthropic, your version of CBX is older than the choice
  of providers. Its assistants run on Claude; the other providers come with an update.
- Decide which provider you are comfortable sending your visitors' and your team's messages to.
  Every provider processes them under its own terms and in its own countries; see
  **Where your data goes** below. That decision is yours, so check it with
  your data protection officer.

## The providers and their models

Every model listed here passed CBX's own tests with a real key: answering visitors, making
selections, changing the cart, writing the analyses, and (for the Backend Assistant) building a
product while reading an image you attached. Models that managed only part of that are not offered.

| Provider | Models | Can be used for |
|---|---|---|
| Anthropic | Claude Sonnet 5 (recommended), Claude Opus 5, Claude Haiku 4.5 | every assistant |
| OpenAI | GPT-6.2 Sol, GPT-6.3 Astra, GPT-6.1 Terra | every assistant |
| Google Gemini | Gemini 4 Neon, Gemini 4 Carbon, Gemini 4 Hydrogen | every assistant |
| Moonshot AI (Kimi) | Kimi K3.1 Pro | every assistant |
| xAI | Grok 4.7, Grok 4.3 | chat advisor and journal analysis |
| Mistral AI | Mistral Large 4 | chat advisor and journal analysis |
| DeepSeek | DeepSeek V4 Pro, DeepSeek Flash | chat advisor and journal analysis |
| MiniMax | MiniMax M4, MiniMax M3.1 Flash | chat advisor and journal analysis |

The Backend Assistant lists only models that reliably read the screenshots and images you attach
while they work, which is why its list is shorter.

## Steps

1. **Open an account with the provider and create an API key.** Give the key a name that says
   which store it is for, and copy it right away: most providers show the full key only once.
   Most providers want a payment method before the key works; with Google, use a project that has
   billing switched on.

   | Provider | Where to create the key |
   |---|---|
   | Anthropic | platform.claude.com/settings/keys |
   | OpenAI | platform.openai.com/api-keys |
   | Google Gemini | aistudio.google.com/apikey |
   | xAI | console.x.ai |
   | Mistral AI | console.mistral.ai/api-keys |
   | DeepSeek | platform.deepseek.com/api_keys |
   | Moonshot AI (Kimi) | platform.kimi.ai |
   | MiniMax | platform.minimax.io |

   The **?** next to each key field in CBX shows the same address.

2. **Go to Settings, section AI assistants, and open the group AI providers.**

   ![The AI providers group with the OpenAI and Google Gemini key fields, each with its Check key button and data protection note](img/ai-providers-keys.webp)

3. **Paste the key into the provider's field**, for example **OpenAI API key**.

4. **Click Check key.** CBX asks the provider whether it accepts the key and shows the answer next
   to the button, for example "OpenAI accepts this key." It works before you save, too, so you can
   check a key before it replaces the stored one.

5. **Save the settings.**

6. **Choose the model for each assistant.** The pickers list every model as
   *Provider · Model*:
   - **AI Configurator Assistant → Model**: the chat advisor your visitors talk to;
   - **AI Configurator Assistant → Model for the journal analysis**: may be a different provider
     from the chat's;
   - **AI Backend Assistant → Model**.

   A model works only once its provider's key is saved.

## What happens next

From the next message on, the assistant sends its requests to the provider of the model you picked.
Each provider bills your account with them directly. CBX adds no fee per message.

## Where your data goes

The note under each key field says what the provider's terms say. As of December 2026:

| Provider | Where it processes your data |
|---|---|
| Anthropic | USA. API data is not used for training; a data processing addendum with EU standard contractual clauses is available. |
| OpenAI | USA, or the EU for projects set to the EU region (OpenAI grants this on request). Not used for training; kept 30 days for abuse monitoring. |
| Google Gemini | Any country; there is no EU-only option for this kind of key. Use a project with billing: on the free tier Google uses what it is sent to improve its products. |
| xAI | USA in practice, with no choice of region. Not used for training without permission; kept 30 days. |
| Mistral AI | EU (France): CBX uses its EU address. Switch off the use of your data for model improvement under Privacy in your Mistral admin settings. |
| DeepSeek | China. There is no EU adequacy decision for China and no data processing addendum: you need a legal basis you can document. |
| Moonshot AI (Kimi) | Through a Singapore company; the country of storage is not stated. Transfers rely on standard contractual clauses. |
| MiniMax | USA, under the EU-US Data Privacy Framework, through a Singapore company. Whether API data is used for training is not stated. |

This summary is not legal advice. Read the provider's own terms, and let your data protection
officer decide.

**A warning under the model pickers.** When the model you pick belongs to a provider that processes data outside
the EU and EEA (every provider above except Mistral AI), the settings say so under the picker. It does not stop
you: it reminds you that such a transfer needs a legal basis and that your privacy policy has to name it.

## What visitors are told

The chat window always shows a short note above the conversation:

- that the visitor is chatting with an AI assistant, not a person (the EU AI Act requires this);
- which company processes what they write - the provider of the model you picked;
- not to type personal data such as their address or payment details;
- a link to your privacy policy, when you entered its address under **Settings → Data protection → Privacy policy
  address**.

If your data protection officer wants an explicit agreement, switch on **Ask visitors to agree before the first
message** (AI Configurator Assistant settings). The note then has an **I agree** button, and nothing can be sent
before it is clicked. The browser remembers the agreement.

You can change the wording of the note through the language overrides (keys starting with `AI_NOTICE_`).

## Good to know

- **The setup assistant asks for the same things.** Its step *AI assistant* shows the model list and the
  key of the model's provider. A choice made there is the one you see in the settings.
- **Keys stay on your server.** A saved key is stored encrypted and never shown again. The field
  only shows that a key is stored and its last few characters. Click **Replace** to enter a new one,
  or **Remove** to delete it.
- **A provider you don't use needs no key.** Leave its field empty.
- **Switching provider later is just another choice in the picker.** Conversations already in the
  journal stay as they are.
- **The model list changes with CBX updates.** New models appear once they have passed the same
  tests.

## Troubleshooting

- **"… does not accept this key."** The key was revoked, mistyped, or belongs to another account.
  Copy it again from the provider's page.
- **"… could not be reached."** Your server may not make outgoing connections to the provider. Ask
  your hosting provider to allow outgoing HTTPS connections.
- **"… answered with an error (HTTP …)."** Often the account has no credit left, or the provider is
  busy. Check your balance with the provider, then try again.
- **A model is missing from a picker.** The Backend Assistant lists only models that read images
  reliably. The other pickers list every model in the table above.
