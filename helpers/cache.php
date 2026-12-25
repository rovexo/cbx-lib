<?php
class ConfigboxCacheHelper {

	static $cache;
	static $keyPrefix;
	static $empty = '';
	static $memoCacheGeneration;

	/**
	 * Drops everything this PROCESS is holding, without touching what other processes see.
	 *
	 * The runtime cache is built for short-lived requests: `$cache` memoises within one, and
	 * `getCacheGeneration()` reads the shared stamp once and then never again, on the assumption that
	 * the next request is a new process. A LONG-LIVED process breaks both - it keeps answering from
	 * the memo it filled at boot, and it never notices another process bumping the generation.
	 *
	 * That is not hypothetical: the MCP server's in-process dispatcher read a calculation body that
	 * the ADMIN had just written in another process, and got the pre-write value - the same read
	 * through a fresh process was correct.
	 *
	 * Deliberately NOT purgeCache(): that writes a NEW generation stamp, which invalidates every
	 * other process's cache too. Forgetting is a local act; purging is a global one, and a reader
	 * has no business doing the second.
	 *
	 * @return void
	 */
	public static function forgetProcessCache() {

		self::$cache = NULL;
		self::$keyPrefix = NULL;
		self::$memoCacheGeneration = NULL;

		// The question instances are built FROM this cache and outlive it. Forgetting the source
		// while keeping what was built from it is how a process ends up serving a rule it has just
		// overwritten - so the two are forgotten together, here, rather than at each call site that
		// remembers to. Not autoloaded: a class this process never loaded is holding nothing.
		if (class_exists('ConfigboxQuestion', false)) {
			ConfigboxQuestion::forget();
		}

		// Same for the catalog search's texts, which a long-lived process keeps between searches.
		if (class_exists('ConfigboxCatalogSearchBuiltinProvider', false)) {
			ConfigboxCatalogSearchBuiltinProvider::forget();
		}

		// And the translations the models' reads preload (KenedoPropertyTranslatable): a text written with SQL
		// behind the models' backs - an update script, URL segments renewed (ConfigboxUrlSegmentHelper) - was
		// still read the old way by getRecords() in the same request, so WordPress named its pages after the
		// old segment until the next request.
		if (class_exists('KenedoPropertyTranslatable', false)) {
			KenedoPropertyTranslatable::forget();
		}

	}

	public static function getKeyPrefix() {
		if (empty(self::$keyPrefix)) {
			self::$keyPrefix = md5(__FILE__).'.g'.self::getCacheGeneration();
		}
		return self::$keyPrefix;
	}

	/**
	 * A key as this request may use it. Requests of the storefront builder see records nobody released yet
	 * (ConfigboxDraftVisibility), so theirs are kept apart: a visitor never reads what such a request wrote. Asked
	 * per key and not remembered, because the answer can change within a request.
	 *
	 * @param string $key
	 * @return string
	 */
	protected static function getVisibleKey($key) {
		return ConfigboxDraftVisibility::getCacheKeyPrefix().$key;
	}

	/**
	 * The cache generation is part of the APCu key prefix and lives in a file on disk, so EVERY
	 * process (web workers and CLI alike) sees the same value. Bumping it (see purgeCache())
	 * orphans all existing APCu entries at once - that is what makes a CLI cache clear effective
	 * for the web processes' APCu, which is a separate memory space a CLI process cannot reach
	 * directly. Orphaned entries are never read again and get evicted by APCu on memory pressure.
	 * @return string The current generation stamp ('0' if none was written yet)
	 */
	protected static function getCacheGeneration() {
		if (self::$memoCacheGeneration === NULL) {
			$file = self::getCacheGenerationFile();
			clearstatcache(true, $file);
			$generation = is_file($file) ? trim((string) file_get_contents($file)) : '';
			self::$memoCacheGeneration = ($generation !== '') ? $generation : '0';
		}
		return self::$memoCacheGeneration;
	}

	/**
	 * Writes a fresh generation stamp and resets the memoized key prefix, so this process (and,
	 * on their next request, all web processes) use a new APCu key namespace.
	 * @return bool false if the generation file could not be written (logged as error)
	 */
	protected static function bumpCacheGeneration() {

		$file = self::getCacheGenerationFile();
		$dir = dirname($file);

		if (!is_dir($dir)) {
			mkdir($dir, 0777, true);
		}

		$response = file_put_contents($file, uniqid('', true));

		if ($response === false) {
			KLog::log('Could not write the cache generation file "'.$file.'". Without it, a CLI cache '
				.'clear cannot invalidate the web server\'s APCu entries. Make the directory writable '
				.'for both the web server and CLI users.', 'error');
			return false;
		}

		self::$memoCacheGeneration = NULL;
		self::$keyPrefix = NULL;

		return true;

	}

	/**
	 * @return string Path of the generation file. Sits NEXT TO the configbox cache dir (not inside),
	 *                so purging the dir does not remove it.
	 */
	protected static function getCacheGenerationFile() {
		return KenedoPlatform::p()->getDirCache().'/configbox_cache_generation';
	}

	/**
	 * @param int $calculationId
	 * @return ConfigboxCalculationData
	 */
	public static function &getCalculation($calculationId) {
		$productId = (ConfigboxAssignmentsHelper::getProductIdForCalculation($calculationId) ?: 0);
		$calculations = self::getCalculationsForProduct($productId);

		$return = (!empty($calculations[$calculationId])) ? $calculations[$calculationId] : null;

		return $return;
	}

	/**
	 * Gets you a product's calculations
	 * @param int $productId
	 *
	 * @return ConfigboxCalculationData[]
	 */
	public static function &getCalculationsForProduct($productId) {

		// Check memo cache
		if (!isset(self::$cache['calculations'][$productId])) {

			// Check cache
			self::$cache['calculations'][$productId] = self::getFromCache('calculations.product_'.$productId);

			// If nothing in cache, populate it and put stuff in memo cache
			if (self::$cache['calculations'][$productId] == NULL) {
				self::$cache['calculations'][$productId] = self::writeCalculationModelCache($productId);
			}

		}

		return self::$cache['calculations'][$productId];

	}

	public static function writeCalculationModelCache($productId) {

		$query = "
		SELECT m.name, m.type, t.*, f.*, m.id, e.calc, m.product_id
		FROM `#__configbox_calculations` AS m
		LEFT JOIN `#__configbox_calculation_matrices` AS t ON t.id = m.id
		LEFT JOIN `#__configbox_calculation_codes` AS f ON f.id = m.id
		LEFT JOIN `#__configbox_calculation_formulas` AS e ON e.id = m.id
		WHERE m.`product_id` = ".intval($productId)."
		";

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$calculations = $db->loadObjectList('id');

		self::writeToCache('calculations.product_'.intval($productId), $calculations);

		return $calculations;

	}

	public static function getCalcMatrixData($calculationId) {

		$productId = (ConfigboxAssignmentsHelper::getProductIdForCalculation($calculationId) ?: 0);

		$empty = array();
		$matrices = self::getCalcMatricesForProduct($productId);

		return (isset($matrices[$calculationId])) ? $matrices[$calculationId] : $empty;

	}

	public static function &getCalcMatricesForProduct($productId) {

		$cacheKey = 'calcMatrices.product_'.$productId;

		if (!isset( self::$cache['calcMatrices'][$productId])) {

			// Get from cache
			self::$cache['calcMatrices'][ $productId ] = self::getFromCache($cacheKey);

			// If not in cache, write cache items
			if (self::$cache['calcMatrices'][ $productId ] === null ) {
				self::$cache['calcMatrices'][ $productId ] = self::writeCalcMatricesForProduct($productId);
			}

		}

		return self::$cache['calcMatrices'][ $productId ];

	}

	/**
	 * @param int $productId
	 * @return array
	 * @throws Exception
	 */
	protected static function writeCalcMatricesForProduct($productId) {
		$calculationIds = ConfigboxAssignmentsHelper::getProductCalculationIds($productId);

		if (count($calculationIds) == 0) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$query = "SELECT * FROM `#__configbox_calculation_matrices_data` WHERE `id` IN (".implode(',', $calculationIds).")";
		$db->setQuery($query);
		$cells = $db->loadObjectList();
		$data = array();
		foreach ($cells as $cell) {
			$data[$cell->id][] = $cell;
		}
		$cacheKey = 'calcMatrices.product_'.$productId;
		self::writeToCache($cacheKey, $data);
		return $data;

	}

	public static function &getAllCalcMatrices() {

		if (empty(self::$cache['calcMatrixData'])) {
			$db = KenedoPlatform::getDb();
			$query = "SELECT * FROM `#__configbox_calculation_matrices_data` ORDER BY `ordering`, `y`, `x`";
			$db->setQuery($query);
			$all = $db->loadAssocList();
			foreach ($all as $item) {
				self::$cache['calcMatrixData'][$item->id] = $item;
			}

		}

		return self::$cache['calcMatrixData'];

	}

	/**
	 *
	 * Copies translations of a text to the order records translation table
	 *
	 * @param int $orderId the id of the order record
	 * @param string $translationTable translation table, where the string originally came from (with suffix)
	 * @param int $type type of the data (see langType in fields in KenedoEntity)
	 * @param int $key key of the original item
	 * @return bool success
	 * @throws Exception If the insert query fails
	 *
	 */
	public static function copyTranslationToOrder($orderId, $translationTable,$type,$key) {

		$db = KenedoPlatform::getDb();

		$tableValue = str_replace('#__','',$translationTable);

		$values = array();
		$languages = KenedoLanguageHelper::getActiveLanguages();
		foreach ($languages as $language) {
			$text = self::getTranslation($translationTable, $type, $key, $language->tag);
			if ($text == '') {
				continue;
			}
			$values[] = "( ".intval($orderId).", '".$db->getEscaped($tableValue)."', ".intval($type).", ".intval($key).", '".$db->getEscaped($language->tag)."','".$db->getEscaped($text)."')";
		}

		if (count($values)) {

			$query = "REPLACE INTO `#__cbcheckout_order_strings` (`order_id`, `table`, `type`, `key`, `language_tag`, `text`) VALUES ".implode(",\n",$values);
			$db->setQuery($query);
			$success = $db->query();

			if ($success == false) {
				KLog::log('Error inserting translation record for type "'.$type.'". SQL error is "'.$db->getErrorMsg().'"', 'error');
				throw new Exception('Error inserting translation record record. See log for more info');
			}
		}

		return true;

	}

