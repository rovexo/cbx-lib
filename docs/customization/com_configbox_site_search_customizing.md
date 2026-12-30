# Customization — Site search, customizing what is indexed (fields, weights, filters)

> **Scope:** changing what a product says to the site search: making properties of products, pages,
> questions and answers searchable, adding fields from your own data, re-weighting or dropping the
> built-in fields, and turning a field into a search filter · **Platform:** the document is
> platform-neutral; the filters and context weights shown are Joomla Smart Search's · **Since:** 3.8.41+
> (2026-12) · **Before:** [getting started](com_configbox_site_search_getting_started.md) ·
> **Reference:** [site search](com_configbox_site_search.md)

Every product has a **search document**: a list of **fields**, each holding some words and saying how
much they count. The built-in fields are the title, SKU, descriptions, product list titles, question
and answer titles, and the store's summary line. Out of the box, nothing else is searchable: not your
own product fields, not an answer's article number, not data from your ERP.

You change the document. Everything that reads it follows: Smart Search on the storefront, the chat
advisor's `find_products` and the storefront MCP's `cbx_shop_search_products`. The plugin is never
edited.

To see a product's document while you work, use the `search-document` command from
[getting started, § 3](com_configbox_site_search_getting_started.md#see-a-products-document).

---

## 1. Pick the mechanism

| You want to find products by… | Use | Section |
|---|---|---|
| A property **you added** to products, pages, questions or answers | `'siteSearch'` in its definition | [2.1](#21-a-property-you-added) |
| A **core** property (an answer's SKU, a question's description) | `onConfigboxGetSearchIndexProperties` | [2.2](#22-a-core-property) |
| Anything else: a computed value, a separate table, an external system, the label of a dropdown | `onConfigboxGetSearchIndexFields` | [3](#3-add-your-own-field--a-product-keyword-list) |
| The built-in fields, weighted differently or not at all | `onConfigboxGetSearchIndexFields`, re-using the field's id | [4](#4-re-weight-or-drop-a-built-in-field) |
| A value the visitor can **filter** results by | Any field, plus `'taxonomy'` | [5](#5-turn-a-field-into-a-filter) |

Both events are ordinary [observer](com_configbox_events_and_observers.md) methods. The simplest way
to register an observer is a file in `data/customization/system_overrides/` that ends with
`KenedoObserver::registerObserver('YourClass');`. That needs no connector record. A file in
`custom_observers/` with a connector row works too.

### Weight, in two knobs

Every field has a **context** and a **boost**:

- **`context`** is the bucket the words go into: `title`, `text`, `meta`, `path` or `misc`. Smart
  Search multiplies each bucket by a weight the admin sets in *Smart Search → Options → Index*
  (Joomla's defaults: title 1.7, text 0.7, meta 1.2, path 2.0, misc 0.3). That weight applies to every
  article on the site too.
- **`boost`** is an integer from 1 to 10: how many times the words count within their bucket. Use it to
  rank one field above another.

As a rough guide: a word in the title scores 1.7; as an SKU (meta × 2) 2.4; in a description 0.7; as an
answer title 0.3. The reference's [§ 2](com_configbox_site_search.md#2-weighting--context-and-boost)
has the details.

Choose by what the words **are**: a name or keyword the product *is* → `title`; codes and
classifications → `meta`; prose → `text`; things it merely *offers* → `misc`.

---

## 2. Make a property searchable

A declared property becomes one field with the id `<model>_<property>` (for example `answers_sku`). It
holds the values of every record of that model a visitor can reach on that product: the product
itself, its published pages and questions, and their enabled answers. A translatable property
contributes each language's own text to that language's document.

Only properties that store text qualify: types `string`, `translatable` and `number`. A `dropdown` or
`radio` stores a key whose label is UI text, and a join, flag, date or file path is not a word a visitor
types; those are skipped with a warning. To make a dropdown's label searchable, add it as your own field
([section 3](#3-add-your-own-field--a-product-keyword-list)), where you know the language.

### 2.1 A property you added

Add a `siteSearch` key to the definition in `model_property_customization/` (see
[extending stock models](com_configbox_extending_stock_models.md)):

```php
// data/customization/model_property_customization/answers.php
function customPropertyDefinitionsAnswers() {

	$propDefs['supplier_code'] = array(
		'name'       => 'supplier_code',
		'label'      => KText::_('SUPPLIER_CODE', 'Supplier code'),
		'type'       => 'string',
		// ... storage, positions, apiTitle as for any property ...
		'siteSearch' => array('context' => 'meta', 'boost' => 2),   // or simply 'siteSearch' => true
	);

	return $propDefs;

}
```

`'siteSearch' => true` means meta context, boost 1.

> **`siteSearch`, not `search`.** In a property definition, `search` is an old spelling of
> `addSearchBox`, the admin list's search box. The property removes it when it loads, so
> `'search' => ...` never reaches the index.

### 2.2 A core property

You can't add a key to a core property's definition without replacing the whole definition, so declare
it by name instead:

```php
class ObserverSearchProperties {

	function onConfigboxGetSearchIndexProperties() {
		return array(
			array('model' => 'answers', 'property' => 'sku', 'context' => 'meta', 'boost' => 2),
			array('model' => 'answers', 'property' => 'description', 'context' => 'text'),
			// Switch off a declaration made elsewhere:
			array('model' => 'questions', 'property' => 'question_custom_1', 'siteSearch' => false),
		);
	}

}

KenedoObserver::registerObserver('ObserverSearchProperties');
```

Models: `products`, `pages`, `questions`, `answers`. A declaration here wins over one in a definition.

Now "CBX-OAK-40", an answer's SKU, finds the table that offers it, and the answer's description text
finds it too.

---

## 3. Add your own field — a product keyword list

`onConfigboxGetSearchIndexFields($productId, $languageTag)` is called once per product **per
language** and returns a list of fields. This one makes a product's *Custom Field 1* a comma-separated
list of search keywords: synonyms and trade names that appear nowhere in its title.

```php
<?php
defined('CB_VALID_ENTRY') or die();

class ObserverSearchKeywords {

	function onConfigboxGetSearchIndexFields($productId, $languageTag) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `product_custom_1` FROM `#__cbx_products` WHERE `id` = :id", array('id' => (int) $productId));
		$keywords = array_values(array_filter(array_map('trim', explode(',', (string) $db->loadResult())), 'strlen'));

		if (!count($keywords)) {
			return array();
		}

		return array(
			array(
				'id'      => 'keywords',     // lower-case letters, digits, underscores; one per product
				'values'  => $keywords,      // string or list of strings; HTML is reduced to text
				'context' => 'title',        // default meta
				'boost'   => 2,              // 1-10, default 1
			),
		);

	}

}

KenedoObserver::registerObserver('ObserverSearchKeywords');
```

With keywords in the title context at boost 2, a product whose keyword is "poster frame" ranks above
another that has "poster frame" once in its title.

**Return the words of `$languageTag`.** The index has one entry per language, and a word you return for
`de-DE` is found only by German visitors. Data that has no language (codes, numbers) can be returned
unchanged for every tag.

**Keep it fast.** The method runs for every product and language on a full index run, and again on
every save. One indexed query per call is fine; an HTTP call to another system is not. Cache external
data in your own table and read that.

**Keep it the same for everybody.** The document is built once and shared by every visitor and the
assistants, so never put prices, customer-group data or anything else visitor-specific in it.

---

## 4. Re-weight or drop a built-in field

Return a field with a built-in id and it **replaces** that field. The built-in ids are `title`, `sku`,
`description`, `longdescription`, `lists`, `questions`, `answers` and `information_summary`; the
[reference](com_configbox_site_search.md#1-what-is-indexed) lists what each holds.

```php
// Drop it: question titles no longer find products
array('id' => 'questions', 'values' => array()),

// Re-weight it: you supply the values again, read them yourself
array('id' => 'sku', 'values' => array($sku), 'context' => 'meta', 'boost' => 4),
```

Your observer is not shown the built-in values, so to re-weight a field read its value from the
database yourself, as the example in [section 7](#7-worked-example--a-series-filter) does for the SKU.
The same goes for a `<model>_<property>` field from section 2: re-declare that id to drop or re-weight
it.

To stop indexing both question and answer titles there's also the plugin's *Find products by their
options* switch, with no code.

---

## 5. Turn a field into a filter

Add `'taxonomy'` and each of the field's values also becomes a filter option in Smart Search's
advanced search, under that name:

```php
array('id' => 'material', 'values' => array('Oak', 'Steel'), 'context' => 'meta', 'taxonomy' => 'Material'),
```

The filter is labelled through two language keys built from the name: upper-cased, with anything not a
letter or digit turned into `_`:

```ini
; language_overrides/en-GB/overrides.ini (or a Joomla language override)
PLG_FINDER_QUERY_FILTER_BRANCH_S_MATERIAL="Material"
PLG_FINDER_QUERY_FILTER_BRANCH_P_MATERIAL="Materials"
```

Without them the filter is labelled with the name as you wrote it ("Search by Material"), in every
language. Return translated values per language too: the German document should say "Eiche", not
"Oak".

Taxonomies are a Smart Search feature. The assistants' search ignores them and just searches the
words.

---

## 6. After you change it

| What changed | What to run |
|---|---|
| Your customization code (a new field, other weights, a new `siteSearch`) | `php cli/joomla.php finder:index`, then `php cli/joomla.php configbox:cache:clear` |
| Catalog data, saved through ConfigBox (admin, entity API, import, transfer) | Nothing: the touched products re-index at the end of the request |
| Data only your own field reads, changed outside ConfigBox (an ERP sync, raw SQL) | Call `IndexUpdates::request($productIds)` from that code |

Why both commands after a code change: `finder:index` rebuilds Smart Search's entries. The assistants'
built-in search keeps its own copy of the documents, which only a catalog change or a cache purge
drops.

`request()` is the call for your own sync code:

```php
use Rovexo\CbxCore\Catalog\Search\IndexUpdates;
use Rovexo\CbxCore\Cbx;

// At the end of a sync that changed the keywords of these products
Cbx::get(IndexUpdates::class)->request(array(12, 57, 301));
```

It drops the assistants' copy right away and re-indexes those products in Smart Search once each, at
the end of the request. On the CLI the request is your command, so the re-index happens when it exits.
If you can't tell which products changed, run `finder:index` and call
`Cbx::get(SearchTexts::class)->invalidate()` instead.

---

## 7. Worked example — a series filter

A store sells its products in series ("Atelier", "Pro Line") and keeps a product's series in *Custom
Field 3*. It wants:

- the series name to find the product, counted in the title context like the product's own title;
- a *Series* filter on the results page;
- article numbers to count more than they do by default;
- question titles ("Width", "Delivery") not to make every product match.

The observer ships as `docs/customization/examples/ObserverSearchSeries.php`:

```php
<?php
defined('CB_VALID_ENTRY') or die();

class ObserverSearchSeries {

	function onConfigboxGetSearchIndexFields($productId, $languageTag) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `sku`, `product_custom_3` FROM `#__cbx_products` WHERE `id` = :id", array('id' => (int) $productId));
		$product = $db->loadObject();

		if (!$product) {
			return array();
		}

		$fields = array(
			// Re-using a built-in id replaces that field: the same value, weighted higher.
			array('id' => 'sku', 'values' => array((string) $product->sku), 'context' => 'meta', 'boost' => 4),
			// An empty list drops a built-in field.
			array('id' => 'questions', 'values' => array()),
		);

		$series = trim((string) $product->product_custom_3);

		if ($series !== '') {
			$fields[] = array(
				'id' => 'series',
				'values' => array($series),
				'context' => 'title',
				'taxonomy' => 'Series',
			);
		}

		return $fields;

	}

}

KenedoObserver::registerObserver('ObserverSearchSeries');
```

1. Copy it to `data/customization/system_overrides/`.
2. Add the filter labels to `language_overrides/<tag>/overrides.ini` for each language:
   `PLG_FINDER_QUERY_FILTER_BRANCH_S_SERIES="Series"` and `..._P_SERIES="Series"`.
3. Run `php cli/joomla.php finder:index` and `php cli/joomla.php configbox:cache:clear`.
4. Check a product:

   ```text
   $ php cli/joomla.php configbox:custom:search-document 1 en-GB
   Workbench -> index.php?option=com_configbox&view=configuratorpage&prod_id=1&page_id=1&lang=en-GB

   title                        title x1
       Workbench
   sku                          meta  x4
       CBX-DEMO-0001
   lists                        meta  x1   filter: Product list
       Products
   answers                      misc  x1
       Workbench, two drawers
       ...
   series                       title x1   filter: Series
       Atelier
   ```

   `sku` now counts four times, `questions` is gone, and `series` is new and adds a filter.
5. Search "atelier" on the storefront: the workbench is found, and the advanced search offers
   *Search by Series* with "Atelier" in it.

The series name is not translated, so the observer returns it unchanged for every language. A store
with translated series names would look them up by `$languageTag`.

---

## 8. When it doesn't work

| Symptom | Cause |
|---|---|
| The field isn't in `search-document` at all | The observer isn't registered (missing `registerObserver()` line, or no connector row for a `custom_observers/` file), or it returned no values for this product |
| The field shows in `search-document`, but the search doesn't find it | No `finder:index` since the code changed |
| The storefront finds it, the assistants don't (or the other way round) | One side is stale: run both commands of [§ 6](#6-after-you-change-it) |
| A property declared searchable doesn't appear | Spelled `search` instead of `siteSearch`; or its type isn't `string`, `translatable` or `number` (`configbox_warnings.log` says so); or the record isn't reachable (unpublished question, disabled answer) |
| `configbox_warnings.log`: "has no usable id" | The id is missing or contains something other than letters, digits and `_` (dashes, spaces, dots); it is lower-cased for you |
| `configbox_warnings.log`: "names context …, which is none of …" | A typo in `context`; the field was indexed as `meta` |
| `configbox_errors.log`: "an observer threw in onConfigboxGetSearchIndexFields" | Your method threw. That product was indexed with the built-in fields only, never left out |
| A boost of 20 counts like 10 | Boost is clamped to 1–10 |
| The filter's label is in English on the German site | The `PLG_FINDER_QUERY_FILTER_BRANCH_…` language keys for that language are missing |

---

## 9. Feeding another search engine

The document isn't tied to Smart Search. `Cbx::get(SearchDocuments::class)->get($productId,
$languageTag)` returns the same fields to any code: a store that runs its own Finder plugin or an
external engine (Elasticsearch, Algolia) reads the document instead of querying the catalog tables
itself, and so gets every field declared through this article for free. To let the assistants search
that engine too, implement `Catalog\Search\SearchProvider`. Both are covered in the reference's
[§ 6 and § 7](com_configbox_site_search.md#6-other-platforms).

---

## See also

- [Getting started](com_configbox_site_search_getting_started.md): switching the search on, checking
  what is indexed, keeping it current.
- [Site search reference](com_configbox_site_search.md): the complete contract.
- [Events & observers](com_configbox_events_and_observers.md): registering observers, the event
  catalog.
- [Extending stock models](com_configbox_extending_stock_models.md): adding properties to products,
  pages, questions and answers.
