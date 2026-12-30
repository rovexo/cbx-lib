# Customization — Back-office screens: lists, the dashboard, account requests, Recommendations

What a store can change on the back-office screens reworked on 2026-12-18 — the list filters, the dashboard
(see also [The dashboard](com_configbox_dashboard.md)), the account request cards, the Recommendations head, the agent activity filters and the webhooks'
links to the data shapes — without editing core. Every template named here is overridden the usual way: a file
named like the core part in `templates/<view>/` of the customization folder
([Overriding views and templates](com_configbox_overriding_views_and_templates.md)). Texts go through `KText`;
change them in `overrides.ini` ([Language overrides](com_configbox_language_overrides.md)).

## 1. A list's own filter panel behind the Filters button

A Kenedo list folds its filters behind the toolbar's **Filters** button: folded on a first visit, shown while a
filter is in use (the button is then marked `.cb-filters-toggle--in-use`), and the open state is remembered per
list in the browser. A list whose filters are not property filters - a form of its own, like the quotes list's -
gets the same behaviour by handing its panel to the list template:

```php
// in the view's prepareTemplateVars(), after the filters are known
$this->listFiltersHtml = $this->getViewOutput('filters');   // the panel's HTML (a part, so it can be overridden)
$this->listFiltersInUse = ($this->activeFilterCount > 0);    // shown and the button marked while true
```

| Property (`KenedoView`) | What it does |
|---|---|
| `$listFiltersHtml` | HTML put in `.cb-list-own-filters.cb-filters--collapsible` before the property filters; a Filters button is added for it even when the list has no property filters |
| `$listFiltersInUse` | the panel shows without a click and the button is marked |

The quotes list's panel is the part `templates/quotes/filters.php` (a `.card.cb-quote-filters` holding the GET form
`.cb-quote-filter-form`, with `.cb-quote-filter-apply` and `.cb-quote-filter-reset`).

## 2. The dashboard

