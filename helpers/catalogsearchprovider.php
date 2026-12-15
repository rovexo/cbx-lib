<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A search engine that can answer "which products match these words?" for ConfigBox.
 *
 * The contract every catalog search implements - Joomla's Smart Search (plg_finder_configbox), the
 * built-in scorer, and whatever WordPress or Magento integration comes later. Whoever asks (the chat
 * advisor's find_products, the storefront MCP's cbx_shop_search_products) only ever sees product ids
 * and scores through ConfigboxCatalogSearchHelper::search(), so a new engine is one class, not one
 * change per caller.
 *
 * Deliberately narrow: ids and scores, never titles, links or prices. What a caller shows about a
 * product - and whether the visitor may see it at all - is the caller's business, decided by its own
 * visibility and price rules. An engine's index is built once for everybody, so it cannot know.
 *
 * Register an instance with ConfigboxCatalogSearchHelper::registerProvider(), or return it from the
 * observer event onConfigboxGetCatalogSearchProviders(). See
 * docs/customization/com_configbox_site_search.md.
 */
interface ConfigboxCatalogSearchProvider {

	/**
	 * @return string A short, stable name for logs and for the `searchedBy` a caller reports, e.g. joomla-finder
	 */
	public function getName();

	/**
	 * Whether the engine can answer right now - installed, switched on, its index built. Asked before
	 * every search; a provider that says no is skipped without a log line.
	 *
	 * @return bool
	 */
	public function isAvailable();

	/**
	 * Finds products matching the words of $query, best first.
	 *
	 * Words are alternatives, not all required: a product matching more of them, or matching them in
	 * weightier places, should rank higher, but one matching a single word still belongs in the list.
	 * The callers are assistants turning a visitor's request into a query, and a false "nothing
	 * matches" makes them tell the visitor the store lacks the product.
	 *
	 * @param string $query What the visitor or assistant typed
	 * @param string $languageTag e.g. de-DE - search the texts of this language
	 * @param int $limit At most this many hits
	 * @return array[]|null NULL when the engine could not search (it is then skipped). Otherwise a list
	 *   of array('productId' => int, 'score' => float), best first - empty for "searched, no match".
	 */
	public function search($query, $languageTag, $limit);

}
