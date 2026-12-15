<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Example for docs/customization/com_configbox_site_search_customizing.md: a "Series" for the site search.
 *
 * - A product's Custom Field 3 holds the name of the series it belongs to ("Atelier", "Pro Line").
 *   The name becomes a search word and a filter in Smart Search's advanced options.
 * - The SKU counts twice as much as it does by default (boost 4 instead of 2).
 * - Question titles are no longer searchable (answer titles still are).
 *
 * Install: copy to data/customization/system_overrides/ - the last line registers it, so it needs no
 * connector record. Then run a full index and clear the cache (see the article's section 6).
 */
class ObserverSearchSeries {

	/**
	 * @param int $productId
	 * @param string $languageTag e.g. de-DE
	 * @return array[] Field declarations
	 */
	function onConfigboxGetSearchIndexFields($productId, $languageTag) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `sku`, `product_custom_3` FROM `#__configbox_products` WHERE `id` = :id", array('id' => (int) $productId));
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
