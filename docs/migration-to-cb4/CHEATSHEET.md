# CBX 4 — consolidated old → new identifier cheat-sheet

**One flat lookup table of every renamed/removed identifier in the CBX 4 refactor**, across all
domains (element→question rename, option/answer collapse, admin theming, configurator store). Built for the
"amend the customizations" workflow: load this, scan the customization for any **Old** token, apply the
**New**, then heed the **Status** column.

This is the *index*. The exhaustive per-domain references, with worked conversions and the per-file decision
procedure, are:
[element-question-rename.md](element-question-rename.md) ·
[answers-collapse-deep-dive.md](answers-collapse-deep-dive.md) ·
[model-property-customizations.md](model-property-customizations.md) ·
[controllers-models-and-properties.md](controllers-models-and-properties.md) ·
[breaking-changes-log.md](breaking-changes-log.md).

> **Not upgraded yet? Read [pre-upgrade-checklist.md](pre-upgrade-checklist.md) first.** Core update
> scripts run *before* customization ones, so a handful of fixes can only ship on the **old** core —
> one of them (orphaned option strings, §0 #13) is unrecoverable afterwards.

Every pair below was verified against the CB4 code (not memory). If a row and a playbook ever disagree,
the playbook wins — flag it.

---

## How to read the Status column

| Tag | Meaning | What it means for you |
|---|---|---|
| 🟢 **shim** | Core keeps the old identifier working (alias/deprecated method/legacy key). | Cleanly-written code still runs; update at leisure, a deprecation is logged. |
| 🔴 **manual** | Hard rename/removal, **no shim**. | You must edit the customization or it breaks (fatals or silently wrong). |
| 🟡 **manual+data** | Code side may be shimmed, but stored **data** must be migrated too. | Edit code **and** ship a `data/customization/updates/` migration. |
| 🟠 **data-migrated, code not** | Core rewrote the stored **data** to the new vocabulary; your code that reads or writes it was **not** touched. | **The data moved out from under your code.** Nothing fatals — your reader just gets `null` and your writer produces rows nothing evaluates. Must be fixed in the same release as the upgrade. |
| ⛔ **removed** | The thing is gone with no successor. | Delete the reference / rethink the feature. |

> 🟠 is not a milder 🔴 — it is the **most dangerous** tag on this sheet, because "core migrated it for
> you" reads as reassurance and the failure is invisible. See "How this breaks silently" below.

> ✅ **Both DB migrations ship and run automatically.** element→question is `helpers/updates/3.5.2.php`;
> the option/answer collapse is **`helpers/updates/3.5.3.php`** (+ `3.6.2.php`, which backfills the
> `answers.option_id` breadcrumb on databases collapsed before it existed). They run during the package
> install/upgrade itself, so rows tagged **collapse** that say the core "migrates" data describe **released
> behaviour** — the DB is already converted by the time you look at it. What the core does *not* migrate is
> your own customization tables: see §3.8 of
> [answers-collapse-deep-dive.md](answers-collapse-deep-dive.md) for the hand-over via `answers.option_id`.

> ⚠️ **The stacked rename — never emit the intermediate name.** The option/answer collapse first produced
> `answer_to_element` / `element_to_answer` (and `answer.element_id`), then the element→question rename
> renamed those to the **live** `answer_to_question` / `question_to_answer` / `answer.question_id`. This
> sheet always lists the **final** target. The intermediate `*_element*` forms still resolve **only as legacy
> aliases** — do not target them in new code.

---

## 0. How this breaks silently — read this first

The loud failures in this migration (a missing table, a class that no longer exists) are fixed in
minutes: PHP tells you exactly where to look. **Everything that actually costs time fails silently** —
wrong-but-plausible behaviour, no exception, no log line, nothing to grep for and nothing a smoke test
catches. Real migrations of heavily-customized sites hit these, in roughly this order of pain (1–6 from
the first ports, 7–13 from a migration of a site with ~500 customization classes):

| # | Silent failure | Why nothing throws | Cheat-sheet section |
|---|---|---|---|
| 1 | **Two-step answer creation writes duplicate rows.** Old code created an "option", then an "xref" linking it to the question. Both model names are now shims for the *same* model, so it inserts an orphan answer plus a real one, on every create. | The shims are documented as the *safe* option. Deleting them would have fataled loudly. | §3 ⚠️ |
| 2 | **Stored rule/calc JSON was migrated; your code that reads it was not.** Core rewrote every rule to `{"type":"QuestionProperty","questionId":…}`. A custom condition class still reading `$conditionData['elementId']` gets `null`. | `null` is a valid array miss, not an error. Every custom rule silently stops matching. | §7 🟠 |
| 3 | **Code that *writes* rules still emits the old vocabulary.** The dispatcher builds a class name from the stored `type` string, so `"type":"ElementAttribute"` resolves to a class that no longer exists — the rule simply never evaluates. | Writers are easy to forget: the data migration makes all *existing* rows look correct. | §7 🟠 |
| 4 | **Property reads on model records** — `$answer->element_id` returns `null` → `(int)` → `0`. A guard comparing against it never fires again. | It looks like PHP, not SQL, so a "search your raw SQL" sweep misses it entirely. | §2 |
| 5 | **Translation lookups keyed by the old option id.** `answers.option_id` still *exists* as a breadcrumb, so the lookup keeps returning *something* — usually the wrong string. | A wrong label is not an error. Directly user-visible. | §9 |
| 6 | **The rule editor un-migrates rows on re-save.** A custom condition chip still carrying `data-element-id` is serialized back into the stored JSON (camelCased) every time an admin saves the rule. Chip markup must be rewritten too: `data-element-id` → `data-question-id`. | The data migration rewrote the row, readers read the new keys, tests pass — the stale chip markup only fires when a human edits a rule. | §7 🟠 |
| 7 | **`model_property_customization/admin<x>.php` of the *other* renamed models is never loaded.** Only the questions and answers models declare `getLegacyCustomizationAliases()`; a site's `adminproducts.php`, `admincustomers.php`, `admincustomergroups.php`, `adminlistings.php`, … is not looked for at all. | The loader only `is_file()`s the names it knows. Every custom field vanishes from forms, records and generated types. | §10 |
| 8 | **Your own `ConfigboxModelAdmin<X>` models become "Model file not found".** The `getModel()` shim strips `Admin` from *every* requested name, including models your customization declares (`models/adminfoo.php`), then looks for `foo.php`. | This one throws — but only on the first request that asks for the model, often a frontend page, and the message blames a file you never had. | §3 |
| 9 | **Model-derived names are data, not classes — nothing shims them.** Filter keys `'adminproducts.published'`, multiselect join aliases `xref_adminproducts_admincustomergroups`, translatable sort keys `translation_admin<x>_title.text`. A stale filter key is *ignored*, so `getRecords()` returns the **unfiltered** set. | No error. If the filter was the access gate (customer-group visibility, "only this user's records"), the page now shows everything. | §15 |
| 10 | **Observer model-name guards.** `onAfterStoreRecord($modelName, …)` now receives `'products'`, `'customers'`, `'questions'`, `'answers'` — so `if ($modelName != 'admincustomers') return;` returns always. | The event still fires with the same arguments; the handler just never gets past its first line. | §15 |
| 11 | **One throw inside a `customPropertyDefinitions…()` function drops ALL of that model's custom properties** — and the state is then baked into the cache. The loader catches the `Throwable`, logs `Skipping customization function …` and carries on. | Readers see absent properties (`null` labels, empty SKUs), far from the cause; after you fix the file the storefront keeps rendering from the cache built without them. | §10 Trap 4 |
| 12 | **An overridden `canDelete()` that returns `false` no longer stops the delete.** `KenedoModel::delete()` ignores the return value; only a thrown `KenedoValidationException` refuses. | Returning `false` is legal PHP. The record is gone. | §4 |
| 13 | **Orphaned option strings shadow the right answer titles — and it cannot be repaired afterwards.** Update 3.5.3 deletes option-keyed strings by joining the options table, so strings of options *deleted long ago* survive; option ids and answer ids share a number range, and the re-insert lets an existing row win. | The migration succeeds. Answer N simply shows the title of a dead option N. **Clean up BEFORE upgrading** — [pre-upgrade-checklist.md](pre-upgrade-checklist.md) §3. | §9 |

**The single most valuable debugging habit:** query the database for what the stored JSON *actually*
contains rather than reasoning about it. Start here, before reading any code:

```sql
SELECT `rules` FROM `#__configbox_answers` WHERE `rules` != '' LIMIT 1;
```

If that shows `questionId` and your code says `elementId`, you have found failure #2 in ten seconds.

---

## 1. DB tables (raw SQL)

| Old | New | Status | Domain |
|---|---|---|---|
| `#__configbox_elements` | `#__configbox_questions` | 🔴 manual | rename |
| `#__configbox_xref_element_option` | `#__configbox_answers` | 🔴 manual · collapse-data | collapse |
| `#__configbox_options` | ⛔ removed — columns folded onto `#__configbox_answers` | ⛔ removed | collapse |
| `#__configbox_listings` | `#__configbox_lists` | 🔴 manual | list (3.5.1) |
| `#__configbox_xref_listing_product` | `#__configbox_xref_list_product` | 🔴 manual | list (3.5.1) |

> Hard-coded table prefixes evade grep. Also search the bare stems `configbox_elements`, `configbox_options`,
> `xref_element_option` (e.g. `e5xae_configbox_options`), not only the `#__` form.

> **Three places no code grep reaches**, all of which name tables and columns with the *real* prefix:
> SQL **VIEWs / triggers / routines** over the renamed tables (a view goes invalid — `ERROR 1356` — only
> when first selected), **SQL stored as data** (report and export definitions, operator-typed queries),
> and code **outside `data/customization/`** (platform plugins, modules, CLI scripts, host templates).
> Queries to find them: [pre-upgrade-checklist.md](pre-upgrade-checklist.md) §5–§6.

## 2. DB columns (raw SQL / property reads)

| Old | New | Status | Domain |
|---|---|---|---|
| `element_id` (question FK, e.g. on answers, order configs, cart position configs) | `question_id` | 🔴 manual | rename |
| `element_id_a` … `element_id_d` (`#__configbox_calculation_codes`) | `question_id_a` … `question_id_d` | 🔴 manual | rename |
| `column_element_id`, `row_element_id`, `multielementid` (`#__configbox_calculation_matrices`) | `column_question_id`, `row_question_id`, `multiquestionid` | 🔴 manual | rename |
| `element_custom_1` … `element_custom_4` | `question_custom_1` … `question_custom_4` | 🔴 manual | rename |
| `element_css_classes` | `question_css_classes` | 🔴 manual | rename |
| `element_type`, `element_code` (`#__cbcheckout_order_configurations`) | `question_type`, `question_code` | 🔴 manual | rename |
| `label_element_custom_1..4`, `label_element_custom_translatable_1/2` (`#__configbox_config`) | `label_question_custom_*` | 🔴 manual | rename |
| `pm_regular_show_elements` / `pm_recurring_show_elements` (config + products) | `pm_*_show_questions` | 🔴 manual | rename |
| `pm_regular_show_elementprices` / `pm_recurring_show_elementprices` | `pm_*_show_questionprices` | 🔴 manual | rename |
| `xref_id` (`#__cbcheckout_order_configurations`) | `answer_id` | 🔴 manual · collapse-data | collapse |
| `option_id` (join key / strings key / `$answer->option_id` in code) | ⛔ removed — use the **answer id** (`answer.id`) | ⛔ removed | collapse |
| `#__configbox_answers`.`option_id` | ⚠️ **exists, but is a legacy breadcrumb only** — the old option id each answer came from. Nothing in CBX reads it; it is there *solely* to re-link customization data keyed by option id (§3.8). Never use it as a live join. NULL on DBs collapsed before `3.6.2`. | ℹ️ informational | collapse |

> `element_id` renames to `question_id` **only** as this entity's FK. Do **not** touch Joomla core
> `#__extensions.element` / `#__updates.element`, nor WordPress WPML `$translation->element_id` in
> `helpers/wordpress.php`.

> **These are property reads too, not only SQL.** The column rename reaches every model record you hold
> in PHP, and that half is routinely missed because a sweep for "raw SQL naming removed columns" does not
> look like it applies:
>
> ```php
> // BEFORE — no error; the property is simply absent, so this is null:
> if ((int)$answer->element_id !== $expectedQuestionId) { … }   // (int)null === 0 → guard never fires
> // AFTER:
> if ((int)$answer->question_id !== $expectedQuestionId) { … }
> ```
>
> Grep for `->element_id` and `['element_id']` separately from the SQL sweep.

### Product listing → product list (update `3.5.1`) — log entry 2026-07-11

The *product listing* concept is a **product list** everywhere. Kenedo's generic "listing" (any admin
list: `KenedoView::$listing`, `getPropertiesForListing()`, the `'listing'` definition key, `listingData`)
is **not** part of it and stays.

