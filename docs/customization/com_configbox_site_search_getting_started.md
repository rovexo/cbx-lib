# Customization — Site search, getting started (switch it on, see what is indexed, keep it current)

> **Scope:** putting the ConfigBox catalog into Joomla's Smart Search and checking that it works: the
> plugin, the search box, the first index run, looking at what a product says to the index, and when to
> run the index again · **Platform:** Joomla 5 · **Since:** 3.8.41+ (2026-12) · **Next:**
> [customizing what is indexed](com_configbox_site_search_customizing.md) · **Reference:**
> [site search](com_configbox_site_search.md)

ConfigBox does not bring a search engine of its own to the storefront. It hands its products to the
**host's site search**: on Joomla, Smart Search (`com_finder`). A visitor then finds a workbench in the
same search box that finds articles, in their own language, with a link to where the storefront itself
would send them.

The same index answers the assistants. The chat advisor's `find_products` and the storefront MCP's
`cbx_shop_search_products` ask Smart Search first, so what you index is what an assistant finds.

This article takes a site from "the package is installed" to "a search finds the products and I can
see why". The [customizing article](com_configbox_site_search_customizing.md) then shows how to add
your own data.

---

## 1. The pieces

| Piece | What it does | Where |
|---|---|---|
| **Smart Search - ConfigBox** (`plg_finder_configbox`) | Turns each product into Smart Search entries, one per language, and keeps them current | `plugins/finder/configbox`, shipped in the ConfigBox package |
| **The search document** | What a product says: its title, SKU, descriptions, list titles, questions, answers, and your own fields, each with a weight | `ConfigboxSearchIndexHelper::getDocument()` (`helpers/searchindex.php`) |
| **Smart Search module** (`mod_finder`) | The search box | Joomla core |
| **Smart Search's results page** | Lists the hits | Joomla core (`com_finder`) |

You customize the **document**, never the plugin. The plugin only translates the document into Smart
Search's terms; the document is platform-neutral and also feeds the assistants' built-in search.

---

## 2. Switch it on

The package installs the plugin and enables it. Check three things:

1. **The plugin is enabled.** *System → Manage → Plugins*, filter by type `finder`: **Smart Search -
   ConfigBox** is on. Smart Search's own plugins for content you don't want searchable (contacts,
   tags, …) can stay on or go off; they don't affect ConfigBox.
2. **A search box is placed.** *Content → Site Modules → New → Smart Search*, in a position your
   template shows on every page (the header). No menu item is needed: results show on Smart Search's
   own page. Add a *Smart Search* menu item per language if you want tidier result URLs.
3. **The index is built.** The plugin keeps the index current once it exists, but it does not build
   it on install. Run it once:

   ```bash
   php cli/joomla.php finder:index
   ```

   or *Components → Smart Search → Index* in the admin.

> On the cbx-joomla development site, `tools/setup-site-search.php` does all three idempotently.

**The plugin's one option.** *Find products by their options* (on by default) puts the titles of a
product's questions and answers into the index, so "oak" finds the table that comes in oak. These words
count least. Switch it off if option words make results too broad, then run the index again.

---

## 3. Check what is indexed

Every product that is **published** is indexed. Product lists don't decide it: a product in no list is
still found and leads to ConfigBox's own product page.

It is indexed **once per active ConfigBox language**, with that language's texts. A product with no
title in a language is left out of that language, and `configbox_warnings.log` says so. On a site
**without** Joomla's language filter, only the site language is indexed, because Smart Search would
otherwise list each product once per language.

### See a product's document

To find out why a product is or isn't found by a word, look at its document: the fields, their weight,
and their values in one language. ConfigBox has no stock command for this; add one to your
[custom CLI commands](com_configbox_custom_cli_commands.md) (`data/customization/cli/commands.php`):

```php
<?php
defined('CB_VALID_ENTRY') or die();

return array(

	'search-document' => array(
		'shortdesc' => 'Shows what the site search indexes for one product in one language.',
		'synopsis'  => '<productId> [<languageTag>]',
		'callback'  => function (array $args, array $options) {

			$productId = (int) ($args[0] ?? 0);
			$languageTag = $args[1] ?? KText::getLanguageTag();

			$document = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Catalog\Search\SearchDocuments::class)->get($productId, $languageTag);

			if ($document === null) {
				echo "Product $productId is not indexed in $languageTag (unpublished, gone, or no title in that language).\n";
				return 1;
			}

			echo $document['title'].' -> '.$document['route']."\n\n";

			foreach ($document['fields'] as $field) {
				$taxonomy = $field['taxonomy'] !== '' ? '  filter: '.$field['taxonomy'] : '';
				printf("%-28s %-5s x%-2d%s\n", $field['id'], $field['context'], $field['boost'], $taxonomy);
				foreach ($field['values'] as $value) {
					echo '    '.mb_strimwidth($value, 0, 100, '...')."\n";
				}
			}

			return 0;

		},
	),

);
```

