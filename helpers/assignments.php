<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Who belongs to whom: the catalog's id-to-id relations, one purpose-named method each.
 *
 * This replaces reaching into ConfigboxCacheHelper::getAssignments(), which answers every relational
 * question by materialising the WHOLE catalog as 24 nested arrays in one cache entry. That worked
 * while stores were small and stopped being reasonable as they grew:
 *
 *   answers   cache file   include (min)   memory
 *   ------------------------------------------------
 *   64            24 KB        0.23 ms      2 MB     <- a dev install; the reason nobody noticed
 *   5,000        930 KB        8.9  ms     12 MB
 *   20,000         4 MB       35    ms     44 MB
 *   60,000        12 MB      119    ms    120 MB
 *
 * Every request touching ANY relation paid that, in every php-fpm worker, to answer questions like
 * "which product owns question 4711" — a single indexed row. And because it is one cache entry,
 * editing one answer invalidated all of it, geography included.
 *
 * WHAT THIS DOES INSTEAD — SLICE LOADING
 * --------------------------------------
 * Almost every request works on ONE product. So the unit of loading here is one relation of one
 * product, not the catalog: asking anything about a question loads that product's whole
 * question<->page<->product map in a single query, in BOTH directions. The next few hundred lookups
 * for sibling questions are then free.
 *
 * That is what keeps this from trading 35 ms of parsing for 200 round trips. A price calculation
 * walking 200 answers issues one query, not 200 — and, unlike the blob, its cost is set by the size
 * of the product rather than the size of the catalog.
 *
 * CACHING: DELIBERATELY NONE BEYOND THIS REQUEST, AND SELF-INVALIDATING WITHIN IT
 * -------------------------------------------------------------------------------
 * No file cache, no APCu. These are single indexed lookups against real foreign keys, and the cache
 * machinery cost more than it saved: a write to it goes through ConfigboxCacheHelper::clearCache(),
 * which renames the entire cache tree away and deletes it. Nothing here needs invalidating, because
 * nothing here outlives the request.
 *
 * The memo distinguishes "not asked yet" from "asked, and the answer is nothing" via
 * array_key_exists — an orphaned question genuinely has no product, and isset() on a NULL would
 * re-query it forever.
 *
 * Within the request it drops itself: KenedoModel's store(), delete(), copy(), publish() and
 * storeOrdering() call forgetForTable() with the table they wrote, so a caller that changes the
 * catalog and then asks about it gets the catalog it just changed. Raw SQL is the exception and has
 * to call forget() for itself.
 *
 * COVERAGE: EVERY RELATION THE BLOB HAD
 * -------------------------------------
 * All 24 of getAssignments()' maps have a method here, including the twelve that no core code reads
 * (both calculation maps, the city/county/state geography, shippingmethod_to_zone, zone_to_country
 * and three of the answer maps). They are here for CUSTOMIZATION CODE, which is the only caller left
 * for those and needs somewhere to move to.
 *
 * Two shapes deliberately differ from the legacy maps, and both are noted on the method:
 *
 *   - getZoneIdForShippingMethod() returns a scalar. `zone_id` is one column on one row; the legacy
 *     map wrapped it in an array purely because it was built by inverting the zone map.
 *   - getCountryIdForCounty() exists at all. The blob had no county->country map and wrote county ids
 *     into `city_to_country`, where they collided with city ids of the same number. That has been
 *     corrected at the source too — getAssignments() now fills its own `county_to_country`.
 *
 * @see ConfigboxCacheHelper::getAssignments()  the legacy whole-catalog form, kept for customizations
 */
class ConfigboxAssignmentsHelper {

	/**
	 * Per-request memo. Keys are relation names, values are id => result maps.
	 *
	 * Read with array_key_exists, never isset: a legitimately empty answer is stored as NULL or an
	 * empty array, and isset() would treat both as "not loaded".
	 *
	 * @var array<string, array>
	 */
	protected static $memo = array();

