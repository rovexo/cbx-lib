# Who may use an AI agent, optional limits, and the store's approval of agent orders

> **Audience:** developers and integrators · **Since:** 3.8.58 · **Code:** `src/Agents/` (`Access`, `Connections`, `Orders`); `helpers/agentaccess.php` keeps the old name `ConfigboxAgentAccess` and forwards
> (`ConfigboxAgentAccess`, `ConfigboxAgentAccessMail`) · **Related:**
> [storefront MCP](com_configbox_storefront_mcp.md), [agent activity log](com_configbox_agent_activity_log.md),
> [regional manager scope](com_configbox_regional_manager_scope.md)

**TL;DR** — One class answers three questions. *May an agent act for this account?* (a cascade:
store setting per kind, customer group, company or sales partner, the customer - the most specific
level that says something decides; asked on the consent card, when a token is issued or renewed,
and on every MCP call). *Is this order within what the customer allowed the connection?* (two
optional limits per connection, set by the customer). *Does the store want to look at it first?*
(a store setting; the order waits as a quote in a back-office queue). Nothing is limited unless
somebody set a limit.

## 1. Who may use an agent

### The cascade

| Level | Where | Key | Values |
|---|---|---|---|
| 1 Store, per kind | Settings → Customers' AI Assistants → "AI agents for personal accounts" / "… for company accounts" / "… for sales partners" | `agent_access_personal`, `agent_access_company`, `agent_access_partners` (Commerce settings store) | `everyone` (default, "Always allowed"), `on_request`, `none` |
| 2 Customer group | Customer group form → "AI agent use" | `#__cbx_groups.agent_access` (old name `#__configbox_groups`) | `inherit` (default, "As the level above"), `everyone`, `on_request`, `none` |
| 3 Company / sales partner | Company form → "AI agent use" | `#__cbx_company.agent_access` | the same |
| 4 Person | Customer form → "AI agent use" | `#__cbx_users.agent_use` (old name `#__configbox_users`) | the same |

Plus `agent_request_approver` (`staff` default, `manager`) for who decides requests.

**The rule:** the most specific level that is not `inherit` decides (`resolveChain()`). The store
level always has a value, so something always decides. A person's or company's `everyone` therefore
lifts a store `none`, and a person's `none` beats everything above. Two things stand outside and can
only say no: the switch `agent_enabled` ("Let customers connect their own AI assistant") and, where
`#__cbx_party_relationship.agents_allowed` exists (the company administrator's per-member
permission), a `0` there (`isDeniedByCompany()`, read only when the cascade says `everyone`).

**The kind** (`getKind()` / `getContext()`): `partner` for a person of an approved sales partner
(Commerce 2 and the partner feature on, `getApprovedPartnerForParty()`); `company` for a member of
an approved `direct_customer` company (`getCompanyForParty()`); `personal` for everybody else with an
account. The company level is that company row; the group level is the account's effective group
(`ConfigboxUserHelper::getUser()->group_id` - the company's group where it names one, otherwise the
account's own). The customers a partner looks after have no login and cannot connect an agent.

**One resolver, every reader.** `resolve($cbUserId)` (memoized, cleared by `flushCache()`) returns
`kind`, `steps` (level, label, value, valueText, decides), `mode`, `level`, `memberDenied` and
`allowed`. The gate (`mayUseAgents()`), the page state (`getState()`), the customer's sentence
(`getReason()`), the consent card, the testautomation seam and the four form fields
(`ConfigboxInheritedValues::agentStore / agentGroup / agentCompany / agentUse`, rendered by
`KenedoProperty::renderInheritedHint()` from the `cascade` key) all read it, so the forms show what
the gate does.

**History.** Before 3.8.95 one setting `agent_access_mode` held the mode for everybody; 3.8.95 copies
it into the three keys (`getModeFor()` still falls back to it, and to the short-lived
`agent_access_direct`), adds the two `agent_access` columns (every row `inherit`) and renames the
person's values: `default` → `inherit`, `enabled` → `everyone`, `blocked` → `none`.
`normaliseOverride()` still reads the old words wherever they come in (the API, the seam).

The field is the customer model's property `agent_use` (always defined, with `apiTitle` /
`apiDescription`, a list filter). Only the back office writes it:
`ConfigboxModelCustomers::getDataFromRequest()` keeps the stored value when the request does not
come from the admin area.

