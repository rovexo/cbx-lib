# The legal layer of the checkout — customizing it

> **Audience:** developers customizing a store · **Scope:** the terms checkbox and links in the Commerce checkout,
> the made-to-spec notice, the delivery line, the withdrawal on the order page, the legal part of the order
> confirmation and its PDFs, the kept versions of the texts, the privacy policy page, the store's text pages, the
> newsletter consent log · **Last reviewed:** 2026-12-21

**TL;DR** — Every piece is a template part you can override, every decision fires an event, every text is a
`KText` key. The store's texts themselves are Store information fields (no code). The server keeps the rules:
an override can reword or restyle the box, but an order without `legal_accept=1` is refused while the store asks
for acceptance.

## What exists

| Piece | Where |
|---|---|
| Terms, privacy notice, withdrawal policy, model withdrawal form, delivery information, what happens after a withdrawal, the optional imprint | Store information (`ConfigboxModelShopData`: `tac`, `privacypolicy`, `refundpolicy`, `withdrawalform`, `deliveryinfo`, `withdrawal_after`, `imprint`; translatable). The imprint (legal notice) is optional - most sites keep theirs in their own content: empty, it has no page (404) and no link; written, the checkout's "Legal" links and every e-mail's footer link it. `withdrawal_after` is shown when a customer withdraws and in the confirmation; empty = the standard wording `WITHDRAWAL_AFTER_DAYS` with the deadlines of the store country's law, or `WITHDRAWAL_AFTER_PROMPTLY` where the country rules have none (`ConfigboxWithdrawal::getAfterHtml()`, `ConfigboxComplianceRules::getWithdrawalTerms()`) |
| Settings | Settings › "Legal texts and right of withdrawal": `legal_acceptance_required`, `withdrawal_enabled`, `withdrawal_period_days`, `withdrawal_period_start` (`delivery`/`order`), `withdrawal_delivery_days` (for `delivery`: days added to the day the order was marked shipped, 7), `made_to_spec_default`, `checkout_delivery_costs` (`included`/`extra`) |
| Per product | `made_to_spec` (1 yes, 0 no, 2 the store's default) |
| What a customer accepted | table `cbx_legal_acceptance`: document type and id (`order`, `quote`, `classic_order`), party, channel (`storefront`, `classic`, `agent`, `api`), time, language, a SHA-256 fingerprint and the texts' fingerprints, `text_versions` (JSON, text key => id of the kept version the customer saw), `privacy_url` (the outside privacy page linked at the time, when the privacy policy is not ConfigBox's text), the made-to-spec notice and its products, `order_button` (the words on the button the customer ordered with; NULL without a button) |
| Kept versions of the texts | table `cbx_legal_text_version`: store, text key (`terms`, `privacy`, `withdrawal`, `withdrawalform`, `deliveryinfo`, `withdrawalafter`, `accessibility`, `imprint`), language, number, content, SHA-256 of the content, time, who (`created_by` / `created_by_name`), source (`admin` a save of Store information, `checkout` a text that changed without a save, `migration` the texts there were when versions came in). Rows are never changed or deleted. |
| Privacy policy page | Settings › Data protection: `privacy_policy_source` (`site` the site's own privacy page, `store` ConfigBox's privacy text, `url` an address of my own - `privacy_policy_url`) |
| Withdrawals | table `cbx_order_withdrawal`: one row per order - with `channel` (`online`, or `email`/`post`/`phone`/`other` for one the store recorded by hand, `recorded_by_name`), `goods_received_at` / `goods_received_by_name` ("Mark goods as received back"). The refund is `ConfigboxOrderRefund`'s ([Invoices and refunds](com_configbox_invoices_and_refunds.md)). |
| Newsletter consent | table `cbx_consent_log` (old name `configbox_consent_log`): every change of the newsletter flag, with time, source and the wording shown |

The privacy tools (export and anonymise) know the acceptances as the area `legal`. The kept versions hold the
store's texts, no personal data: anonymising a customer leaves them alone, and the orders keep their links to them.

Helpers: `ConfigboxLegalAcceptance`, `ConfigboxLegalTextVersions`, `ConfigboxLegalPdf`, `ConfigboxPrivacyLinks`,
`ConfigboxWithdrawal`, `ConfigboxConsentLog` (methods `public static` or `protected`, none `final`; override a
class through the system overrides if you must).

