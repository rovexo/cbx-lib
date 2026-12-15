<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxModelOrderLineConfig — one answered question on an order line (cbx_order_line_config).
 *
 * Identical shape to cbx_quote_line_config (reused from ConfigboxModelQuoteLineConfig::configProps()); only
 * the parent line model differs (cbx_order_line).
  * @method ConfigboxRecordOrderLineConfig|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordOrderLineConfig[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteOrderLineConfig getDataFromRequest()
 */
class ConfigboxModelOrderLineConfig extends KenedoModel {

	/**
	 * @return string
	 */
	/**
	 * Read-only as an entity: a Commerce document changes through its services - raised, priced,
	 * accepted, converted, paid - never by writing its storage rows. The commerce resource
	 * (/cbx-api/v1/commerce/orders) offers the writes and actions that exist.
	 *
	 * @return string[]
	 */
	function getApiOperations() {
		return array('list', 'read');
	}

	/**
	 * @return string Where the resource lives, for the refusal of a write
	 */
	function getApiResourcePath() {
		return 'commerce/orders';
	}

	function getEntityName() {
		return 'order-line-config';
	}

	function getTableName() {
		return '#__cbx_order_line_config';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {
		return ConfigboxModelQuoteLineConfig::configProps('ConfigboxModelOrderLine');
	}

	/**
	 * @param object $data
	 * @return bool
	 */
	function prepareForStorage($data) {
		ConfigboxCommerceHelper::stampTimestamps($data);
		return parent::prepareForStorage($data);
	}

	/**
	 * What the record belongs to (its line, its quote or order) changed with it.
	 * @param int  $id
	 * @param bool $wasInsert
	 * @return bool
	 */
	function afterStore($id, $wasInsert) {
		ConfigboxCommerceTouch::child('#__cbx_order_line_config', $id);
		return true;
	}

	/**
	 * Deleting it changes what it belonged to (its line, its quote or order).
	 * @param int|int[] $ids
	 * @return bool
	 */
	function delete($ids) {
		$touch = ConfigboxCommerceTouch::beforeChildDelete('#__cbx_order_line_config', $ids);
		$deleted = parent::delete($ids);
		if ($deleted) {
			$touch();
		}
		return $deleted;
	}

}
