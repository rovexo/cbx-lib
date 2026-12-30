---
description: "The back-office assistant panel: override its parts, add suggestions for your screens, give it tools of your own, point it at your own fields and parts, and follow what it does from your script."
---

# Customizing the back-office assistant

> **Audience:** developers · **What it is:** the panel at the side of the back office (and of the storefront builder) that
> explains a screen, fills its fields and drafts texts. Technical background: `docs/technical/com_configbox_storefront_builder.md`
> §4 and `helpers/adminassistant.php`.

The panel is a Kenedo view, `adminassistant`, drawn by the back office's frame outside the screen it talks about. It uses
the back office's AI key (Settings › AI). Everything below works without touching core.

## Templates

Copy the file to `data/customization/templates/adminassistant/` and change it there. Every part is loaded with
`renderView()`, so one part can be replaced alone.

| Part | What it is | Keep |
|---|---|---|
| `default.php` | the frame: launcher, window, the single status line, the card templates. "Not set up" (no usable model) is `.cb-assistant-unconnected` / `data-connected="0"` on `.cb-assistant`; the transcript then shows `choose.php` (the admin may connect an own Claude app) or `connect.php` | `.cb-assistant` and its `data-label-*`, `data-languages`, `data-legal-step-url`, `data-connected`, `.cb-assistant-unconnected`; `.cb-assistant-status-home` with one `.cb-assistant-status` |
| `launcher.php` | "Ask the assistant" at the bottom right. Enabled as soon as the script runs, in every state: with no usable model it opens the panel at "not set up" and its providers | `.cb-assistant-toggle`, `.cb-assistant-badge` |
| `header.php` | avatar, what it sees ("Your conversations" while the list is open), history, new conversation, close (× at every width; the back arrow is in the markup but hidden - show it in custom.css if you prefer it on narrow windows); "Open the builder" on a row of its own under the title | `.cb-assistant-sees`, `.cb-assistant-sees-history`, `.cb-assistant-header-tools`, `.cb-assistant-open-builder`, `.cb-assistant-history`, `.cb-assistant-restart`, `.cb-assistant-close`, `.cb-assistant-back` |
| `intro.php` | the empty state with this screen's suggestions (`$this->suggestionSets`) | `.cb-assistant-intro-set[data-suggestions-for]`, `.cb-assistant-suggestion[data-prompt][data-send]` |
| `connect.php` | no key yet: choose a provider and paste a key; or, without the permission, the note for a colleague | `input[name=cb-assistant-provider]`, `.cb-assistant-connect-key`, `.cb-assistant-connect-go`, `.cb-assistant-copy-note` |
| `choose.php` | no key yet: with one's own Claude app, or in the panel | `.cb-assistant-choose`, `.cb-assistant-connect-app-open`, `.cb-assistant-choose-provider`, `.cb-assistant-choose-form` |
| `ownapp.php` | the administrator's own Claude app: state, Pause, Disconnect, Follow along, what it did | the hooks named at the top of the file |
| `connectapp.php` | the window that connects it. The ways to connect are the part `guide` of the view `adminassistantpage`, see below | `dialog.cb-assistant-connect-app`, `.cb-assistant-connect-app-close` |
| `history.php` | the earlier conversations | `.cb-assistant-history-panel` |
| `composer.php` | the screen chip, attachments, the box, send and stop, model and the backup line | `.cb-assistant-context`, `.cb-assistant-input`, `.cb-assistant-send`, `.cb-assistant-stop-compose` |
| `cards.php` | `<template>`s the script copies: steps, What I changed, proposals, draft and its preview, the editor banner, error and paused cards. A record added or removed reads as a plain sentence from the server (`ASSISTANT_CHANGE_ADDED` / `_REMOVED` with an `ASSISTANT_NOUN_*` text, overridable in `overrides.ini`); an update names its fields | the `cb-assistant-tpl-*` classes and the hook classes inside |
| `icons.php` | the icon set the script takes icons from (`<template class="cb-assistant-icon-set">`) | `[data-icon]` |