	/**
	 *
	 * Write translations for an item to the order records translation table
	 *
	 * @param int $orderId ID of the order record
	 * @param string $translationTable Name of the translation table, where the original translations (without table prefix placeholder)
	 * @param int $type Language type (see langType in fields in KenedoEntity)
	 * @param int $key Key of the original item
	 * @param string[] $translations Array of translations (array keys are the language tag)
	 * @return bool $success
	 * @throws Exception If the insert query fails
	 */
	public static function addTranslationsToOrder($orderId, $translationTable, $type, $key, $translations) {

		$db = KenedoPlatform::getDb();

		$tableValue = str_replace('#__','',$translationTable);

		$values = array();

		foreach ($translations as $languageTag => $text) {

			if ($text == '') {
				continue;
			}

			$values[] = "( ".intval($orderId).", '".$db->getEscaped($tableValue)."', ".intval($type).", ".intval($key).", '".$db->getEscaped($languageTag)."','".$db->getEscaped($text)."')";

		}

		if (count($values)) {
			$query = "REPLACE INTO `#__cbcheckout_order_strings` (`order_id`, `table`, `type`, `key`, `language_tag`, `text`) VALUES ".implode(",\n",$values);
			$db->setQuery($query);
			$success = $db->query();

			if ($success == false) {
				KLog::log('Error inserting translation record for type "'.$type.'". SQL error is "'.$db->getErrorMsg().'"', 'error');
				throw new Exception('Error inserting translation record record. See log for more info');
			}
		}

		return true;

	}

	/**
	 * Gets a translated text that belongs to an order record. Without $languageTag it is a text to be
	 * shown: one missing in the current language is the main language's (see getTranslation()).
	 * @param int $orderId Order record id
	 * @param string $translationTable The table name, where the data comes from with no suffix (e.g. configbox_strings)
	 * @param int $type Type of the data (see langType in entities)
	 * @param int $key Key of the data (e.g. product id etc)
	 * @param string $languageTag The language you want the translation. NULL for current language
	 * @return string The translated text or empty if not found
	 */
	public static function &getOrderTranslation( $orderId, $translationTable, $type, $key, $languageTag = NULL) {

		$isForDisplay = ($languageTag === NULL);

		if ($languageTag === NULL) {
			$languageTag = KText::getLanguageTag();
		}

		if (!isset(self::$cache['orderTranslations'][$orderId][$languageTag][$translationTable][$type])) {
			self::writeOrderTranslations($orderId, $languageTag);
		}

		if (isset(self::$cache['orderTranslations'][$orderId][$languageTag][$translationTable][$type][$key])) {
			return self::$cache['orderTranslations'][$orderId][$languageTag][$translationTable][$type][$key];
		}
		elseif ($isForDisplay && ($fallbackTag = KenedoLanguageHelper::getFallbackLanguageTag($type, $languageTag)) !== NULL) {
			return self::getOrderTranslation($orderId, $translationTable, $type, $key, $fallbackTag);
		}
		else {
			return self::$empty;
		}

	}

	public static function writeOrderTranslations($orderId, $languageTag) {

		if (!isset(self::$cache['orderTranslations'][$orderId][$languageTag])) {
			$db = KenedoPlatform::getDb();
			$query = "SELECT * FROM `#__cbcheckout_order_strings` WHERE `order_id` = ".intval($orderId)." AND `language_tag` = '".$db->getEscaped($languageTag)."'";
			$db->setQuery($query);
			$items = $db->loadAssocList();
			foreach ($items as $item) {
				self::$cache['orderTranslations'][$orderId][$languageTag][$item['table']][$item['type']][$item['key']] = $item['text'];
			}

			unset($items);

		}

	}

	/**
	 * A translatable text.
	 *
	 * Without $languageTag it is a text to be SHOWN: in the current language, and where it has no
	 * translation, in the store's main language (not for URL segments, see
	 * KenedoLanguageHelper::TYPES_WITHOUT_FALLBACK). With $languageTag it is that language's text or '' -
	 * what forms, copies, exports and orders need, where a fallback would be stored as a translation.
	 *
	 * @param string $translationTable (Obsolete)
	 * @param int $type
	 * @param int $key
	 * @param string|null $languageTag
	 * @return string
	 */
	public static function getTranslation($translationTable, $type, $key, $languageTag = NULL) {

		$isForDisplay = ($languageTag === NULL);

		if ($languageTag === NULL) {
			$languageTag = KText::getLanguageTag();
		}

		if (!isset(self::$cache['translations'][$languageTag])) {

			$cacheKey = 'translations.'.$languageTag;

			// Get from cache
			self::$cache['translations'][$languageTag] = self::getFromCache($cacheKey);

			// If NULL in cache
			if (self::$cache['translations'][$languageTag] === NULL) {
				self::$cache['translations'][$languageTag] = self::writeTranslationCache($languageTag);
			}

		}

		if ( isset(self::$cache['translations'][$languageTag][$type][$key]) ) {
			return self::$cache['translations'][$languageTag][$type][$key];
		}
		elseif ($isForDisplay && ($fallbackTag = KenedoLanguageHelper::getFallbackLanguageTag($type, $languageTag)) !== NULL) {
			return self::getTranslation($translationTable, $type, $key, $fallbackTag);
		}
		else {
			return '';
		}

	}

	protected static function writeTranslationCache($languageTag) {

		$cacheKey = 'translations.'.$languageTag;

		$db = KenedoPlatform::getDb();

		$translations = array();

		$query = "SELECT * FROM `#__configbox_strings` WHERE `language_tag` = '".$db->getEscaped($languageTag)."'";
		$db->setQuery($query);
		$items = $db->loadAssocList();
		if ($items) {
			foreach ($items as &$t) {
				if (!empty($t['text']))	{
					$translations[$t['type']][$t['key']] = $t['text'];
				}
			}
		}

		self::writeToCache($cacheKey, $translations);

		return $translations;
	}

	static public function &getPaymentMethodAssignments() {

		if (!isset(self::$cache['paymentMethodAssignments'])) {

			// Get from cache
			self::$cache['paymentMethodAssignments'] = self::getFromCache('paymentMethodAssignments');

			// If NULL in cache
			if (self::$cache['paymentMethodAssignments'] === NULL) {
				self::$cache['paymentMethodAssignments'] = self::writePaymentMethodAssignments();
			}

		}
		return self::$cache['paymentMethodAssignments'];
	}

	static public function writePaymentMethodAssignments() {

		$db = KenedoPlatform::getDb();
		$query = "
		SELECT a.`payment_id`, a.`country_id` 
		FROM `#__configbox_xref_country_payment_method` AS a 
		LEFT JOIN `#__configbox_countries` AS c ON a.country_id = c.id
		LEFT JOIN `#__configbox_payment_methods` AS p ON a.payment_id = p.id
		WHERE p.`published` = '1' && c.`published` = '1'";
		$db->setQuery($query);
		$items = $db->loadAssocList();

		foreach ($items as $item) {
			$cache['payment_to_country'][$item['payment_id']][$item['country_id']] = $item['country_id'];
			$cache['country_to_payment'][$item['country_id']][$item['payment_id']] = $item['payment_id'];
		}

		self::writeToCache('paymentMethodAssignments', $cache);

		return $cache;

	}

	static public function &getAssignments() {

		if (!isset(self::$cache['assignments'])) {

			// Get from cache
			self::$cache['assignments'] = self::getFromCache('assignments');

			// If NULL in cache
			if (self::$cache['assignments'] === NULL) {
				self::$cache['assignments'] = self::writeAssignments();
			}

		}
		return self::$cache['assignments'];
	}

	static protected function writeAssignments() {

		$db = KenedoPlatform::getDb();

		$query = "SELECT `id`, `product_id` FROM `#__configbox_calculations`";
		$db->setQuery($query);
		$items = $db->loadAssocList();

		foreach ($items as $item) {
			$cache['product_to_calculation'][intval($item['product_id'])][$item['id']] = $item['id'];
			$cache['calculation_to_product'][intval($item['id'])] = $item['product_id'];
		}

		$query = "SELECT `id` AS `rate_id`, `zone_id` FROM `#__configbox_shipping_methods` WHERE `published` = '1' ORDER BY `price` ASC";
		$db->setQuery($query);
		$items = $db->loadAssocList();

		foreach ($items as $item) {
			$cache['zone_to_shippingmethod'][$item['zone_id']][$item['rate_id']] = $item['rate_id'];
			$cache['shippingmethod_to_zone'][$item['rate_id']][$item['zone_id']] = $item['zone_id'];
		}

		$query = "
		SELECT a.`zone_id`, a.`country_id`
		FROM `#__configbox_xref_country_zone` AS a
		LEFT JOIN `#__configbox_countries` AS c ON a.country_id = c.id
		LEFT JOIN `#__configbox_zones` AS z ON a.zone_id = z.id
		WHERE c.`published` = '1'";
		$db->setQuery($query);
		$items = $db->loadAssocList();

		foreach ($items as $item) {
			$cache['zone_to_country'][$item['zone_id']][$item['country_id']] = $item['country_id'];
			$cache['country_to_zone'][$item['country_id']][$item['zone_id']] = $item['zone_id'];
		}

		$query = "
		SELECT states.country_id, states.id AS state_id, counties.id AS county_id, cities.id AS city_id
		FROM `#__configbox_states` AS states
		LEFT JOIN `#__configbox_counties`   AS counties ON counties.state_id = states.id
		LEFT JOIN `#__configbox_cities`     AS cities   ON cities.county_id = counties.id
		";
		$db->setQuery($query);
		$items = $db->loadAssocList();

		foreach ($items as $item) {
			if ($item['city_id']) {
				$cache['city_to_county'][$item['city_id']] = $item['county_id'];
				$cache['city_to_state'][$item['city_id']] = $item['state_id'];
				$cache['city_to_country'][$item['city_id']] = $item['country_id'];
			}
			if ($item['county_id']) {
				$cache['county_to_state'][$item['county_id']] = $item['state_id'];
				// This used to write the county's country into 'city_to_country', keyed by COUNTY id.
				// Cities and counties are separate tables with separate auto-increments, so their ids
				// overlap: a lookup of city 42's country could return the country of county 42 instead,
				// silently and only for the ids that happened to collide. It now populates its own map.
				$cache['county_to_country'][$item['county_id']] = $item['country_id'];
			}

		}


		$query = "
		SELECT x.`list_id`, x.`product_id` 
		FROM `#__configbox_xref_list_product` AS x
		LEFT JOIN `#__configbox_lists` AS l ON l.id = x.list_id
		LEFT JOIN `#__configbox_products`  AS p ON p.id = x.product_id
		WHERE ".ConfigboxDraftVisibility::sqlVisible('product', 'p')." AND ".ConfigboxDraftVisibility::sqlVisible('product-list', 'l')."
		ORDER BY x.`ordering`";
		$db->setQuery($query);
		$items = $db->loadAssocList();
		foreach ($items as $item) {
			$cache['list_to_product'][$item['list_id']][$item['product_id']] = $item['product_id'];
			$cache['product_to_list'][$item['product_id']][$item['list_id']] = $item['list_id'];
		}

		$query = "
		SELECT q.id AS question_id, c.id AS page_id, c.product_id AS product_id
		FROM `#__configbox_questions` AS q
		LEFT JOIN `#__configbox_pages` AS c ON c.id = q.page_id
		LEFT JOIN `#__configbox_products` AS p ON p.id = c.product_id
		WHERE ".ConfigboxDraftVisibility::sqlVisible('question', 'q')." AND ".ConfigboxDraftVisibility::sqlVisible('page', 'c')." AND ".ConfigboxDraftVisibility::sqlVisible('product', 'p')."
		ORDER BY p.id, c.ordering, q.ordering";

		$db->setQuery($query);
		$items = $db->loadAssocList();

		foreach ($items as $item) {
			$cache['question_to_product'][$item['question_id']] = $item['product_id'];
			$cache['question_to_page'][$item['question_id']] = $item['page_id'];
			$cache['product_to_question'][$item['product_id']][$item['question_id']] = $item['question_id'];
			$cache['page_to_question'][$item['page_id']][$item['question_id']] = $item['question_id'];
		}

		$query = "
		SELECT c.id AS page_id, c.product_id AS product_id
		FROM `#__configbox_pages` AS c
		WHERE ".ConfigboxDraftVisibility::sqlVisible('page', 'c')."
		ORDER BY c.ordering";
		$db->setQuery($query);
		$items = $db->loadAssocList();
		foreach ($items as $item) {
			$cache['product_to_page'][$item['product_id']][$item['page_id']] = $item['page_id'];
			$cache['page_to_product'][$item['page_id']] = $item['product_id'];
		}

		$query = "
		SELECT answer.id AS answer_id, answer.question_id AS question_id, c.id AS page_id, c.product_id AS product_id
		FROM `#__configbox_answers` AS answer
		LEFT JOIN `#__configbox_questions` AS q ON q.id = answer.question_id
		LEFT JOIN `#__configbox_pages` AS c ON c.id = q.page_id
		LEFT JOIN `#__configbox_products` AS p ON p.id = c.product_id
		WHERE ".ConfigboxDraftVisibility::sqlVisible('answer', 'answer')." AND ".ConfigboxDraftVisibility::sqlVisible('question', 'q')." AND ".ConfigboxDraftVisibility::sqlVisible('page', 'c')." AND ".ConfigboxDraftVisibility::sqlVisible('product', 'p')."
		ORDER BY p.id, c.ordering, q.ordering, answer.ordering";

		$db->setQuery($query);
		$items = $db->loadAssocList();

		foreach ($items as $item) {
			$cache['answer_to_question'][$item['answer_id']] = $item['question_id'];
			$cache['question_to_answer'] [$item['question_id']] [$item['answer_id']] = $item['answer_id'];

			$cache['answer_to_product'][$item['answer_id']] = $item['product_id'];
			$cache['product_to_answer'][$item['product_id']][$item['answer_id']] = $item['answer_id'];

			$cache['answer_to_page'][$item['answer_id']] = $item['page_id'];
			$cache['page_to_answer'][$item['page_id']][$item['answer_id']] = $item['answer_id'];
		}

		// ConfigBox 4: the "element" entity was renamed to "question". The assignment-map keys are now
		// question_*; the old element_* keys are kept as aliases so existing customization code that reads
		// $assignments['product_to_element'] etc. keeps working. Deprecated — update custom code to the
		// question_* keys (see docs/customization/migration-to-cb4/). Aliases reference the same data.
		$legacyAssignmentKeyAliases = array(
			'question_to_product' => 'element_to_product',
			'product_to_question' => 'product_to_element',
			'question_to_page'    => 'element_to_page',
			'page_to_question'    => 'page_to_element',
			'answer_to_question'  => 'answer_to_element',
			'question_to_answer'  => 'element_to_answer',
		);
		foreach ($legacyAssignmentKeyAliases as $new => $old) {
			if (isset($cache[$new])) {
				$cache[$old] = $cache[$new];
			}
		}

		self::writeToCache('assignments', $cache);
		return $cache;

	}

