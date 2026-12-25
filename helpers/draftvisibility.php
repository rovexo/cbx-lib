<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Drafts: what the storefront builder added and nobody released yet - and which requests may see it.
 *
 * A draft is a record with `published` = 0 AND a row in #__cbx_builder_draft. Being unpublished is what keeps it from
 * the public: every list, search, API and agent leaves it out without knowing about drafts. The row tells it from a
 * record the store switched off itself, which stays off for everybody.
 *
 * A request of the builder (ConfigboxBuilderSession) sees drafts AS IF THEY WERE PUBLISHED. Three seams do that:
 *
 *   sqlVisible()     the condition on `published` in a query of the storefront
 *   present()        a loaded draft says published = 1, so that the many checks of `->published` need no change
 *   the cache        such a request reads and writes keys of its own (ConfigboxCacheHelper), so nothing it read can
 *                    reach a visitor
 *
 * A draft cannot be bought by anybody, the builder included: assertReleased().
 *
 * The back office's editors that NAME catalog records through the storefront's reading path (the rule editor, the
 * calculation editor, a rule's text in a list or form) run in runShowingEverything(): every record counts as there,
 * published or not, so a product that is still being built shows its questions and answers by name.
 *
 * @see ConfigboxBuilderSession
 */
class ConfigboxDraftVisibility {

	/** Entity (its name in the entity API and the MCP tools) => table. These are the records that can be drafts. */
	const TABLES = array(
		'product'       => '#__configbox_products',
		'product-list'  => '#__configbox_lists',
		'page'          => '#__configbox_pages',
		'question'      => '#__configbox_questions',
		'answer'        => '#__configbox_answers',
		'product-media' => '#__configbox_product_media',
	);

	/** @var bool|null What runWith() set, null outside of it */
	protected static $forced = null;

	/** @var bool Whether runShowingEverything() is running: every record counts as published */
	protected static $showsEverything = false;

	/** @var int The product runAsReleased() is about, 0 outside of it */
	protected static $releasedProductId = 0;

	/** @var bool Whether isOn() is asking right now (what it asks reads the cache, which asks isOn()) */
	protected static $isAsking = false;

	/** @var array<string, array<int, bool>>|null entity => record id => true */
	protected static $drafts = null;

	/**
	 * Whether this request sees drafts: one of a builder session on the storefront. The back office, the console and
	 * the APIs work with the records as they are.
	 *
	 * @return bool
	 */
	public static function isOn() {

		if (self::$forced !== null) {
			return self::$forced;
		}

		if (self::$isAsking) {
			return false;
		}

		self::$isAsking = true;

		try {
			return ConfigboxBuilderSession::isActive();
		}
		finally {
			self::$isAsking = false;
		}
	}

	/**
	 * Runs $work with drafts shown or hidden, whatever the request is - say to verify a draft product from the back
	 * office. What was read before does not carry over, in either direction.
	 *
	 * @param bool     $showDrafts
	 * @param callable $work
	 * @return mixed What $work returns
	 */
	public static function runWith($showDrafts, callable $work) {

		if (self::isOn() === (bool) $showDrafts) {
			return $work();
		}

		$before = self::$forced;
		self::$forced = (bool) $showDrafts;
		self::forgetReadRecords();

		try {
			return $work();
		}
		finally {
			self::$forced = $before;
			self::forgetReadRecords();
		}
	}

	/**
	 * Runs $work as if a product were released, although it is switched off: a check of a product somebody is still
	 * building. Without this it has no questions and no price, and every check of it says so.
	 *
	 * @param int      $productId
	 * @param callable $work
	 * @return mixed What $work returns
	 */
	public static function runAsReleased($productId, callable $work) {

		$record = KenedoModel::getModel('ConfigboxModelProducts')->getRecord((int) $productId);

		if (!$record || !empty($record->published)) {
			return $work();
		}

		$before = array(self::$forced, self::$releasedProductId);
		self::$forced = true;
		self::$releasedProductId = (int) $productId;
		self::forgetReadRecords();

		try {
			return $work();
		}
		finally {
			list(self::$forced, self::$releasedProductId) = $before;
			self::forgetReadRecords();
		}
	}

	/**
	 * Runs $work seeing every product, page, question and answer as if it were published - unpublished ones and drafts
	 * included. For the back office's editors, which name the records a rule or a formula refers to through the same
	 * reading path the storefront uses (ConfigboxQuestion, ConfigboxCacheHelper, ConfigboxAssignmentsHelper): without
	 * this, a rule in a product that is not published yet names each of its questions "[deleted question #id]", and the
	 * rule editor offers no conditions at all.
	 *
	 * Never for anything a customer gets to see or buy. Within it the cache reads and writes keys of its own, and what
	 * was read before does not carry over in either direction. Nested calls run $work as they are.
	 *
	 * @param callable $work
	 * @return mixed What $work returns
	 */
	public static function runShowingEverything(callable $work) {

		if (self::$showsEverything) {
			return $work();
		}

		$before = array(self::$forced, self::$releasedProductId);
		self::$forced = true;
		self::$releasedProductId = 0;
		self::$showsEverything = true;
		self::forgetReadRecords();

		try {
			return $work();
		}
		finally {
			self::$showsEverything = false;
			list(self::$forced, self::$releasedProductId) = $before;
			self::forgetReadRecords();
		}
	}

	/**
	 * @return string What the cache puts before a key, so that no other request reads what this one sees
	 */
	public static function getCacheKeyPrefix() {

		if (self::$showsEverything) {
			return 'everything.';
		}

		return self::isOn() ? 'withdrafts.'.(self::$releasedProductId ? 'released_'.self::$releasedProductId.'.' : '') : '';
	}

	/**
	 * The condition "this record is there for whoever asks".
	 *
	 * @param string $entity Key of TABLES
	 * @param string $alias  The table's alias in the query
	 * @return string SQL, safe to combine with AND
	 */
	public static function sqlVisible($entity, $alias) {

		if (self::$showsEverything) {
			return "1 = 1";
		}

		$published = "`".$alias."`.`published` = '1'";

		if (self::isOn() == false) {
			return $published;
		}

		if ($entity === 'product' && self::$releasedProductId) {
			$published .= " OR `".$alias."`.`id` = ".self::$releasedProductId;
		}

		return "(".$published." OR `".$alias."`.`id` IN (SELECT `record_id` FROM `#__cbx_builder_draft` WHERE `entity` = '".$entity."'))";
	}

	/**
	 * A record as this request sees it: a draft counts as published in the builder, everything else stays as it is.
	 *
	 * @param string      $entity Key of TABLES
	 * @param object|null $record
	 * @return object|null The same record
	 */
	public static function present($entity, $record) {

		$isReleased = ($record && (self::$showsEverything || ($entity === 'product' && self::$releasedProductId === (int) $record->id)));

		if ($record && empty($record->published) && self::isOn() && ($isReleased || self::isDraft($entity, (int) $record->id))) {
			$record->published = '1';
		}

		return $record;
	}

	/**
	 * present() for a list of records, without the ones this request does not see.
	 *
	 * @param string   $entity Key of TABLES
	 * @param object[] $records
	 * @return object[] Keys kept
	 */
	public static function filterVisible($entity, array $records) {

		return array_filter($records, function($record) use ($entity) {
			return !empty(self::present($entity, $record)->published);
		});
	}

	/**
	 * @param string $entity product, page, question or answer
	 * @return int[] The records of that kind that are drafts
	 */
	public static function getDraftIds($entity) {
		$drafts = self::getDrafts();
		return isset($drafts[$entity]) ? array_map('intval', array_keys($drafts[$entity])) : array();
	}

	/**
	 * @param string $entity Key of TABLES
	 * @param int    $recordId
	 * @return bool Whether the builder added it and it was not released
	 */
	public static function isDraft($entity, $recordId) {
		$drafts = self::getDrafts();
		return isset($drafts[$entity][(int) $recordId]);
	}

	/**
	 * Whether to answer as if a record did not exist: it is a draft and this request may not see it. For the places
	 * that load a record by an id from the request and do not look at `published`.
	 *
	 * @param string      $entity Key of TABLES
	 * @param object|null $record
	 * @return bool
	 */
	public static function isHidden($entity, $record) {
		return ($record && empty(self::present($entity, $record)->published) && self::isDraft($entity, (int) $record->id));
	}

	/**
	 * Remembers a new record as a draft. The caller has stored it unpublished.
	 *
	 * @param string   $entity         Key of TABLES
	 * @param int      $recordId
	 * @param int      $userId         The host's id of the administrator
	 * @param int|null $conversationId The assistant's conversation
	 * @throws Exception
	 */
	public static function register($entity, $recordId, $userId, $conversationId = null) {

		if (isset(self::TABLES[$entity]) == false) {
			throw new Exception('Records of the kind "'.$entity.'" cannot be drafts.');
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			INSERT INTO `#__cbx_builder_draft` (`entity`, `record_id`, `product_id`, `conversation_id`, `created_by`, `created_at`)
			VALUES (:entity, :record, :product, :conversation, :user, :now)
			ON DUPLICATE KEY UPDATE `product_id` = VALUES(`product_id`)", array(
			'entity'       => $entity,
			'record'       => (int) $recordId,
			'product'      => self::findProductId($entity, (int) $recordId),
			'conversation' => $conversationId ? (int) $conversationId : null,
			'user'         => (int) $userId,
			'now'          => KenedoTimeHelper::getFormattedOnly('now', 'datetime'),
		));
		$db->query();

		self::forgetReadRecords();
		ConfigboxCacheHelper::purgeCache();
	}

	/**
	 * Forgets the rows of records that are gone or were published by hand. The builder calls it after a deletion.
	 */
	public static function removeStaleRows() {

		$db = KenedoPlatform::getDb();

		foreach (self::TABLES as $entity => $table) {
			$db->setPreparedQuery("
				DELETE d FROM `#__cbx_builder_draft` AS d
				LEFT JOIN `".$table."` AS r ON r.`id` = d.`record_id`
				WHERE d.`entity` = :entity AND (r.`id` IS NULL OR r.`published` = '1')", array('entity' => $entity));
			$db->query();
		}

		self::forgetReadRecords();
	}

	/**
	 * What is still a draft in a product: rows of records deleted or published by hand meanwhile do not count.
	 *
	 * @param int $productId
	 * @return array<string, int[]> entity => record ids, entities without a draft left out
	 */
	public static function getDraftsOfProduct($productId) {

		$db = KenedoPlatform::getDb();
		$found = array();

		foreach (self::TABLES as $entity => $table) {

			$db->setPreparedQuery("
				SELECT r.`id`
				FROM `#__cbx_builder_draft` AS d
				INNER JOIN `".$table."` AS r ON r.`id` = d.`record_id`
				WHERE d.`entity` = :entity AND d.`product_id` = :product AND r.`published` = '0'
				ORDER BY r.`id`", array('entity' => $entity, 'product' => (int) $productId));
			$ids = array_map('intval', (array) $db->loadResultList());

			if (count($ids)) {
				$found[$entity] = $ids;
			}
		}

		return $found;
	}

	/**
	 * Refuses to sell what is not released. Two cases: the product itself is a draft (refused for everybody), and a
	 * builder request configured a public product that has unreleased parts (its selections may name them).
	 *
	 * @param int $productId
	 * @throws KenedoValidationException
	 */
	public static function assertReleased($productId) {

		$drafts = self::getDrafts();

		// The usual store and the usual product: nothing to ask the database about
		if (count($drafts) === 0) {
			return;
		}

		$draftsOfProduct = self::getDraftsOfProduct($productId);

		if (isset($draftsOfProduct['product']) || (count($draftsOfProduct) && self::isOn())) {
			throw new KenedoValidationException(KText::_('BUILDER_NOT_RELEASED', 'This product is not released yet, so it cannot go into the cart or a quote.'));
		}
	}

	/** Forgets the drafts and every catalog record this process has read. */
	public static function forgetReadRecords() {
		self::$drafts = null;
		ConfigboxBuilderWorkingCopy::forget();
		ConfigboxMcpHelper::forgetCachesBetweenToolCalls();
		KenedoModel::getModel('ConfigboxModelConfiguratorpage')->forgetMemoizedData();
	}

	/** @return array<string, array<int, bool>> entity => record id => true */
	protected static function getDrafts() {

		if (self::$drafts === null) {

			self::$drafts = array();

			// Carts ask on every store, also on one whose updates are held up
			if (ConfigboxUpdateHelper::tableExists('#__cbx_builder_draft') == false) {
				return self::$drafts;
			}

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `entity`, `record_id` FROM `#__cbx_builder_draft`");

			foreach ((array) $db->loadAssocList() as $row) {
				self::$drafts[$row['entity']][(int) $row['record_id']] = true;
			}
		}

		return self::$drafts;
	}

	/**
	 * @param string $entity Key of TABLES
	 * @param int    $recordId
	 * @return int|null The product a record belongs to, null for a product list
	 */
	protected static function findProductId($entity, $recordId) {

		$queries = array(
			'product'       => "SELECT `id` FROM `#__configbox_products` WHERE `id` = ?",
			'page'          => "SELECT `product_id` FROM `#__configbox_pages` WHERE `id` = ?",
			'question'      => "SELECT p.`product_id` FROM `#__configbox_questions` AS q INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id` WHERE q.`id` = ?",
			'answer'        => "SELECT p.`product_id` FROM `#__configbox_answers` AS a INNER JOIN `#__configbox_questions` AS q ON q.`id` = a.`question_id` INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id` WHERE a.`id` = ?",
			'product-media' => "SELECT `product_id` FROM `#__configbox_product_media` WHERE `id` = ?",
		);

		if (isset($queries[$entity]) == false) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery($queries[$entity], array($recordId));
		$productId = (int) $db->loadResult();

		return $productId ? $productId : null;
	}

}
