---
sidebar_label: "Conversion tracking"
description: "What the storefront puts into the dataLayer, which identifiers products carry, and how a store adds events, fields and destinations of its own."
---

# Customization — Conversion tracking

> **Audience:** web developers of a store and whoever sets up its tags · **Code:** `helpers/tracking.php`
> (`ConfigboxTracking`), `assets/javascript/tracking.js` (`configbox/tracking`), `observers/ConversionTracking.php`,
> `helpers/trackingidentifiers.php` · **Settings:** Settings > Connections and tracking > *Conversion tracking* ·
> **Story:** D17 (`tests/journeys`)

One event goes to up to three places: the page's `dataLayer` (Tag Manager and every tag in it), the store's own
record (`#__cbx_tracking_events` (old name `#__configbox_tracking_events`)) and, if the store chose so, from the server to Google Analytics or a
server-side Tag Manager container.

## 1. What is in the dataLayer

```js
dataLayer.push({ ecommerce: null });
dataLayer.push({
	event: 'add_to_cart',
	event_id: '…',              // the same in the browser, the record and the server's message
	ga4_sender: 'browser',      // or 'server': let the GA4 tag fire for 'browser' only
	sales_channel: 'direct',    // or 'sales_partner'
	customer_group: 'Trade', buyer_role: 'direct', buyer_type: 'company',
	user_id: '42',              // signed in, and only after consent to statistics
	ecommerce: { currency: 'EUR', value: 100, items: [{ item_id: 'oak-table-42', item_name: 'Oak table', … }] }
});
```

| Event | When | Reported by |
|---|---|---|
| `view_item_list`, `select_item` | a product list shows, also another category or the products "Show more" adds (only those); a product is opened from it | browser |
| `view_item` | a product page or the configurator opens | browser |
| `configure_start`, `configure_page`, `configure_complete` | first own selection, another page, everything required answered | browser |
| `add_to_cart`, `remove_from_cart` | | server, pushed on the visitor's page |
| `view_cart`, `begin_checkout`, `add_shipping_info`, `add_payment_info` | cart and checkout | browser |
| `purchase` | paid; without online payment: placed or marked paid, as the store chose | server |
| `quote_request_start` | the page or the dialog that asks for a quote opens | browser |
| `refund`, `generate_lead`, `quote_accepted` | refunded, quote requested, quote accepted | server |
| `login`, `sign_up`, `save_cart` | | server or browser |

- `buyer_role` is who acts (`guest`, `direct`, `sales_partner`), `sales_channel` whose sale it is. A customer who
  accepts a sales partner's quote is `direct` in the channel `sales_partner`.
- Amounts are net. Someone who may not see prices gets no `value` and no `price`; a partner's purchase prices never
  reach the page.
- Tag Manager's *Send ecommerce data* works only for event names Google knows. For the others (quotes, `configure_*`, your
  own) the tag has to name `ecommerce.value`, `ecommerce.currency` and `ecommerce.transaction_id`; the tag the Google
  set-up creates does. Google leaves the products out of those events.
- `quote_request_start` and `configure_*` are no names of Google's: they need the tag described here, or one of your own.
- What the server knows first (a payment) is pushed on the same visitor's next page, once per tab, with the same `event_id`; it waits until the page has confirmed it.
  Use `event_id` where a tag asks for an event ID to count an action only once.

### Tag Manager is on the website already

The normal case, and the default: the setting *Who loads Tag Manager* stays on *My website does already* and the store
only pushes. It does not matter who comes first: what is pushed before Tag Manager arrives waits in the data layer.

- A Tag Manager code with a data layer of another name (`&l=siteLayer`): enter that name under *Name of the data layer*.
  Consent commands and events then go there (`server.config.tracking.dataLayer`).
