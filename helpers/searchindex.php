<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What a host's site search knows about the catalog - platform-neutral.
 *
 * The host's search engine (Joomla's Smart Search through plg_finder_configbox, and whatever the other
 * platforms grow later) asks this helper two things: WHICH products belong in the index, and WHAT one
 * product says in one language. The answer to the second is a "search document": the text the engine
 * shows (title, summary, link, image) plus a list of FIELDS, each of which says how much it should
 * count. Turning that into the engine's own structures is the host adapter's business, not this one's.
 *
 * Weighting is two-dimensional because that is what Joomla's Finder offers:
 * - `context` picks the BUCKET: title, text, meta, path or misc. Each bucket's multiplier is a store
 *   setting in Smart Search's options (Joomla's defaults: title 1.7, text 0.7, meta 1.2, path 2.0,
 *   misc 0.3), so this is the coarse, admin-tunable knob.
 * - `boost` (1-10) is the fine one. Finder scores a term by how often it occurs within a bucket, so
 *   the adapter writes a field's values `boost` times - an SKU with boost 3 counts three times as
 *   much as the same word written once in the same bucket.
 *
 * Stores add their own fields - and re-weight or drop the built-in ones - with the observer event
 * onConfigboxGetSearchIndexFields($productId, $languageTag). See
 * docs/customization/com_configbox_site_search.md.
 */
class ConfigboxSearchIndexHelper {

	const CONTEXT_TITLE = 'title';
	const CONTEXT_TEXT = 'text';
	const CONTEXT_META = 'meta';
	const CONTEXT_PATH = 'path';
	const CONTEXT_MISC = 'misc';

	const MAX_BOOST = 10;

	/**
	 * configbox_strings `type` of each text the index reads (see the models' langType)
	 */
	const STRING_TYPE_PRODUCT_TITLE = 1;
	const STRING_TYPE_PAGE_TITLE = 3;
	const STRING_TYPE_QUESTION_TITLE = 4;
	const STRING_TYPE_ANSWER_TITLE = 5;
	const STRING_TYPE_PRODUCT_DESCRIPTION = 11;
	const STRING_TYPE_LIST_TITLE = 20;
	const STRING_TYPE_PRODUCT_LONGDESCRIPTION = 24;
	const STRING_TYPE_PRODUCT_DETAILS_URL = 101;

	/**
	 * @return string[] The contexts a field may name
	 */
	public static function getContexts() {
		return array(self::CONTEXT_TITLE, self::CONTEXT_TEXT, self::CONTEXT_META, self::CONTEXT_PATH, self::CONTEXT_MISC);
	}

