<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxModelQuoteLine — one line item of a quote (cbx_quote_line).
 *
 * A frozen line: a product reference + a product_snapshot (engine-owned JSON), quantity/prices, and per-line
 * tax (tax_category/status/rate/amount/behavior — a mixed cart is only representable per line). Config rows
 * (the answered questions) live in cbx_quote_line_config. The order-side twin (cbx_order_line) adds
 * origin_line_item_id + import_adjustment_net.
 *
 * quote_id is a single FK to cbx_quote -> a normal join (no duplicate-target alias problem).
  * @method ConfigboxRecordQuoteLine|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordQuoteLine[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteQuoteLine getDataFromRequest()
 */
class ConfigboxModelQuoteLine extends KenedoModel {

	/**
	 * @return string
	 */
	/**
	 * Read-only as an entity: a Commerce document changes through its services - raised, priced,
	 * accepted, converted, paid - never by writing its storage rows. The commerce resource
	 * (/cbx-api/v1/commerce/quotes) offers the writes and actions that exist.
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
		return 'commerce/quotes';
	}

	function getEntityName() {
		return 'quote-line';
	}

	function getTableName() {
		return '#__cbx_quote_line';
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

		$propDefs['quote_id'] = array(
			'name' => 'quote_id', 'label' => KText::_('COMMERCE2_LINE_LABEL_QUOTE'),
			'type' => 'join', 'propNameKey' => 'id', 'propNameDisplay' => 'quote_number',
			'modelClass' => 'ConfigboxModelQuote', 'modelMethod' => 'getRecords',
			'required' => 1,
			'positionList' => 20, 'positionForm' => 20000,
			'apiTitle'=>'Quote',
			'apiDescription'=>'The quote this line belongs to.',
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

		$propDefs['quantity'] = array(
			'name' => 'quantity', 'dataType' => 'int unsigned', 'signed' => false, 'label' => KText::_('Quantity'),
			'type' => 'number', 'numberType' => 'integer', 'default' => 1, 'required' => 0, 'positionList' => 40, 'positionForm' => 40000,
			'apiTitle'=>'Quantity',
			'apiDescription'=>'Units ordered on this line.',
		);

		$propDefs = array_merge($propDefs, self::commonLineProps());

		$propDefs = array_merge($propDefs, ConfigboxCommerceHelper::timestamps());

		return $propDefs;
	}

	/**
	 * The price + per-line-tax property block shared by cbx_quote_line and cbx_order_line. Static so the
	 * order-line model can reuse it (both have identical pricing/tax columns).
	 * @return array[]
	 */
	public static function commonLineProps() {
		$defs = array();
		$defs['unit_price_net'] = ConfigboxCommerceHelper::money('unit_price_net', 'COMMERCE2_LINE_LABEL_UNIT_PRICE', 50, 50000, 'Unit price', 'Price of one unit before tax. Stored as a decimal, in the document\'s currency.');
		$defs['line_total_net'] = ConfigboxCommerceHelper::money('line_total_net', 'COMMERCE2_LINE_LABEL_LINE_TOTAL', 60, 51000, 'Line total', 'Unit price times quantity, before tax. Stored as a decimal, in the document\'s currency.');
		$defs['price_override_net'] = ConfigboxCommerceHelper::money('price_override_net', 'COMMERCE2_LINE_LABEL_PRICE_OVERRIDE', 0, 52000, 'Manual price', 'Unit price set by hand, replacing the configured one. Empty means the configured price stands.');
		// NULL means "no override"; 0 would mean "overridden to zero" - a different statement.
		$defs['price_override_net']['nullable'] = true;
		$defs['override_reason'] = array('name' => 'override_reason', 'nullable' => true, 'label' => KText::_('COMMERCE2_LINE_LABEL_OVERRIDE_REASON'), 'type' => 'string', 'required' => 0, 'positionForm' => 52100, 'apiTitle' => 'Override reason', 'apiDescription' => 'Why the manual price was applied. Free text, for audit.',);
		$defs['overridden_by_party_id'] = ConfigboxCommerceHelper::hiddenId('overridden_by_party_id', 52200);

		$defs['tax_category'] = array('name' => 'tax_category', 'nullable' => true, 'label' => KText::_('COMMERCE2_LINE_LABEL_TAX_CATEGORY'), 'type' => 'string', 'required' => 0, 'positionForm' => 60000, 'apiTitle' => 'Tax category', 'apiDescription' => 'Category deciding which rate applies, as used by the tax engine.',);
		$defs['tax_status'] = array(
			'name' => 'tax_status', 'label' => KText::_('COMMERCE2_LINE_LABEL_TAX_STATUS'),
			'type' => 'dropdown', 'choices' => ConfigboxCommerceEnums::lineTaxStatus(), 'default' => 'taxable',
			'positionForm' => 60100, 'apiTitle' => 'Tax status', 'apiDescription' => 'Whether the line is taxable, exempt or zero-rated.',);
		$defs['taxable_amount'] = ConfigboxCommerceHelper::money('taxable_amount', 'COMMERCE2_LINE_LABEL_TAXABLE_AMOUNT', 0, 60200, 'Taxable amount', 'Portion of the line the tax rate was applied to. Stored as a decimal, in the document\'s currency.');
		$defs['tax_rate'] = array('name' => 'tax_rate', 'dataType' => 'decimal(7,4)', 'label' => KText::_('COMMERCE2_LINE_LABEL_TAX_RATE'), 'type' => 'number', 'default' => 0, 'required' => 0, 'positionForm' => 60300, 'apiTitle' => 'Tax rate', 'apiDescription' => 'Rate applied to this line, as a percentage.',);
		$defs['tax_amount'] = ConfigboxCommerceHelper::money('tax_amount', 'COMMERCE2_LINE_LABEL_TAX_AMOUNT', 0, 60400, 'Tax amount', 'Tax charged on this line. Stored as a decimal, in the document\'s currency.');
		$defs['tax_behavior'] = array(
			'name' => 'tax_behavior', 'label' => KText::_('COMMERCE2_LINE_LABEL_TAX_BEHAVIOR'),
			'type' => 'dropdown', 'choices' => ConfigboxCommerceEnums::taxBehavior(), 'default' => 'exclusive',
			'positionForm' => 60500, 'apiTitle' => 'Tax behaviour', 'apiDescription' => 'Whether the stored prices are net of tax or inclusive of it.',);
		$defs['taxability_reason'] = array('name' => 'taxability_reason', 'nullable' => true, 'label' => KText::_('COMMERCE2_LINE_LABEL_TAXABILITY_REASON'), 'type' => 'string', 'required' => 0, 'invisible' => true, 'positionForm' => 60600, 'apiTitle' => 'Taxability reason', 'apiDescription' => 'Why the line was taxed as it was - the exemption or rule the tax engine applied.',);
		return $defs;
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
		ConfigboxCommerceTouch::child('#__cbx_quote_line', $id);
		return true;
	}

	/**
	 * Deleting it changes what it belonged to (its line, its quote or order).
	 * @param int|int[] $ids
	 * @return bool
	 */
	function delete($ids) {
		$touch = ConfigboxCommerceTouch::beforeChildDelete('#__cbx_quote_line', $ids);
		$deleted = parent::delete($ids);
		if ($deleted) {
			$touch();
		}
		return $deleted;
	}

}
