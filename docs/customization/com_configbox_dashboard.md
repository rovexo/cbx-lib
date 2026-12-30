# Customization — The dashboard: "Waiting for you", the figures, the assistant's box

> **Scope:** the back office's start screen (`controller=admindashboard`) · **Audience:** developers of a store ·
> **Since:** the redesign of December 2026

The dashboard is one personal list, **Waiting for you**, with the store's figures beside it. Above the list is a
headline saying how much waits, and the box *Ask about your store* when the back-office assistant is set up. At the
bottom there is a line *Your store* (setup, health, licence, server, catalog, updates, news).

A store can change any part of it without editing core: add kinds of rows to the list, change or remove rows, override
every part, restyle it and react to its filter in JavaScript.

## 1. The rule of the list: only what this person may decide or fix

A row shows only to someone who may act on it, and the headline and tab counts follow the same rule:

| Kind | Key | Who sees it |
|---|---|---|
| Approvals: account requests, AI agent use, access for systems, changed company details, quotes waiting for prices | `approvals` | whoever may decide that kind: the approvers of the store (`ConfigboxApprovals::getPending()`, `mayDecideKind()`), and for prices whoever may price quotes |
| Orders not confirmed yet, orders not paid | `orders` | whoever may open the quotes and orders (`ConfigboxCommerce2Dashboard::mayShow()`) |
| Quotes sent and not answered | `quotes` | the same |
| Recommendations | `recommendations` | whoever has recommendations to act on (`ConfigboxRecommendationWorkflow::maySeeList()`) |
| Store setup | `setup` | whoever may change the settings (`ConfigboxBackOfficePermissions::canEditSettings()`) |
| Health: problems, warnings, tips | `health` | the same |
| Tax exemptions that expired or are about to | `taxexemptions` | whoever may open the exemptions |

A regional sales manager gets the rows of their own sales partners only. A kind of your own has to keep to this
rule as well: return nothing to a person who cannot act on it.

**Where the host shop owns the checkout** (Magento: `ConfigboxCommerce2Settings::hostOwnsCheckout()`), every ConfigBox
order mirrors one of the host's, and the host confirms, ships and collects it. There the `orders` kind returns
nothing, *Open work, by stage* shows only the quotes' two stages, and the `quotes` row says how much is in quotes the
customers have not ordered yet (`DASHBOARD_QUEUE_QUOTES_OPEN`) instead of waiting for them to accept. The Magento
module also drops `orders` through `onConfigboxDashboardQueueKinds` (its `di.xml` item `dashboardQueue`). A store that
wants order rows there anyway adds a kind of its own under another key (section 2): a custom file with a shipped
kind's key is skipped.

## 2. A kind of rows of your own

Put a file in the customization folder:

```
dashboard_queue_kinds/<key>.php      class CustomDashboardQueueKind<Key>
```

`<key>` is lowercase letters, digits and `_`. The class name is the key in CamelCase without the `_`:
`stock_alerts.php` holds `CustomDashboardQueueKindStockAlerts`. A file with the key of a shipped kind (`orders.php`)
is skipped and logged; to replace or remove a shipped kind, use the event `onConfigboxDashboardQueueKinds` (section 3).

```php
<?php
defined('CB_VALID_ENTRY') or die();

class CustomDashboardQueueKindStockAlerts extends ConfigboxDashboardQueueKind {

	/** Where the kind's rows go among the others: the shipped kinds use 10 to 70 */
	public function getOrdering() {
		return 80;
	}

	/** @return object[] The rows for the signed-in user - none for someone who cannot act on them */
	public function getItems() {

		if (!ConfigboxBackOfficePermissions::canEditSettings()) {
			return array();
		}

		$item = $this->newItem('boards');
		$item->tab = 'warehouse';                 // a tab of your own, or TAB_SALES, TAB_ACCOUNTS, TAB_STORE
		$item->urgency = self::URGENCY_TODAY;     // URGENCY_TODAY, URGENCY_WEEK, URGENCY_LATER
		$item->tone = 'critical';                 // critical, warning, info: the dot's colour
		$item->label = KText::_('STOCK_ALERT_LABEL', 'Warehouse');
		$item->title = KText::_('STOCK_ALERT_TITLE', 'Three boards are short');
		$item->actionLabel = KText::_('STOCK_ALERT_ACTION', 'Order boards');
		$item->actionUrl = 'https://erp.example.com/purchasing';
		return array($item);
	}
}
```