Since the redesign of December 2026 the dashboard is one personal list, "Waiting for you", with the figures beside
it: [The dashboard](com_configbox_dashboard.md) describes its parts, its kinds of rows and its events. The part
`templates/admindashboard/pulse.php` (the classic checkout's "Store at a glance" band, where Commerce is off) is still
drawn; `territories.php` is removed: the territory map is no longer on the dashboard, and *Open the map* beside *Who sells*
opens its screen. The map itself is `ConfigboxViewSalesPartnerMap`, with two properties a caller can set before
`getHtml()`:

| Property | Default | What it does |
|---|---|---|
| `$embedded` | `false` | part of another screen: no title bar, no table of territories, the details panel keeps to a height and scrolls (`.cb-sales-partner-map-view--embedded`) |
| `$initialMode` | `'territories'` | the view the map opens on: `territories`, `partner`, `direct` or `trend` (a period without a period before falls back to `territories`) |

## 3. Account requests

`controller=companies&show=requests`: the kinds as tabs, then one row per request, the oldest first. A row opens to
what the person told the store and to the decision. The parts are in `templates/companies/`:

| Part | What it is |
|---|---|
| `requests.php` | the screen: head, tabs, list, the empty state, the declined count |
| `requestrow.php` | one row: name, company, kind, how long ago; what opens is the part of its kind |
| `partnerrequest.php`, `companyrequest.php` | a sales partner's and a direct customer's request |
| `agentrequest.php`, `machinerequest.php`, `changerequest.php` | AI agent use, system access, changed company details |
| `accountrequest.php` | which company it is for (used by the first two) |
| `requestformhead.php`, `requestfacts.php`, `requestdecision.php` | the start of every form, the facts, the buttons with the message |

The part of a kind is named by the request type registry (`ConfigboxCommerce2CustomerArea::getRequestTypeRegistry()`,
key `card`). Every part reads `$this->card` (what the screen shows) and `$this->request` (the stored request).

**Change what a request shows without a template:** the event `onConfigBoxAccountRequestCard`. This adds a fact:

```php
public function onConfigBoxAccountRequestCard(&$card, $request) {
	$card->facts['credit'] = array('label' => 'Credit check', 'value' => MyCreditCheck::getResult($request->company_name));
}
```

The script `configbox/requestRows` works on the storefront page Approvals too. A copied part keeps these:

| Selector | What it is |
|---|---|
| `[data-request-row]` with `data-request-key`, `data-request-type`, `data-count-as` | the row (`employee-<id>`, `agent-<id>`, `machine-<id>`, `change-<id>`) |
| `.cb-request-toggle` (`aria-expanded`, `aria-controls`) | opens and closes it |
| `form[data-request-form]` | what is sent |
| `[data-request-step]`, `[data-in-step]` | the button that leads to a step, and what shows in it (`first`, `decline`, `return`) |
| `[data-request-add]`, `[data-request-part]` | "Add a message" and the part it shows |
| `[data-request-choice]`, `[data-shown-for]` | the choice of a company and what shows for it |
| `[data-count-of]` | the number on a tab |
| `template[data-request-done]` | the line a decided row turns into |

The row sends two bubbling events: `cb:request-decided` (`detail.decision`, `detail.message`) and `cb:request-saved`
(`detail.message`; the storefront's "Save for later").

### The form of a new company

"A new company" opens the company form in a dialog, on Account requests and on the storefront page Approvals. It is
the view `companyrequestform` (parts `default.php` and `field.php`, script `configbox/companyRequestForm`, styles
`company-request-form.css`), filled in from the request. The company is stored together with the approval, by the same
steps as the company screen.

- **Your own fields** from `model_property_customization/company.php` are in the form by themselves, and are checked
  and stored with the company.
- **Fill in, leave out, step in:** the events `onConfigBoxCompanyFromRequestDraft`, `onConfigBoxCompanyFromRequestFields`,
  `onConfigBoxBeforeCompanyFromRequest` and `onConfigBoxAfterCompanyFromRequest`, see
  [the event catalog](com_configbox_events_and_observers.md#back-office).
- **Scripts:** the dialog sends `cb:company-form-ready` (`detail.form`, `detail.row`) once it is open.

The list says how many requests were declined, in `p.cb-requests-declined-count`, and nothing while there are none.
The counts as words, singular or plural, come from `ConfigboxViewCompanies::getCountText($kind)` (`sales_partner`,
`direct_customer`, `suspended`, `rejected`; keys `COMMERCE2_COUNT_*`), so an override of `templates/companies/default.php`
gets them too.

## 4. The Recommendations screen

`controller=adminchatrecommendations` shows a list with tabs, and a page per recommendation (`&rec=<id>`).
Every part below is a file of its own in `templates/adminchatrecommendations/`, so a store overrides only
the one it changes:

| Part | What it is |
|---|---|
| `default.php`, `content.php` | the frame; the tabs with the open one's part |
| `todo.php`, `vendor.php`, `demand.php`, `assistant.php` | one tab each |
| `agent.php`, `connect.php` | the strip with the back office's assistant and, for an agent of one's own, the MCP address (`[data-cbr-agent-own]`, `[data-cbr-agent-address]`); the dialog for an agent of one's own |
| `selection.php`, `selectiondialogs.php`, `selectionhint.php` | the buttons for ticked recommendations, the question each asks first, the line shown when there is no strip |
| `pills.php`, `filters.php` | the shortcuts with their numbers and the filters in use; the dialog with the other filters |
| `list.php`, `group.php`, `row.php`, `meters.php` | the list, one group, one row (`$this->rowItem`), the two meters |
| `page.php`, `detail.php` | the page of one recommendation; what every save puts in place again |
| `track.php`, `actions.php`, `dialogs.php` | the steps, the buttons, the questions they ask first |
| `said.php`, `brief.php`, `activity.php`, `side.php`, `vendorform.php` | the visitors' words, the developer's brief, what happened so far, the column at the side, the text for the software vendor |
| `foldin.php`, `relay.php`, `create.php` | analysed conversations to bring in, what would be sent, a recommendation of one's own |
| `panel.php` | the dashboard's "Your recommendations" |

Events (observer folder, see the overview):

| Event | Arguments | For |
|---|---|---|
| `onConfigboxGetRecommendationTabs` | `&$tabs, $view` | a tab of your own: `label`, `count` (null for none), `url`, `template` (the part it renders) |
| `onConfigboxGetRecommendationGroups` | `&$groups, $items, $view` | other groups, or another order |
| `onConfigboxGetRecommendationSelectionActions` | `&$actions, $view` | a button for ticked recommendations: `label`, `icon`, `class` and either `dialog` (it asks first, then posts `recommendation_ids` and `note` to its `task`) or `prompt` (a message for the back office's assistant, `{numbers}` stands for the ticked ones) |
| `onConfigboxGetRecommendationFlags` | `&$flags, $rec` | what stands out in a row and on the page: `key`, `label`, `icon`, `kind` (`danger`, `warning`, `info`) |
| `onConfigboxGetRecommendationFacts` | `&$facts, $rec` | the list "Details": label => HTML |
| `onConfigboxGetRecommendationStatusDialog` | `&$dialog, $status, $rec` | what a status asks first; `required` holds the sentence said when nothing was written, `''` makes it optional, null asks nothing |
| `onConfigboxCheckRecommendationChange` | `&$issues, $change, $rec, $data` | refuse a change: field name => sentence, shown at that field |

- **Fields of your own** (`model_property_customization/chatrecommendations.php`) appear under "Details"
  without an override.
- **JavaScript:** every save is a form `[data-cbr-form="<task>"]`; the answer takes the place of what is
  shown, no page is loaded. Two bubbling events tell your code: `cbr:saved` (`detail`: `task`, `id`, `data`) and
  `cbr:list`.
- **Styles:** `assets/css/recommendations.css`, classes `cbr-*` on `--cb-*` tokens.
- **Texts:** `RECOMMENDATION_*` and `RECOMMENDATIONS_*`. The message both assistants get is
  `RECOMMENDATIONS_AGENT_PROMPT`, the one for ticked recommendations `RECOMMENDATIONS_AGENT_PROMPT_SELECTED`, so a
  store gives its own instructions in `overrides.ini`. Any back-office template can offer the panel a message:
  a button with `data-cb-assistant-prompt="..."` opens it with that text in the box.

An override of the former `overview.php` is no longer used: what it showed is now in `todo.php`, `pills.php`
and `foldin.php`.

## 5. The Conversations pages

`controller=adminchatconversations` shows the list (`filter_source=human` or `agent` is the tab), and a page per
conversation (`&task=edit&id=<id>`). Every part is a file of its own.

In `templates/adminchatconversations/`:

| Part | What it is |
|---|---|
| `default.php`, `tabs.php` | the frame; the tabs "Visitors" and "Customers' AI agents" |
| `learning.php` | the line above the list: how many conversations are waiting to be read, or why none are |
| `figures.php` | the four figures, each a link to those who got that far |
| `filters.php`, `signals.php`, `chips.php` | search, period, product or customer; what can be ticked under "What happened"; the filters in use |
| `list.php`, `row.php`, `agentrow.php` | the list by days; one row for a visitor and one for an AI agent (`$this->rowItem`) |
| `nothing.php`, `nomatch.php` | no conversation yet; none that matches |

In `templates/adminchatconversation/`:

| Part | What it is |
|---|---|
| `default.php`, `crumbs.php`, `head.php` | the frame; the way back and to the neighbours; the heading |
| `lessons.php`, `lessonsread.php` | the box "What it taught us", which reading it again puts in place alone; what it says once it is read |
| `flow.php`, `flowitem.php` | what happened, one item after the other (`$this->flowItem`) |
| `reached.php`, `ended.php`, `result.php`, `who.php`, `details.php` | the column at the side |
| `reports.php` | what an AI agent told the store |
| `everything.php`, `wordforword.php`, `agentwordforword.php` | every step, folded away |

Events (observer folder, see the overview):

| Event | Arguments | For |
|---|---|---|
| `onConfigboxChatJournalSignals` | `&$groups, $source` | what can be ticked under "What happened": groups of `title` and `options` (key => label). The keys are those of `ConfigboxModelChatConversations::getJournalSignals()`; for a condition of your own, add it there in a model of yours |
| `onConfigboxChatJournalFlags` | `&$flags, $conversation` | what a row says went wrong: `key`, `kind` (`danger`, `warning`, `info`), `icon`, `label` |
| `onConfigboxChatConversationFlow` | `&$flow, $conversation` | what the page tells: items of `type` (`place`, `visitor`, `assistant`, `did`) as `addFlow()` describes them |
| `onConfigboxChatConversationDocument` | `$conversationId, $type, $documentId` | a `quote`, an `order` or a `host_order` (the host shop's own order, `$documentId` its number) came out of a conversation; once per conversation and document |

- **Styles:** `assets/css/conversations.css`, classes `cbc-*` on `--cb-*` tokens.
- **JavaScript:** `assets/javascript/adminChatConversation.js`. A link with `data-cbc-load` loads the list in place.
- **Texts:** `CHAT_JOURNAL_*`, `CHAT_SIGNAL_*`, `CHAT_STAGE_*`, `CHAT_LESSONS_*`, `CHAT_TALK_*` (visitors), `CHAT_SESSION_*`
  and `CHAT_AGENT_*` (AI agents).

## 6. Searchable filters on Agent activity

A filter select with `data-cb-searchable="1"` in `templates/agentactivity/default.php` is turned into a searchable
picker (Tom Select) by `configbox/agentActivity`; Clear filters empties it too. The Company filter (`actor`) offers
the companies (`c:<id>`), then in the group "Customers without a company" (`AGENTLOG_FILTER_NO_COMPANY`) the people
who acted for no company (`u:<id>`); a link that names any person still filters on them. The template's `$select`
closure takes such groups as label => value prefix, and a `$details` map (value => second line, rendered as
`data-detail` and shown under the name in the picker). The companies' second line comes from
`ConfigboxAgentLogHelper::getActorDetails()`: partner code and town, or `AGENTLOG_COMPANY_GONE` for a company the log
names that no longer exists - two companies of the same name stay apart.

## 7. Webhooks: the links to the data shapes

Each event of a webhook's event picker links to its payload in the webhook reference, and the Webhooks screen to the
reference itself. The address is `ConfigboxWebhookEvents::getReferenceUrl($eventKey)` -
`ConfigboxWebhookEvents::REFERENCE_URL` + `/<group page>#<event anchor>`. **The address itself cannot be changed
by a store:** it is the vendor's published reference, the same for every store, and core classes cannot be shadowed
from the customization folder. Hide or restyle the links with CSS. The link is `a.cb-webhook-event-docs` (in the property template `webhookevents`); the customer webhooks screen links
`a.cb-customer-webhooks-data-shapes` to the store's own reference page.

## 8. Commerce, Payments

The list of Commerce payments (`controller=commercepayments`, `ConfigboxViewCommercePayments`) is a standard Kenedo
listing over `ConfigboxModelCommercePayment` (`#__cbx_payment`); it is read-only, its write tasks are refused.

| What | How a store changes it |
|---|---|
| Columns | The model's properties with a `positionList`: `created_at` (Date), `order_id`, `provider_key`, `amount`, `status`, `transaction_id`. Add, hide or move one in `model_property_customization/commercepayment.php` (see [custom properties](com_configbox_custom_properties.md)); a property of the store's own with a `positionList` becomes a column |
| Cells | `order_id` is drawn by `ConfigboxCommerceHelper::getPaymentOrderListValue()` (`a.cb-payment-order-link[data-order-id]`, to the order page), `provider_key` by `getPaymentProviderListValue()` (the provider's title), `transaction_id` by `getPaymentReferenceListValue()` (`span.cb-payment-provider-ref`); point a property's `listValue` at a callable of the store's own to draw it differently |
| Status badges | `ConfigboxCommerceEnums::paymentStatusBadges()`, a `badges` map on the `status` property - change it in the property customization |
| The classic payments notice | Template part `commercepayments/classicpayments` (`div.cb-classic-payments-notice[data-classic-payments]`, link `a.cb-classic-payments-open` to `adminpayments`); uses `$this->classicPaymentCount`, `$this->urlClassicPayments`. Override it in `templates/commercepayments/classicpayments.php` |
| Texts | `PAYMENTS_LEDGER_TITLE`, `COMMERCE2_PAYMENTS_LIST_DATE`, `COMMERCE2_PAYMENTS_LIST_PROVIDER_ID`, `COMMERCE2_PAYMENTS_CLASSIC_NOTICE`, `AGENT_ORDERS_OPEN` in `overrides.ini` |
| Styles | In `custom.css`: the cells `td.cb-cell-<property>` (Date, order, provider and amount do not wrap), `.cb-payment-order-link`, `.cb-payment-provider-ref` (the provider's id, cut to `--cb-payment-ref-width`, default `14ch`; the whole id in its `title`) |

The menu entry is `commercepayments` in the Commerce group (`Store\BackOffice\Menu\CommerceMenu`); see
[the admin menu](com_configbox_admin_menu.md) to move or hide it.

## See also

- [Sales territories map](com_configbox_sales_territories_map.md)
- [Quote, order and company screens](com_configbox_back_office_documents.md)
- [Breaking changes log](../migration-to-cb4/breaking-changes-log.md)
