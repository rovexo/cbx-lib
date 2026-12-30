<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Catalog\Search\BuiltInSearch;
use Rovexo\CbxCore\Catalog\Search\FieldWeights;
use Rovexo\CbxCore\Catalog\Search\SearchTexts;
use Rovexo\CbxCore\Catalog\Search\SearchWords;
use Rovexo\CbxCore\Cbx;

/**
 * CBX's own catalog search under its old name. It forwards to the services in src/Catalog/Search.
 *
 * @see docs/customization/com_configbox_site_search.md
 */
class ConfigboxCatalogSearchBuiltinProvider implements ConfigboxCatalogSearchProvider {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const CONTEXT_MULTIPLIERS = FieldWeights::BY_CONTEXT;

	public function getName() {
		return Cbx::get(BuiltInSearch::class)->getName();
	}

	public function isAvailable() {
		return Cbx::get(BuiltInSearch::class)->isAvailable();
	}

	public function search($query, $languageTag, $limit) {
		return Cbx::get(BuiltInSearch::class)->search((string) $query, (string) $languageTag, (int) $limit);
	}

	/**
	 * @param string $query
	 * @return string[] The query's words, lower case
	 * @see SearchWords::getOf()
	 */
	public static function getWords($query) {
		return Cbx::get(SearchWords::class)->getOf((string) $query);
	}

	/**
	 * The catalog changed: the texts kept for searching are out of date, in this process and in every other.
	 *
	 * @see SearchTexts::invalidate()
	 */
	public static function invalidate() {
		Cbx::get(SearchTexts::class)->invalidate();
	}

	/**
	 * @see SearchTexts::forget()
	 */
	public static function forget() {
		Cbx::get(SearchTexts::class)->forget();
	}

}