| Old | New | Status |
|---|---|---|
| `listing_id` (`#__configbox_xref_list_product`; also `$product->listing_id`) | `list_id` | 🔴 manual |
| `continue_listing_id` (`#__configbox_config`, `CbSettings`) | `continue_list_id` | 🔴 manual |
| `product_detail_panes_in_listings` (`#__configbox_products`) | `product_detail_panes_in_lists` | 🔴 manual |
| `$product->product_listing_ids` (products model, `ConfigboxCacheHelper::getProduct()`) | `product_list_ids` | 🔴 manual — `!empty(…)` just goes false |
| `ConfigboxModelAdminlistings`, `ConfigboxModelAdminproductlistingassignments` | `ConfigboxModelLists`, `ConfigboxModelProductListAssignments` | 🔴 manual — the `Admin*` shim only strips the prefix, it does not know `listings` → `lists` |
| `ConfigboxModelProductlisting`, `ConfigboxListingData` | `ConfigboxModelProductList`, `ConfigboxProductListData` | 🔴 manual |
| controllers/views `productlisting`, `adminlistings`, `adminlisting`, `adminproductlistingassignments` — **in a URL** | `productlist`, `adminlists`, `adminlist`, `adminproductlistassignments` | 🟢 shim (`KenedoController::getControllerClass()` alias map; Joomla menu links rewritten by 3.5.1) |
| the same names **as a class** (`ConfigboxControllerProductlisting`, `ConfigboxViewProductlisting`, …) | `…Productlist`, … | 🔴 manual |
| URL parameter `listing_id=` | `list_id=` | 🔴 manual — not aliased; an old hand-built link resolves the view and shows **no list** (menu items are rewritten) |
| `data/customization/templates/productlisting/` (and `adminlistings/`, `adminlisting/`) | `templates/productlist/` … | 🔴 manual — **silently dead**: the stock template renders instead |
| `model_property_customization/adminlistings.php` + `customPropertyDefinitionsAdminlistings()` | `lists.php` + `customPropertyDefinitionsLists()` | 🔴 manual — no legacy alias (§10) |
| view property `$this->listing` (productlist templates) | `$this->productList` | 🔴 manual |
| CSS `.listing-products`, `.listing-product*`, `.listing-was-price*`, `.product-listing-description`; admin `.intra-listing` | `.list-products`, `.list-product*`, `.list-was-price*`, `.product-list-description`; `.intra-list` | 🔴 manual |
| AMD id `configbox/productlisting`; cache keys `listing_to_product` / `product_to_listing` | `configbox/productlist`; `list_to_product` / `product_to_list` | 🔴 manual |
| language keys `FIELD_LABEL_PRODUCT_LISTING_IDS`, `TOOLTIP_PRODUCT_LISTING_IDS`, `ADD PRODUCT LISTING` | `FIELD_LABEL_PRODUCT_LIST_IDS`, `TOOLTIP_PRODUCT_LIST_IDS`, `ADD PRODUCT LIST` | 🔴 manual — a `language_overrides` entry under the old key is never read |
| WordPress: post type `cb_product_listing`, meta key `cb_listing_id`, shortcode `view="productlisting"` | `cb_product_list`, `cb_list_id`, `view="productlist"` | 🔴 manual for code that queries them |

### Customer fields (`#__configbox_users` + `#__cbcheckout_order_users`) — playbook: [customer-field-rename.md](customer-field-rename.md)

Same names on both tables; also stored as **data** in `#__configbox_user_field_definitions.field_name`
(rows rewritten by `3.7.0.php`), used as **form input names / CSS classes / validation fieldName values**,
and (with the augmented keys) as **template placeholders** (stored texts rewritten by `3.7.0.php` 🟠).

| Old | New | Status | Domain |
|---|---|---|---|
| `billingcompanyname`, `billingfirstname`, `billinglastname`, `billingphone`, `billingemail`, `billingcity` | `billing_company_name`, `billing_first_name`, `billing_last_name`, `billing_phone`, `billing_email`, `billing_city` | 🔴 manual | customer |
| `billingaddress1` / `billingaddress2` | `billing_address_line_1` / `_2` | 🔴 manual | customer |
| `billingzipcode` | `billing_postal_code` | 🔴 manual | customer |
| `billingcountry` / `billingstate` | `billing_country_id` / `billing_state_id` | 🔴 manual | customer |
| `billingsalutation_id`, `billingcounty_id`, `billingcity_id` | `billing_salutation_id`, `billing_county_id`, `billing_city_id` | 🔴 manual | customer |
| bare `companyname`, `firstname`, `lastname`, `phone`, `email`, `city`, `address1/2`, `zipcode`, `country`, `state`, `salutation_id`, `county_id`, `city_id` **on a customer/order-address record** | `shipping_company_name`, `shipping_first_name`, … `shipping_country_id`, `shipping_state_id`, `shipping_salutation_id`, `shipping_county_id`, `shipping_city_id` | 🔴 manual | customer |
| `vatin` | `vat_number` | 🔴 manual | customer |
| `samedelivery` | `shipping_same_as_billing` | 🔴 manual | customer |
| `gender`, `billinggender` (columns) | ⛔ removed — `shipping_gender` / `billing_gender` exist as **augment-only** keys derived from the salutation | ⛔ removed | customer |
| augmented `countryname`/`statename`/`statecode`/`statefips`/`county`/`salutation` (+ `billing*` twins) | `shipping_country_name`, `shipping_state_name`, … / `billing_country_name`, … | 🔴 manual | customer |
| placeholders `{country}`, `{billingcountry}`, `{state}`, `{billingstate}` (name-resolving aliases) | `{shipping_country_name}`, `{billing_country_name}`, `{shipping_state_name}`, `{billing_state_name}` | 🟠 data-migrated, code not | customer |