	/** Products whose question slice has been loaded, so it is loaded once and not per question. */
	protected static $loadedQuestionSlices = array();

	/** Products whose answer slice has been loaded. */
	protected static $loadedAnswerSlices = array();

	/**
	 * Forgets everything read so far.
	 *
	 * Called for you when a KenedoModel writes one of the tables below, and at the boundary between
	 * logical requests in a long-running process. Calling it by hand is only needed after changing one
	 * of those tables with raw SQL.
	 *
	 * @return void
	 */
	public static function forget() {
		self::$memo = array();
		self::$loadedQuestionSlices = array();
		self::$loadedAnswerSlices = array();
	}

	/**
	 * The tables every relation here is derived from.
	 *
	 * Kept in THIS file, next to the queries that read them, because that is the only place the list
	 * can be checked against reality. A list of "models that affect assignments" kept somewhere else
	 * is the kind that goes quietly stale when a relation is added — and a stale entry here means a
	 * lookup that keeps answering with data the caller has already changed.
	 *
	 * @return string[]
	 */
	public static function getSourceTables() {
		return array(
			'#__configbox_products',
			'#__configbox_pages',
			'#__configbox_questions',
			'#__configbox_answers',
			'#__configbox_calculations',
			'#__configbox_lists',
			'#__configbox_xref_list_product',
			'#__configbox_xref_country_zone',
			'#__configbox_shipping_methods',
			'#__configbox_zones',
			'#__configbox_countries',
			'#__configbox_states',
			'#__configbox_counties',
			'#__configbox_cities',
		);
	}

	/**
	 * Drops the memo if the named table feeds any relation here; does nothing otherwise.
	 *
	 * ALL of it, not the relations that obviously touch that table. The relations interlock through
	 * the published chain — a page's published flag decides which questions belong to its product, and
	 * a product's decides whether any of them do — so "which slices did this write invalidate" is a
	 * question with a guess for an answer. Dropping everything is a handful of re-queries in the worst
	 * case and cannot be subtly wrong, which is the right trade for a cache that only lives as long as
	 * one request anyway.
	 *
	 * Storing an unrelated record (a payment method, a customer) costs one in_array() and nothing else.
	 *
	 * @param string $tableName as the model reports it, e.g. '#__configbox_questions'
	 * @return void
	 */
	public static function forgetForTable($tableName) {

		if (in_array((string) $tableName, self::getSourceTables(), true)) {
			self::forget();
		}

	}

	// ---------------------------------------------------------------- questions, pages, products

	/**
	 * The product a question belongs to, or NULL when the question is gone or orphaned.
	 *
	 * @param int $questionId
	 * @return int|null
	 */
	public static function getProductIdForQuestion($questionId) {
		self::loadQuestionSliceForQuestion((int) $questionId);
		return self::remembered('question_to_product', (int) $questionId);
	}

	/**
	 * The configurator page a question sits on, or NULL.
	 *
	 * @param int $questionId
	 * @return int|null
	 */
	public static function getPageIdForQuestion($questionId) {
		self::loadQuestionSliceForQuestion((int) $questionId);
		return self::remembered('question_to_page', (int) $questionId);
	}

	/**
	 * Every question of a product, as id => id.
	 *
	 * Keyed by id rather than a plain list on purpose: that is the shape getAssignments() returned, so
	 * `isset($ids[$questionId])` and `array_keys()` at the call sites keep meaning what they meant.
	 *
	 * @param int $productId
	 * @return int[] id => id, empty when the product has none
	 */
	public static function getProductQuestionIds($productId) {
		self::loadQuestionSlice((int) $productId);
		$all = self::remembered('product_to_question', (int) $productId);
		return ($all === null) ? array() : $all;
	}