### The company's own say

A buying company may take agents away from one of its members: `#__cbx_party_relationship.agents_allowed`
(tinyint, default 1, migration 3.8.85) on the member's `works_at` row. Its administrator sets it
on the customer area's Company tab, staff in the company record's *Employees* dialog - both through
`ConfigboxCommerce2Mandate::setMemberMandate()`. It is the **last** layer: `mayUseAgents()` asks
the store switch, the mode and the account's `agent_use` first, and only then
`isDeniedByCompany()` (memoised per request, cleared by `flushCache()`). A denied member gets state
`company_denied` from `getState()`, its own sentence from `getRefusal()`, its own card on the agent
page and on the OAuth consent card. `getMemberSettingHint($cbUserId)` answers the sentence the
forms show next to the choice (what applies to that person now). Sales partner employees carry no
role row, so the company layer never applies to them.

### The gate

`ConfigboxAgentAccess::mayUseAgents($cbUserId)` is the only place that decides. It is asked:

| Where | What happens when it says no |
|---|---|
| `ConfigboxControllerOauth` - consent card and the `consent` task | A card "This store lets customers use AI agents on request" (or "… switched off for your account") with a button to the request page instead of the Allow button. No code is issued. |
| `ConfigboxOauthHelper::issueTokens()` and `redeemRefresh()` (`assertAgentUse()`) | `400 unauthorized_client`. A refresh token is **not** used up by the refused attempt. |
| `ConfigboxControllerApiv1::handleMcp()` - every call with a customer-bound token | `403` with code `AGENT_USE_NOT_ENABLED` and a sentence that names the request page. No `WWW-Authenticate` challenge: the token is fine. |
| `ConfigboxPunchoutHelper::openSession()` | The session is not opened. |

A machine client and a PunchOut account are treated through the customer they are bound to. A
system access a customer set up themselves (`com_configbox_machine_access.md`, since 3.8.145) has an
account of its own whose agent use is enabled when it is approved. A call
without an account (the anonymous catalogue) is not what the setting is about and is not gated.

**The connection is never ended by this.** Tokens and refresh tokens stay as they are; the moment
the account may use agents again, the same access token and the same refresh token work. Ending a
connection stays what "Turn off" does (`ConfigboxOauthHelper::endConnection()`).

### Requests

`#__cbx_agent_request` holds one row per request: who, company, which software, what it should be
able to do (`read` / `quotes` / `orders`), the purpose in their words, status `pending` /
`approved` / `rejected`, the decision note, who decided and when.

- `fileRequest($cbUserId, $fields)` - refuses when the account may use agents already, when the
  cascade says `none`, or when a request is waiting. Mails the store (recipients: `agent_notify_emails`, else the recipients of new
  sales partner requests) and confirms to the customer.
- `decideRequest($requestId, $approve, $note, $byUserId)` - conditional update, so two people
  deciding at once decide once. Approving sets the person's level to `everyone`. The customer is mailed:
  approved with the address of the how-to page and of the MCP endpoint, declined with the note.
  A declined customer may ask again.
- Staff can set the field on the customer form without any request; setting it back stops the
  agent at its next call.

`getState($cbUserId)` gives the pages one word: `off`, `enabled`, `blocked` (the person's own level
says `none`), `not_allowed` (another level says `none`, or the company does not let the member),
`request`, `pending`, `rejected` (the cascade says `on_request`). `not_allowed` shows no guide and no
request form, refuses `fileRequest()`, and the consent card says agents are not available. The page
and the consent card add `getReason()`: one sentence naming the deciding level in the customer's
words ("We allow AI agents for your company.") - never a group or store-internal name.

### Who decides a request

