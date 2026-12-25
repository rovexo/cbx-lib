<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The two things the builder's "Point at it" does by itself, without the assistant: moving a page, a question, an
 * answer or a product up, and deleting it. Everything else is asked of the assistant or done in the back office.
 */
class ConfigboxBuilderRecords {

	/** Entity => table, the column of what it is in, model */
	const TABLES = array(
		'page'     => array('#__configbox_pages', 'product_id', 'ConfigboxModelPages'),
		'question' => array('#__configbox_questions', 'page_id', 'ConfigboxModelQuestions'),
		'answer'   => array('#__configbox_answers', 'question_id', 'ConfigboxModelAnswers'),
	);

	/** Entity => the one it contains */
	const CHILDREN = array('page' => 'question', 'question' => 'answer');

	/**
	 * @param string $entity
	 * @return bool Whether it can be moved and deleted here
	 */
	public static function isMovable($entity) {
		return $entity === 'product' || isset(self::TABLES[$entity]);
	}

	/**
	 * @param string $entity Key of TABLES, or "product"
	 * @param int    $id
	 * @param int    $listId For a product: the list it is moved in
	 * @return bool Whether there was something above it
	 * @throws KenedoValidationException
	 */
	public static function moveUp($entity, $id, $listId = 0) {

		if ($entity === 'product') {
			return self::moveProductUp((int) $id, (int) $listId);
		}

		$siblings = self::getSiblings($entity, $id);
		self::assertNotReplaced($entity, $id);
		$position = array_search((int) $id, $siblings, true);

		if (!$position) {
			return false;
		}

		$siblings[$position] = $siblings[$position - 1];
		$siblings[$position - 1] = (int) $id;

		// All of them get a new number: records made one after the other can share one
		$ordering = array();
		foreach ($siblings as $index => $siblingId) {
			$ordering[$siblingId] = ($index + 1) * 10;
		}

		KenedoModel::getModel(self::TABLES[$entity][2])->storeOrdering($ordering);
		ConfigboxCacheHelper::purgeCache();

		return true;
	}

	/**
	 * Deletes a record with everything in it. The product is backed up before, unless visitors do not see the record.
	 *
	 * @param string $entity Key of TABLES, or "product"
	 * @param int    $id
	 * @throws Exception Where something else refers to it, say a rule
	 */
	public static function delete($entity, $id) {

		$id = (int) $id;
		$place = ConfigboxBuilderAssistant::findPlace($entity, $id);

		if (!$place || self::isMovable($entity) === false) {
			throw new KenedoValidationException(KText::_('BUILDER_RECORD_GONE', 'That is not there any more. Please reload the page.'));
		}

		if ($entity === 'product' && ConfigboxBuilderWorkingCopy::getByCopy($id)) {
			ConfigboxBuilderWorkingCopy::discard($id);
			return;
		}

		self::assertNotReplaced($entity, $id);

		if (!ConfigboxBuilderAssistant::isHidden($entity, $id)) {
			ConfigboxBuilderWorkingCopy::backUp($place['productId']);
		}

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {

			if ($entity === 'product') {
				ConfigboxProductDeleteHelper::deleteProducts(array($id));
			}
			else {
				self::deleteWithChildren($entity, $id);
			}

			ConfigboxDraftVisibility::removeStaleRows();
			$db->commitTransaction();
		}
		catch (Throwable $e) {
			$db->rollbackTransaction();
			ConfigboxDraftVisibility::forgetReadRecords();
			throw $e;
		}

		ConfigboxDraftVisibility::forgetReadRecords();
		ConfigboxCacheHelper::purgeCache();
	}

	/**
	 * While a product has a working copy, that one is changed: releasing it would undo changes made here.
	 *
	 * @param string $entity
	 * @param int    $id
	 * @throws KenedoValidationException
	 */
	protected static function assertNotReplaced($entity, $id) {

		$place = ConfigboxBuilderAssistant::findPlace($entity, (int) $id);

		if ($place && ConfigboxBuilderWorkingCopy::getByProduct($place['productId'])) {
			throw new KenedoValidationException(KText::_('BUILDER_HAS_COPY', 'There is a working copy of this product. Please change that one, or discard it first.'));
		}
	}