	/**
	 * Every question on a page, as id => id.
	 *
	 * @param int $pageId
	 * @return int[] id => id
	 */
	public static function getPageQuestionIds($pageId) {

		$pageId = (int) $pageId;
		$productId = self::getProductIdForPage($pageId);

		// Same rule as getQuestionAnswerIds(): an unpublished page has no questions. The slice load
		// additionally drops pages whose product is unpublished, which is what the legacy map did.
		if ($productId === null) {
			self::$memo['page_to_question'][$pageId] = array();
			return array();
		}

		self::loadQuestionSlice($productId);

		if (!self::isRemembered('page_to_question', $pageId)) {
			self::$memo['page_to_question'][$pageId] = array();
		}

		return self::$memo['page_to_question'][$pageId];

	}

	/**
	 * The product a page belongs to, or NULL.
	 *
	 * @param int $pageId
	 * @return int|null
	 */
	public static function getProductIdForPage($pageId) {

		$pageId = (int) $pageId;

		if (!self::isRemembered('page_to_product', $pageId)) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `product_id` FROM `#__configbox_pages` AS p WHERE p.`id` = ".$pageId." AND ".ConfigboxDraftVisibility::sqlVisible('page', 'p'));
			$productId = $db->loadResult();
			self::$memo['page_to_product'][$pageId] = ($productId === null || $productId === '') ? null : (int) $productId;
		}

