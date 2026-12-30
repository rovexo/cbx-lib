<?php

use Rovexo\CbxCore\Catalog\Transfer\PackageClassNames;
use Rovexo\CbxCore\Cbx;

defined('CB_VALID_ENTRY') or die();

/**
 * A working copy: a hidden copy of a product that is public, to change in peace. Releasing it writes the changes back
 * under the product's OWN ids, so links, carts, quotes, orders, lists and reviews keep pointing at the same records.
 *
 * It is made of the product transfer: the product is exported and imported as a new, hidden one (a draft, see
 * ConfigboxDraftVisibility). `record_map` remembers which record of the copy stands for which of the product's.
 * Releasing exports the copy and imports it over the product with that map; what was added in the copy gets a new id,
 * what was deleted in it is deleted. The copy goes away with it. Everything of a release is one transaction, and the
 * product is backed up before.
 *
 * The alternative is to change the public product itself, with a backup before each change. Both are possible; while
 * there is a copy, the builder changes that one only.
 *
 * Events: `onAfterCreateWorkingCopy` ($copyProductId, $productId), `onAfterDiscardWorkingCopy` ($copyProductId, $productId).
 */
class ConfigboxBuilderWorkingCopy {

	/** @var object[]|null The working copies there are */
	protected static $rows = null;

	/**
	 * @param int $copyProductId
	 * @return object|null Its row (product_id, copy_product_id, record_map, ...); null where this is no working copy
	 */
	public static function getByCopy($copyProductId) {
		return self::find('copy_product_id', $copyProductId);
	}

	/**
	 * @param int $productId
	 * @return object|null The row of the working copy of this product
	 */
	public static function getByProduct($productId) {
		return self::find('product_id', $productId);
	}

	/** Forgets what this process has read. */
	public static function forget() {
		self::$rows = null;
	}

	/**
	 * For a product list in the builder: a working copy stands in for its product.
	 *
	 * @return string SQL condition on a product's id, safe to combine with AND; '' where nothing is to be left out
	 */
	public static function sqlNotReplaced($alias) {

		if (ConfigboxDraftVisibility::isOn() === false || count(self::getRows()) === 0) {
			return '';
		}

		return " AND `".$alias."`.`id` NOT IN (".implode(',', array_map(function($row) {
			return (int) $row->product_id;
		}, self::getRows())).")";
	}

