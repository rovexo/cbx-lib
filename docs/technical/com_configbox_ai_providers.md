# AI providers: one gateway, many models

> **Scope:** how the AI features reach a model of any supported provider: the model registry, the
> gateway and its four wires, the provider state round trip, the key settings and the Check key
> button, the development mock, and how a provider or model gets admitted · **Last reviewed:** 2026-12-16

Every AI feature in ConfigBox builds an **Anthropic Messages API request**:

- the configurator and catalog advisors;
- the journal analysis;
- the reconciler and outreach;
- the back-office authoring assistant;
- the [translation of the catalogue](../customization/com_configbox_catalogue_translation.md).

They hand that request to `ConfigboxAiGateway::send()`, which sends it to the provider of the chosen
model and returns an answer of the same shape. A caller never knows which provider answered.

## The registry: `ConfigboxAiModels` (`helpers/aimodels.php`)

The registry lists the **providers**. For each one it holds the endpoints (in code; admins never enter a URL), the
wire, the auth header, the settings column of its key and its console URL. It also lists the **models**:

| Field | Meaning |
|---|---|
| `uses` | which pickers may offer the model: `chat`, `analysis`, `admin`. The authoring assistant sends screenshots, so `admin` requires vision. The picker for translations offers every model that may be used for `analysis`. |
| `verified` | whether the model passed the live acceptance run (below): `true` for all of its uses, or the list of uses it passed. Unverified models are neither offered nor routed, and a provider with no verified model has its key field hidden. |
| `thinksByDefault`, `effort` | Anthropic-wire flags, as before |
| `reasoningEffort` | the effort maps to the provider's own reasoning setting |
| `minMaxTokens` | a floor for `max_tokens`, for models that always reason and would otherwise spend the whole budget thinking |
| `maxTokensField` | the name of the output limit on the Chat Completions wire |

A model choice, as stored in the settings, is:

- **a bare Claude id**: Anthropic. Stored choices from before this change keep working, and an unknown `claude-*` id passes straight through to Anthropic unchanged, as it always did.
- **`provider:model`**: everything else.

## The gateway: `ConfigboxAiGateway` (`helpers/aigateway.php`)

| Wire | Providers | What the gateway does |
|---|---|---|
| Anthropic Messages | Anthropic, and the Anthropic-compatible endpoints of DeepSeek, Moonshot (Kimi), MiniMax, Alibaba (Qwen) | Sends the request as is. It strips `cache_control` where the provider has no caching, `output_config` where the model takes no effort, and the provider state blocks. |
| Chat Completions | Mistral (EU host) | System blocks become a system message, `tool_use` becomes `tool_calls`, `tool_result` becomes `tool` messages, images become `image_url` data URIs. |
| Responses | OpenAI, xAI | Sends `instructions` and `input` items with `store: false`, and includes `reasoning.encrypted_content`. Function tools are sent non-strict. |
| Gemini `generateContent` | Google | Uses `systemInstruction` and `contents`, sends tools as `functionDeclarations` with `parametersJsonSchema`, and sets `thinkingConfig`. |

The answer always comes back as `content` / `stop_reason` / `usage`:

- `stop_reason` is one of `end_turn`, `tool_use`, `max_tokens` or `refusal`.
- A tool call whose arguments are not a JSON object makes the round fail. The gateway does not guess at the arguments.

### When a request fails

`send()` throws a `ConfigboxAiProviderException` (`helpers/aiproviderexception.php`). Its message is safe for visitors.
A caller that decides something reads `getKind()`, never the message or `getReason()`, which are words for people:

| Kind | Value | When |
|---|---|---|
| `KIND_AUTH` | `auth` | the provider refused the key: HTTP 401 or 403, at Google also 400 |
| `KIND_NO_KEY` | `no_key` | the store has no key for the provider |
| `KIND_UNREACHABLE` | `unreachable` | no connection |
| `KIND_TIMEOUT` | `timeout` | sent, but no answer in time |
| `KIND_RATE_LIMITED` | `rate_limited` | HTTP 429 |
| `KIND_BUSY` | `busy` | a fault or an overload at the provider: HTTP 500 and above. New in 4.2; these were `other` before |
| `KIND_OTHER` | `other` | anything else |

`isKeyProblem()` is true for the first two. `isOutage()` says whether the store or the provider is the reason and not
this one request; it goes by the answer, not by the kind.

The translation of the catalogue waits and goes on by itself after `unreachable`, `timeout`, `rate_limited` and `busy`;
any other failure pauses it.

### Provider state

Some providers need parts of their answer sent back unchanged on the next round: OpenAI and xAI
their reasoning items, Gemini its thought signatures, Mistral its whole message. The gateway puts
these first in the translated content, as a `provider_state` block.

The callers already echo the assistant's content into the next request, so the state comes back with
it, and the gateway replays it verbatim. Two things follow from that:

- **A caller may drop tool calls.** The admin assistant drops a call that was cut off by
  `max_tokens`. The replay then leaves out the calls whose `tool_use` the caller removed.
- **Callers must keep content blocks they don't know.** A caller that rebuilds the assistant turn
  from text and tool_use alone loses the state.