With `agent_request_approver` = `staff` (default) the store's recipients are mailed and staff decide
under Account requests, as before. With `manager`, `getRequestManager($cbUserId)` finds the regional
sales manager of the customer's company (for a partner's person, the partner company; for a direct
customer, their own company); `getRequestNotifyAddresses()` mails that manager instead of the store,
and falls back to the store's recipients when there is no manager or the manager has no e-mail.
`getPendingRequests()` lists a restricted manager only the requests whose manager they are (and
nothing when the approver is `staff`); the manager's dashboard lists them with the other account
requests. `ConfigboxControllerCompanies::decideAgentRequest()` asks `mayDecideRequest()`: staff
always, a restricted manager only for their own requests and only with the switch `requests`
(`ConfigboxCommerce2ManagerScope::TASK_SWITCHES`).

### Named connections

A customer may connect several agents. Each connection - an OAuth client for a customer
(`client:<client id>|user:<cb user id>`) or a store-minted access key (`token:<token id>`) - has a
row in `#__cbx_agent_connection` with a `name` (since 3.8.95). `ensureConnection()` writes it when a
token is issued (`ConfigboxOauthHelper::issueTokens()`) and lazily for older connections; the
default name is the client's name, numbered from the second connection of the same name on
(`Claude`, `Claude 2`), and a key's own name for a store-minted key. It is written once and never
renumbered. `renameConnection()` checks ownership, length (`NAME_MAX_LENGTH`) and that the customer
has no other connection with that name. The agent log keeps a snapshot of the name per entry but
lists the current name (`ConfigboxAgentLogHelper::query()`); the log filter `agents` (`agents[]=<row
id>`, several allowed) narrows the list to connections by the row's id.

Since 3.8.98 the row also has `named_at` - set when the customer named the connection (on the consent
card or with Rename). A connection without it is shown with the prompt "Give this agent a name".

### Permission levels

`ConfigboxAgentPermission` (`helpers/agentpermission.php`). Four cumulative levels, stored per
connection in `#__cbx_agent_connection.permission` (3.8.98): `read` (See products and prices) <
`configure` (Configure products and fill the cart) < `quotes` (Configure products and request quotes)
< `orders` (Order - within the limits). Being ranks, a combination such as "quotes without
configure" cannot be expressed. The labels of `read`, `quotes` and `orders` are the ones machine
access uses for its powers; machine access has no `configure`.

- **Tool map** - `getToolLevels()` assigns every storefront tool to exactly one level. The catalogue
  and `cbx_shop_report_problem` are `read`. The configurator, cart, saved carts,
  `cbx_shop_get_handoff_link`, reorder (it only fills a cart) and the **own account and documents
  read-only** (`get_account`, `get_company_details`, `list_addresses`, `list/get_quote(s)`,
  `list/get_order(s)`, `list_approvals`, `list_customers`) are `configure` - an agent that only looks
  sees nothing of the account, and one that works the cart needs to see what came of it.
  `request_quote`, `set_quote_details`, `revise_quote`, `amend_quote`, the address and customer writes and the
  account requests are `quotes`; `accept_quote`, `place_order`, `decide_approval` are `orders`. A
  custom tool takes the level its scope stands for. A tool missing from the map is refused to every
  customer's agent - `testautomation` `getAgentToolLevels` lets a spec prove there is none.
- **Ceiling** - `getMaximum($cbUserId)`: below `quotes` without Commerce 2 or for a customer group
  without the cart (`configure`), below `orders` when `ConfigboxOauthHelper::getPermittedScopes()`
  has no `shop:order` (company/partner `may_place_orders`); each with a reason
  (`AGENT_LEVEL_WHY_*`). A connection whose token lacks the order scope is capped at `quotes` too
  (`AGENT_LEVEL_WHY_KEY_NO_ORDERS`). The chosen level is always `lower(chosen, maximum)`, so a
  ceiling that drops later takes effect without touching the rows. No level stored = the maximum.
- **Consent** - the card (`ConfigboxControllerOauth::agentChoicesHtml()`) asks for the name and the
  level (highest allowed checked, higher ones disabled with the reason); `rememberConsent()` stores
  both before the code is issued. The token keeps the scopes it was granted.
- **Enforcement** - per call, not per token: `ControllerApiv1::handleMcp()` narrows the granted
  scopes to the level's (`narrowScopes()`), `ConfigboxMcpHelper::executeTool()` calls
  `assertToolAllowed()` before the scope check, and `getToolDefinitions()` leaves the tools above
  the level out of `tools/list`. A refusal is an ordinary refused call in the agent log with the
  sentence as reason (it names the level and the one needed and tells the agent to ask its person).
  Changing the level on the page (`agentaccess.savePermission`, logged as
  `connection_permission_changed`) applies from the next call; no reconnect.