		return self::$memo['page_to_product'][$pageId];

	}

	/**
	 * Every page of a product, as id => id, in configurator order.
	 *
	 * @param int $productId
	 * @return int[] id => id
	 */
	public static function getProductPageIds($productId) {

		$productId = (int) $productId;

		if (!self::isRemembered('product_to_page', $productId)) {

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id` FROM `#__configbox_pages` AS p WHERE p.`product_id` = ".$productId." AND ".ConfigboxDraftVisibility::sqlVisible('page', 'p')." ORDER BY p.`ordering` ASC");

			$ids = array();

			foreach ((array) $db->loadResultList() as $id) {
				$ids[(int) $id] = (int) $id;
				// Free, and it is the very next thing anyone asks.
				self::$memo['page_to_product'][(int) $id] = $productId;
			}

			self::$memo['product_to_page'][$productId] = $ids;

		}

		return self::$memo['product_to_page'][$productId];

	}

	// ------------------------------------------------------------------------------- answers

	/**
	 * The product an answer belongs to, or NULL.
	 *
	 * @param int $answerId
	 * @return int|null
	 */
	public static function getProductIdForAnswer($answerId) {
		self::loadAnswerSliceForAnswer((int) $answerId);
		return self::remembered('answer_to_product', (int) $answerId);
	}

	/**
	 * The question an answer belongs to, or NULL.
	 *
	 * @param int $answerId
	 * @return int|null
	 */
	public static function getQuestionIdForAnswer($answerId) {
		self::loadAnswerSliceForAnswer((int) $answerId);
		return self::remembered('answer_to_question', (int) $answerId);
	}

	/**
	 * Every answer of a question, as id => id, in display order.
	 *
	 * @param int $questionId
	 * @return int[] id => id
	 */
	public static function getQuestionAnswerIds($questionId) {

		$questionId = (int) $questionId;
		$productId = self::getProductIdForQuestion($questionId);

		// An unpublished question — or one under an unpublished page or product — has NO answers here,
		// rather than "its published answers". That is what the legacy map meant, because its query
		// required the whole chain to be published, and callers use this to decide what to show and
		// price. Answering with the answers of a hidden question would put them back on the page.
		if ($productId === null) {
			self::$memo['question_to_answer'][$questionId] = array();
			return array();
		}

		self::loadAnswerSlice($productId);

		// A published question that simply has no published answers: record the empty result so it is
		// not looked for again.
		if (!self::isRemembered('question_to_answer', $questionId)) {
			self::$memo['question_to_answer'][$questionId] = array();
		}

		return self::$memo['question_to_answer'][$questionId];

	}

	/**
	 * Every answer of a product, as id => id.
	 *
	 * @param int $productId
	 * @return int[] id => id
	 */
	public static function getProductAnswerIds($productId) {

		$productId = (int) $productId;
		self::loadAnswerSlice($productId);

		return self::isRemembered('product_to_answer', $productId) ? self::$memo['product_to_answer'][$productId] : array();

	}

	/**
	 * The configurator page an answer sits on, or NULL.
	 *
	 * @param int $answerId
	 * @return int|null
	 */
	public static function getPageIdForAnswer($answerId) {
		self::loadAnswerSliceForAnswer((int) $answerId);
		return self::remembered('answer_to_page', (int) $answerId);
	}

	/**
	 * Every answer on a page, as id => id.
	 *
	 * @param int $pageId
	 * @return int[] id => id
	 */
	public static function getPageAnswerIds($pageId) {

		$pageId = (int) $pageId;
		$productId = self::getProductIdForPage($pageId);

		// Same published-chain rule as getPageQuestionIds().
		if ($productId === null) {
			self::$memo['page_to_answer'][$pageId] = array();
			return array();
		}

		self::loadAnswerSlice($productId);

		if (!self::isRemembered('page_to_answer', $pageId)) {
			self::$memo['page_to_answer'][$pageId] = array();
		}

		return self::$memo['page_to_answer'][$pageId];

	}

	// --------------------------------------------------------------------------- calculations

	/**
	 * Every calculation belonging to a product, as id => id.
	 *
	 * @param int $productId
	 * @return int[] id => id
	 */
	public static function getProductCalculationIds($productId) {

		$productId = (int) $productId;

		if (!self::isRemembered('product_to_calculation', $productId)) {

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id` FROM `#__configbox_calculations` WHERE `product_id` = ".$productId);

			$ids = array();

			foreach ((array) $db->loadResultList() as $id) {
				$ids[(int) $id] = (int) $id;
				self::$memo['calculation_to_product'][(int) $id] = $productId;
			}

			self::$memo['product_to_calculation'][$productId] = $ids;

		}

		return self::$memo['product_to_calculation'][$productId];

	}

	/**
	 * The product a calculation belongs to, or NULL when it is unassigned.
	 *
	 * NULL is a normal answer here, not an error: product_id on a calculation is a NULLABLE foreign
	 * key, and an unassigned calculation is a supported state.
	 *
	 * @param int $calculationId
	 * @return int|null
	 */
	public static function getProductIdForCalculation($calculationId) {

		$calculationId = (int) $calculationId;

		if (!self::isRemembered('calculation_to_product', $calculationId)) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `product_id` FROM `#__configbox_calculations` WHERE `id` = ".$calculationId);
			$productId = $db->loadResult();
			self::$memo['calculation_to_product'][$calculationId] = ($productId === null || $productId === '') ? null : (int) $productId;
		}

		return self::$memo['calculation_to_product'][$calculationId];

	}

	// ------------------------------------------------------------------------ lists and zones

	/**
	 * Every product in a product list, as id => id.
	 *
	 * @param int $listId
	 * @return int[] id => id
	 */
	public static function getListProductIds($listId) {

		$listId = (int) $listId;

		if (!self::isRemembered('list_to_product', $listId)) {
			// PUBLISHED products of a PUBLISHED list, in the list's own order — all three are part of
			// what this relation means, not incidental. A plain xref read would quietly include
			// unpublished products.
			self::$memo['list_to_product'][$listId] = self::idList("
			SELECT x.`product_id`
			FROM `#__configbox_xref_list_product` AS x
			INNER JOIN `#__configbox_lists` AS l ON l.`id` = x.`list_id`
			INNER JOIN `#__configbox_products` AS p ON p.`id` = x.`product_id`
			WHERE x.`list_id` = ".$listId." AND ".ConfigboxDraftVisibility::sqlVisible('product', 'p')." AND ".ConfigboxDraftVisibility::sqlVisible('product-list', 'l').ConfigboxBuilderWorkingCopy::sqlNotReplaced('p')."
			ORDER BY x.`ordering` ASC");
		}

		return self::$memo['list_to_product'][$listId];

	}

	/**
	 * Every list a product appears in, as id => id.
	 *
	 * @param int $productId
	 * @return int[] id => id
	 */
	public static function getProductListIds($productId) {

		$productId = (int) $productId;

		if (!self::isRemembered('product_to_list', $productId)) {
			self::$memo['product_to_list'][$productId] = self::idList("
			SELECT x.`list_id`
			FROM `#__configbox_xref_list_product` AS x
			INNER JOIN `#__configbox_lists` AS l ON l.`id` = x.`list_id`
			INNER JOIN `#__configbox_products` AS p ON p.`id` = x.`product_id`
			WHERE x.`product_id` = ".$productId." AND ".ConfigboxDraftVisibility::sqlVisible('product', 'p')." AND ".ConfigboxDraftVisibility::sqlVisible('product-list', 'l')."
			ORDER BY x.`ordering` ASC");
		}

		return self::$memo['product_to_list'][$productId];

	}

	/**
	 * The shipping zones a country is in, as id => id.
	 *
	 * @param int $countryId
	 * @return int[] id => id
	 */
	public static function getZoneIdsForCountryId($countryId) {

		$countryId = (int) $countryId;

		if (!self::isRemembered('country_to_zone', $countryId)) {
			// Only PUBLISHED countries take part, matching the legacy map.
			self::$memo['country_to_zone'][$countryId] = self::idList("
			SELECT x.`zone_id`
			FROM `#__configbox_xref_country_zone` AS x
			INNER JOIN `#__configbox_countries` AS c ON c.`id` = x.`country_id`
			INNER JOIN `#__configbox_zones` AS z ON z.`id` = x.`zone_id`
			WHERE x.`country_id` = ".$countryId." AND c.`published` = '1'");
		}

		return self::$memo['country_to_zone'][$countryId];

	}

	/**
	 * The published shipping methods of a zone, as id => id, cheapest first.
	 *
	 * Ordering matters: callers take the first as the default offer, which is what getAssignments()
	 * produced by sorting its source query on price.
	 *
	 * @param int $zoneId
	 * @return int[] id => id
	 */
	public static function getZoneShippingMethodIds($zoneId) {

		$zoneId = (int) $zoneId;

		if (!self::isRemembered('zone_to_shippingmethod', $zoneId)) {

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id` FROM `#__configbox_shipping_methods` WHERE `published` = '1' AND `zone_id` = ".$zoneId." ORDER BY `price` ASC");

			$ids = array();

			foreach ((array) $db->loadResultList() as $id) {
				$ids[(int) $id] = (int) $id;
			}

			self::$memo['zone_to_shippingmethod'][$zoneId] = $ids;

		}

		return self::$memo['zone_to_shippingmethod'][$zoneId];

	}

	// ----------------------------------------------------------------- shipping and geography

	/**
	 * The zone a shipping method belongs to, or NULL when it is unpublished or has none.
	 *
	 * A SCALAR, unlike the legacy `shippingmethod_to_zone` map, which wrapped this single value in an
	 * array because it was built by inverting the zone map. `zone_id` is one column on one row; saying
	 * so is more honest than handing back a one-element list to be looped over.
	 *
	 * @param int $shippingMethodId
	 * @return int|null
	 */
	public static function getZoneIdForShippingMethod($shippingMethodId) {

		$shippingMethodId = (int) $shippingMethodId;

		if (!self::isRemembered('shippingmethod_to_zone', $shippingMethodId)) {
			self::$memo['shippingmethod_to_zone'][$shippingMethodId] = self::singleId("
			SELECT `zone_id` FROM `#__configbox_shipping_methods`
			WHERE `id` = ".$shippingMethodId." AND `published` = '1'");
		}

		return self::$memo['shippingmethod_to_zone'][$shippingMethodId];

	}

	/**
	 * The published countries in a zone, as id => id.
	 *
	 * @param int $zoneId
	 * @return int[] id => id
	 */
	public static function getZoneCountryIds($zoneId) {

		$zoneId = (int) $zoneId;

		if (!self::isRemembered('zone_to_country', $zoneId)) {
			self::$memo['zone_to_country'][$zoneId] = self::idList("
			SELECT x.`country_id`
			FROM `#__configbox_xref_country_zone` AS x
			INNER JOIN `#__configbox_countries` AS c ON c.`id` = x.`country_id`
			INNER JOIN `#__configbox_zones` AS z ON z.`id` = x.`zone_id`
			WHERE x.`zone_id` = ".$zoneId." AND c.`published` = '1'");
		}

		return self::$memo['zone_to_country'][$zoneId];

	}

	/**
	 * The county a city belongs to, or NULL.
	 *
	 * @param int $cityId
	 * @return int|null
	 */
	public static function getCountyIdForCity($cityId) {
		return self::geography('city_to_county', (int) $cityId, "
		SELECT ci.`county_id`
		FROM `#__configbox_cities` AS ci
		WHERE ci.`id` = ");
	}

	/**
	 * The state a city is in, or NULL.
	 *
	 * @param int $cityId
	 * @return int|null
	 */
	public static function getStateIdForCity($cityId) {
		return self::geography('city_to_state', (int) $cityId, "
		SELECT co.`state_id`
		FROM `#__configbox_cities` AS ci
		INNER JOIN `#__configbox_counties` AS co ON co.`id` = ci.`county_id`
		WHERE ci.`id` = ");
	}

	/**
	 * The country a city is in, or NULL.
	 *
	 * @param int $cityId
	 * @return int|null
	 */
	public static function getCountryIdForCity($cityId) {
		return self::geography('city_to_country', (int) $cityId, "
		SELECT st.`country_id`
		FROM `#__configbox_cities` AS ci
		INNER JOIN `#__configbox_counties` AS co ON co.`id` = ci.`county_id`
		INNER JOIN `#__configbox_states` AS st ON st.`id` = co.`state_id`
		WHERE ci.`id` = ");
	}

	/**
	 * The state a county is in, or NULL.
	 *
	 * @param int $countyId
	 * @return int|null
	 */
	public static function getStateIdForCounty($countyId) {
		return self::geography('county_to_state', (int) $countyId, "
		SELECT co.`state_id`
		FROM `#__configbox_counties` AS co
		WHERE co.`id` = ");
	}

	/**
	 * The country a county is in, or NULL.
	 *
	 * Its own relation, separate from getCountryIdForCity(). The legacy blob had no county->country map
	 * and stuffed county ids into `city_to_country` instead, where they collided with city ids.
	 *
	 * @param int $countyId
	 * @return int|null
	 */
	public static function getCountryIdForCounty($countyId) {
		return self::geography('county_to_country', (int) $countyId, "
		SELECT st.`country_id`
		FROM `#__configbox_counties` AS co
		INNER JOIN `#__configbox_states` AS st ON st.`id` = co.`state_id`
		WHERE co.`id` = ");
	}

	// ------------------------------------------------------------------------------ internals

	/**
	 * Loads a product's whole question map — both directions — in one query.
	 *
	 * @param int $productId
	 * @return void
	 */
	protected static function loadQuestionSlice($productId) {

		if ($productId <= 0 || isset(self::$loadedQuestionSlices[$productId])) {
			return;
		}

		self::$loadedQuestionSlices[$productId] = true;

		$db = KenedoPlatform::getDb();
		$db->setQuery("
		SELECT q.`id` AS question_id, q.`page_id`, p.`product_id`
		FROM `#__configbox_questions` AS q
		INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id`
		INNER JOIN `#__configbox_products` AS prod ON prod.`id` = p.`product_id`
		WHERE p.`product_id` = ".$productId."
		AND ".ConfigboxDraftVisibility::sqlVisible('question', 'q')." AND ".ConfigboxDraftVisibility::sqlVisible('page', 'p')." AND ".ConfigboxDraftVisibility::sqlVisible('product', 'prod')."
		ORDER BY p.`ordering` ASC, q.`ordering` ASC");

		$questions = array();

		foreach ((array) $db->loadAssocList() as $row) {

			$questionId = (int) $row['question_id'];
			$pageId = (int) $row['page_id'];

			$questions[$questionId] = $questionId;

			self::$memo['question_to_product'][$questionId] = $productId;
			self::$memo['question_to_page'][$questionId] = $pageId;
			self::$memo['page_to_product'][$pageId] = $productId;

			if (!isset(self::$memo['page_to_question'][$pageId])) {
				self::$memo['page_to_question'][$pageId] = array();
			}

			self::$memo['page_to_question'][$pageId][$questionId] = $questionId;

		}

		self::$memo['product_to_question'][$productId] = $questions;

	}

	/**
	 * Resolves a single question to its product and then loads that product's whole slice.
	 *
	 * Two queries for the first question of a product, none for the rest of it. The alternative —
	 * one query per question — is what turns a price run over 200 answers into 200 round trips.
	 *
	 * @param int $questionId
	 * @return void
	 */
	protected static function loadQuestionSliceForQuestion($questionId) {

		if ($questionId <= 0 || self::isRemembered('question_to_product', $questionId)) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("
		SELECT p.`product_id`
		FROM `#__configbox_questions` AS q
		INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id`
		INNER JOIN `#__configbox_products` AS prod ON prod.`id` = p.`product_id`
		WHERE q.`id` = ".$questionId."
		AND ".ConfigboxDraftVisibility::sqlVisible('question', 'q')." AND ".ConfigboxDraftVisibility::sqlVisible('page', 'p')." AND ".ConfigboxDraftVisibility::sqlVisible('product', 'prod')."");

		$productId = $db->loadResult();

		if ($productId === null || $productId === '') {
			// Record the miss so an orphan is not re-queried on every call.
			self::$memo['question_to_product'][$questionId] = null;
			self::$memo['question_to_page'][$questionId] = null;
			return;
		}

		self::loadQuestionSlice((int) $productId);

	}

	/**
	 * Loads a product's whole answer map — both directions — in one query.
	 *
	 * @param int $productId
	 * @return void
	 */
	protected static function loadAnswerSlice($productId) {

		if ($productId <= 0 || isset(self::$loadedAnswerSlices[$productId])) {
			return;
		}

		self::$loadedAnswerSlices[$productId] = true;

		$db = KenedoPlatform::getDb();
		$db->setQuery("
		SELECT a.`id` AS answer_id, a.`question_id`, q.`page_id`
		FROM `#__configbox_answers` AS a
		INNER JOIN `#__configbox_questions` AS q ON q.`id` = a.`question_id`
		INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id`
		INNER JOIN `#__configbox_products` AS prod ON prod.`id` = p.`product_id`
		WHERE p.`product_id` = ".$productId."
		AND ".ConfigboxDraftVisibility::sqlVisible('answer', 'a')." AND ".ConfigboxDraftVisibility::sqlVisible('question', 'q')." AND ".ConfigboxDraftVisibility::sqlVisible('page', 'p')." AND ".ConfigboxDraftVisibility::sqlVisible('product', 'prod')."
		ORDER BY a.`ordering` ASC");

		foreach ((array) $db->loadAssocList() as $row) {

			$answerId = (int) $row['answer_id'];
			$questionId = (int) $row['question_id'];
			$pageId = (int) $row['page_id'];

			self::$memo['answer_to_product'][$answerId] = $productId;
			self::$memo['answer_to_question'][$answerId] = $questionId;
			self::$memo['answer_to_page'][$answerId] = $pageId;

			foreach (array('question_to_answer' => $questionId, 'page_to_answer' => $pageId, 'product_to_answer' => $productId) as $relation => $ownerId) {

				if (!isset(self::$memo[$relation][$ownerId])) {
					self::$memo[$relation][$ownerId] = array();
				}

				self::$memo[$relation][$ownerId][$answerId] = $answerId;

			}

		}

		// Owners with no answers at all must still count as loaded, or every call for them falls
		// through and re-queries. The slice is authoritative once it has run.
		self::$memo['product_to_answer'][$productId] = isset(self::$memo['product_to_answer'][$productId]) ? self::$memo['product_to_answer'][$productId] : array();

	}

	/**
	 * Resolves a single answer to its product and then loads that product's whole answer slice.
	 *
	 * @param int $answerId
	 * @return void
	 */
	protected static function loadAnswerSliceForAnswer($answerId) {

		if ($answerId <= 0 || self::isRemembered('answer_to_product', $answerId)) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("
		SELECT p.`product_id`
		FROM `#__configbox_answers` AS a
		INNER JOIN `#__configbox_questions` AS q ON q.`id` = a.`question_id`
		INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id`
		INNER JOIN `#__configbox_products` AS prod ON prod.`id` = p.`product_id`
		WHERE a.`id` = ".$answerId."
		AND ".ConfigboxDraftVisibility::sqlVisible('answer', 'a')." AND ".ConfigboxDraftVisibility::sqlVisible('question', 'q')." AND ".ConfigboxDraftVisibility::sqlVisible('page', 'p')." AND ".ConfigboxDraftVisibility::sqlVisible('product', 'prod')."");

		$productId = $db->loadResult();

		if ($productId === null || $productId === '') {
			self::$memo['answer_to_product'][$answerId] = null;
			self::$memo['answer_to_question'][$answerId] = null;
			return;
		}

		self::loadAnswerSlice((int) $productId);

	}

	/**
	 * A memoised single-id geography lookup.
	 *
	 * These walk city -> county -> state -> country, one INNER JOIN per step, so a row with a dangling
	 * parent yields NULL — which is what the legacy build produced too, since its LEFT JOINs simply
	 * never emitted such a row.
	 *
	 * @param string $relation
	 * @param int    $id
	 * @param string $queryPrefix query up to and including "WHERE x.`id` = "
	 * @return int|null
	 */
	protected static function geography($relation, $id, $queryPrefix) {

		if (!self::isRemembered($relation, $id)) {
			self::$memo[$relation][$id] = self::singleId($queryPrefix.$id);
		}

		return self::$memo[$relation][$id];

	}

	/**
	 * Runs a query expected to yield one id, and returns it as an int or NULL.
	 *
	 * @param string $query
	 * @return int|null
	 */
	protected static function singleId($query) {

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$value = $db->loadResult();

		return ($value === null || $value === '') ? null : (int) $value;

	}

	/**
	 * Runs a single-column query and returns its ids as id => id.
	 *
	 * The id => id shape is what getAssignments() produced, so `isset($ids[$x])` at the call sites
	 * keeps meaning what it meant.
	 *
	 * @param string $query
	 * @return int[] id => id
	 */
	protected static function idList($query) {

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);

		$ids = array();

		foreach ((array) $db->loadResultList() as $id) {
			$ids[(int) $id] = (int) $id;
		}

		return $ids;

	}

	/**
	 * Whether a relation has been looked up for an id — INCLUDING when the answer was "nothing".
	 *
	 * @param string $relation
	 * @param int    $id
	 * @return bool
	 */
	protected static function isRemembered($relation, $id) {
		return isset(self::$memo[$relation]) && array_key_exists($id, self::$memo[$relation]);
	}

	/**
	 * A memoised value, or NULL when it was never looked up.
	 *
	 * @param string $relation
	 * @param int    $id
	 * @return mixed
	 */
	protected static function remembered($relation, $id) {
		return self::isRemembered($relation, $id) ? self::$memo[$relation][$id] : null;
	}

}
