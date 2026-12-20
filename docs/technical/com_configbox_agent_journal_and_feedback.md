# The agent journal and the feedback gate

> **Audience:** developers of CBX and of its platform ports · **Since:** 3.8.62 ·
> **Code:** `helpers/agentjournal.php` (`ConfigboxAgentJournalHelper`) ·
> **Related:** [storefront MCP](com_configbox_storefront_mcp.md), [agent activity log](com_configbox_agent_activity_log.md),
> [chat advisor](com_configbox_chat_advisor.md) (journal, analysis, relay),
> [agent access and order approval](com_configbox_agent_access_and_order_approval.md)

A customer's own AI assistant shops through the storefront MCP tools (`cbx_shop_*`). Two things are
built on top of that:

1. **The agent journal** — what goes wrong for those assistants (refusals, failures, going in
   circles, problems they report, the feedback they give) is collected per connection and day,
   analysed by the same sweep that reviews the visitors' conversations, turned into the same
   recommendations, sent to the Insights Hub by the same relay, and shown in the same back-office
   screens behind one switch: **Humans / Agents / Both**.
2. **The feedback gate** — before a configuration goes into the cart or a quote, the assistant has
   to say how configuring went.

The **agent activity log** stays what it is: the complete, per-call record a customer and the store
read ("what did it do"). The journal is the narrower, analysable view ("what went wrong, and what
did it say about it"), and it links to the log instead of repeating it.

## 1. Settings

Both live in the storefront MCP settings (side table `#__configbox_config_storefront_mcp`, form
Settings → Customers' AI Assistants (Agentic Storefront), next to "what is recorded of what assistants do").

| Property | Default | Label |
|---|---|---|
| `agent_feedback_required` | `1` | Ask AI agents for feedback before they add to the cart or a quote |
| `agent_journal_enabled` | `1` | Keep a journal of what goes wrong for AI agents |

Read through `ConfigboxAgentJournalHelper::isFeedbackRequired()` / `isEnabled()`. CLI:
`configbox:config:set agent_feedback_required 0`.

## 2. The feedback gate

### The argument

`feedback` is an argument of `cbx_shop_add_to_cart` and of `cbx_shop_request_quote`
(`ConfigboxAgentJournalHelper::getFeedbackSchema()`):

| Field | Type | |
|---|---|---|
| `ease` | integer 1–5, required | How easy it was to get here with the tools (1 = a struggle, 5 = straightforward). |
| `foundWhatWasNeeded` | `yes` \| `partly` \| `no`, required | Did the product have what the person asked for. |
| `problems` | string ≤ 2000 | What got in the way. **Required when `ease` is 3 or lower**; may be empty for 4 and 5. |
| `missing` | string ≤ 2000, optional | What the person wanted and could not get. |
| `confidence` | integer 1–5, required | How sure the assistant is that this is what the person asked for. |

```json
"feedback": {"ease": 4, "foundWhatWasNeeded": "yes", "problems": "", "missing": "", "confidence": 5}
```

A JSON string holding that object is accepted too (some clients serialise nested arguments).

### When it is asked

- `cbx_shop_add_to_cart` — always, while the setting is on. The schema lists `feedback` under
  `required`; with the setting off it is an ordinary optional property.
- `cbx_shop_request_quote` — only for cart lines that have no feedback yet
  (`getPositionsOwingFeedback()`): lines the customer put in the cart in the shop themselves, or
  lines added while the setting was off. A cart whose lines all went through `add_to_cart` with
  feedback needs none. Where the host owns the cart (Magento) there is no `add_to_cart` and a quote is
  made of one configuration: there it is asked for that configuration. What feedback cannot cure is
  refused before it is asked for: a customer who may not request quotes, a customer or an address that
  is not theirs (`ConfigboxStorefrontCommerceHelper::checkQuoteRequest()`).
- **Not** by the composed tools (`cbx_shop_reorder`, `cbx_shop_revise_quote`,
  `cbx_shop_configure_from_code`, `cbx_shop_apply_selections`) where they add to the cart on their
  own: they rebuild something that existed, there is no configuring to report on. They run
  inside `withoutFeedbackGate()`, and the lines they create are marked (`agent_rebuilt` event) so a
  later `request_quote` does not ask for them either.
- **Not** by `cbx_shop_accept_quote` / `cbx_shop_place_order`: the lines were rated when they went in.

### The refusal

Without `feedback`, or with one that does not validate, **nothing is done** and the tool answers
`isError: true` with a text that says so, shows the object to send and explains every field. An
invalid object lists each thing that is wrong. The generic "needs the argument" check of the tool
registry skips `feedback` so this refusal is the one the assistant reads.

### What is stored

`storeFeedback()` writes, for an accepted feedback:

- an **agent activity log** entry, tool `agent_feedback`, kind `feedback`, level 2 (changes), with the
  product as subject and the rating as status — "Gave feedback on configuring Sign plate: ease 4 of 5,
  found what was needed";
- with the journal on: an `agent_feedback` **event** on the session (the whole object as JSON in
  `payload`, `problems`/`missing` as text in `detail`) and one marker per cart position
  (`selection` = the position id), which is what `getPositionsOwingFeedback()` reads.

With the journal off the feedback is still validated and logged in the activity log (as the rating
line), but its texts are kept nowhere else, and `request_quote` does not gate (there is no marker
to read).

Nothing about the cart, the price or the order depends on what the feedback says.

## 3. The agent journal

### Storage — the conversation journal's tables, persona `agent`

No new tables. A session is a row in `#__configbox_chat_conversations` with `persona = 'agent'`;
its events are rows in `#__configbox_chat_events`; findings attach to
`#__configbox_chat_recommendations` through `#__configbox_chat_recommendation_evidence`. Migration
3.8.62 adds:

| Table | Columns |
|---|---|
| conversations | `connection_key`, `connection_name`, `session_day`, `actor_name`, `actor_company`, `last_call_hash`, `repeat_run`; keys `agent_session`, `persona` |
| recommendation evidence | `source` (`human` \| `agent`, default `human`) |
| recommendations | `source` (`human` \| `agent` \| `both`, default `human`), key |

Migration **3.8.63** adds `finding_count` to conversations (what the store's checks noticed, see
below) and, on `#__configbox_carts`, `cbx_closed_at` / `cbx_closed_doc_type` / `cbx_closed_doc_id`:
a cart remembers that it became a quote or an order (`Commerce2FreezeService::freeze()` writes it
when it freezes a whole cart; `getCartClosure()` reads it).

**One session = one connection × one UTC day** (`getSession()`), reference `AGNT-<time>-<4 hex>`.

### What is collected

`ConfigboxMcpHelper::callTool()` calls `noteCall()` after every `cbx_shop_*` call of a bound
storefront connection:

| Counter (column) | Counts |
|---|---|
| `turn_count` | calls |
| `selection_count` | accepted selections |
| `refusal_count` / `error_count` | calls the store refused / that failed |
| `stuck_count` | dead ends: the same call with the same arguments a third time in a row (`REPEAT_THRESHOLD`) |
| `wish_count` | reports (see below) |
| `added_to_cart`, `product_id` | whether something reached the cart; the last product |

**A session is a full record** (since 3.8.63). Every call is a turn of the session
(`#__configbox_chat_turns`, surface `mcp`) with one `agent_call` event:

| Part | Holds |
|---|---|
| turn `visitor_message` / `reply` | the tool with its arguments / the answer's summary, or the refusal's text |
| event `tool_name`, `outcome`, `detail` | the tool, `ok` \| `refused` \| `error`, the refusal's or failure's text |
| event `payload` | `step` (the call's number in the session), `args`, `answer`, `logId` (the activity log's row, 0 when its level kept none) |

Arguments are kept the way the activity log keeps them (`ConfigboxAgentLogHelper::trimForDetail()`:
secrets and personal data withheld, long texts cut). The answer is **not** the whole JSON:
`summariseAnswer()` keeps ids and numbers (cart, cart line, quote, order), status, prices and totals,
open questions, and for every list its count and the first items' ids and titles; it leaves out
names, addresses, notes, descriptions and what an answer repeats per question. That summary is also
what the checks see of earlier calls.

On the same turn, as before: `agent_failure` (a refused or failed call the activity log did not
record), `agent_repeat` (a dead end), and — new — `agent_finding`. Turns of their own:
`agent_feedback`, `agent_report`; bookkeeping: `agent_rebuilt`. `getSteps()` reads them in order; a
session from before 3.8.63 has no `agent_call` events and shows the activity log's rows instead.

### The store's own checks

`ConfigboxAgentCheckHelper` (`helpers/agentchecks.php`) runs on every call, after it is noted:
assertions over the answer, the calls before it and the store's data. No model, no cost, and a check
never changes an answer or throws to the caller.

**A registry, one class per check.** Every file in `helpers/agentchecks/` holds one class
`ConfigboxAgentCheck<FileName>` extending `ConfigboxAgentCheck` (`getKind()`, `getSeverity()`,
`getTitle()`, `check(ConfigboxAgentCheckContext $call)`); a new check is a new file. The context gives
the call (`tool`, `args`, `result`, `outcome`, `reason`, `step`), the session's earlier calls
(`getHistory()`, `findLast()`), and the store's data (`getCartIdOfPosition()`, `getCartClosure()`,
`wasClosedByThisCall()`, `getCurrentCartId()`, `getUnknownArguments()`).

| Check (id) | Kind | Severity | Notices |
|---|---|---|---|
| `closed-cart-write` | state | high | a change went into a cart that had already become a quote or an order |
| `added-line-missing` | state | high | `get_cart` does not show the line the agent added last, and nothing moved it since |
| `totals-mismatch` | state | medium | net plus tax is not gross; the lines of a cart, quote or order do not sum to its total |
| `quote-drift` | state | medium | a quote or order shows another total or line count than when it was made or last read |
| `missing-promised-field` | contract | low (medium for `selectionFormat`) | a question without `selectionFormat`, an answer without a title, a product without description or `url`, an empty SKU, a description that stops mid-sentence, a configurable product priced 0.00 with nothing saying why (a product that says `priceDependsOnConfiguration` or carries no figure is fine) - one finding per kind of gap, naming every product that has it |
| `refusal-without-next-step` | contract | low | a refusal that names no tool to use and no value that would be accepted |
| `ignored-arguments` | contract | low | the agent passed an argument the tool does not know |
| `foreign-cart-line` | flow | medium | the agent worked on a line of an older, still open cart instead of the current one |
| `product-ping-pong` | flow | low | the agent went back and forth between two products (A, B, A, B) |
| `long-session-no-cart` | flow | low | 40 calls and nothing in the cart or a quote |

The same call repeated is the existing dead end (`agent_repeat`, `stuck_count`), not a check.

**A finding** is an `agent_finding` event on the call's turn: `category` = kind (`state`: what the
store answered does not add up; `contract`: an answer lacks what it promises; `flow`: the agent
seemed lost), `outcome` = severity, `detail` = one plain sentence or two, `payload` = `check` and
`steps` (the earlier call involved, if any, and this one). `finding_count` on the session counts
them. **One cause is one finding:** a check gives a finding a `key`, and the same key noticed
again joins the first finding - its step is added to `steps`, and the sentence ends with "The same
happened again in steps 11 (set_selection), 12 (add_to_cart)." Five changes to one closed cart are
one fault on the page and in the review, not five; `finding_count` counts causes.

