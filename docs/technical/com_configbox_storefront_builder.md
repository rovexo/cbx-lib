# com_configbox - The product builder on the storefront

> **Scope:** how an administrator builds a product on the storefront while the public does not see it: the builder
> session, drafts, and what keeps them from visitors · **Plan:** `docs/internal/specs/com_configbox_storefront_builder_proposal.md`

**Built (3.8.530):** the session, drafts, the bar and the assistant's panel on the storefront, the page that follows, "Point at
it", working copies, hidden imports and the release. Joomla, WordPress and Magento; section 9 says what differs per
platform.

## 1. The builder session

`ConfigboxBuilderSession` (`helpers/buildersession.php`).

- Joomla keeps separate sessions for the website and the administrator area. The back office asks
  `adminassistant::createBuilderLink` (POST, optional `productId`) for a link; `builder::open` uses it up.
- The link's secret is 32 random bytes. `#__cbx_builder_link` holds its SHA-256, for `LINK_VALIDITY_MINUTES` (5).
- Opening signs nobody in to the website. ConfigBox's storefront session remembers the administrator's id, for
  `LIFETIME_HOURS` (12).
- **Who may build:** whoever holds `catalog:manage`. Every request asks again (`mayBuild()`): account there and not
  blocked, the permission, the assistant switched on, licensed and open to this person. Taking the permission away ends the
  builder with the next request.
- `builder::close` ends it. Opening and closing let go of the configuration at hand.

## 2. Drafts

`ConfigboxDraftVisibility` (`helpers/draftvisibility.php`). A draft is a record with `published = 0` **and** a row in
`#__cbx_builder_draft`. Without the row it is a record the store switched off itself: that one stays off in the
builder too. Kinds: `TABLES` (product, product-list, page, question, answer, product-media).

A builder's request sees a draft as if it were published:

| Seam | Where |
|---|---|
| `sqlVisible($entity, $alias)` | conditions on `published` in SQL: `ConfigboxAssignmentsHelper`, `ConfigboxCacheHelper`, `ConfigboxConfiguration`, `ConfigboxProductImageHelper` |
| `present()` / `filterVisible()` | loaded records: a draft says `published = 1`, so checks of `->published` further on need no change |
| `isHidden($entity, $record)` | code that loads by an id from the request without looking at `published`: answers as if the record did not exist |

Writing a storefront query with `published = '1'` on one of these tables: use `sqlVisible()`. Forgetting it is safe for
visitors - the draft is missing in the builder, nothing leaks.

**The cache.** Builder requests read and write keys with the prefix `withdrafts.` (`ConfigboxCacheHelper::getVisibleKey()`,
APCu and file cache). Clearing the cache clears both. Joomla's page cache never holds ConfigBox pages
(`onPageCacheSetCaching` in the system plugin).

**The other way round:** `ConfigboxDraftVisibility::runWith(true, $work)` shows drafts to code outside a builder request
(verifying a draft product from the back office); `runWith(false, ...)` hides them, as the search index update does.

