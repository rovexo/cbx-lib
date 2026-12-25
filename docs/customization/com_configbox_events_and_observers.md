# Customization — Events & Observers (reacting to what CBX does)

How to **run your own code when something happens** in CBX — an order is placed, a record is stored,
a tax rate is computed, a customer registers — without modifying core. This is the **observer** mechanism:
you write a class with methods named after events, register it via a small DB record, and the framework
calls your methods alongside the built-in ones.

This is the **safest, most upgrade-resilient** way to inject behavior: it is **additive** (you add to a
dispatch list; you don't replace any class), so it never drifts out of sync the way a class override does.
Prefer it over overriding controllers/models whenever "react to X" or "augment X" describes your need.

Read `com_configbox_customization_overview.md` first. All paths are relative to the component root
`docroot/components/com_configbox/`. File and line references can move between versions:
check them against the code of your installation.

---

## 1. How observers work

The dispatcher is `KenedoObserver` (`external/kenedo/classes/KenedoObserver.php`). An **observer** is a
class whose **method names are event names**. When code fires an event, the dispatcher calls that method on
every registered observer that has it (`triggerEvent()`, `:54-89`):

```php
foreach (self::$observers as &$observer) {
    if (method_exists($observer, $eventName)) {
        $returns[get_class($observer)] = call_user_func_array(array($observer, $eventName), $parameters);
    }
}
```

So you don't subscribe to specific events — you just **implement the methods you care about** and ignore
the rest. Registration is **lazy**: observers are registered the first time any event fires
(`:56-62`), in this order:

1. **Custom observers with `after_system = 0`** (`registerCustomObservers(false)`)
2. **All built-in observers** (`observers/`)
3. **Custom observers with `after_system = 1`** (`registerCustomObservers(true)`)

That ordering is the lever for "run before vs. after the core observers" (§4).

---

## 2. Writing an observer

An observer is a plain class named **`Observer<Something>`**, with one method per event you want to handle.
The class file lives in `data/customization/custom_observers/`, and the class name is derived from the file
name: `registerObservers()`/`registerCustomObservers()` build it as `'Observer'.<basename-without-extension>`
(`:22`, `:41`). So a file `MyShipping.php` must declare `class ObserverMyShipping`.

```php
// data/customization/custom_observers/MyShipping.php
<?php
defined('CB_VALID_ENTRY') or die();

class ObserverMyShipping {

    // React: send a webhook when an order reaches a paid status.
    function onConfigBoxSetStatus($orderId, $status) {
        if ($status != KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', array('paid'), true)) {
            return;
        }
        // … your side-effect (queue a webhook, write a log row, etc.)
    }
}
```

The method **signature must match the event's** (§5) — including the **`&` for by-reference** parameters,
or you won't see the caller's mutations (§3).

---

## 3. The two event styles — react, augment, compute

Events come in three flavors. Knowing which one you're handling tells you *how* to write the method.

### 3.1 React (fire-and-forget)

The dispatcher ignores your return value; you just do a side-effect. Example call site
(`KenedoModel.php:374`):

```php
KenedoObserver::triggerEvent('onAfterStoreRecord', array($this->getModelName(), $data));
```

```php
function onAfterStoreRecord($modelName, $data) {
    if ($modelName != 'orders') return;   // scope to the model you care about
    // … react …
}
```

> `$modelName` is `KenedoModel::getModelName()` — the class name after `ConfigboxModel`, lowercased. Since
> the `admin` prefix left the model class names it is `'orders'`, `'products'`, `'customers'`,
> `'questions'`, `'answers'` — **not** `'adminorders'` … A guard still comparing against an
> `admin`-prefixed name returns early on every call, without an error. Your own models report whatever
> their class is called.

### 3.2 Augment (by-reference)

The caller passes a value **by reference** and reads it back after the event. Your method **mutates the
argument in place** — it must declare the parameter with `&`. Example call site (`onConfigBoxAddToCart`,
fired with `array(&$cartDetails)`):

```php
KenedoObserver::triggerEvent('onConfigBoxAddToCart', array(&$cartDetails));
```

```php
function onConfigBoxAddToCart(&$cartDetails) {   // ← the & is REQUIRED to affect the caller
    $cartDetails->myFlag = true;
}
```

> **Forgetting the `&` is the #1 observer bug.** Without it you get a copy; your changes vanish. Match the
> built-in signature exactly (`onConfigBoxAddToCart(&$cartDetails)`, `onConfigBoxGetStatus(&$cartDetails)`,
> `onConfigboxGetTaxRate(&$taxRate, $taxRateId, $userId = NULL)`).

### 3.3 Compute (return value, last-wins)

When the caller passes `$returnLast = true` to `triggerEvent()`, it uses the **last** registered observer's
return value (`:78-85`). Example call site (`onConfigboxGetPaymentOptions`):

```php
$paymentOptions = KenedoObserver::triggerEvent('onConfigboxGetPaymentOptions', array($cartDetails->userInfo, $baseTotal), true);
```

```php
function onConfigboxGetPaymentOptions($customerData, $baseTotal) {
    return $myPaymentOptions;   // your return can become THE result — see the ordering caveat
}
```

> **"Last wins" + registration order interact.** With `$returnLast`, the value used is from whichever
> observer ran **last**. Built-ins run in the middle; your `after_system = 1` observers run **after** them
> (§1), so an `after_system = 1` observer's return overrides the built-in's. If you need to *supersede* a
> built-in computed result, register `after_system = 1`; if you need to provide a *fallback* the built-in
> can override, register `after_system = 0`. (For non-`returnLast` events all returns are collected but the
> caller typically ignores them.)

---

## 4. Registering your observer (the DB connector)

Unlike most customization mechanisms, dropping the file in place is **not enough** — custom observers are
gated by a **connector record** in the `#__configbox_connectors` table. `registerCustomObservers()` only
loads files named by a *published* connector row, and uses its `after_system` flag for ordering
(`KenedoObserver.php:29-48`); the rows are read by `ConfigboxCacheHelper::getCustomConnectors()`
(`helpers/cache.php:1639-1660`):

```sql
SELECT * FROM `#__configbox_connectors` WHERE `published` = '1' ORDER BY `ordering`
```

The table (`helpers/updates/2.6.0.php:1312-1320`):

| Column | Meaning |
|---|---|
| `name` | a label for the admin list |
| `file` | the file name in `data/customization/custom_observers/` (e.g. `MyShipping.php`) → class `ObserverMyShipping` |
| `after_system` | `1` = register **after** built-ins (default); `0` = **before** built-ins (§1, §3.3) |
| `published` | `1` to enable (the query filters on this) |
| `ordering` | sort order among connectors |

You add the row through the admin UI — the **Connectors** screen (`controllers/adminconnectors.php`,
`models/connectors.php`, `views/adminconnectors`) — or via a customization migration that inserts the
row. Either way:

> **Two-part deployment.** (1) the file under `custom_observers/`, and (2) a published connector row
> pointing at it. Miss the row and your observer silently never runs. The connector list is **cached**
> (`getCustomConnectors()` memoizes + persists), so after inserting a row directly in the DB, clear the
> CBX cache.

Delivering the row via migration (so it ships with your code) looks like:

```php
// data/customization/updates/<version>.php
defined('CB_VALID_ENTRY') or die();
$db = KenedoPlatform::getDb();
$exists = $db->getObject("SELECT id FROM `#__configbox_connectors` WHERE `file` = ".$db->getQuoted('MyShipping.php'));
if (!$exists) {
    $db->query("INSERT INTO `#__configbox_connectors` (`name`,`ordering`,`published`,`after_system`,`file`)
                VALUES (".$db->getQuoted('My shipping webhook').", 100, 1, 1, ".$db->getQuoted('MyShipping.php').")");
}
```

(Follow the existing escaping idioms — `getQuoted()` quotes values; see `technical/com_configbox_migrations.md`.)

---

## 5. The event catalog

These are the events fired via `KenedoObserver::triggerEvent()` by the component. **Style**: R = react,
A = augment (by-reference — note the `&`), C = compute (`returnLast`), M = merge — every observer's return
value is collected and combined, so several observers can each contribute. Match the signature exactly.

### Lifecycle / system

| Event | Signature | Style | Fired when |
|---|---|---|---|
| `onConfigboxInitialized` | `()` | R | CBX finished booting (`observers/System.php:6` loads the system overrides here). |
| `onBeforeRender` | `()` | R | before output rendering. |
| `onConfigboxGetChatReviewLimits` | `(&$limits)` | A | a conversation of the AI assistant or an AI agent's session is reviewed, or looked up for its review. Change `maxTokens` (16000, the model's reasoning included), `maxAttempts` (3) or `pauseMinutes` (list: the pause after the first, second, ... failure) (`ConfigboxChatReviewAttemptsHelper::getLimits()`). |
| `onConfigboxChatReviewFailed` | `($conversationId, $error, $attempts, $givenUp)` | R | a review failed. `$error`: `cut-off`, `empty`, `provider`, or `outage` (not counted as an attempt). `$givenUp`: the scheduled analysis no longer tries. |
| `onConfigboxChatConversationDocument` | `($conversationId, $type, $documentId)` | R | a quote or an order came out of a conversation with the assistant. `$type`: `quote`, `order`, or `host_order` for an order of the host shop's own checkout (Magento's), then `$documentId` is the shop's order number. Once per conversation and document. |
| `onConfigboxChatJournalSignals` | `(&$groups, $source)` | R | what can be ticked under "What happened" in the list of conversations; see [the Conversations pages](com_configbox_back_office_screens.md#5-the-conversations-pages). |
| `onConfigboxChatJournalFlags` | `(&$flags, $conversation)` | R | what a row of that list says went wrong. |
| `onConfigboxChatConversationFlow` | `(&$flow, $conversation)` | R | what the page of one conversation tells, item by item. |
| `onConfigboxGetUploadDocumentSources` | `(&$sources)` | A | the files customers uploaded are checked for being in use: before one is deleted with its position, and by `configbox:uploads:sweep`. `$sources` is table (with `#__`) => column of the kept records that can name a stored file: ConfigBox's quotes and orders, and the platform's own orders (Magento: `#__sales_order_item` => `product_options`, `#__quote_item_option` => `value`). Add a table of your own whose rows name stored files, so they stay. A table that does not exist is passed over (`ConfigboxQuestionUpload::getDocumentSources()`). |
| `onConfigboxGetGeneratorTag` | `(&$text)` | A | the storefront pages that show a part of CBX name it in a `generator` meta tag, next to the host's own: `CBX - https://www.cbx-configurator.com`. Change `$text`, or set it to `''` for no tag (`ConfigboxViewHelper::addGeneratorTag()`). |
| `onAfterStoreRecord` | `($modelName, $data)` | R | any model record stored (`KenedoModel.php:374`). |
| `onAfterCopyRecord` | `($modelName, $newData)` | R | any model record copied (`KenedoModel.php:603`). |
| `onAfterDeleteRecord` | `($modelName, $id)` | R | any model record deleted (`KenedoModel.php:1457`). |
| `onBeforeDeleteRecord` | `($modelName, $ids)` | R | records are about to be deleted - after `canDelete()` let every id through, before the rows go. The last moment an observer can still read what they belonged to. |
| `onAfterPublishRecord` | `($modelName, $ids, $publish)` | R | records were published or unpublished through `KenedoModel::publish()` (the listing toggle), which writes without `store()` and so fires no `onAfterStoreRecord`. |
| `onValidateProduct` | `($productId)` | R | a product is verified (release dialog of the storefront builder, `cbx_verify_product`, CLI). Return what is not as your store wants it: a sentence, a list of sentences, or `array('message' => ..., 'severity' => 'warning' or 'note')`. Shown as warnings, never blocking. From CBX 4.1.0. |
| `onAfterOpenBuilder` | `($userId, $productId)` | R | an administrator opened the storefront builder with a link; `$productId` is 0 where it was opened without a product. Fired before the redirect to the page, so a cookie set here goes along. From CBX 4.1.0. |
| `onAfterCloseBuilder` | `()` | R | the builder was closed with its button. It also ends by itself after 12 hours, or when the account loses its access: no event then. From CBX 4.1.0. |
| `onBeforeReleaseProduct` | `($productId, $drafts, $listIds, $workingCopyOf)` | R | the storefront builder is about to release a product's hidden parts. Return `false` to stop it. See [customizing the storefront builder](com_configbox_storefront_builder_customizing.md). From CBX 4.1.0. |
| `onAfterReleaseProduct` | `($productId, $drafts, $listIds, $workingCopyOf)` | R | they are public now. From CBX 4.1.0. |
| `onAfterCreateWorkingCopy` | `($copyProductId, $productId)` | R | the storefront builder made a hidden copy of a public product. From CBX 4.1.0. |
| `onAfterDiscardWorkingCopy` | `($copyProductId, $productId)` | R | that copy was thrown away. From CBX 4.1.0. |
| `onConfigboxGetAssistantAppHosts` | `(&$hosts)` | M | which websites may get the sign-in of an administrator's own Claude app back. From CBX 4.1.0. |
| `onAfterConnectAssistantApp` | `($connectionId, $userId)` | R | an administrator connected their own app. From CBX 4.1.0. |
| `onAfterDisconnectAssistantApp` | `($connectionId)` | R | that connection was ended. From CBX 4.1.0. |
| `onConfigboxGetAdminAssistantReadAlsoChoices` | `(&$choices)` | M | the choices of "What the assistant may also read" (Settings › AI Backend Assistant, `ai_admin_read_also`) are read: scope area => `label`, `note`, `controllers` (the back-office screens an administrator must be able to open, else the area leaves the grant). Core: `orders`, `customers`, `system`. Remove one, relabel it, or add a `ConfigboxApiTokenHelper` area with a read level; the area is granted at `read` only (`ConfigboxAdminAssistantHelper::getReadAlsoChoices()`). From CBX 4.1.0. |
| `onConfigboxGetAssistantPage` | `(&$page, $id)` | M | a page under "AI Assistant" is about to be drawn; `$id` is `backend`, `builder` or `shop`. Add a check, a section or examples. See [the back-office assistant](com_configbox_back_office_assistant.md). From CBX 4.1.0. |

### Addresses

| Event | Arguments | Style | When |
|---|---|---|---|
| `onConfigboxGetReservedAddressWords` | `(&$words)` | A | add words that no product and no product list may get as its SEF Segment, because your site uses them: `$words[] = 'showroom';`. A new or changed segment with such a word gets a number (`showroom-2`); stored ones stay. Upper and lower case are the same. Class: `ConfigboxAddressWords`. |
| `onConfigboxGetStepAddressWords` | `(&$words, $languageTag)` | A | change the words of the Commerce checkout's addresses in a language: `$words` is key => word for `checkout`, `checkout-or-quote`, `payment`, `quote`, `addresses`, `request-quote`, `quote-requested` and `save` (`/en/cart/checkout-or-quote`, `/en/checkout/payment/9`). Lower-case letters, digits and hyphens; anything else keeps core's word. Addresses with core's or the English word go on working. Class: `ConfigboxStepAddresses`; see [Addresses of the checkout's steps](storefront/step-addresses.md). |

### Configurator

| Event | Signature | Style | Purpose |
|---|---|---|---|
| `onConfigboxAnswerSurcharges` | `(&$texts, $questionType, $prices, $selectedAnswerId)` | A | Answer prices as a surcharge (Settings › Configurator › **Answer prices**): the texts of one question's answers were made - for the page and for every selection's pricing update. `$texts` is answer id => `priceSurchargeText`, `priceSurchargeSpoken`, `priceSurchargeIsAmount`, `priceRecurringSurchargeText`, `priceRecurringSurchargeSpoken` ('' shows nothing); `$prices` answer id => `price`, `priceRecurring` in the shown basis; `$selectedAnswerId` the chosen answer or null. Change the wording or the rules. Not fired where the customer may not see prices. Fired by `ConfigboxAnswerSurchargeHelper::getTexts()`. |
| `onConfigboxVisualizationRenderers` | `(&$renderers)` | A | who can make generated product images is listed: key => `ConfigboxVisualizationRenderer`. Add, replace or remove one. See [visualization renderers](com_configbox_visualization_renderers.md). From CBX 4.1.0. |
| `onConfigboxVisualizationRequest` | `(&$request, $rendererKey)` | A | a generated image is looked up or made. Give the renderer or the image endpoint more with `$request->setExtra($name, $value)`; it decides which kept image fits. From CBX 4.1.0. |
| `onConfigboxBeforeVisualization` | `(&$result, $request, $rendererKey)` | A | an image is about to be made. Set `$result` to a `ConfigboxVisualizationResult` to answer instead of the renderer. From CBX 4.1.0. |
| `onConfigboxVisualizationMade` | `(&$result, $request, $rendererKey)` | A | an image was made and is not kept yet; `$result` is null when there is none. Change it: a watermark, another size. From CBX 4.1.0. |

### Cart / checkout / order

| Event | Signature | Style | Purpose |
|---|---|---|---|
| `onConfigBoxAddToCart` | `(&$cartDetails)` | A | augment a configuration as it's added to the cart. |
| `onConfigboxGetCartWaysOut` | `(&$ways, $cart)` | A | the cart's ways on, in order, key => way: `checkout`, `quote`, `save`, `signin`. Each has `kind` (`button` or `link`), `label`, `barLabel` (the phone bar's), `href`, `cssClass`, `icon`, `attributes` (name => value) and, for a link, `lead` (the words before it). Remove, rename, reorder or add. The classic buttons of a store without Commerce are not in it. |
| `onConfigBoxCheckout` | `(…)` | R/A | at checkout. |
| `onConfigboxBuyerTypeResolve` | `(&$resolved, $partyId, $context)` | A | "I'm buying as" is worked out (checkout, quote request, customer area, prices): set `type` (`private` / `company`) and `fixed = true` to decide it yourself. See [Buyer type](com_configbox_buyer_type.md). |
| `onConfigboxBuyerTypeBeforeStore` | `(&$values, $partyId)` | A | the buyer type is about to be kept on the customer; throw a `KenedoValidationException` to refuse. |
| `onConfigboxBuyerTypeAfterStore` | `($values, $partyId)` | R | the buyer type was kept on the customer. |
| `onConfigboxBuyerTypeCorrected` | `($orderId, $from, $to, $reason)` | R | staff corrected an order's buyer type in the back office. |
| `onConfigBoxCartProcessingBeforeDiscounts` | `(…)` | A | during cart totals, before discounts. |
| `onConfigBoxCartProcessingAfterPositions` | `(…)` | A | during cart totals, after positions. |
| `onConfigBoxLoadOrderRecordBeforeDiscounts` | `(…)` | A | loading an order, before discounts. |
| `onConfigBoxAfterLoadOrderRecord` | `(…)` | A | after an order record is loaded. |
| `onConfigBoxGetCbOrderId` | `(&$cartDetails)` | A | resolve/assign the CB order id. |
| `onConfigBoxUpdateUserInfo` | `(…)` | A | user info on a cart/order changes. |
| `onConfigboxBeforeGaMeasurement` | `(&$payload, $documentId, $eventName)` | A | The store's server is about to report an event to Google Analytics or its own Tag Manager container. `$payload` is the Measurement Protocol body; change it, or set it to `NULL` to send nothing. Fired by `ConfigboxTrackingDestinationGa4::send()`; see [Conversion tracking](com_configbox_conversion_tracking.md). |
| `onConfigboxTrackingEvent` | `(&$event)` | A | A conversion event is about to be recorded (and queued). Change it, or set it to `NULL` to drop it. |
| `onConfigboxTrackingEventNames` | `(&$names)` | A | Which event names the browser may report; add a store's own. |
| `onConfigboxTrackingViewData` | `(&$data, $viewName, $view)` | A | The tracking data a view puts on its wrapper (`data-cb-tracking`). |
| `onConfigboxTrackingSummarySteps` | `(&$steps)` | A | The event names counted by who sold, above the back office's list of events. |
| `onConfigboxTrackingDestinations` | `(&$destinations)` | A | The systems the server can report to, key => object. |
| `onConfigboxCommerceEvent` | `($event, $id, $context)` | A | Something happened to a quote, order or payment: the same events as the store's webhooks, also without any webhook set up. |
| `onConfigboxCartPositionFinished` | `($positionId)` | A | A configured product went into the cart. |
| `onConfigboxBeforeOpenConfigurationLink` / `onConfigboxAfterOpenConfigurationLink` | `(&$selections, $productId)` / `($positionId, $productId, $leftOut)` | A / R | A [link to a configuration](com_configbox_configuration_links.md) is opened: change its selections before, react after. |
| `onConfigboxGetConfigurationShortLinkUrl` | `(&$url, $code)` | A | A short link's address is made; set your own. |
| `onConfigboxBeforeCartPositionRemoved` | `($positionId)` | A | A cart position is about to be removed. |
| `onConfigboxSignInLocked` | `($platformUserId, $cbUserId, $lockedUntil, $failures)` | R | an account was just locked after too many wrong passwords (Settings > Customer sign-in). `$platformUserId` is `''` and `$cbUserId` `0` when what was typed names no account (it is locked the same way, so the answers do not tell whether an account exists). `$lockedUntil` is UTC `Y-m-d H:i:s`. Tell staff or a security system here. Fired by `ConfigboxSignInLockout::recordFailure()`; see [the lock](../technical/com_configbox_account_security.md#locking-an-account-after-wrong-passwords). |
| `onConfigboxSignInUnlocked` | `($platformUserId, $cbUserId, $how)` | R | a lock, or the count of wrong passwords, was lifted before its time: `$how` `staff` (Unlock now on the customer record) or `password` (a new password was set). |
| `onConfigboxPrivacyGetAreas` | `(&$areas)` | A | The areas of a person's data are read (data protection card, export, anonymisation). Add an area for your own tables. See [Privacy tools](com_configbox_privacy_tools.md). |
| `onConfigboxPrivacyBeforeAnonymise` | `($subject, &$options)` | A | A person is about to be anonymised on a deletion request. Throw to stop. |
| `onConfigboxPrivacyAfterAnonymise` | `($subject, $summary)` | R | A person was anonymised; `$summary` per area. Tell other systems here. |
| `onConfigboxPrivacyBeforeExport` | `($subject, &$data, &$files)` | A | The data download (ZIP) of a person is about to be written. |
| `onConfigboxGetStaffAuditControllers` | `(&$controllers)` | A | The back-office controllers whose tasks go into Staff activity. |
| `onConfigboxStaffAuditRecord` | `(&$entry)` | A | A Staff activity entry is about to be written; `$entry['skip'] = true` leaves it out. |
| `onConfigBoxUpdateOrderAddress` | `($orderAddress, $orderId)` | R | Classic checkout: the address kept with an order was changed. `$orderAddress` is the order's copy with its names (country, state) filled in. |
| `onConfigboxGetUsableAddresses` | `(&$addresses, $partyId)` | A | Commerce: the addresses a person may order or ask for a quote with - their own, then their company's. Remove, sort or add rows (`cbx_address` columns plus `is_company_address`, `default_billing_address_id`, `default_shipping_address_id`). The one list decides the choices at the cart exit and the checkout, the default address behind the tax, the assistants' tools **and** the server's check of a posted address, so what it leaves out cannot be ordered with. Fired by `ConfigboxModelAddress::getUsableAddresses()`. |
| `onConfigboxCommerceOrderOnAccount` | `(&$onAccount, $partyId, $company, $cart)` | A | Commerce: whether this person orders on account - without paying first; the order is placed at once and invoiced, no payment method is asked for. Core says yes for anybody of an approved sales partner and for people of an approved direct-customer company whose customer group has `order_on_account`; set `$onAccount` to change it per order. `$company` is the `cbx_company` row or null, `$cart` the cart or null (null in the checkout of a quote, and when a quote is accepted over MCP). Asked by the checkout's page and its server (`ConfigboxBuyingOptions::ordersOnAccount()`), and when an approver approves a quote above somebody's limit (`ConfigboxCommerce2Mandate::requesterChecksOut()`, `$partyId` the person who asked, `$cart` null) and when the store approves an AI agent's order (`ConfigboxAgentAccess::requesterChecksOut()`): on account the approval makes the order, otherwise the quote is approved and its checkout follows. For a quote a sales partner made for its customer and the customer accepts, `$partyId` is the customer's: the customer's own group decides. Approvals still come first. |
| `onConfigboxCommerceBeforePlaceOrder` | `(&$spec, $providerRow, $paysOnline)` | A | Commerce checkout: just before the cart is frozen, after the server's checks. `$spec` is the freeze spec (cart, party, addresses, `payment_provider_key`, contact e-mail, `provisional`; in the checkout of a quote `quoteId` is set and `cartId` is 0 - the quote's lines and prices are fixed, the addresses and the provider are what can change); change it, or throw to stop the order (the visitor is sent back to the checkout with the message). `$providerRow` is the chosen `cbx_payment_provider` row (null for an order on account), `$paysOnline` whether its order waits for the payment. Fired by `ConfigboxControllerCommerce2Checkout::placeOrder()`. A cart becomes one document and a quote one order: when the same one is sent twice, the event can fire for each request, but only one makes the document and the others open it (`ConfigboxCommerceAlreadyOrdered`). |
| `onConfigboxCommerceOrderPlaced` | `($orderId, $how)` | R | Commerce checkout: an order exists - `$how` `offline` (invoice, bank transfer: at once), `on_account` (no payment first, at once) or `paid` (a payment from the checkout went through and its waiting row became the order, with its order number). Fired once per order, after the commit. Fired by the checkout's controller and `ConfigboxCommerce2Provisional::finishPromotion()`. |
| `onConfigboxCommerceOrderCreated` | `($orderId, $how)` | R | Commerce: an order exists, whichever way it came - `$how` `order` (the checkout froze the cart), `quote` (a quote was accepted: by the customer, a partner, an AI agent, an approval, PunchOut, a direct order) or `paid` (a payment from the checkout went through and its waiting row became the order). After the commit; never for a row that waits for its payment. Fired by `ConfigboxCommerce2OrderMail::orderCreated()` from `Commerce2FreezeService`, `Commerce2ConvertService` and `ConfigboxCommerce2Provisional::finishPromotion()`. |
| `onConfigboxBeforeVatIdCheck` | `(&$request)` | A | Before a VAT ID is sent to its provider (VIES). Set `$request->result` (`ConfigboxVatIdValidation::newResult()`) to answer yourself. See [VAT ID check](com_configbox_vat_id_check.md#events). |
| `onConfigboxAfterVatIdCheck` | `(&$result)` | A | A provider answered; change the result before it is stored. Fired by `ConfigboxVatIdValidation::check()`. |
| `onConfigboxVatIdDocumentRechecked` | `($docType, $docId, $check)` | R | A quote, Commerce order or classic order had its VAT ID checked again (background job, back office, CLI); the tax stays as it was. Fired by `ConfigboxVatIdValidation::recheckDocument()`. |
| `onConfigboxPrepareVatIdCheckPanel` | `(&$view)` | A | The back office's VAT ID check panel has its data (`ConfigboxViewAdminvatidcheck::setDocument()`). |
| `onConfigboxCommerceOrderPaid` | `($orderId, $providerKey)` | R | Commerce: an order's payment arrived - a provider's outcome, a webhook or the back office's "Mark as paid" (`Commerce2PaymentService::applyOutcome()`), once per payment, after it is recorded. |
| `onConfigboxCommerceBeforeOrderMail` | `(&$mail)` | A | Commerce: an order e-mail is about to go out. `$mail`: `kind` (`customer_received`, `customer_paid`, `customer_shipped`, `customer_cancelled`, `store_new_order`, `store_paid`), `orderId`, `to` (addresses), `subject`, `html` (the whole framed mail), `text`, `send`, `attachments` (absolute paths of files of your own), `attachPdf` (the order confirmation as a PDF - set for "order received" when the customer's group has "Quote PDF attachment in notification"). Change the recipients, the subject or the text; `send = false` or no `to` sends nothing (the order's log says "stopped by a customization"). In the recipient's language. Also on Send again. Fired by `ConfigboxCommerce2OrderMail::send()`; see [E-mails](../technical/com_configbox_emails.md#6-commerce-order-e-mails). |
| `onConfigboxCommerceBeforeQuoteMail` | `(&$mail)` | A | Commerce: an e-mail about a quote request is about to go out. `$mail`: `kind` (`requested` to the people who price quotes; `released`, `declined`, `returned` to the person who asked), `quoteId`, `to` (addresses), `cc`, `subject`, `html` (the whole framed mail), `text`, `attachments` (absolute paths of files), `send`. Change any of them; `send = false` or no `to` sends nothing. In the recipient's language. If the observer throws, the mail goes out as it was. Fired by `ConfigboxQuotePricing`. |
| `onConfigboxCommerceBeforeMail` | `(&$mail)` | A | Commerce: one of the other e-mails is about to go out. The same keys as above without `quoteId`, and `type`: `company_account` (an account request; `kind` is `store`, `received`, `approved` or `rejected`), `partner` (sales partners), `approval` (order limits), `invitation`, `ai_agent` (AI agents and machine access), `account_security`, `customer_webhook`. `text` is the mail as written; what is sent is `html`. An `invitation` or `account_security` mail can carry a link that signs somebody in: do not write it to a log. |
| `onConfigboxCommerceQuoteRequested` | `($quoteId, $revision)` | R | Commerce: somebody asked for a quote, or asked again after changing a returned one (`$revision` 2 and up). |
| `onConfigboxCommerceQuotePricesSaved` | `($quoteId, $lineIds, $userId)` | R | Commerce: the store's people set prices on a quote's lines, or changed its discount, without releasing them. `$lineIds` are the lines whose price changed (empty: only the discount). Fired only when something changed. |
| `onConfigboxCommerceQuotePricesReleased` | `($quoteId, $userId)` | R | Commerce: a quote's prices are released to the person who asked, before their e-mail. |
| `onConfigboxCommerceQuoteReturned` | `($quoteId, $message, $userId)` | R | Commerce: the store sent a quote request back for changes. `$message` is what the store wrote. |
| `onConfigboxCommerceQuoteDeclined` | `($quoteId, $message, $userId)` | R | Commerce: the store declined a quote request. |
| `onConfigboxFindAddressPlace` | `(&$place, $address)` | A | Commerce: which county and city an address is in, for the tax rate. `$place` has `countryId`, `stateId`, `countyId`, `cityId` (0: not known), as found from the county chosen and the city typed; change it to decide otherwise, e.g. by `$address['postal_code']`. Asked for every cart, summary, quote and order, so answer quickly. Fired by `ConfigboxAddressPlace::find()`. |
| `onConfigboxCommerceQuoteTaxRateChanged` | `($quoteId, $rates)` | R | Commerce: the store changed a tax rate and a quote that is not ordered yet now carries it. `$rates` is the new rate by quote line id. Net prices stay. |
| `onConfigboxCommerceQuoteAccepted` | `($quoteId, $orderId)` | R | Commerce: a quote became an order - accepted by the customer, a partner, an AI agent or an approval, or paid in the checkout. The quote events fire after the change is stored, whichever way it came (page, back office, API, AI agent); an observer that throws is logged and changes nothing. |
| `onConfigboxCommerceTrackingUrl` | `(&$url, $carrier, $trackingNumber, $order)` | A | Commerce: the shipped e-mail links the tracking number. `$url` is the carrier's page when the order's Carrier is a known one (DHL, DHL Express, UPS, DPD, GLS, FedEx, Austrian Post), else ''. Set it for your own carrier, change it, or '' for no link; only http(s) addresses are used. Fired by `ConfigboxCommerce2OrderMail::getTrackingUrl()`; see [E-mails](../technical/com_configbox_emails.md#6-commerce-order-e-mails). |
| `onConfigboxCommerceKlarnaSession` | `(&$session, $ctx)` | A | Commerce: the payment session about to be created at Klarna, as its Payments API takes it (`purchase_country`, `purchase_currency`, `locale`, `order_amount`, `order_tax_amount`, `order_lines`, `merchant_reference1`, `billing_address`, `customer`, `options` ...). Amounts are in cents. `$ctx` is the `Commerce2PaymentContext` (order, amount, billing, test mode). The total must stay the order's: a session over another amount places no order. Fired by `Commerce2ProviderKlarna::startPayment()`. |
| `onConfigboxCommercePaymentCancelled` | `($orderId, $paymentId, $wasProvisional)` | R | The customer cancelled a payment at the provider (its cancel link). `$paymentId` is the ledger row marked cancelled (0 when none was open); `$wasProvisional` says the payment came from the checkout and no order exists. Fired by `ConfigboxControllerCommerce2Payment::cancel()`. |
| `onConfigboxCommercePaidTwice` | `($orderId, $otherOrderId)` | R | A payment came in for a cart or quote that is another order already: the customer paid in two windows at once. Both orders exist and are paid; the store's e-mail and the order's page in the back office ask for a refund of one. Fired by `ConfigboxCommerce2Provisional::finishPromotion()`. |
| `onConfigboxLegalTexts` | `(&$texts)` | A | Commerce: the store's legal texts, key => HTML (`terms`, `privacy`, `withdrawal`, `withdrawalform`, `deliveryinfo`). See [The legal layer](com_configbox_legal_checkout.md#events). |
| `onConfigboxBeforeLegalAcceptance` / `onConfigboxAfterLegalAcceptance` | `(&$row, $docType)` / `($row, $docType)` | A / R | Commerce: an acceptance of the terms is stored with an order, quote or classic order. |
| `onConfigboxWithdrawalIsConsumer` | `(&$isConsumer, $order)` | A | Commerce: whether an order is a consumer's (the right of withdrawal). |
| `onConfigboxWithdrawalBlocker` | `(&$blocker, $order)` | A | Commerce: why an order cannot be withdrawn from now; '' allows it. |
| `onConfigboxBeforeWithdrawal` / `onConfigboxAfterWithdrawal` | `(&$row, $order)` / `($row, $order)` | A / R | Commerce: a customer withdraws from an order; throw before to refuse. |
| `onConfigboxWithdrawalMail` | `(&$mail)` | A | Commerce: a withdrawal mail (`kind` `customer` or `store`) is about to go out. |
| `onConfigboxBeforeAgentComplianceChange` | `(array &$decision)` | A | An AI (back-office assistant or MCP client) is about to switch a legal or tax feature: set `required` or `refusal` to decide differently. See [The AI assistant on law and tax](com_configbox_legal_and_tax_assistant.md#deciding-differently-the-event). |
| `onConfigboxGetComplianceFeatures` | `(array &$features)` | A | The list of legal and tax features (Settings › Legal and tax, the setup assistant's country step) - add one of your own. See [Legal and tax](com_configbox_compliance.md#the-features). |
| `onConfigboxGetComplianceRules` | `(array &$rules)` | A | The country rules after the data file and `compliance/country_rules.php` - change them in code. See [Legal and tax](com_configbox_compliance.md#the-country-rules). |
| `onConfigboxComplianceFeatureOff` | `($feature, $countryIso, $required)` | A | A save turned a legal or tax feature off; `$required` when the rules call it required for the store (the person ticked the adviser box). |
| `onConfigboxConsentChanged` | `($row)` | R | a customer's newsletter consent changed; the row of `configbox_consent_log`. |

### Invoices, refunds, e-invoices

| Event | Arguments | Style | When |
|---|---|---|---|
| `onConfigboxBeforeIssueInvoice` | `($orderId, $userId)` | R | before an invoice of a checkout order takes its number; throw a `KenedoValidationException` to refuse (`ConfigboxCommerceInvoice::issue()`). |
| `onConfigboxAfterIssueInvoice` | `($invoice, $orderId)` | R | the invoice row, its PDF and e-invoice are written. |
| `onConfigboxEInvoiceData` | `(&$data, $document, $context)` | A | the neutral EN 16931 data before a format writes it (`ConfigboxEInvoiceData::fromDocument()`). |
| `onConfigboxEInvoiceFormats` | `(&$formats)` | A | the e-invoice formats found (shipped and `einvoice_formats/<key>/format.php`), keyed by key. |
| `onConfigboxEInvoiceReady` | `($invoice, $format, $xml, $fileName)` | R | an e-invoice is stored - the place to send it (Peppol access point, a portal). |
| `onConfigboxBeforeMarkRefunded` | `($orderId, &$lineQuantities, &$details)` | A | before a refund is recorded; throw to refuse (`ConfigboxOrderRefund::markRefunded()`). |
| `onConfigboxAfterMarkRefunded` | `($refund, $orderId)` | R | a refund with its lines and tax reversal is recorded. |
| `onConfigboxAfterRefundRemoved` | `($refund, $orderId)` | R | a refund was taken back. |
| `onConfigboxBeforeCreditNoteUpload` | `($refund, $path, $fileName)` | R | before a credit note PDF is stored; throw to refuse. |
| `onConfigboxAfterCreditNoteUpload` | `($refund)` | R | a credit note is stored. |
| `onConfigboxBeforeRefundMail` | `($refund, $order, &$recipient)` | A | the refund mail to the customer; set `$recipient` to null to send none. |
| `onConfigboxTaxReportReversed` | `($docType, $orderId, $when[, $taxes])` | R | a whole document - or with `$taxes` (rate => taxable, tax) part of it, by a refund - is reversed for the tax returns. |

Details: [Invoices and refunds](com_configbox_invoices_and_refunds.md).

### Order status & permissions

| Event | Signature | Style | Purpose |
|---|---|---|---|
| `onConfigBoxSetStatus` | `($orderId, $status)` | R | an order's status was set — **the main "order happened" hook** (built-ins use it for GA, notifications, tracking). |
| `onConfigBoxGetStatus` | `(&$cartDetails)` | A | augment status info on load. |
| `onConfigBoxGetStatusCodes` | `()` | C | contribute the set of status codes. |
| `onConfigBoxGetStatusCodeForType` | `($type)` | C | map a status *type* (`'paid'`, `'checked out'`, …) to a code. |
| `onConfigBoxGetActionPermission` | `($action, $cartDetails)` | C | allow/deny an action on an order. |
| `onConfigBoxGetOrderBlocker` | `(&$blocker, $cart, $partyId, $userId)` | A | Commerce: why this customer cannot order directly - a sentence for them, `''` = they can. Asked only where nothing of the store stands against it; holds for the buttons and for every request. `$cart` is null where no cart is involved. |
| `onConfigBoxGetCheckoutIssues` | `(&$issues, $cartId)` | A | (from CBX 4.1) the selections of a cart that cannot be ordered any more, such as a date outside its limits by now, an answer the store switched off or a rule excludes, a question made required that the line leaves open (`selection` `''`), or the whole product switched off (one issue for the line, `questionId` and `pageId` 0) (`ConfigboxCheckoutIssues::getForCart()`, one array per selection: `positionId`, `productId`, `productTitle`, `pageId`, `questionId`, `questionTitle`, `selection`, `selectionText`, `message`). Add one of your own or take one out; it holds for the note in the cart and for every way to order. Fires on every view of the cart: keep it quick. On Magento it fires once per ConfigBox line of Magento's cart, with that line's issues and its ConfigBox cart id; only issues of that `positionId` (or without one) are kept, and they become Magento's error on the line, which stops Magento's checkout. |
| `onConfigBoxCartNeedsStorePrice` | `(&$needsPrice, $cart)` | A | classic cart: whether the store names the price before this cart can be ordered (the customer sees no prices, or a product hides its price). True closes the classic checkout and keeps the quotation back at "Quotation requested"; set `false` to let the cart be ordered and quoted as if its prices were shown (the configurator's buttons do not ask it, as there is no cart yet). `$cart` is the cart, its plain record without positions, or an order record (with `cart_id`). Commerce's own checkout asks `onConfigBoxGetOrderBlocker`. |
| `onConfigBoxGetQuoteBlocker` | `(&$blocker, $cbUserId)` | A | the same for requesting a quote. `$cbUserId` is null for the current visitor. |

### Pricing / tax / shipping / payment

| Event | Signature | Style | Purpose |
|---|---|---|---|
| `onConfigboxGetTaxRate` | `(&$taxRate, $taxRateId, $userId = NULL)` | A | not fired for any price today: it does not change a tax. Set rates in the back office; what else there is: [the tax in the cart](storefront/cart.md#the-tax-and-what-must-stay-as-it-is). |
| `onConfigBoxGetCalculationPriceKinds` | `(&$kinds, $calculationId, $productId)` | A | which prices a calculation's result gives away: `regular`, `recurring`, both or none. Where the customer may not see them, `getCalculationResult` refuses the calculation. Empty the array for a calculation your own question type shows and that is no price (an area only a price formula uses). |
| `onConfigBoxGetDisplayValues` | `(&$values, $question, $selections)` | A | (from CBX 4.1) the figures a question of the type "text with calculated values" shows, `placeholder => plain text` (`result1`, `weight` ...), before they go to the page, the answer to a selection and the runtime API. Add a key for a placeholder of your own (`$values['pallets']` for `{pallets}`), or change a value's format. Fires for every selection and render: keep it quick. `$selections` is keyed by question id. |
| `onConfigboxGetDeliveryOptions` | `($cartId, $customerData, $weight, $maxDimensions, $cheapestOnly = false)` | C | provide shipping options. |
| `onConfigboxGetPaymentOptions` | `($customerData, $baseTotal)` | C | provide payment options. |
| `onCbxPaymentCreated` | `($payment)` | R | a payment of the classic checkout was recorded (`#__configbox_payments` row). |
| `onCbxPaymentStateChanged` | `($payment, $fromState, $toState)` | R | its state changed (`ConfigboxPaymentState`). |
| `onCbxOrderPaid` | `($order, $payment)` | R | the payment settled and the order was set to Paid. |
| `onCbxApplepayIntentRequest` | `(&$params, $ctx)` | A | Apple Pay charged by Stripe: the parameters of the PaymentIntent, before Stripe is asked. Flat names as Stripe's form encoding has them (`metadata[shop]`). Leave `metadata[order_id]`, `metadata[payment_id]`, `metadata[payment_key]` and `metadata[provider]` alone: the webhook finds the payment by them. Apple Pay charged by Mollie fires `onCbxMolliePaymentRequest`. |
| `onCbxMollieMethods` | `(&$methods, $ctx)` | A | a customer is about to pay a Commerce order with Mollie: the methods the payment page offers, in their order, each `{id, title, image}` (`id` is Mollie's name of the method, `image` a URL or empty). Remove, rename or sort them. With a single method other than `creditcard` the payment page is skipped. `$ctx` is the `Commerce2PaymentContext`. |
| `onCbxMolliePaymentRequest` | `(&$request, $ctx)` | A | the body of Mollie's create-payment call before it is sent (`description`, `metadata`, `billingAddress`, `locale` ...). Add to `metadata`, but keep its `order_id`, `payment_id` and `key`, and keep the amount: the payment is matched by them. |
| `onCbxPaymentBillingDetails` | `(&$details, $order)` | A | what a provider's own fields (Stripe's Payment Element) start with: the order's billing address as `{name, email, phone, address: {line1, line2, city, postal_code, state, country}}`. `$order` is the Commerce order row (payment page) or the classic order record (result page). Empty it to start the fields blank. |
| `onCbxPaypalOrderRequest` | `(&$request, $ctx, $kind)` | A | a customer pays a Commerce order with PayPal: the body of PayPal's create-order call before it is sent. `$kind` is `wallet` (PayPal's button in the shop), `card` (the card fields) or `redirect` (PayPal's page); in the shop the event fires once for each. The shop name PayPal shows is `$request['application_context']['brand_name']` for `wallet` and `$request['payment_source']['paypal']['experience_context']['brand_name']` for `redirect`. Leave `custom_id` and the amount as they are: the payment is matched by them. `$ctx` is the `Commerce2PaymentContext`. |
| `onCbxWorldlinePaymentRequest` | `(&$request, $ctx)` | A | a customer pressed Pay for TWINT through Worldline Direct: the body of Worldline's CreatePayment call before it is sent (`order.amountOfMoney`, `order.references`, `order.customer`, `redirectPaymentMethodSpecificInput`, `feedbacks` ...). Change `order.references.descriptor` (the text on the customer's statement) or add fields of Worldline's API. Keep the amount, the currency and `order.references.merchantReference`: the payment and its webhooks are matched by them. `$ctx` is the `Commerce2PaymentContext`. Fired by `Commerce2ProviderWorldline::confirmPayment()`, once per code shown. |
| `onCbxSaferpayPaymentPageRequest` | `(&$request, $ctx)` | A | a customer pays a Commerce order with Saferpay: the body of Saferpay's `PaymentPage/Initialize` before it is sent (`TerminalId`, `Payment`, `Payer`, `ReturnUrl`, `Notification`; the `RequestHeader` is added afterwards). Add fields of Saferpay's JSON API - `PaymentMethods` to limit the brands, `Payment.PayerNote`, `CardForm`, a `ConfigSet` for your own page design. Keep `Payment.Amount`, `Payment.OrderId`, `ReturnUrl` and the notification addresses: the payment is asserted and matched by them. `$ctx` is the `Commerce2PaymentContext`. Fired by `Commerce2ProviderSaferpay::startPayment()`. |
| `onCbxAuthorizenetHostedPageRequest` | `(&$request, $ctx)` | A | a customer pays a Commerce order with Authorize.net: the body of `getHostedPaymentPageRequest` before it is sent (`transactionRequest`, `hostedPaymentSettings`; `merchantAuthentication` is added afterwards). Add `hostedPaymentStyle` (the button colour), `hostedPaymentCustomerOptions`, line items or change the texts of the form's buttons. Keep `transactionRequest.amount` and `order.invoiceNumber`: the transaction is found and checked by them. `$ctx` is the `Commerce2PaymentContext`. Fired by `Commerce2ProviderAuthorizenet::startPayment()` and for every new form token. |
| `onCbxAuthorizenetNotification` | `($eventType, $event, $orderId)` | A | Authorize.net's webhook arrived with a valid signature (`X-ANET-Signature`), before the shop applies what `getTransactionDetails` says about the transaction: `$eventType` e.g. `net.authorize.payment.authcapture.created`, `$event` the decoded JSON, `$orderId` the order it is about (0 for none, also fired then). For your own records or a message to the warehouse; the payment's state is the shop's to set. Fired by `Commerce2ProviderAuthorizenet::handleCallback()`. |
| `onCbxPayuOrderRequest` | `(&$request, $ctx)` | A | a customer pays a Commerce order with PayU's card fields: the body of `POST /api/v2_1/orders` before it is sent. Change `description`, `buyer`, `products` or add `additionalDescription`. Keep `totalAmount`, `currencyCode`, `extOrderId`, `notifyUrl`, `continueUrl` and `payMethods`: the order is found and checked by them. `$ctx` is the `Commerce2PaymentContext`. Fired by `Commerce2ProviderPayu::confirmPayment()` for every press of Pay. |
| `onCbxPayuNotification` | `($order, $orderId)` | A | PayU's notification arrived with the POS's signature (`OpenPayu-Signature`, the second key), after the shop read the order at PayU and before it applies what it found: `$order` the notification's `order` array (`orderId`, `extOrderId`, `status`, ...), `$orderId` the order it is about (0 where it is not this store's, also fired then). For your own records; the payment's state is the shop's to set. Fired by `Commerce2ProviderPayu::handleCallback()`. |
| `onCbxPaymentWebhookUrl` | `(&$url, $siteUrl)` | A | the address a payment provider sends its server-to-server messages to, just before it is handed over or shown for registering: the Commerce providers' shared webhook, the per-provider address (Mollie, PayPal, Square, the admin forms of Stripe and PostFinance) and the classic checkout's notification address. `$url` already carries the setting **Public address for payment messages** (`payment_public_address`) where one is set; `$siteUrl` is the address on the site's own host. Change `$url` for a relay of your own (a token, another host per provider). Return and cancel addresses never come through here. Fired by `ConfigboxPaymentUrls::publicWebhookUrl()`; a provider that signs over the address (Square) is checked against the same result, so keep it deterministic. |
| `onCbxPaymentNote` | `(&$note, $providerKey, $order)` | A | the sentence on an unpaid Commerce order's page on how it is paid, where the method showed no payment details (the invoice's "We'll send an invoice ..."); `''` says nothing. `$order` is the `#__cbx_order` row. |
| `onConfigboxCommercePostfinanceTransaction` | `(&$transaction, $ctx)` | A | Commerce: the transaction about to be created at PostFinance Checkout, as its API takes it (`lineItems`, `merchantReference`, `customerEmailAddress`, `metaData`, `allowedPaymentMethodBrands` ...). `$ctx` is the `Commerce2PaymentContext` (order, amount, billing, test mode). Keep `metaData.orderId` and `metaData.paymentId`: the webhook finds the payment by them, and the total must stay the order's. Fired by `Commerce2ProviderPostfinance::startPayment()`. |
| `onConfigboxCommerceNexiPayment` | `(&$request, $ctx)` | A | Commerce: the payment about to be created at Nexi Checkout, as its API takes it (`order` with `items`, `amount`, `currency`, `reference`; `checkout` with `termsUrl`, `consumer`, `appearance`, `integrationType`; `notifications`; `myReference`). Use it for the order reference, the button text (`checkout.appearance.textOptions.completePaymentButtonText`), consumer details, or to offer more than cards: `paymentMethodsConfiguration` starts as `[{name: 'Card', enabled: true}]`, and every method or type not named there is off (add e.g. `{name: 'MobilePay', enabled: true}`; untested with CBX). Keep `myReference`, `notifications` and the amounts: the payment is matched by them, and the total must stay the order's. `$ctx` is the `Commerce2PaymentContext`. Fired by `Commerce2ProviderNexi::startPayment()`. |
| `onCbxRedsysRequest` | `(&$params, $ctx, $step)` | A | Commerce: a request about to go to Redsys, before it is signed - the `DS_MERCHANT_*` parameters as Redsys takes them. `$step` is `start` (iniciaPeticion with the card's operation id), `auth` (the sale with EMV 3DS), `challenge` (the bank's answer after the challenge) or `redirect` (the form for Redsys's page, Bizum). `$ctx` is the `Commerce2PaymentContext`. Add what Redsys knows (`DS_MERCHANT_TITULAR`, `DS_MERCHANT_PRODUCTDESCRIPTION`, `DS_MERCHANT_PAYMETHODS` ...); keep `DS_MERCHANT_ORDER`, `DS_MERCHANT_AMOUNT`, `DS_MERCHANT_CURRENCY` and `DS_MERCHANT_MERCHANTDATA`: the shop checks the answer and the notification against them. Fired by `Commerce2ProviderRedsys`. |
| `onCbxRedsysCurrencies` | `(&$currencies)` | A | Commerce: Redsys's numeric currency codes by ISO code (`EUR` => `978` ...), for a terminal in a currency the list lacks. Fired by `Commerce2ProviderRedsys`. |

### Customer / auth

| Event | Signature | Style | Purpose |
|---|---|---|---|
| `onCustomerRegistration` | `($customerData)` | R | a customer registered. |
| `onConfigBoxAfterSaveCart` | `($orderId, $cartId, $customerId)` | R | Save cart wrote the saved cart (an order record with status 8, on a copy of the cart, so it stays as saved): from the Save cart page and from the dialog over the cart (`ConfigboxControllerSaveorder::saveOrder()`). `$cartId` is the live cart. Not fired where the cart could not be saved. The browser gets the native event `cbCartSaved` in the dialog ([Cart](storefront/cart.md#save-cart-in-a-dialog)). |
| `onConfigboxSavedCartLineCopied` | `($fromPositionId, $toPositionId)` | R | a line was copied, for saving a cart or for opening a saved one: copy what your own tables keep per line. |
| `onConfigboxSavedCartOpened` | `($orderId, $cartId, $report)` | R | a saved cart was opened: `$cartId` is the new current cart, `$report` has `copied` (a number) and `leftOut` (products that can't be ordered any more). |
| `onConfigboxCommerceGuestAllowed` | `(&$allowed, $purpose)` | A | whether a visitor may order (`order`) or request a quote (`quote`) without signing in first. Set it to false and the cart's buttons open the sign-in, then go on. |
| `onConfigboxCommerceBeforeGuestAccount` | `(&$details, $purpose)` | A | before a visitor's account is made, with what they entered; `$purpose` is `order`, `quote` or `save`. |
| `onConfigboxCommerceGuestAccountMade` | `($customerId, $partyId, $purpose)` | R | the account was made and the visitor is signed in. `onCustomerRegistration` fires as well. |
| `onConfigboxGetCustomerWebhookDocument` | `(&$document)` | A | the developer reference of customer webhooks (`/cbx-api/v1/docs/webhooks/openapi.json`, and the page built from it): add a note, an `x-` field or an example, or remove an event your store does not use. Fired by `ConfigboxCustomerWebhookDocs::buildWebhookDocument()`; see [The webhook reference](storefront/webhook-reference.md). |
| `onUserLogin` | `(…)` | R | login succeeded. |
| `onUserLoginFailure` | `(…)` | R | login failed. |
| `onContentPrepare` | `(…)` | A | content-preparation hook (Joomla-style). |

### Reviews

| Event | Signature | Style | Purpose |
|---|---|---|---|
| `onConfigboxBeforeStoreReview` | `(&$review, &$problems)` | A | a visitor's review was checked and is about to be stored (the limit of reviews per hour is checked after it, so a 429 can still follow); change it, or refuse it with `$problems[<field>] = 'message'`. |
| `onConfigboxAfterStoreReview` | `($review)` | R | a visitor's review was stored (`id` set) and waits for approval. |
| `onConfigboxReviewNotification` | `(&$mail, $review)` | A | the store is about to be told about a review: `recipient` (empty = no mail), `senderEmail`, `senderName`, `subject`, `body`. |

> **Verify the exact signature against the trigger site** for your version before relying on it — params
> evolve. Grep the codebase: `grep -rn "triggerEvent('<EventName>'" .` shows the call site (and whether a
> param is passed `by &reference` and whether `true` is passed for `returnLast`). The catalog above is a
> map; the call site is the source of truth.

> ⚠️ **Not events:** `onOrderPlaced`, `onPaymentReceived`, `onQuotationRequested`,
> `onOrderAddressSupplied` are **internal convenience methods on `ObserverTracking`** (called from its own
> `onConfigBoxSetStatus`), **not** dispatched through `triggerEvent`. Implementing them on *your* observer
> does nothing. To react to those moments, handle `onConfigBoxSetStatus` and branch on the status code.

---

### Back office

| Event | Signature | Style | Purpose |
|---|---|---|---|
| `onConfigboxImportDefaultTaxClass` | `(&$taxClassId, $productId)` | A | a product came in by product transfer without a tax class (or with one this store lacks): `$taxClassId` is the store's default (its first tax class, 0 when it has none). Set another id, or 0 to leave the product without one; the import's result names the class it got (`taxNote`). Not fired when the import keeps the product's own class (the assistant's working copies). |
| `onConfigboxGetAdminMenu` | `(&$sections)` | A | add, remove, reorder or rename the ConfigBox back-office menu. Fired once per request with the core sections already gated for the current user and platform; titles are KText keys, links are controller names. Every host's menu is built from the result: the in-page menu column, Joomla's admin sidebar, and WordPress's and Magento's menus. Use `ConfigboxAdminMenuHelper::insertItem()` to place an item after another. A throwing observer is logged and the core menu is kept. Guide: [the back-office menu](com_configbox_admin_menu.md); the class comment of `helpers/adminmenu.php` is the reference. |
| `onConfigboxGetDocumentFacts` | `(&$facts, $document, $box, $record)` | A | add, change or remove a line in a box of a quote, a Commerce order or a classic order: `$document` is `quote`, `salesorder` or `order`, `$box` the box (`customer`, `dates`, `billing` …), a fact is `label`, `text`, optionally `class`, `url`. Fired when the box is drawn. A throwing observer is logged and the box stays as it was. Guide: [quote, order and company screens](com_configbox_back_office_documents.md#1-a-line-more-in-a-box). |
| `onConfigboxGetShopHosts` | `(&$hosts)` | A | the addresses the shop runs on, for the dashboard's check of the website under Store Information (`ConfigboxSetupChecks`, `store-website`): host names, the one of this request first. Add the others of a store with several domains. On Magento the module adds the address of every store view itself. |
| `onConfigboxGetPrivateFolders` | `(&$folders)` | A | the folders the dashboard's private folders check asks for (`ConfigboxPrivateFolders`): key => `label`, `dir` (where the test file is written), `url` (the folder's public address). Point a folder at the address visitors really use (a CDN, a proxy in front of the site), add a private folder of your own, or remove one. Fired before each check (kept 12 hours; a changed list checks again at once). Guide for store owners: [Protect the private folders](../admin-guide/getting-started/protect-the-private-folders.md). |
| `onConfigBoxAccountRequestCard` | `(&$card, $request)` | A | a request on the screen Account requests, before it is shown: `title`, `sub`, `kind`, `ago`, `said` (their own words), `facts` (`key => {label, value}`), `choices`, `locked` (why this person cannot decide), `mailed`. |
| `onConfigBoxApprovalTabs` | `(&$tabs)` | A | the tabs of the storefront page Approvals: `key => {label, types}`. Rename, reorder, split or join them. |
| `onConfigBoxApprovalItem` | `(&$item)` | A | a request on the page Approvals, before it is shown: `title`, `sub`, `amount`, `facts` (`label => value`), `template` (the part it opens to: `account`, `quote`, `request`, or your own), `choices`. |
| `onConfigBoxCompanyFromRequestDraft` | `(&$draft, $type, $request)` | A | the company an account request describes, before the form of the new company shows it. `$type` is `sales_partner` or `direct_customer`. |
| `onConfigBoxCompanyFromRequestFields` | `(&$fields, $type)` | A | the fields of that form, `name => KenedoProperty`. Taking one out also means that nothing posted for it is stored. |
| `onConfigBoxBeforeCompanyFromRequest` | `(&$data, $type, $request)` | A | the company is about to be stored and the request approved. |
| `onConfigBoxAfterCompanyFromRequest` | `($companyId, $type, $request)` | R | the company was stored; the approval follows in the same step. |

### AI assistant

| Event | Signature | Style | Purpose |
|---|---|---|---|
| `onConfigboxGetProductInformationSources` | `($productId)` | M | contribute product information the chat advisor can use, optionally with a short `summary` form for the product finder's catalog index. |
| `onConfigboxGetCatalogInformationSources` | `()` | M | contribute STORE-WIDE knowledge for the product finder — selection guides, comparison data, what distinguishes the ranges. |
| `onConfigboxFilterCatalogIndexProductIds` | `($productIds)` | C | narrow the product finder's catalog to what this visitor may be offered. Return a subset, or `NULL` for no opinion; the opinions INTERSECT. |
| `onConfigboxAssistantSuggestions` | `(&$sets, $view)` | A | the back-office assistant's empty state: add or change a family of suggestions for your screens (`screens`, `icon`, `title`, `suggestions`). See [Customizing the back-office assistant](com_configbox_back_office_assistant.md#suggestions-for-your-screens). |
| `onConfigboxAssistantScreenTools` | `(&$tools)` | A | the back-office assistant's tools on the screen (`point_at`, `propose_values`, `read_store_website`, `read_legal_basis`, `draft_text`): add one of your own or change a description. |
| `onConfigboxAssistantScreenTool` | `($name, $input, &$outcome)` | A | a tool you added is called: set `$outcome` to `array('text' => ..., 'isError' => false, 'event' => optional step)`. |
| `onConfigboxGetCustomizationLinks` | `(&$links)` | A | (from CBX 4.1.0) the links the back-office assistant gives when a wish needs a developer, as address => what it is for: add your agency, or your own pages |
| `onConfigboxChatAdvisorIsAvailable` | `($surface)` | M | decide WHO gets a chat assistant — return `false` to withhold it. `$surface` is `configurator`, `cart`, `productlist`, `checkout` or `quoterequest`, so each can be opened up separately. |
| `onConfigboxGetChatCheckoutPage` | `(&$page)` | A | what the assistant knows of the checkout or the quote request, before each message. `$page['surface']` says which. Add a sentence to `$page['notes']`, a field of your own to `$page['fields']` (`name => array('label', 'type' => 'text', 'hint')`), or take out what it must not fill in (`unset($page['fields']['buyer_note'])`), a payment method included. |
| `onConfigboxChatAdvisorConsent` | `(&$missing, $surface)` | M | decide whether a chat message lacks the visitor's agreement. `$missing` is true when the store's setting *Ask visitors to agree before the first message* is on and the request did not carry `consent=1`; set it to false to take the agreement from your own cookie banner, or true to require it always. A message with `$missing` true is refused (`CONSENT_REQUIRED`) before anything goes to the AI provider. |
| `onConfigboxGetPrivacyPolicyUrl` | `(&$url)` | M | set or replace the store's privacy policy address (`ConfigboxPrivacyLinks::getPrivacyPolicyUrl()`): `$url` is what the setting *Privacy policy address* or the store's own privacy page gave ('' for none). Only an absolute http(s) address is used. |
| `onConfigboxGetChatAdvisorCorner` | `($corner, $surface)` | M | another corner for the advisor's button on some pages: return `bottom_right`, `bottom_left`, `top_right` or `top_left`; anything else is no opinion, the last opinion wins. `$corner` is the store's setting. A visitor who moved the window keeps their side. |

**`onConfigboxChatAdvisorIsAvailable` removes the feature, it does not hide it.** The verdict is
answered inside `ConfigboxChatAdvisorHelper::isConfigured()`, which the configurator view, the cart
view and the `sendMessage` endpoint all consult — so a `false` means no panel, none of its CSS or JS,
and an endpoint that refuses. That is the difference between a staged rollout and a hidden button in
front of a live API anyone could still drive at your expense.

Only a strict `false` withholds; `null`, `0` and `''` are "no opinion", so an observer that does not
implement the method, or returns nothing, changes nothing. **A throwing observer withholds** — failing
open would let a typo silently reopen the assistant to everyone, which is the one outcome a staged
rollout cannot tolerate — and the exception is logged. The verdict is memoised per request.

```php
// Staff first: only a signed-in account at our own domain.
function onConfigboxChatAdvisorIsAvailable() {
    $user = \Joomla\CMS\Factory::getUser();
    if (!$user || !empty($user->guest) || empty($user->id)) {
        return false;
    }
    return substr(strtolower(trim($user->email)), -strlen('@example.com')) === '@example.com';
}
```

**Return an array of source declarations.** Every observer's array is merged, so several can contribute;
an id can be claimed only once and the first registration wins.

| Key | Required | Meaning |
|---|---|---|
| `id` | yes | `[a-z][a-z0-9_]{0,39}` — becomes an enum value of the `get_product_information` tool, so the assistant types it back verbatim. |
| `description` | yes | **Written for the model.** It is the only thing it reads to decide whether this source answers the question in front of it: say what is in there and when it helps. |
| `title` | no | Human-readable label; defaults to the id. |
| `mode` | no | `inline` or `fetch`. Inferred from whichever of `content`/`callback` you supplied. |
| `content` | inline | String, or an array (JSON-encoded for the model). |
| `callback` | fetch | Any callable: `callback($productId, $query, $context)` returning a string or array. `$context` has `cartPositionId` and `surface`. |
| `query` | no | Describes the optional free-text argument, when the source accepts one. |

**Choosing the mode is the whole decision.** `inline` content is written into the product system block,
which is the *cached* prefix — it costs its tokens once per conversation, and is right for something small
and nearly always relevant. `fetch` sources are only *described* up front and read when the model calls
the tool — right for anything long, rarely needed, or expensive to produce. A 40-page manual does not
belong in every conversation's prefix on the chance it comes up.

Caps are `ConfigboxChatAdvisorHelper::INFORMATION_INLINE_MAX_BYTES` (20 KB) and
`INFORMATION_FETCH_MAX_BYTES` (120 KB); over them the content is truncated with a note rather than dropped.
A declaration that fails validation is skipped with a warning in the ConfigBox log — a source is extra
knowledge, so a bad one must never cost the visitor their conversation.

```php
class ObserverProductInformation {

    function onConfigboxGetProductInformationSources($productId) {

        return array(

            // Small and nearly always relevant -> inline, in the cached prefix.
            array(
                'id'          => 'warranty',
                'title'       => 'Warranty terms',
                'description' => 'What the warranty covers, for how long, and what voids it.',
                'content'     => MyWarrantyHelper::getTermsText($productId),
            ),

            // Long and only sometimes needed -> described up front, fetched on demand.
            array(
                'id'          => 'photometrics',
                'title'       => 'Photometric data',
                'description' => 'Measured lumen output, efficacy, beam angles and distribution per lamp '
                                 .'option. Use for any question about brightness, glare, spacing or coverage.',
                'mode'        => 'fetch',
                'query'       => 'Optional: the lamp option or measurement of interest.',
                'callback'    => array('MyPhotometricsHelper', 'describe'),
            ),

        );

    }

}
```

The advisor then sees the inline content under the product's `additionalInformation`, the fetchable ones
under `fetchableInformation`, and — only when at least one fetchable source exists — holds a
`get_product_information` tool whose description lists each of them. Nothing is offered when a store
declares nothing, so the prompt never advertises a tool the model is not holding.


**`onConfigboxFilterCatalogIndexProductIds` is the product finder's access check.** Core builds its
catalog from what is published, which is all it can know; a store that offers products per customer
group, region or contract must narrow it here or the assistant will propose things the visitor cannot
open. Every tool on that surface validates the product id it is given against the resulting index, so
an excluded product is reported as not existing rather than described. The opinions intersect and a
throwing observer withholds the whole catalog — a mistake must cost a proposal, never leak one.

### Site search

| Event | Signature | Style | Purpose |
|---|---|---|---|
| `onConfigboxGetSearchIndexFields` | `($productId, $languageTag)` | M | add fields to a product's site-search document, each with a `context` and a `boost`, or replace/drop a built-in one by re-using its id. See [site search](com_configbox_site_search.md). |
| `onConfigboxGetSearchIndexProperties` | `()` | M | declare properties of the product, its pages, questions or answers searchable (`model`, `property`, `context`, `boost`; `'siteSearch' => false` switches one off) — for core properties; a store's own property says `'siteSearch' => ...` in its definition instead. See [site search § 3a](com_configbox_site_search.md), and the walkthrough in [customizing the site search](com_configbox_site_search_customizing.md). |
| `onConfigboxSearchIndexUpdate` | `($productIds)` | R | ConfigBox products whose search document changed in this request (once, at its end), or every product in a full run: feed a search of your own (Algolia, a second index) with `ConfigboxSearchIndexHelper::getDocument()`. The host's own search is fed already, by `KenedoPlatform::updateSearchIndex()`. See [site search § 4](com_configbox_site_search.md#4-keeping-it-current). |
| `onConfigboxGetCatalogSearchProviders` | `()` | M | return `ConfigboxCatalogSearchProvider` instances: a search engine the chat advisor's `find_products` and the storefront MCP's `cbx_shop_search_products` ask before the built-in scorer. See [site search § 7](com_configbox_site_search.md). |

### Webhook events

| Event | Signature | Style | Purpose |
|---|---|---|---|
| `onConfigboxGetWebhookEvents` | `(array &$events)` | A | add webhook events of your own. Add one entry per new key: `group` (the heading it is listed under on the webhook form), `label` (one line: what happened), `carries` (when it fires), `resource` (a resource type of the commerce API such as `order`, an entity of the entity API such as `product`, or `null`). A key the component already uses, or an entry without `group`, `label` or `resource`, is ignored. |

An added event is offered on the store's webhook form, accepted by the REST API's webhook entity and listed
in the `webhooks` section of the store's OpenAPI document (`/cbx-api/v1/openapi.json`). Fire it from your
own code with `ConfigboxWebhookEvents::emit($key, $id, $changes, $context, $keyPart)`: the payload carries
the resource exactly as its GET returns it, `$changes` as `field => array(from, to)`, `$context` as a plain
array, and `$keyPart` makes the delivery id `<key>:<id>:<keyPart>` (the same keyPart for the same occurrence,
so a receiver can spot a repeat). Prefix your keys with something of your own (`acme.order_exported`) so a
later component event never takes the name. The [webhook reference](../technical/reference/webhooks/README.md)
documents the component's events only; customers' own webhooks offer a fixed list and do not see added events.

```php
// data/customization/custom_observers/OwnWebhookEvents.php   (→ class ObserverOwnWebhookEvents)
class ObserverOwnWebhookEvents {
    function onConfigboxGetWebhookEvents(array &$events) {
        $events['acme.order_exported'] = array(
            'group' => 'Acme',
            'label' => 'An order was exported to the warehouse',
            'carries' => 'After the nightly export wrote the order to the warehouse file.',
            'resource' => 'order',
        );
    }
}

// in your export, after an order was written:
ConfigboxWebhookEvents::emit('acme.order_exported', $orderId, array(), array('file' => $fileName), 'exported');
```

## 6. Worked example — webhook on a placed order

React when an order is placed (status set to "checked out"), additive and side-effect-only.

```php
// data/customization/custom_observers/OrderWebhook.php   (→ class ObserverOrderWebhook)
<?php
defined('CB_VALID_ENTRY') or die();

class ObserverOrderWebhook {

    function onConfigBoxSetStatus($orderId, $status) {

        // Only fire for the "checked out" status.
        $checkedOut = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', array('checked out'), true);
        if ($status != $checkedOut) {
            return;
        }

        // Load order data and post it somewhere. Keep it fast / fail-soft — don't break checkout.
        try {
            $order = KenedoModel::getModel('ConfigboxModelOrderrecord')->getOrderRecord($orderId);
            // … send $order to your endpoint …
        }
        catch (Exception $e) {
            KLog::log('OrderWebhook failed for order '.$orderId.': '.$e->getMessage(), 'error');
        }
    }
}
```

Then register it (admin Connectors screen, or a migration):

```sql
INSERT INTO `#__configbox_connectors` (`name`,`ordering`,`published`,`after_system`,`file`)
VALUES ('Order webhook', 100, 1, 1, 'OrderWebhook.php');
```

Clear the cache, place a test order, confirm the webhook fired.

---

## 7. Deployment checklist

```
data/customization/
  custom_observers/
    <File>.php                 ← class Observer<File> with methods named after events
  updates/
    <version>.php              ← (optional) migration inserting the #__configbox_connectors row
```

1. **Write the observer** `data/customization/custom_observers/<File>.php` → class `Observer<File>`,
   implementing only the event methods you need.
2. **Match the event signature exactly**, including `&` on by-reference params (§3.2/§5).
3. **Register a connector row** (`#__configbox_connectors`) — admin Connectors screen or a migration. Set
   `published = 1` and choose `after_system` (1 = after built-ins, 0 = before) per §3.3/§4.
4. **Clear the CBX cache** (the connector list is cached).
5. **Keep handlers fast and fail-soft** — observers run inside live flows (checkout, save). Catch your own
   exceptions; don't let a webhook break an order.
6. **Verify manually** — trigger the real event and confirm your method ran (and, for augment events, that
   your mutation stuck). The core's end-to-end suite does not know your customization, so add a test of your own
   ([Testing your customization](com_configbox_customization_overview.md#testing-your-customization)).

---

## 8. Conventions & gotchas

- **Two-part deployment**: the file *and* a published connector row. No row → never runs (§4).
- **`Observer<File>` naming** — class name = `Observer` + the file's basename (`:22`,`:41`).
- **`&` on by-reference params** or your augmentation is lost (§3.2). Copy the built-in signature.
- **`after_system` controls ordering** and therefore "last wins" for `returnLast` compute events (§3.3).
- **The connector list is cached** — clear cache after DB changes.
- **`onConfigBoxSetStatus` is the main order hook**; the `onOrderPlaced`-style names are *not* events (§5).
- **Fail-soft and fast** — observers run in checkout/save paths; an unhandled exception can break the flow.
- **Verify the signature at the call site** (`grep triggerEvent('<Event>'`) — params and `returnLast` vary
  by version.
- **Escape/quote in migrations and DB writes** — `getQuoted()`; follow neighboring code.

---

## See also

- `com_configbox_customization_overview.md` — the extension-point map (observers are the **registration**
  mechanism).
- `com_configbox_overriding_controllers_and_models.md` — when you must *change* behavior rather than react
  to it; explains why observers/property-injection are preferred over class replacement.
- `com_configbox_payment_connectors.md` — payment integrations (a related connector mechanism).
- `technical/com_configbox_migrations.md` — delivering the `#__configbox_connectors` row via migration.
- `external/kenedo/classes/KenedoObserver.php` — the dispatcher: registration order (`:29-62`), dispatch +
  `returnLast` (`:54-89`).
- `observers/` — built-in observers (Orders, Notifications, ConversionTracking, Tracking, …) as worked
  references.