	/**
	 * This method adds info to a product data object (like localized fields, prices, price module settings etc)
	 * to make it ready for easy use in templates
	 *
	 * @param ConfigboxRecordProduct|stdClass $product stdClass when it was read back from the
	 *                                                 file cache, which flattens records on write
	 */
	public static function augmentProduct(&$product) {

		if (!$product) {
			return;
		}

		// Run post-caching prop methods
		$model = KenedoModel::getModel('ConfigboxModelProducts');
		$props = $model->getProperties();
		foreach ($props as $prop) {
			$prop->appendDataForPostCaching($product);
		}

		$filenameDefault = CbSettings::getInstance()->get('defaultprodimage');

		if (KenedoPlatform::getName() == 'magento2') {

			$product->prod_image_href = null;
			$product->prod_image_path = null;
			$product->list_id = null;
			$product->priceLabel = '';
			$product->priceLabelRecurring = '';

		}
		else {

			// Overwrite product image with default product image if there is none
			if (!$product->prod_image && $filenameDefault) {
				$product->prod_image_href = KenedoPlatform::p()->getUrlDataStore().'/public/default_images/'.$filenameDefault;
				$product->prod_image_path = KenedoPlatform::p()->getDirDataStore().'/public/default_images/'.$filenameDefault;
			}

			$product->list_id = NULL;

			if (KenedoPlatform::getName() != 'magento2') {
				// product_list_ids defaults to array() (see ConfigboxProductData) but is not populated on
				// every read path, so it can arrive as null here. Guard the count() - on PHP 8 count(null)
				// is a fatal TypeError, which was taking down the whole product/configurator page.
				if (!empty($product->product_list_ids)) {
					$product->list_id = $product->product_list_ids[0];
				}
			}



			// Set the price label (mind the camel case notation)
			$product->priceLabel = ($product->pricelabel) ? $product->pricelabel : KText::_('Price');
			$product->priceLabelRecurring = ($product->pricelabel_recurring) ? $product->pricelabel_recurring : KText::_('Recurring Price');

		}


		// Deal with tax rates and prices - START
		$product->taxRate = ConfigboxPrices::getProductTaxRate($product->id);
		$product->taxRateRecurring = ConfigboxPrices::getProductTaxRateRecurring($product->id);

		$product->basePriceNet = ConfigboxPrices::getProductPrice($product->id,true,true);
		$product->basePriceGross = ConfigboxPrices::getProductPrice($product->id,false,true);
		$product->basePriceTax = $product->basePriceGross - $product->basePriceNet;

		if (KenedoPlatform::getName() == 'magento2') {
			$product->basePriceRecurringNet = 0;
			$product->basePriceRecurringGross = 0;
			$product->basePriceRecurringTax = 0;
		}
		else {
			$product->basePriceRecurringNet = ConfigboxPrices::getProductPriceRecurring($product->id,true,true);
			$product->basePriceRecurringGross = ConfigboxPrices::getProductPriceRecurring($product->id,false,true);
			$product->basePriceRecurringTax = $product->basePriceRecurringGross - $product->basePriceRecurringNet;
		}


		$product->priceNet = ConfigboxPrices::getProductPrice($product->id,true,false);
		$product->priceGross = ConfigboxPrices::getProductPrice($product->id,false,false);
		$product->priceTax = $product->priceGross - $product->priceNet;

		if (KenedoPlatform::getName() == 'magento2') {
			$product->priceRecurringNet = 0;
			$product->priceRecurringGross = 0;
			$product->priceRecurringTax = 0;
		}
		else {
			$product->priceRecurringNet = ConfigboxPrices::getProductPriceRecurring($product->id,true,false);
			$product->priceRecurringGross = ConfigboxPrices::getProductPriceRecurring($product->id,false,false);
			$product->priceRecurringTax = $product->priceRecurringGross - $product->priceRecurringNet;
		}


		// These two are always in the current tax mode and the selected currency
		$product->price = ConfigboxPrices::getProductPrice($product->id, ConfigboxPrices::showNetPrices(), false);
		$product->priceRecurring = ConfigboxPrices::getProductPriceRecurring($product->id, ConfigboxPrices::showNetPrices(), false);


		$product->wasPriceNet = ConfigboxPrices::getProductWasPrice($product->id,true,false);
		$product->wasPriceGross = ConfigboxPrices::getProductWasPrice($product->id,false,false);
		$product->wasPriceTax = $product->wasPriceGross - $product->wasPriceNet;

		$product->wasPriceRecurringNet = ConfigboxPrices::getProductWasPriceRecurring($product->id,true,false);
		$product->wasPriceRecurringGross = ConfigboxPrices::getProductWasPriceRecurring($product->id,false,false);
		$product->wasPriceRecurringTax = $product->wasPriceRecurringGross - $product->wasPriceRecurringNet;

		// These two are always in the current tax mode and the selected currency
		$product->wasPrice = ConfigboxPrices::getProductWasPrice($product->id, ConfigboxPrices::showNetPrices(), false);
		$product->wasPriceRecurring = ConfigboxPrices::getProductWasPriceRecurring($product->id, ConfigboxPrices::showNetPrices(), false);

		// Unset price variables that could be misleading in templates
		unset($product->baseprice);
		unset($product->baseprice_recurring);

		// Deal with taxRate and prices - END


		if (KenedoPlatform::getName() == 'magento2') {
			$product->custom_price_text = '';
			$product->custom_price_text_recurring = '';
			$product->showReviews = false;
		}
		else {
			// Set the custom price text for the regular price
			if ($product->custom_price_text) {
				$matches = array();
				$regEx = '/\[(.*?)\]/';
				preg_match_all($regEx, $product->custom_price_text, $matches);
				if (isset($matches[1][0])) {
					$search = $matches[0][0];
					$price = (float)$matches[1][0] * ConfigboxCurrencyHelper::getCurrency()->multiplicator;
					$price = $price + ($price / 100 * $product->taxRate);
					$output = cbprice($price);
					$product->custom_price_text = str_replace($search,$output,$product->custom_price_text);
				}

				// Replace the %s with the product price
				$product->custom_price_text = sprintf($product->custom_price_text, cbprice($product->price));

			}

			// Set the custom price text for the recurring price
			if ($product->custom_price_text_recurring) {
				$matches = array();
				$regEx = '/\[(.*?)\]/';
				preg_match_all($regEx, $product->custom_price_text_recurring, $matches);
				if (isset($matches[1][0])) {
					$search = $matches[0][0];
					$price = (float)$matches[1][0] * ConfigboxCurrencyHelper::getCurrency()->multiplicator;
					$price = $price + ($price / 100 * $product->taxRate);
					$output = cbprice($price);
					$product->custom_price_text_recurring = str_replace($search,$output,$product->custom_price_text_recurring);
				}

				// Replace the %s with the product price
				$product->custom_price_text = sprintf($product->custom_price_text, cbprice($product->priceRecurring));
			}

			// Determine if reviews shall be shown
			$product->showReviews = ( $product->enable_reviews == 1 or ( $product->enable_reviews == 2 and CbSettings::getInstance()->get('enable_reviews_products') == 1) );

		}


		// Determine the first page id (mainly used for the 'configure product' link),
		$pages = ConfigboxAssignmentsHelper::getProductPageIds($product->id);

		$product->isConfigurable = (count($pages)) ? true : false;
		$product->firstPageId = (count($pages)) ? array_shift($pages) : NULL;

		if (KenedoPlatform::getName() == 'magento2') {

			// Deal with price module settings - START
			$ps = array (
				'pm_show_regular_first' 			=> 0,
				'pm_show_delivery_options' 			=> 0,
				'pm_show_payment_options'			=> 0,
				'pm_show_net_in_b2c' 				=> $product->pm_show_net_in_b2c,
				'pm_regular_show_prices' 			=> $product->pm_regular_show_prices,
				'pm_regular_show_categories' 		=> $product->pm_regular_show_categories,
				'pm_regular_show_questions' 			=> $product->pm_regular_show_questions,
				'pm_regular_show_questionprices' 	=> $product->pm_regular_show_questionprices,
				'pm_regular_expand_categories' 		=> $product->pm_regular_expand_categories,
				'pm_regular_show_taxes'				=> $product->pm_regular_show_taxes,
				'pm_recurring_show_overview'		=> 0,
				'pm_recurring_show_prices' 			=> 0,
				'pm_recurring_show_categories' 		=> 0,
				'pm_recurring_show_questions' 		=> 0,
				'pm_recurring_show_questionprices' 	=> 0,
				'pm_recurring_expand_categories' 	=> 0,
				'pm_recurring_show_taxes'			=> 0,
			);

		}
		else {

			// Deal with price module settings - START
			$ps = array (
				'pm_show_regular_first' 			=> $product->pm_show_regular_first,
				'pm_show_delivery_options' 			=> $product->pm_show_delivery_options,
				'pm_show_payment_options'			=> $product->pm_show_payment_options,
				'pm_show_net_in_b2c' 				=> $product->pm_show_net_in_b2c,
				'pm_regular_show_prices' 			=> $product->pm_regular_show_prices,
				'pm_regular_show_categories' 		=> $product->pm_regular_show_categories,
				'pm_regular_show_questions' 			=> $product->pm_regular_show_questions,
				'pm_regular_show_questionprices' 	=> $product->pm_regular_show_questionprices,
				'pm_regular_expand_categories' 		=> $product->pm_regular_expand_categories,
				'pm_regular_show_taxes'				=> $product->pm_regular_show_taxes,
				'pm_recurring_show_overview'		=> $product->pm_recurring_show_overview,
				'pm_recurring_show_prices' 			=> $product->pm_recurring_show_prices,
				'pm_recurring_show_categories' 		=> $product->pm_recurring_show_categories,
				'pm_recurring_show_questions' 		=> $product->pm_recurring_show_questions,
				'pm_recurring_show_questionprices' 	=> $product->pm_recurring_show_questionprices,
				'pm_recurring_expand_categories' 	=> $product->pm_recurring_expand_categories,
				'pm_recurring_show_taxes'			=> $product->pm_recurring_show_taxes,
			);

		}



		foreach ($ps as $key=>&$value) {
			if (($value == 2 && $key != 'pm_regular_expand_categories' && $key != 'pm_recurring_expand_categories') or ($value == 3 && $key == 'pm_regular_expand_categories')) {
				$product->$key = constant('CONFIGBOX_'.strtoupper($key));
			}

			if (($value == 2 && $key != 'pm_regular_expand_categories' && $key != 'pm_recurring_expand_categories') or ($value == 3 && $key == 'pm_recurring_expand_categories')) {
				$product->$key = constant('CONFIGBOX_'.strtoupper($key));
			}

		}

		// Deal with price module settings - END

	}


