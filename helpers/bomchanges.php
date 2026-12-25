<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The change log of a materials list, and the product's revision counter.
 *
 * Every store and delete of a row or a group writes one log line with the record before and after,
 * and bumps the product's `bom_revision`. The revision is what a frozen order line carries, so "which
 * version of the list produced this order" has an answer; the log is the only audit a BOM error
 * has - and a BOM error is found by production, weeks later, by someone who was not in the room.
 *
 * The hooks run INSIDE the model's store()/delete() transaction, so a log line and its change land
 * together or not at all.
 */
class ConfigboxBomChangesHelper {

	/**
	 * @var array<string, object> Records read in canDelete(), keyed by model name and id, so
	 *                            afterDelete() still knows what went.
	 */
	protected static $rememberedBeforeDelete = array();

	/**
	 * Which columns of a record are worth logging: everything a property owns in the base table,
	 * minus the display-value aliases the joins add.
	 *
	 * @param KenedoModel $model
	 * @param object|null $record
	 * @return array
	 */
	protected static function snapshot($model, $record) {

		if (!$record) {
			return array();
		}

		$data = array();

		foreach ($model->getProperties() as $name => $property) {

			if ($property->getStorageKind() !== 'column') {
				continue;
			}

			if (property_exists($record, $name)) {
				$data[$name] = $record->{$name};
			}

		}

		return $data;

	}

	/**
	 * What the models call a record in the log: row, group, reference.
	 *
	 * @param KenedoModel $model
	 * @return string
	 */
	protected static function recordTypeOf($model) {

		$map = array(
			'bomitems'            => 'row',
			'bomgroups'           => 'group',
			'bomreferenceconfigs' => 'reference',
			'bomitemattributes'   => 'attribute',
		);

		$name = $model->getModelName();

		return isset($map[$name]) ? $map[$name] : $name;

	}

	/**
	 * Called from afterStore(): the record as it is now is the "after"; the "before" is what
	 * KenedoController::store() seeded the request from, which the model cannot hand us - so an
	 * update's "before" is the last log line's "after" for the same record, and the first ever
	 * update of a record with no line has none. Cheap, and right often enough for an audit.
	 *
	 * @param KenedoModel $model
	 * @param int $id
	 * @param bool $wasInsert
	 * @return void
	 */
	public static function recordStore($model, $id, $wasInsert) {

		$model->forgetRecord($id);
		$record = $model->getRecord($id);

		if (!$record) {
			return;
		}

		$productId = self::productIdOf($model, $record);

		if (!$productId) {
			return;
		}

		$after = self::snapshot($model, $record);
		$before = $wasInsert ? array() : self::lastAfter($productId, self::recordTypeOf($model), $id);

		self::write($productId, self::recordTypeOf($model), $id, $wasInsert ? 'create' : 'update', self::summarise($model, $record, $wasInsert ? 'create' : 'update'), $before, $after);

	}

	/**
	 * Called from canDelete(), while the record can still be read.
	 *
	 * @param KenedoModel $model
	 * @param int $id
	 * @return void
	 */
	public static function rememberBeforeDelete($model, $id) {

		$record = $model->getRecord($id);

		if ($record) {
			self::$rememberedBeforeDelete[$model->getModelName().':'.intval($id)] = $record;
		}

	}

	/**
	 * The product of a record remembered for deletion - for whoever needs it after the record is
	 * gone, such as the reference run.
	 *
	 * @param KenedoModel $model
	 * @param int $id
	 * @return int 0 when nothing was remembered
	 */
	public static function productIdOfRemembered($model, $id) {

		$key = $model->getModelName().':'.intval($id);

		if (!isset(self::$rememberedBeforeDelete[$key])) {
			return 0;
		}

		return self::productIdOf($model, self::$rememberedBeforeDelete[$key]);

	}