Checks are pinned in isolation through test automation (`runAgentChecks` →
`ConfigboxAgentCheckHelper::runIsolated()`): a made-up call, a made-up history and made-up facts
about carts, nothing stored — so a check stays tested when the store no longer produces the fault.
`getAgentSessionTranscript` returns a session as its review reads it, without calling a model.

### `cbx_shop_report_problem`

A tool every bound connection has (scope `storefront:read`); with the journal off it is refused with a sentence that says so:

| Argument | |
|---|---|
| `kind` | `problem` \| `bug` \| `missing_feature` \| `praise`, required |
| `trying_to` | required — what the assistant was doing for the person |
| `what_happened` | required — what happened instead |
| `expected`, `tool`, `product_id`, `cart_position_id`, `question_id` | optional |

Answers `{recorded: true, reference: "AGNT-…"}`. The server instructions tell the assistant to use
it when something goes wrong and to carry on. In the back office reports appear in the session view
and in the demand ledger of the Recommendations screen (missing_feature → feature request, bug → bug
report, problem → friction).

### Analysis

The same sweep, key and lid as the conversation reviews
(`ConfigboxChatAdvisorHelper::analyzeIdleConversations($idle, $max, $trigger, $source)`):

- an agent session is **due** once it is idle and has something to review — a refusal, failure,
  dead end, report, feedback, something put into the cart, or a **finding of the store's checks**;
  sessions with findings are reviewed first, whatever the agent said about them
  (`ORDER BY (finding_count > 0) DESC`). A session that only read stays unreviewed;