What a row holds (`newItem($key)` fills the defaults):

| Field | What it is |
|---|---|
| `key`, `kind` | `<kind>-<key>` and the kind's key; the row carries them as `data-queue-item` and `data-queue-kind` |
| `tab` | the filter tab (`data-tab`); a tab of your own is named by the text `DASHBOARD_QUEUE_TAB_<TAB>` (for `warehouse`: `DASHBOARD_QUEUE_TAB_WAREHOUSE`), set it in `overrides.ini` |
| `urgency` | `today`, `week`, `later`: the group the row is in |
| `tone` | `critical`, `warning`, `info` |
| `label`, `meta` | the small line above the title: what it is, and how long it waits (`self::getAge($storedTime)`) |
| `title`, `subtitle` | the row's two lines |
| `count` | a number beside the title, shown from 2 on |
| `actionLabel`, `actionUrl`, `actionPrimary`, `actionAttributes` | the button on the right; `actionPrimary` makes it the filled one (use it for today's rows); `actionAttributes` are extra attributes of the link |
| `detailPart`, `detail` | what opens under the row: the part `detailPart` of the dashboard, which finds `detail` in `$this->queueDetail` |
| `expanded` | open from the start |
| `cssClass` | classes of your own on the row |

`self::formatMoney($amount)` writes an amount in the store's currency.

## 3. Events

| Event | Arguments | What for |
|---|---|---|
| `onConfigboxDashboardQueueKinds` | `&$kinds` (key => `ConfigboxDashboardQueueKind`) | add, replace or remove kinds before they are asked for their rows |
| `onConfigboxDashboardQueueItems` | `&$items` (the rows, in their order) | change, reorder or remove rows of any kind, e.g. move a kind to another tab or a row to another group |

A kind that throws an exception is left out and logged (`KLog`, level error): one broken kind does not take the
dashboard down. A kind file with a bad name or without its class is skipped and logged as a warning.

## 4. The parts

Each is a template of `admindashboard`, overridden as `templates/admindashboard/<part>.php` in the customization
folder ([Overriding views and templates](com_configbox_overriding_views_and_templates.md)):

| Part | What it is | Reads |
|---|---|---|
| `default.php` | the whole screen: notices, `greeting`, the layout with `queue` and `figures`, *All figures*, `status` | everything below |
| `greeting.php` | the headline and the line under it; draws `logo` beside the headline, and `ask` when the assistant is set up | `$this->queueCount`, `$this->queueTodayCount`, `$this->summaryLine`, `$this->assistantReady` |
| `logo.php` | the CBX logo at the right of the band. Your own picture here, or an empty file for none | |
| `ask.php` | the box *Ask about your store* and the questions offered under it | `$this->assistantSuggestions` |
| `queue.php` | the card *Waiting for you*: tabs, the groups, the empty state | `$this->queueGroups`, `$this->queueTabs` |
| `queue_item.php` | one row; draws its `detailPart` | `$this->queueItem` |
| `queue_list.php` | a detail: a short list with a link each (approvals, tax exemptions); a line without `url` closes it ("and 3 more") | `$this->queueDetail` (objects with `title`, `subtitle`, `meta`, `url`, `linkLabel`) |
| `queue_issue.php` | a detail: one health finding (problem, what follows, solution, who can fix it) | `$this->queueDetail` |
| `queue_recommendations.php` | a detail: the recommendations' panel | `$this->queueDetail` (HTML) |
| `setup.php`, `setup_step.php`, `setup_check.php` | the store setup, the detail of the row `setup` | see [The setup assistant](com_configbox_setup_assistant_steps.md) |
| `figures.php` | *Last 30 days* (four figures with their trend), *Open work, by stage*, *Who sells* | `$this->figures` (`kpis`, `stages`, `split`) |
| `status.php` | the line *Your store* with System and News folded | `$this->setupProgress`, the health lists, the licence, `$this->serverStats`, `$this->catalogCounts` |
| `pulse.php` | the classic checkout's band, where Commerce is off | |
| `ossthreshold.php` | the One-Stop Shop threshold, beside the figures | see [Taxes](com_configbox_taxes.md) |

Where Commerce is on, *All figures* under the list opens the Commerce panel (quotes and orders by status, the trend,
the latest documents): the view `commerce2dashboard` and its own parts.

`renderView()` passes no local variables on: what a part needs is on `$this`. Set your own values in the part that
draws the other before calling it, the way `queue_item.php` sets `$this->queueDetail`.

## 5. Styles

Everything is drawn with classes and the back office's `--cb-*` tokens, in the light and the dark scheme; override
them in `custom.css`. The main hooks:

| Class | What |
|---|---|
| `.cb-dash-hero`, `.cb-dash-hero-head`, `.cb-dash-hero-title`, `.cb-dash-hero-logo`, `.cb-dash-ask` | the band, its first line with the headline and the logo, and the box |
| `.cb-dash-layout`, `.cb-dash-main`, `.cb-dash-side` | the two columns (one below 1100 px) |
| `.cb-dash-queue`, `.cb-dash-queue-group[data-urgency]`, `.cb-dash-queue-item--critical/--warning/--info` | the list, a group, a row by tone |
| `.cb-dash-queue-tab[aria-pressed]` | a filter tab |
| `.cb-dash-kpi`, `.cb-dash-stage`, `.cb-dash-split` | the figures |
| `.cb-dash-store`, `.cb-dash-store-chip[data-status]` | the line *Your store* |

## 6. JavaScript

The dashboard's behaviour is the module `configbox/dashboard`. It listens on `document` (so it works for
rows a store adds later as well):