	/**
	 * @param int $productId
	 * @return ConfigboxProductData
	 * @throws Exception
	 */
	public static function getProduct($productId) {

		if (!isset(self::$cache['products'][$productId])) {

			$product = self::getFromCache('products.'.$productId);

			if ($product === NULL) {
				$model = KenedoModel::getModel('ConfigboxModelProducts');
				$product = ConfigboxDraftVisibility::present('product', $model->getRecord($productId));
				self::writeToCache('products.'.$productId, $product);
			}

			self::augmentProduct($product);

			self::$cache['products'][$productId] = $product;

		}

		return self::$cache['products'][$productId];

	}

	/**
	 * Returns product data of one product (if $productId was supplied) or all products (with no $productId)
	 * @param int $productId
	 * @return ConfigboxProductData|ConfigboxProductData[] $productData Object with product data or array of objects all products
	 * @deprecated Load individual product data using getProduct() instead
	 */
	public static function &getProductData($productId = NULL) {

		if ($productId) {
			$product = self::getProduct($productId);
			return $product;
		}

		if (!isset( self::$cache['products'] )) {
			// Get from cache
			self::$cache['products'] = self::getFromCache('products');

			// If NULL in cache
			if (self::$cache['products'] == NULL) {
				self::$cache['products'] = self::writeProductDataCache();
			}

			// Augment with data that shouldn't be cached
			foreach (self::$cache['products'] as $product) {
				self::augmentProduct($product);
			}

		}

		if ($productId) {
			return self::$cache['products'][$productId];
		}
		else {
			return self::$cache['products'];
		}

	}

	/**
	 * @return object[] Kenedo records of products
	 * @throws Exception
	 */
	protected static function writeProductDataCache() {

		$model = KenedoModel::getModel('ConfigboxModelProducts');

		// Prepare filters for getting published elements only
		$filters = ConfigboxDraftVisibility::isOn() ? array() : array(
			'products.published'=>1,
		);
		$records = ConfigboxDraftVisibility::filterVisible('product', $model->getRecords($filters));
		$data = array();

		// Use product ids as array keys
		foreach ($records as $record) {
			$data[$record->id] = $record;
		}

		// Write the cache entry
		self::writeToCache('products', $data);

		return $data;
	}

	public static function getProductDetailPanes($productId) {

		if (empty(self::$cache['productDetailPanes'][$productId])) {

			$model = KenedoModel::getModel('ConfigboxModelProductDetailPanes');

			$filters = array(
				'productdetailpanes.product_id' => $productId,
			);

			$ordering = array(
				'propertyName'=>'productdetailpanes.ordering',
				'direction'=>'ASC',
			);

			$records = $model->getRecords($filters, array(), $ordering);

			foreach ($records as $record) {
				// LEGACY (remove in CB 4)
				$record->usesHeadingIcon = !empty($record->heading_icon_filename);
				$record->headingIconSrc = ($record->usesHeadingIcon) ? $record->heading_icon_filename_href : '';
			}

			self::$cache['productDetailPanes'][$productId] = $records;

		}

		return self::$cache['productDetailPanes'][$productId];

	}

	/**
	 * @param int $productId
	 * @return object[] KenedoModel records for questions
	 * @throws Exception
	 */
	protected static function writeElementDataCache($productId) {

		$model = KenedoModel::getModel('ConfigboxModelQuestions');

		// Prepare filters for getting published elements only
		$filters = array(
			'products.id'=>$productId,
			'products.published'=>1,
			'pages.published'=>1,
			'questions.published'=>1,
		);

		// The builder's drafts are not published: read all, keep what the assignments name below
		$isWithDrafts = ConfigboxDraftVisibility::isOn();

		if ($isWithDrafts) {
			$filters = array('products.id'=>$productId);
		}

		$ordering = array(
			array(
				'propertyName' => 'pages.ordering',
				'direction' => 'ASC',
			),
			array(
				'propertyName' => 'questions.ordering',
				'direction' => 'ASC',
			),
		);

		$records = $model->getRecords($filters, array(), $ordering);

		if ($isWithDrafts) {
			$visibleIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);
			$records = array_filter(ConfigboxDraftVisibility::filterVisible('question', $records), function($record) use ($visibleIds) {
				return isset($visibleIds[(int) $record->id]);
			});
		}

		$data = array();
		// Group them by product and put element ids in array keys
		foreach ($records as $record) {
			$data[$record->id] = $record;
		}

		self::writeToCache('elements.product_'.$productId, $data);

