# Customization — Links to a Configuration

Links that open the configurator with a configuration in it: where the buttons stand and how they look, what a question type
of yours puts into a link, and how to step in when a link is opened.

Read `com_configbox_customization_overview.md` first. Paths are relative to the component root
`docroot/components/com_configbox/`. Component version: **3.8.790**. For store admins:
[Let customers share a configuration](../admin-guide/products/links-to-a-configuration.md).

---

## 1. How it works

| | Address | Holds |
|---|---|---|
| Full link | `<configurator page>#cfg-1<payload>` | the selections, as compressed JSON. Never expires |
| Short link | `<site>/cbx-api/c/<code>` | nothing: a row in `#__cbx_configuration_links` (old name `#__configbox_configuration_links`). Redirects to `<configurator page>#cfg-s<code>` |

The part after `#` never reaches a server: no log, no referrer and no page cache sees what the customer typed. The page's script
(`configbox/configurationlinks`) sends it to the task `configuratorpage/openConfigurationLink`. That makes a **new** cart
position; the visitor's current one is left alone, and the page names the new one from then on (page switches and answers
send the id the page shows). Where a platform has its own page fragment, it stands first:
`#page-2--cfg-1…` (Magento 2).

A link is not signed. Every selection in it is checked as if the customer made it at that moment: the question belongs to the
product and applies, the answer can be selected, the value is within its limits, and the type's `isValidValue()` accepts it. This
repeats until nothing more falls out, because one selection can depend on another.

The work is done by service classes in `src/Configurator/Links/` (namespace `Rovexo\CbxCore\Configurator\Links`); section 7
lists them and shows how to change one method. `ConfigboxConfigurationLinks` (`helpers/configurationlinks.php`), the class that
did everything up to CBX 4.0, still works: each of its methods now passes the call on to a service.

Settings: `configuration_link_in_url`, `configuration_link_button`, `configuration_short_links`, `configuration_short_link_days`.

## 2. The buttons and the note

The buttons come from the template part `configurationlinks.php` of the view `configuratorpage`; override it like any part
([Overriding views and templates](com_configbox_overriding_views_and_templates.md)). The stock page places it at the end of the
selection overview, or under the questions where the page layout hides the overview at some screen size. On Magento 2 it stands
under the questions.

A page template of your own places it with one call, which returns `''` when both buttons are off:

```php
<?php echo $this->getConfigurationLinksHtml();?>
```

In your version of the part, keep what the script looks for:

| Hook | What it is |
|---|---|
| `data-cb-configuration-links` | the box; its `data-text-copied`, `data-text-not-copied`, `data-text-outdated` and `data-text-failed` hold the messages |
| `.trigger-copy-configuration-link`, `.trigger-short-configuration-link` | the buttons; check `$this->showCopyLink` and `$this->showShortLink` |
| `.is-copied` | what the script gives the button whose link is in the clipboard; it goes when the selections change or the other button is used. The stock buttons show `.cb-btn-label-copied` then |
| `.is-busy` | the short link is being made; the stock button shows `.cb-btn-label-busy` |
| `data-cb-link-status` | the line for messages (`role="status"`): until when a short link works, or an error (`.is-error`). May be left out |
| `data-cb-link-announcement` | says "Link copied" to screen readers. May be left out |

The note above the questions, when something of a link could not be opened, is the part `configurationlinknotice.php`. It gets
`$this->linkNotice` (`title`, `text`, `questions`; a question has `questionId`, `title`, `selection`, `pageId`, `applies`, `isFile`).
`getOpenedLinkNotice()` of the view decides the words. `.trigger-show-link-question` with `data-question-id` and `data-page-id`
leads to a question, through `cbQuestionRevealRequest` with the source `configurationlink`, so a page flow of your own can show it;
`.trigger-close-configuration-link-notice` closes the note.

Styles: `.cb-configuration-links`, `-title`, `-buttons`, `-button`, `-status`, and `.cb-configuration-link-notice`, `-body`. The texts have the keys `CONFIGURATION_LINK_…` ([Language overrides](com_configbox_language_overrides.md)).

## 3. A question type of your own

A link carries a question's stored selection as it is. Override two methods of your
[question type](com_configbox_custom_question_types.md) if that is not right:

| Method | Return |
|---|---|
| `getLinkSelection($selection)` | what the link carries; `null` keeps the question out of links (a secret, something personal) |
| `getSelectionFromLink($linkSelection, $targetPositionId)` | the selection for the new position; `null` when nothing can be made of it. Anybody can write a link, so check what comes in |

```php
class ConfigboxQuestionVoucher extends ConfigboxQuestion {

	public function getLinkSelection($selection) {
		return null;
	}

}
```

The upload type is the example of a selection that owns something: its link names the stored file, and opening the link copies it.
A type that keeps files of its own must keep them for as long as links name them; `LinkSettings::getUploadGraceSeconds()`
(or, as before, `ConfigboxConfigurationLinks::getUploadGraceSeconds()`) says how long that is for full links, and the column
`selections` of `#__cbx_configuration_links` holds the short ones.

## 4. Events

| Event | Arguments | When |
|---|---|---|
| `onConfigboxBeforeOpenConfigurationLink` | `(&$selections, $productId)` | A link is about to be opened. `$selections` is question id => selection. Change it, for example to replace a retired answer by its successor |
| `onConfigboxAfterOpenConfigurationLink` | `($positionId, $productId, $leftOut)` | It is open. `$leftOut` holds the ids of the questions whose selection was left out |
| `onConfigboxGetConfigurationShortLinkUrl` | `(&$url, $code)` | A short link's address is made. Set your own, such as `https://go.example.com/<code>`; that address must redirect to `/cbx-api/c/<code>` |

