# Customization — Site search (what the catalog says to a search engine, and how much it counts)

> **Scope:** the product search on the storefront: what goes into it, how to add your own fields and
> weight them, and how it stays current · **Platform:** Joomla (Smart Search), WordPress, Magento, Laravel and
> Symfony (section 6) — the document side is platform-neutral · **Since:** 3.8.41+ (2026-12)
>
> **This is the reference.** For a walkthrough, start with
> [getting started](com_configbox_site_search_getting_started.md) and
> [customizing what is indexed](com_configbox_site_search_customizing.md).

ConfigBox puts its catalog into the **host's own site search**. On Joomla that is **Smart Search**
(`com_finder`), through the plugin **Smart Search - ConfigBox** (`plg_finder_configbox`, shipped in
the package and enabled at install). A visitor typing into the site's search box then finds products
next to articles: in their own language, linked to where the product list would send them, filterable
by product list.

Two halves, deliberately apart:

| | Where | Decides |
|---|---|---|
| **The document** | `SearchDocuments` and its neighbours (`src/Catalog/Search/`) | *what* a product says, in which language, and how much each part counts |
| **The adapter** | `docroot/plugins/finder/configbox` | how that becomes Smart Search's links, terms and taxonomies |

So a store customises the **document**, through an observer — never the plugin.