	/**
	 * The products a site search may list: every PUBLISHED product.
	 *
	 * Product lists do not decide it. A list is one way to reach a product; the search is another, and
	 * a store that sells a product only by link, by search or through the assistant has it in no list.
	 * The search result links to the product's configurator or detail page (getRoute()), which works
	 * without a list. The AI product finder uses this same definition (ConfigboxChatAdvisorHelper::
	 * getCatalogProductIds()). Deliberately NOT narrowed by
	 * onConfigboxFilterCatalogIndexProductIds: that event answers for the CURRENT visitor, and an index
	 * is built once for everybody - running it here would bake the indexing admin's visibility into
	 * what every visitor finds.
	 *
	 * @return int[] id => id, in storefront order
	 * @throws Exception
	 */
	public static function getIndexableProductIds() {

		if (self::$indexableProductIds !== null) {
			return self::$indexableProductIds;
		}

		$db = KenedoPlatform::getDb();
		// Storefront order where there is one: products in a published list by their place in it, then
		// the products in no published list.
		$db->setQuery("
		SELECT p.`id`, MIN(IF(l.`id` IS NULL, NULL, x.`ordering`)) AS `list_ordering`, (MIN(IF(l.`id` IS NULL, NULL, x.`ordering`)) IS NULL) AS `in_no_list`
		FROM `#__configbox_products` AS p
		LEFT JOIN `#__configbox_xref_list_product` AS x ON x.`product_id` = p.`id`
		LEFT JOIN `#__configbox_lists` AS l ON l.`id` = x.`list_id` AND l.`published` = '1'
		WHERE p.`published` = '1'
		GROUP BY p.`id`
		ORDER BY `in_no_list` ASC, `list_ordering` ASC, p.`id` ASC");

		$ids = array();

		foreach ((array) $db->loadObjectList() as $row) {
			$ids[(int) $row->id] = (int) $row->id;
		}

		self::$indexableProductIds = $ids;

		return $ids;

	}

	/**
	 * @var int[]|null Memo of getIndexableProductIds(), dropped by requestUpdate() - every catalog change
	 *   in this request goes through there
	 */
	protected static $indexableProductIds = null;

	/**
	 * @param int $productId
	 * @return bool
	 * @throws Exception
	 */
	public static function isIndexable($productId) {
		$productId = (int) $productId;
		$ids = self::getIndexableProductIds();
		return isset($ids[$productId]);
	}

	/**
	 * @return string[] Language tags (en-GB) the index carries one document per product for
	 */
	public static function getLanguageTags() {
		return array_values(KenedoLanguageHelper::getActiveLanguageTags());
	}

	/**
	 * One product, in one language, as a search engine should see it.
	 *
	 * Every translated text is read for $languageTag explicitly, straight from configbox_strings,
	 * rather than through the product model: the cached product getter memoises by id ALONE, so the
	 * second language asked for in one request would silently get the first one's text.
	 *
	 * @param int $productId
	 * @param string $languageTag e.g. de-DE
	 * @param bool $logMissingTitle False for a reader that runs on every search (the built-in scorer):
	 *   the indexer already logs a missing translation once per save, not once per query
	 * @return array|null NULL when the product is not indexable (unpublished or gone).
	 *  Otherwise:
	 *  - productId, languageTag
	 *  - title, summary (plain text), body (plain text)
	 *  - route: a non-SEF index.php?... link to where the storefront itself sends a visitor
	 *  - imageUrl: site-root-relative path, or ''
	 *  - fields: array of normalised field declarations (see normalizeField())
	 * @throws Exception
	 */
	public static function getDocument($productId, $languageTag, $logMissingTitle = true) {

		$productId = (int) $productId;
		$languageTag = (string) $languageTag;

		if (!$productId || !self::isIndexable($productId)) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `sku`, `prod_image`, `product_details_page_type` FROM `#__configbox_products` WHERE `id` = :id", array('id' => $productId));
		$product = $db->loadObject();

		if (!$product) {
			return null;
		}

		$title = trim(self::getString(self::STRING_TYPE_PRODUCT_TITLE, $productId, $languageTag));
		$description = self::toPlainText(self::getString(self::STRING_TYPE_PRODUCT_DESCRIPTION, $productId, $languageTag));
		$longDescription = self::toPlainText(self::getString(self::STRING_TYPE_PRODUCT_LONGDESCRIPTION, $productId, $languageTag));

		if ($title === '') {
			// An untitled result is a blank line in the result list. Better absent - and logged, because
			// it means the store forgot a translation.
			if ($logMissingTitle) {
				KLog::log('Site search skipped product '.$productId.' in '.$languageTag.': it has no title in that language.', 'warning');
			}
			return null;
		}

		$listIds = self::getPublishedListIds($productId);
		$listTitles = self::getStrings(self::STRING_TYPE_LIST_TITLE, $listIds, $languageTag);

		$document = array(
			'productId' => $productId,
			'languageTag' => $languageTag,
			'title' => $title,
			'summary' => $description,
			'body' => $longDescription,
			'route' => self::getRoute($product, $listIds, $languageTag),
			'imageUrl' => self::getImagePath($product),
			'fields' => array(),
		);

		$fields = self::getCoreFields($product, $languageTag, $title, $description, $longDescription, $listTitles);
		$fields = self::mergePropertyFields($fields, $productId, $languageTag);
		$fields = self::mergeCustomFields($fields, $productId, $languageTag);

		$document['fields'] = array_values($fields);

		return $document;

	}

	/**
	 * The built-in fields. Each has an id a store can re-declare to re-weight it, or to drop it with
	 * 'values' => array().
	 *
	 * @param object $product
	 * @param string $languageTag
	 * @param string $title
	 * @param string $description
	 * @param string $longDescription
	 * @param string[] $listTitles
	 * @return array[] Keyed by field id
	 * @throws Exception
	 */
	protected static function getCoreFields($product, $languageTag, $title, $description, $longDescription, array $listTitles) {

		$productId = (int) $product->id;

		$declarations = array(
			array('id' => 'title', 'context' => self::CONTEXT_TITLE, 'boost' => 1, 'values' => array($title)),
			array('id' => 'sku', 'context' => self::CONTEXT_META, 'boost' => 2, 'values' => array((string) $product->sku)),
			array('id' => 'description', 'context' => self::CONTEXT_TEXT, 'boost' => 1, 'values' => array($description)),
			array('id' => 'longdescription', 'context' => self::CONTEXT_TEXT, 'boost' => 1, 'values' => array($longDescription)),
			// The store's own categories are the words a visitor is most likely to type ("pendants"),
			// and they double as a filter in the search's advanced options.
			array('id' => 'lists', 'context' => self::CONTEXT_META, 'boost' => 1, 'values' => array_values($listTitles), 'taxonomy' => 'Product list'),
			// What the configurator offers. A visitor searching for "oak" wants the table that can be
			// had in oak - but an option is not what the product IS, so it counts least by default.
			array('id' => 'questions', 'context' => self::CONTEXT_MISC, 'boost' => 1, 'values' => self::getQuestionTitles($productId, $languageTag)),
			array('id' => 'answers', 'context' => self::CONTEXT_MISC, 'boost' => 1, 'values' => self::getAnswerTitles($productId, $languageTag)),
			// The store's summary line from its product information sources - written for telling
			// products apart, often from the storefront's own filter facets ("Linear · Suspended ·
			// 3000K/4000K"). Exactly what a searcher types, so it counts like the description.
			array('id' => 'information_summary', 'context' => self::CONTEXT_TEXT, 'boost' => 1, 'values' => array(ConfigboxChatAdvisorHelper::getProductSummaryLine($productId, $languageTag))),
		);

		$fields = array();

		foreach ($declarations as $declaration) {
			$field = self::normalizeField($declaration, 'core');
			if ($field) {
				$fields[$field['id']] = $field;
			}
		}

		return $fields;

	}

	/**
	 * The models whose properties can be declared searchable: the product itself and its child entries.
	 * Model name (KenedoModel::getModelName()) => model class.
	 */
	const PROPERTY_MODELS = array(
		'products' => 'ConfigboxModelProducts',
		'pages' => 'ConfigboxModelPages',
		'questions' => 'ConfigboxModelQuestions',
		'answers' => 'ConfigboxModelAnswers',
	);

	/**
	 * Property types whose stored value is text a visitor could type. A join stores an id, a boolean a
	 * flag, a file a path - none of them a word anyone searches for. Dropdowns and radios store a key
	 * whose label is a UI string in the language of whoever indexes, so both language entries would get
	 * the same language's label - left out rather than half right.
	 */
	const SEARCHABLE_PROPERTY_TYPES = array('string', 'translatable', 'number');

	/**
	 * @var array[]|null Memo of getSearchableProperties()
	 */
	protected static $searchableProperties = null;

	/**
	 * Which properties of the product and its child entries (pages, questions, answers) feed the index.
	 *
	 * Two ways to declare one, both opt-in - nothing is indexed because it merely exists:
	 *
	 * 1. In the property definition, with a `siteSearch` key - the natural place for a property the store
	 *    adds itself (model_property_customization):
	 *      'siteSearch' => array('context' => 'meta', 'boost' => 2)    or simply 'siteSearch' => true
	 * 2. Through the observer event onConfigboxGetSearchIndexProperties(), returning declarations that
	 *    name model and property - for a CORE property, whose definition a store cannot amend without
	 *    replacing it wholesale:
	 *      array('model' => 'answers', 'property' => 'sku', 'context' => 'meta', 'boost' => 2)
	 *    An event declaration wins over the definition's; 'siteSearch' => false in it switches one off.
	 *
	 * Every declared property becomes ONE field with id "<model>_<property>" (answers_sku) holding the
	 * values of all the product's records of that model - so a store can still re-weight or drop it by
	 * that id in onConfigboxGetSearchIndexFields.
	 *
	 * @return array[] model name => property name => array(id, context, boost, taxonomy)
	 */
	public static function getSearchableProperties() {

		if (self::$searchableProperties !== null) {
			return self::$searchableProperties;
		}

		$declared = array();

		foreach (self::PROPERTY_MODELS as $modelName => $className) {

			$model = KenedoModel::getModel($className);

			foreach ($model->getProperties() as $propertyName => $property) {

				$search = $property->getPropertyDefinition('siteSearch', null);

				if ($search === null || $search === false) {
					continue;
				}

				$declared[$modelName][$propertyName] = is_array($search) ? $search : array();

			}

		}

		try {
			$returns = KenedoObserver::triggerEvent('onConfigboxGetSearchIndexProperties', array());
		}
		catch (Throwable $e) {
			KLog::log('Site search: an observer threw in onConfigboxGetSearchIndexProperties, so only properties declared in their definitions are indexed: '.$e->getMessage(), 'error');
			$returns = array();
		}

		foreach ((array) $returns as $className => $declarations) {

			if (!is_array($declarations)) {
				continue;
			}

			foreach ($declarations as $declaration) {

				$modelName = is_array($declaration) && isset($declaration['model']) ? (string) $declaration['model'] : '';
				$propertyName = is_array($declaration) && isset($declaration['property']) ? (string) $declaration['property'] : '';

				if ($modelName === '' || $propertyName === '') {
					KLog::log('Site search: a property declaration from '.$className.' does not name both model and property, and is ignored.', 'warning');
					continue;
				}

				// 'search' => false is the name this switch shipped with; siteSearch is the one the definitions use.
				if (($declaration['siteSearch'] ?? $declaration['search'] ?? null) === false) {
					unset($declared[$modelName][$propertyName]);
					continue;
				}

				$declared[$modelName][$propertyName] = $declaration;

			}

		}

		$searchable = array();

		foreach ($declared as $modelName => $properties) {

			if (!isset(self::PROPERTY_MODELS[$modelName])) {
				KLog::log('Site search: properties of model "'.$modelName.'" were declared searchable, but only '.implode(', ', array_keys(self::PROPERTY_MODELS)).' can be.', 'warning');
				continue;
			}

			$modelProperties = KenedoModel::getModel(self::PROPERTY_MODELS[$modelName])->getProperties();

			foreach ($properties as $propertyName => $declaration) {

				if (!isset($modelProperties[$propertyName])) {
					KLog::log('Site search: property "'.$propertyName.'" was declared searchable, but model "'.$modelName.'" has no such property.', 'warning');
					continue;
				}

				$type = $modelProperties[$propertyName]->getType();

				if (!in_array($type, self::SEARCHABLE_PROPERTY_TYPES, true)) {
					KLog::log('Site search: property "'.$modelName.'.'.$propertyName.'" was declared searchable, but its type "'.$type.'" stores no searchable text (only '.implode(', ', self::SEARCHABLE_PROPERTY_TYPES).' do). Supply its text through onConfigboxGetSearchIndexFields instead.', 'warning');
					continue;
				}

				$searchable[$modelName][$propertyName] = array(
					'id' => $modelName.'_'.strtolower($propertyName),
					'context' => $declaration['context'] ?? self::CONTEXT_META,
					'boost' => $declaration['boost'] ?? 1,
					'taxonomy' => $declaration['taxonomy'] ?? '',
				);

			}

		}

		self::$searchableProperties = $searchable;

		return $searchable;

	}

	/**
	 * Adds a field per searchable property (see getSearchableProperties()). Costs nothing when none is
	 * declared - not one model is loaded.
	 *
	 * @param array[] $fields Keyed by id
	 * @param int $productId
	 * @param string $languageTag
	 * @return array[] Keyed by id
	 * @throws Exception
	 */
	protected static function mergePropertyFields(array $fields, $productId, $languageTag) {

		$searchable = self::getSearchableProperties();

		foreach ($searchable as $modelName => $properties) {

			$recordIds = self::getSearchableRecordIds($modelName, $productId);

			$values = array();

			if (count($recordIds)) {

				$model = KenedoModel::getModel(self::PROPERTY_MODELS[$modelName]);
				$modelProperties = $model->getProperties();

				// Read through the model rather than the tables: a store's own properties may live in a
				// side table or in configbox_strings, and the model is what knows where.
				$records = $model->getRecords(array($modelName.'.id' => $recordIds), array(), array(), $languageTag);

				foreach ((array) $records as $record) {
					foreach ($properties as $propertyName => $declaration) {
						$value = self::getPropertyText($modelProperties[$propertyName], $record);
						if ($value !== '') {
							$values[$propertyName][] = $value;
						}
					}
				}

			}

			foreach ($properties as $propertyName => $declaration) {

				$declaration['values'] = $values[$propertyName] ?? array();
				$field = self::normalizeField($declaration, 'property '.$modelName.'.'.$propertyName);

				if ($field !== null && count($field['values'])) {
					$fields[$field['id']] = $field;
				}

			}

		}

		return $fields;

	}

	/**
	 * The records of a model that belong to the product and a visitor can meet.
	 *
	 * @param string $modelName
	 * @param int $productId
	 * @return int[]
	 * @throws Exception
	 */
	protected static function getSearchableRecordIds($modelName, $productId) {

		switch ($modelName) {

			case 'products':
				return array((int) $productId);

			case 'pages':
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("SELECT `id` FROM `#__configbox_pages` WHERE `product_id` = :productId AND `published` = '1' ORDER BY `ordering`", array('productId' => (int) $productId));
				return array_map('intval', (array) $db->loadResultList());

			case 'questions':
				return self::getPublishedQuestionIds($productId);

			case 'answers':
				return self::getPublishedAnswerIds($productId);

		}

		return array();

	}

	/**
	 * A property's value in a record as plain text.
	 *
	 * @param KenedoProperty $property
	 * @param object $record
	 * @return string
	 */
	protected static function getPropertyText($property, $record) {

		$value = $record->{$property->propertyName} ?? null;

		if ($value === null || !is_scalar($value)) {
			return '';
		}

		return self::toPlainText((string) $value);

	}

	/**
	 * Lets observers add fields, and replace core ones by re-using their id.
	 *
	 * Observer signature: onConfigboxGetSearchIndexFields($productId, $languageTag) returning an array
	 * of field declarations. A throwing observer costs the custom fields, never the product's place in
	 * the index - a store's bug must not make its catalog unsearchable.
	 *
	 * @param array[] $fields Keyed by id
	 * @param int $productId
	 * @param string $languageTag
	 * @return array[] Keyed by id
	 */
	protected static function mergeCustomFields(array $fields, $productId, $languageTag) {

		try {
			$returns = KenedoObserver::triggerEvent('onConfigboxGetSearchIndexFields', array($productId, $languageTag));
		}
		catch (Throwable $e) {
			KLog::log('Site search: an observer threw in onConfigboxGetSearchIndexFields for product '.$productId.' ('.$languageTag.'), so the product is indexed with its built-in fields only: '.$e->getMessage(), 'error');
			$returns = array();
		}

		foreach ((array) $returns as $className => $declarations) {

			if (!is_array($declarations)) {
				continue;
			}

			foreach ($declarations as $declaration) {

				$field = self::normalizeField($declaration, $className);

				if ($field === null) {
					continue;
				}

				// An empty field is how a store REMOVES a core one, so it replaces rather than being skipped.
				$fields[$field['id']] = $field;

			}

		}

		// Dropped only now, after every observer had its say.
		foreach ($fields as $id => $field) {
			if (!count($field['values'])) {
				unset($fields[$id]);
			}
		}

		return $fields;

	}

	/**
	 * Validates and normalises one field declaration.
	 *
	 * Accepted keys:
	 * - id (required): [a-z0-9_], unique per product. Re-using a core id (title, sku, description,
	 *   longdescription, lists, questions, answers, information_summary) replaces that field.
	 * - values (required): string or string[]. HTML is reduced to text. An empty array removes the field.
	 * - context: title|text|meta|path|misc, default meta
	 * - boost: int 1-10, default 1
	 * - taxonomy: optional branch name. Every value also becomes a node of that branch - a filter in
	 *   the search's advanced options.
	 *
	 * @param mixed $declaration
	 * @param string $origin For the log
	 * @return array|null NULL for a declaration that cannot be used (logged)
	 */
	public static function normalizeField($declaration, $origin) {

		if (!is_array($declaration)) {
			KLog::log('Site search: a field declaration from '.$origin.' is not an array and is ignored.', 'warning');
			return null;
		}

		$id = isset($declaration['id']) ? strtolower(trim((string) $declaration['id'])) : '';

		if ($id === '' || !preg_match('/^[a-z0-9_]+$/', $id)) {
			KLog::log('Site search: a field declaration from '.$origin.' has no usable id ('.var_export($declaration['id'] ?? null, true).'). Ids are lower-case letters, digits and underscores.', 'warning');
			return null;
		}

		$context = isset($declaration['context']) ? strtolower(trim((string) $declaration['context'])) : self::CONTEXT_META;

		if (!in_array($context, self::getContexts(), true)) {
			KLog::log('Site search: field "'.$id.'" from '.$origin.' names context "'.$context.'", which is none of '.implode(', ', self::getContexts()).'. Using meta.', 'warning');
			$context = self::CONTEXT_META;
		}

		$boost = isset($declaration['boost']) ? (int) $declaration['boost'] : 1;
		$boost = max(1, min(self::MAX_BOOST, $boost));

		$rawValues = $declaration['values'] ?? array();

		if (!is_array($rawValues)) {
			$rawValues = array($rawValues);
		}

		$values = array();

		foreach ($rawValues as $value) {

			if (!is_scalar($value)) {
				continue;
			}

			$text = self::toPlainText((string) $value);

			if ($text !== '') {
				$values[] = $text;
			}

		}

		$taxonomy = isset($declaration['taxonomy']) ? trim((string) $declaration['taxonomy']) : '';

		return array(
			'id' => $id,
			'context' => $context,
			'boost' => $boost,
			'values' => array_values(array_unique($values)),
			'taxonomy' => $taxonomy,
		);

	}

	/**
	 * Which products a change to a record touches, for keeping the index current.
	 *
	 * @param string $modelName As KenedoModel::getModelName() reports it - 'products', 'lists', ...
	 * @param int[] $ids Record ids
	 * @return int[]|null Product ids; NULL means "can't tell, sweep everything" (e.g. a list was deleted)
	 * @throws Exception
	 */
	public static function getAffectedProductIds($modelName, array $ids) {

		$ids = array_values(array_filter(array_map('intval', $ids)));

		if (!count($ids)) {
			return array();
		}

		$db = KenedoPlatform::getDb();

		switch ($modelName) {

			case 'products':
				return $ids;

			case 'lists':
				$db->setPreparedQuery("SELECT DISTINCT `product_id` FROM `#__configbox_xref_list_product` WHERE `list_id` IN (:ids)", array('ids' => $ids));
				return array_map('intval', (array) $db->loadResultList());

			// A product joining or leaving a list - through the API's product-list-assignment entity
			// rather than through the product's own list picker, which stores the product.
			case 'productlistassignments':
				$db->setPreparedQuery("SELECT DISTINCT `product_id` FROM `#__configbox_xref_list_product` WHERE `id` IN (:ids)", array('ids' => $ids));
				return array_map('intval', (array) $db->loadResultList());

			case 'pages':
				$db->setPreparedQuery("SELECT DISTINCT `product_id` FROM `#__configbox_pages` WHERE `id` IN (:ids)", array('ids' => $ids));
				return array_map('intval', (array) $db->loadResultList());

			case 'questions':
				$db->setPreparedQuery("
				SELECT DISTINCT p.`product_id`
				FROM `#__configbox_questions` AS q
				INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id`
				WHERE q.`id` IN (:ids)", array('ids' => $ids));
				return array_map('intval', (array) $db->loadResultList());

			case 'answers':
				$db->setPreparedQuery("
				SELECT DISTINCT p.`product_id`
				FROM `#__configbox_answers` AS a
				INNER JOIN `#__configbox_questions` AS q ON q.`id` = a.`question_id`
				INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id`
				WHERE a.`id` IN (:ids)", array('ids' => $ids));
				return array_map('intval', (array) $db->loadResultList());

		}

		return array();

	}

	/**
	 * @var int[] Products waiting to be re-indexed at the end of this request, id => id
	 */
	protected static $pendingProductIds = array();

	/**
	 * @var bool
	 */
	protected static $flushRegistered = false;

	/**
	 * Asks the host's search to re-read these products - once, at the end of the request.
	 *
	 * Deferred and de-duplicated because the records that feed one product arrive in bursts: an admin
	 * save stores the product and its translations, a product transfer or copy stores hundreds of
	 * questions and answers of the same product. Re-indexing on each store would index one product
	 * hundreds of times; at the end there is one pass per product. Also late enough that every
	 * transaction of the request has committed (or rolled back - re-reading an unchanged product is
	 * harmless).
	 *
	 * The host decides per product: index it, or remove it when it is no longer indexable.
	 *
	 * @param int[] $productIds
	 */
	public static function requestUpdate(array $productIds) {

		// A search or an index update later in this same request must not answer from what was read
		// before the change - nor a search in any other process.
		self::$indexableProductIds = null;
		ConfigboxCatalogSearchBuiltinProvider::invalidate();

		foreach ($productIds as $productId) {
			$productId = (int) $productId;
			if ($productId) {
				self::$pendingProductIds[$productId] = $productId;
			}
		}

		if (!count(self::$pendingProductIds) || self::$flushRegistered) {
			return;
		}

		self::$flushRegistered = true;
		register_shutdown_function(array('ConfigboxSearchIndexHelper', 'flushPendingUpdates'));

	}

	/**
	 * Hands the queued products to the host's search. Never throws: it runs at shutdown, where an
	 * exception would only turn a saved record into an error page.
	 *
	 * @internal Called at shutdown (see requestUpdate()), public only for that
	 */
	public static function flushPendingUpdates() {

		$productIds = array_values(self::$pendingProductIds);
		self::$pendingProductIds = array();
		self::$flushRegistered = false;

		if (!count($productIds)) {
			return;
		}

		try {

			// Once more, now that the request's writes committed: a search in another process that ran
			// between requestUpdate() and the commit read the old state and may have cached it under the
			// stamp requestUpdate() wrote.
			ConfigboxCatalogSearchBuiltinProvider::invalidate();

			// Joomla: plg_finder_configbox listens. Importing the plugin is what makes a disabled one
			// cost nothing - importPlugin() does not load a disabled plugin, so the event has no
			// listener and dispatching it is a no-op.
			if (KenedoPlatform::getName() == 'joomla') {

				\Joomla\CMS\Plugin\PluginHelper::importPlugin('finder', 'configbox');

				$event = new \Joomla\Event\Event('onConfigboxSearchIndexUpdate', array('productIds' => $productIds));
				\Joomla\CMS\Factory::getApplication()->getDispatcher()->dispatch('onConfigboxSearchIndexUpdate', $event);

			}

			// WordPress: the adapter's search.php keeps each product's document on its hidden product
			// posts, where WordPress's own search finds it. The function's existence is the feature
			// detection - an adapter without it has no site search to update.
			if (KenedoPlatform::getName() == 'wordpress' && function_exists('configbox_search_index_update')) {
				configbox_search_index_update($productIds);
			}

		}
		catch (Throwable $e) {
			KLog::log('Site search: updating the index for products '.implode(', ', $productIds).' failed - they stay as they were until the next full index run: '.$e->getMessage(), 'error');
		}

	}

	/**
	 * @return string[] Model names whose records feed the search document
	 */
	public static function getIndexedModelNames() {
		return array('products', 'lists', 'productlistassignments', 'pages', 'questions', 'answers');
	}

	/**
	 * Where a search result sends the visitor: the same place the product list's card does.
	 * Configurable products go to their configurator, others to their detail page; a product with
	 * neither goes to the first product list it sits in, and one in no list to ConfigBox's own product
	 * page, which shows any published product.
	 *
	 * Non-SEF on purpose. Indexing runs in the admin, the CLI or an API request, where SEF routes come
	 * out for the wrong application; the host routes this link when it shows the result.
	 *
	 * @param object $product Row with id and product_details_page_type
	 * @param int[] $listIds
	 * @param string $languageTag
	 * @return string
	 */
	protected static function getRoute($product, array $listIds, $languageTag) {

		$productId = (int) $product->id;
		$lang = '&lang='.rawurlencode($languageTag);

		$pageIds = ConfigboxAssignmentsHelper::getProductPageIds($productId);

		if (count($pageIds)) {
			$firstPageId = (int) reset($pageIds);
			return 'index.php?option=com_configbox&view=configuratorpage&prod_id='.$productId.'&page_id='.$firstPageId.$lang;
		}

		if ($product->product_details_page_type == 'configbox_page') {
			return 'index.php?option=com_configbox&view=product&prod_id='.$productId.$lang;
		}

		if ($product->product_details_page_type == 'cms_page') {
			// Translatable: each language may point at its own CMS page.
			$url = trim(self::getString(self::STRING_TYPE_PRODUCT_DETAILS_URL, $productId, $languageTag));
			if ($url !== '') {
				return $url;
			}
		}

		if (count($listIds)) {
			return 'index.php?option=com_configbox&view=productlist&list_id='.(int) reset($listIds).$lang;
		}

		return 'index.php?option=com_configbox&view=product&prod_id='.$productId.$lang;

	}

	/**
	 * @param object $product
	 * @return string Path relative to the site root (components/...), or '' without an image or when the
	 *  data store lies outside the site root
	 */
	protected static function getImagePath($product) {

		$filename = trim((string) $product->prod_image);

		if ($filename === '') {
			return '';
		}

		// Derived from DIRECTORIES, not from getUrlDataStore(): that URL carries whatever base the current
		// request has, and under the CLI there is none (it comes out as /set/by/console/application/...).
		// The index outlives the request that built it, so it keeps a root-relative path, which also
		// survives a host or subfolder change.
		$root = rtrim(str_replace('\\', '/', KenedoPlatform::p()->getRootDirectory()), '/').'/';
		$file = str_replace('\\', '/', KenedoPlatform::p()->getDirDataStore()).'/public/product_images/'.$filename;

		if (strpos($file, $root) !== 0) {
			return '';
		}

		return substr($file, strlen($root));

	}

	/**
	 * @param int $productId
	 * @return int[] Published lists the product sits in, in list order
	 * @throws Exception
	 */
	protected static function getPublishedListIds($productId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
		SELECT l.`id`
		FROM `#__configbox_xref_list_product` AS x
		INNER JOIN `#__configbox_lists` AS l ON l.`id` = x.`list_id`
		WHERE x.`product_id` = :productId AND l.`published` = '1'
		ORDER BY x.`ordering` ASC, l.`id` ASC", array('productId' => (int) $productId));

		return array_map('intval', (array) $db->loadResultList());

	}

	/**
	 * @param int $productId
	 * @param string $languageTag
	 * @return string[]
	 * @throws Exception
	 */
	protected static function getQuestionTitles($productId, $languageTag) {
		return array_values(self::getStrings(self::STRING_TYPE_QUESTION_TITLE, self::getPublishedQuestionIds($productId), $languageTag));
	}

	/**
	 * The product's questions a visitor can meet: published, on a published page, in page order.
	 *
	 * @param int $productId
	 * @return int[]
	 * @throws Exception
	 */
	protected static function getPublishedQuestionIds($productId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
		SELECT q.`id`
		FROM `#__configbox_questions` AS q
		INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id`
		WHERE p.`product_id` = :productId AND p.`published` = '1' AND q.`published` = 1
		ORDER BY p.`ordering`, q.`ordering`", array('productId' => (int) $productId));

		$ids = array_map('intval', (array) $db->loadResultList());

		return $ids;

	}

	/**
	 * @param int $productId
	 * @param string $languageTag
	 * @return string[]
	 * @throws Exception
	 */
	protected static function getAnswerTitles($productId, $languageTag) {
		return array_values(self::getStrings(self::STRING_TYPE_ANSWER_TITLE, self::getPublishedAnswerIds($productId), $languageTag));
	}

	/**
	 * The published answers of getPublishedQuestionIds()' questions, in configurator order. A disabled
	 * answer is an option the visitor cannot pick - its words must not lead them to the product.
	 *
	 * @param int $productId
	 * @return int[]
	 * @throws Exception
	 */
	protected static function getPublishedAnswerIds($productId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
		SELECT a.`id`
		FROM `#__configbox_answers` AS a
		INNER JOIN `#__configbox_questions` AS q ON q.`id` = a.`question_id`
		INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id`
		WHERE p.`product_id` = :productId AND p.`published` = '1' AND q.`published` = 1 AND a.`published` = 1
		ORDER BY p.`ordering`, q.`ordering`, a.`ordering`", array('productId' => (int) $productId));

		$ids = array_map('intval', (array) $db->loadResultList());

		return $ids;

	}

	/**
	 * @param int $type configbox_strings type
	 * @param int $key Record id
	 * @param string $languageTag
	 * @return string
	 * @throws Exception
	 */
	protected static function getString($type, $key, $languageTag) {
		$strings = self::getStrings($type, array((int) $key), $languageTag);
		return isset($strings[(int) $key]) ? $strings[(int) $key] : '';
	}

	/**
	 * Translated texts of one string type, by record id, in the order of $keys. A text without a
	 * translation is the main language's: that is what the page shows, so it is what has to be found.
	 *
	 * @param int $type configbox_strings type - `key` is only unique within a type
	 * @param int[] $keys
	 * @param string $languageTag
	 * @return string[] id => text, empty texts left out
	 * @throws Exception
	 */
	protected static function getStrings($type, array $keys, $languageTag) {

		$keys = array_values(array_filter(array_map('intval', $keys)));

		if (!count($keys)) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
		SELECT `key`, `text`
		FROM `#__configbox_strings`
		WHERE `type` = :type AND `language_tag` = :languageTag AND `key` IN (:keys)",
			array('type' => (int) $type, 'languageTag' => (string) $languageTag, 'keys' => $keys));

		$byKey = array();

		foreach ((array) $db->loadObjectList() as $row) {
			$byKey[(int) $row->key] = (string) $row->text;
		}

		$fallbackTag = KenedoLanguageHelper::getFallbackLanguageTag($type, $languageTag);
		$missing = array_filter($keys, function ($key) use ($byKey) {
			return trim($byKey[$key] ?? '') === '';
		});

		if ($fallbackTag !== NULL && $missing) {
			$byKey = self::getStrings($type, $missing, $fallbackTag) + $byKey;
		}

		$strings = array();

		foreach ($keys as $key) {
			if (isset($byKey[$key]) && trim($byKey[$key]) !== '') {
				$strings[$key] = $byKey[$key];
			}
		}

		return $strings;

	}

	/**
	 * Markup out, entities decoded, whitespace collapsed.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function toPlainText($text) {

		$text = (string) $text;

		// Block ends become spaces first: strip_tags() alone glues "...oak.<br>Also" into one word, and
		// the index learns a word nobody will ever type.
		$text = preg_replace('@<(br|/p|/div|/li|/td|/th|/h[1-6])[^>]*>@i', ' ', $text);
		$text = strip_tags($text);
		$text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');

		return trim(preg_replace('/\s+/u', ' ', $text));

	}

}
