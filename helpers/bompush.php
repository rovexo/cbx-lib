<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Handing an order's frozen materials to the ERP: the one canonical document, the sources that
 * can take it, the record of every attempt. The document is the same whoever carries it - a REST
 * source's push, a download, a later webhook - so an ERP integration is written once.
 *
 * @see ConfigboxPartSource::pushOrderMaterials
 * @see ConfigboxBomHelper::getFrozenMaterialsOfOrder
 */
class ConfigboxBomPushHelper {

	const STATUS_OK = 'ok';
	const STATUS_FAILED = 'failed';

	const TRIGGER_MANUAL = 'manual';
	const TRIGGER_STATUS = 'status';
	const TRIGGER_API = 'api';

	/**
	 * The order-materials document: the order and who it is for, each position with its
	 * configuration code and its lines (the ERP's own id next to the part number, quantity, unit,
	 * revision, cut, attributes), the purchasing list over the order, the totals, and an
	 * idempotency key that changes only when the lines do - so an ERP that keys on it never
	 * books the same order twice, and a corrected list arrives as a new document.
	 *
	 * @param int $orderId
	 * @return array
	 * @throws KenedoValidationException when the order does not exist or carries no materials
	 */
	public static function getOrderMaterialsDocument($orderId) {

		$orderId = (int) $orderId;
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id`, `created_on`, `status`, `store_id`, `user_id` FROM `#__cbcheckout_order_records` WHERE `id` = ".$orderId);
		$order = $db->loadAssoc();

		if (!$order) {
			throw new KenedoValidationException(KText::sprintf('There is no order with ID %s.', $orderId));
		}

		$frozen = ConfigboxBomHelper::getFrozenMaterialsOfOrder($orderId);

		if (!$frozen['hasLines']) {
			throw new KenedoValidationException(KText::sprintf('Order %s carries no materials - the products had no ready materials list when it was placed.', $orderId));
		}

		$db->setQuery("SELECT * FROM `#__cbcheckout_order_users` WHERE `order_id` = ".$orderId." LIMIT 1");
		$address = $db->loadAssoc() ?: array();

		$customer = array(
			'company'   => (string) ($address['billing_company_name'] ?? ''),
			'firstName' => (string) ($address['billing_first_name'] ?? ''),
			'lastName'  => (string) ($address['billing_last_name'] ?? ''),
			'email'     => (string) ($address['billing_email'] ?? ''),
			'vatNumber' => (string) ($address['vat_number'] ?? ''),
			'shipping'  => array(
				'company'  => (string) ($address['shipping_company_name'] ?? ''),
				'name'     => trim((string) ($address['shipping_first_name'] ?? '').' '.(string) ($address['shipping_last_name'] ?? '')),
				'address'  => trim((string) ($address['shipping_address_line_1'] ?? '').' '.(string) ($address['shipping_address_line_2'] ?? '')),
				'postCode' => (string) ($address['shipping_postal_code'] ?? ''),
				'city'     => (string) ($address['shipping_city'] ?? ''),
				'country'  => self::countryCode((int) ($address['shipping_country_id'] ?? 0)),
			),
		);

		$positions = array();
		$fingerprint = array();

		foreach ($frozen['positions'] as $position) {

			$lines = array();

			foreach ($position['lines'] as $line) {

				if ($line->is_removed) {
					continue;
				}

				$lines[] = array(
					'lineId'          => (int) $line->id,
					'partNumber'      => (string) $line->part_number,
					'externalId'      => ($line->external_id === null) ? null : (string) $line->external_id,
					'sourceKey'       => (string) $line->source_key,
					'title'           => (string) $line->part_title,
					'revision'        => (string) $line->part_revision,
					'quantity'        => (float) $line->quantity,
					'quantityPerUnit' => (float) $line->quantity_per_unit,
					'unit'            => (string) $line->unit,
					'cut'             => ($line->cut_length === null) ? null : array(
						'pieces' => ($line->cut_pieces === null) ? null : (float) $line->cut_pieces,
						'length' => (float) $line->cut_length,
						'width'  => ($line->cut_width === null) ? null : (float) $line->cut_width,
						'unit'   => (string) $line->cut_unit,
					),
					'attributes'      => ConfigboxBomHelper::decodeAttributes($line->attributes),
					'isFinishedItem'  => (bool) $line->is_finished_item,
					'isManual'        => (bool) $line->is_manual,
					'group'           => (string) $line->group_title,
					'kit'             => (string) $line->kit_name,
					'problem'         => (string) $line->problem,
				);

				$fingerprint[] = $line->id.':'.$line->part_number.':'.$line->quantity.':'.$line->unit;

			}

			$positions[] = array(
				'positionId'        => (int) $position['positionId'],
				'productTitle'      => (string) $position['productTitle'],
				'quantity'          => (int) $position['quantity'],
				'configurationCode' => (string) $position['configurationCode'],
				'lines'             => $lines,
			);

		}

		sort($fingerprint);

		return array(
			'document'       => 'configbox.order-materials',
			'version'        => 1,
			'idempotencyKey' => 'cbx-order-'.$orderId.'-'.substr(sha1(implode("\n", $fingerprint)), 0, 12),
			'generatedAt'    => KenedoTimeHelper::getNormalizedTime('now', 'datetime'),
			'site'           => KenedoPlatform::p()->getUrlBase(),
			'order'          => array(
				'id'        => $orderId,
				'createdOn' => (string) $order['created_on'],
				'status'    => (int) $order['status'],
				'customer'  => $customer,
			),
			'positions'      => $positions,
			'purchasing'     => $frozen['flattened'],
			'totals'         => $frozen['totals'],
			'revisionRange'  => (string) $frozen['revisionRange'],
			'problems'       => (int) $frozen['problems'],
		);

	}