> The bare-name row needs judgement: the same words are legitimate on the geo tables
> (`#__configbox_cities.county_id`), the tax-rate table, platform-user objects and the cascade AJAX
> params (`country_id`/`state_id`/`county_id`) — those stay. Only *customer/order-address* usages move.
> **The record's source decides, not the word:** find the assignment. A record from
> `ConfigboxUserHelper::getUser()` / the customers model moves — and bare means **shipping**
> (`->email` → `->shipping_email`, not `billing_email`); a record from a table of your own, a
> `ConfigboxLocation`, or your own form-input / JSON payload names stays.

> **Three shapes the greps for `->name` miss:** a typed wrapper class that *declares* the old names
> (`public $billingcity;`) and is hydrated by a `foreach` — after the rename the declared properties stay
> `null` with **no warning**; backticked columns in raw SQL (`` u.`firstname` ``, `` SET `email` = ``);
> and the augmented billing keys (`billingcounty`, `billingcountry_2_code`, `billingstatefips`). All
> three are in the grep pack. When a view consumes the rows, keep its keys stable with SQL aliases
> (`u.shipping_first_name AS firstname`) rather than renaming through the template.

> **New since 3.8.18: a persistent pseudo-customer.** Update 3.8.18 inserts one non-temporary row,
> `billing_email = 'storefront-public@configbox.invalid'`, id in the system var
> `storefront_public_user_id`. Every query of yours that lists customers (pickers, CC lists, CRM
> exports, `WHERE is_temporary = '0'`) now returns it — exclude that id.

## 3. PHP classes

| Old | New | Status | Domain |
|---|---|---|---|
| `ConfigboxModelAdminelements` | `ConfigboxModelQuestions` | 🟢 shim (`getModel()` alias) | rename |
| `ConfigboxControllerAdminelements` | `ConfigboxControllerAdminquestions` | 🔴 manual | rename |
| `ConfigboxViewAdminelements` / `ConfigboxViewAdminelement` | `ConfigboxViewAdminquestions` / `ConfigboxViewAdminquestion` | 🔴 manual | rename |
| `ConfigboxConditionElementAttribute` | `ConfigboxConditionQuestionProperty` | 🔴 manual (stored JSON migrated) | rename |
| `ConfigboxCalcTermElementAttribute` | `ConfigboxCalcTermQuestionProperty` | 🔴 manual (stored JSON migrated) | rename |
| `ConfigboxModelAdminoptions` | `ConfigboxModelAnswers` | 🟢 shim on **read** · ⚠️ **unsafe on write** | collapse |
| `ConfigboxModelAdminoptionassignments` | `ConfigboxModelAnswers` | 🟢 shim on **read** · ⚠️ **unsafe on write** | collapse |
| `ConfigboxModelAdminxrefelementoptions` | `ConfigboxModelAnswers` | 🟢 shim on **read** · ⚠️ **unsafe on write** | collapse |
| controllers/views `adminoptions`/`adminoptionassignments`/`adminxrefelementoptions` (+ singular) | `adminanswers` / `adminanswer` | 🔴 manual | collapse |
| any other `ConfigboxModelAdmin<X>` **of core** (`…Adminproducts`, `…Admincustomers`, `…Adminconfig`, …) | `ConfigboxModel<X>` | 🟢 shim in `getModel()` (logged `deprecated`) · 🔴 for `extends` / `new` / `instanceof` | admin prefix |
| a `ConfigboxModelAdmin<X>` **your customization declares** (`models/admin<x>.php`) | rename file **and** class to `ConfigboxModel<X>` / `models/<x>.php` | 🔴 manual — the shim rewrites the name and then cannot find `<x>.php`: "Model file … not found" | admin prefix |
| `CustomCondition<X>` **about a question** (its entry, price, a member of a composite) | a field the question type declares — `getRuleFields()` / `getFieldValue()` on `ConfigboxQuestion<Type>`; the class keeps working under "Other conditions" until you retire it (playbook §0) | 🟡 superseded (2026-09-06) | fields |
| `CustomCalcTerm<X>` **about a question** | a field the question type declares — `getCalcFields()`; same retirement path | 🟡 superseded (2026-09-06) | fields |

> The `getModel()` alias returns the right model, but the old class **no longer exists** — a bare
> `ConfigboxModelAdminoptions::class` string resolves via the alias, yet any other use of that class name
> (`new`, `instanceof`, `extends`) fatals. Update it.

> ⚠️ **Renaming your own `Admin*` models changes every name derived from them** — filter keys, join
> aliases, observer model names, list-filter CSS classes (§15). Check for a collision first: a
> customization model `adminorders` cannot become `orders` while core ships `models/orders.php`
> (`getModel()` prefers the core file) — pick another name. A customization model used only as a
> **join source** (`'modelClass' => …`) that `extends ConfigboxModelAdminoptions` fatals on load, and
> because the join sits on the questions model it takes every `ConfigboxQuestion::getQuestion()` with
> it — frontend, cart and orders, not just the admin form.

