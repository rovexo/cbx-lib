<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Catalog\Answers\AnswerRecords;
use Rovexo\CbxCore\Catalog\AssignmentMap;
use Rovexo\CbxCore\Catalog\Cache\CacheAfterChanges;
use Rovexo\CbxCore\Catalog\Cache\CatalogEntryCheck;
use Rovexo\CbxCore\Catalog\Products\ProductDetailPanes;
use Rovexo\CbxCore\Catalog\Products\ProductDisplayData;
use Rovexo\CbxCore\Catalog\Products\ProductRecords;
use Rovexo\CbxCore\Catalog\Questions\QuestionRecords;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Calculations\CalculationMatrices;
use Rovexo\CbxCore\Configurator\Calculations\CalculationRecords;
use Rovexo\CbxCore\Configurator\Connectors\CustomConnectors;
use Rovexo\CbxCore\Customer\CustomerGroupRecords;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\CachePurge;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Cache\UrlOrigin;
use Rovexo\CbxCore\Framework\Platform\HostPrices;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;
use Rovexo\CbxCore\Payment\PaymentMethodCountries;
use Rovexo\CbxCore\Pricing\Currency\CurrencyRecords;
use Rovexo\CbxCore\Pricing\ProductPricing;
use Rovexo\CbxCore\Pricing\Tax\TaxRateTable;
use Rovexo\CbxCore\Sales\Orders\OrderTexts;
use Rovexo\CbxCore\Store\Places\CountryVatMarks;