**Everything, for the back office's editors:** `ConfigboxDraftVisibility::runShowingEverything($work)` counts every
product, page, question and answer as published - switched off by hand or a draft alike - with cache keys of its own
(`everything.`). The rule editor and the calculation editor render inside it (their views' `display()`), and so does a
rule's text in lists and forms (`ConfigboxRulesJsonHelper::getRuleHtml()`): they name records through the storefront's
reading path, which otherwise leaves out what is unpublished, so a rule in a product that is not published yet named
each of its questions "[deleted question #id]". Never use it for anything a customer sees or buys.

## 3. A draft cannot be bought

`ConfigboxModelCartposition::editPosition()` asks `assertReleased()` before a configuration becomes `finished`, which
is what puts it into a cart, a quote or an order. Refused: a product that is a draft, for everybody; and in the
builder any product with a draft in it. The runtime API answers 409 `PRODUCT_NOT_RELEASED`. The classic quotation
writes the flag with SQL and asks by itself.

## 4. The panel on the storefront

`ConfigboxChatAdvisorHelper::getPanelHtml()` puts `ConfigboxViewBuilder` on a page in place of the visitors' assistant
whenever a builder is open: on configurator pages, product pages, product lists and the cart. That view is a mount: it
says which page this is and brings `builder.css` and `configbox/builder`. Bar and panel come by request from
`adminbuilder::getPanel`, because back-office texts (`backend.ini`) are loaded for controllers whose name starts with `admin`.

**One assistant, two places.** Panel, turn loop, tools, reach, backups and journal are the back office's
(`ConfigboxAdminAssistantHelper`, `configbox/adminassistant`). What the place changes:

| | |
|---|---|
| Server | `ConfigboxBuilderAssistant`: briefing (the place, what was pointed at, the catalogue), drafts, `show_screen`, the place of every write |
| Browser | `adminassistant.startPanel(host)`: where links lead, what a step does to the page, and `host.getSeesLabel()` - what the header says the assistant sees (the builder bar and the page's heading); `host.showPlace(place, url)` for "Show me" in What I changed, `host.refresh()` after Undo all. The pointed-at chip goes into the composer's `.cb-assistant-context`. On a tablet or phone the panel is a sheet with a grip (`.cb-assistant-grip`): a click or a drag down folds it to its header line, which shows the running step (`.cb-assistant-peek-now`); event `cbx:assistant-peek` `{folded}` |

The back office's screen tools (explain a screen, propose values, draft legal texts; `ConfigboxAdminAssistantScreen`) are off
in the builder: there the page is the shop, not a form. Customizing the panel: `docs/customization/com_configbox_back_office_assistant.md`.

**Who acts.** Nobody is signed in to the website. `ConfigboxBuilderSession::actAsAdministrator()` lets ONE request work
as the administrator (`actAsUser()` of the platform). Only the controllers `adminassistant` and `adminbuilder` ask for it;
every other back-office task refuses a builder session. Do not add it elsewhere without a reason.

**What the code enforces, not the prompt** (`ConfigboxBuilderAssistant::prepareCall()`): creates of the draft kinds are stored
with `published = 0` and registered; `published = 1` on a draft is refused, so **only the button releases**;
`cbx_check_product_package` and `cbx_import_product_package` always run with `keep_hidden` (section 6); a product that has a working copy is not
written to. Changes to public records take effect at once, after a backup. Whether to change the public product or a
working copy of it is the administrator's choice: the assistant asks, and `start_working_copy` makes the copy.

**The page follows.** Every `record_written` step carries `entity`, `recordId` and `place` (`productId`, `pageId`, `questionId`,
`answerId`, `listId`). `configbox/builder` collects steps for half a second and then draws the page again:
`configurator.switchPage(pageId, callback, {quiet: true})` on a configurator page, `productlist.refresh()` on a list, a reload on
a product page. A new product is opened once it has a page. The turn goes on at the server during a page load; the
panel finds it by the conversation, and `cbBuilderHandledEvent` (sessionStorage) keeps the page from reacting twice.

**Point at it.** Clicks choose a question, an answer, a product card or the page title. `adminbuilder::getToolbar` gives the
buttons; moving and deleting are `ConfigboxBuilderRecords`: products (moved within the list at hand), pages, questions and
answers. Deleting takes everything below along; what is public is backed up first; what a rule or a materials list
elsewhere still needs is refused with the reason. On phones the panel is at the bottom, without "Point at it" and
"View as a visitor".

**View as a visitor** is a link into a new tab with `cb_preview=1` on the address. `configbox/builder` takes the parameter off again,
remembers the preview in that tab's `sessionStorage` and shows one line (`adminbuilder::getPreviewBar`, part `preview`) in place
of the bar and the panel. The request is the builder's as before, so drafts are there as if released; the parameter gives
nobody else anything. Buying is refused as everywhere (`assertReleased()`).

**Advice on the layout.** The briefing (`ConfigboxBuilderAssistant::getBriefing()`) says when each preset of `page_layout`, each
`answer_layout` and each question type of CBX fits, that a store's own question type is taken only for what only it does, and
how wide the questions' column is. `describeSurroundings()` adds the layout of the product at hand and whether it has a picture.

## 5. Working copies

`ConfigboxBuilderWorkingCopy` (`helpers/builderworkingcopy.php`): a public product is changed in a hidden copy, and
releasing writes the copy back **under the product's own ids**. Links, carts, quotes, orders, reviews and lists point at
the same records before and after.

| Step | What happens |
|---|---|
| `create()` | the product is exported and imported as new and hidden (`isHidden`, own SEF segments, own calculations and picture files), and registered as a draft. `#__cbx_builder_working_copy.record_map` says which record of the copy stands for which of the product |
| Building | in the builder's lists the copy stands in for the product; the product itself refuses changes and offers "Open the working copy" |
| `getChanges()` | what the release dialog shows: added, changed (against `record_hashes` from the start, a record's own fields only), removed with the number of choices in carts that go with it, the starting price before and after, and whether the public product changed meanwhile (`fingerprint`) |
| `release()` | backup of the product; exact import of the copy over the product with `targetIds` from the map; what was added gets new ids, what was deleted is deleted; the copy goes. One transaction |
| `discard()` | the copy goes, the product was never touched |

One copy per product. A product is released as a whole: changes made to the public product while there was a copy are
overwritten; the dialog says so, and the backup has them.

## 6. Hidden imports

The transfer screen ("Keep them hidden until I release them in the builder", job column `is_hidden`), the MCP tools
(`keep_hidden`) and the builder's assistant import through `ConfigboxBuilderImport`. A new product becomes a draft. A
package that would replace a public product becomes that product's working copy.

## 7. Releasing

`ConfigboxBuilderRelease::getReport()` runs the product verification with drafts shown, looks for prices and counts titles
missing per language. `release()` publishes the drafts of one product in one transaction, the product last, with the
chosen product lists; for a working copy it calls `ConfigboxBuilderWorkingCopy::release()`. Problems do not block: the
button then says "Release anyway".

**The store's own conventions** come from the event `onValidateProduct`. It is part of
`ConfigboxProductVerificationHelper::verify()`, so `cbx_verify_product`, the CLI and the builder all say the same. Its
findings are warnings (`store-check`), never blockers.

## 8. Extending it

The parts are templates (`templates/adminbuilder/bar.php`, `toolbar.php`, `dialogs.php`, `release.php`, `release_changes.php`,
`templates/builder/default.php`), the events `onAfterOpenBuilder`, `onAfterCloseBuilder`, `onValidateProduct`, `onBeforeReleaseProduct`, `onAfterReleaseProduct`,
`onAfterCreateWorkingCopy` and `onAfterDiscardWorkingCopy`: `docs/customization/com_configbox_storefront_builder_customizing.md`.

## 9. Other platforms

Joomla, WordPress and Magento have it. A platform that does not have its part shows nothing of the
builder: `ConfigboxBuilderSession::isOffered()` asks whether the platform class has `actAsUser()`, and the button
in the assistant, the "keep hidden" choice of an import and the link follow it.

| Part | WordPress | Magento |
|---|---|---|
| `actAsUser($userId)` in the platform class: `getUserId()` and `isAuthorized()` answer for that account during this request, nothing reaches the session. Joomla's is the model (`Accounts/CurrentUser.php` of the Joomla host) | done: `actAsUser()` with `getCurrentUserId()` / `getCurrentUser()` / `currentUserCan()` behind every user question of the class; WordPress's own current user (`wp_set_current_user()`) is never changed, so the request stays the visitor's for WordPress and other plugins | back-office users are kept apart (`ConfigboxBackOfficeAccounts::areSeparate()`): `getBackOfficeUserId()` and `isAuthorized()` answer for the admin user, `getUserId()` stays the customer; `mayBuild()` asks `canOpenBackOffice()` there |
| The link `builder::open` reaches the storefront without a login | yes (`/cbx-api/…` and the query-string address are storefront requests, `is_admin()` false) | yes: `configbox/admin/index?controller=adminbuilderassistant&task=openBuilder&id=<product>`, a query-string address with `_nosecret`, so a chat or the administrator's own Claude app can open it without Magento's URL key |
| Full page caches leave builder requests out, and never store one | done: every request with ConfigBox's session is sent private (`DONOTCACHEPAGE`, `no-store`); the cookie `cbx_builder` (set by `ObserverWordpress::onAfterOpenBuilder()`, dropped on close and when the builder has ended) is for caches that answer before PHP: name it in their cookies that skip the cache | done, for the built-in full page cache and Varnish alike: a builder's browser gets an `X-Magento-Vary` cookie of its own (`Observer\BuilderContext`, and `Model\ComponentObserver\BuilderCache` when the builder opens or closes), and `Plugin\Layout\BuilderNotCacheable` makes those pages uncacheable, so a builder never gets or leaves a cached page |
| The host's own copies of a product leave drafts out: search, sitemap, the shop's product | done: the search index is updated with drafts hidden (`flushPendingUpdates()`); the hidden `cb_*` posts are not public (no sitemap) and follow `published` also on `publish()` and on a release (`ObserverWordpress::onAfterPublishRecord()`, `onAfterReleaseProduct()`); no WooCommerce products are made | no Magento product is made for a draft: on release, the draft is linked to an existing Magento product that the assistant asks for |
| A draft's address | a product, list or configurator page that is not public gets ConfigBox's own query-string address (`getRoute()`), because WordPress never serves the draft `cb_*` post behind it; the shortcode of a `cb_*` post puts its record's id into the request (`configbox_tell_request_the_place()`), where the bar reads its place | the Magento product's own page |
| Header, sticky parts and floating buttons beside the bar and the panel, light and dark | done: bar and panel stand below WordPress's toolbar (`body.admin-bar`, `--wp-admin--admin-bar--height`); the theme's own fixed parts are the theme's | the bar and the panel appear on Magento's product page below ConfigBox's custom option (`configbox-configurator.phtml`), only while a builder session is open; visitors' pages are unchanged |

## 10. Tests

`tests/specs/backend/storefront-builder-drafts.spec.ts`, `storefront-builder-panel.spec.ts` and `storefront-builder-copy.spec.ts` (Joomla repository), and the journey E14 on every platform (`tests/e2e/journeys/specs/e14-the-assistant-builds-in-the-shop.spec.ts` on WordPress). Token-free:
the assistant's answers are given by the test.
