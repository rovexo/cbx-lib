---
description: "The storefront builder: change its bar, toolbar and release dialog, react to a release or stop it, and follow what it does from your own script."
---

# Customizing the storefront builder

> **Available from CBX 4.1.0.** CBX 4.0.x does not have it.

> **Audience:** developers · **What it is:** `docs/technical/com_configbox_storefront_builder.md`

The builder is a bar, a toolbar and a dialog on the shop's own pages. A store changes them like any other view.

## Templates

Copy the file to `data/customization/templates/adminbuilder/` and change it there.

| Part | What it is | Keep |
|---|---|---|
| `bar.php` | the bar at the top | the classes `cb-builder-mode` with `data-mode`, `cb-builder-visitor-view` on a link with `target="_blank"`, `cb-builder-release`, `cb-builder-close`, `cb-builder-start-copy`, `cb-builder-open-copy`, `cb-builder-discard-copy` with `data-text`; `data-cb-builder-state` on the badge |
| `preview.php` | the line above the shop in the tab "View as a visitor" opens (`$this->draftCount`) | `cb-builder-preview-close` |
| `toolbar.php` | the buttons under what was pointed at | the wrapper `cb-builder-toolbar` with `data-label`; `cb-builder-ask`, `cb-builder-move`, `cb-builder-delete` |
| `release.php` | the dialog before releasing (`$this->report`) | `cb-builder-release-now`, `cb-builder-release-error`; the lists' checkboxes in `cb-builder-list` |
| `release_changes.php` | in that dialog, for a working copy: what changes (`$this->report['changes']`) | |
| `dialogs.php` | templates the script copies: delete and discard dialog, chip, "New" tag | the ids |

The assistant's panel is the view `adminassistant`, shared with the back office; `$this->isInBuilder` says where it stands. Its parts, events and tokens: [Customizing the back-office assistant](com_configbox_back_office_assistant.md).
Texts are keys that begin with `BUILDER_`: change them in `overrides.ini`. The bar follows the storefront's tokens; its
rules are in `builder.css`.

The panel does not. It is the administrator's tool, so it has its own look. That look is independent of the shop's
template.

- **Scheme.** It is light or dark as in the back office: the builder link carries the administrator's scheme, kept as
  `data-cb-scheme` (`light`, `dark` or `auto`, which follows the system).
- **Colours.** They are the back office's `--cb-*` tokens. `builder-panel-scheme.css` holds them, generated from
  `admin-theme.css` by `build/builder-panel-scheme.py`. Run that script after changing a token.
- **Base.** The size is fixed at `--cbx-rem: 16px` and the font is the system's (`--cbaa-font`).
- **Reset.** A one-class reset in `adminassistant.css` keeps the template's element rules out (`button`, `p`, `a`,
  headings, inputs).

To change it on purpose, set the tokens in `custom.css` under `.cb-assistant-in-builder`, or
`.cb-assistant-in-builder[data-cb-scheme="dark"]` for dark.

## Check products against your own conventions

An observer with `onValidateProduct` says what is not as your store wants it. The release dialog shows it under "Not as
your store wants it", and the button becomes **Release anyway**: the check advises, the administrator decides.
`cbx_verify_product` and the assistant get the same findings.

```php
class ObserverProductConventions {
	function onValidateProduct($productId) {
		$product = KenedoModel::getModel('ConfigboxModelProducts')->getRecord($productId);
		$findings = array();
		if (trim((string) $product->sku) === '') {
			$findings[] = 'Every product needs a SKU.';
		}
		if (strlen((string) $product->sku) > 20) {
			$findings[] = array('message' => 'SKUs over 20 characters do not fit the label.', 'severity' => 'note');
		}
		return $findings;
	}
}
```

Put it in `data/customization/custom_observers/` and add it under Connectors. Return nothing where all is well. For a
working copy `$productId` is the copy. To stop a release instead of advising, use `onBeforeReleaseProduct`.

## Events (PHP)

| Event | Arguments | |
|---|---|---|
| `onValidateProduct` | `($productId)` | your own check, see above |
| `onAfterOpenBuilder` | `($userId, $productId)` | the builder was opened; before the redirect to the page. Set a cookie here that keeps your page cache away from the builder |
| `onAfterCloseBuilder` | `()` | the builder was closed with its button. It also ends by itself after 12 hours, without this event |
| `onBeforeReleaseProduct` | `($productId, $drafts, $listIds, $workingCopyOf)` | return `false` to stop the release. `$drafts` is entity => record ids. `$workingCopyOf` is the public product's id when `$productId` is a working copy of it, else 0 |
| `onAfterReleaseProduct` | `($productId, $drafts, $listIds, $workingCopyOf)` | after everything is public, say to tell another system. After a working copy `$productId` is the public product |
| `onAfterCreateWorkingCopy` | `($copyProductId, $productId)` | a hidden copy of a public product was made |
| `onAfterDiscardWorkingCopy` | `($copyProductId, $productId)` | it was thrown away |

```php
class ObserverReleaseGuard {
	function onBeforeReleaseProduct($productId, $drafts, $listIds, $workingCopyOf) {
		// Nothing goes public on a Friday
		return date('N') != 5;
	}
}
```

Each record also fires `onAfterPublishRecord`, as with the publish switch of a listing.

## Files in the assistant's chat

What the paperclip takes follows from your fields: pictures always, and any other file whose extension and MIME type an
image or file field lists in `allowedExtensions` and `allowedMimeTypes`, up to its `maxFileSizeKb`. So a PDF field you add
in `model_property_customization/` makes the assistant take PDFs and put them there. A field without `allowedMimeTypes` is
left out. Scripts, HTML and SVG are refused whatever a field lists.

## The links for customization wishes

Where a wish needs a developer, the assistant links the CBX documentation. Add your own contact with an observer:

```php
class ObserverAgencyLinks {
	function onConfigboxGetCustomizationLinks(&$links) {
		$links['https://agency.example.com/contact'] = 'The agency that looks after this shop';
	}
}
```

## Events (JavaScript, on `document`)

| Event | Arguments |
|---|---|
| `cbBuilderReady` | |
| `cbBuilderRefreshed` | `place`: the page was drawn again |
| `cbBuilderPointed` | `{entity, id}` |

## What cannot be changed

The kinds of records that can be drafts are fixed (`ConfigboxDraftVisibility::TABLES`): each needs its place in the
storefront's queries. Records of other kinds the assistant makes, such as calculations, have no public state of their own.
