---
sidebar_label: "Site search"
sidebar_position: 16
description: "The catalog in the site's own search box — on Joomla, Smart Search indexes every published product per language, including its options, stays current by itself, and answers the AI assistants too."
---

# Latest features: site search

**Products are found by the site's own search box.** CBX does not bring a second search engine to the
storefront. It hands its catalog to the host's site search — on Joomla, **Smart Search** — so a visitor
typing into the search box finds products next to articles, in their own language, with a link to
where the storefront itself would send them.

← [Back to Latest features](README.md)

## At a glance

**Value:** Visitors find the right product from the website's own search box — even by a word that
only names one of its options.

**For:** end customer · merchant · developer (who adds search words).

**Problem it solves:** A configurable product hides most of what it is behind its options: the table
that comes in oak does not say "oak" in its title. Ordinary product search misses it, and a separate
product search beside the site's content search confuses visitors.

**Key benefits:**
- Products appear in the site's normal search results, next to articles.
- Found by title, SKU, descriptions and the names of questions and answers.
- One result list per language.
- The index updates itself whenever the catalog changes.
- The store's AI assistants search the same index, so they find what visitors find.

**Proof points:**
- **Joomla Smart Search plugin** with per-language entries and weighted fields (boost 1–10); option
  words weigh least and can be switched off. → [Site search](../../customization/com_configbox_site_search.md)
- **Every published product is indexed**, including products in no product list.
- **Saving, publishing, copying or deleting** a product, page, question or answer updates the affected
  products once, at the end of the request.
- **Developers add search words** (materials, ERP data, article numbers) with a weight, upgrade-safe.

**What sets it apart:**
- Options are searchable — what a configurator's catalog actually needs.
- One search for visitors and AI assistants, so they cannot give different answers.

**Platforms:** Joomla: built and tested (Smart Search) · WordPress: in WordPress's own search box,
without weights or filters · Magento 2: not available in Magento's search; the AI assistants use a
built-in search.

**Visuals:**
- [Search results: a product found by one of its options](img/site-search-results.jpeg)
- Visual wanted: the same search in German, showing the German product texts.

![Search results on the storefront: products found by a word that names one of their options](img/site-search-results.jpeg)

---

## Who it is for, and the problem it solves

Stores with more than a handful of products, and any store whose visitors arrive knowing a word —
"oak", an article number, a material — rather than a product name.

A configurable product hides most of what it is behind its options: the table that can be had in oak
does not say "oak" in its title. A search over titles and descriptions does not find it; this one does.

## What you can do with it

- **Find products by title, SKU, short and long description** — and by the titles of their
  **questions and answers**, so an option is a search word. Option words count least, and one plugin
  setting, **Find products by their options**, switches them off.
- **Search per language.** Every active language gets its own entry with that language's texts; a
  visitor sees the results in theirs.
- **Filter by product list.** The product lists a product sits in become a search filter.
- **Land in the right place.** A result leads where the product list's card would lead — the
  configurator for a configurable product, otherwise the product's detail page.
- **Find products that are in no list.** Every published product is indexed; a product sold only by
  link is still found.
- **Keep it current without thinking about it.** Saving, publishing, unpublishing, copying or deleting
  a product, a page, a question or an answer updates the index for the products it touches, once, at
  the end of the request.
- **Add your own search words** (for developers): keywords, materials, data from an ERP, properties of
  questions and answers such as an article number — each with a weight, and optionally as a filter of
  its own.
- **Give the AI assistants the same search.** The chat advisor's product finder and a customer's own
  assistant on the [agentic storefront](agentic-storefront.md) ask the store's catalog search — what
  you index is what an assistant finds.

## How it works, at a glance

1. CBX builds a **search document** per product and language: its fields, each with a weight.
2. A Joomla plugin, **Smart Search - ConfigBox**, shipped and enabled with the CBX package, turns the
   document into Smart Search entries.
3. Joomla's own Smart Search module is the search box; its own results page lists the hits.
4. The index is built once (from Joomla's admin or its command line) and follows the catalog from then on.

Weighting uses what Smart Search offers: the bucket a word goes into (title, text, meta and so on,
with multipliers the store sets in Smart Search's options) and a boost per field from 1 to 10.

## What makes it different

- **One search box for the whole site**, not a product search beside a content search.
- **Options are searchable**, which is what a configurator's catalog needs.
- **The document is separate from the search engine.** A store customises *what a product says*, in
  the upgrade-safe customization layer — never the plugin.
- **One search for visitors and assistants**, so they cannot give different answers.

## Requirements, limits and platform availability

- **Joomla and WordPress.** On Joomla the plugin feeds Smart Search. On **WordPress** (since
  2026-12-12, in the WordPress plugin) the same search document feeds WordPress's own search box:
  per language and current by itself, but without weights (WordPress orders title matches first) and
  without filters; a full run is `wp configbox search-index`. **Magento 2** has no adapter: the AI
  assistants use a built-in search over the same documents, and Magento's search box does not include
  the CBX catalog.
- **Prices are not indexed** — what a visitor may see depends on their customer group, and an index is
  built once for everybody.
- **Publishing is the only visibility switch the index knows.** Products offered to some customer
  groups only are still found by everybody; do not rely on site search to hide them.
- **The first index run is manual**, and so is a re-run after changing weights, plugin options or the
  code that adds fields.
- **A product without a title in a language** is left out of that language.
- **On a Joomla site without the language filter**, only the site language is indexed.

## Where to read more

- [Site search: getting started](../../customization/com_configbox_site_search_getting_started.md) —
  switch it on, see what is indexed, keep it current
- [Site search: customizing what is indexed](../../customization/com_configbox_site_search_customizing.md)
- [Site search: the reference](../../customization/com_configbox_site_search.md)
- [The product finder](ai-assistant.md) — the assistant that uses the same search

---

*Next: [configurator & storefront](configurator-and-storefront.md) ·
[platform & extensibility](platform-and-extensibility.md) · [back to Latest features](README.md)*