> ⚠️ **If your code CREATES options and xrefs in two steps, it is now writing duplicate answer rows.
> Fix this before upgrading.** All three model names above resolve to the *same* model, so the standard
> pre-CB4 creation idiom still runs without error — and inserts twice:
>
> ```php
> // BEFORE (pre-CB4) — and still "works" after the upgrade, which is the problem:
> $opt = KenedoModel::getModel('ConfigboxModelAdminoptions')->initData();            // 1. the option
> $opt->title = 'Red'; $optionModel->store($opt);
> $x = KenedoModel::getModel('ConfigboxModelAdminxrefelementoptions')->initData();   // 2. link to question
> $x->element_id = $questionId; $x->option_id = $opt->id; $xrefModel->store($x);
> // Result on CB4: TWO answer rows — an orphan with no question_id, plus a real one whose
> // option_id points at the orphan. No exception, no log line. Repeats on every create.
>
> // AFTER — one model, one row:
> $model = KenedoModel::getModel('ConfigboxModelAnswers');
> $answer = $model->initData();
> $answer->question_id = $questionId;   // required: an answer belongs to exactly one question
> $answer->title = 'Red';
> $model->store($answer);
> ```
>
> `ConfigboxModelAnswers::store()` now refuses an insert with an empty `question_id` and logs why,
> so the old idiom fails loudly instead of corrupting data. That guard cannot repair rows written
> before it existed — on a site that ran the two-step idiom under CB4, count the damage with:
>
> ```sql
> SELECT COUNT(*) FROM `#__configbox_answers` WHERE `question_id` = 0 OR `question_id` IS NULL;
> ```
>
> Anything above zero is orphaned rows to delete (check first that no live answer's `option_id`
> points at them). Full narrative: §3.10 of
> [answers-collapse-deep-dive.md](answers-collapse-deep-dive.md).

> **Rollback code becomes wrong, not merely redundant.** Two-step creates typically rolled back with
> `$optionModel->delete($optionId)` on a validation failure. Post-collapse there is no separate option
> row — that id is an *answer* id, so the rollback can now delete a live answer. Delete the rollback
> along with the two-step create.

## 4. Methods

| Old | New | Status | Domain |
|---|---|---|---|
| `ConfigboxPrices::getElementPrice()` | `getQuestionPrice()` | 🟢 shim (`@deprecated` alias) | rename |
| `ConfigboxPrices::getElementPriceRecurring()` | `getQuestionPriceRecurring()` | 🟢 shim (`@deprecated` alias) | rename |
| `ConfigboxPrices::getElementWeight()` | `getQuestionWeight()` | 🟢 shim (`@deprecated` alias) | rename |
| `getElementAttributes()` (on the rule/calc term class) | `getQuestionProperties()` | 🔴 manual | rename |
| `ConfigboxPrices::getQuestionPrice($qId, $getNet, $inBase)` | `getQuestionPrice($qId, array $selections, $getNet, $inBase)` — the set to price is required (2026-09-06); the `getElement*` aliases keep the live default | 🔴 manual (`TypeError` at call time) | signature |
| `ConfigboxPrices::getQuestionPriceRecurring($qId, …)` / `getQuestionWeight($qId)` | `…($qId, array $selections, …)` | 🔴 manual | signature |
| `ConfigboxPrices::getAnswerPrice($aId, $qId, …)` / `getAnswerPriceRecurring(…)` / `getAnswerWeight($aId)` | `…($aId, $qId, array $selections, …)` / `getAnswerWeight($aId, array $selections)` | 🔴 manual | signature |
| a saved question's `question_type` written to any value | refused unless `ConfigboxQuestion::getCompatibleTypes()` of the stored type lists it (2026-09-07); custom types declare their own | 🟡 declare compatibility | lock |
| `ConfigboxPrices::getXrefPrice()` | `getAnswerPrice()` | 🔴 manual | collapse |
| `ConfigboxPrices::getXrefPriceRecurring()` | `getAnswerPriceRecurring()` | 🔴 manual | collapse |
| `ConfigboxPrices::getXrefWasPrice()` | `getAnswerWasPrice()` | 🔴 manual | collapse |
| `ConfigboxPrices::getXrefWasPriceRecurring()` | `getAnswerWasPriceRecurring()` | 🔴 manual | collapse |
| `ConfigboxPrices::getXrefWeight()` | `getAnswerWeight()` | 🔴 manual | collapse |
| `setError()` / `setErrors()` / `getError()` / `getErrors()` / `resetErrors()` on a model or property type | ⛔ removed — throw: `$this->refuse($prop, $msg)` in a model, `KenedoValidationException::forProperty($this, $msg)` in a property type, `KenedoSystemException::logged($detail)` for a system failure | ⛔ **fatal**, and inside methods no smoke test reaches (`validateData()`, `canDelete()`, importers) — [playbook](exceptions-and-validation.md) | errors |
| `canDelete($id)` override that `return false;` | `throw new KenedoValidationException($msg)` — `delete()` ignores the return value | 🔴 manual — silent: the delete proceeds | errors |
| base controller tasks `store` / `delete` / `copy` / `publish` / `storeOrdering` answering `{success, errors, redirectUrl, …}` | `ConfigboxApiResponse`: HTTP status + `{data, meta}` or problem+json; no `success` key; `show_list=1` / `quickedit=1` gone | 🔴 manual for JS that reads `response.success` — [playbook](controllers-models-and-properties.md) §1 | controllers |
| `getRecord()` / `getRecords()` memoized per argument list | never memoized — a call in a loop is a query per iteration; `forgetRecord()` / `forgetRecords()` are kept as no-ops | 🟡 performance only | models |
| `configurator.registerQuestion(type, obj)` (JS) | `configurator.registerQuestionType(type, obj)` | 🟢 shim (deprecated alias kept) | rename |
| `postMakeSelection(&$response)` (CB3 function hook) | unchanged — still called by `ConfigboxControllerConfiguratorpage::sendResponse()` on every makeSelection | 🟢 works as-is | hook |
| `system_overrides/` eager loader (classes + function hooks) | unchanged — same directory, same `require_once` scan at boot | 🟢 works as-is | hook |

> ℹ️ A CB3 customization that fed its live UI through `postMakeSelection` (the classic use: the
> configuration-code bar) ports without touching that seam — verified with a real CB3 port
> (Beta Calco's code bar, rebuilt on CBX 4 on the same hook). What DID change around it: the
> response is consumed via the `serverResponseReceived` jQuery event on the client, and
> selections your hook reads should go through `ConfigboxConfiguration` + the question types'
> methods (`getSku()`, `isEmptySelection()`) rather than CB3's bespoke selection tables.

> ⚠️ **The JS registration enforces the full handler set.** `registerQuestionType()` **throws,
> listing the missing methods**, unless the object carries all nine handlers (`init`,
> `onQuestionActivation/Deactivation`, `onAnswerActivation/Deactivation`,
> `onSystemSelectionChange`, `onValidationChange`, `onValidationMessageShown/Cleared`) — and the
> throw happens inside `initQuestions()`'s page walk, so one incomplete CB3-era module takes the
> whole configurator page down. Port with `configurator.defineQuestionType(type, methods)`, which
> fills the handlers you don't need with no-ops.

> ⚠️ **`getPrice()` / `getPriceRecurring()` / `getWeight()` overrides on a question-type class are
> not consulted.** Every real consumer (the question view's price display, the stock
> QuestionProperty rule condition and calc term) calls the `ConfigboxPrices` statics directly, and
> those price a selection only when it is a bare answer id (`$question->answers[$selection]`). A
> CB3 customization that priced per-quantity or per-value outside CBX (price-table lookups,
> bespoke quote engines) must be re-authored as a **formula calculation on the question's
> `calcmodel`**, built from a custom calc term that reads the type's selection — that runs inside
> CBX's own engine on every path (display, cart, order). A composite (JSON) selection with no
> calcmodel prices at **0**, silently.

> ⚠️ **More traps a CB3-era custom type trips over** (second worked port: a composite length type
> with a controller-side validator of its own). Detail in
> `../customization/com_configbox_question_types_and_ai.md` §1–§3, §7 and
> `../customization/com_configbox_custom_question_types.md` §4.
>
> | CB3-era habit | On CBX 4 | Do |
> |---|---|---|
> | `cbj(document).trigger('cbValidationMessageShown', [id, text])` from the widget | 🔴 silent — the handlers are bound on the **question element** | `configurator.showValidationError(id, text)` / `clearValidationError(id)` |
> | the type's own controller task validates, then `sendSelectionToServer(json)` | 🟡 works — but headless writes (runtime API, advisor, MCP) are validated **only** by the class's `isValidValue()` | mirror the rules in the class; run it over the real stored selections before go-live |
> | a `ConfigboxQuestion<Stocktype>.php` in the customization to extend a stock type | 🔴 never loaded — core's `classes/question_types/` is searched first | a type of your own that `extends` the stock class; move questions with an update script |
> | an "empty" composite stored as `'{}'`; a display-only type on a `required` question | 🔴 silent — the completeness gate tests `isset()` on the record's `required`, never `isEmptySelection()` | clear the selection when empty; force `required = 0` in the type's `loadData()` |
> | reading `question.data('selection')` as a string | 🟡 jQuery parses the rendered attribute into an **object** on first read; core writes a string afterwards | accept both; mirror the JSON **string** |
> | a custom condition class about the type (`CustomCondition<Type>`) | 🟡 evaluates — but is invisible to an assistant: no `blockedBy`, not described | declare fields on the type (§3, 2026-09-06) |

## 5. Object properties

| Old | New | Status | Domain |
|---|---|---|---|
| `$answer->option_id`, `$configuration->option_id`, `ConfigboxAnswer::$option_id` | ⛔ removed — use `$answer->id` | ⛔ removed | collapse |
| question-template reads `$answer->cssId`, `->cssClasses`, `->applies`, `->isSelected`, `->disableControl`, `->pickerImageSrc`, `->pickerPreload*`, `->optionImage*`, `->showAvailibilityInfo` | `$this->answers[$answer->id]->…` (a `ConfigboxAnswerPresentation`; `getCssClasses()`, `addCssClass()`) — log entry 2026-08-07 | 🔴 manual — no fatal: empty `id`/`class`, so no `.answer` for any click handler to match | presentation |
| record values `'5'` (every column a string) | real `int` / `float` for id, join, ordering, number and calculation columns (`KenedoModel::castRecordValues()`); booleans / `published` stay `'1'`/`'0'` | 🔴 manual where code does `=== '5'`, `ctype_digit()`, strict `in_array()`, or `json_encode()`s records for a consumer expecting strings | typed records |
| request parameter `prefill_element_id` / `prefill_option_id` (built from the FK column name) | `prefill_question_id` / — | 🔴 manual — `KRequest::getInt('prefill_element_id')` is `0` | rename |
| `ConfigboxRulesHelper::getQuestions()` rows → `$row->question_type` (CB3: `->element_type` / `->question_type` on the rows) | ⛔ removed from the rows — resolve via `ConfigboxQuestion::getQuestion($row->id)` in a try/catch | ⛔ removed | slimmed rows |

> ⚠️ The `getQuestions()` rows now carry only `id, title, product_id, page_id, answer_count`.
> Rule-editor palettes and calc-term panels that filter questions by type (every custom
> condition/term does) read the type off the row in CB3 — in CBX 4 that raises an
> undefined-property warning which the admin error handler promotes to an exception, so the
> **whole rule editor 500s**. Load the (factory-cached) question instead:
> `ConfigboxQuestion::getQuestion((int)$row->id)->question_type`, guarded with try/catch for rows
> that vanish mid-edit. Verified against a real CB3 customization (Beta Calco's
> `adminruleeditor_lof` view read `$question->question_type` straight off the rows).

## 6. In-memory cache keys (only if you read the caches)

All 🟢 **shim** — the old key stays populated as an alias, but is deprecated. Target the **New** key.
Remember the stacked rename: the `*_element*` intermediates below are themselves now only aliases.

> **New code must read the `question_*` keys, never the legacy aliases** — otherwise the shims can never
> be retired. (Core had drifted here itself: the configurator page view read `page_to_element`, i.e. its
> own deprecation shim. Fixed, but it is why this warning exists.)

> ⚠️ **The assignments map holds only PUBLISHED questions**, on published pages of published products.
> An unpublished or mid-creation question is *legitimately* absent, so a direct read like
> `$ass['question_to_product'][$id]` raises an undefined-key warning — which on any install running
> warnings-as-exceptions (Magento's developer mode does) is a **fatal 500**. Always guard:
>
> ```php
> $ass = ConfigboxCacheHelper::getAssignments();
> if (!isset($ass['question_to_product'][$questionId])) { … handle the absent case … }
> ```
>
> **Or stop having to guard.** `ConfigboxAssignmentsHelper` exposes every relation below as a method
> that returns `null` (point lookups) or `array()` (collections) instead of raising:
>
> ```php
> $productId = ConfigboxAssignmentsHelper::getProductIdForQuestion($questionId);
> if ($productId === null) { … handle the absent case … }
> ```
>
> Full old-key → new-method table in **[assignments-lookups.md](assignments-lookups.md)**.

| Old key | New key | Domain |
|---|---|---|
| `element_to_product` / `product_to_element` | `question_to_product` / `product_to_question` | rename |
| `element_to_page` / `page_to_element` | `question_to_page` / `page_to_question` | rename |
| `answer_to_element` / `element_to_answer` *(already post-collapse)* | `answer_to_question` / `question_to_answer` | rename (stacked) |
| `xref_to_element` / `element_to_xref` *(pre-collapse)* | `answer_to_question` / `question_to_answer` | collapse → rename (stacked) |
| `xref_to_product` / `product_to_xref` | `answer_to_product` / `product_to_answer` | collapse |
| `xref_to_page` / `page_to_xref` | `answer_to_page` / `page_to_answer` | collapse |
| `calcModelByElement` (+`Recurring`/`Weight`) | `calcModelByQuestion` (+`Recurring`/`Weight`) | rename |
| `taxClassIdByElement` (+`Recurring`) | `taxClassIdByQuestion` (+`Recurring`) | rename |
| `regardingElement` (pricing sub-key) | `regardingQuestion` | rename |
| `priceByXref`, `weightByXref`, `calcModelByXref`, `priceOverridesByXref`, … (`*ByXref`) | `*ByAnswer` | collapse |
| product cache `xrefs.product_<id>` | `answers.product_<id>` | collapse |

## 7. Rule / calc stored-JSON keys (in `rule` / `calculationOverride` data)

🟠 **data-migrated, code not.** Core rewrote the stored rows (including your own `rule`-typed columns, via
model-driven discovery) — and touched **none** of your PHP. Both directions break silently:

| Old | New | Status | Domain |
|---|---|---|---|
| `"type":"ElementAttribute"` | `"type":"QuestionProperty"` | 🟠 | rename |
| `"elementId": …` | `"questionId": …` | 🟠 | rename |
| `"questionId":"regarding"` (sentinel) | *(unchanged — preserved verbatim)* | — | rename |
| `data-element-id` (rule-editor chip markup) | `data-question-id` | 🟠 | rename |
| `data-type="ElementAttribute"` (chip markup) | `data-type="QuestionProperty"` | 🟠 | rename |
| `data-field="selectedOption.id"` (chip markup) | `data-field="selectedAnswer.id"` | 🟠 | collapse |

The three `data-*` rows are the same three JSON keys wearing their HTML form: the rule editor
serializes chip attributes into the stored JSON verbatim (camelCased), so chip markup **must** be
rewritten right along with your PHP readers and writers — see below.

> **Since 3.8.26 the vocabulary moved once more** — the examples below show the CB4 target as it was
> at the rename; what is stored today is this:
>
> | Old (any of) | Now | Status |
> |---|---|---|
> | `"field":"selectedAnswer.id"`, `"field":"selection"` | `"field":"selected"` | 🟢 migrated (3.8.26 core columns, 3.8.29 every `rule` column a model declares) + normalized on read |
> | `"fieldPath":"…"` (terms) | `"field":"…"` | 🟢 same |
> | `{"type":"QuestionProperty","data":{…}}` | flat | 🟢 same |
> | `"questionId":"42"` | `"questionId":42` | 🟢 same |
> | `data-field="selectedAnswer.id"` (your chip markup) | `data-field="selected"` | 🟠 a re-save stores what the chip says |
>
> The question condition and term classes run every item through
> `ConfigboxRulesJsonHelper::normalizeItem()` before reading it, so a rule in the old vocabulary that
> reaches the engine from a table no model declares still evaluates. Rewrite such a table once from a
> customization update script — `ConfigboxRulesJsonHelper::normalizeColumn('#__my_table', 'rules', 'my rule', '<your version>')`
> — so the editors, the API, the transfer and the AI tools see the current shape too. Entry
> 2026-09-06 in the log has the full table.

**Fix your READERS.** Every custom rule-condition and calc-term class reads this array. After the
migration the old key is simply absent:

```php
// BEFORE — now silently yields null on every migrated row:
$questionId = $conditionData['elementId'];
// AFTER:
$questionId = $conditionData['questionId'];
```

**Fix your WRITERS too** — they are the easier half to forget, because the data migration makes all
*existing* rows look fine, so nothing looks wrong until someone creates a *new* rule:

```php
// BEFORE — stores a rule that never evaluates: the dispatcher builds the class name from the
// stored 'type' string, and ConfigboxConditionElementAttribute no longer exists.
$rule = array('type' => 'ElementAttribute', 'elementId' => $id, 'field' => 'selectedOption.id');
// AFTER:
$rule = array('type' => 'QuestionProperty', 'questionId' => $id, 'field' => 'selectedAnswer.id');
```

Search your customization for anything that *builds* rule or calc-term arrays — admin controllers,
importers, support tooling, fixtures — not just the classes that consume them.

**The sneakiest writer is the rule editor itself.** The admin rule editor serializes a condition
chip by collecting **all** of its `data-*` attributes (`getItemMetadata()` in
`assets/javascript/rule-editor.js` does `cbj(item).data()`), camelCasing each name — `data-question-id`
becomes the stored key `questionId`, and `data-element-id` becomes `elementId`. Whatever `data-*`
attributes your condition type's `getConditionHtml()` renders **are** the JSON keys that get stored.
So a custom chip still emitting the old attributes turns every admin **re-save** into an
un-migration: the core migration rewrote the row, your reader reads `questionId`, every test passes —
and one edit in the rule editor silently stores `elementId` again, which the evaluator no longer reads.

```php
// BEFORE — in your condition type's getConditionHtml(): every save through the rule editor
// re-poisons the stored rule with a dead type and key:
$html = '<span class="item" data-type="ElementAttribute" data-element-id="'.$id.'" data-field="selectedOption.id">…';
// AFTER — the data-* attribute names ARE the stored JSON keys (camelCased):
$html = '<span class="item" data-type="QuestionProperty" data-question-id="'.$id.'" data-field="selectedAnswer.id">…';
```

Because a stale chip template keeps re-poisoning rows *after* the one-shot data migration, verifying
the stored data once is not enough: after fixing your markup, **re-save a rule that uses your custom
condition through the admin editor, then re-check the row** (sign-off, DB spot-check 1).

## 8. Calc-formula DSL tokens (user-authored calc code)

🟡 **manual+data** — stock code is rewritten by the migration, but there is **no runtime alias**. Rewrite
any calc code your customization generates/stores outside `#__configbox_calculation_codes`.

