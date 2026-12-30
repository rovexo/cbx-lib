# Agent activity log

What AI agents did in the store, written down once: every tool call over MCP becomes one row with a
plain sentence, who it acted for, through which connection, and how it ended. The back office reads
all of it under **Agent activity**; a customer reads their own part in their account. For the
admin's view see the guide's `admin-guide/ai-assistant/see-what-assistants-did.md`. Source
references are point-in-time (component **3.8.55**, categories 3.8.70+); verify against the code.

## The pieces

| Piece | Where | Does |
|---|---|---|
| The table | `#__cbx_agent_log` (old name `#__configbox_agent_log`), migration `helpers/updates/3.8.55.php` | One row per recorded call. Replaces `#__configbox_api_token_activity` (3.8.20), whose rows the migration carries over before dropping it. |
| The helper | `helpers/agentlog.php` — `ConfigboxAgentLogHelper` | The tool map, recording, the sentences, reading with filters, pruning, rendering the list. |
| The recording point | `ConfigboxMcpHelper::callTool()` in `helpers/mcp.php` | The one place every MCP tool call passes (HTTP and stdio, storefront and back office). Calls `beforeCall()` and, after the tool ran or threw, `recordCall()`. |
| Back office screen | `src/Agents/Controllers/AgentActivityController.php`, `views/agentactivity/` | The list with its filters; task `entries` answers the list again as JSON. |
| The customer's list | `src/Agents/Controllers/AccountAgentActivityController.php`, `views/accountagentactivity/` | The same list narrowed to the signed-in customer. A block: `ConfigboxViewAccountagentactivity::getPanelHtml()`. |
| Shared list markup | `views/agentactivity/tmpl/entries.php` | The entries grouped by day, for both audiences. |
| The menus of checkboxes | `ConfigboxAgentLogHelper::renderShowMenu()`, `renderAgentsMenu()`, `renderNotableSwitch()`; the dropdown markup is `views/agentactivity/tmpl/checkmenu.php` (included by `renderCheckMenu()`) | "Show" (the categories), "Agents" (the connections) and "Notable only", for both audiences. A Bootstrap 5 dropdown from the component's own AMD copy - deliberately without `data-bs-toggle`, so a Bootstrap the host page brings does not toggle it a second time. |
| Look and behaviour | `assets/css/agent-activity.css`, `assets/javascript/agentActivity.js` (`configbox/agentActivity`) | One stylesheet and one script module for both screens. |
| Settings | `src/Store/Models/ConfigModel.php` — `agent_log_level`, `agent_activity_retention_days`, `agent_log_detail_retention_days` (table `#__cbx_config_storefront_mcp` (old name `#__configbox_config_storefront_mcp`)) | What is recorded, and for how long. |
| Pruning | `ConfigboxAgentLogHelper::prune()`, called by `ConfigboxModelCleanup` and by `configbox:agentlog:prune` (`ConfigboxCliHelper::pruneAgentLog()`) | Removes what is past its retention. |

## Levels - what is recorded

| Level | What it is | Examples |
|---|---|---|
| 1 | What binds somebody or cannot be taken back | request a quote, accept a quote, place an order, decide an approval, ask for a company account, save a customer, delete a record, run the database updates, a customer turning a connection off |
| 2 | What changes something without binding anybody | start a configuration, add to / remove from the cart, change a quantity, save an address, create or change a record in the back office |
| 3 | Each single step and every look-up | a single selection, a preview, reading the cart, searching the catalogue, product details, reading a record |

The setting `agent_log_level` (default **2**) decides what is **recorded**: a call whose level is
above it leaves no row. Its choices name what they record ("Orders, quotes, approvals, account
requests and deletions only" / "Also cart changes, configurations started and other changes" /
"Everything, also each configurator selection and every look-up"). A refused or failed call has the
level of its tool. (The constant is still `LEVEL_COMMITMENTS`; the word is gone from every screen.)

## Categories - what is shown

The screens do not filter by level. Each tool has a `category` in the map, and the reader ticks
categories in the **Show** menu (`getCategoryLabels()`, grouped by `getCategoryGroups()`):