	/**
	 * The active sources whose adapter can take an order, as {id, title, adapter, settings}.
	 *
	 * @return array[]
	 */
	public static function getPushableSources() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `title`, `source_key`, `settings` FROM `#__configbox_part_sources` WHERE `is_active` = 1 ORDER BY `ordering`, `id`");
		$sources = array();

		foreach ($db->loadAssocList() ?: array() as $source) {

			if (!ConfigboxPartSourceRegistry::hasSource((string) $source['source_key'])) {
				continue;
			}

			$adapter = ConfigboxPartSourceRegistry::getSource((string) $source['source_key']);
			$settings = ConfigboxProviderSettings::readBlob((string) $source['settings']);

			if (!$adapter->supportsPushingOrders($settings)) {
				continue;
			}

			$sources[] = array('id' => (int) $source['id'], 'title' => (string) $source['title'], 'adapter' => $adapter, 'settings' => $settings);

		}

		return $sources;

	}

	/**
	 * Pushes an order to ONE source and records the attempt.
	 *
	 * @param int $orderId
	 * @param int $sourceId
	 * @param string $trigger self::TRIGGER_*
	 * @return array The record: {id, status, erpDocumentId, message}
	 * @throws KenedoValidationException when the order or the source is not pushable at all
	 */
	public static function pushOrder($orderId, $sourceId, $trigger = self::TRIGGER_MANUAL) {

		$orderId = (int) $orderId;
		$sourceId = (int) $sourceId;
		$source = null;

		if (!ConfigboxBomHelper::isAvailable()) {
			throw new KenedoValidationException(ConfigboxLicense::getAddonName(ConfigboxLicense::ADDON_BOM).' is not part of this CBX licence. (addon_required: bom)');
		}

		foreach (self::getPushableSources() as $candidate) {
			if ($candidate['id'] === $sourceId) {
				$source = $candidate;
			}
		}

		if (!$source) {
			throw new KenedoValidationException(KText::sprintf('Part source %s cannot take orders - it is not active, or its adapter has no push URL.', $sourceId));
		}

		$document = self::getOrderMaterialsDocument($orderId);

		$record = new stdClass();
		$record->order_id = $orderId;
		$record->source_id = $sourceId;
		$record->source_title = mb_substr((string) $source['title'], 0, 255);
		$record->trigger_kind = $trigger;
		$record->idempotency_key = $document['idempotencyKey'];
		$record->pushed_by = ConfigboxBackOfficeAccounts::getCurrentUserId() ?: NULL;
		$record->pushed_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');

		try {
			$record->erp_document_id = mb_substr((string) $source['adapter']->pushOrderMaterials($source['settings'], $document), 0, 190);
			$record->status = self::STATUS_OK;
			$record->message = ($record->erp_document_id !== '')
				? KText::sprintf('Handed to %s as %s', $source['title'], $record->erp_document_id)
				: KText::sprintf('Handed to %s', $source['title']);
		}
		catch (Throwable $e) {
			$record->erp_document_id = '';
			$record->status = self::STATUS_FAILED;
			$record->message = mb_substr(KText::sprintf('%s did not take the order - %s', $source['title'], $e->getMessage()), 0, 2000);
			KLog::log('Materials: pushing order '.$orderId.' to source '.$sourceId.' failed: '.$e->getMessage(), ConfigboxBomHelper::LOG_CHANNEL);
		}

		KenedoPlatform::getDb()->insertObject('#__cbcheckout_order_bom_pushes', $record, 'id');

		$result = array('id' => (int) $record->id, 'status' => $record->status, 'erpDocumentId' => $record->erp_document_id, 'message' => $record->message, 'sourceId' => $sourceId, 'sourceTitle' => $source['title']);

		// The webhooks hear of the hand-over - taken or refused.
		ConfigboxWebhookEvents::emit(
			ConfigboxWebhookEvents::MATERIALS_PUSHED,
			(int) $orderId,
			array(),
			array('push' => array_merge($result, array('trigger' => $trigger, 'idempotencyKey' => $document['idempotencyKey']))),
			(string) (int) $record->id
		);

		return $result;

	}

	/**
	 * Pushes an order to every source that can take it. An order without materials is nothing to
	 * push: no record, no error - the status change goes on.
	 *
	 * @param int $orderId
	 * @param string $trigger
	 * @return array[] One record per source
	 */
	public static function pushOrderToAllSources($orderId, $trigger = self::TRIGGER_STATUS) {

		if (!ConfigboxBomHelper::isAvailable()) {
			return array();
		}

		$sources = self::getPushableSources();

		if (!count($sources) || !ConfigboxBomHelper::getFrozenMaterialsOfOrder((int) $orderId)['hasLines']) {
			return array();
		}

		$records = array();

		foreach ($sources as $source) {
			$records[] = self::pushOrder((int) $orderId, $source['id'], $trigger);
		}

		return $records;

	}

	/**
	 * The pushes of an order, newest first, with the source's title.
	 *
	 * @param int $orderId
	 * @return object[]
	 */
	public static function getPushesOfOrder($orderId) {
		$db = KenedoPlatform::getDb();
		// The title as it was at push time; a source deleted since still reads by name.
		$db->setQuery("SELECT `push`.*, COALESCE(`source`.`title`, `push`.`source_title`) AS `source_title` FROM `#__cbcheckout_order_bom_pushes` AS `push` LEFT JOIN `#__configbox_part_sources` AS `source` ON `source`.`id` = `push`.`source_id` WHERE `push`.`order_id` = ".intval($orderId)." ORDER BY `push`.`id` DESC");
		return $db->loadObjectList() ?: array();
	}

	/**
	 * @param int $countryId
	 * @return string The ISO code, or ''
	 */
	protected static function countryCode($countryId) {
		if (!$countryId) {
			return '';
		}
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `country_2_code` FROM `#__configbox_countries` WHERE `id` = ".intval($countryId));
		return (string) $db->loadResult();
	}

}