Variables on `$this` (see `ConfigboxViewAdminassistant`): `screen`, `isInBuilder`, `builderProductId`, `isConnected`,
`mayConnect`, `mayConnectApp`, `ownApps`, `providers`, `modelLabel`, `storeName`, `countryName`, `languages`, `legalStepUrl`, `suggestionSets`.
`ConfigboxViewAdminassistant::getIcon($name)` gives an icon; add your own in `icons.php`.

## Suggestions for your screens

```php
class ObserverAssistantSuggestions {
	function onConfigboxAssistantSuggestions(&$sets, $view) {
		$sets['warehouse'] = array(
			'screens' => array('adminwarehouse', 'adminsetupassistant:shipping'),
			'icon' => 'truck',
			'title' => 'Stock and shipping, explained.',
			'suggestions' => array(
				array('icon' => 'help', 'title' => 'Explain this screen', 'sub' => '', 'prompt' => 'Explain this screen', 'send' => true),
			),
		);
	}
}
```

`screens` names a controller, `controller:step` or `adminhelp:<folder>`; the set with an empty list is the default.
`send` false puts the prompt into the box to be finished. The stock sets fit the screen's state: `products` for the list
(nothing open), `product` once a product, page, question, answer or calculation is open. After each answer the panel
offers two of the screen's suggestions again under "Next".

## What it asks about first

Somebody who is not a full administrator confirms every deletion and every change to an order, a payment or a customer. What they
may not do at all is refused without a question. Which calls are asked about is one method. To ask about more, put a class into your folder's `src/`:

```php
<?php
// data/customization/src/Assistant/BackOffice/Confirmations/ConfirmedCalls.php
declare(strict_types=1);

namespace CbxCustom\Assistant\BackOffice\Confirmations;

class ConfirmedCalls extends \Rovexo\CbxCore\Assistant\BackOffice\Confirmations\ConfirmedCalls
{
    public function needsConfirmation(string $tool, array $input, array $annotations, array $areas): bool
    {
        // Prices as well
        return $tool === 'cbx_set_calculation' || parent::needsConfirmation($tool, $input, $annotations, $areas);
    }
}
```

`isAsked()` says who is asked. The step in the panel reads `ADMIN_ASSISTANT_WAITS_FOR_YES`, overridable in `overrides.ini`.

## The header and the chip

The header says what the assistant sees: the screen's title, then its open tab, or else the section scrolled to
(the last `[data-cb-assistant-section]`, `.cb-form-section-title` or `.cb-field-group-legend` in the upper third of the
window), then an open dialog's title - "Settings › Legal and tax". Mark a heading of your own screen with
`data-cb-assistant-section` to name it there. The chip above the input names the screen, not the section. A " - " in a
title is shown as an en dash.

## Your own fields and parts

The panel reads the screen it sits next to: its headings as parts ("Show me" outlines one), and its fields with label,
value and choices (the assistant proposes values for them). Kenedo fields (`.cb-field.property-name-*`) and the setup
assistant's `.cb-sa-field[data-property]` are found by themselves. For markup of your own:

| Attribute | On | Effect |
|---|---|---|
| `data-cb-assistant-part="<label>"` | a section | a part the assistant can explain and point at |
| `data-cb-assistant-field="<name>"` (with `data-label`) | the wrapper of an input | a field it can fill |

Proposed values are put into the field with `input` and `change` events and a frame with **Accept** and **Undo**. They are
never saved: the administrator saves the form.

A part inside a closed `<details>` is unfolded before it is outlined (its `toggle` event fires as for a click); a part
the admin cannot see in any other way (hidden with CSS, in a closed tab) is not outlined. An outlined part gets the
class `cb-assistant-pointed` and fires `cbx:assistant-pointed` (bubbling, `detail.part`, `detail.label`).

