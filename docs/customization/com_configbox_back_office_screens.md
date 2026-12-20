# Customization — Back-office screens: lists, the dashboard, account requests, Recommendations

What a store can change on the back-office screens reworked on 2026-12-18 — the list filters, the dashboard's
first cards, the account request cards, the Recommendations head, the agent activity filters and the webhooks'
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

## 2. The dashboard's first cards

| Part | Shows | When |
|---|---|---|
| `templates/admindashboard/territories.php` | the card "Sales by territory": the territory map, opened on the sales trend, and a link to the map's own screen | Commerce on, sales partners on, and the user may open the map (`ConfigboxViewAdmindashboard::mayShowTerritoryMap()`) |
| `templates/admindashboard/pulse.php` | the classic checkout's "Store at a glance" band (its orders and net value in 30 days, customers, published products, 12 weeks of carts, quotations and orders) | Commerce off only - with Commerce on the Commerce panel says it all |

The territories part prints `$this->territoryMapHtml` (the map the view built) and links to `$this->urlTerritoryMap`.
The map is `ConfigboxViewSalesPartnerMap` with two properties a caller can set before `getHtml()`:

| Property | Default | What it does |
|---|---|---|
| `$embedded` | `false` | part of another screen: no title bar, no table of territories, the details panel keeps to a height and scrolls (`.cb-sales-partner-map-view--embedded`) |
| `$initialMode` | `'territories'` | the view the map opens on: `territories`, `partner`, `direct` or `trend` (a period without a period before falls back to `territories`) |

`$this->showClassicPanels` (the pulse band and the classic Latest orders card) and `$this->showTerritoryMap` are on
the dashboard view for a copied `default.php`.

## 3. Account request cards

Each kind of request has its card template, named by the request type registry
(`ConfigboxCommerce2CustomerArea::getRequestTypeRegistry()`, key `card`):

| Kind | Part |
|---|---|
| Sales partner | `templates/companies/partnerrequest.php` (until 2026-12-18 inline in `default.php`) |
| Direct customer | `templates/companies/companyrequest.php` |
| AI agent use | `templates/companies/agentrequest.php` |
| System access | `templates/companies/machinerequest.php` |
| Company details change | `templates/companies/changerequest.php` |

The part gets the request on `$this->request` and the likely company on `$this->requestSuggestedCompanyId`. Every
card has the same structure, and the same classes for styles:

| Selector | What it is |
|---|---|
| `form.cb-approval-card[data-request-type]` | the card (the form that is sent) |
| `.cb-approval-head` | the head: `.cb-approval-type` (badge), who, `.cb-approval-asked` |
| `.cb-approval-body` | the two sections, side by side from 1200 px |
| `.cb-approval-told`, `.cb-approval-decide` | "What they told you", "Your decision"; their titles `.cb-approval-section-title` |
| `dl.cb-approval-facts > .cb-approval-fact > dt + dd` | what they said, label and value |
| `.cb-approval-quote` (`.cb-approval-quote-label` above it) | their own words |
| `details.cb-fold.cb-approval-create`, `details.cb-fold.cb-approval-join` | the second way to decide, folded unless it is the likely one or the server refused its field |
| `.cb-approval-actions` | Decline and the note on what the person is told |

`configbox/accountRequests` needs, on a copied card: `form.cb-approval-card`, the field names (`company_name`,
`existing_partner_id`), `select.cb-approval-existing-partner`, `.cb-approval-use-similar[data-partner-id]` and
`.cb-approve-button`. Keep an approve button first among the submit buttons: Enter in a field presses the first.

The request list does not repeat the companies' counts; it says how many requests were declined, in
`p.cb-requests-declined-count`, and nothing while there are none. The counts as words, singular or plural, come
from `ConfigboxViewCompanies::getCountText($kind)` (`sales_partner`, `direct_customer`, `suspended`, `rejected`;
keys `COMMERCE2_COUNT_*`), so an override of `templates/companies/default.php` gets them too.

## 4. The Recommendations head

`templates/adminchatrecommendations/overview.php` is the card above the list: "Waiting for you" (the shortcuts
`a.cbr-callout[data-cbr-callout]`; for journal readers the number waiting), "Last 30 days" (`[data-cadv-band]` on
the card, `[data-cadv-band-figure]`, the links `[data-cadv-open-section]`), and as its footer who the
recommendations go through (`.cbr-mode`) and folding in (`.cadv-reconcile-bar`, `[data-cadv-reconcile]`). The
scheduled analysis' notice comes before the card.

## 5. Searchable filters on Agent activity

A filter select with `data-cb-searchable="1"` in `templates/agentactivity/default.php` is turned into a searchable
picker (Tom Select) by `configbox/agentActivity`; Clear filters empties it too. The Company filter (`actor`) offers
the companies (`c:<id>`), then in the group "Customers without a company" (`AGENTLOG_FILTER_NO_COMPANY`) the people
who acted for no company (`u:<id>`); a link that names any person still filters on them. The template's `$select`
closure takes such groups as label => value prefix, and a `$details` map (value => second line, rendered as
`data-detail` and shown under the name in the picker). The companies' second line comes from
`ConfigboxAgentLogHelper::getActorDetails()`: partner code and town, or `AGENTLOG_COMPANY_GONE` for a company the log
names that no longer exists - two companies of the same name stay apart.

## 6. Webhooks: the links to the data shapes

Each event of a webhook's event picker links to its payload in the webhook reference, and the Webhooks screen to the
reference itself. The address is `ConfigboxWebhookEvents::getReferenceUrl($eventKey)` -
`ConfigboxWebhookEvents::REFERENCE_URL` + `/<group page>#<event anchor>`. **The address itself cannot be changed
by a store:** it is the vendor's published reference, the same for every store, and core classes cannot be shadowed
from the customization folder. Hide or restyle the links with CSS. The link is `a.cb-webhook-event-docs` (in the property template `webhookevents`); the customer webhooks screen links
`a.cb-customer-webhooks-data-shapes` to the store's own reference page.

## See also

- [Sales territories map](com_configbox_sales_territories_map.md)
- [Quote, order and company screens](com_configbox_back_office_documents.md)
- [Breaking changes log](../migration-to-cb4/breaking-changes-log.md)