- If the store is to load Tag Manager and the same container is on the page already, it does not load it again.
- Now and then a visitor's page tells the store whether it has the container: once, twice, or another one instead. The
  Google set-up shows it (`ConfigboxTracking::getTagManagerSighting()`, no data about the visitor). A page without Tag
  Manager says nothing, since an ad blocker or an unanswered cookie banner looks the same.

### On Magento

Cart, checkout, orders and category pages are Magento's. ConfigBox sends no `view_item_list`, `select_item`, `add_to_cart`,
`remove_from_cart`, `view_cart`, `begin_checkout`, `add_shipping_info` or `add_payment_info` there, and a Magento order brings no
`purchase`: Magento's own Google modules report those, so nothing counts twice. The product page, the configurator and
quotes work as described here. An order that ConfigBox itself makes, for example when an assistant accepts a quote, does bring a
`purchase` from the server.

## 2. Identifiers of products and lists

Products, product lists and customer groups have a group *Conversion tracking*. The Tracking ID and name are filled in
once from the title and never follow it again ("Oak table", number 42: `oak-table-42`); a copy gets its own. One that
is empty all the same, such as after an import, is filled in at the first event.

| Field | In the item as | Meant for |
|---|---|---|
| Tracking ID | `item_id` | GA4, and the product ID of the Google, Meta and Pinterest catalogues. 1-50 characters |
| Tracking name | `item_name` | |
| Item group ID | `item_group_id` | Google and Meta catalogues; must differ from every Tracking ID |
| Category path | `item_category` … `item_category5` | five levels, separated by ` > ` |
| Google product category | `google_product_category` | the number from Google's list |
| LinkedIn conversion ID | `linkedin_conversion_id` | LinkedIn knows conversion rules, not products |

## 3. Changing and adding

**Fields.** Add your own to products or lists with `model_property_customization/products.php`
([Extending stock models](com_configbox_extending_stock_models.md)) and put them into the items with
`onConfigboxTrackingViewData`.

**Events.** The observer events, all in `custom_observers`:

| Event | Arguments | Use |
|---|---|---|
| `onConfigboxTrackingEvent` | `(&$event)` | change an event before it is recorded, or set it to `null` to drop it |
| `onConfigboxTrackingEventNames` | `(&$names)` | allow an own event name from the browser |
| `onConfigboxTrackingViewData` | `(&$data, $viewName, $view)` | change what a view puts on its wrapper |
| `onConfigboxTrackingDestinations` | `(&$destinations)` | add or remove destinations |
| `onConfigboxTrackingSummarySteps` | `(&$steps)` | which events the table above the back office's list counts, see section 6 |
| `onConfigboxTrackingTabs` | `(&$tabs)` | add a tab (controller => title) to the back office's Conversion tracking |
| `onConfigboxGoogleSetupDefinitions` | `(&$definitions)` | what the Google set-up creates, see section 6 |
| `onConfigboxGoogleSetupEndpoints` | `(&$endpoints)` | other addresses for Google's sign-in and APIs, e.g. a proxy |
| `onConfigboxBeforeGaMeasurement` | `(&$payload, $documentId, $eventName)` | change the server's message; `null` sends nothing |

`onConfigboxTrackingEvent` changes the record and the server's message, not what the page pushes. For the page:

```js
document.addEventListener('cbx:tracking-event', (event) => {
	if (event.detail.name === 'view_cart') { event.preventDefault(); }   // dropped
	else { event.detail.params.shop = 'north'; }                         // changed
});
```

**An event of your own** from your own script; the server records it once its name is allowed:

```js
cbrequire(['configbox/tracking'], (tracking) => tracking.track('download_brochure', { file: 'oak.pdf' }));
```

**A view of your own** overrides `getTrackingData()` and returns `events` (name, params) and `products`. It travels on
the wrapper (`data-cb-tracking`), so an overridden template keeps it.

**A destination of your own** for the server: `tracking_destinations/<key>.php` in the customization folder. It shows
under *Send to*.