- **Store-minted access keys** for a customer are connections like the others: no level stored means
  the maximum, and the customer can lower it on the page. Machine access keeps its own powers.

### Hand-off links

`cbx_shop_get_handoff_link` (`helpers/agenthandoff.php`, level `configure`) returns a link that
opens a configuration in the person's browser: `mode` `configure` for a position that is not in the
cart yet (the person can add it), `edit` for a cart line (reopened with `finished = 0` as the cart's
own Edit does; saving updates the line). A position of a cart that became a quote or an order is
refused with the next step (`cbx_shop_revise_quote`, `cbx_shop_copy_cart_line`). Rows live in
`#__cbx_agent_handoff` (3.8.98): only a SHA-256 of the secret is stored, the customer, the position,
the connection and the agent's name, `expires_at` (`VALIDITY_DAYS` = 7), `opened_at`, `open_count`.
`src/Agents/Controllers/AgentHandoffController.php` (`task=open&t=…`) turns away unknown, expired, other-account, gone
and closed links with a sentence; signed out it sends to the sign-in and comes back. Opening points
the session at the position's cart and position, shows "Prepared by your agent <name>" on the
configurator page (`ConfigboxAgentHandoff::getNotice()`) and records `agent_handoff_opened` in the
agent log next to the tool call. Not added on Magento's configurator template yet.


### Screens

- **Storefront:** the section "AI agents" - what an agent can do, the state of the account, the
  request form, the steps to connect with the MCP address to copy, the connections with "Turn off"
  and the limits. One template (`views/agentaccess/tmpl/content.php`), shown in three places:
  - the **sales partner area**, tab "AI agents" (path words `ai-agents`, `ki-agenten`, `agents-ia`,
    `agentes-ia`, `agenti-ia`, `ki-agenter`, `ai-agenter`);
  - the **customer area** of everybody else who is signed in (`view=commerce2customer&tab=agents`,
    `ConfigboxCommerce2CustomerArea::getTabs()` + `tab_agents.php`); the tab is there while
    customers' assistants are switched on;
  - view `agentaccess` (`ConfigboxAgentAccess::getStandaloneLink()`) as the fallback where
    Commerce 2 is off. Anybody who has one of the two areas is redirected from it into their tab.

  The tab is labelled "AI agents" (`AGENT_AREA_TITLE`; the route word stays `agents` /
  `ai-agents`) because it also holds "Connect your purchasing or ERP system" (`systems.php`) and "API
  keys"; jump links under the status card lead to the three parts. The guide ("Good first things to
  ask" and its folds, `#agent-access-guide`) sits folded under "More info" inside "Connect your agent";
  "New API key" and "Set up a system" are `<details>` toggles (`.c2p-panel-toggle`) with a Close
  button next to the send button. `commerce2-partner.css` ends with a scoped shim for
  `.form-check-input` radios and checkboxes against host-theme input rules (WordPress' Ollie padded
  checkboxes into rectangles).

  `ConfigboxAgentAccess::getPageLink()` picks the right one; the account page and the mails use it.
  The list of what the assistants did is the agent activity log's - the section links to the
  area's "Agent activity" tab and does not repeat it.
- **Back office:** *Account requests* (`controller=companies&show=requests`) lists the requests in
  the one list with the sales partner and company account requests. "AI agent use" is the third
  kind in `ConfigboxCommerce2CustomerArea::getRequestTypeRegistry()` (key
  `ConfigboxAgentAccess::REQUEST_TYPE` = `ai_agent`, card template
  `views/companies/tmpl/agentrequest.php`, `managerSees` false). The requests stay in their own
  table `#__cbx_agent_request` - they are about an account, not about a membership in a company -
  so the registry got one optional entry, `pending`: a callable that returns the kind's waiting
  rows (`ConfigboxAgentAccess::getQueueRows()`), which `getPendingForQueue()` appends. The kind is
  open (`ConfigboxAgentAccess::hasQueue()`) while accounts are enabled on request or a request
  still waits, so menu entry, badge, type filter and the dashboard's list include it. Its card
  posts to its own task, `decideAgentRequest`.