### Kept versions

Saving Store information (`ConfigboxModelShopData::store()`) calls `ConfigboxLegalTextVersions::snapshotStore()`:
each text that changed, in each language, becomes a new version. An acceptance calls `getCurrentVersionIds()`,
which also keeps a version when a text changed without a save (an override, the event `onConfigboxLegalTexts`, SQL),
so the version an acceptance names is always the text the customer saw. Where the store wrote no model withdrawal
form, the statutory form as it was rendered is kept. Store information shows the history under each text (view
`adminlegaltextversions`: date, who saved it, how many orders accepted it); each version opens read-only
(controller and view `adminlegaltextversion`), and the order page links to the versions the customer accepted.

### The order confirmation's PDFs

The order confirmation (`ConfigboxCommerce2OrderMail`, kind `customer_received`, mail key `attachLegal`) attaches the
texts as PDFs, each the exact version accepted (`ConfigboxLegalPdf::getDocuments()`):

| Key | File (text key) | When |
|---|---|---|
| `terms` | `Terms-and-conditions.pdf` (`LEGAL_PDF_FILE_TERMS`) | every order |
| `withdrawal` | `Withdrawal-policy.pdf` (`LEGAL_PDF_FILE_WITHDRAWAL`) | a consumer's order (`ConfigboxWithdrawal::isConsumerOrder()`) |
| `withdrawalform` | `Model-withdrawal-form.pdf` (`LEGAL_PDF_FILE_FORM`) | a consumer's order |

The privacy policy is not attached - it is not a term of the contract, and an outside page cannot be kept. An order
from before versions were kept gets the texts as they stand. The PDFs are the view `legaltextpdf` (parts `default`,
`section`, `header_footer`; the styles of `pdfdocument`). Set `attachLegal` to `false` in `onConfigboxCommerceBeforeOrderMail` to
send none.

### The privacy policy page

`ConfigboxPrivacyLinks::getPrivacyPolicyUrl()` is the one address the checkout, the AI assistant's notice, the
customer area and the order mail link to. It takes the source chosen in `privacy_policy_source`; when that one is not
there (the platform names no privacy page, the store wrote no privacy text, no address is given) it takes the next
that is - site, store text, own address - and the dashboard's setup check `privacy-page` says so. Without a choice
it is the site's page where the platform names one, else the store's text (migration 3.8.422 sets existing stores:
`url` where an address was filled in). The site's page comes from the optional platform method
`KenedoPlatform::p()->getPrivacyPolicyUrl()` (WordPress: its privacy page; Joomla, Magento and standalone answer ''
today). The event `onConfigboxGetPrivacyPolicyUrl` (`&$url`) has the last word. When the address is not ConfigBox's
own text (`ConfigboxPrivacyLinks::isExternal()`), the acceptance records the address and the time (`privacy_url`)
instead of a version, and the text is left out of the fingerprint.

## Template parts

All parts load with `$this->renderView('<part>')`, so a file of the same name in
`data/customization/templates/<view>/` replaces it (see
[Views & templates](com_configbox_overriding_views_and_templates.md)).