- `analyzeAgentSession()` sends the session as a record (`buildTranscript()`): every call as
  `#step time tool {arguments} -> OK {summary}` or `-> REFUSED "…"`, the checks' findings under the
  call they were noticed on (`^ STORE CHECK [severity / kind]: …`), dead ends, feedback and reports.
  One answer is cut at 700 characters and a session at 220 lines (the beginning and the end are
  kept), so a review stays one modest call;
- the system prompt (`buildAnalysisSystemPrompt()`) tells the reviewer to read the record like a
  tester and to look explicitly for: state that does not add up between consecutive answers,
  functionality the agent needed but lacked, misleading tool descriptions or answers, dead ends, and
  catalogue and data flaws. Every store check is a fact it must cover and explain in plain words;
  bugs and gaps of the tools go under `vendor`, which is what the relay sends on. Satisfaction is
  still judged from the agent's own words only — and the note says so when the agent was content
  about something that went wrong;
- the reconciler attaches findings with `source = agent` on the evidence and recomputes the
  recommendation's source (`refreshRecommendationSource()`): `human`, `agent`, or `both` once both
  kinds of evidence back it. A change of source bumps `updated_at`, so an already relayed
  recommendation is sent again.

Picking the source: CLI `configbox:chatadvisor:analyze --source=both|human|agent` (exit code 2 for
another value), MCP `cbx_analyze_conversations` with `source`. Default `both`. Without the store's
AI key nothing is analysed; with the advisor switched off only agent sessions are
(`resolveAnalysisSource()`).