| Old token | New token |
|---|---|
| `ElementAttribute(` | `QuestionProperty(` |
| `ElementEntry(` | `QuestionSelection(` |
| `ElementPrice(` | `QuestionPrice(` |
| `ElementPriceRecurring(` | `QuestionPriceRecurring(` |
| `RegardingElement(` | `RegardingQuestion(` |

DSL **field-path prefix crumbs** (no alias — the engine resolves only the new prefixes):

| Old prefix | New prefix |
|---|---|
| `selectedOption.` | `selectedAnswer.` |
| `regardingOption.` | `regardingAnswer.` |

Field-path **column** suffixes follow the column rename, e.g. `QuestionProperty(22.element_custom_1)` →
`QuestionProperty(22.question_custom_1)`. The suffix kinds `.id`, `.assignment_custom_N`, `.option_custom_N`,
`.weight`, `.basePriceStatic`, … are otherwise unchanged.

## 9. `#__configbox_strings` type keys

The string **types** are unchanged; what changed is the **id they are keyed by** for answer strings.

| Types | Old key column value | New key column value | Status | Domain |
|---|---|---|---|---|
| 5 (title), 15 (description), 60/61 (custom) | the `option_id` | the **answer id** (`answer.id`) | 🟡 manual+data | collapse |

This is the most common thing customizations do with an option id, and it is a **silent** break: because
`answers.option_id` still exists as a breadcrumb, the old call keeps returning *something* — usually the
wrong string, sometimes null — instead of failing. The symptom is wrong labels in the storefront.

```php
// BEFORE — still runs, quietly returns the wrong string:
$title = ConfigboxCacheHelper::getTranslation('#__configbox_strings', 5, $answer->option_id);
// AFTER:
$title = ConfigboxCacheHelper::getTranslation('#__configbox_strings', 5, $answer->id);
```

Flipping the code is only half the job: the **rows** in `#__configbox_strings` are still keyed by option
id, and one option could be shared by many answers, so each row must be *fanned out* to every answer that
used it. That is a `data/customization/updates/` migration driven by the `answers.option_id` breadcrumb —
the procedure is §3.8 of [answers-collapse-deep-dive.md](answers-collapse-deep-dive.md). Do the code and
the data in the **same** release; either alone leaves labels wrong.

## 10. `model_property_customization/` filenames

🟢 **shim for the element/option files only** — the questions and answers models declare
`getLegacyCustomizationAliases()`, which still loads the old filename onto the new model, so *those*
files do not break on upgrade day. **No other model declares aliases** (next table). **Renaming is still the intended end state** (it is the
whole point of CB4, and core cannot retire the aliases while customizations depend on them) — just do it
*completely*. The two traps below are how a half-done rename fails, not reasons to skip it.

| Old filename | New filename | Domain |
|---|---|---|
| `adminelements.php` | `questions.php` (function `customPropertyDefinitionsQuestions`) | rename |
| `adminoptions.php` / `adminoptionassignments.php` / `adminxrefelementoptions.php` | `answers.php` (function `customPropertyDefinitionsAnswers`) | collapse |

The loader looks for `<model base>.php`, the base being the class name after `ConfigboxModel`, lowercased
(`KenedoModel::getCustomPropertyDefinitions()`). Since the `admin` prefix left the model class names
(2026-07-27) that base is `questions` / `answers` — **not** `adminquestions` / `adminanswers`.

> ⛔ **Earlier revisions of this sheet named `adminquestions.php` / `adminanswers.php` as the target.
> Those names are not loaded**: they are neither a model's own base nor a declared alias. If you
> renamed to them, rename once more — file and function.

🔴 **Every other renamed model — manual, and silent.** Nothing looks for the old file: no error, no
log line, every custom field gone from forms, records and generated types.

