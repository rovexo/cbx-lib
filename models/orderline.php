<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxModelOrderLine — one line item of an order (cbx_order_line).
 *
 * Mirrors cbx_quote_line (same product snapshot + pricing + per-line-tax block, reused from
 * ConfigboxModelQuoteLine::commonLineProps()) and adds order-only columns:
 *   - origin_line_item_id: the quote line this was cloned from at conversion (per-line lineage),
 *   - import_adjustment_net: the legacy-import reconciliation delta, kept SEPARATE from the human
 *     price_override_net.
 * Config rows live in cbx_order_line_config.
  * @method ConfigboxRecordOrderLine|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordOrderLine[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteOrderLine getDataFromRequest()
 */
class ConfigboxModelOrderLine extends KenedoModel {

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
		return 'order-line';
	}

	function getTableName() {
		return '#__cbx_order_line';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
			'positionList' => 10, 'canSortBy' => true, 'positionForm' => 10000,
		);

		$propDefs['order_id'] = array(
			'name' => 'order_id', 'label' => KText::_('COMMERCE2_LINE_LABEL_ORDER'),
			'type' => 'join', 'propNameKey' => 'id', 'propNameDisplay' => 'order_number',
			'modelClass' => 'ConfigboxModelSalesOrder', 'modelMethod' => 'getRecords',
			'required' => 1,
			'positionList' => 20, 'positionForm' => 20000,
			'apiTitle'=>'Order',
			'apiDescription'=>'The order this line belongs to.',
		);

		$propDefs['ordering'] = array(
			'name' => 'ordering', 'type' => 'ordering', 'label' => KText::_('Ordering'),
			'positionList' => 25, 'positionForm' => 25000,
		);

		$propDefs['product_id'] = array(
			'name' => 'product_id', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false, 'label' => KText::_('COMMERCE2_LINE_LABEL_PRODUCT'),
			'type' => 'number', 'numberType' => 'integer', 'required' => 0, 'positionForm' => 30000,
			'apiTitle'=>'Product',
			'apiDescription'=>'The product this line sells. A reference for reporting only - the line carries its own frozen price and configuration, so changing the product does not alter it.',
		);

		$propDefs['origin_line_item_id'] = ConfigboxCommerceHelper::hiddenId('origin_line_item_id', 30100, 'Originating quote line', 'The quote line this line was cloned from when the quote was converted.');

		$propDefs['quantity'] = array(
			'name' => 'quantity', 'dataType' => 'int unsigned', 'signed' => false, 'label' => KText::_('Quantity'),
			'type' => 'number', 'numberType' => 'integer', 'default' => 1, 'required' => 0, 'positionList' => 40, 'positionForm' => 40000,
			'apiTitle'=>'Quantity',
			'apiDescription'=>'Units ordered on this line.',
		);

		// Shared price + per-line tax columns (identical to the quote line).
		$propDefs = array_merge($propDefs, ConfigboxModelQuoteLine::commonLineProps());

		// Order-only: the import reconciliation delta (separate from the human override).
		$propDefs['import_adjustment_net'] = ConfigboxCommerceHelper::money('import_adjustment_net', 'COMMERCE2_LINE_LABEL_IMPORT_ADJ', 0, 70000, 'Import adjustment', 'Correction applied when the line arrived through an import, reconciling it with the source system\'s total. Stored as a decimal, in the document\'s currency.');
		$propDefs['import_adjustment_net']['invisible'] = true;
		// NULL means no reconciliation delta was recorded, which is not the same as a delta of 0.
		$propDefs['import_adjustment_net']['nullable'] = true;

		$propDefs = array_merge($propDefs, ConfigboxCommerceHelper::timestamps());

		return $propDefs;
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
		ConfigboxCommerceTouch::child('#__cbx_order_line', $id);
		return true;
	}

	/**
	 * Deleting it changes what it belonged to (its line, its quote or order).
	 * @param int|int[] $ids
	 * @return bool
	 */
	function delete($ids) {
		$touch = ConfigboxCommerceTouch::beforeChildDelete('#__cbx_order_line', $ids);
		$deleted = parent::delete($ids);
		if ($deleted) {
			$touch();
		}
		return $deleted;
	}

}