**Links in the answers** (`a.cb-model-link`): `#cb-part-<id>`, or a back-office address ending in it, outlines the part;
the panel stamps each such link with `data-cb-screen-url`, the screen it was written for, and a click from another
screen opens that screen first. A link into the back office opens beside the panel (`kenedo.loadSubview()`, at the new
screen's top unless it names a `focus` field); any other link opens a new tab.

**Reading back-office addresses** works the same on every platform: `.cb-assistant` carries
`data-cb-backoffice-address`, how this platform writes them (`ConfigboxBackOfficeMap::getAddressForm()`, learnt from
the platform's own address builder: the query string on Joomla and WordPress, path pairs after
`configbox/admin/index/` on Magento), and the module `configbox/backofficeaddress` reads an address with it -
`read(href, form, currentHref)` gives `{params, controller, focus, part}`, or `null` for an address outside the back
office. A panel template of your own keeps the attribute; without it the panel reads the page's own entry point,
query style. A script of yours may use the module too.

## Tools of your own

The assistant's own tools on the screen are `point_at`, `propose_values`, `read_store_website`, `read_legal_basis` and
`draft_text`. Add one, or change their descriptions:

```php
class ObserverAssistantStockTool {
	function onConfigboxAssistantScreenTools(&$tools) {
		$tools[] = array('name' => 'read_stock', 'description' => 'Reads the stock of one article number.',
			'input_schema' => array('type' => 'object', 'properties' => array('sku' => array('type' => 'string')), 'required' => array('sku')));
	}
	function onConfigboxAssistantScreenTool($name, $input, &$outcome) {
		if ($name !== 'read_stock') return;
		$outcome = array('text' => 'In stock: 12', 'isError' => false,
			'event' => array('event_type' => 'tool_call', 'detail' => 'Read the stock of '.$input['sku'], 'payload' => $input));
	}
}
```

`event` (optional) is the step the panel lists: `event_type` `tool_call`, `detail` its line, `payload` what is kept with it. Tools for every assistant, the advisor and customers'
agents included, are declared as in [Custom assistant tools](com_configbox_custom_tools.md).

A screen needs no entry anywhere: the panel reads whatever screen it sits on, your own included. To change what the
component's own tools do, or what the model is told about a screen, replace a class of
`Rovexo\CbxCore\Assistant\BackOffice\Screens` with yours at the same path under `CbxCustom\` in `<customization>/src/`
(`ScreenContext`, `ScreenBriefing`, `ScreenToolDefinitions`, `ScreenToolRunner`, `ScreenPointing`, `ValueProposals`,
`StoreWebsite`, `LegalBasis`, `LegalDrafts`): see [Service classes](com_configbox_service_classes.md).

## Next to an open dialog

When the panel opens while a dialog is open (Bootstrap's `modal-open` on the body), for example from "Let the assistant
draft it" in the legal text editor, it stays above the dialog's backdrop and the dialog moves into the space left of it,
so both can be used. The panel keeps the caret although the dialog traps focus. A draft for the text the open editor shows
lands in it at once, unsaved, with its banner. The header then names the dialog. Your own dialogs get the same if they
are Bootstrap modals. To mark a legal text editor of your own, put `data-legal-text="<key>"` on it, with the classes of
`legaltext_dialog.php`. `--cbaa-z-above-dialog` (1060) is the panel's layer while a dialog is open. Below 900px the panel
is a full sheet over the dialog, and its back button goes back to the dialog.

## Events (JavaScript)

All bubble, so listen on `document` or on `.cb-assistant`.

| Event | On | `detail` |
|---|---|---|
| `cbx:assistant-open` / `cbx:assistant-close` | the panel | |
| `cbx:assistant-ready` | the panel | once per page, when the stylesheet applies: the panel then has `data-cb-assistant-ready` and its window loses `hidden`; before that, nothing slides |
| `cbx:assistant-send` | the panel | `{text, context}`: the message and the screen read for it |
| `cbx:assistant-turn-done` | the panel | `{turnId, reply}` |
| `cbx:assistant-pointed` | the outlined part | `{part, label}` |
| `cbx:assistant-proposal` | the field's wrapper | `{field, value, action}`, action `proposed`, `accepted` or `undone` |
| `cbx:assistant-draft-inserted` | the legal text dialog | `{text, language, gaps}` |
| `cbx:assistant-peek` | the panel (builder sheet) | `{folded}`: folded down to one line, or pulled up |

A template override of `default.php` keeps `hidden` on `.cb-assistant-window`: without it, a stylesheet that arrives after
the markup (Magento) shows the window unstyled in the page for a moment. Your own transitions on the window belong under
`.cb-assistant[data-cb-assistant-ready]`, so they do not play at page load.

The page side is the module `configbox/adminassistantpage` (`readScreen`, `point`, `propose`, `insertDraft`).

## An administrator's own Claude app

What is behind it: `docs/technical/com_configbox_assistant_app.md`.

**Templates.** The parts `choose`, `ownapp` and `connectapp` above, and those of the view `adminassistantapp`
(`data/customization/templates/adminassistantapp/`): `consent` (the page that asks), `refused`, `list` (everybody's apps in
the settings, `$this->connections`) and `controls` (state and buttons, used by the panel and the list; `$this->controls` is
`state` or `buttons`). Another way to connect is a tab `[data-way="<name>"]` and a panel `[data-way-panel="<name>"]` in
the part `guide` of the view `adminassistantpage`. The list is the property type `assistantapps`; a store can put it on a form of its own.

**Tools.** The app has the panel's tools, your own from `onConfigboxAssistantScreenTools` included.

**Events (PHP)**

| Event | Arguments | When |
|---|---|---|
| `onConfigboxGetAssistantAppHosts` | `(&$hosts)` | which websites may get the sign-in back, besides the administrator's own computer. Add one only when you trust it with your store |
| `onAfterConnectAssistantApp` | `($connectionId, $userId)` | an app was connected, for example to tell the owner |
| `onAfterDisconnectAssistantApp` | `($connectionId)` | a connection was ended |

**Events (JavaScript), on `document`**

| Event | `detail` |
|---|---|
| `cbx:assistant-app-steps` | `{apps, events, history, isWorking, isPaused}` after every report; `apps` is empty when none is connected |
| `cbx:assistant-app-refused` | `{event}`: a step was not carried out because of unsaved input |
| `cbx:assistant-app-disconnected` | `{id}` |

**Styles.** `assets/css/assistantapp.css`; the state is on `.cb-assistant-app-item[data-state]`.

**Not changeable:** that an app has the rights of its administrator and no others.

## The three pages under "AI Assistant"

**Backend assistant**, **Product builder assistant** and **Shop assistant** say what each assistant is for, check whether
everything it needs is there, and show how to connect and use it. A page is data from `ConfigboxAssistantPages::getPage($id)`
(`backend`, `builder` or `shop`); the view `adminassistantpage` draws it, one part per section. The data of a page is described
at `getPage()`.

**Event (PHP):** `onConfigboxGetAssistantPage(&$page, $id)`. Change anything before the page is drawn. A check of your own:

```php
public function onConfigboxGetAssistantPage(&$page, $id) {
	if ($id === 'builder') {
		$page['checks'][] = array(
			'key'   => 'acme-photos',                       // in the markup as data-check
			'state' => ConfigboxAssistantPages::STATE_NOTE, // STATE_OK, STATE_NOTE, or STATE_MISSING: needed and not there
			'title' => 'The photo archive is not connected',
			'text'  => 'Products get no pictures until it is.',
			'links' => array(),                             // each: array('label' => …, 'url' => …)
		);
	}
}
```

**Templates** (`data/customization/templates/adminassistantpage/`): `default`, `ways`, `checks`, `connect`, `guide` (the ways to
connect, also in the panel's window), `connector` (the values for Claude's window), `apps`, `steps`, `examples`, `facts`,
`customers` and `links` (the buttons). **A section of your own** is a name added to `$page['sections']` and a part of that name
in this folder.

**Styles:** `assets/css/assistantpage.css`; a check's state is on `[data-check][data-state]`.

## Styles and texts

Colours come from the `--cb-ai`, `--cb-ai-2`, `--cb-ai-contrast`, `--cb-ai-bg`, `--cb-ai-border`, `--cb-ai-highlight` and
`--cb-ai-shadow` tokens (`admin-theme.css`, light and dark); the panel's sizes are the `--cbaa-*` tokens in
`adminassistant.css`. Set them in `custom.css`. Texts are keys that begin with `ASSISTANT_`; change them in `overrides.ini`.

## What cannot be changed

A draft is always put into the editor, never saved: the administrator saves it. Changes the assistant writes are backed
up first, and **Undo all** restores them; that cannot be switched off.