| Old filename + function | New filename + function |
|---|---|
| `adminproducts.php` · `customPropertyDefinitionsAdminproducts` | `products.php` · `customPropertyDefinitionsProducts` |
| `admincustomers.php` · `…Admincustomers` | `customers.php` · `…Customers` |
| `admincustomergroups.php` · `…Admincustomergroups` | `customergroups.php` · `…Customergroups` |
| `adminlistings.php` · `…Adminlistings` | `lists.php` · `…Lists` (renamed twice: listing → list, then the prefix) |
| `admin<x>.php` · `…Admin<x>` for any other core model | `<x>.php` · `…<X>` — check the file exists in the core's `models/` |

> ⚠️ **Trap 1 — the filename and the function name must move together.** The loader derives the function
> name from the file's base name (`adminelements.php` → `customPropertyDefinitionsAdminelements`) and
> **silently skips the file** when that function is not found — `function_exists() == false; continue;`.
> Renaming the file but leaving the function named after the old base does not error, does not log:
> your properties just stop being registered, and the admin form quietly loses fields. Rename **both**,
> or **neither**.

> ⚠️ **Trap 2 — renaming an *option* file switches off the compatibility rewriting.** Definitions loaded
> under a **legacy** base are passed through `normaliseLegacyCustomPropertyDefinitions()`, which repoints
> external storage from the option (`'foreignTableKey' => 'option_id'`) onto the answer (`answer_id`) for
> you. That runs *only* for legacy bases — the model's own file is assumed already correct. So renaming
> `adminoptions.php` → `answers.php` means you inherit that repointing job: update every
> `foreignTableKey` in the file by hand (§12) as part of the rename.

> **Do the rename, in one commit:** file → function → (for the option files) `foreignTableKey`, then load
> the admin form and confirm your custom fields are still there. Deferring is legitimate if you are not
> ready — the shim is there precisely so the upgrade is not gated on this — but "renamed the file, forgot
> the function" is the one state that fails silently, and it is worse than either end.

> ⚠️ **Trap 3 — the side-table columns those definitions point at must be NULLABLE.** `store()` writes
> **every** declared column of a side table on every save, including the columns of question types the
> record is not (`appliesWhen` governs the admin form, not the write), and an absent or empty value is
> written as `NULL`. A column created `NOT NULL DEFAULT '1'` therefore refuses the save —
> **"Column 'x' cannot be null"** — usually on a record your property does not even apply to, and the
> `DEFAULT` never helps because a default applies only when the column is *omitted*, which it never is.
> Sweep your own updates for it:
>
> ```
> grep -rnE "ADD .*(NOT NULL)" data/customization/updates/
> ```
>
> Their own *record* tables (a model of yours, with `published` / `ordering` / a filename) are a
> different thing and are legitimately NOT NULL. This is about **value columns of property side
> tables**. Full entry: [breaking-changes-log.md](breaking-changes-log.md) (2026-08-19).

> ⚠️ **Trap 4 — one throw in the function removes ALL of the model's custom properties, and the cache
> keeps the damage.** The loader wraps the call in `try/catch (Throwable)`, logs `Skipping customization
> function "…" for model "…"` to the CBX error log and carries on with **none** of that file's
> definitions. The usual cause after this upgrade is a query inside the function against a table that no
> longer exists (`#__configbox_xref_element_option`). Nothing errors where it hurts: records simply lack
> the properties — generic instead of custom labels, empty SKUs, empty attribute strings written into
> new orders. Caches built meanwhile (`answers.product_<id>`, the product cache) hold records *without*
> the properties and outlive the fix. After the upgrade, and after every edit of such a file:
>
> ```
> grep -n "Skipping customization function" logs/configbox/configbox_errors.log
> php cli/joomla.php configbox:cache:clear        # WordPress: wp configbox cache-clear
> ```

> **Re-home what moved from the option file.** Option-form positions (1200–2000) sort *before* `id`
> (10000) on the merged answer form — anchor on the answer form's own `title` = 30000, `sku` = 35000,
> `default` = 40000. Two legacy files that used different `foreignTableAlias` values for what is now one
> side table produce two LEFT JOINs of it — use one alias. List columns (`'listing'` / `positionList`)
> of former option definitions now appear in **every** embedded answer list; decide per column. And a
> custom join type on `option_id` that altered the copied *option* in `copy()` has no home any more —
> port that logic to a property type on the answer column itself (`copy($data, $newId, $oldId)`).

## 11. Copy-pipeline remap buckets

| Old | New | Status | Domain |
|---|---|---|---|
| `$copyIds['adminelements'][$oldId]` | `KenedoModel::getCopiedId($copyIds, 'questions', $oldId)` | 🔴 manual | rename |
| `$copyIds['adminoptionassignments'][$oldId]` (also `['adminoptions']`, `['adminxrefelementoptions']`) | `KenedoModel::getCopiedId($copyIds, 'answers', $oldId)` | 🔴 manual | collapse |

> The bucket is keyed by the **model name**, which is `questions` / `answers` since the `admin` prefix
> left the class names. `KenedoModel::recordCopyId()` also writes the `admin`-prefixed spelling
> (`adminquestions` / `adminanswers`) so older readers keep resolving, and `getCopiedId()` accepts either
> — but **call `getCopiedId()` instead of indexing the array**: it returns the id **unchanged** when the
> reference points outside what was copied (a calculation shared with another product), where a direct
> index yields `null` and writes that into a foreign key. Core's own condition and term classes use it.

## 12. External-storage property keys

| Old | New | Status | Domain |
|---|---|---|---|
| `'foreignTableKey' => 'option_id'` | `'foreignTableKey' => 'answer_id'` | 🟡 manual+data | collapse |

> The core remaps the **code key** `option_id → answer_id` at load time, but does **not** touch the external
> table: you must add an `answer_id` column and **fan out** each option-append row to every answer that used
> that option. See §3.8 of [answers-collapse-deep-dive.md](answers-collapse-deep-dive.md).

## 13. Admin theming (CSS) — token adoption, not a rename

Not an identifier rename; listed so the sheet is complete. Custom **admin** CSS with hardcoded colours won't
flip in dark mode. Replace hardcoded hex with `var(--cb-*)` tokens (full list in
`assets/css/admin-theme.css`); for dark-only overrides add
`[data-bs-theme="dark"] .cb-content <selector> { … }`. A custom `KenedoPlatform` subclass must implement
`getAdminColorScheme()`. Frontend/PDF CSS is intentionally light-only. (🟡 — light unchanged; dark needs work.)
Since 2026-09-07 the ConfigBox wrapper carries `data-bs-theme` on Joomla as well (before, only on
the other hosts): the platform mirrors Atum's resolution — template parameter, then the
`userColorScheme` cookie, an empty parameter meaning light, `os` meaning auto — so a
`[data-bs-theme="dark"] .cb-content …` override now applies on every host alike.

## 14. Configurator client store (JS) — no symbol rename

Not a rename; the state backing changed. `configurator.getConfiguratorData()` / `setConfiguratorDataItem()` /
`replaceConfiguratorData()` / `getQuestionPropValue()` / `questionHasProperty()` are all 🟢 **shimmed** over
the new `configbox/store`. **One gotcha:** reading `#configurator-data`'s raw `data-json` attribute now yields
only the frozen initial seed — for *current* state read the store (`configurator.getConfiguratorData()` or
`cbrequire(['configbox/store'], …)`). CBX's jQuery is AMD-scoped (`cbj`), not a page global.

## 15. Names derived from a model name — data, not classes, so nothing shims them

`KenedoModel::getModelName()` is the class name after `ConfigboxModel`, lowercased. With the `admin`
prefix gone it changed for every admin model — core's, and **yours, once you rename them (§3)**. It is
baked into strings all over a customization:

| Where | Old | New | If left |
|---|---|---|---|
| `getRecords()` filter keys, remembered list state | `'adminproducts.published'` | `'products.published'` | 🔴 **ignored — the unfiltered set comes back** |
| multiselect join alias (`KenedoPropertyMultiselect`) | `xref_adminproducts_admincustomergroups` | `xref_products_customergroups` | 🔴 same — as a filter key it is ignored |
| translatable sort / filter key (`KenedoPropertyTranslatable`) | `translation_admin<x>_title.text` | `translation_<x>_title.text` | 🔴 `Unknown column … in 'order clause'` |
| join select-alias prefix | `joinedby_<prop>_to_admin<x>_…` | `joinedby_<prop>_to_<x>_…` | 🔴 property reads yield `null` |
| observer `$modelName` (`onAfterStoreRecord` / `CopyRecord` / `DeleteRecord`) | `'admincustomers'`, `'adminelements'`, `'adminoptions'` / `'adminxrefelementoptions'` | `'customers'`, `'questions'`, `'answers'` | 🔴 the guard returns early, always |
| hand-written SQL aliased to match a filter key | `FROM #__configbox_products AS adminproducts` | alias and filter key must move **together** | 🔴 `Unknown column` |
| list-filter wrapper CSS class (`<alias>_<column>`) | `.adminproducts_published` | `.products_published` | 🔴 rule stops matching |
| admin form view name in JS (`form.data('view')`) | `adminelement` | `adminquestion` / `adminanswer` | 🔴 |

> ⚠️ **Treat a stale filter key as a security bug, not a cosmetic one.** A filter is often the only
> thing between a visitor and records that are not theirs — products gated by customer group, files per
> group, "this user's orders". An ignored key fails **open**. After the rename, assert the *count* of at
> least one gated query as a user who must not see everything.

---

## Grep pack — prove a customization is clean