The same search also answers the **AI surfaces**: the chat advisor's `find_products` and the storefront
MCP's `cbx_shop_search_products` ask `Catalog\Search\CatalogSearch`, which asks the host's search first
(see [section 7](#7-one-search-for-the-site-and-the-assistants--searchprovider)). What a
store indexes is what an assistant finds.

The classes named here are services in the namespace `Rovexo\CbxCore\Catalog\Search`: get one with
`Cbx::get(SearchDocuments::class)` or through a constructor. The old static names
(`ConfigboxSearchIndexHelper`, `ConfigboxCatalogSearchHelper`, `ConfigboxCatalogSearchBuiltinProvider`)
forward to them, and the interface `ConfigboxCatalogSearchProvider` is another name of `SearchProvider`.

---

## 1. What is indexed

**Which products:** every **published** product — the same definition of "the catalog" the AI product
finder uses. Product lists do not decide it: a list is one way to reach a product, the search is
another, and a product sold only by link, search or assistant sits in no list at all. Unpublishing a
list therefore removes it from the storefront's navigation, not its products from the search.

**Once per language.** Every active ConfigBox language gets its own index entry with that language's
texts, and Smart Search only shows a visitor the entries in their language. A product without a title
in a language is left out of that language (and the log says so). On a Joomla site **without** the
language filter, Smart Search does not filter by language at all, so only the site language is indexed
(ConfigBox's default language if the site language is not one of ConfigBox's) — otherwise every product
would be listed once per ConfigBox language.

**Where a result leads:** where the product list's card leads — the configurator for a configurable
product, otherwise the product detail page (ConfigBox's own or the CMS page you set), otherwise the
first product list the product sits in; a product in no list goes to ConfigBox's own product page.

**The built-in fields:**

| Field id | Content | Context | Boost |
|---|---|---|---|
| `title` | product title | title | 1 |
| `sku` | SKU | meta | 2 |
| `description` | short description (the product list text) | text | 1 |
| `longdescription` | long description (the detail page text) | text | 1 |
| `lists` | titles of its published product lists — also a **filter** ("Product list") | meta | 1 |
| `questions` | titles of its published questions | misc | 1 |
| `answers` | titles of their enabled answers | misc | 1 |
| `information_summary` | the store's summary line from its [product information sources](com_configbox_product_information_sources.md) — the line the AI brief shows, often built from the storefront's filter facets | text | 1 |

`questions` and `answers` are what make "oak" find the table that can be had in oak. They count least
by default because an option is not what the product *is*. The plugin setting **Find products by
their options** switches both off.

**Not indexed, on purpose:**

- **Prices.** What a visitor may see depends on their customer group (and on the product's own
  price-display switches); an index is built once for everybody.
- **Per-visitor availability.** `onConfigboxFilterCatalogIndexProductIds` narrows the AI product
  finder's catalog *for the current visitor*; running it at index time would bake the indexing admin's
  view into everyone's results, so the site search does not use it. A store that offers products only to
  some customers should not rely on site search for them (publishing is the only switch the index knows).

---

## 2. Weighting — `context` and `boost`

Smart Search scores a match from two things, and a field controls both:

- **`context`** — the *bucket* the words go into: `title`, `text`, `meta`, `path` or `misc`. Each bucket
  has a multiplier the store sets in **Smart Search → Options → Index** (Joomla's defaults: title 1.7,
  text 0.7, meta 1.2, path 2.0, misc 0.3). This is the coarse, admin-tunable knob — and it is shared:
  raising the title multiplier raises every article title too.
- **`boost`** — an integer **1–10**, the fine knob. Smart Search counts how often a word occurs within its
  bucket, so the adapter writes the field's values `boost` times: a word with boost 3 counts three times
  what it would with boost 1 *in the same bucket*. Use it to rank fields within one bucket against each
  other, or a field against another product's text.

A rough feel for the defaults: a word in a product's title scores 1.7; the same word as an SKU 2.4
(meta 1.2 × boost 2); in the description 0.7; as an answer title 0.3.

There is no per-field multiplier beyond these two, because Smart Search has none — this is what it
offers, exposed as is.

---

## 3. Adding your own fields — `onConfigboxGetSearchIndexFields`

An observer method, called once per product **per language**:

```php
function onConfigboxGetSearchIndexFields($productId, $languageTag) {

    return array(
        array(
            'id'      => 'keywords',                 // [a-z0-9_], unique per product
            'values'  => array('poster frame', 'snap frame'),  // string or string[]; HTML is reduced to text
            'context' => 'title',                    // title | text | meta | path | misc (default meta)
            'boost'   => 2,                          // 1-10 (default 1)
        ),
        array(
            'id'       => 'material',
            'values'   => MyCatalog::materialsFor($productId, $languageTag),
            'context'  => 'meta',
            'taxonomy' => 'Material',                // optional: each value becomes a search FILTER too
        ),
    );

}
```

- **Re-use a built-in id to replace that field** — to re-weight it, or to drop it with
  `'values' => array()`:

  ```php
  array('id' => 'answers', 'values' => array()),                         // options don't find products here
  array('id' => 'title', 'values' => array($title), 'boost' => 3),        // titles count three times
  ```

- **Translate per `$languageTag`.** The index has one entry per language; return that language's words.
- **`taxonomy`** puts the values into the advanced search's filters, labelled by the language keys
  `PLG_FINDER_QUERY_FILTER_BRANCH_S_<NAME>` / `_P_<NAME>` (name upper-cased, non-alphanumerics as `_`,
  so `Material` → `..._S_MATERIAL`). Add them as [language overrides](com_configbox_language_overrides.md)
  or Joomla's own, or the raw name is shown.
- **A throwing observer costs the custom fields, never the product's place in the index** — it is logged
  and the product is indexed with the built-in fields.
- Register it like any observer ([events & observers §4](com_configbox_events_and_observers.md)): a file
  in `custom_observers/` plus its connector record, or a file in `system_overrides/` that calls
  `KenedoObserver::registerObserver()` itself.

### A complete example

This site's own customization set carries one (`customization/system_overrides/searchKeywords.php` in the
cbx-joomla project): a product's **Custom Field 1** holds comma-separated search keywords, indexed in the
title context with boost 2, so a keyword outranks the same word written once in another product's title.

```php
<?php
defined('CB_VALID_ENTRY') or die();

class ObserverSearchKeywords {

    function onConfigboxGetSearchIndexFields($productId, $languageTag) {

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery("SELECT `product_custom_1` FROM `#__cbx_products` WHERE `id` = :id", array('id' => (int) $productId));
        $keywords = array_values(array_filter(array_map('trim', explode(',', (string) $db->loadResult())), 'strlen'));

        return count($keywords) ? array(array('id' => 'keywords', 'values' => $keywords, 'context' => 'title', 'boost' => 2)) : array();

    }

}