	/**
	 * @param int      $productId
	 * @param int      $userId         The host's id of the administrator
	 * @param int|null $conversationId
	 * @return int The copy's product id; the one there is, where there is one already
	 * @throws KenedoValidationException
	 */
	public static function create($productId, $userId, $conversationId = null) {

		$productId = (int) $productId;
		$existing = self::getByProduct($productId);

		if ($existing) {
			return (int) $existing->copy_product_id;
		}

		if (ConfigboxDraftVisibility::isDraft('product', $productId)) {
			throw new KenedoValidationException(KText::_('BUILDER_COPY_OF_HIDDEN', 'This product is hidden already, so it needs no working copy.'));
		}

		@set_time_limit(0);
		$drafts = ConfigboxDraftVisibility::getDraftsOfProduct($productId);
		$db = KenedoPlatform::getDb();

		$copyId = self::withPackage($productId, function($package, $filesDir) use ($productId, $drafts, $userId, $conversationId, $db) {

			$db->startTransaction();

			try {

				$result = ConfigboxProductTransferImportHelper::importProduct($package, $filesDir,
					ConfigboxProductTransferImportHelper::MODE_NEW, self::getOwnReferences($package), array(), array('isHidden' => true, 'keepTaxClass' => true));

				$copyId = (int) $result['productId'];

				// Rows of products that are gone meanwhile
				$db->setPreparedQuery("DELETE FROM `#__cbx_builder_working_copy` WHERE `product_id` = ? OR `copy_product_id` = ?", array($productId, $copyId));
				$db->query();

				$row = new stdClass();
				$row->id = null;
				$row->product_id = $productId;
				$row->copy_product_id = $copyId;
				$row->record_map = json_encode(array_map('array_flip', $result['created']));
				$row->segments = json_encode(self::getSegments($package['tree'], $result['created']));
				$row->fingerprint = ConfigboxProductTransferHelper::getFingerprint($productId);
				$row->created_by = (int) $userId;
				$row->created_at = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
				$row->record_hashes = '{}';
				$db->insertObject('#__cbx_builder_working_copy', $row, 'id');

				self::ownCalculations($copyId, $result['created']);

				// The same place in the lists
				$db->setPreparedQuery("
					UPDATE `#__cbx_xref_list_product` AS c
					INNER JOIN `#__cbx_xref_list_product` AS o ON o.`list_id` = c.`list_id` AND o.`product_id` = ?
					SET c.`ordering` = o.`ordering`
					WHERE c.`product_id` = ?", array($productId, $copyId));
				$db->query();

				ConfigboxDraftVisibility::register('product', $copyId, $userId, $conversationId);

				// What the copy starts with, to say later what was changed in it
				ConfigboxDraftVisibility::forgetReadRecords();
				$db->setPreparedQuery("UPDATE `#__cbx_builder_working_copy` SET `record_hashes` = ? WHERE `copy_product_id` = ?", array(json_encode(self::getRecordHashes($copyId)), $copyId));
				$db->query();

				// What was added to the public product and not released yet is hidden in the copy too
				foreach ($drafts as $entity => $ids) {
					$modelClass = self::getModelClass($entity);
					foreach ($ids as $id) {
						if (isset($result['created'][$modelClass][$id])) {
							ConfigboxDraftVisibility::register($entity, $result['created'][$modelClass][$id], $userId, $conversationId);
						}
					}
				}

				$db->commitTransaction();
				self::forget();
				return $copyId;
			}
			catch (Throwable $e) {
				$db->rollbackTransaction();
				throw $e;
			}
		});

		self::afterChange();
		KenedoObserver::triggerEvent('onAfterCreateWorkingCopy', array($copyId, $productId));

		return $copyId;
	}

	/**
	 * Brings a transfer package of a public product into its working copy, which is made where there is none.
	 *
	 * @param array $package
	 * @param string $filesDir
	 * @param array $resolvedReferences
	 * @param int   $userId
	 * @param int|null $conversationId
	 * @return array As ConfigboxProductTransferImportHelper::importProduct(), with the copy's product id
	 */
	public static function import(array $package, $filesDir, array $resolvedReferences, $userId, $conversationId = null) {

		// Every model by its class under the namespace, whichever format the package was written in
		$package = Cbx::get(PackageClassNames::class)->inNewNames($package);

		$productId = (int) $package['productId'];

		if (self::getByProduct($productId)) {
			self::backUp((int) self::getByProduct($productId)->copy_product_id);
		}

		$copyId = self::create($productId, $userId, $conversationId);
		$copyIds = array_map('array_flip', self::decodeByClass(self::getByProduct($productId)->record_map));

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {

			$result = ConfigboxProductTransferImportHelper::importProduct($package, $filesDir,
				ConfigboxProductTransferImportHelper::MODE_EXACT, $resolvedReferences, array(),
				array('isHidden' => true, 'targetIds' => $copyIds, 'uniqueSegments' => true, 'keepTaxClass' => true));

			// What is new in the package keeps its id on release too, where nobody has that id here
			$map = array();

			foreach ($result['created'] as $modelClass => $ids) {
				$taken = self::getTakenIds($modelClass, array_keys(array_diff_key($ids, isset($copyIds[$modelClass]) ? $copyIds[$modelClass] : array())));
				foreach ($ids as $packageId => $id) {
					if (isset($copyIds[$modelClass][$packageId]) || !in_array((int) $packageId, $taken, true)) {
						$map[$modelClass][$id] = (int) $packageId;
					}
				}
			}

			$db->setPreparedQuery("UPDATE `#__cbx_builder_working_copy` SET `record_map` = ?, `segments` = ? WHERE `copy_product_id` = ?",
				array(json_encode($map), json_encode(self::getSegments($package['tree'], $result['created'])), $copyId));
			$db->query();

			self::ownCalculations($copyId, $result['created']);
			ConfigboxDraftVisibility::removeStaleRows();
			$db->commitTransaction();
		}
		catch (Throwable $e) {
			$db->rollbackTransaction();
			self::afterChange();
			throw $e;
		}

		self::afterChange();

		return $result;
	}

	/**
	 * Writes the copy over its product and removes the copy.
	 *
	 * @param int $copyProductId
	 * @return int The product's id
	 * @throws Exception
	 */
	public static function release($copyProductId) {

		$copyProductId = (int) $copyProductId;
		$row = self::getByCopy($copyProductId);

		if (!$row) {
			throw new KenedoValidationException(KText::_('BUILDER_RECORD_GONE', 'That is not there any more. Please reload the page.'));
		}

		// A large product takes a while, and half of it must not happen: the transaction would only undo it
		@set_time_limit(0);

		$productId = (int) $row->product_id;
		self::backUp($productId);

		self::withPackage($copyProductId, function($package, $filesDir) use ($productId, $copyProductId, $row) {

			$db = KenedoPlatform::getDb();
			$targetIds = self::getTargetIds($row);

			$db->setPreparedQuery("SELECT `published` FROM `#__cbx_products` WHERE `id` = ?", array($productId));
			$isPublished = (string) $db->loadResult();

			self::prepareTree($package['tree'], self::decodeByClass($row->segments), $isPublished);

			$calculationClass = self::getClass('ConfigboxModelCalculations');
			$keptCalculations = isset($targetIds[$calculationClass]) ? array_intersect_key($targetIds[$calculationClass], array_flip($package['ownedIds'][\Rovexo\CbxCore\Configurator\Models\CalculationsModel::class] ?? array())) : array();

			$db->startTransaction();

			try {

				ConfigboxProductTransferImportHelper::importProduct($package, $filesDir,
					ConfigboxProductTransferImportHelper::MODE_EXACT, self::getOwnReferences($package), array(), array(
						'targetIds'            => $targetIds,
						'keepTaxClass'         => true,
						'removeCalculationIds' => array_values(array_diff(ConfigboxProductTransferHelper::getCalculationIds($productId), $keptCalculations)),
					));

				self::remove($copyProductId);
				$db->commitTransaction();
			}
			catch (Throwable $e) {
				$db->rollbackTransaction();
				self::afterChange();
				throw $e;
			}
		});

		self::afterChange();

		return $productId;
	}

	/**
	 * Deletes the copy. The product stays as it is.
	 *
	 * @param int $copyProductId
	 * @return int The product's id
	 * @throws Exception
	 */
	public static function discard($copyProductId) {

		$row = self::getByCopy($copyProductId);

		if (!$row) {
			throw new KenedoValidationException(KText::_('BUILDER_RECORD_GONE', 'That is not there any more. Please reload the page.'));
		}

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {
			self::remove((int) $copyProductId);
			$db->commitTransaction();
		}
		catch (Throwable $e) {
			$db->rollbackTransaction();
			self::afterChange();
			throw $e;
		}

		self::afterChange();
		KenedoObserver::triggerEvent('onAfterDiscardWorkingCopy', array((int) $copyProductId, (int) $row->product_id));

		return (int) $row->product_id;
	}

	/**
	 * The address of the same page in the other one of the two: the copy's for the product, the product's for the copy.
	 *
	 * @param int $productId
	 * @param int $pageId    The page looked at, 0 for the first one
	 * @return string '' where the product has no working copy and is none
	 */
	public static function getUrlOfCounterpart($productId, $pageId = 0) {
		$place = self::getCounterpart($productId, $pageId);
		// The builder's start where the shop has no page of it (ConfigboxBuilderAssistant::hasNoShopPage())
		return ConfigboxBuilderAssistant::getUrlOrStart($place);
	}

	/**
	 * @param int $productId
	 * @param int $pageId
	 * @return array|null Place of the same page in the other one of the two, as ConfigboxBuilderAssistant::findPlace()
	 */
	public static function getCounterpart($productId, $pageId = 0) {

		$isCopy = (self::getByCopy($productId) !== null);
		$row = $isCopy ? self::getByCopy($productId) : self::getByProduct($productId);

		if (!$row) {
			return null;
		}

		$map = self::decodeByClass($row->record_map)[self::getModelClass('page')] ?? array();
		$pages = $isCopy ? $map : array_flip($map);
		$counterpart = (int) ($isCopy ? $row->product_id : $row->copy_product_id);
		$pageId = (int) ($pages[(int) $pageId] ?? 0);
		$place = $pageId ? ConfigboxBuilderAssistant::findPlace('page', $pageId) : null;

		// A page can be gone, or sit in another product by now
		return ($place && $place['productId'] === $counterpart) ? $place : ConfigboxBuilderAssistant::findPlace('product', $counterpart);
	}

	/**
	 * For the assistant: which record of the product is which one of the copy.
	 *
	 * @param int $copyProductId
	 * @return array [entity => [id in the product => id in the copy]]
	 */
	public static function getIdsForAssistant($copyProductId) {

		$row = self::getByCopy($copyProductId);
		$map = $row ? self::decodeByClass($row->record_map) : array();
		$ids = array();

		foreach (array('page', 'question', 'answer') as $entity) {
			$ids[$entity] = array_flip($map[self::getModelClass($entity)] ?? array());
		}

		$ids['calculation'] = array_flip($map[self::getClass('ConfigboxModelCalculations')] ?? array());

		return $ids;
	}

	/**
	 * What releasing the copy changes in the product, for the dialog before it.
	 *
	 * @param int $copyProductId
	 * @return array{added: string[], changed: string[], removed: string[], cartRows: int, isProductChanged: bool, price: float|null}|null
	 *         `added` and `removed`: titles of pages, questions and answers. `changed`: of those, of the product and of
	 *         its calculations. `cartRows`: choices in customers' carts that
	 *         go with the removed questions. `isProductChanged`: somebody changed the product since the copy was made.
	 *         `price`: the product's as it is now. Null where this is no working copy.
	 */
	public static function getChanges($copyProductId) {

		$row = self::getByCopy($copyProductId);

		if (!$row) {
			return null;
		}

		$productId = (int) $row->product_id;
		$targetIds = self::getTargetIds($row);
		$before = self::getRecordIds($productId);
		$after = self::getRecordIds((int) $copyProductId);
		$changes = array('added' => array(), 'changed' => self::getChangedTitles((int) $copyProductId, self::decode($row->record_hashes)), 'removed' => array(), 'cartRows' => 0, 'price' => null);
		$removed = array();

		foreach ($after as $entity => $ids) {

			$targets = isset($targetIds[self::getModelClass($entity)]) ? $targetIds[self::getModelClass($entity)] : array();
			$kept = array();

			foreach ($ids as $id) {
				if (isset($targets[$id]) && in_array($targets[$id], $before[$entity], true)) {
					$kept[] = $targets[$id];
				}
				else {
					$changes['added'][] = ConfigboxBuilderAssistant::getTitle($entity, $id);
				}
			}

			$removed[$entity] = array_diff($before[$entity], $kept);

			foreach ($removed[$entity] as $id) {
				$changes['removed'][] = ConfigboxBuilderAssistant::getTitle($entity, $id);
			}
		}

		if ($removed['question']) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_cart_position_configurations` WHERE `question_id` IN (:ids)", array('ids' => array_values($removed['question'])));
			$changes['cartRows'] = (int) $db->loadResult();
		}

		$changes['isProductChanged'] = (ConfigboxProductTransferHelper::getFingerprint($productId) !== $row->fingerprint);

		$check = ConfigboxDraftVisibility::runWith(false, function() use ($productId) {
			return ConfigboxProductVerificationHelper::verify($productId);
		});
		$changes['price'] = isset($check['pricing']['total']['net']) ? (float) $check['pricing']['total']['net'] : null;

		return $changes;
	}

	/**
	 * @param int   $copyProductId
	 * @param array $before As getRecordHashes()
	 * @return string[]
	 */
	protected static function getChangedTitles($copyProductId, array $before) {

		$titles = array();

		foreach (self::getRecordHashes($copyProductId) as $entity => $hashes) {
			foreach ($hashes as $id => $hash) {
				if (isset($before[$entity][$id]) && $before[$entity][$id] !== $hash) {
					$titles[] = ($entity === 'calculation') ? (string) (KenedoModel::getModel('ConfigboxModelCalculations')->getRecord($id)->name ?? '') : ConfigboxBuilderAssistant::getTitle($entity, $id);
				}
			}
		}

		return array_values(array_unique($titles));
	}

	/**
	 * @param int $productId
	 * @return array [entity => [id => hash of the record and what belongs to it alone, like its media]]
	 */
	protected static function getRecordHashes($productId) {

		// The hashes are kept with the working copy and compared later. They are made over the content with the
		// class names as they were before the namespaces, so that a copy made by an older version of the component
		// does not say "changed" for every record. @see ConfigboxProductTransferHelper::getContentForHashes()
		$content = ConfigboxProductTransferHelper::getContentForHashes($productId);
		$entities = array();
		$hashes = array('product' => array(), 'page' => array(), 'question' => array(), 'answer' => array(), 'calculation' => array());

		foreach (array('product', 'page', 'question', 'answer') as $entity) {
			$entities[\Rovexo\CbxCore\Framework\Compat\OldNames::ofCore(self::getModelClass($entity))] = $entity;
		}

		$read = function(array $node) use (&$read, &$hashes, $entities) {

			$rest = array(self::getOwnValues($node));

			foreach (array_merge($node['childRecords'], ...array_values($node['propertyChildEntries'])) as $child) {
				if (isset($entities[$child['modelName']])) {
					$read($child);
				}
				else {
					$rest[] = array(self::getOwnValues($child), $child['childRecords'], $child['propertyChildEntries']);
				}
			}

			$hashes[$entities[$node['modelName']]][(int) $node['record']['id']] = md5((string) json_encode($rest));
		};

		$read($content['tree']);

		foreach ($content['calculations'] as $calculation) {
			$hashes['calculation'][(int) $calculation['record']['id']] = md5((string) json_encode($calculation));
		}

		return $hashes;
	}

	/**
	 * What a record itself holds. An exported one also has what lists show beside it, like the title of its product:
	 * that would make every record of a renamed product a changed one.
	 *
	 * @param array $node With modelName and record, as in a package
	 * @return array
	 */
	protected static function getOwnValues(array $node) {

		$model = KenedoModel::getModel($node['modelName']);
		$values = (array) $model->getDataFromTransferRecord($node['record'], array(), '');

		foreach ($node['propertyFilePaths'] ?? array() as $name => $paths) {
			$values[$name.'-file'] = $paths;
		}

		return $values;
	}

	/**
	 * A backup of a product, among those the assistant makes. Whoever changes the product was asked for the permission
	 * before; the backup asks for none of its own.
	 *
	 * @param int $productId
	 * @throws Exception Where it cannot be written; nothing must be changed then
	 */
	public static function backUp($productId) {
		ConfigboxProductSnapshotHelper::take((int) $productId);
	}

	/**
	 * @param int $productId
	 * @return array{page: int[], question: int[], answer: int[]}
	 */
	protected static function getRecordIds($productId) {

		$db = KenedoPlatform::getDb();
		$ids = array();

		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_pages` WHERE `product_id` = ? ORDER BY `ordering`, `id`", array($productId));
		$ids['page'] = array_map('intval', (array) $db->loadResultList());

		$db->setPreparedQuery("
			SELECT q.`id` FROM `#__cbx_questions` AS q
			INNER JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id`
			WHERE p.`product_id` = ? ORDER BY p.`ordering`, q.`ordering`, q.`id`", array($productId));
		$ids['question'] = array_map('intval', (array) $db->loadResultList());

		$db->setPreparedQuery("
			SELECT a.`id` FROM `#__cbx_answers` AS a
			INNER JOIN `#__cbx_questions` AS q ON q.`id` = a.`question_id`
			INNER JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id`
			WHERE p.`product_id` = ? ORDER BY p.`ordering`, q.`ordering`, a.`ordering`, a.`id`", array($productId));
		$ids['answer'] = array_map('intval', (array) $db->loadResultList());

		return $ids;
	}

	/**
	 * The map of a copy, without ids that another product got meanwhile: those records get new ones.
	 *
	 * @param object $row
	 * @return array [model class => [id in the copy => id in the product]]
	 */
	protected static function getTargetIds($row) {

		$map = self::decodeByClass($row->record_map);

		foreach (ConfigboxProductTransferValidationHelper::getIdsOfOtherProducts((int) $row->product_id, $map) as $modelClass => $ids) {
			$map[$modelClass] = array_diff($map[$modelClass], $ids);
		}

		return $map;
	}

	/**
	 * The copy's records as they go into the product: drafts public, and the addresses the copy had to change because
	 * the product holds them as they were.
	 *
	 * @param array  $node
	 * @param array  $segments    As getSegments()
	 * @param string $isPublished The product's own state, null below the product
	 */
	protected static function prepareTree(array &$node, array $segments, $isPublished = null) {

		$modelClass = $node['modelName'];
		$id = (int) $node['record'][KenedoModel::getModel($modelClass)->getTableKey()];

		if ($isPublished !== null) {
			$node['record']['published'] = $isPublished;
		}
		else {
			foreach (array_keys(ConfigboxDraftVisibility::TABLES) as $entity) {
				if (self::getModelClass($entity) === $modelClass && ConfigboxDraftVisibility::isDraft($entity, $id)) {
					$node['record']['published'] = '1';
				}
			}
		}

		foreach (isset($segments[$modelClass][$id]) ? $segments[$modelClass][$id] : array() as $key => $segment) {
			if ((string) ($node['record'][$key] ?? '') === (string) $segment['copy']) {
				$node['record'][$key] = $segment['product'];
			}
		}

		foreach ($node['childRecords'] as &$childNode) {
			self::prepareTree($childNode, $segments);
		}
		unset($childNode);

		foreach ($node['propertyChildEntries'] as &$entryNodes) {
			foreach ($entryNodes as &$entryNode) {
				self::prepareTree($entryNode, $segments);
			}
			unset($entryNode);
		}
		unset($entryNodes);
	}

	/**
	 * URL segments that are different in the copy: two records cannot have the same address.
	 *
	 * @param array $node    The product's tree
	 * @param array $created [model class => [id in the tree => id in the copy]]
	 * @return array [model class => [id in the copy => [data key => array('product' => ..., 'copy' => ...)]]]
	 */
	protected static function getSegments(array $node, array $created) {

		$found = array();
		$model = KenedoModel::getModel($node['modelName']);
		$properties = $model->getProperties();

		if (isset($properties['label']) && is_a($properties['label'], 'KenedoPropertyTranslatable')) {

			$copyId = $created[$node['modelName']][(int) $node['record'][$model->getTableKey()]];
			$model->forgetRecords();
			$copy = $model->getRecord($copyId);

			foreach (KenedoLanguageHelper::getActiveLanguages() as $language) {

				$key = KenedoLanguageHelper::getTranslationKey('label', $language->tag);
				$ofProduct = (string) ($node['record'][$key] ?? '');
				$ofCopy = (string) ($copy->{$key} ?? '');

				if ($ofProduct !== $ofCopy) {
					$found[$node['modelName']][$copyId][$key] = array('product' => $ofProduct, 'copy' => $ofCopy);
				}
			}
		}

		foreach ($node['childRecords'] as $childNode) {
			$found = array_replace_recursive($found, self::getSegments($childNode, $created));
		}

		return $found;
	}

	/**
	 * References to tax classes, lists, groups and the like: on the same site each is itself.
	 *
	 * @param array $package
	 * @return array [model => [id => id]]
	 */
	protected static function getOwnReferences(array $package) {

		$references = array();

		foreach ($package['externalReferences'] as $reference) {
			if (empty($reference['isPseudo'])) {
				$references[$reference['model']][$reference['id']] = $reference['id'];
			}
		}

		return $references;
	}

	/**
	 * Every calculation of the copy belongs to it, also where the product's belongs to none: so it goes with the copy.
	 *
	 * @param int   $copyProductId
	 * @param array $created
	 */
	protected static function ownCalculations($copyProductId, array $created) {

		$ids = array_values($created[\Rovexo\CbxCore\Configurator\Models\CalculationsModel::class] ?? array());

		if ($ids) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__cbx_calculations` SET `product_id` = :product WHERE `id` IN (:ids)", array('product' => (int) $copyProductId, 'ids' => $ids));
			$db->query();
		}
	}

	/**
	 * @param string $modelClass
	 * @param int[]  $ids
	 * @return int[] Those that exist
	 */
	protected static function getTakenIds($modelClass, array $ids) {

		if (!$ids) {
			return array();
		}

		$model = KenedoModel::getModel($modelClass);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `".$model->getTableKey()."` FROM `".$model->getTableName()."` WHERE `".$model->getTableKey()."` IN (:ids)", array('ids' => $ids));

		return array_map('intval', (array) $db->loadResultList());
	}

	/** @param int $copyProductId */
	protected static function remove($copyProductId) {

		ConfigboxProductDeleteHelper::deleteProducts(array((int) $copyProductId));

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `#__cbx_builder_working_copy` WHERE `copy_product_id` = ?", array((int) $copyProductId));
		$db->query();

		ConfigboxDraftVisibility::removeStaleRows();
	}

	/**
	 * Exports a product and hands over the package and the folder with its files, which are deleted afterwards.
	 *
	 * @param int      $productId
	 * @param callable $work Gets the package (array) and the folder
	 * @return mixed What $work returns
	 */
	protected static function withPackage($productId, callable $work) {

		ConfigboxDraftVisibility::forgetReadRecords();

		$dir = ConfigboxProductTransferJobHelper::getJobDir(bin2hex(random_bytes(24)));

		if (!mkdir($dir, 0755, true) && !is_dir($dir)) {
			throw KenedoSystemException::logged('The folder "'.$dir.'" for a working copy could not be made.');
		}

		try {
			ConfigboxProductTransferHelper::exportProducts(array((int) $productId), $dir.'/package.zip');
			ConfigboxProductTransferHelper::extractFiles($dir.'/package.zip', $dir.'/files');
			return $work(ConfigboxProductTransferHelper::readProductPackage($dir.'/package.zip', (int) $productId), $dir.'/files');
		}
		finally {
			ConfigboxProductTransferJobHelper::removeDirectory($dir);
		}
	}

	protected static function afterChange() {
		ConfigboxDraftVisibility::forgetReadRecords();
		ConfigboxCacheHelper::purgeCache();
	}

	/**
	 * @param string $entity Key of ConfigboxDraftVisibility::TABLES
	 * @return string The class of its model on this site, '' for an entity that is not part of a product
	 */
	protected static function getModelClass($entity) {
		return isset(ConfigboxBuilderRelease::MODELS[$entity]) ? self::getClass(ConfigboxBuilderRelease::MODELS[$entity]) : '';
	}

	/**
	 * @param string $modelName
	 * @return string
	 */
	protected static function getClass($modelName) {
		return \Rovexo\CbxCore\Framework\Compat\NewNames::ofCore(KenedoModel::getModel($modelName));
	}

	/**
	 * A kept map whose keys are model classes (`record_map`, `segments`), keyed by the classes under the namespace.
	 * A working copy that was made before the component named its classes that way has the names from before in
	 * its row (ConfigboxModelPages); both forms are read. @see \Rovexo\CbxCore\Framework\Compat\NewNames::inKeys()
	 *
	 * @param string $json
	 * @return array
	 */
	protected static function decodeByClass($json) {
		return \Rovexo\CbxCore\Framework\Compat\NewNames::inKeys(self::decode($json));
	}

	/**
	 * @param string $json
	 * @return array
	 */
	protected static function decode($json) {
		return (array) json_decode((string) $json, true);
	}

	/**
	 * @param string $column
	 * @param int    $productId
	 * @return object|null
	 */
	protected static function find($column, $productId) {

		foreach (self::getRows() as $row) {
			if ((int) $row->{$column} === (int) $productId) {
				return $row;
			}
		}

		return null;
	}

	/** @return object[] Copies whose product and copy both exist: either can be deleted in the back office */
	protected static function getRows() {

		if (self::$rows === null) {

			self::$rows = array();

			if (ConfigboxUpdateHelper::tableExists('#__cbx_builder_working_copy')) {
				$db = KenedoPlatform::getDb();
				$db->setQuery("
					SELECT w.* FROM `#__cbx_builder_working_copy` AS w
					INNER JOIN `#__cbx_products` AS p ON p.`id` = w.`product_id`
					INNER JOIN `#__cbx_products` AS c ON c.`id` = w.`copy_product_id` AND c.`published` = '0'");
				self::$rows = (array) $db->loadObjectList();
			}
		}

		return self::$rows;
	}

}