Run all of them after editing. Any hit must be either fixed or a justified false-positive (an unrelated table,
or an intentional back-compat line of your own).

> **Sweep more than `data/customization/`.** The packs name that directory because every site has it;
> your CBX-touching code also lives in platform plugins and modules (search/finder plugins are the
> usual carriers of raw SQL on the old tables), `cli/` scripts, host-template overrides and
> `assets/javascript` — forked admin JS carries old *controller* names no PHP sweep sees. Pass every
> such path to each grep.
>
> **Portability:** the packs are POSIX ERE and run on GNU and BSD/macOS `grep -E` alike. A pattern that
> *starts* with `-` (every `->property` sweep) must be passed with **`-e`**, or grep reads it as an
> option: `grep: invalid option -- >`.

**element → question:**
```
grep -rnE "configbox_elements|element_id|element_custom_|element_css_classes|element_type|element_code|label_element_custom|pm_(regular|recurring)_show_element|ConfigboxModelAdminelements|ConfigboxControllerAdminelements|ConfigboxViewAdminelement|ConfigboxConditionElementAttribute|ConfigboxCalcTermElementAttribute|column_element_id|row_element_id|multielementid|joinedby_element_id_to_adminelements|ElementAttribute\(|ElementEntry\(|ElementPrice\(|RegardingElement\(|selectedOption\.|regardingOption\.|element_to_|_to_element|ByElement|regardingElement|getElementPrice|getElementWeight|getElementAttributes|\['adminelements'\]" data/customization/
```
Ignore `helpers/wordpress.php`-style `$translation->element_id` (WPML) and Joomla `#__extensions.element`.

**option/answer collapse:**
```
grep -rnE "xref_element_option|configbox_options|option_id|xref_id|ConfigboxModelAdminoptions|ConfigboxModelAdminoptionassignments|ConfigboxModelAdminxrefelementoptions|adminoptionassignment|adminxrefelementoption|getXref[A-Za-z]*Price|getXrefWeight|ByXref|xref_to_|_to_xref|\['adminoptionassignments'\]" data/customization/
```
Ignore unrelated stems like `xref_country_zone`. (`xref_listing_product` is **not** unrelated — it was
renamed too; see the product-list pack below.)

**the silent set** — the things neither sweep above reliably catches, because they are ordinary-looking
PHP rather than SQL or class names:

```
grep -rnE "\['elementId'\]|\"elementId\"|'ElementAttribute'|\"ElementAttribute\"|selectedOption\.|->element_id|\['element_id'\]|data-element-id|getModel\('ConfigboxModelAdminoptions'\)|getModel\('ConfigboxModelAdminxrefelementoptions'\)|getTranslation\([^)]*option_id" data/customization/
```

**question-type customizations** — the §4/§5 traps that surface only when a custom type, rule
condition or calc term runs (each hit needs the fix its callout describes, not a rename):

```
grep -rnE "registerQuestion\(|getQuestions\(\)[^;]*->(question|element)_type|->question_type|->element_type|function getPrice\(|function getWeight\(|function getPriceRecurring\(" data/customization/
grep -rnE "document\)\.trigger\(['\"]cbValidationMessage|data\(['\"]selection['\"]\)" data/customization/assets/
ls data/customization/question_types/        # a file named after a STOCK type is never loaded
```
A `cbValidationMessage*` event triggered on `document` reaches no handler; a `data('selection')`
**read** must accept an object as well as a string.

`->question_type` on a question OBJECT (from `ConfigboxQuestion::getQuestion()`) is fine — the trap
is reading it off `ConfigboxRulesHelper::getQuestions()` ROWS. `getPrice()` overrides are dead code:
re-author as a formula calculation on the question's `calcmodel` (see §4).

Hits mean, in order: a rule/calc **reader** still on the old key; a rule **writer** emitting a dead type; a
DSL field path with no alias; a **property read** that now yields null; **rule-editor chip markup that
re-poisons stored rules on every admin save** (§7 — unless it is your own JS's attribute, see the
internal-contracts table); a two-step create that writes duplicate answer rows; a translation lookup
keyed by the wrong id.

**rule vocabulary, price helper arity, type lock, retired files** (the 2026-09 entries of the log):
```
grep -rnE "selectedAnswer\.id|['\"]selection['\"]|fieldPath|ConfigboxPrices::get(Question|Answer)(Price|PriceRecurring|Weight)\(|^class Custom(Condition|CalcTerm)|question_type|geoip2-2\.13|ConfigboxListingData|helpers/(calculation|rules|configurator|addon|shapediver)\.php|models/admin[a-z]+\.php" data/customization/
```
Hits mean, in order: a rule or term **writer** still on the old field names (readers are fine — the
question condition normalizes on read); a price helper called with the **old arity** (a `TypeError`);
a condition or term class that may be **about a question** (superseded by fields — judgement); a
`model_property_customization` that redefines `question_type` (keep `'type' => 'questiontype'`); a
reach into a **retired core file** the installer now deletes.

**customer field rename:**
```
grep -rnE "billingcompanyname|billingfirstname|billinglastname|billingaddress1|billingaddress2|billingzipcode|billingcity|billingcountry|billingstate|billingcounty_id|billingcity_id|billingemail|billingphone|billingsalutation|billinggender|billingcountryname|billingstatename|vatin|samedelivery|\{country\}|\{countryname\}|\{state\}|\{statename\}|\{salutation\}" data/customization/
```
Then sweep the bare shipping-side names in customer context (judgement needed, see §2's customer block):
```
grep -rnE -e "->(companyname|firstname|lastname|address1|address2|zipcode|country|state|countryname|statename|statecode|statefips)\b|customer-field-(city|state|country|email|phone)\b|\['(companyname|firstname|lastname|zipcode|samedelivery|vatin)'\]" data/customization/
```
And the three shapes neither of those sees — declared properties of a wrapper class, backticked
columns in raw SQL (judge by the table in the statement), and the augmented billing keys:
```
grep -rnE "(public|var|protected|private) +[$](billing[a-z_0-9]+|companyname|firstname|lastname|address[12]|zipcode|samedelivery|vatin|country|state|city|email|phone)\b" data/customization/
grep -rnE "\`(firstname|lastname|companyname|email|phone|zipcode|address1|address2|city|country|state|vatin|samedelivery)\`" data/customization/
grep -rnE "billingcounty|billing(country|state)_[23]_code|billingstate(code|fips)|configbox_users|cbcheckout_order_users" data/customization/
```
The last one deliberately lists every statement on the two customer tables: read each one.

**product listing → product list (3.5.1):**
```
grep -rnE "configbox_listings|xref_listing_product|listing_id|continue_listing|panes_in_listings|product_listing_ids|[Aa]dminlistings?|[Pp]roductlisting|ListingData|PRODUCT_LISTING_IDS|listing_to_product|product_to_listing|cb_listing_id|cb_product_listing|listing-product|product-listing-|listing-was-price|intra-listing" data/customization/
ls -d data/customization/templates/productlisting data/customization/templates/adminlisting* 2>/dev/null
```
Leave Kenedo's generic `listing` alone (`$view->listing`, `getPropertiesForListing()`, the `'listing'`
definition key, `listingData`, `.kenedo-listing-form` in a hand-rolled view of your own).

**the `admin` prefix and every name derived from a model name (§3, §10, §15):**
```
grep -rnE "class +ConfigboxModelAdmin|ConfigboxModelAdmin[A-Za-z]+" data/customization/
grep -rnE "['\"]admin[a-z]+\.[a-z_]+['\"]|xref_admin[a-z]+_|_admin[a-z]+['\"]|translation_admin[a-z]+_|joinedby_[a-z_]*_to_admin|AS +\`?admin[a-z]+" data/customization/
grep -rnE "[$]modelName *[!=]=+ *['\"]admin|case +['\"]admin" data/customization/
ls data/customization/model_property_customization/ | grep -E "^admin"
```
Hits mean, in order: a model **of yours** the `getModel()` shim will fail to find, or a core model to
rename at leisure; a filter key / join alias / sort key that is now **ignored or unknown** (§15 — the
unfiltered-result-set one); an observer guard that never passes; a property file nothing loads (§10).

**the retired error bag, `canDelete()`, typed records, base controller tasks** (playbooks:
[exceptions-and-validation.md](exceptions-and-validation.md),
[controllers-models-and-properties.md](controllers-models-and-properties.md)):
```
grep -rnE "setErrors?\(|getErrors?\(|resetErrors\(|KenedoModelLight" data/customization/
grep -rnE "function canDelete\(" data/customization/
grep -rnE "(===|!==) *'[0-9]|ctype_digit\(|in_array\([^)]*true *\)" data/customization/
grep -rnE "task['\"]? *[:=] *['\"]?(store|apply|delete|ajaxDelete|copy|publish|unpublish|ajaxPublish|storeOrdering)\b|\.success *(===?|!==?)" data/customization/
grep -rnE "prefill_(element|option|xref|listing)_id|'size' *=>" data/customization/
```
The first is the **producer** side of the error bag — a fatal that sits inside `validateData()`,
`canDelete()` and importers where no page load reaches it; convert each producer together with its
callers. Every `canDelete()` hit must `throw`, not `return false`. `'size'` on an **image** definition
is not an upload cap (write `maxFileSizeKb`).

**hard-coded admin URLs** — in generated spreadsheets, e-mails, exports, menu templates; invisible to a
class-name sweep:
```
grep -rnE "controller=admin(elements?|options?|optionassignments?|xrefelementoptions?|listings?|productlistingassignments|templates)|view=(productlisting|adminlistings?)|listing_id=" data/customization/
```