KenedoObserver::registerObserver('ObserverSearchKeywords');
```

---

## 3a. Properties of pages, questions and answers — `siteSearch` declarations

A product's child entries carry text a visitor searches for too: an answer's article number, an
option's description, a question's own custom field. Any property of the **product, its pages, questions
or answers** can be made searchable — opt-in, nothing is indexed because it merely exists.

**A property you add yourself** (`model_property_customization`) says so in its definition:

```php
$propDefs['answer_material'] = array(
    'name' => 'answer_material',
    'type' => 'translatable',
    // ...
    'siteSearch' => array('context' => 'meta', 'boost' => 2),   // or simply 'siteSearch' => true
);
```

> **`siteSearch`, not `search`.** A definition's `search` key is a legacy spelling of `addSearchBox`
> (the admin list's search box): the property constructor converts it and removes it, so a
> `'search' => ...` declaration never reaches the index - it only adds a search box to the list. Until
> 2026-12-11 this guide said `search`; a definition written that way must be renamed.

**A core property** cannot be amended without replacing its whole definition, so it is declared through
an observer instead, naming model and property:

```php
function onConfigboxGetSearchIndexProperties() {
    return array(
        array('model' => 'answers', 'property' => 'sku', 'context' => 'meta', 'boost' => 2),
        array('model' => 'answers', 'property' => 'description', 'context' => 'text'),
        // switch off a definition's own declaration:
        array('model' => 'questions', 'property' => 'question_custom_1', 'siteSearch' => false),
    );
}
```

Models: `products`, `pages`, `questions`, `answers`. Each declared property becomes **one field** with id
`<model>_<property>` (`answers_sku`) holding the values of all the product's records of that model that a
visitor can meet — published pages and questions, and their enabled answers — read in the entry's language, so a
translatable property indexes each language's own text. `context`, `boost` and `taxonomy` work as for
any field, and the id can be re-weighted or dropped in `onConfigboxGetSearchIndexFields` like a core one.

Only properties that store text qualify: `string`, `translatable` and `number`. A join, a flag or a file
path is skipped with a log line, and so are `dropdown` and `radio`: they store a key whose label is a UI
string in the language of whoever happens to index, so both language entries would get the same label.
Supply such text through `onConfigboxGetSearchIndexFields`, which is told the language.

Cost: finding the declarations reads the four models' property definitions once per request (about
40 ms on the dev site); with nothing declared that is all. With declarations, each declared model is read
once per product and language — a product's two documents took about 10 ms with the demo's two answer
properties.

The cbx-joomla project's `customization/system_overrides/searchKeywords.php` declares the answers' `sku`
and `description` this way.

---

## 4. Keeping it current

**Catalog changes update the index by themselves.** `ObserverSearchIndex` listens to stores, copies,
publish toggles and deletes of products, product lists, list assignments, pages, questions and answers,
works out which products they touch, and at the **end of the request** hands those products to the
host's search once each — an admin save that stores a product and its translations, or a transfer that
stores hundreds of answers, re-indexes each product once. A product that is no longer indexable
(unpublished, deleted) is removed.

Deletes are caught **before** the rows go (`onBeforeDeleteRecord`), because afterwards a deleted question
can no longer say which product it was on; publish toggles through `onAfterPublishRecord`, because
`KenedoModel::publish()` writes without going through `store()`.

**The hand-over is pluggable.** `IndexUpdates::flush()` knows no host: it calls
`KenedoPlatform::p()->updateSearchIndex($productIds)`, which each platform implements for its own search (Joomla:
the Smart Search plugin's event, WordPress: the plugin's `configbox_search_index_update()`, Magento: the module's
`Model\Search\SiteSearchAdapter`), and then fires the ConfigBox event `onConfigboxSearchIndexUpdate($productIds)`.
A store that feeds a search of its own (Algolia, a second index) registers an observer for that event and reads
each product's document with `SearchDocuments::get($productId, $languageTag)`; a product that is not indexable any more
returns `NULL` there and should be removed. A platform without a search returns `NULL` from
`updateSearchIndex()` and costs nothing.

**Index updates take turns.** Smart Search stages each item in two MEMORY tables shared by every
connection and emptied at the start of each item, so two requests indexing at once would store products
with each other's words. The adapter holds a MySQL lock (`plg_finder_configbox_index`) while it indexes a
product; a request that cannot get it within 20 s logs a warning and leaves that product for the next full
run. Joomla's own adapters have the same exposure, but only index on an editor's save.

**A request without a session works too.** Smart Search's indexer keeps its state in the visitor's session, and the
update runs when the answer has already gone out: too late to start one. For a request that never opened a session (a program
at the store API, an assistant's tool) the adapter indexes with a session that lives in memory only (`withSession()`).

**Run a full index** (Smart Search → Index, or `php cli/joomla.php finder:index`) after:

- installing the plugin on a site that already has products;
- changing an observer's code (new fields, other weights, other searchable properties) — the catalog
  did not change, so nothing triggered;
- changing a context multiplier or the plugin's options;
- writing catalog data with raw SQL, which no observer sees.

After a code change or a raw-SQL write, also run `php cli/joomla.php configbox:cache:clear`: the
assistants' built-in scorer keeps its own copy of the documents (section 7), and an index run does not
drop it. Code that changes data only a store's own fields read calls
`IndexUpdates::request($productIds)`, which does both for those products.

Every full run — from the admin, `finder:index` or the scheduler — starts by removing the entries of
products and languages that are gone (Joomla itself garbage-collects only from the admin's Index button,
so the adapter does it at the start of every run).

Cost: about 50 ms per saved product on the dev site (two languages), paid once per product per request —
measured before any property was declared searchable; declarations add the model reads of section 3a.
With the plugin disabled, nothing listens and it costs nothing.

---

## 5. Setting up the storefront search

The plugin fills the index; the **search box** is Joomla's Smart Search module (`mod_finder`), placed
wherever the template has room. Results show on Smart Search's own page, so no menu item is required
(add one per language for nicer URLs). In the cbx-joomla project, `tools/setup-site-search.php` does all
three steps idempotently — install and enable the plugin (a dev site receives it as files, which Joomla
has to discover), place the box in the header, run the index.

---

## 6. Other platforms

The document side (`IndexableProducts`, `SearchDocuments`, `IndexUpdates`) is platform-neutral; each host has an adapter that turns the documents into its own
search, notified through `IndexUpdates::flush()`. **The customization seam is
the same everywhere** — `onConfigboxGetSearchIndexFields`, `onConfigboxGetSearchIndexProperties` and
`siteSearch` declarations shape the document, so one observer serves every platform.

### WordPress

The adapter is the plugin's `search.php` (WordPress's own search, `?s=`; no extra plugin, nothing to
enable). Every product already has a hidden post per language (`cb_product`); the adapter keeps the
document on it as post meta — `_cbx_search_text` (every field's values), `_cbx_search_summary` (the short
description, shown as the result's excerpt) and `_cbx_search_route` (where the result leads, the same
place as on Joomla). The post's own content is the `[configbox]` shortcode and is never searched.

On the storefront's search the products join the searched post types, in the visitor's language only, and
match on their document text; every other post type is searched as WordPress always does it.
`flushPendingUpdates()` calls the adapter's `configbox_search_index_update()` (its existence is the
feature detection), so catalog changes keep it current exactly as in section 4. The full run is
**`wp configbox search-index`** — the counterpart of `finder:index`, for the same occasions.

Where WordPress differs, because its search is simpler than Smart Search:

- **No weighting.** WordPress matches words with `LIKE` and lists title matches first; `context` and
  `boost` have nothing to act on there. They still count for the assistants (section 7), whose built-in
  scorer reads the same documents.
- **No filters.** WordPress's search has no facets, so a field's `taxonomy` is not used.
- **Substrings match** ("bench" finds "workbench"), and every word must match (WordPress's rule; a
  leading `-` excludes a word).
- **No host provider for the assistants yet:** on WordPress `CatalogSearch` answers with
  the built-in scorer.

### Magento

The adapter is the module's `Model\Search\SiteSearchAdapter`, behind `KenedoPlatformMagento2::updateSearchIndex()`;
the search is Magento's own **Catalog Search** (the header's "Search entire store here...", and the GraphQL and REST
product search). Nothing to switch on.

- **Where the document goes.** Into the hidden product attribute `cbx_search_text` (searchable, search weight 1,
  scope store view), written on every Magento product that sells the ConfigBox product, one value per store view:
  every field's values, a line each, in the ConfigBox language of that store's locale (`de_DE`: de-DE; `en_US`:
  en-US, else another English). A product that is not indexable gets an empty text and is found by its Magento
  data only. Never edit the attribute by hand: the next change overwrites it.
- **What makes it current.** Writing the attribute is what tells Magento: with the indexers on **Update by
  Schedule** the attribute table's changelog lists the products (`catalogsearch_fulltext_cl`; `bin/magento
  indexer:status` shows them as the backlog), and the next indexer run - cron's `indexer_update_all_views`, every
  minute - re-reads only those. With **Update on Save** Catalog Search re-reads them at once. A ConfigBox change
  never rebuilds the whole index.
- **The full run** is **`bin/magento configbox:search-index`**: it writes the text of every ConfigBox product,
  for the same occasions as `finder:index` (installing, a change of a store's own fields or weights, raw SQL).
  It leaves the re-reading to the indexer too.
- **Which products show.** Magento's rules: a product appears in search results only with **Visibility**
  "Search" or "Catalog, Search", enabled, in the store view's website.

Where Magento differs:

- **One weight.** The whole document has the attribute's search weight (1; change it in Stores > Attributes >
  Product, `cbx_search_text`, if ConfigBox's words should count more). A field's `context` and `boost` count for
  the assistants only (section 7).
- **No filters.** A field's `taxonomy` is not used; Magento's layered navigation filters by its own attributes.
- **No host provider for the assistants yet:** on Magento `CatalogSearch` answers with the
  built-in scorer.

### Laravel and Symfony

An application of your own has no search that CBX could fill, so neither host package has an adapter:
`updateSearchIndex()` does nothing there and costs nothing. Each offers a class for a search page of the
application instead: on Laravel `Rovexo\CbxLaravel\Search\CatalogSearch` (from the container,
`app(CatalogSearch::class)`), on Symfony the service `cbx.catalog_search`
(`Rovexo\CbxSymfony\Search\CatalogSearch`):

```php
$products = $search->find('oak table', 'en-GB');
// [['productId' => 12, 'title' => 'Dining table', 'summary' => '...', 'url' => '...', 'imageUrl' => '...'], ...]
```

- **Where the answer comes from.** `CatalogSearch` of CBX names the products, best first (a `SearchProvider` of
  the store where one is registered, section 7, else the built-in scorer), and `SearchDocuments` says what each
  is in the language asked. A product that is not published or has no title in that language is left out.
  Prices are not part of the answer.
- **The page and the box are the application's.** Neither package brings a route or a template for it.
- **A search engine of the application** (Scout, Meilisearch, Elasticsearch, Algolia) is not fed by itself. An
  observer of `onConfigboxSearchIndexUpdate` does it, as on every platform (section 4), and reads each product's
  document with `SearchDocuments::get($productId, $languageTag)`. On Symfony the same event also reaches
  Symfony's dispatcher, as `cbx.onConfigboxSearchIndexUpdate`.
- **To change what is listed or what a result says:** a class of the application that extends the package's
  (`askForHits()`, `askForDocument()` hold the two questions to CBX). On Laravel bind it in the container, on
  Symfony let it decorate `cbx.catalog_search`; the bundle's `docs/extending.md` has the methods.

---

## 7. One search for the site and the assistants — `SearchProvider`

The chat advisor (`find_products`) and the storefront MCP (`cbx_shop_search_products`) do not search
on their own. They call

```php
$result = Cbx::get(CatalogSearch::class)->search($query, $languageTag, $limit);
// array('searchedBy' => 'joomla-finder', 'hits' => array(array('productId' => 12, 'score' => 3.4), ...))
```

and it asks the **providers** in turn — every engine implements one interface
(`src/Catalog/Search/SearchProvider.php`):

```php
interface SearchProvider {
    public function getName();                              // 'joomla-finder'
    public function isAvailable();                          // installed, on, index built
    public function search($query, $languageTag, $limit);  // ranked ids, or NULL = cannot search
}
```

| Order | Provider | Where it comes from |
|---|---|---|
| 1 | The host's search | Registered by the host integration — Joomla: `plg_finder_configbox` answers the host event `onConfigboxCollectCatalogSearchProviders` with `SearchProviders::add()` (only while enabled). A WordPress or Magento search registers the same way. |
| 1 | A store's own | Returned from the observer event `onConfigboxGetCatalogSearchProviders()` (instances, or an array of them). |
| last | `builtin` | `BuiltInSearch`, always there. |

**The first provider with hits answers.** One that cannot search (`NULL`), finds nothing, or throws
(logged) hands over to the next, so the built-in scorer catches what an exact-word index misses — on
Joomla, Smart Search matches word *beginnings* ("work" finds "workbench"), the built-in scorer any
substring ("bench" does too).

**Words are alternatives.** A product matching more of the words, or matching them in weightier fields,
ranks first; one word is enough to be listed. An assistant paraphrases, and a false "nothing matches"
makes it tell the visitor the store lacks the product.

**Phrases, not keywords.** Assistants send "a workbench for the workshop". Smart Search's provider skips
the words Smart Search lists as common for the language (its common-terms table) and matches words under
four letters only whole; the built-in scorer, which knows no stop words, matches short words whole and
weights every word by its rarity across the catalog (a word in every product adds almost nothing). A
query made only of filler words is not meaningfully answered by either.

**Only ids, never content.** A provider answers from an index built for everybody, so its hits are
candidates. Each caller keeps only what it may show and presents it under its own rules: the advisor keeps
products in **this visitor's** catalog (narrowed by `onConfigboxFilterCatalogIndexProductIds`, uncapped —
a product beyond the brief's 250 is still found) and returns its own catalog entries; the MCP keeps
published products and projects them **as the token's customer**, so the group's price gate holds.

**Language.** The advisor searches in the visitor's language. An MCP client calls one endpoint in the
store's default language, so `cbx_shop_search_products` retries a query with no hits in the store's other
languages and says which one matched (`matchedLanguage`); its entries stay in the request's language.

The **built-in scorer** reads the same documents the host's index is fed (`SearchDocuments`), with each
field's context multiplier (`FieldWeights`, Joomla's defaults) times its boost — so store fields and searchable
properties count on every platform. Building every product's document for a language takes about 5 ms
per product on the dev site (10-15 ms on a catalog with rich store fields) — seconds for a few hundred.
So the scorer builds once and keeps the result in ConfigBox's cache (APCu, or the file cache) across
requests: on a 447-product catalog a search went from 6-7 s on every request to about 0.5 s once the
texts were built (about 1.5 MB per language). The first search after a change pays the build again.

What drops the kept texts:

- **Any catalog change the search index hears of** — a store, publish, copy or delete of a product,
  list, list assignment, page, question or answer, in any process.
  `IndexUpdates::request()` calls `SearchTexts::invalidate()`,
  which writes a new stamp to `<cache dir>/configbox_catalogsearch_stamp`; the stamp is part of the cache
  key, and every process reads the file. That is what lets a CLI import (file cache) reach the web
  workers' APCu, which it cannot touch itself. It runs again at the end of the request, after the writes
  committed, so a search that read the old state in between cannot keep it.
- **A cache purge** — every admin save, `configbox:cache:clear` — drops it with everything else.

Not dropped: a change made with raw SQL, and data only a store's own search fields read
(`onConfigboxGetSearchIndexFields`) when it is not stored through a ConfigBox model. A store's code calls
`IndexUpdates::request($productIds)` after changing such data, which also re-indexes
those products (section 4); `SearchTexts::invalidate()` alone when it can't
tell which products changed, followed by a full index run. The documents must not
depend on the visitor (customer group, prices, currency): they are shared by every visitor — as an
index's are anyway.

It also runs whenever the host's search finds nothing. A very large catalog still wants a host provider.

**The Joomla provider** (`plg_finder_configbox`'s `Search\FinderSearchProvider`) tokenises the query
with Smart Search's own language tools and reads the terms, links and links-terms tables directly,
restricted to ConfigBox's links and to one language — not through com_finder's search model, which takes
language and user from the current request. It answers once the catalog has been indexed at least once;
on a site without the language filter it searches the one indexed language.

## See also

- [Getting started](com_configbox_site_search_getting_started.md) and
  [customizing what is indexed](com_configbox_site_search_customizing.md) — the how-to articles
- [Events & observers](com_configbox_events_and_observers.md) — the event catalog, registering observers
- [Product information sources](com_configbox_product_information_sources.md) — the AI assistants'
  equivalent: what they know about a product