## 2. Limits - none unless the customer sets one

The consent card asks for no figure. Its field "It may place an order by itself up to" is optional
and empty.

A **connection** is one client for one customer (`ConfigboxApiTokenHelper::getConnectionKey()` -
`client:<id>|user:<n>`, or `token:<id>` for a token the store minted by hand; the agent activity
log uses the same key). `#__cbx_agent_connection` keeps two optional figures per connection, set by
the customer on the "AI agents" page:

| Field | Meaning |
|---|---|
| `order_limit_net` | Largest single order, net |
| `order_limit_month_net` | Total per calendar month, net |

Empty means no limit. `getEffectiveLimits($token)` is what the MCP transport hands to
`ConfigboxCommerce2Mandate` (`setConnectionLimit()`, `setConnectionMonthLimit()`); a limit the store
gave a machine client's token still counts and the lower one wins.

What counts towards the month: orders stamped with the connection (`agent_client_id` /
`agent_token_id` on `#__cbx_order`) since the first of the month.

Above a limit the order is **parked for the person's own approval** - the machinery that existed
for the per-order figure: `ConfigboxCommerce2ApprovalRequired`, reasons `connection_limit` and
`connection_month_limit`, the answer `awaitingApproval: true`, the approval on the quote page. The
connection cannot approve its own order.

### The stamp