**templates and admin CSS / JS** (answer presentation split, dropped ids, removed task events, Chosen):
```
grep -rnE -e "->(cssId|cssClasses|isSelected|disableControl|pickerImageSrc|pickerPreload[A-Za-z]+|optionImage[A-Za-z]+|showAvailibilityInfo)\b" data/customization/templates/ data/customization/views/
grep -rnE "#property-name-|#view-|#item-id-|intra-listing|kenedo-(listing|page-title|messages|filter|title-and-tasks|property|properties|details-form)|\.item-row" data/customization/assets/
grep -rnE "cbListTask|cbFormTask|cbDefaultHandlers|default-handlers-attached|runSubviewReadyFunctions|\.chosen\(|chosen:updated|chosen-container" data/customization/assets/
ls data/customization/templates/
```
Compare the last listing against the core's `views/`: a `templates/<name>/` directory with no view of
that name is **dead** — the stock template renders instead, without an error.

---

## Internal contracts — leave these alone

A global find-and-replace breaks all of these. They contain the word "element" or "option" for reasons
that have nothing to do with this migration:

| Thing | Why it stays |
|---|---|
| `option: 'com_configbox'` | Joomla's own URL parameter. Nothing to do with the option→answer collapse — a naive "option → answer" sweep breaks **every** admin URL. |
| Joomla `#__extensions.element`, `#__updates.element` | Joomla core schema. |
| Kenedo's generic **listing** — `$view->listing`, `getPropertiesForListing()`, `getListingTasks()`, the `'listing'` definition key, `listingData` | "Any admin list", not the *product listing* that became the product list (§2). A `listing` → `list` sweep breaks every admin list. |
| WPML `$translation->element_id` (`helpers/wordpress.php`) | WordPress/WPML's own vocabulary. |
| Your PHP↔JS payload keys (e.g. `config.elementId` posted back as the `element_id` request param) | A contract between **your** PHP and **your** JS. Renaming one side silently breaks the other. Rename both together or neither. |
| Your `data-element-id` HTML attributes | Same: read by your own JS. **Exception — chip markup for the core rule editor is NOT yours to keep:** the editor serializes every `data-*` attribute of a chip into the stored rule JSON (camelCased), so `data-element-id` in your condition type's `getConditionHtml()` re-poisons rows on every admin save and must become `data-question-id` (§7). The rule of thumb: if **your** JS is the only consumer, keep it; if the **editor** serializes it, rename it. |
| Your own side tables and their columns (e.g. `#__configbox_external_element_appends`.`element_id`) | Keep the tables and columns as they are — renaming them is cosmetic and needs its own data migration; a separate project, if ever. **But know that the migration removes their FK constraints:** any FK a `#__configbox_external_*` table holds on `#__configbox_elements`, the xref, or `#__configbox_options` is dropped by `3.5.2`/`3.5.3` and **not re-created** (data untouched; ids keep matching the successor tables — re-add the constraint from your own update script if wanted, see the deep-dive §3.8 contract note). Tables **not** using the `external_` prefix are not touched: their FKs follow the renames automatically, but block the `3.5.3` drops — the migration freezes until the site removes such a constraint itself. |

---

## Sign-off — verify you are done

Work top to bottom. Every item is a check you can actually run; the point is that most of what breaks
here is invisible, so "the site loads" proves very little.

**Code sweeps** (each must be empty, or every hit justified):

- [ ] No raw SQL naming `#__configbox_elements`, `#__configbox_options`, `#__configbox_xref_element_option`.
- [ ] No `->element_id` / `['element_id']` property reads on core records.
- [ ] No `['elementId']` reads in custom rule-condition or calc-term classes (§7 readers).
- [ ] Nothing *writes* `type: ElementAttribute` / `elementId` / `selectedOption.` (§7 writers).
- [ ] No side-table **value** column of yours is `NOT NULL` (`grep -rnE "ADD .*NOT NULL" data/customization/updates/`)
      — `store()` writes every declared column on every save, so one refuses saves of records your
      property does not even apply to (§10 Trap 3).
- [ ] No `data-element-id` / `data-type="ElementAttribute"` in rule-editor chip markup
      (your `getConditionHtml()`) — then **re-save a rule using your custom condition in the admin
      editor and re-run DB spot-check 1**: a stale chip un-migrates the row on every save (§7).
- [ ] No `$copyIds['adminelements']` or `$copyIds['adminoptionassignments']` (§11) — this one silently
      corrupts **copied products**, whose rules end up pointing at the original product's questions.
- [ ] No reads of `*_to_element*` / `element_to_*` cache keys (§6), and every assignments-map read is guarded.
- [ ] No two-step option+xref creation, and no `delete()` rollback left over from one (§3).
- [ ] Translation lookups pass the **answer id**, not `option_id` (§9).
- [ ] `model_property_customization/` filenames and their function names still agree (§10), **no file
      there starts with `admin`**, and the error log has no `Skipping customization function` line.
- [ ] No filter key, join alias, sort key or observer guard still carries an `admin<model>` name (§15)
      — and one customer-group-gated query was checked **as a restricted user** for its row count.
- [ ] No `setError(` / `getErrors(` anywhere, and no `canDelete()` override that returns `false` (§4).
- [ ] Every `data/customization/templates/<name>/` directory names a view the core still has.

**Database spot-checks:**

```sql
-- 1. Stored rules speak the new vocabulary (expect questionId, NOT elementId):
SELECT `rules` FROM `#__configbox_answers` WHERE `rules` != '' LIMIT 1;

-- 2. No orphaned answers from two-step creates (expect 0):
SELECT COUNT(*) FROM `#__configbox_answers` WHERE `question_id` = 0 OR `question_id` IS NULL;

-- 3. Migrations actually ran — this must equal the newest file in helpers/updates/:
SELECT `value` FROM `#__configbox_system_vars` WHERE `key` = 'latest_update_version';

-- 4. No frozen update run (expect no row, or 0):
SELECT `value` FROM `#__configbox_system_vars` WHERE `key` = 'failed_update_detected';
```

Then the database objects no code sweep sees — every view still selects, every stored query still
parses: [pre-upgrade-checklist.md](pre-upgrade-checklist.md) §5–§6.

Check 3 is the one people skip, and it is why "it worked in staging" turns into a 500 in production —
see "Migrations do not announce themselves" below. On Joomla, checks 3 and 4 are one command —
`configbox:migrate --status` — which also names the failed script and error when frozen. The raw SQL
above is the fallback everywhere else (Magento 2; WordPress until `--status` is ported to its
`wp configbox` wrapper; DB-only access).

**Functional pass** (nothing above catches wrong *behaviour*):

- [ ] A configurator page renders, and its **answer labels are correct** (not blank, not another
      answer's label) — that is the §9 translation break.
- [ ] A custom rule actually gates something: change the answer it depends on and watch a question
      appear/disappear. A migrated-but-unread rule looks identical to a rule with no effect.
- [ ] A custom calc term still moves the price.
- [ ] **Copy a product**, then open the copy and confirm its rules reference the *copy's* question ids.
- [ ] Create an answer through your own admin/import code, then re-run orphan check 2 above.
- [ ] Delete something your `canDelete()` must refuse, and confirm it is still there.
- [ ] Every admin list and form of yours renders — headlessly, in minutes:
      `configbox:run-task <controller> display --user=<admin>` /
      `configbox:run-task <controller> edit id=<n> --user=<admin>` (a CLI process passes the admin gate).
- [ ] The CBX error log is clean: `logs/configbox/`.

---

## Migrations do not announce themselves

CBX tracks its schema version in `#__configbox_system_vars`, **not** in the host platform's
extension registry. So Joomla's extension version and Magento's `setup:db:status` both cheerfully report
"up to date" while CBX migrations are outstanding. The only symptom is a 500 on a product page.

```
php cli/joomla.php configbox:migrate --status     # what is pending, applies nothing (non-zero exit if work is due)
php cli/joomla.php configbox:migrate              # apply it (names the scripts it ran)
php cli/joomla.php configbox:migrate -v           # apply, with full diagnostics if something throws
php cli/joomla.php configbox:migrate:unblock      # lift the freeze left by a failed migration
```

A failed script sets `failed_update_detected` and **freezes every further migration** — deliberately,
since the schema is half-migrated. Nothing clears that on its own; `--status` reports which script
failed and why, and `configbox:migrate:unblock` lifts it once you have fixed the cause.

Migrations also run as a side effect of CBX booting, which means **they run whenever the platform
first initialises Kenedo** — on Joomla during install/upgrade, on Magento via
`Setup/Recurring.php` → `initKenedo()`, i.e. `bin/magento setup:upgrade`. If you update the packages and
never run that, nothing migrates.

> **Ordering, which matters on fresh installs:** `applyUpdates()` runs **all core scripts first, then all
> customization scripts**. On an existing site that is invisible (your customization version is already
> current). On a *fresh* install it is a landmine: core migrates all the way to current — renaming
> `#__configbox_elements` — and only then do your historical `updates/3.5.0.php` scripts run, against a
> schema where the table they name no longer exists. Either write customization update scripts
> defensively against **both** vocabularies (`ConfigboxUpdateHelper::tableExists()` guards), or collapse
> your historical customization migrations into a single current-vocabulary baseline before shipping CB4.