/**
 * ConfigboxCacheHelper - the name from before the namespaces: the catalogue's data as the storefront reads it
 * (products, questions, answers, prices, tax rates, texts), built once and kept in the cache. Every method forwards
 * to a service; new code asks for that.
 *
 * Rovexo\CbxCore\Framework\Cache:
 *   CacheEntries          the catalogue's cache entries by their old keys (remember(), get(), set(), has(), delete())
 *   CachePurge            leaves every entry behind (purge())
 *   ProcessMemory         drops what this process holds (forget())
 *   UrlOrigin             this request's scheme://host[:port] (get())
 * Rovexo\CbxCore\Catalog\Cache:
 *   CacheAfterChanges     after a save: leaves behind what was made from the tables it changed (purge())
 *   CatalogEntryCheck     a test site's proof that a save left nothing out of date (warm(), check())
 * Rovexo\CbxCore\Framework\Texts:
 *   RecordTexts           the translatable texts of records (get())
 * Rovexo\CbxCore\Sales\Orders:
 *   OrderTexts            the texts a classic order keeps (get(), copy(), add(), load())
 * Rovexo\CbxCore\Catalog:
 *   Products\ProductRecords      a product, all products (get(), getAll())
 *   Products\ProductDisplayData  what a request adds to a product's record (addTo())
 *   Products\ProductDetailPanes  the panes of a product's page (getOfProduct())
 *   Questions\QuestionRecords    a question, a product's questions (get(), getOfProduct())
 *   Answers\AnswerRecords        an answer, a product's answers (get(), getOfProduct())
 *   AssignmentMap                who belongs to whom, in one map (get())
 * Rovexo\CbxCore\Pricing:
 *   ProductPricing               what a product's prices are worked out from (getOfProduct())
 *   Tax\TaxRateTable             the tax rates as entered (get())
 *   Currency\CurrencyRecords     the enabled currencies' records (getEnabled())
 * Rovexo\CbxCore\Configurator:
 *   Calculations\CalculationRecords   a calculation, a product's calculations (get(), getOfProduct(), build())
 *   Calculations\CalculationMatrices  a matrix's cells (getCells(), getOfProduct())
 *   Connectors\CustomConnectors       the store's published connectors (getPublished())
 * Rovexo\CbxCore\Payment:
 *   PaymentMethodCountries       the countries of the classic checkout's payment methods (getMap(), build())
 * Rovexo\CbxCore\Customer:
 *   CustomerGroupRecords         a customer group's record (get())
 * Rovexo\CbxCore\Store\Places:
 *   CountryVatMarks              the countries marked VAT free and in the EU's VAT area
 *
 * What callers always passed in the place of an id (a text, NULL, a number with decimals) is made a whole number
 * here, and what comes back is what came back before. A text that is no whole number ('12abc') finds no record, as
 * before. Records and lists are the same objects and arrays the services hold: the methods that returned by
 * reference still do.
 *
 * THREE SERVICES ARE KEPT HERE ($texts, $products, $pricing): the texts, the products and the pricing lists, for getTranslation(),
 * getProduct() and getPricingForProduct(). A page asks these thousands of times, and asking the container for the
 * service on every call cost more than the lookup itself (measured: docs/internal/modernization/README.md). The
 * price of it: a service that is set or bound in the container AFTER the first of these calls is not the one
 * these three methods ask. Customizations bind theirs before the first call (a class under CbxCustom\ is found
 * when the service is made), so this is a matter for tests only, which empty the three between two tests.
 *
 * GONE with the class's own memory: the public statics $cache and $empty, the protected $tablesRead and the twenty
 * protected methods (the loaders write...Cache(), remember(), used() ...). The services keep what they read; a copy
 * of this class in system_overrides/ that read or filled $cache has to ask the services.
 *
 * THE ENGINE'S SOURCE SET IS CHOSEN BY THIS FILE. helpers/init.php (cbSelectProtectedHelperVariant()) and
 * build/encode-engine.sh read this file for the word `product_to_question` - the list of that name in the map of
 * getAssignments() - to tell a ConfigBox 4 checkout from one before the questions were renamed. Keep the word in
 * this file for as long as they look for it here: without it the engine of the old vocabulary is loaded.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxCacheHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/**
	 * Stood for the site's scheme, host and port in cached data. The cache keeps data that holds the site's address
	 * once per address now, so nothing is replaced any more.
	 * @deprecated
	 */
	const URL_ORIGIN_PLACEHOLDER = '{cbx-url-origin}';

	/**
	 * The services of the three busiest methods, once they were asked for (see the class's note). Everything they
	 * remember is in the services, not here.
	 *
	 * @var RecordTexts|null
	 */
	protected static $texts = NULL;

	/** @var ProductRecords|null */
	protected static $products = NULL;

	/** @var ProductPricing|null */
	protected static $pricing = NULL;

	// ================================================================================================
	// The cache itself
	// ================================================================================================

	/**
	 * Drops everything this PROCESS is holding, without touching what other processes see. For processes that live
	 * longer than a request (the MCP server, a console run that changes data and reads it again).
	 *
	 * @return void
	 * @see ProcessMemory::forget()
	 */
	public static function forgetProcessCache() {
		Cbx::get(ProcessMemory::class)->forget();
	}

	/**
	 * @return string What every cache key of this installation starts with, until the next purge
	 * @see CacheEntries::getPrefix()
	 */
	public static function getKeyPrefix() {
		return Cbx::get(CacheEntries::class)->getPrefix();
	}

	/**
	 * Leaves every cache entry behind, for every process of the installation, and drops what this process holds.
	 *
	 * @return bool false when the new generation could not be written (logged as error)
	 * @see CachePurge::purge()
	 */
	public static function purgeCache() {
		return Cbx::get(CachePurge::class)->purge();
	}

	/**
	 * After a save: leaves behind the entries made from a table this request has changed. The rest stays.
	 * Event: onConfigboxCacheChanges($tables, &$purgeAll).
	 *
	 * @return bool false when the change could not be written for the other processes (logged as error)
	 * @see CacheAfterChanges::purge()
	 */
	public static function purgeCacheAfterChanges() {
		return Cbx::get(CacheAfterChanges::class)->purge();
	}

	/**
	 * With the cache check on (system variable `cache_check`): reads the catalogue's entries before a request that
	 * may change data.
	 *
	 * @return void
	 * @see CatalogEntryCheck::warm()
	 */
	public static function warmEntriesBeforeChanges() {
		Cbx::get(CatalogEntryCheck::class)->warm();
	}

	/**
	 * Builds every entry of the catalogue that a save kept anew and compares.
	 *
	 * @param string[] $tables The tables the request changed, without the prefix
	 * @return string[] The keys of the entries that differed
	 * @see CatalogEntryCheck::check()
	 */
	public static function checkEntriesAfterChanges($tables = array()) {
		return Cbx::get(CatalogEntryCheck::class)->check((array) $tables);
	}

	/**
	 * @return string This request's origin: scheme://host[:port], '' when the host is not known
	 * @see UrlOrigin::get()
	 */
	public static function getUrlOrigin() {
		return Cbx::get(UrlOrigin::class)->get();
	}

	/**
	 * @param string $key
	 * @param mixed  $data    Only what can be serialized. NULL removes the entry
	 * @param bool   $durable In the file cache even where shared memory is on
	 * @return bool true
	 * @see CacheEntries::set()
	 */
	public static function writeToCache($key, &$data, $durable = false) {
		Cbx::get(CacheEntries::class)->set((string) $key, $data, (bool) $durable);
		return true;
	}

	/**
	 * @param string $key
	 * @param bool   $durable As given to writeToCache()
	 * @return bool
	 * @see CacheEntries::has()
	 */
	public static function isInCache($key, $durable = false) {
		return Cbx::get(CacheEntries::class)->has((string) $key, (bool) $durable);
	}

	/**
	 * @param string $key
	 * @param bool   $durable As given to writeToCache()
	 * @return void
	 * @see CacheEntries::delete()
	 */
	public static function deleteFromCache($key, $durable = false) {
		Cbx::get(CacheEntries::class)->delete((string) $key, (bool) $durable);
	}

	/**
	 * @param string $key
	 * @param bool   $durable As given to writeToCache()
	 * @return mixed NULL when there is no entry
	 * @see CacheEntries::get()
	 */
	public static function &getFromCache($key, $durable = false) {
		$value = Cbx::get(CacheEntries::class)->get((string) $key, (bool) $durable);
		return $value;
	}

	// ================================================================================================
	// Texts
	// ================================================================================================

	/**
	 * A record's text. Without $languageTag: in the current language, and where that has none, in the main one.
	 *
	 * @param string      $translationTable Not used: every text is in #__cbx_strings
	 * @param int         $type             The kind of text (a property's langType)
	 * @param int         $key              The record's id
	 * @param string|null $languageTag
	 * @return string '' when there is no text
	 * @see RecordTexts::get()
	 */
	public static function getTranslation($translationTable, $type, $key, $languageTag = NULL) {
		// A text that is no whole number ('12abc', '') or NULL found no text. It is asked for as -1, a key no text
		// has (the column is unsigned): the language's texts are read and noted as before, and nothing is found.
		return (self::$texts ?? (self::$texts = Cbx::get(RecordTexts::class)))->get((int) $type, is_int($key) ? $key : ((is_string($key) && ctype_digit($key) && ($key[0] !== '0' || $key === '0')) ? (int) $key : ((is_string($key) || $key === NULL) ? -1 : (int) $key)), ($languageTag === NULL) ? NULL : (string) $languageTag);
	}

	/**
	 * A text a classic order keeps.
	 *
	 * @param int         $orderId
	 * @param string      $translationTable Without the prefix: 'configbox_strings'
	 * @param int         $type
	 * @param int         $key
	 * @param string|null $languageTag
	 * @return string '' when the order keeps no such text
	 * @see OrderTexts::get()
	 */
	public static function &getOrderTranslation($orderId, $translationTable, $type, $key, $languageTag = NULL) {
		// A key that is no whole number: see getTranslation()
		$text = Cbx::get(OrderTexts::class)->get((int) $orderId, (string) $translationTable, (int) $type, is_int($key) ? $key : ((is_string($key) && ctype_digit($key) && ($key[0] !== '0' || $key === '0')) ? (int) $key : ((is_string($key) || $key === NULL) ? -1 : (int) $key)), ($languageTag === NULL) ? NULL : (string) $languageTag);
		return $text;
	}

	/**
	 * Reads an order's texts of one language, unless they were read before.
	 *
	 * @param int    $orderId
	 * @param string $languageTag
	 * @return void
	 * @see OrderTexts::load()
	 */
	public static function writeOrderTranslations($orderId, $languageTag) {
		Cbx::get(OrderTexts::class)->load((int) $orderId, (string) $languageTag);
	}

	/**
	 * Copies a record's text in every active language to an order.
	 *
	 * @param int    $orderId
	 * @param string $translationTable
	 * @param int    $type
	 * @param int    $key
	 * @return bool true
	 * @throws Exception When the texts cannot be written
	 * @see OrderTexts::copy()
	 */
	public static function copyTranslationToOrder($orderId, $translationTable, $type, $key) {
		// A text that is no whole number never was a record's id: it has no texts to copy
		if (is_string($key) && (string) (int) $key !== $key) {
			return true;
		}
		Cbx::get(OrderTexts::class)->copy((int) $orderId, (string) $translationTable, (int) $type, (int) $key);
		return true;
	}

	/**
	 * Writes texts of a record to an order.
	 *
	 * @param int      $orderId
	 * @param string   $translationTable
	 * @param int      $type
	 * @param int      $key
	 * @param string[] $translations Language tag => text
	 * @return bool true
	 * @throws Exception When the texts cannot be written
	 * @see OrderTexts::add()
	 */
	public static function addTranslationsToOrder($orderId, $translationTable, $type, $key, $translations) {
		Cbx::get(OrderTexts::class)->add((int) $orderId, (string) $translationTable, (int) $type, (int) $key, (array) $translations);
		return true;
	}

	// ================================================================================================
	// Products
	// ================================================================================================

	/**
	 * @param int $productId
	 * @return ConfigboxProductData|null
	 * @see ProductRecords::get()
	 */
	public static function getProduct($productId) {
		return (self::$products ?? (self::$products = Cbx::get(ProductRecords::class)))->get((int) $productId);
	}

	/**
	 * @param int|null $productId
	 * @return ConfigboxProductData|ConfigboxProductData[]|null The product, or all published ones by id
	 * @deprecated Use getProduct()
	 * @see ProductRecords::getAll()
	 */
	public static function &getProductData($productId = NULL) {
		if ($productId) {
			$product = self::getProduct($productId);
			return $product;
		}
		return Cbx::get(ProductRecords::class)->getAll();
	}

	/**
	 * Adds to a product's record what templates read from it (prices, labels, the price module's settings).
	 *
	 * @param ConfigboxRecordProduct|stdClass|null $product
	 * @return void
	 * @see ProductDisplayData::addTo()
	 */
	public static function augmentProduct(&$product) {
		if (is_object($product)) {
			Cbx::get(ProductDisplayData::class)->addTo($product);
		}
	}

	/**
	 * @param int $productId
	 * @return object[]
	 * @see ProductDetailPanes::getOfProduct()
	 */
	public static function getProductDetailPanes($productId) {
		// A text or a decimal for an id: the old class searched with it and found nothing
		if ((is_string($productId) || is_float($productId)) && $productId !== '' && (!is_numeric($productId) || (float) $productId != (int) $productId)) {
			return array();
		}
		return Cbx::get(ProductDetailPanes::class)->getOfProduct(($productId === NULL || $productId === '') ? NULL : (int) $productId);
	}

	// ================================================================================================
	// Questions and answers
	// ================================================================================================

	/**
	 * @param int $questionId
	 * @return ConfigboxQuestionData|null
	 * @see QuestionRecords::get()
	 */
	public static function getQuestionData($questionId) {
		$question = Cbx::get(QuestionRecords::class)->get((int) $questionId);
		// A text that is no whole number never was a question's id
		return (is_string($questionId) && (string) (int) $questionId !== $questionId) ? NULL : $question;
	}

	/**
	 * @param int $id
	 * @return ConfigboxQuestionData|null
	 * @deprecated Use getQuestionData()
	 * @see QuestionRecords::getElement()
	 */
	public static function getElementData($id) {
		$question = Cbx::get(QuestionRecords::class)->getElement((int) $id);
		return (is_string($id) && (string) (int) $id !== $id) ? NULL : $question;
	}

	/**
	 * @param int $productId
	 * @return ConfigboxQuestionData[] By id
	 * @see QuestionRecords::getOfProduct()
	 */
	public static function getElementsForProduct($productId) {
		// A text or a decimal for an id: the old class searched with it and found nothing
		if ((is_string($productId) || is_float($productId)) && $productId !== '' && (!is_numeric($productId) || (float) $productId != (int) $productId)) {
			return array();
		}
		return Cbx::get(QuestionRecords::class)->getOfProduct(($productId === NULL || $productId === '') ? NULL : (int) $productId);
	}

	/**
	 * @param int $answerId
	 * @return ConfigboxAnswerData|null
	 * @see AnswerRecords::get()
	 */
	public static function &getAnswerData($answerId) {
		$answer = Cbx::get(AnswerRecords::class)->get((int) $answerId);
		// A text that is no whole number never was an answer's id
		if (is_string($answerId) && (string) (int) $answerId !== $answerId) {
			$answer = NULL;
		}
		return $answer;
	}

	/**
	 * @param int $productId
	 * @return ConfigboxAnswerData[] By id
	 * @see AnswerRecords::getOfProduct()
	 */
	public static function &getAnswersForProduct($productId) {
		// A text or a decimal for an id: the old class searched with it and found nothing
		if ((is_string($productId) || is_float($productId)) && $productId !== '' && (!is_numeric($productId) || (float) $productId != (int) $productId)) {
			$none = array();
			return $none;
		}
		return Cbx::get(AnswerRecords::class)->getOfProduct(($productId === NULL || $productId === '') ? NULL : (int) $productId);
	}

	/**
	 * Who belongs to whom in the whole store, in one map. For the engine and for customizations: the component asks
	 * ConfigboxAssignmentsHelper.
	 *
	 * @return array[]|null
	 * @see AssignmentMap::get()
	 */
	public static function &getAssignments() {
		return Cbx::get(AssignmentMap::class)->get();
	}

	// ================================================================================================
	// Prices, calculations, taxes, currencies
	// ================================================================================================

	/**
	 * @param int $productId
	 * @return array[] What the product's prices are worked out from
	 * @see ProductPricing::getOfProduct()
	 */
	public static function &getPricingForProduct($productId) {
		return (self::$pricing ?? (self::$pricing = Cbx::get(ProductPricing::class)))->getOfProduct(($productId === NULL || $productId === '') ? NULL : (int) $productId);
	}

	/**
	 * @param int $calculationId
	 * @return ConfigboxCalculationData|null
	 * @see CalculationRecords::get()
	 */
	public static function &getCalculation($calculationId) {
		$calculation = Cbx::get(CalculationRecords::class)->get((int) $calculationId);
		// A text that is no whole number never was a calculation's id
		if (is_string($calculationId) && (string) (int) $calculationId !== $calculationId) {
			$calculation = NULL;
		}
		return $calculation;
	}

	/**
	 * @param int $productId
	 * @return ConfigboxCalculationData[] By id
	 * @see CalculationRecords::getOfProduct()
	 */
	public static function &getCalculationsForProduct($productId) {
		return Cbx::get(CalculationRecords::class)->getOfProduct((int) $productId);
	}

	/**
	 * Reads a product's calculations and writes them to the cache.
	 *
	 * @param int $productId
	 * @return ConfigboxCalculationData[] By id
	 * @see CalculationRecords::build()
	 */
	public static function writeCalculationModelCache($productId) {
		return Cbx::get(CalculationRecords::class)->build((int) $productId);
	}

	/**
	 * @param int $calculationId
	 * @return object[] The cells of the calculation's matrix
	 * @see CalculationMatrices::getCells()
	 */
	public static function getCalcMatrixData($calculationId) {
		$cells = Cbx::get(CalculationMatrices::class)->getCells((int) $calculationId);
		return (is_string($calculationId) && (string) (int) $calculationId !== $calculationId) ? array() : $cells;
	}

	/**
	 * @param int $productId
	 * @return object[][] The cells of the product's matrices, by calculation id
	 * @see CalculationMatrices::getOfProduct()
	 */
	public static function &getCalcMatricesForProduct($productId) {
		return Cbx::get(CalculationMatrices::class)->getOfProduct((int) $productId);
	}

	/**
	 * @return array[]|null One cell of the table - not what the name says, see the service
	 * @deprecated
	 * @see CalculationMatrices::getAll()
	 */
	public static function &getAllCalcMatrices() {
		return Cbx::get(CalculationMatrices::class)->getAll();
	}

	/**
	 * @return array[] The tax rates as entered, by tax class
	 * @see TaxRateTable::get()
	 */
	public static function &getTaxRates() {
		return Cbx::get(TaxRateTable::class)->get();
	}

	/**
	 * @return int[] The ids of the countries marked VAT free
	 * @see CountryVatMarks::getIdsVatFree()
	 */
	public static function getCountryIdsVatFree() {
		return Cbx::get(CountryVatMarks::class)->getIdsVatFree();
	}

	/**
	 * @return int[] The ids of the countries in the EU's VAT area
	 * @see CountryVatMarks::getIdsInEuVatArea()
	 */
	public static function getCountryIdsEuVatArea() {
		return Cbx::get(CountryVatMarks::class)->getIdsInEuVatArea();
	}

	/**
	 * @return ConfigboxCurrencyData[] The enabled currencies by id
	 * @see CurrencyRecords::getEnabled()
	 */
	public static function &getCurrencies() {
		return Cbx::get(CurrencyRecords::class)->getEnabled();
	}

	/**
	 * Magento 2: the currency the visitor is looking at.
	 *
	 * @return ConfigboxCurrencyData
	 * @see HostPrices::getCurrentCurrency()
	 */
	public static function getMagentoCurrentCurrency() {
		return Cbx::get(HostPrices::class)->getCurrentCurrency();
	}

	// ================================================================================================
	// Customer groups, payment methods, connectors
	// ================================================================================================

	/**
	 * @param int $groupId
	 * @return ConfigboxGroupData|null
	 * @see CustomerGroupRecords::get()
	 */
	public static function getGroupData($groupId) {
		$group = Cbx::get(CustomerGroupRecords::class)->get((int) $groupId);
		return (is_string($groupId) && (string) (int) $groupId !== $groupId) ? NULL : $group;
	}

	/**
	 * @return array[]|null payment_to_country and country_to_payment
	 * @see PaymentMethodCountries::getMap()
	 */
	public static function &getPaymentMethodAssignments() {
		return Cbx::get(PaymentMethodCountries::class)->getMap();
	}

	/**
	 * Reads the payment methods' countries and writes them to the cache.
	 *
	 * @return array[]|null
	 * @see PaymentMethodCountries::build()
	 */
	public static function writePaymentMethodAssignments() {
		return Cbx::get(PaymentMethodCountries::class)->build();
	}

	/**
	 * @return object[]|null The store's published connectors
	 * @see CustomConnectors::getPublished()
	 */
	public static function getCustomConnectors() {
		return Cbx::get(CustomConnectors::class)->getPublished();
	}

}