### Relay

`ConfigboxChatVendorRelayHelper::buildRecord()` sends `source` on each recommendation
(`human` \| `agent` \| `both`) and on each evidence entry (`human` \| `agent`); an agent entry's
`conversationRef` is the session reference (`AGNT-…`). Nothing else about the relay changed —
consent (`ai_vendor_relay`), endpoint, identity and cadence are those of the chat advisor.

### Back office

No new menu entry. `renderSourceSwitch()` puts **Humans / Agents / Both** (default Both, URL
parameter `filter_source`) on:

- **Conversation Journal** — filters the list and its counts; agent sessions carry the badge
  "AI agent" with the assistant's name, the person and the company, a chip "findings" with the
  number the checks noticed, and the filter "Check findings". Opening one shows the session view
  (`views/adminchatconversation/tmpl/agent.php`): signals, who it acted for, the review's lessons,
  "What your store's own checks noticed" (the worst first, each linked to the requests it is about),
  then "What happened" like a conversation — each request with the tool, what the assistant asked
  and what the store answered in a line of facts, the data behind it folded away — with the checks,
  feedback and reports between them, and a link to that connection's day in Agent activity.
- **Recommendations** — filters the list, the counts per group, the figures band, the assistant's
  scorecard and the demand ledger; a card carries the badge "AI agent" or "Humans and AI agents", and
  its evidence is captioned "An AI agent said".

Retention follows the journal's (`ai_journal_retention_days`).

### The journal's filters: explained and applied in place

- **Info icons.** Each of the 11 signal pills (`$flagFilters` in
  `views/adminchatconversations/tmpl/default.php`: with errors, wishes, unfulfilled, refusals, did not
  stick, check findings, ignored a cue, made selections, reached cart, unhappy visitor, unanalyzed)
  sits in a `.cadv-filter-pill-wrap` with a tooltip icon **beside** its `<label>`, never inside it,
  so clicking or pressing Enter / Space on the icon cannot toggle the checkbox. The trigger carries a
  visually hidden name ("What With wishes means"). The texts follow the model's WHERE conditions
  (`buildJournalWheres()`) and the counters' writers in `chatadvisor.php` / `agentjournal.php`. The
  source switch (optional `$helpHtml` of `renderSourceSwitch()`, passed only by the journal) and
  Last activity (optional `help` option of `ConfigboxPeriodPickerHelper::render()`) have one too;
  `ConfigboxViewAdminchatconversations::getHelpIcon()` builds all of them.