		return $data;

	}

	/**
	 * @param $id int
	 * @return object|NULL
	 * @throws Exception
	 * @depecated Use getQuestionData()
	 */
	public static function getElementData($id) {
		return self::getQuestionData($id);
	}

	/**
	 * @param int $questionId
	 * @return object|NULL
	 * @throws Exception
	 */
	public static function getQuestionData($questionId) {


		// Canonical key, not the legacy 'element_to_product' alias this method used to read.
		if (!(ConfigboxAssignmentsHelper::getProductIdForQuestion($questionId) !== null)) {
			return NULL;
		}

		$productId = ConfigboxAssignmentsHelper::getProductIdForQuestion($questionId);

		if (!$productId) {
			return NULL;
		}

		if (!isset( self::$cache['elements'][$productId][$questionId] )) {
			self::getElementsForProduct($productId);
		}

		return self::$cache['elements'][$productId][$questionId];

	}

	/**
	 * @param int $productId
	 * @return object[]
	 * @throws Exception
	 */
	public static function getElementsForProduct($productId) {

		if (!isset(self::$cache['elements'][$productId])) {

			// Get from cache
			self::$cache['elements'][$productId] = self::getFromCache('elements.product_'.$productId);

			// If NULL in cache
			if (self::$cache['elements'][$productId] === NULL) {
				self::$cache['elements'][$productId] = self::writeElementDataCache($productId);
			}

			// Run the post-caching append methods of each prop
			$model = KenedoModel::getModel('ConfigboxModelQuestions');
			$props = $model->getProperties();

			foreach (self::$cache['elements'][$productId] as $element) {

				foreach ($props as $prop) {
					$prop->appendDataForPostCaching($element);
				}

			}

		}

		return self::$cache['elements'][$productId];

	}

	public static function &getAnswerData($answerId) {

		$productId = ConfigboxAssignmentsHelper::getProductIdForAnswer($answerId);

		if (!isset( self::$cache['answers'][$productId][$answerId] )) {
			self::getAnswersForProduct($productId);
		}

		if (isset(self::$cache['answers'][$productId][$answerId])) {
			return self::$cache['answers'][$productId][$answerId];
		}
		else {
			$null = null;
			return $null;
		}

	}

	public static function &getAnswersForProduct($productId) {

		if (!isset( self::$cache['answers'][$productId])) {

			// Get from cache
			self::$cache['answers'][$productId] = self::getFromCache('answers.product_'.$productId);

			if (self::$cache['answers'][$productId] === NULL) {
				self::$cache['answers'][$productId] = self::writeAnswerDataCache($productId);
			}

			// Run post-caching appends from the answers model props (title/description
			// translations, image hrefs, etc. - all resolved by the answer's own id)
			$answerModel = KenedoModel::getModel('ConfigboxModelAnswers');
			$answerProps = $answerModel->getProperties();

			foreach (self::$cache['answers'][$productId] as $id=>$answer) {
				foreach ($answerProps as $prop) {
					$prop->appendDataForPostCaching($answer);
				}
				unset($prop);
			}

		}

		return self::$cache['answers'][$productId];

	}

	/**
	 * @param int $productId
	 * @return object[] Answer data (Kenedo records from the answers table)
	 * @throws Exception
	 */
	protected static function writeAnswerDataCache($productId) {

		// Prepare filters for getting answer data
		$filters = array(
			'products.id'=>$productId,
			'pages.published'=>1,
			'questions.published'=>1,
		);

		// The builder's drafts are not published: read all, keep the answers of questions it sees below
		$isWithDrafts = ConfigboxDraftVisibility::isOn();

		if ($isWithDrafts) {
			$filters = array('products.id'=>$productId);
		}

		// And ordering
		$ordering = array(
			'propertyName'	=> 'ordering',
			'direction'		=> 'ASC',
		);

		// Get the product's answers (all fields now live on the single answers table)
		$model = KenedoModel::getModel('ConfigboxModelAnswers');
		$records = $model->getRecords($filters, array(), $ordering);

		// Key-sort the answers by ID
		$answerData = array();
		foreach ($records as $record) {
			if ($isWithDrafts && ConfigboxAssignmentsHelper::getProductIdForQuestion($record->question_id) === null) {
				continue;
			}
			$answerData[$record->id] = ConfigboxDraftVisibility::present('answer', $record);
		}
		unset($records, $record);

		self::writeToCache('answers.product_'.$productId, $answerData);
		return $answerData;

	}

	public static function &getPricingForProduct($productId) {

		if (!isset( self::$cache['pricing'][$productId])) {

			// Get from cache
			self::$cache['pricing'][$productId] = self::getFromCache('pricing.product_'.$productId);

			// If empty, write the cache items and fetch them
			if (self::$cache['pricing'][$productId] === NULL) {
				self::$cache['pricing'][$productId] = self::writePricingCache($productId);
			}

		}

		return self::$cache['pricing'][$productId];

	}

	/**
	 * Populates the cache
	 * @param int $productId
	 * @return array
	 * @see ConfigboxPrices
	 */
	protected static function writePricingCache($productId) {

		KLog::start('populatePriceCache');

		$db = KenedoPlatform::getDb();

		$query = "
			SELECT 	answer.question_id AS question_id, answer.id AS answer_id,
					answer.calcmodel AS answer_calcmodel, answer.calcmodel_recurring AS answer_calcmodel_recurring,
					answer.calcmodel_weight AS answer_calcmodel_weight, answer.price_calculated, answer.price_recurring_calculated,
					answer.price_calculation_overrides, answer.price_recurring_calculation_overrides,
					answer.price AS answer_price, answer.price_recurring AS answer_price_recurring, answer.weight AS answer_weight,
					answer.price_overrides AS answer_price_overrides, answer.price_recurring_overrides AS answer_price_recurring_overrides,
					answer.was_price AS answer_was_price, answer.was_price_recurring AS answer_was_price_recurring

			FROM `#__configbox_answers` AS answer
			LEFT JOIN `#__configbox_questions` AS q ON q.id = answer.question_id
			LEFT JOIN `#__configbox_pages` AS p ON p.id = q.page_id

			WHERE p.product_id = ".intval($productId);


		$db->setQuery($query);
		$items = $db->loadAssocList();

		$cache = array();

		foreach ($items as &$item) {

			// price_calculated and price_recurring_calculated each say which set of price fields applies
			// (ConfigboxModelAnswers::getPropertyDefinitions): the calculation, or the static amount. The
			// other set stays out of the cache, so a value the answer form hides never prices anything.
			// Weight and the reference prices stand outside the switches.
			if (!empty($item['price_calculated'])) {

				$data = json_decode($item['price_calculation_overrides'], true);
				if (!empty($data)) {
					$cache['priceCalculationOverridesByAnswer'][$item['answer_id']] = $data;
				}

				if ($item['answer_calcmodel']) {
					$cache['calcModelByAnswer'][$item['answer_id']]['calcmodel'] = (int)$item['answer_calcmodel'];
					$cache['calcModelByAnswer'][$item['answer_id']]['regardingQuestion'] = (int)$item['question_id'];
				}

			}
			else {

				if ($item['answer_price'] != 0) {
					$cache['priceByAnswer'][$item['answer_id']] = (float)$item['answer_price'];
				}

				$data = json_decode($item['answer_price_overrides'], true);
				if (!empty($data)) {
					$cache['priceOverridesByAnswer'][$item['answer_id']] = $data;
				}

			}

			if (!empty($item['price_recurring_calculated'])) {

				$data = json_decode($item['price_recurring_calculation_overrides'], true);
				if (!empty($data)) {
					$cache['priceRecurringCalculationOverridesByAnswer'][$item['answer_id']] = $data;
				}

				if ($item['answer_calcmodel_recurring']) {
					$cache['calcModelRecurringByAnswer'][$item['answer_id']]['calcmodelRecurring'] = (int)$item['answer_calcmodel_recurring'];
					$cache['calcModelRecurringByAnswer'][$item['answer_id']]['regardingQuestion'] = (int)$item['question_id'];
				}

			}
			else {

				if ($item['answer_price_recurring'] != 0) {
					$cache['priceRecurringByAnswer'][$item['answer_id']] = (float)$item['answer_price_recurring'];
				}

				$data = json_decode($item['answer_price_recurring_overrides'], true);
				if (!empty($data)) {
					$cache['priceRecurringOverridesByAnswer'][$item['answer_id']] = $data;
				}

			}

			if ($item['answer_calcmodel_weight']) {
				$cache['calcModelWeightByAnswer'][$item['answer_id']]['calcmodelWeight'] = (int)$item['answer_calcmodel_weight'];
				$cache['calcModelWeightByAnswer'][$item['answer_id']]['regardingQuestion'] = (int)$item['question_id'];
			}

			if ($item['answer_weight'] != 0) {
				$cache['weightByAnswer'][$item['answer_id']] = (float)$item['answer_weight'];
			}

			if ($item['answer_was_price'] != 0) {
				$cache['wasPriceByAnswer'][$item['answer_id']] = (float)$item['answer_was_price'];
			}

			if ($item['answer_was_price_recurring'] != 0) {
				$cache['wasPriceRecurringByAnswer'][$item['answer_id']] = (float)$item['answer_was_price_recurring'];
			}

		}

		$query = "
		SELECT
			q.id AS question_id, q.calcmodel, q.calcmodel_recurring, q.calcmodel_weight,
			p.id AS product_id,
			p.taxclass_id, p.taxclass_recurring_id,
			p.baseprice AS product_price, p.baseprice_recurring AS product_price_recurring

		FROM `#__configbox_questions` AS q
		LEFT JOIN `#__configbox_pages` AS c ON c.id =  q.page_id
		LEFT JOIN `#__configbox_products` AS p ON p.id = c.product_id
		WHERE p.id = ".intval($productId);
		$db->setQuery($query);
		$mixInQuestions = $db->loadAssocList();

		foreach ($mixInQuestions as $item) {
			if ($item['calcmodel']) {
				$cache['calcModelByQuestion'][$item['question_id']] = (int)$item['calcmodel'];
			}
			if ($item['calcmodel_recurring']) {
				$cache['calcModelRecurringByQuestion'][$item['question_id']] = (int)$item['calcmodel_recurring'];
			}
			if ($item['calcmodel_weight']) {
				$cache['calcModelWeightByQuestion'][$item['question_id']] = (int)$item['calcmodel_weight'];
			}
			if ($item['calcmodel_weight']) {
				$cache['calcModelWeightByQuestion'][$item['question_id']] = (int)$item['calcmodel_weight'];
			}
			$cache['taxClassIdByQuestion'][$item['question_id']] = $item['taxclass_id'];
			$cache['taxClassIdByQuestionRecurring'][$item['question_id']] = $item['taxclass_recurring_id'];

		}

		$query = "
		SELECT 
		p.id AS product_id, 
		p.baseprice AS product_price, 
		p.baseprice_recurring AS product_price_recurring,
		p.was_price AS product_was_price, 
		p.was_price_recurring AS product_was_price_recurring, 
		p.taxclass_id, 
		p.taxclass_recurring_id,
		p.baseprice_overrides,
		p.baseprice_recurring_overrides
		
		FROM `#__configbox_products` AS p
		WHERE p.id = ".intval($productId);

		$db->setQuery($query);
		$mixInProducts = (array)$db->loadAssocList();

		foreach ($mixInProducts as $item) {
			$cache['taxClassIdByProduct'][$item['product_id']] = $item['taxclass_id'];
			$cache['taxClassIdByProductRecurring'][$item['product_id']] = $item['taxclass_recurring_id'];
			$cache['priceByProduct'][$item['product_id']] = (float)$item['product_price'];
			$cache['priceRecurringByProduct'][$item['product_id']] = (float)$item['product_price_recurring'];
			$cache['wasPriceByProduct'][$item['product_id']] = (float)$item['product_was_price'];
			$cache['wasPriceRecurringByProduct'][$item['product_id']] = (float)$item['product_was_price_recurring'];
			// Coerced to an array HERE, at the boundary, because json_decode() answers NULL for anything
			// that is not valid JSON - and `baseprice_overrides` is NOT NULL with no default, so a row
			// written by anything other than the groupPrice property (a raw INSERT in a fixture helper,
			// an import, a migration) holds '' rather than '[]'. Every consumer then did count(NULL),
			// which is a TypeError on PHP 8 - and one raised from a RENDER path, where the component
			// catches Exception and so never sees an Error at all. The product list simply 500ed with
			// nothing in the ConfigBox log to say why.
			$cache['priceOverridesByProduct'][$item['product_id']] = (array) json_decode($item['baseprice_overrides'], true);
			$cache['priceRecurringOverridesByProduct'][$item['product_id']] = (array) json_decode($item['baseprice_recurring_overrides'], true);
		}

		// ConfigBox 4 element->question rename: the pricing-cache keys are now *ByQuestion / regardingQuestion.
		// Keep the old *ByElement / regardingElement keys as aliases so existing customization code keeps
		// working. Deprecated — see docs/customization/migration-to-cb4/. The regardingElement alias is added
		// per-answer inside the calcModel*ByAnswer sub-arrays.
		$legacyPricingKeyAliases = array(
			'calcModelByQuestion'          => 'calcModelByElement',
			'calcModelRecurringByQuestion' => 'calcModelRecurringByElement',
			'calcModelWeightByQuestion'    => 'calcModelWeightByElement',
			'taxClassIdByQuestion'         => 'taxClassIdByElement',
			'taxClassIdByQuestionRecurring'=> 'taxClassIdByElementRecurring',
		);
		foreach ($legacyPricingKeyAliases as $new => $old) {
			if (isset($cache[$new])) {
				$cache[$old] = $cache[$new];
			}
		}
		foreach (array('calcModelByAnswer', 'calcModelRecurringByAnswer', 'calcModelWeightByAnswer') as $bucket) {
			if (!empty($cache[$bucket])) {
				foreach ($cache[$bucket] as $answerId => $sub) {
					if (isset($sub['regardingQuestion'])) {
						$cache[$bucket][$answerId]['regardingElement'] = $sub['regardingQuestion'];
					}
				}
			}
		}

		ConfigboxCacheHelper::writeToCache('pricing.product_'.$productId, $cache);

		KLog::stop('populatePriceCache');

		return $cache;

	}

	public static function getGroupData($groupId) {

		if (!isset( self::$cache['groups'][$groupId])) {

			// Get from cache
			self::$cache['groups'] = self::getFromCache('groups');

			// If empty, write the cache items and fetch them
			if (self::$cache['groups'] === NULL) {
				self::$cache['groups'] = self::writeGroupCache();
			}

			if (!empty(self::$cache['groups'])) {

				// Run the post-caching append methods of each prop
				$model = KenedoModel::getModel('ConfigboxModelCustomerGroups');
				$props = $model->getProperties();

				foreach (self::$cache['groups'] as $data) {

					foreach ($props as $prop) {
						$prop->appendDataForPostCaching($data);
					}

				}

			}

		}

		// A group id with nothing behind it - an empty one from a user with no group, or one deleted
		// since - is a legitimate question with the answer "none". Indexing blind answered NULL and
		// raised "Undefined array key" on the way, so the caller got the right value and a warning.
		return isset(self::$cache['groups'][$groupId]) ? self::$cache['groups'][$groupId] : null;

	}

	/**
	 * @return object[] Kenedo records with group data
	 * @throws Exception
	 */
	protected static function writeGroupCache() {

		$model = KenedoModel::getModel('ConfigboxModelCustomerGroups');

		$records = $model->getRecords();

		$data = array();
		foreach ($records as $record) {
			$data[$record->id] = $record;
		}

		self::writeToCache('groups', $data);

		return $data;

	}

	/**
	 * IDs of countries marked as VAT free (mind just those MARKED VAT free in the country data, EU VAT rules
	 * aren't considered)
	 * @return int[]
	 */
	public static function getCountryIdsVatFree() {

		if (!isset( self::$cache['countryIdsVatFree'])) {

			// Get from cache
			self::$cache['countryIdsVatFree'] = self::getFromCache('countryIdsVatFree');

			if (self::$cache['countryIdsVatFree'] === null) {

				$db = KenedoPlatform::getDb();
				$query = "SELECT `id` FROM `#__configbox_countries` WHERE `vat_free` = '1'";
				$db->setQuery($query);
				$ids = $db->loadResultList();

				self::writeToCache('countryIdsVatFree', $ids);
				self::$cache['countryIdsVatFree'] = $ids;

			}

		}

		return self::$cache['countryIdsVatFree'];

	}

	/**
	 * IDs of countries that are within the EU VAT area
	 * @return int[]
	 */
	public static function getCountryIdsEuVatArea() {

		if (!isset( self::$cache['countryIdsEuVatArea'])) {

			// Get from cache
			self::$cache['countryIdsEuVatArea'] = self::getFromCache('countryIdsEuVatArea');

			if (self::$cache['countryIdsEuVatArea'] === null) {

				$db = KenedoPlatform::getDb();
				$query = "SELECT `id` FROM `#__configbox_countries` WHERE `in_eu_vat_area` = '1'";
				$db->setQuery($query);
				$ids = $db->loadResultList();

				self::writeToCache('countryIdsEuVatArea', $ids);
				self::$cache['countryIdsEuVatArea'] = $ids;

			}

		}

		return self::$cache['countryIdsEuVatArea'];

	}

	public static function &getTaxRates() {

		if (empty(self::$cache['taxrates'])) {

			// Get from cache
			self::$cache['taxrates'] = self::getFromCache('taxrates');

			// If empty, write the cache items and fetch them
			if (self::$cache['taxrates'] === NULL) {
				self::$cache['taxrates'] = self::writeTaxRateCache();
			}

		}

		return self::$cache['taxrates'];
	}

	/**
	 * The tax rates of every tax class, the place's own ones nested below (country, state, county, city).
	 *
	 * A place is in here only when it has a rate of its own: a NULL `tax_rate` is a place without one
	 * (the field was left empty, or only a tax code was entered) and the broader place's rate applies.
	 * A 0 is a rate like any other.
	 *
	 * @return array
	 * @throws Exception
	 */
	protected static function writeTaxRateCache() {

		$db = KenedoPlatform::getDb();

		$query = "SELECT * FROM `#__configbox_tax_classes`";
		$db->setQuery($query);
		$taxClasses = $db->loadAssocList();

		$taxRates = array();

		// Until migration 3.8.330 is through, an empty field and an entered 0 look the same: a 0 below the
		// country then still means "no rate", as it did when it was stored.
		$zeroOnlyForCountries = ConfigboxUpdateHelper::taxRatesTellEmptyFromZero() ? "" : " AND rates.`tax_rate` != 0";

		// The second tax of a place's rate and the taxes' names (ConfigboxTaxRates, 3.8.404)
		$taxExtras = ConfigboxUpdateHelper::tableFieldExists('#__configbox_tax_class_rates', 'tax2_rate') ? ", rates.`tax_name`, rates.`tax2_name`, rates.`tax2_rate`, rates.`tax2_compound`" : "";
		$withExtras = function (array $entry, array $row) {
			foreach (array('tax_name', 'tax2_name', 'tax2_rate', 'tax2_compound') as $key) {
				if (array_key_exists($key, $row)) {
					$entry[$key] = $row[$key];
				}
			}
			return $entry;
		};

		// Add default tax rate for each tax class
		foreach ($taxClasses as $taxClass) {
			$taxRates[$taxClass['id']]['tax_rate'] = $taxClass['default_tax_rate'];
			// A second tax and the taxes' names (ConfigboxTaxRates, 3.8.404), the EU rate category (3.8.405)
			foreach (array('tax_name', 'tax2_name', 'tax2_rate', 'tax2_compound', 'eu_rate_category') as $key) {
				if (array_key_exists($key, $taxClass)) {
					$taxRates[$taxClass['id']][$key] = $taxClass[$key];
				}
			}
		}

		// Mix in country overrides
		$query = "
		SELECT `tax_class_id`, `tax_rate`, `country_id`".str_replace('rates.', '', $taxExtras)."
		FROM `#__configbox_tax_class_rates` 
		WHERE `country_id` IS NOT NULL AND `tax_rate` IS NOT NULL";
		$db->setQuery($query);
		$countryOverrides = $db->loadAssocList();

		foreach ($countryOverrides as $ovr) {
			$taxClassId = $ovr['tax_class_id'];
			// intval makes sure that NULL values become 0, strval makes sure that 0 becomes '0' so that things get grouped, not appended
			$countryId = strval(intval($ovr['country_id']));
			$taxRates[$taxClassId]['country_override'][$countryId] = $withExtras(isset($taxRates[$taxClassId]['country_override'][$countryId]) ? $taxRates[$taxClassId]['country_override'][$countryId] : array(), $ovr);
			$taxRates[$taxClassId]['country_override'][$countryId]['tax_rate'] = $ovr['tax_rate'];
		}

		// Mix in state overrides
		$query = "
		SELECT rates.`tax_class_id`, rates.`tax_rate`, states.`country_id`, rates.`state_id`".$taxExtras."
		FROM `#__configbox_tax_class_rates` AS rates
		LEFT JOIN `#__configbox_states` AS states ON states.id = rates.state_id
		WHERE rates.`state_id` IS NOT NULL AND rates.`tax_rate` IS NOT NULL".$zeroOnlyForCountries;
		$db->setQuery($query);
		$stateOverrides = $db->loadAssocList();

		foreach ($stateOverrides as $ovr) {
			$taxClassId = $ovr['tax_class_id'];
			// intval makes sure that NULL values become 0, strval makes sure that 0 becomes '0' so that things get grouped, not appended
			$countryId = strval(intval($ovr['country_id']));
			$stateId = strval(intval($ovr['state_id']));
			$taxRates[$taxClassId]['country_override'][$countryId]['state_override'][$stateId] = $withExtras(isset($taxRates[$taxClassId]['country_override'][$countryId]['state_override'][$stateId]) ? $taxRates[$taxClassId]['country_override'][$countryId]['state_override'][$stateId] : array(), $ovr);
			$taxRates[$taxClassId]['country_override'][$countryId]['state_override'][$stateId]['tax_rate'] = $ovr['tax_rate'];
		}

		// Mix in county overrides
		$query = "
		SELECT rates.`tax_class_id`, rates.`tax_rate`, states.`country_id`, states.id AS `state_id`, rates.`county_id`".$taxExtras."
		FROM `#__configbox_tax_class_rates` AS rates
		LEFT JOIN `#__configbox_counties` AS counties ON counties.id = rates.county_id
		LEFT JOIN `#__configbox_states` AS states ON states.id = counties.state_id
		WHERE rates.`county_id` IS NOT NULL AND rates.`tax_rate` IS NOT NULL".$zeroOnlyForCountries;
		$db->setQuery($query);
		$countyOverrides = $db->loadAssocList();

		foreach ($countyOverrides as $ovr) {
			$taxClassId = $ovr['tax_class_id'];
			// intval makes sure that NULL values become 0, strval makes sure that 0 becomes '0' so that things get grouped, not appended
			$countryId = strval(intval($ovr['country_id']));
			$stateId = strval(intval($ovr['state_id']));
			$countyId = strval(intval($ovr['county_id']));
			$taxRates[$taxClassId]['country_override'][$countryId]['state_override'][$stateId]['county_tax_rate'][$countyId] = $withExtras(isset($taxRates[$taxClassId]['country_override'][$countryId]['state_override'][$stateId]['county_tax_rate'][$countyId]) ? $taxRates[$taxClassId]['country_override'][$countryId]['state_override'][$stateId]['county_tax_rate'][$countyId] : array(), $ovr);
			$taxRates[$taxClassId]['country_override'][$countryId]['state_override'][$stateId]['county_tax_rate'][$countyId]['tax_rate'] = $ovr['tax_rate'];
		}

		// Mix in city overrides
		$query = "
		SELECT rates.`tax_class_id`, rates.`tax_rate`, states.`country_id`, states.id AS `state_id`, counties.id AS `county_id`, rates.`city_id`".$taxExtras."
		FROM `#__configbox_tax_class_rates` AS rates
		LEFT JOIN `#__configbox_cities` AS cities ON cities.id = rates.city_id
		LEFT JOIN `#__configbox_counties` AS counties ON counties.id = cities.county_id
		LEFT JOIN `#__configbox_states` AS states ON states.id = counties.state_id
		WHERE rates.`city_id` IS NOT NULL AND rates.`tax_rate` IS NOT NULL".$zeroOnlyForCountries;
		$db->setQuery($query);
		$cityOverrides = $db->loadAssocList();

		foreach ($cityOverrides as $ovr) {
			$taxClassId = intval($ovr['tax_class_id']);
			// intval makes sure that NULL values become 0, strval makes sure that 0 becomes '0' so that things get grouped, not appended
			$countryId = strval(intval($ovr['country_id']));
			$stateId = strval(intval($ovr['state_id']));
			$countyId = strval(intval($ovr['county_id']));
			$cityId = strval(intval($ovr['city_id']));
			$taxRates[$taxClassId]['country_override'][$countryId]['state_override'][$stateId]['county_tax_rate'][$countyId]['city_tax_rate'][$cityId] = $withExtras(isset($taxRates[$taxClassId]['country_override'][$countryId]['state_override'][$stateId]['county_tax_rate'][$countyId]['city_tax_rate'][$cityId]) ? $taxRates[$taxClassId]['country_override'][$countryId]['state_override'][$stateId]['county_tax_rate'][$countyId]['city_tax_rate'][$cityId] : array(), $ovr);
			$taxRates[$taxClassId]['country_override'][$countryId]['state_override'][$stateId]['county_tax_rate'][$countyId]['city_tax_rate'][$cityId]['tax_rate'] = $ovr['tax_rate'];
		}

		self::writeToCache('taxrates', $taxRates);
		return $taxRates;

	}

	/**
	 * @return ConfigboxCurrencyData[]
	 */
	public static function &getCurrencies() {

		// On Magento 2 we don't look into CB's currency list: the store's currencies are Magento's. The list
		// holds the store's base currency only. The one the visitor is looking at comes from
		// getMagentoCurrentCurrency() (ConfigboxCurrencyHelper::getCurrency()); it is not a currency
		// anything is stored in.
		if (KenedoPlatform::getName() == 'magento2') {

			if (empty(self::$cache['currencies'])) {
				$store = \Magento\Framework\App\ObjectManager::getInstance()->get('Magento\Store\Model\StoreManagerInterface')->getStore();
				self::$cache['currencies'] = array(1 => self::makeMagentoCurrency($store->getBaseCurrencyCode(), 1));
			}

			return self::$cache['currencies'];

		}


		// Now for non Magento platforms. Try from memo cache first..
		if (empty(self::$cache['currencies'])) {

			// ..if empty get from persistent cache..
			self::$cache['currencies'] = self::getFromCache('currencies');

			// ..is that cache is empty too, get to populate it
			if (self::$cache['currencies'] === null) {

				$db = KenedoPlatform::getDb();
				$query = "SELECT * FROM `#__configbox_currencies` WHERE `published` = '1'";
				$db->setQuery($query);
				$currencies = $db->loadObjectList('id');
				self::$cache['currencies'] = $currencies;
				self::writeToCache('currencies', $currencies);

			}

			// We add the translated title in the current language
			foreach (self::$cache['currencies'] as $currency) {
				$currency->title = ConfigboxCacheHelper::getTranslation('#__configbox_strings', 6, $currency->id);
			}

		}

		return self::$cache['currencies'];

	}

	/**
	 * Magento 2: the currency the visitor is looking at, with Magento's rate from the base currency. Its id
	 * is the base currency's - quotes and orders are kept in base currency there, so anything that
	 * stores "the current currency" by id stores the base one.
	 *
	 * @return ConfigboxCurrencyData
	 */
	public static function getMagentoCurrentCurrency() {

		$objectManager = \Magento\Framework\App\ObjectManager::getInstance();
		$store = $objectManager->get('Magento\Store\Model\StoreManagerInterface')->getStore();

		$baseCode = $store->getBaseCurrencyCode();
		$code = $store->getCurrentCurrencyCode();
		$rates = $objectManager->get('Magento\Directory\Model\Currency')->getCurrencyRates($baseCode, array($code));

		return self::makeMagentoCurrency($code, !empty($rates[$code]) ? $rates[$code] : 1);
	}

	/**
	 * @param string $code ISO 4217
	 * @param float  $rate From the store's base currency
	 * @return ConfigboxCurrencyData
	 */
	protected static function makeMagentoCurrency($code, $rate) {

		$locale = \Magento\Framework\App\ObjectManager::getInstance()->get('Magento\Framework\Locale\ResolverInterface')->getLocale();
		// A ResourceBundle: can be read like an array, but isset() on it is a fatal error.
		$names = (new \Magento\Framework\Locale\Bundle\CurrencyBundle())->get($locale)['Currencies'];
		$name = $names ? $names[$code] : null;

		$currency = new stdClass();
		$currency->id = 1;
		$currency->default = 1;
		$currency->base = 1;
		$currency->title = $name ? $name[1] : $code;
		$currency->code = $code;
		$currency->multiplicator = $rate;
		$currency->symbol = $name ? $name[0] : $code;
		$currency->published = 1;
		$currency->ordering = 1;

		return $currency;
	}

	/**
	 * @return object[]
	 * @throws Exception in case reading from DB or caching goes wrong
	 */
	public static function getCustomConnectors() {

		self::$cache['connectors'] = self::getFromCache('connectors');

		if (self::$cache['connectors'] === NULL) {

			if (ConfigboxUpdateHelper::tableExists('#__configbox_connectors')) {

				$db = KenedoPlatform::getDb();
				$query = "SELECT * FROM `#__configbox_connectors` WHERE `published` = '1' ORDER BY `ordering`";
				$db->setQuery($query);

				self::$cache['connectors'] = $db->loadObjectList();

				self::writeToCache('connectors', self::$cache['connectors']);

			}

		}

		return self::$cache['connectors'];

	}

	/**
	 * Memoizes result of hasApcu()
	 * @see hasApcu()
	 * @var null|bool
	 */
	protected static $memohasApcu = NULL;

	/**
	 * Checks if APCu is installed and enabled
	 * @return bool
	 */
	protected static function hasApcu() {

		if (self::$memohasApcu === NULL) {

			$loadedAndEnabled = extension_loaded('apcu') && ini_get('apc.enabled') == true;

			// In case we run via CLI, make sure apc.enable_cli is on
			if (in_array(php_sapi_name(), array('cli', 'cli-server'))) {
				$cliAndCliEnabled = (ini_get('apc.enable_cli') == 1);
				self::$memohasApcu = ($loadedAndEnabled && $cliAndCliEnabled);
			}
			else {
				self::$memohasApcu = $loadedAndEnabled;
			}

		}

		return self::$memohasApcu;

	}

	/**
	 * Purges the cache (incl. invalidating caches in OPcache and APC/APCu)
	 * @return bool true on success
	 * @throws Exception if anything goes wrong
	 */
	public static function purgeCache() {

		// Bump the cache generation FIRST: it renames the APCu key namespace via a file all
		// processes share, which is the only way a CLI clear can invalidate the web workers'
		// APCu (a separate memory space). Everything below is same-process cleanup on top.
		$oldPrefix = self::getKeyPrefix();
		$bumped = self::bumpCacheGeneration();

		// A purge is a forget plus a generation bump: whatever THIS process is holding goes too, or
		// the caller that just cleared the cache carries on reading its own stale copies.
		self::forgetProcessCache();

		if (self::hasApcu()) {
			// Actively drop this process's entries under the OLD prefix (frees memory right away;
			// entries under the old generation would otherwise linger until evicted).
			$cacheIterator = new APCUIterator('/^'.preg_quote($oldPrefix, '/').'\./');
			$response = apcu_delete($cacheIterator);
			self::$cache = NULL;
			return ($response !== false) && $bumped;
		}

		// Drop any stuff from the memo cache
		self::$cache = NULL;

		$cacheDir = KenedoPlatform::p()->getDirCache().'/configbox';

		// Make sure we get the real deal in the next step
		clearstatcache(true, $cacheDir);

		// If the cache dir is gone already, we're done
		if (is_dir($cacheDir) == false) {
			return $bumped;
		}

		// Throw one if we can't edit the cache dir
		if (is_writable($cacheDir) == false) {
			$msg = 'Cannot delete ConfigBox cache directory. This is critical. Please make the directory "'.$cacheDir.'" writable.';
			KLog::log($msg, 'error');
			throw new Exception($msg);
		}

		// Deal with OP cache extensions
		$hasApc = function_exists('apc_delete_file');
		$hasOpcache = function_exists('opcache_invalidate');
		$cacheFiles = array();

		// We invalidate any cached files in the cache dir
		if ($hasOpcache || $hasApc) {

			$cacheFiles = KenedoFileHelper::getFiles($cacheDir, '.', true, true);

			foreach ($cacheFiles as $file) {

				if ($hasOpcache) {
					opcache_invalidate($file, true);
				}
				if ($hasApc) {
					apc_delete_file($file);
				}

			}

		}

		// We rename the cache dir and delete afterwards to minimize risk race conditions. First we find a name for the trash dir
		do {
			$cacheTrashDir = $cacheDir.'_'.str_pad(rand(0, 99999), 5, 0);
		}
		while(is_dir($cacheTrashDir));

		// Now we rename
		if (rename($cacheDir, $cacheTrashDir) === false) {

			// Losing the race is not an error. The is_dir() guard above is separated from this rename by
			// the whole opcache-invalidation loop, which WALKS the directory — a wide window in which
			// another process (a second request, the CLI, a test worker) can clear the same tree. If the
			// directory is gone now, the outcome this function exists to produce has been produced.
			//
			// Throwing here aborted whatever write triggered the clear — an MCP create, an admin save —
			// with a message about cache folders that said nothing about the caller's actual request,
			// and it did so intermittently, which is the worst way to learn about a race.
			clearstatcache(true, $cacheDir);

			if (is_dir($cacheDir) === false) {
				return $bumped;
			}

			KLog::log('Could not rename cache folder prior deletion. Make sure that folder '.dirname($cacheDir).' is writable', 'error');
			throw new Exception('Could not move cache folder prior deletion. See ConfigBox error log.');
		}

		// Now we invalidate paths yet again in case of any race conditions
		if ($hasOpcache || $hasApc) {

			foreach ($cacheFiles as $file) {

				if ($hasOpcache) {
					opcache_invalidate($file, true);
				}
				if ($hasApc) {
					apc_delete_file($file);
				}

			}

		}

		// Finally we get to delete the cache dir
		$success = KenedoFileHelper::deleteFolder($cacheTrashDir);

		// If we can't delete the trashed cache dir, log as error, but let it go through
		if ($success === false) {
			KLog::log('Could not delete trashed cache folder. Location: '.$cacheTrashDir, 'error');
		}

		return $bumped;

	}

	/**
	 * Data as var_export() can round-trip it: every object flattened to stdClass, recursively.
	 *
	 * var_export() writes stdClass as `(object) array(...)` but any OTHER class as a
	 * `::__set_state()` call - fatal on include for classes that do not implement it, which the
	 * generated record classes deliberately never will (they hold shape, not behaviour). Since
	 * getRecord()/getRecords() hydrate into those classes, records can sit anywhere in a cache
	 * payload. File-cache readers always received stdClass from this cache; they still do. (The
	 * APCu path serializes instead, which round-trips any class, so it stays as it is.)
	 *
	 * @param mixed $data
	 * @return mixed
	 */
	protected static function toExportableData($data) {

		if (is_object($data)) {
			$copy = new stdClass();
			foreach (get_object_vars($data) as $key => $value) {
				$copy->$key = self::toExportableData($value);
			}
			return $copy;
		}

		if (is_array($data)) {
			foreach ($data as $key => $value) {
				$data[$key] = self::toExportableData($value);
			}
			return $data;
		}

		return $data;

	}

	/**
	 * Stands for this site's scheme, host and port in cached data. The cache is one for every address the
	 * site answers on (a domain per language, www and without, a staging copy of the database, a CDN
	 * host), but the data in it holds whole addresses - a product's picture is
	 * https://<host>/.../product_images/... - and the request that filled the cache decided which host.
	 * Stored with this placeholder instead, each request gets the addresses of its own host.
	 */
	const URL_ORIGIN_PLACEHOLDER = '{cbx-url-origin}';

	/**
	 * This request's origin, as the site's addresses start: scheme://host[:port], from
	 * KenedoPlatform::p()->getUrlBase(). '' when there is none (a console run without a site address).
	 *
	 * @return string
	 */
	public static function getUrlOrigin() {

		$parts = parse_url((string) KenedoPlatform::p()->getUrlBase());

		if (empty($parts['scheme']) || empty($parts['host'])) {
			return '';
		}

		return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

	}

	/**
	 * serialize() of the data, with this request's origin at the start of any string replaced by
	 * URL_ORIGIN_PLACEHOLDER. Works on a copy: the caller's data keeps its addresses. Data without the
	 * origin in it costs one strpos().
	 *
	 * @param mixed $data
	 * @return string
	 */
	protected static function serializePortable($data) {

		$serialized = serialize($data);
		$origin = self::getUrlOrigin();

		if ($origin === '' || strpos($serialized, $origin) === false) {
			return $serialized;
		}

		$copy = unserialize($serialized);
		self::replaceUrlOrigin($copy, $origin, self::URL_ORIGIN_PLACEHOLDER);

		return serialize($copy);

	}

	/**
	 * Replaces $from with $to at the start of every string in the data (arrays and the public properties
	 * of objects, at any depth), in place. Only a string that begins with $from followed by '/', ':' or
	 * nothing is changed - a host that merely starts the same (example.com in example.community) is not.
	 *
	 * @param mixed  $data
	 * @param string $from
	 * @param string $to
	 * @param int    $depth
	 */
	protected static function replaceUrlOrigin(&$data, $from, $to, $depth = 0) {

		if ($from === '' || $depth > 64) {
			return;
		}

		if (is_string($data)) {
			if (strpos($data, $from) === 0) {
				$next = substr($data, strlen($from), 1);
				if ($next === '' || $next === false || $next === '/' || $next === ':') {
					$data = $to.substr($data, strlen($from));
				}
			}
			return;
		}

		if (is_array($data)) {
			foreach ($data as &$value) {
				self::replaceUrlOrigin($value, $from, $to, $depth + 1);
			}
			unset($value);
			return;
		}

		if (is_object($data)) {
			foreach (get_object_vars($data) as $name => $value) {
				if (is_string($value) || is_array($value) || is_object($value)) {
					self::replaceUrlOrigin($value, $from, $to, $depth + 1);
					$data->$name = $value;
				}
			}
		}

	}

	/**
	 * @param string $key Cache key, anything unique to the data you're storing
	 * @param mixed $data Only serializable data please
	 * @param bool   $durable In the file cache even where APCu is on: for small entries that are dear to compute and
	 *                        many, one per product (the starting configuration's price). APCu empties itself whole when
	 *                        it runs full, and a catalogue whose products' data outgrow it would compute them again on
	 *                        every request (G05 of the journeys: a list of a thousand products took 13 s). purgeCache()
	 *                        empties the file cache as it does APCu. Read and remove such an entry with $durable too.
	 * @return bool
	 */
	public static function writeToCache($key, &$data, $durable = false) {

		$key = self::getVisibleKey($key);

		if (!$durable && self::hasApcu()) {

			$prefix = self::getKeyPrefix();
			$wholeKey = $prefix.'.'.$key;

			// With slam_defense on, there's a chance that nothing gets written
			// so we delete the item before-hand
			apcu_delete($wholeKey);

			$serialized = self::serializePortable($data);

			$success = apcu_store($wholeKey, $serialized);

			// An apcu_store() failure here is an EXPECTED, self-healing condition: with APCu slam-defense on
			// (see the apcu_delete above), a concurrent write can legitimately drop this store — the value is
			// simply recomputed and re-cached on the next request, with no functional impact. So this is a
			// 'debug'-level note (gated off unless debug mode is on), NOT a production 'warning', and it does
			// not dump the whole (potentially large) cache payload via var_export.
			if ($success === false) {
				KLog::log('APCu cache write skipped (slam-defense race) for key "'.$key.'". Value will be recomputed next request.', 'debug');
			}

			return true;

		}

		$key = str_replace('.', '/', $key);

		$cacheDir = KenedoPlatform::p()->getDirCache().'/configbox';
		$filename = $cacheDir.'/'.$key.'.cache';
		$dirName = dirname($filename);

		// Clear the stat cache for the DIRECTORY as well as the file. clearCache() does not empty this
		// tree, it RENAMES the whole `configbox` cache dir away and deletes it — so the directory
		// vanishes atomically underneath workers that are still running. php-fpm workers are
		// long-lived and PHP memoises stat results per process, so a worker that saw the directory
		// before the clear goes on believing it exists, skips the mkdir below, and then
		// file_put_contents() fails on a directory that is no longer there.
		//
		// The symptom is an intermittent "Could not write cache data to file cache" that reads like a
		// permissions problem and is not one: the stat was simply stale. Clearing the file's entry
		// alone — which is what this did — never helped, because the decision is made on the directory.
		clearstatcache(true, $dirName);
		clearstatcache(true, $filename);

		// The second is_dir() is NOT redundant: with recursive mkdir, a concurrent creator wins the
		// race and this call returns false even though the directory now exists, which is success as
		// far as we are concerned. Only a genuine failure to end up with a directory is an error, and
		// it is worth reporting here rather than as a confusing write failure two lines down.
		if (!is_dir($dirName) && !mkdir($dirName, 0777, true) && !is_dir($dirName)) {
			KLog::log('Could not create cache directory "'.$dirName.'". Check that '.dirname($cacheDir).' is writable.', 'error');
			throw new Exception('Could not create the file cache directory. See CB error log file.', 500);
		}

		// Portable addresses (see serializePortable()): the file says so, and getFromCache() puts the
		// reading request's origin back in.
		$portable = unserialize(self::serializePortable($data));
		$content = "<?php\ndefined('CB_VALID_ENTRY') or die();\n\$var = ".var_export(self::toExportableData($portable),true).";\n\$cbxPortableUrls = true;";

		// WRITE SOMEWHERE ELSE, THEN RENAME. These files are PHP source and the reader `include()`s
		// them, so a reader that arrives mid-write does not get stale data - it gets a PARSE ERROR on
		// a truncated file. `var_export` of a large array is mostly nested parentheses, so whatever
		// byte the read lands on, the message is "Unclosed '(' on line N" with N wherever the file
		// happened to stop. That is what it looked like in practice: MCP answer creation failing with
		// "Unclosed '(' on line 418", then 425 on the next run, from code that had nothing to do with
		// parsing anything - and intermittently, because it needs two processes to overlap.
		//
		// rename() within one directory is atomic on POSIX: a reader sees either the whole old file or
		// the whole new one, never a half. The temp name carries the pid and a uniqid so two writers
		// racing on the same key cannot truncate each other's temp file either.
		$tempFile = $filename.'.'.getmypid().'.'.uniqid('', true).'.tmp';
		$response = @file_put_contents($tempFile, $content);

		if ($response !== false && @rename($tempFile, $filename) === false) {
			// The rename is what publishes the file; a temp file left behind would otherwise sit in the
			// cache dir forever, since nothing else knows its name.
			@unlink($tempFile);
			$response = false;
		}

		if ($response === false) {

			// One retry, because the likely cause is a LOST RACE rather than a broken installation.
			// clearCache() does not empty this tree, it renames the whole `configbox` directory away and
			// deletes it — so the directory can exist when we check above and be gone microseconds later,
			// while we are building $content. No amount of stat-cache clearing closes that window; the
			// check and the write are simply not atomic.
			//
			// Recreating and writing again costs nothing and turns an intermittent hard failure into a
			// non-event. Without it, a cache clear anywhere in the system could abort an unrelated
			// request — an admin save, an MCP create — with a message about the file cache that told the
			// caller nothing about what they had actually asked for.
			clearstatcache(true, $dirName);

			if (!is_dir($dirName)) {
				mkdir($dirName, 0777, true);
			}

			$tempFile = $filename.'.'.getmypid().'.'.uniqid('', true).'.tmp';
			$response = @file_put_contents($tempFile, $content);

			if ($response !== false && @rename($tempFile, $filename) === false) {
				@unlink($tempFile);
				$response = false;
			}
		}

		if ($response === false) {
			KLog::log('Error writing to file cache. Filename was "'.$filename.'".', 'error');
			throw new Exception('Could not write cache data to file cache. See CB error log file.', 500);
		}

		return true;

	}

	/**
	 * Tells if data for key is in cache
	 * @param string $key Unique key for what you want from the cache
	 * @return bool
	 * @param bool   $durable As given to writeToCache()
	 */
	public static function isInCache($key, $durable = false) {

		$key = self::getVisibleKey($key);

		if (!$durable && self::hasApcu()) {
			$prefix = self::getKeyPrefix();
			$wholeKey = $prefix.'.'.$key;
			return apcu_exists($wholeKey);
		}

		$key = str_replace('.', '/', $key);

		$filename = KenedoPlatform::p()->getDirCache().'/configbox/'.$key.'.cache';

		clearstatcache(true, $filename);

		return is_file($filename);

	}

	/**
	 * Removes one entry from the persistent cache this process uses (APCu, or the file cache).
	 *
	 * @param string $key As given to writeToCache()
	 * @return void
	 * @param bool   $durable As given to writeToCache()
	 */
	public static function deleteFromCache($key, $durable = false) {

		$key = self::getVisibleKey($key);

		if (!$durable && self::hasApcu()) {
			apcu_delete(self::getKeyPrefix().'.'.$key);
			return;
		}

		$filename = KenedoPlatform::p()->getDirCache().'/configbox/'.str_replace('.', '/', $key).'.cache';

		clearstatcache(true, $filename);

		if (is_file($filename)) {
			if (function_exists('opcache_invalidate')) {
				opcache_invalidate($filename, true);
			}
			@unlink($filename);
		}

	}

	/**
	 * @param string $key Unique key for what you want from the cache
	 * @return mixed|null NULL
	 * @param bool   $durable As given to writeToCache()
	 */
	public static function &getFromCache($key, $durable = false) {

		$key = self::getVisibleKey($key);

		if (!$durable && self::hasApcu()) {

			$prefix = self::getKeyPrefix();
			$wholeKey = $prefix.'.'.$key;

			$var = apcu_fetch($wholeKey, $success);
			if ($success == false) {
				$var = NULL;
			}
			else {
				$hasPlaceholder = (strpos($var, self::URL_ORIGIN_PLACEHOLDER) !== false);
				$var = unserialize($var);
				if ($hasPlaceholder) {
					self::replaceUrlOrigin($var, self::URL_ORIGIN_PLACEHOLDER, self::getUrlOrigin());
				}
			}

			return $var;

		}

		$key = str_replace('.', '/', $key);

		$cacheDir = KenedoPlatform::p()->getDirCache().'/configbox';

		$filename = $cacheDir.'/'.$key.'.cache';

		clearstatcache(true, $filename);

		if (is_file($filename)) {
			$cbxPortableUrls = false;
			include($filename);
			if ($cbxPortableUrls && isset($var)) {
				self::replaceUrlOrigin($var, self::URL_ORIGIN_PLACEHOLDER, self::getUrlOrigin());
			}
			/** @noinspection PhpUndefinedVariableInspection */
			return $var;
		}
		else {
			$var = NULL;
			return $var;
		}

	}

}