| Group | Categories |
|---|---|
| Buying | `orders` (quotes, orders, approvals, order status), `documents` (looking at them), `cart` (cart changes), `viewing` (looking at the cart, saved carts, comparing configurations) |
| Configuring | `configurations` (start, from a code, reopen a cart line), `selections` (each answer, preview, explanation, reading the configuration, a file given by URL) |
| Looking up product info | `lookup_products` (list, search), `lookup_details` (`cbx_shop_get_product`), `lookup_information` (list / read product information sources) |
| Account | `customers`, `account` (account, company account, sales partner, use of AI agents), `connection`, `feedback` |
| Back office (admin only) | `records`, `maintenance`, `other` (a site's own tools; on the customer's list under Account) |

- **The category is not stored.** It follows from `tool` through the map, so rows written before
  categories existed filter the same way; the query is `tool IN (...)`, and `other` is
  `tool NOT IN (every mapped tool)`. No migration.
- **Default**: everything but `selections` (one row per answer drowns the rest). "Select all" and
  "Only what changed something" (`getImportantCategories()`) are shortcuts. A category none of whose
  tools is recorded at the current level is marked *not recorded*.
- **Notable entries** (`isNotable()`: level 1, or outcome `parked` / `refused` / `error`) show
  **whatever is ticked** - unticking the selections must not hide a refused one - and are drawn with
  an accent bar, a flag (with a visually hidden "Notable:") and a bold sentence. `notable=1` shows only
  them.
- **Agents** (`agents`): connection keys; a number is an id of `#__cbx_agent_connection` and is
  turned into its key, so the agent list can link with `agents[]=<id>`. Names come from
  `#__cbx_agent_connection.name` where that column exists, else from the row's `connection_name` (the
  OAuth client's name or the token's); the back office adds the customer's name. Each back office item carries `data-actors` (`getConnectionActors()`: the `u:`/`c:` values it acted for), so picking someone under "For whom" narrows the menu in the browser and unticks the agents of others.
- **Remembered**: `resolveChoices()` keeps Show / Notable only / Agents in the session per list
  (`KenedoViewHelper` state `agentactivity.agentlog` / `accountagentactivity.agentlog`). A link that
  names a subject, a tool, a connection or agents shows every category and neither reads nor writes
  the remembered choice: the page carries `data-link="1"` and the script sends `transient=1` with
  each reload until the reader clears the filters; a request about a subject or a tool is never
  stored either.
- A `get_product_information` row keeps the source's **title** (`{document}`) from the answer:
  "Looked up “Facets” of Workbench"; older rows keep reading by the source id.

## The tool map - one declaration per tool

`ConfigboxAgentLogHelper::getToolMap()` holds, per tool: `level`, `kind` (which icon), `category`
(the Show menu), `subject` (what kind of thing the call is about), and `sentences` - `[key, English]`
pairs tried in order; the first whose placeholders can all be filled is used, so the last one is the
bare form ("Made a selection") that always works. `parked` names the sentence for a call that ended
waiting for an approval.

**A new tool needs an entry.** `getUnmappedTools()` holds the map against
`ConfigboxMcpHelper::getToolScopes()`; the suite fails when it returns anything
(`tests/e2e-shared/specs/api/agent-log-map.spec.ts`, AI-AGLOG-01). A site's own tools
(`ConfigboxCustomToolsHelper`) are exempt: they are recorded as a change, or as level 3 when they
declare themselves read-only, with their own title as the sentence.

## What a row holds

