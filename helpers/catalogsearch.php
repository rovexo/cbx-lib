<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Catalog\Search\CatalogSearch;
use Rovexo\CbxCore\Catalog\Search\SearchProviders;
use Rovexo\CbxCore\Cbx;

/**
 * "Search the catalog" under its old name. It forwards to the services in src/Catalog/Search.
 *
 * @see docs/customization/com_configbox_site_search.md
 */
class ConfigboxCatalogSearchHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/**
	 * @param ConfigboxCatalogSearchProvider $provider Replaces a provider registered under the same name
	 * @see SearchProviders::add()
	 */
	public static function registerProvider(ConfigboxCatalogSearchProvider $provider) {
		Cbx::get(SearchProviders::class)->add($provider);
	}

	/**
	 * @param string $query
	 * @param string $languageTag Empty for the current language
	 * @param int $limit At most this many hits
	 * @return array array('searchedBy' => provider name, 'hits' => list of array('productId', 'score'))
	 * @see CatalogSearch::search()
	 */
	public static function search($query, $languageTag = '', $limit = 50) {
		return Cbx::get(CatalogSearch::class)->search((string) $query, (string) $languageTag, (int) $limit);
	}

	/**
	 * @return ConfigboxCatalogSearchProvider[] In the order they are asked
	 * @see CatalogSearch::getProviders()
	 */
	public static function getProviders() {
		return Cbx::get(CatalogSearch::class)->getProviders();
	}

}