```text
$ php cli/joomla.php configbox:custom:search-document 1 de-DE
Werkbank -> index.php?option=com_configbox&view=configuratorpage&prod_id=1&page_id=1&lang=de-DE

title                        title x1
    Werkbank
sku                          meta  x2
    CBX-DEMO-0001
lists                        meta  x1   filter: Product list
    Produkte
questions                    misc  x1
    Grundmodell
    Rahmen
    ...
answers                      misc  x1
    Werkbank, zwei Schubladen
    Stahl, 40 mm
    ...
```

Each line is one **field**: its id, the Smart Search **context** it goes into, its **boost**, and the
filter it adds, if any. A field that has no values for this product is not listed. What context and
boost do to the ranking is explained in the [reference, § 2](com_configbox_site_search.md#2-weighting--context-and-boost).

The document is read live from the catalog. Smart Search holds what it was given at the last index
run, so if a word shows here but the search doesn't find it, the index is out of date (section 4).

### Search the way a visitor does

- **The storefront.** Type a word into the search box, or open
  `/<lang>/component/finder/search?q=<word>`. The results page matches **whole words**: "workbench"
  finds the workbench, "work" and "bench" don't. It also leaves out the words Smart Search lists as
  common for the language.
- **The assistants.** Call `cbx_shop_search_products` from an MCP client. The answer's `searchedBy`
  says which engine answered. `joomla-finder` is the Smart Search index, read directly: there a word's
  beginning is enough ("work" finds "workbench"). `builtin` is ConfigBox's own scorer, which steps in
  when Smart Search finds nothing and matches any part of a word ("bench" finds "workbench").

If the document shows a word but neither search finds it, the index and the built-in scorer's copy are
older than the data: run both commands of section 4. If only the results page misses it, Smart Search
left the word out as too common or too short.

---

## 4. Keeping it current

**Catalog changes re-index by themselves.** Save, publish, unpublish, copy or delete a product, a
product list, a list assignment, a page, a question or an answer, and the products it touches are
re-indexed once at the end of the request, whether the change came from the admin, the entity API, a
CLI import or a product transfer. An unpublished or deleted product leaves the index.

**Run the index yourself** (`php cli/joomla.php finder:index`) after:

- installing the plugin on a site that already has products;
- changing your customization code (new fields, other weights, other searchable properties): the
  catalog didn't change, so nothing triggered;
- switching *Find products by their options*, or changing Smart Search's context weights
  (*Smart Search → Options → Index*);
- writing catalog data with **raw SQL**, which no observer sees.

**Clear ConfigBox's cache too** after a code change or a raw-SQL write:

```bash
php cli/joomla.php configbox:cache:clear
```

The assistants' built-in scorer keeps every product's document between requests and only rebuilds it
when the catalog changes through ConfigBox or the cache is purged. An index run doesn't touch it. A
store that changes data its own search fields read, without saving through a ConfigBox model, calls
`Cbx::get(SearchTexts::class)->invalidate()` instead (see the
[customizing article, § 6](com_configbox_site_search_customizing.md#6-after-you-change-it)).

Every full index run also removes the entries of products and languages that are gone.

---

## 5. When something is not found

| Symptom | Likely cause | Check |
|---|---|---|
| A product is missing entirely | Unpublished, or has no title in that language | `search-document <id> <lang>` says "not indexed" |
| A product is missing in one language only | No title in that language, or the site has no language filter | `configbox_warnings.log`; Joomla's *Language Filter* plugin |
| A word in the document isn't found | The index is older than the data, or Smart Search skipped the word | Run `finder:index`; try a longer word or the word's beginning |
| New customization fields don't show in results | No index run since the code changed | `finder:index`, then `configbox:cache:clear` |
| Part of a word ("work", "bench") doesn't find "workbench" on the results page | The results page matches whole words | Add the words visitors type as a keyword field ([customizing, § 3](com_configbox_site_search_customizing.md#3-add-your-own-field--a-product-keyword-list)) |
| The assistants find a product the search box doesn't | The built-in scorer answered (`searchedBy: builtin`) after Smart Search found nothing | Expected: it matches inside words |
| `configbox_warnings.log`: "was not re-indexed - another index update held the lock" | Another index update held the lock for 20 s | The product waits for the next full run; run `finder:index` |

ConfigBox's logs are in `administrator/logs/configbox/`: `configbox_warnings.log` for skipped products
and unusable field declarations, `configbox_errors.log` for an observer that threw.

---

## See also

- [Customizing what is indexed](com_configbox_site_search_customizing.md): add fields, make
  properties searchable, re-weight or drop the built-in fields, add filters.
- [Site search reference](com_configbox_site_search.md): every field, context, event and provider in
  one place.
- [Custom CLI commands](com_configbox_custom_cli_commands.md): the `commands.php` contract used above.