Every quote an agent raises and every order it places carries which connection did it:
`agent_client_id`, `agent_token_id`, `agent_label` on `#__cbx_quote` and `#__cbx_order`
(`ConfigboxAgentAccess::stamp()`; `setActingAgent()` is the transport's handover). The API answers
with `placedByAgent`; the back-office quote and order pages show "By an AI agent: …". An order a
person approved keeps the stamp of the agent that asked for it; a quote the person accepts
themselves loses `agent_accepted_at` and the order is theirs.

## 3. The store's approval

Settings → Customers' AI Assistants → "Orders placed by AI agents are": `auto` (accepted automatically, default) or `hold`
(held until the store approves them) - key `agent_order_approval`.

On `hold`, `Commerce2QuoteService::accept()` stops an agent's acceptance after every check on the
customer's side has passed, and `ConfigboxAgentAccess::requestStoreApproval()` parks it:

- the quote gets `store_approval_status = pending`; no order exists yet, nothing is reserved;
- the store's recipients and the customer are mailed;
- the MCP answer is `{ordered: false, submitted: true, awaitingStoreApproval: true, reason: "store_approval", message, quote, next}`
  - a result, not an error: the order was submitted and becomes the binding order by itself when
  staff approve. So a person can tell their agent "buy this, subject to the store's approval";
- while the hold is on, the descriptions of `place_order` and `accept_quote` say so up front, and
  the agent activity log lists the call as "Waiting for approval";
- `get_quote` shows `storeApproval: {status, note, decidedAt}`; `get_account` shows
  `orders.storeApproval: "hold"` so an agent can know before it tries.

**Order of the gates:** the customer's limit first, the store second. An order above the customer's
limit waits for the customer; when they approve, it then waits for the store.

Back office: *Orders → Agent orders waiting for approval* (`controller=salesorders&show=agentorders`,
menu entry with a badge, a banner above the order list). `decideStoreApproval($quoteId, $approve,
$note, $byUserId)`:

- **approve** - where the customer orders on account, the quote becomes the order (`accept(…,
  $mandateChecked = true, $storeApproved = true)`); the order carries the note, the time and who
  decided. If it cannot become an order any more (the quote ran out), it waits again and staff read
  why. Where the customer **pays first** (`ConfigboxAgentAccess::requesterChecksOut()`, which follows
  `ConfigboxBuyingOptions::ordersOnAccount()` and its event `onConfigboxCommerceOrderOnAccount`) no
  unpaid order is made: the quote is `store_approval_status = approved` and stays open, the customer is
  mailed the link into its checkout (`AGENT_MAIL_ORDER_APPROVED_CHECKOUT_*`), `cbx_shop_get_quote` gives
  the agent `checkoutUrl`, and the next accept - the customer's checkout or the agent's
  `cbx_shop_accept_quote` with a payment method - is not held again (`clearForOrder()` counts the store's
  approval). The order then carries the store's note and decision (`Commerce2ConvertService`). Should the
  quote's prices or customer change before it is ordered, the store's approval is taken back
  (`Commerce2QuoteService::withdrawApproval()`) and the next agent accept waits for the store again.
- **decline** - nothing is ordered, the quote says `declined` with the note, and an agent accepting
  it again is refused with that note. The person can still accept the quote themselves.

The customer is mailed either way.

## 4. Host platforms that own cart or checkout

`ConfigboxStorefrontCommerce::getHostWithheldTools()`:

- where `ConfigboxCommerce2Settings::hostOwnsCart()` - the eight cart tools are not listed and
  refuse when called by name;
- where `hostOwnsCheckout()` - `place_order`, `reorder`, `get_order`, `list_orders`,
  `list_approvals`, `decide_approval` are withheld, unless the platform says agents may order:
  `ConfigboxCommerce2Settings::agentsMayPlaceHostOrders()` (looked up with `method_exists`, false
  when the method is not there).

`accept_quote` passes what the host's hand-off returns (`hostCheckoutUrl`, `hostCartRef`) on as
`checkoutUrl` and `cartRef`. That path cannot be run on this platform and is **untested**; the tool
listing is tested through a seam (`ConfigboxStorefrontCommerce::$hostFacts`).

## 5. Webhooks

`agent_request.created`, `agent_request.decided`, `quote.store_approval_requested`,
`quote.store_approval_decided` (`ConfigboxWebhookEvents`). Migration 3.8.78 renamed the earlier keys
`agent_access.requested` / `agent_access.decided` / `agent_order.approval_requested` /
`agent_order.approval_decided` in stored webhook subscriptions to these.

## 6. The agent activity log

Recorded with `ConfigboxAgentLogHelper::recordEvent()`, level 1, sentences in every language pack:
`agent_use_requested`, `agent_use_approved`, `agent_use_rejected`, `agent_use_withdrawn` (on the
account), `connection_limits_changed` (on the connection), `agent_order_held`,
`agent_order_approved`, `agent_order_declined` (on the connection that ordered). "Approved" and
"withdrawn" are written whenever what the account may do changes, whoever changed the field
(`noteUseChange()` - a request approved, the customer form, a program). The store changing its
setting is not an event of every account.

## 7. Regional sales managers

The queue *Agent orders waiting for approval* and its task `decideAgentOrder` are **closed** to a
regional sales manager: not declared in `ConfigboxCommerce2ManagerScope`, the count is 0 and the list
empty for a restricted user. Requests to use an agent are closed too while `agent_request_approver` is
`staff`; with `manager`, `companies.decideAgentRequest` is declared (switch `requests`) and
`mayDecideRequest()` lets a manager decide only the requests whose manager they are (see
[Who decides a request](#who-decides-a-request)).

## 8. What another platform has to add

- A back-office address for the mails' "where to decide" link (as for the sales partner mails), and
  menu entries for the two queues.
- Magento (host-owned cart and checkout): `ConfigboxCommerce2Settings::agentsMayPlaceHostOrders()`
  if agents may order there; the accept hand-off returning `hostCheckoutUrl` / `hostCartRef`.
- WordPress: path words for the partner-area tab come from the component; nothing else is
  Joomla-specific in the storefront page.

## 9. Tests

`tests/specs/api/agent-access-and-order-approval.spec.ts` (`API-AGENT-01` … `10`),
`tests/specs/frontend/agent-access-page.spec.ts`, `tests/specs/backend/agent-access-backoffice.spec.ts`.
Seams in `src/Store/Controllers/TestAutomationController.php`: `setAgentAccess`, `resetAgentAccess`, `fileAgentRequest`,
`decideAgentRequest`, `getAgentQueues`, `decideAgentOrder`, `setAgentConnectionLimits`,
`getStorefrontToolsForHost`, `getAgentToolLevels`. Permission levels, naming, several agents and
hand-off links: `tests/specs/frontend/agent-permissions-and-handoff.spec.ts`. Named connections and
the access per kind: `tests/specs/frontend/agent-names-and-kinds.spec.ts`.