- **In place.** `adminChatConversation.loadJournal()` (`assets/javascript/adminChatConversation.js`)
  requests the same address through `server.fetchHtml('adminchatconversations', 'display', …)`, takes
  the `.view-adminchatconversations` element out of the answer, swaps it in and triggers
  `cbViewInjected` - the mechanism of `kenedo.sendListRefresh()`. The server renders the whole view,
  so filter row, stat cards, table and pagination come from the one template; nothing is rendered in
  JS. Intercepted: the pills and the product (change), search (submit), period picker, page size,
  source switch, Clear all filters and page links (modifier clicks are left alone). The address after
  a swap is the server's `data-cadv-list-url` (`getListUrl()`), pushed with `{cadvJournal: true}`;
  a popstate on such a state reloads in place. The last request wins (a sequence counter). While
  loading, the view gets `.cadv-loading` and `aria-busy`, the results dim under a spinner, and focus
  returns to the equivalent control afterwards. Bindings on elements that are swapped (the period
  picker) live in `initJournalList()`. Without JS the GET form and links work as before; an XHR
  failure falls back to a page load.

## 4. What else changed for assistants

Found by running the journey as an agent (see the diary entry of 2026-12-12):

- every question carries `selectionFormat` — what to send, in words; values an assistant gets
  wrong that a browser never sends are refused with what is accepted (a word for a number, a file
  name for an upload - which takes the address of the file, `{"url": "https://…"}`, see
  `com_configbox_storefront_mcp.md`, "A file upload question takes the address of the file" - a list for a checkbox, an unknown answer id with the list of answers);
- an incomplete configuration names the open questions; a partner's quote without a customer names
  the customer tools;
- `cbx_shop_get_cart` lists configurations that are out of the cart under `inProgress`;
  `cbx_shop_edit_cart_line` / `cbx_shop_copy_cart_line` say so in a `note`;
- `cbx_shop_revise_quote(quote_id)` puts a quote's lines back into the cart to change them;
- `cbx_shop_list_quotes` / `cbx_shop_list_orders` page (`limit`, `offset`; `total`, `returned`,
  `nextOffset`);
- arguments a tool does not know are named in `ignoredArguments`;
- `cbx_shop_*` answers are compact JSON.

## 5. Ports

Everything above is component code and travels with it. A platform port has to:

1. run migrations **3.8.62** and **3.8.63**;
2. give its `chatadvisor:analyze` command the `--source` option (the Joomla command is
   `administrator/components/com_configbox/src/Console/ChatAdvisorAnalyzeCommand.php`; pass it as the
   fourth argument of `analyzeIdleConversations()`, exit 2 on an unknown value);
3. send `feedback` wherever its own tests or fixtures call `cbx_shop_add_to_cart`, and expect
   `cbx_shop_revise_quote` and `cbx_shop_report_problem` among the storefront tools where it pins
   them (3.8.62 made the count 40; later releases added more - take the current figure from
   `ConfigboxAgentPermission`'s tool map, which lists every storefront tool);
4. where the host owns the cart (`ownsCart`), nothing: the gate sits in front of the tools the host
   takes away anyway.

## 6. Tests

`tests/specs/api/agent-shopping-journey.spec.ts` (AGJ-01…07: the journey as a partner employee and
as a direct customer, the gate, the report tool, the collected session, the setting off) and
`tests/specs/backend/agent-journal-switch.spec.ts` (BE-AGJ-01…05: the switch on both screens, the
session view, the full record with a finding, the relay envelope's `source`, `--source`) and
`tests/specs/api/agent-journal-checks.spec.ts` (AJC-01…10: the registry and every check on its own).
`tests/specs/api/agent-quoted-cart.spec.ts` (AQC-01…05) pins that a cart which became a quote is
closed for the tools - the fault `closed-cart-write` was written for, which the store no longer
produces and the check therefore only sees in isolation (AJC-02).
`tests/specs/backend/chat-journal-filters-inplace.spec.ts` (AI-JOURNAL-04, AI-JOURNAL-05) pins the
info icons and the in-place filtering of the journal.