```php
class ObserverShopLinks {

	/** The oak top (answer 311) was replaced by the smoked oak top (answer 402) */
	public function onConfigboxBeforeOpenConfigurationLink(&$selections, $productId) {
		foreach ($selections as $questionId => $selection) {
			if ($questionId === 87 && $selection === '311') {
				$selections[$questionId] = '402';
			}
		}
	}

}
```

In the browser, `cbConfigurationLinkOpened` fires on `document` (jQuery) once the page shows the link's configuration, with
`{status, cartPositionId, leftOut, leftOutCount, leftOutQuestions, message, html}`.

## 5. From a script

```js
cbrequire(['configbox/configurationlinks'], async (links) => {
	const url = await links.getFullLink();   // waits for a selection on its way
	links.open('sab3k9m2xqe');               // what stands after #cfg-
});
```

Without the page: the runtime API's `configuratorpage/createConfigurationLink` and `openConfigurationLink`
(`/cbx-api/openapi`).

## 6. When a short link expires

`ConfigboxConfigurationLinks::prune()` empties the rows whose `expires_at` has passed (`selections` and `content_hash` become
`NULL`, which frees their files for the upload sweep) and deletes the rows that expired more than `REMEMBER_EXPIRED_DAYS` (365)
ago. Until then an expired link still leads to its product, with the note.

It runs as the scheduled job `configuration_links_prune` (`ConfigboxScheduledJobsHelper`): the console command
`configbox:configurationlinks:prune`, hourly, or WP-Cron and Magento's cron through `runDue()`; and as the fallback in the
maintenance cleanup (`ConfigboxModelCleanup::pruneConfigurationLinks()`). Each run is recorded under its trigger in the system vars
`scheduled_job_configuration_links_prune_scheduled` / `_unscheduled`, with the counts `expired` and `removed`. The job matters as
soon as the table holds a row; the dashboard then warns when no scheduled run happened for a day. Its texts have the keys
`SCHEDULED_JOB_CONFIGURATION_LINKS_PRUNE_…`. For admins:
[Schedule the recurring scripts](../admin-guide/getting-started/schedule-the-recurring-scripts.md#expired-short-links).

## 7. Your platform's address for short links

A platform class can offer a nicer address with `getConfigurationShortLinkUrl($code)`; whatever answers there has to do what
`ConfigboxControllerC` does.

## 7. The classes behind it

| Service (`Rovexo\CbxCore\Configurator\Links\`) | Does | Methods |
|---|---|---|
| `LinkSettings` | What the store decided | `isInUrl()`, `hasLinkButton()`, `hasFullLinks()`, `hasShortLinks()`, `hasShortLinkTable()`, `getShortLinkDays()`, `getUploadGraceSeconds()` |
| `LinkPayloads` | A configuration as what a link holds | `get()`, `getCodeForPage()` |
| `LinkCodec` | The payload as the code after `#cfg-`, and back | `encode()`, `decode()`, `isShort()`, `toJson()`, `fromJson()` |
| `LinkAddresses` | The configurator page with a code; a short link's address | `getPageUrl()`, `getShortUrl()` |
| `ShortLinkCodes` | A new short link's code; whether a text can be one | `make()`, `isCode()` |
| `ShortLinks` | The short links' rows | `create()`, `find()`, `countOpening()`, `prune()` |
| `LinkOpening` | Opens a link as a new cart position | `open()` |
| `LinkSelections` | Gives that position the selections that are possible now | `apply()` |
| `LinkCartPositions`, `ProductQuestions` | Where the links ask the cart and the catalogue | `getCurrentId()`, `getCartId()`, `create()`; `getIdsOfProduct()`, `get()`, `getPageId()` |

Ask for one with `Rovexo\CbxCore\Cbx::get(ShortLinks::class)`. What they hand out are small objects with read-only properties:
`LinkPayload`, `ShortLink`, `StoredShortLink`, `OpenedLink` and `LeftOutQuestion`; each has `toRecord()` for the array (or row
object) the old class gave.

To change one method, put a class of the same path into your customization folder's `src/`, in the namespace `CbxCustom\`
([Service classes](com_configbox_service_classes.md)). The other services and the old class then use yours.
`src/Configurator/Links/ShortLinkCodes.php`, for codes that start with the store's own letters:

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Configurator\Links;

class ShortLinkCodes extends \Rovexo\CbxCore\Configurator\Links\ShortLinkCodes
{
    public function make(): string
    {
        return 'shop' . substr(parent::make(), 0, 6);
    }
}
```

A code has to pass `isCode()`: lower-case letters and digits, 32 characters at most. Codes that are easy to guess let anybody
open other customers' configurations, so keep them random. A code that another link has already is not stored: `ShortLinks::create()`
asks `make()` again, up to `ShortLinks::CODE_TRIES` (5) times, and fails with "The short link could not be stored." only when every
try was taken - so a `make()` of your own must not give the same code every time.

Leave the format alone: `LinkCodec` writes what links in customers' mails and bookmarks hold, and `ShortLinks` finds a
configuration's link by the hash of that text. A change there makes links from before stop working.