## Keys and the Check key button

Each provider has an encrypted secret column in `#__cbx_config_ai` (old name `#__configbox_config_ai`). Anthropic keeps `ai_api_key`;
migration 3.8.321 adds `ai_key_<provider>`. They are shown in Settings > AI providers, each with the
provider's data-protection note.

`chatadvisor.json` can override keys for development: `apiKey` for Anthropic, and a `keys` map for
the other providers.

**Check key** is the `keyCheck` option of the `secret` property:

- It posts the typed key, or nothing to use the stored key, to `adminconfig.checkAiKey`, which calls `ConfigboxAiGateway::checkKey()`.
- `checkKey()` sends a GET to the provider's models endpoint. 401 or 403, or the provider's `refusedKey` status-and-marker, mean the key was refused.
- Nothing is saved.

The setup assistant's step *AI assistant* shows the same fields, only the key of the chosen model's
provider, and moves the analysis with the chat's model unless another one was chosen for it:
[setup assistant](com_configbox_setup_assistant.md#the-ai-assistant-steps-provider).

## Data protection

Where each provider processes and keeps data is stated in a note under its key (`AI_DATA_NOTE_*`).
ConfigBox does not decide for the admin. The notes say what the provider's terms say, and the
decision is the store's.

## The development mock (`build/ai-mock/server.php`)

On a development host, setting the system var `ai_provider_mock` to `1` sends every provider's
traffic, including key checks, to the mock instead.

- **Requests:** the mock records each request (provider, wire, auth header, body), with empty JSON objects kept as objects.
- **Answers:** it replies with queued answers in that provider's own format, or with a default reply. `{"status":N}` in the queue fails the request.
- **Key checks:** it accepts the key `mock-valid-key`.
- **State:** `POST …?p=mock/state` with `{queue}` arms it; `GET` returns the state.

`tests/specs/api/ai-providers.spec.ts` pins the translation in both directions against it, through
`testautomation::aiGatewayProbe`, which may also reach unverified models.

## Admitting a provider or model

The mock only plays back what we assumed about a provider. A model is admitted (`verified => true`)
only after a **live run with a real key** shows it handles each use it claims:

- **chat:** multi-round tool use through the advisor's real tool list, with `stop_reason` and `usage` correct;
- **analysis:** the long structured answers of the journal analysis, within the output limit;
- **admin:** the full MCP tool list of the authoring assistant, image input, and a dropped cut-off call replayed correctly.

A provider or model that manages only part of this stays out. Z.ai (GLM) is out for that reason: its
feature matrix is not documented, its pricing is tied to the coding plan, and it has no endpoint for
checking a key.

### Where each model stands (2026-12-17)

| Model | Verified for | Notes |
|---|---|---|
| Claude Sonnet 5, Opus 5, Haiku 4.5 | all uses | |
| OpenAI GPT-6.2 Sol, GPT-6.3 Astra, GPT-6.1 Terra | all uses | |
| Google Gemini 4 Neon, Carbon, Hydrogen | all uses | |
| Kimi K3.1 Pro | all uses | |
| Grok 4.7, Grok 4.3 (xAI) | chat, analysis | |
| Mistral Large 4 | chat, analysis | |
| DeepSeek V4 Pro | chat, analysis | No image input. |
| DeepSeek Flash | chat, analysis | Reads an image on its own, but with the assistant's tool list it named a red swatch white in 1 of 3 back-office runs. |
| MiniMax M4 | chat, analysis | Same as DeepSeek Flash: in the back-office run it named a red swatch blue. |
| MiniMax M3.1 Flash | chat, analysis | |
| Mistral Small 4 | not offered | The live cart spec failed twice: it does not reliably ask before removing a line. It passed the analysis, but a model that does only part of the job is left out. |
| Qwen | not yet | No account yet. |

"All uses" means the model passed the probe, the four live advisor specs and the back-office spec
(`tests/specs/backend/assistant-live-models.spec.ts`) three times in a row: one message, with a red
swatch attached, asking for a product named after its colour, built through the assistant's full
tool list - so the image has to stay in the history across every tool round. A model that reads an
image on its own but loses it among the tools is not offered for the back office. A dropped cut-off tool call is not forced in
the live run; the mock spec pins how the gateway replays around it.

Results of a run on an overloaded machine are not evidence: the first OpenAI/Gemini chat run timed out
where the same models later passed every test on a quiet machine. Check the page time first.

The live run found one bug that the mock could not: Kimi and MiniMax refuse a no-argument tool call
echoed back as `[]`, which is what PHP makes of `{}`. Requests to every non-Anthropic Messages
endpoint now send it as an object.

How to run the live checks:

- **Probe:** `CB_AI_LIVE=1 AI_MODELS=… AI_VISION=… npx playwright test specs/api/ai-providers-live.spec.ts`
- **Real features:** the four `CB_CHAT_LIVE=1` specs, with the model set as `model` in the site's `chatadvisor.json`.
- **Back office:** `CB_AI_LIVE=1 AI_ADMIN_MODELS=… npx playwright test specs/backend/assistant-live-models.spec.ts` (sets and restores the assistant's model itself).
