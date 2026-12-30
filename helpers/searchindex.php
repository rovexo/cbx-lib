<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Catalog\Search\AffectedProducts;
use Rovexo\CbxCore\Catalog\Search\IndexableProducts;
use Rovexo\CbxCore\Catalog\Search\IndexUpdates;
use Rovexo\CbxCore\Catalog\Search\PlainText;
use Rovexo\CbxCore\Catalog\Search\SearchableProperties;
use Rovexo\CbxCore\Catalog\Search\SearchDocuments;
use Rovexo\CbxCore\Catalog\Search\SearchFields;
use Rovexo\CbxCore\Catalog\Search\TranslatedTexts;
use Rovexo\CbxCore\Cbx;

/**
 * What a site search knows about the catalog, under its old name. It forwards to the services in
 * src/Catalog/Search.
 *
 * @see docs/customization/com_configbox_site_search.md
 */
class ConfigboxSearchIndexHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const CONTEXT_TITLE = SearchFields::CONTEXT_TITLE;
	const CONTEXT_TEXT = SearchFields::CONTEXT_TEXT;
	const CONTEXT_META = SearchFields::CONTEXT_META;
	const CONTEXT_PATH = SearchFields::CONTEXT_PATH;
	const CONTEXT_MISC = SearchFields::CONTEXT_MISC;

	const MAX_BOOST = SearchFields::MAX_BOOST;

	const STRING_TYPE_PRODUCT_TITLE = TranslatedTexts::PRODUCT_TITLE;
	const STRING_TYPE_PAGE_TITLE = TranslatedTexts::PAGE_TITLE;
	const STRING_TYPE_QUESTION_TITLE = TranslatedTexts::QUESTION_TITLE;
	const STRING_TYPE_ANSWER_TITLE = TranslatedTexts::ANSWER_TITLE;
	const STRING_TYPE_PRODUCT_DESCRIPTION = TranslatedTexts::PRODUCT_DESCRIPTION;
	const STRING_TYPE_LIST_TITLE = TranslatedTexts::LIST_TITLE;
	const STRING_TYPE_PRODUCT_LONGDESCRIPTION = TranslatedTexts::PRODUCT_LONG_DESCRIPTION;
	const STRING_TYPE_PRODUCT_DETAILS_URL = TranslatedTexts::PRODUCT_DETAILS_URL;

	const PROPERTY_MODELS = SearchableProperties::MODELS;

	const SEARCHABLE_PROPERTY_TYPES = SearchableProperties::TYPES;

	/**
	 * @return string[] The contexts a field may name
	 * @see SearchFields::getContexts()
	 */
	public static function getContexts() {
		return Cbx::get(SearchFields::class)->getContexts();
	}

	/**
	 * @return int[] id => id, in storefront order
	 * @see IndexableProducts::getIds()
	 */
	public static function getIndexableProductIds() {
		return Cbx::get(IndexableProducts::class)->getIds();
	}

	/**
	 * @param int $productId
	 * @return bool
	 * @see IndexableProducts::has()
	 */
	public static function isIndexable($productId) {
		return Cbx::get(IndexableProducts::class)->has((int) $productId);
	}

	/**
	 * @return string[] Language tags (en-GB) the index carries one document per product for
	 * @see IndexableProducts::getLanguageTags()
	 */
	public static function getLanguageTags() {
		return Cbx::get(IndexableProducts::class)->getLanguageTags();
	}

	/**
	 * @param int $productId
	 * @param string $languageTag e.g. de-DE
	 * @param bool $logMissingTitle
	 * @return array|null What one product says to a search in one language; NULL when it may not be listed
	 * @throws Exception
	 * @see SearchDocuments::get()
	 */
	public static function getDocument($productId, $languageTag, $logMissingTitle = true) {
		return Cbx::get(SearchDocuments::class)->get((int) $productId, (string) $languageTag, (bool) $logMissingTitle);
	}

	/**
	 * @return array[] model name => property name => array(id, context, boost, taxonomy)
	 * @see SearchableProperties::getAll()
	 */
	public static function getSearchableProperties() {
		return Cbx::get(SearchableProperties::class)->getAll();
	}

	/**
	 * @param mixed $declaration
	 * @param string $origin For the log
	 * @return array|null NULL for a declaration that cannot be used (logged)
	 * @see SearchFields::normalize()
	 */
	public static function normalizeField($declaration, $origin) {
		return Cbx::get(SearchFields::class)->normalize($declaration, (string) $origin);
	}

	/**
	 * @param string $modelName As KenedoModel::getModelName() reports it
	 * @param int[] $ids Record ids
	 * @return int[] Product ids
	 * @see AffectedProducts::getIds()
	 */
	public static function getAffectedProductIds($modelName, array $ids) {
		return Cbx::get(AffectedProducts::class)->getIds((string) $modelName, array_map('intval', $ids));
	}

	/**
	 * Has the host's search read these products again, once, at the end of the request.
	 *
	 * @param int[] $productIds
	 * @see IndexUpdates::request()
	 */
	public static function requestUpdate(array $productIds) {
		Cbx::get(IndexUpdates::class)->request(array_map('intval', $productIds));
	}

	/**
	 * Hands the queued products to the host's search now.
	 *
	 * @see IndexUpdates::flush()
	 */
	public static function flushPendingUpdates() {
		Cbx::get(IndexUpdates::class)->flush();
	}

	/**
	 * @return string[] Model names whose records feed the search document
	 * @see AffectedProducts::getModelNames()
	 */
	public static function getIndexedModelNames() {
		return Cbx::get(AffectedProducts::class)->getModelNames();
	}

	/**
	 * @param string $text
	 * @return string Markup out, entities decoded, whitespace collapsed
	 * @see PlainText::of()
	 */
	public static function toPlainText($text) {
		return Cbx::get(PlainText::class)->of((string) $text);
	}

}