	/**
	 * Records that go together do not keep each other: a rule of one question may name another of the same page.
	 *
	 * @param string $entity Key of TABLES
	 * @param int    $id
	 */
	protected static function deleteWithChildren($entity, $id) {

		$db = KenedoPlatform::getDb();
		$levels = array($entity => array((int) $id));
		$parent = $entity;

		while (isset(self::CHILDREN[$parent])) {

			$child = self::CHILDREN[$parent];
			$levels[$child] = array();

			if ($levels[$parent]) {
				list($table, $column) = self::TABLES[$child];
				$db->setPreparedQuery("SELECT `id` FROM `".$table."` WHERE `".$column."` IN (:ids)", array('ids' => $levels[$parent]));
				$levels[$child] = array_map('intval', (array) $db->loadResultList());
			}

			$parent = $child;
		}

		$scope = array();

		foreach ($levels as $level => $ids) {
			$scope[self::TABLES[$level][2]] = $ids;
		}

		KenedoModel::beginDeletionScope($scope);

		try {
			foreach (array_reverse($levels, true) as $level => $ids) {
				if ($ids) {
					KenedoModel::getModel(self::TABLES[$level][2])->delete($ids);
				}
			}
		}
		finally {
			KenedoModel::endDeletionScope();
		}
	}

	/**
	 * Moves a product before the one SHOWN above it: a list can contain products that nobody sees. A working copy and
	 * its product move together, because the product takes the copy's place when it is released.
	 *
	 * @param int $id
	 * @param int $listId
	 * @return bool
	 * @throws KenedoValidationException
	 */
	protected static function moveProductUp($id, $listId) {

		$shown = array_map('intval', array_values(ConfigboxAssignmentsHelper::getListProductIds($listId)));
		$position = array_search($id, $shown, true);

		if ($position === false) {
			throw new KenedoValidationException(KText::_('BUILDER_RECORD_GONE', 'That is not there any more. Please reload the page.'));
		}

		if ($position === 0) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `product_id` FROM `#__configbox_xref_list_product` WHERE `list_id` = ? ORDER BY `ordering`, `product_id`", array($listId));
		$all = array_map('intval', (array) $db->loadResultList());

		$moved = array_values(array_intersect($all, self::withCounterpart($id)));
		$rest = array_values(array_diff($all, $moved));
		$above = array_keys(array_intersect($rest, self::withCounterpart($shown[$position - 1])));
		array_splice($rest, min($above), 0, $moved);

		$db->startTransaction();

		try {
			foreach ($rest as $index => $productId) {
				$db->setPreparedQuery("UPDATE `#__configbox_xref_list_product` SET `ordering` = ? WHERE `list_id` = ? AND `product_id` = ?", array(($index + 1) * 10, $listId, $productId));
				$db->query();
			}
			$db->commitTransaction();
		}
		catch (Throwable $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		ConfigboxAssignmentsHelper::forgetForTable('#__configbox_xref_list_product');
		ConfigboxCacheHelper::purgeCache();

		return true;
	}

	/**
	 * @param int $productId
	 * @return int[] The product, and its working copy or the product it is the copy of
	 */
	protected static function withCounterpart($productId) {

		$row = ConfigboxBuilderWorkingCopy::getByCopy($productId) ?: ConfigboxBuilderWorkingCopy::getByProduct($productId);

		return $row ? array((int) $row->product_id, (int) $row->copy_product_id) : array((int) $productId);
	}

	/**
	 * @param string $entity
	 * @param int    $id
	 * @return int[] The record and the ones beside it, in their order
	 * @throws KenedoValidationException Where there is no such record
	 */
	protected static function getSiblings($entity, $id) {

		if (isset(self::TABLES[$entity])) {

			list($table, $column) = self::TABLES[$entity];

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("
				SELECT s.`id` FROM `".$table."` AS s
				INNER JOIN `".$table."` AS r ON r.`".$column."` = s.`".$column."`
				WHERE r.`id` = ? ORDER BY s.`ordering`, s.`id`", array((int) $id));
			$siblings = array_map('intval', (array) $db->loadResultList());

			if (count($siblings)) {
				return $siblings;
			}
		}

		throw new KenedoValidationException(KText::_('BUILDER_RECORD_GONE', 'That is not there any more. Please reload the page.'));
	}

}
