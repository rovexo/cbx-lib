---
description: "Experimental: how the configurator page offers its questions, answers and cart to the assistant in the visitor's browser through WebMCP, what the server checks, and which browsers were tried."
---

# WebMCP on the configurator page (experimental)

> **Audience:** developers · **Scope:** the tools a configurator page registers with the visitor's browser, the endpoint behind them and what
> the visitor is asked · **From:** CBX 4.2, off by default · **Last reviewed:** 2026-12-29

WebMCP is a proposal of browser makers: a page tells the assistant in the browser which tools it has, and the assistant calls them instead of
reading the screen and clicking. It is a trial. Names and shapes still change, and most browsers do not have it. CBX's part is an experiment too.

It is not the [storefront MCP server](com_configbox_storefront_mcp.md). That one serves assistants outside the browser, with a connection of their
own. WebMCP works in the open page, in the visitor's own session.

## When it is on

- The add-on `ai` and the setting `webmcp_enabled` (Settings → Customers' AI Assistants). `agent_enabled` does not matter here;
  `agent_may_use_cart` decides about the cart tool.
- The view then carries `data-webmcp="1"` and the page has the template of the visitor's dialog. `configurator.js` looks for the browser's
  interface, and only where there is one it loads `configbox/webmcp`. Switched off, or in another browser: no script and no request.

**Trial tokens.** While the browsers run WebMCP as an origin trial, it works only on domains registered with the browser's maker, or where
somebody has switched it on by hand (Chrome and Edge: `--enable-features=WebMCP`). The store registers its own domain and puts the tokens into
`webmcp_trial_tokens`, one per line; the page writes them into its head. CBX registers nothing.
While the switch is on, the settings are not saved with a line that has not the form of a token; the message names the line
(`WebMcpAccess::getLinesWithoutToken()`, checked in `ConfigModel::validateData()`, so on the form, the CLI and the API alike). Whether
a token is valid for the domain, or has run out, only the browser can tell.

## The tools

| Tool | Does | Kind |
|---|---|---|
| `cbx_get_configuration` | The product, the questions asked now with their answers, whether it is complete, the price | reads |
| `cbx_list_answers` | The answers of one question, 40 at a time (`offset`), or in which form to answer | reads |
| `cbx_explain_unavailable` | Which other answers a question or an answer needs | reads |
| `cbx_preview_change` | What changes would do to the other answers and the price; stores nothing | reads |
| `cbx_choose_answer` | Chooses or, with an empty answer, clears | changes |
| `cbx_add_to_cart` | Puts the configuration into the cart and opens the cart page | consequential |

There are none for quotes, orders, payment, addresses, account data or uploads. The kind is told to the browser with the marks the
specification has for it, and every tool is marked as giving texts that are data, not instructions.

A store adds, changes or removes tools: [tools for the browser's assistant](../customization/com_configbox_custom_tools.md#the-assistant-in-the-visitors-browser-webmcp).

## A call

1. `webmcp.getTools` (form token) lists the tools for the configuration on the page; `webmcp.js` registers them.
2. The assistant calls one. The script waits for the visitor's own clicks to be stored, then posts `webmcp.callTool` with `tool`, `input` (JSON)
   and `cartPositionId`. Calls run one after the other.
3. The server answers with `answer` and `page` (what to do on the page: refresh, open the cart), or with `confirm`.
4. With `confirm` the page asks the visitor in the server's words, and calls again with the one-time key if they agree.

**The visitor is asked** before a choice that clears or replaces other answers, always before the cart, and before a store's tool that `writes`.
The key is kept in the visitor's session. It holds for this call and this text, once, for ten minutes: if the price has changed meanwhile, the
visitor is asked again. The assistant never sees the key.

**What the server checks** at every call, as for a click: the form token, that the configuration is the visitor's own (otherwise 404), the
rules, the form of a typed value, whether this customer group may see prices and use the cart, and the
rate limit `webmcp` (120 calls a minute per configuration; `rate_limit_webmcp` changes it). Prices, rules and availability come from the same
services as for the page and the store's own assistant.

**What this does not protect against.** The confirmation keeps a mistaken or misled assistant from acting through the tools. An assistant that
controls the whole browser can also click the button in the dialog, as it can click everything else on the page.

## Code

| | |
|---|---|
| `assets/javascript/webmcp.js` | Registers and removes the tools, shows the dialog, updates the page. `register()` is the only place that knows the browser's interface |
| `src/Agents/Controllers/WebMcpController.php` | The two tasks |
| `src/Agents/WebMcp/WebMcpTools.php` | Which tools there are |
| `src/Agents/WebMcp/WebMcpRunner.php` | Runs a call through the advisor's services (`RuntimeApi`, `ProductStructure`, `SelectionPreviews`, `CartEntryTools`) |
| `src/Agents/WebMcp/ShortAnswers.php` | Makes the answers short |
| `src/Agents/WebMcp/VisitorConfirmations.php` | The one-time keys |
| `src/Agents/WebMcp/WebMcpAccess.php` | The settings |
| `views/configuratorpage/tmpl/dialogs_assistant.php` | The dialog |

## Two forms of the interface

Chrome and Edge have `document.modelContext.registerTool()` with `readOnlyHint` and `consequentialHint`. The later draft of the specification
has `window.toolManager.registerTool()` with `naturalLanguageProperties` and `effectHint`. The script knows both and prefers the later one.

## What was tried

| Browser | Date | Result |
|---|---|---|
| Chrome 159, WebMCP switched on by hand | 29 December 2026 | All six tools, the dialog, a refused answer and the cart work, called through the browser's own test interface |
| Edge 159, WebMCP switched on by hand | 29 December 2026 | The same |
| The later form (`window.toolManager`) | 29 December 2026 | No browser has it yet; tried only with a stand-in |
| A trial token | | Not tried: that needs a registered domain |
| ChatGPT for Mac 26.727, its own browser (Chromium 150) | 29 December 2026 | **Does not use the tools:** this browser has no WebMCP, so the page offered none. Asked to configure the demo workbench, ChatGPT did it correctly by clicking |

**No real assistant has used these tools yet.** What works is the page's side of it.

Automatic tests: `tests/php/unit/Agents/WebMcp`, and the story E18 with a stand-in for the browser's interface (the browser that runs the stories has
no WebMCP).