| Column | Holds |
|---|---|
| `occurred` | UTC |
| `cb_user_id`, `party_id`, `user_name` | The shop user the agent acted as, their Commerce party, and their name at the time |
| `company_id`, `company_name` | The company they act for (membership or sales partner), at the time |
| `token_id`, `client_id`, `connection_key`, `connection_name` | The token used, the OAuth client, the **connection** as `ConfigboxApiTokenHelper::getConnectionKey()` names it (client x customer, or a hand-minted token by itself), and its display name at the time |
| `agent_id` | NULL. Reserved for the agent registry that comes later. |
| `agent_protocol`, `agent_identity`, `agent_verified` | Migration 3.8.161: the protocol an entry came through (ACP / UCP) and the agent a request signature proved or merely claimed ("signed by …" / "signature not confirmed"); see [Agent commerce protocols](com_configbox_agent_commerce_protocols.md#agent-signatures) |
| `surface` | `storefront`, `admin` (back-office tools from an MCP client or the command line), `assistant` (the back-office assistant panel), `account` (the customer's own act) |
| `tool`, `kind`, `level` | The tool's name and what the map says about it |
| `outcome` | `ok`, `refused`, `error`, `parked` (waits for an approval) |
| `summary` | The sentence, in the store's default language. The screens render it again in the reader's language from the detail. |
| `reason` | For refused / failed / parked: what the agent was told |
| `subject_type`, `subject_id`, `subject_label` | product, configuration, cart, quote, order, customer, record ... - with a readable label (the quote's number, the product's title) |
| `amount`, `currency` | Net, for level-1 entries that carry money (orders, quotes) |
| `duration_ms`, `request_id` | How long the tool ran; the caller's `X-Request-Id`, or one made here - the same for every row of one HTTP request |
| `detail` | Compact JSON: `s` (sentence key and its values), `args` (what the agent sent, trimmed), `result` (the answer's key facts), `rpcId` |

Ids are resolved to labels **when the row is written**, so the entry still reads right after the
product was renamed or the quote deleted.

### What is not kept

`trimForDetail()` replaces a value with `[withheld]` when its key names a secret (password, token,
key ...) or something that identifies or locates a person (name, e-mail, phone, street, postal code,
city, tax id, free-text notes ...). Ids are kept. Lists in an answer are kept as a count, long texts
are cut, and a detail above 6000 bytes is reduced to the sentence's own values.

**Money comes from the answer, never from the table.** The amount is what the tool answered
(`totals.net`). A quote whose prices are not released, or a customer who may not see prices, gets an
answer without money - and so does the log, which that customer can read.

## Recording rules

- Recorded at `ConfigboxMcpHelper::callTool()`, after the tool returned or threw. Recording **cannot
  break the call**: everything is caught and logged as a warning (`KLog`, level `warning`).
- A thrown `Exception` is a **refusal** (the store said no, in words meant for the agent); a
  non-Exception `Throwable`, a `KenedoSystemException` and a database exception are an **error**.
- A result with `awaitingApproval` is **parked**.
- **Not recorded**: the anonymous catalogue tier (one shared user, nobody to show it to); PunchOut
  sessions (a person in a browser).
- The **back-office assistant panel** is recorded on the surface `assistant`, as the connection
  `assistant:user:<platform user id>` named after the panel ("AI Backend Assistant"), with the
  administrator's name as `user_name` (`describeAssistant()`; the panel's tool call in
  `ConfigboxAdminAssistantHelper` wraps `executeTool()` in `beforeCall()` / `recordCall()`). Its
  conversations stay in the panel's own record.
- Back-office tools called from the command line (`configbox:mcp:serve`, stdio) are recorded with
  the connection "Command line on the server" and no user.
- A customer turning a connection off is recorded as `connection_revoked`
  (`recordEvent()`, from `ConfigboxApiActivityHelper::revokeForCustomer()`).

## Reading

`find($filters)` reads for the back office; `findForUser($cbUserId, $filters)` puts the user id
into the query and is the only way the storefront reads. `cleanFilters()` accepts:

| Filter | Value |
|---|---|
| `period` | `1d`, `1w`, `1m`, `3m`, or `YYYY-MM-DD..YYYY-MM-DD` |
| `show` | categories, comma-separated or an array; `none` = nothing ticked (only the notable rows then); ignored with `tool` |
| `notable` | `1` = only the notable entries |
| `agents` | connection keys or `#__cbx_agent_connection` ids; `none` = nothing ticked |
| `level` | entries up to that level - no screen offers it any more, old links still work |
| `outcome` | `ok`, `refused`, `error`, `parked`, or `problems` (refused or failed) |
| `kind` | catalog, configuration, ... - likewise only for old links |
| `tool` | a tool name |
| `actor` | `u:<shop user id>` or `c:<company id>` |
| `connection` | a connection key (the screens turn it into the Agents menu with that one ticked) |
| `subject` | `<type>:<id>`, e.g. `quote:3609` |
| `ledto` | `quote:<id>` or `order:<id>` - what led to it (see below); like `subject`, a link that shows every category and is not remembered |
| `q` | free text over sentence, labels, names and reason |

`getAdminLink(['subject' => 'quote:12'])` is the link to the screen narrowed to one thing.

## What led to a quote or an order

`#__cbx_agent_log_link` (old name `#__configbox_agent_log_link`) (migration `3.8.96`) ties entries to the quote or order they led to:
`log_id` (FK to the log, `ON DELETE CASCADE` - pruning takes the links along), `target_type`
(`quote` | `order`), `target_id`, `target_label` (the number). One entry can lead to several.

`ConfigboxAgentLogHelper::linkLeadUps($logId)` runs right after `recordCall()` wrote the entry of
`cbx_shop_request_quote`, `cbx_shop_place_order` or `cbx_shop_accept_quote` (ok or parked). The
answer names the cart used up (`quotedCartId` / `orderedCartId`); linked are the earlier entries of
the **same connection**:

- about that cart's lines (`subject_type` `configuration` = the cart position: start, each selection,
  preview, explanation, file, add, quantity, copy, edit, the agent's feedback) and the cart itself;
- product look-ups (`subject_type` `product`) of those lines' products, and searches / cart views
  without a subject, from `LEAD_LOOKUP_SECONDS` (2 h) before the first step on those lines, and after
  the connection's previous quote or order - one run-up is not claimed twice;
- the entry itself.

An order held for an approval (`cbx_shop_place_order` answering `awaitingApproval` with
`quotedCartId`, subject the quote it waits as) is linked like a requested quote. An order from a
quote (`fromQuoteId`, and `cbx_shop_accept_quote`, whose answer is the order) copies
the quote's links and adds the entries about the quote (accept, approve, revise). The `ledto=order:`
filter also reaches quotes the store turned into the order later (`#__cbx_quote.converted_order_id`,
an approval), so those need no link of their own.

- **Backfill:** the migration runs `linkAllLeadUps()` once, inside a try/catch (a failure logs a
  warning, it never freezes the updates); `configbox:agentlog:link` runs it again. Idempotent
  (`INSERT IGNORE`). An old entry whose detail was cut below `quotedCartId` gets only itself linked.
- **Reading:** `query()` attaches `$row->ledTo` (`attachLeadTargets()`); the list shows "Led to quote
  Q-…" linking to the quote (back office: its record; customer: `commerce2quotes&task=showQuote`).
- **Entry points:** `countLedTo($type, $id, $cbUserId = 0)` counts for the button "What the agent did
  for this" on the back office quote (`views/quote`) and order (`views/salesorder`), and - with the
  signed-in person's id - on the customer's quote and order pages (`views/commerce2quote`,
  `views/commerce2order`), which link with `getAccountLedToLink()`. The customer's list keeps its user
  scope: `ledto` only narrows it.

The back office screen is **closed to regional sales managers**
(`ConfigboxCommerce2ManagerScope::SCREENS` does not list it): the log spans every customer.

## Showing the customer's list somewhere else

```php
echo ConfigboxViewAccountagentactivity::getPanelHtml();        // with its own heading
echo ConfigboxViewAccountagentactivity::getPanelHtml(false);   // the page has a heading already
```

Returns the complete block (filters, list, "Show earlier entries") for the signed-in customer and
an empty string for a visitor. It brings its stylesheet and its script through the view. The account
page (`views/user`) and the partner area's "Agent activity" tab (`views/commerce2partner`) use it.
The customer sees sentences, outcome, reason, amount and connection - never the call's arguments.

## Retention

| Setting | Default | Meaning |
|---|---|---|
| `agent_activity_retention_days` | 90 | Entries older than this go. `0` = keep for good. |
| `agent_log_detail_retention_days` | 14 | Level-3 entries (those only "Everything" records) go after this. `0` = as long as the rest. Never longer than the rest. |

The in-request cleanup (`ConfigboxModelCleanup`) prunes on its interval; `configbox:agentlog:prune`
does the same on demand (`--dry-run`, `--days=<n>`, `--detail-days=<n>`). It is not in the
scheduled-job registry: nothing depends on it running often, and the cleanup is enough.

## Tests

- `tests/specs/api/agent-activity-log.spec.ts` - map complete (level, category, sentence), what each
  level records, product look-ups say what was looked up, a refusal with its reason, the level
  setting, the amount of an order, what led to a quote and an order (and `configbox:agentlog:link`),
  user isolation, prune and CLI.
- `tests/specs/backend/agent-activity.spec.ts` - the screen, notable entries, the Show menu (default,
  remembered, sub-items, shortcuts), Notable only, the Agents menu and `agents[]=<id>`, the other
  filters, details, links.
- `tests/specs/frontend/agent-activity-account.spec.ts` - the customer's list on the account page,
  its Show and Agents menus, as a page of its own, and as the partner area's tab.

## See also

- [Storefront MCP server](com_configbox_storefront_mcp.md)
- [CLI commands](com_configbox_cli_commands.md) - `configbox:agentlog:prune`, `configbox:agentlog:link`