| Hook | What happens |
|---|---|
| `.cb-dash-queue-toggle` (`aria-expanded`, `aria-controls`) | opens and closes a row's detail |
| `.cb-dash-queue-tab[data-tab]` | shows the rows of that tab, hides empty groups and updates their counts |
| `form.cb-dash-ask`, `.cb-dash-ask-suggestion[data-ask]` | opens the assistant and sends the question |
| `.cb-dash-open-allfigures` | opens *All figures* |

After a tab is chosen the list fires `cbx:dashboard-queue-filter` (bubbling, `detail.tab`):

```js
document.addEventListener('cbx:dashboard-queue-filter', (event) => {
	console.log('Showing', event.detail.tab);
});
```

## 7. The assistant's box

The box shows only where the back-office assistant is set up (`ConfigboxAdminAssistantHelper::isConfigured()`: the
AI add-on, the assistant switched on and a model that can be reached); it is never there for a regional sales
manager. To hide it anyway, override `ask.php` with an empty file. The questions under it are the texts
`DASHBOARD_ASK_FIRST`, `DASHBOARD_ASK_TREND`, `DASHBOARD_ASK_QUOTES` and `DASHBOARD_ASK_STORE`.

## 8. What changed with the redesign

- The cards "Your recommendations", "Account requests", "Tax exemptions", "Health" and the setup card are now rows
  of the list. Their parts `setup`, `setup_check` and `setup_step` are still used (as the setup row's detail); the
  parts `taxexemptions.php` and `territories.php` are removed, and an override of them has no effect.
- The territory map is no longer on the dashboard; *Open the map* beside *Who sells* opens its screen.

Tested by the journey D13 (`tests/journeys/specs/d13-the-dashboard-shows-each-person-their-work.spec.ts` in the Joomla
project), which adds a kind of its own through the customization folder.