```php
<?php
defined('CB_VALID_ENTRY') or die();
class CustomTrackingDestinationMyhub extends ConfigboxTrackingDestination {
	public function getTitle() { return 'My hub'; }
	public function isConfigured() { return true; }
	/** @return string '' when it was taken, else what went wrong (shown in the back office - never a secret) */
	public function send($row, array $params) {
		return $this->postJson('https://hub.example.com/events', array('name' => $row->event_name, 'params' => $params));
	}
}
```

Extend `ConfigboxTrackingDestinationGa4` instead to get Google's message from `buildPayload($row, $params)`. The key
is lowercase letters, digits and underscores; `my_hub` becomes the class `CustomTrackingDestinationMyHub`.

## 4. Consent

See [Cookie consent](com_configbox_cookie_consent.md). In short: pushes are not held back, Tag Manager's consent checks
decide which tag fires; without consent to statistics the record keeps the event without a person, and the server
sends nothing.

## 5. Sending from the server

Events wait in the record (`send_status`: `none`, `queued`, `sent`, `failed`, `skipped`) and are sent by
`configbox:tracking:send`. An event without Google's client ID (cookie `_ga`) is `skipped`: Google asks not to make one
up. Google answers "received" to anything, so `sent` does not mean understood: check in GA4's DebugView.

One failed event can be sent again on its page (`ConfigboxTracking::sendAgain()`), while Google still takes it.

## 6. The back office

**Events** (controller `admintrackingevents`, model `trackingevents`, read-only). Add or change columns with
`model_property_customization/trackingevents.php`; a `listValue` callback draws a cell; `canSortBy` with
`sortExpression` sorts by what the cell shows. Parts, each to be overridden alone:

| View | Parts |
|---|---|
| `admintrackingevents` | `default`; above the list `notice`, `filters`, `activefilters`, `summary`; `listempty`, `listfooter` |
| `admintrackingevent` (one event) | `default`, `sending`, `summary`, `items`, `links` (to a product or list, in both), `raw` |
| `admintrackingtabs` | `default` |
| `admingooglesetup` | `default`; the steps `connect` (with `connectform`), `targets`, `entries` (with `entrylist`), `publish`; `manual`; in place of the steps `finished` (with `website`) or `ended` |

Name an event of your own in the list with `onConfigboxTrackingEventLabels(&$labels)` (event name => label). The table
above the list counts five steps by who sold; change them with `onConfigboxTrackingSummarySteps(&$steps)` (event names in order):

```php
function onConfigboxTrackingSummarySteps(&$steps) {
	array_splice($steps, 2, 0, array('configure_complete'));
}
```

**Google set-up** (`ConfigboxGoogleSetup`). One list, `getDefinitions()`, drives the check, the creating, the
instructions and the container file. A dimension of your own:

```php
function onConfigboxGoogleSetupDefinitions(&$definitions) {
	$definitions['dimension_showroom'] = array('system' => 'ga4', 'kind' => 'dimension',
		'title' => 'Showroom', 'parameter' => 'showroom', 'scope' => 'EVENT');
}
```

Kinds: `dimension` (`scope` USER or EVENT), `key_event`, `variable`, `trigger`, `tag` (the last three with `body` in the form of
the Tag Manager API; `trigger` names the entry a tag fires on). Existing entries are recognised by parameter or
name and never changed. The connection is one row in `#__cbx_tracking_google` (old name `#__configbox_tracking_google`); secret and tokens are encrypted, and
[a changed site secret](../technical/com_configbox_cli_commands.md) re-encrypts them with the others. Not customizable: the
sign-in itself.

Google returns to `<store>/cbx-api/googlesetup/callback`. Tests use the stand-in `build/google-mock/server.php`
(development hosts only, never in a package).

## 7. From before

`configbox/ga` still exists for templates that call it and forwards to `configbox/tracking`. The settings *Use GA
e-commerce*, *Use GA Enhanced E-commerce* and *GA behavior for offline PSPs* are gone; migration 3.8.750 carried their
values over.