	/**
	 * Called from afterDelete().
	 *
	 * @param KenedoModel $model
	 * @param int $id
	 * @return void
	 */
	public static function recordDelete($model, $id) {

		$key = $model->getModelName().':'.intval($id);

		if (!isset(self::$rememberedBeforeDelete[$key])) {
			return;
		}

		$record = self::$rememberedBeforeDelete[$key];
		unset(self::$rememberedBeforeDelete[$key]);

		$productId = self::productIdOf($model, $record);

		if (!$productId) {
			return;
		}

		self::write($productId, self::recordTypeOf($model), $id, 'delete', self::summarise($model, $record, 'delete'), self::snapshot($model, $record), array());

	}

	/**
	 * A change to the list's own settings on the product (status, configuration code).
	 *
	 * @param int $productId
	 * @param string $summary
	 * @param array $before
	 * @param array $after
	 * @return void
	 */
	public static function recordProductChange($productId, $summary, array $before, array $after) {
		self::write($productId, 'product', $productId, 'update', $summary, $before, $after);
	}

	/**
	 * @param KenedoModel $model
	 * @param object $record
	 * @return int
	 */
	protected static function productIdOf($model, $record) {

		if (!empty($record->product_id)) {
			return (int) $record->product_id;
		}

		if (!empty($record->bom_item_id)) {
			$row = KenedoModel::getModel('ConfigboxModelBomItems')->getRecord((int) $record->bom_item_id);
			return $row ? (int) $row->product_id : 0;
		}

		return 0;

	}

	/**
	 * @param KenedoModel $model
	 * @param object $record
	 * @param string $action
	 * @return string
	 */
	protected static function summarise($model, $record, $action) {

		$verbs = array(
			'create' => KText::_('Added'),
			'update' => KText::_('Changed'),
			'delete' => KText::_('Removed'),
		);

		return $verbs[$action].' '.$model->describeRecord($record);

	}

	/**
	 * @param int $productId
	 * @param string $recordType
	 * @param int $recordId
	 * @return array
	 */
	protected static function lastAfter($productId, $recordType, $recordId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `after` FROM `#__configbox_bom_changes` WHERE `product_id` = :product AND `record_type` = :type AND `record_id` = :record ORDER BY `id` DESC LIMIT 1", array(
			'product' => (int) $productId,
			'type'    => $recordType,
			'record'  => (int) $recordId,
		));
		$json = $db->loadResult();

		$data = $json ? json_decode($json, true) : null;

		return is_array($data) ? $data : array();

	}

	/**
	 * @param int $productId
	 * @param string $recordType
	 * @param int $recordId
	 * @param string $action
	 * @param string $summary
	 * @param array $before
	 * @param array $after
	 * @return void
	 */
	protected static function write($productId, $recordType, $recordId, $action, $summary, array $before, array $after) {

		$db = KenedoPlatform::getDb();

		$db->setQuery("UPDATE `#__configbox_products` SET `bom_revision` = `bom_revision` + 1 WHERE `id` = ".intval($productId));
		$db->query();

		$db->setQuery("SELECT `bom_revision` FROM `#__configbox_products` WHERE `id` = ".intval($productId));
		$revision = (int) $db->loadResult();

		$line = new stdClass();
		$line->product_id = (int) $productId;
		$line->revision = $revision;
		$line->record_type = $recordType;
		$line->record_id = (int) $recordId;
		$line->action = $action;
		$line->summary = mb_substr($summary, 0, 500);
		$line->before = count($before) ? json_encode($before) : NULL;
		$line->after = count($after) ? json_encode($after) : NULL;
		$line->user_id = ConfigboxBackOfficeAccounts::getCurrentUserId() ?: NULL;
		$line->changed_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');

		$db->insertObject('#__configbox_bom_changes', $line, 'id');

		// The product record is memoised; whoever reads bom_revision next must see the bump.
		KenedoModel::getModel('ConfigboxModelProducts')->forgetRecord($productId);

	}

	/**
	 * The product's current revision.
	 *
	 * @param int $productId
	 * @return int
	 */
	public static function getRevision($productId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `bom_revision` FROM `#__configbox_products` WHERE `id` = ".intval($productId));
		return (int) $db->loadResult();
	}

}
