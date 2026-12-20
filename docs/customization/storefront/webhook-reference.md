---
description: "The developer reference of customer webhooks at /cbx-api/v1/docs/webhooks: what it shows, its template parts, the OpenAPI file it is built from, its event, styles and what cannot be changed."
---

# The webhook reference

The page a customer's or a sales partner's developers read before they write a receiver for the
webhooks set up in the [customer area](customer-area.md#ai-agents) or the [sales partner
area](partner-area.md): every event a customer or partner can choose, every field with its type, example
bodies, the headers, what the receiver answers, the signature check with a PHP and a Node.js receiver, and
the `/v1/my` endpoints with their error answers. It names your store and leaves out what only you see. What
customers read about webhooks themselves: [Receive webhooks in your own software](../../customer-guide/receive-webhooks.md).

| | |
|---|---|
| **View** | `webhookdocs` (`ConfigboxViewWebhookdocs`), rendered by `ConfigboxCustomerWebhookDocs::renderPage()` |
| **Addresses** | `/cbx-api/v1/docs/webhooks` (the page) and `/cbx-api/v1/docs/webhooks/openapi.json` (OpenAPI 3.1: the webhooks and the `/v1/my` endpoints a receiver uses) |
| **Reached from** | **Documentation for developers** in the Webhooks panel of the AI agents tab (its head, the box with a new webhook's secret, the help fold), the **Import into your tools** card of the API reference (`/cbx-api/v1/docs`), the `/my/webhooks` descriptions in `openapi.json` |
| **Exists when** | Customer webhooks are on (**Settings › Commerce**, `customer_webhooks`) and the licence carries the AI add-on; otherwise 404. No sign-in; `noindex` like the API reference |
| **Language** | English, like the API reference. The link texts in the customer area are translated (`CWH_DOCS_LINK`, `CWH_DOCS_HINT`) |
| **Look** | A page of its own, without the website's template: the header of the API reference (`assets/css/api-docs.css`) and `assets/css/webhook-docs.css`. It follows the reader's system setting, light or dark |
| **Root element** | `body.cbx-api-docs.cbx-webhook-docs`; `header.cbx-webhook-docs-head`, `nav.cbx-webhook-docs-toc`, `main.cbx-webhook-docs-main` with one `section.cbx-webhook-docs-section#<part>` per part |
| **Scripts** | None (the page loads no script loader; "On this page" is a `<details>` fold) |
| **Data** | `ConfigboxCustomerWebhookDocs`: `buildWebhookDocument()` (the OpenAPI file), `getEvents()`, `getDeliveryFacts()`, `getHeaders()`, `getFieldRows()`, `getSample()`; the view puts them on `$this` (see its doc comments) |

## Template parts

`views/webhookdocs/tmpl/default.php` is the HTML document; it loads each section with
`$this->renderView('<part>')`. Copy one part to `customization/templates/webhookdocs/<part>.php` to change it
and keep the rest. A Joomla template override (`templates/<template>/html/com_configbox/webhookdocs/<part>.php`)
works too.

| Part | What it shows | Reads |
|---|---|---|
| `default` | The document: head, stylesheets, the parts below in this order | `pageTitle`, `stylesheets` |
| `header` | Your logo or name, title, version, "In short", where webhooks are set up, the OpenAPI file and the API reference | `logoUrl`, `storeName`, `document`, `facts`, `guideUrl`, `documentUrl`, `apiDocsUrl` |
| `toc` | "On this page" | `events`, `eventAnchors` |
| `answering` | What counts as taken and as failed, redirects, retries, the pause, repeated ids, order of arrival, delay, where it may send | `facts` |
| `headers` | The headers of a delivery (`tr[data-header]`) | `headers` |
| `signature` | The steps of the check and the two receivers (`pre[data-sample="php"]`, `[data-sample="node"]`) | `samples`, `facts` |
| `payload` | The fields every delivery has | - |
| `events` | The event index, then `event` once per event | `events`, `eventAnchors` |
| `event` | One event (`article.cbx-webhook-docs-event[data-event]`): when, `resource`, `changes`, `context`, an example body in a fold | `$this->event` (key, label, when, resource, partnerOnly, changes, changesNote, context, example) |
| `resources` | The quote, the order, money, a person or company, an address - `fields` once per table | `fieldTables` |
| `fields` | One table (`div.cbx-webhook-docs-shape[data-schema]`, rows `tr[data-field]`) with the marks "Sales partners only", "Missing until priced", "can be null" | `$this->fieldTable` (name, title, anchor, intro, rows), `tableAnchors` |
| `api` | Reading the current state, managing webhooks with a key (`tr[data-endpoint]`), the error answers (`tr[data-code]`) | `apiBaseUrl`, `endpoints`, `errors` |

`renderView()` passes no local variables on: a part reads `$this`. `$this->formatText()` escapes a text and
turns `` `code` `` into `<code>`; `$this->formatJson()` prints a value as escaped JSON.

## The OpenAPI file and the page's content

Both come from `ConfigboxCustomerWebhookDocs::buildWebhookDocument()`. Before it is served it goes through
the observer event **`onConfigboxGetCustomerWebhookDocument(&$document)`**
([Events & observers](../com_configbox_events_and_observers.md)): change a description, add an `x-` field or
an example, or remove an event your store does not use - the events of the page and its field tables follow
the file.

```php
// data/customization/custom_observers/MyStore.php
<?php
defined('CB_VALID_ENTRY') or die();

class ObserverMyStore {
	function onConfigboxGetCustomerWebhookDocument(&$document) {
		$document['info']['description'] .= ' Questions: integrations@shop.example.com.';
	}
}
```

Which fields a customer or partner receives is not decided here: the page shows what
`ConfigboxApiRepresentation` sends (its `PARTY_HIDDEN_*`, `PARTNER_ONLY_*` and `UNRELEASED_HIDDEN_*`
constants). A field a store adds to the API shows in the tables as soon as it is in the quote's or order's
schema.

## Styles

The page defines the `--cb-*` tokens for itself on `.cbx-api-docs.cbx-webhook-docs` with `light-dark()`;
set a token there in your own stylesheet to change a colour. The classes are flat (`.cbx-webhook-docs-*`, one
class per rule), so a rule in `custom.css` wins without `!important`. The page does not load the storefront's
`custom.css` (it is not a storefront page): add your stylesheet through the `default` part or by appending to
`$this->stylesheets` in an override of it.

## The samples

`views/webhookdocs/samples/receiver.php.txt` and `receiver.mjs.txt` are the two receivers - on this page and in
the customer area's help fold. They are plain files read by `getSample()`; the suite runs both against a real
delivery. To show other code, override the `signature` part (and `webhooks` in `agentaccess`) rather than the
files: the files are core and replaced on update.

## How long a paused webhook keeps its events

A customer webhook that is paused (or keeps failing) keeps its deliveries for 3 days
(`ConfigboxCustomerWebhooks::HOLD_DAYS`), then drops them as `expired`. To change the number, define the
constant in a system override (`data/customization/system_overrides/<anything>.php`):

```php
<?php
define('CBX_CUSTOMER_WEBHOOK_HOLD_DAYS', 7);
```

At least 2 days are kept whatever you set (`HOLD_DAYS_MIN`: a delivery's retries take about 1.6 days). The
reference, openapi.json and the customer's panel show your number.

## What cannot be changed

- **The language of the reference.** It is English, like the API reference and the API itself (field names,
  error codes); it is not run through `KText`. Override a part to write your own words in another language.
- **The facts it states** (timeout, retries, pause, headers) come from the sender's constants
  (`ConfigboxWebhookHelper`, `ConfigboxCustomerWebhooks`). They describe what the code does; changing them on
  the page alone would make the page wrong.
- **The address.** `/cbx-api/v1/docs/webhooks` is part of the API's routes.

## Tests

`tests/e2e-shared/specs/api/customer-webhook-docs.spec.ts` checks the page and the file on every platform;
cbx-joomla's `API-CWH-03` checks that a real delivery to a partner's customer and to the partner matches them,
and `API-WHDOCS-CUST-01` installs an override of the part `event`.