| View | Part | What it shows | Variables on `$this` |
|---|---|---|---|
| `commerce2checkout` | `legal` | the checkbox before the order button, its wording with the links (consumer and business wording) | `legalAcceptanceRequired`, `legalUrls` (key => URL: `terms`, `privacy`, `withdrawal`, `withdrawalform`, `deliveryinfo`, `imprint` - a text left empty has none), `legalLinks` (key => `title`, `url`, `html`, `date`, `consumerOnly`), `isConsumer` |
| `commerce2checkout` | `review` | "Review & place order" with the order button; beside it "You pay € … incl. VAT" (`.commerce2-place-order-row` > `.commerce2-place-order-total`, from `getYouPayText()`; the script keeps it current from the summary's `data-you-pay` and hides it when the button says "Pay …") | `getYouPayText()` |
| `commerce2checkout` | `summary` | the totals: a tax line per rate (two taxes = two lines, named), "Tax exempt" with the certificate and its end date for an exempt customer (`.commerce2-summary-tax-exempt`, `.commerce2-summary-exemption`) | `treatment`, `getYouPayText()` |
| `commerce2checkout` | `reviewline` | one cart line in "Review & place order": picture, title, price, quantity and dispatch, the made-to-spec badge and the collapsible configuration | `reviewPosition`, `reviewPositionKey`, `getSelectionRows($position)`, `isMadeToSpec($position)`, `getDispatchText($position)` |
| `commerce2checkout` | `madetospec` | the notice naming the products without a right of withdrawal, with the withdrawal policy link | `madeToSpecTitles`, `getMadeToSpecText()`, `legalLinks` |
| `commerce2checkout` | `delivery` | the delivery line inside the totals ("plus shipping" with its note, or "Included") | `deliveryCostsMode`, `deliveryCostsText`, `urlDeliveryInfo` |
| `commerce2checkout` | `legallinks` | the "Legal" links under the summary | `legalLinks` |
| `commerce2checkout` | `legaldialogs`, `legaldialog` | one `<template>` per text the checkout opens in a dialog instead of leaving the page (`legaldialog` is one of them) | `legalLinks`, `legalDialog` (the entry being rendered) |
| `commerce2checkout` | `summarylines` | now also the configuration and the dispatch time per line | `showSelections`, `getDispatchText($position)` |
| `commerce2order` | `default` | the order page; each line shows the made-to-spec badge on a consumer's order and folds its configuration under "Your configuration (N selections)" (`ConfigboxSelectionList::renderLineDetails()`) | `lines`, `madeToSpecLineIds` (line id => true), `getLineSelectionsHtml($line)` |
| `commerce2order` | `withdrawalafter` | "What happens next": the store's `withdrawal_after` text or the standard wording, in the confirming and the done step | `withdrawalAfterHtml` |
| `commerce2order` | `withdrawal` | the "Right of withdrawal" section of the order page: offered, confirming (what is sent back), done (right after sending, `withdrawal_sent=1`, with "Back to the order") or closed (period ended / made to specification / refunded in full) | `withdrawalState`, `withdrawalJustSent`, `withdrawal`, `withdrawalBlocker`, `withdrawalClosedKind` (`period`, `made_to_spec`, `refunded`, `other`), `withdrawalDeadlineText`, `withdrawalExcludedTitles`, `withdrawalReturnLines` (title, quantity, priceHtml), `urlWithdrawalPolicy`, `urlWithdrawStart`, `urlWithdrawCancel`, `urlWithdrawPost` |
| `commerce2ordermail` | `legal` | the order confirmation's made-to-spec notice, where to withdraw online (consumers) and the line naming the attached PDFs. The seller's details and the links to the legal texts are in the footer of every mail (`emailtemplate`, `default`) | `showLegal`, `isConsumer`, `sellerFacts`, `legalHeading`, `legalAttachedNote`, `legalFileNames`, `legalUrls`, `madeToSpecTitles`, `madeToSpecLineIds`, `withdrawalNote`, `withdrawalUrl` (`legalTexts`, `withdrawalFormText` stay for templates that print the texts) |
| `salesorder` (back office) | `legal` | the acceptance (one row per text with a link to its kept version); loads `withdrawal` | `legalAcceptance`, `legalVersions` (key => label, date, url), `legalIsConsumer`, `madeToSpecTitles` |
| `salesorder` (back office) | `withdrawal` | the withdrawal card: declared (when, how), items with their amounts, message, confirmation, goods back, refunded, refund due; its state (`data-withdrawal-state` `open`/`received`/`refunded`) and the actions "Mark goods as received back" (task `markWithdrawalGoodsReceived`) and "Mark as refunded" (`[data-cb-open-refund]` opens the refund card's form). Without a withdrawal it loads `withdrawal_record` | `withdrawal`, `withdrawalItems`, `withdrawalCard` (`canRecord`, `canChange`, `refundState`, `canRefund`, `today`, `channels`, `urlRecord`, `urlGoodsReceived`) |
| `salesorder` (back office) | `withdrawal_record` | "Declared by e-mail or post? Record a withdrawal by hand": date, how, the customer's words, confirmation e-mail yes/no (task `recordWithdrawal`, `ConfigboxWithdrawal::recordByHand()`) | `withdrawalCard` |
| `adminlegaltextversions` (back office) | `default`, `list` | under each text in Store information: "Version of …", the version history | `textKey`, `textLabel`, `versions` (each `date`, `author`, `languageName`, `isCurrent`, `orderCount`, `viewUrl`), `current`, `showLanguage` |
| `adminlegaltextversion` (back office) | `default`, `facts` | one kept version, read-only | `version`, `textLabel`, `facts` |
| `legaltextpdf` | `default`, `section`, `header_footer` | the PDFs of the order confirmation | `document` (fileName, title, sections), `section`, `shopData` |
| `withdrawalform` | `default`, `statutory` | the printable page; `statutory` is the EU model form, used when the store wrote none | `ownForm`, `traderLines`, `fields`, `declaration`, `footnote` |
| `legalpage` | `head` | the head of every legal page: "Legal", the title, "Last updated …" (the date of the current kept version) and Print; loaded with `renderPartOf('legalpage', 'head')`, so `templates/legalpage/head.php` changes all pages at once | `heading`, `updatedDate`, `autoPrint` (of the page that loads it) |
| `privacypolicy`, `terms`, `refundpolicy`, `deliveryinfo`, `accessibilitystatement`, `imprint` | `default` | the text pages (`imprint`: `heading`, `imprint`; it answers 404 while the store wrote none in the visitor's language); the privacy policy adds "On this page" (its h2 headings) and the note about downloading one's data | `heading`, `shopData`, `updatedDate`, `toc`, `urlYourData` |
| `refundpolicy` | `howto` | "How to withdraw": online in the customer area (signed-in customers), the model form, by e-mail or post | `urlWithdrawOnline`, `urlWithdrawalForm`, `storeEmail` |

**When the button is offered.** `ConfigboxWithdrawal::getBlocker()` decides, in this order: the store offers it
(`withdrawal_enabled`), the order is not waiting for its payment or cancelled, it is not withdrawn from already, it is
not **refunded in full** (`ConfigboxWithdrawal::isRefundedInFull()`, `ConfigboxOrderRefund::getState()` `full` -
`WITHDRAWAL_BLOCKER_REFUNDED`; a partial refund keeps the button), the buyer is a consumer, one line is not made to
the customer's specification and the period has not ended. The order page then shows the reason instead of the button
(`withdrawalClosedKind` `refunded` for a full refund). `onConfigboxWithdrawalBlocker` has the last word. The back
office's "Record a withdrawal by hand" does not ask `getBlocker()` - a customer may have withdrawn before the store
refunded - it refuses only an order withdrawn from already.

**Consumers and businesses.** The withdrawal link, the consumer wording of the checkbox and the made-to-spec notice
carry `data-cb-consumer-only`; the business wording carries `data-cb-business-only`. The server renders them for
the billing address it knows, and the checkout's script (`commerce2checkout`) switches them when the summary
answers `consumer` after the address or the company field changed. Keep the attributes in an override.

**Sentences with links.** The checkbox wordings and the order mail's withdrawal note are whole sentences whose
link text is marked, so each language words and inflects the link inside its sentence: `LEGAL_ACCEPT_CONSUMER_TEXT`
"I accept the {terms}terms and conditions{/terms} and have read the {withdrawal}withdrawal policy{/withdrawal}.",
`LEGAL_ACCEPT_BUSINESS_TEXT`, `LEGAL_ACCEPT_PRIVACY_TEXT` ({privacy}), `ORDER_MAIL_WITHDRAW_OTHERS_TEXT` /
`ORDER_MAIL_WITHDRAW_ALL_TEXT` ({link}). `ConfigboxLegalAcceptance::linkMarkedText($text, $links)` escapes the
sentence and turns each `{key}…{/key}` into the opening tag given for that key; a marker without a tag stays plain
text. Keep the markers when you reword these in `overrides.ini`.

**The pages' addresses, on every platform.** `ConfigboxLegalAcceptance::getPageUrls($absolute)` is the one place that
names the legal pages (key => URL, only the texts the store wrote): the checkout, the e-mail footer, the agent platforms
and the setup assistant's "Open the page" read it. With `$absolute` it gives the storefront's address from anywhere -
the back office and the console included (`ConfigboxInvitationHelper::getStorefrontUrl()`). Joomla has a menu item type
per page ("Imprint Page" for the imprint); WordPress and Magento link the address it gives - put it into the site's
own footer or menu.

**Keep the field name.** An overridden `legal` part must post `legal_accept=1` (the constant
`ConfigboxLegalAcceptance::REQUEST_FIELD`) — the server refuses the order otherwise. Give the box
`class="commerce2-legal-accept-input"` and `data-required="1"` to keep the page's own check and message.

**The words on the order button are recorded.** Part `review` sends them in the hidden
`<input name="order_button" data-cb-order-button>` (`ConfigboxLegalAcceptance::REQUEST_FIELD_ORDER_BUTTON`), which
`configbox/commerce2checkout` keeps in step with the button ("Pay € 112.00" for a method that pays online); the
acceptance row stores them in `order_button` and the back office shows them as "Order button". An overridden `review`
part keeps the input, or the record falls back to `COMMERCE2_CHECKOUT_PLACE_ORDER`.

## Events

| Event | Signature | Style | Purpose |
|---|---|---|---|
| `onConfigboxLegalTexts` | `(&$texts)` | A | the store's texts, key => HTML (`terms`, `privacy`, `withdrawal`, `withdrawalform`, `deliveryinfo`, `imprint`), before empty ones are dropped. Add or change a text; what is here is linked, fingerprinted and mailed. |
| `onConfigboxBeforeLegalAcceptance` | `(&$row, $docType)` | A | an acceptance is about to be stored; change the row or throw to stop storing it (the order is not stopped). |
| `onConfigboxAfterLegalAcceptance` | `($row, $docType)` | R | an acceptance was stored. |
| `onConfigboxBeforeLegalTextVersion` | `(&$row)` | A | a new version of a text is about to be kept (`store_id`, `text_key`, `language_tag`, `version_number`, `content`, `content_hash`, `created_by`, `created_by_name`, `source`). |
| `onConfigboxAfterLegalTextVersion` | `($row)` | R | a version was kept (with its `id`) - e.g. to archive it elsewhere. |
| `onConfigboxLegalPdfs` | `(&$documents, $order)` | A | the PDFs of the order confirmation before they are made: add, change or drop documents (key => `fileName` without .pdf, `title`, `sections` each `key`, `title`, `html`, `date`). |
| `onConfigboxGetPrivacyPolicyUrl` | `(&$url)` | A | the privacy policy address everything links to, after the setting was applied. |
| `onConfigboxWithdrawalIsConsumer` | `(&$isConsumer, $order)` | A | whether the order is a consumer's. Core follows the order's buyer type ("I'm buying as", `private` = consumer; see [Buyer type](com_configbox_buyer_type.md)); an order without one (made before the feature) is guessed: no for orders with a VAT ID or a company in the billing address, intra-EU exempt orders, PunchOut orders and people of an approved company or sales partner. |
| `onConfigboxWithdrawalDeliveryDays` | `(&$days, $order)` | A | the days for delivery added to the order's `shipped_at` before its withdrawal period starts (`ConfigboxWithdrawal::getDeliveryDays()`, used by `getDeadline()` and so by the button, its "until" date, `getBlocker()` and the back office's buyer card). Starts as the setting `withdrawal_delivery_days`; not fired where the period starts with the order. Set the real figure from your carrier's tracking (e.g. the days between `shipped_at` and the delivery scan) - the law starts the period on actual receipt, so never set fewer days than the parcel took. |
| `onConfigboxWithdrawalBlocker` | `(&$blocker, $order)` | A | why the order cannot be withdrawn from now ('' = it can). Set a text to refuse, '' to allow. |
| `onConfigboxBeforeWithdrawal` | `(&$row, $order)` | A | the declaration is about to be stored; throw a `KenedoValidationException` to refuse with its message. |
| `onConfigboxAfterWithdrawal` | `($row, $order)` | R | the declaration is stored, before the mails. |
| `onConfigboxWithdrawalMail` | `(&$mail)` | A | a withdrawal mail is about to go out: `kind` (`customer`, `store`), `orderId`, `to`, `subject`, `html`, `text`, `send`. |
| `onConfigboxWithdrawalGoodsReceived` | `($row, $orderId)` | R | the store marked the goods as received back (`goods_received_at`, `goods_received_by_name`). A declaration recorded by hand goes through `onConfigboxBeforeWithdrawal` / `onConfigboxAfterWithdrawal` like one made online; its row has `channel` and `recorded_by_name`. |
| `onConfigboxConsentChanged` | `($row)` | R | the newsletter consent of a customer changed (`customer_id`, `consent_kind`, `value`, `changed_at`, `source`, `wording`, `language_tag`). |

JavaScript (`configbox/legalpages`): `cb.legal.print` bubbles from the print button (`[data-cb-print]`) before the
print dialog; `preventDefault()` stops it. A page opened with `print=1` prints by itself (`[data-cb-autoprint]`).
`cb.legal.dialog` (detail `{key}`) bubbles from a link with `data-cb-legal-dialog="<key>"` before the checkout opens
the text in a dialog (from `<template id="cb-legal-dialog-<key>">`); `preventDefault()` lets the link open the page
instead. Forms with `data-cb-busy-on-submit` get `is-busy` / `aria-busy` while
they send.

## Styles

Hooks: `.cb-legal-versions*` (the history in Store information), `.cb-order-legal*` (the order page's acceptance),
`.cbx-order-mail-legal-attached`, `.cbx-order-mail-legal-file` (the mail), `.commerce2-legal`, `.commerce2-legal-links`, `.commerce2-legal-accept`, `.commerce2-made-to-spec`,
`.commerce2-made-to-spec-badge`, `.commerce2-review-lines`, `.commerce2-review-line*`, `.commerce2-review-config-toggle`,
`.commerce2-review-config-list`, `.commerce2-summary-delivery`, `.commerce2-summary-delivery-note`, `.commerce2-summary-legal`,
`.cb-legal-dialog`, `.commerce2-summary-item-dispatch`, `.commerce2-withdrawal`, `.commerce2-withdrawal-form`,
`.commerce2-withdrawal-unavailable`, `.cb-order-withdrawal*`, `.cb-legal-page`, `.cb-legal-page-head`, `.cb-legal-toc`,
`.cb-legal-howto`, `.cb-legal-your-data`, `.cb-legal-print`,
`.cb-withdrawal-form-blank`, `.commerce2-place-order-total`, `.commerce2-summary-tax-exempt`, `.commerce2-summary-exemption`,
`.commerce2-withdrawal-after*`, `.cb-order-withdrawal-actions`, `.cb-order-withdrawal-record*`. All with `--cb-*` tokens and one class of specificity.

## Texts

Every text is a `KText` key: the labels and messages `LEGAL_*`, `WITHDRAWAL_*`, `MADE_TO_SPEC_*`,
`CHECKOUT_DELIVERY_*`, `ORDER_MAIL_SELLER_*`, `ORDER_MAIL_LEGAL_*`, `LEGAL_VERSION*`, `LEGAL_PDF_*`,
`PRIVACY_POLICY_SOURCE_*`, `SETUP_CHECK_PRIVACY_*`; the PDFs' file names are texts too (`LEGAL_PDF_FILE_*`). The
lines of the EU model withdrawal form (`WITHDRAWAL_FORM_*`) are the official wording of Directive 2011/83/EU Annex I(B)
in each EU language pack - reword them only where the law of the store's country allows it. Reword them in `overrides.ini`
([Language overrides](com_configbox_language_overrides.md)). The order button is
`COMMERCE2_CHECKOUT_PLACE_ORDER` ("Order with obligation to pay"); keep the duty to pay in your wording where
EU law applies.

## Proven by

`tests/specs/frontend/legal-checkout.spec.ts` LEGAL-08/09 work a withdrawal off in the back office and record one
by hand; LEGAL-07 overrides the `legal` part with a store's own wording and
places an order with it. `tests/specs/backend/legal-versions-oss-bzst.spec.ts` pins the kept versions, the PDFs of
the order mail for a consumer and a business, the business checkout and an export format of the store's own.
