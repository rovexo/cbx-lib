<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxModelOrderTaxRate — a frozen per-jurisdiction tax rate row applied to an order (cbx_order_tax_rate).
 *
 * Freezes the rate rows actually used (state/county/city for US, GST/PST for CA, VAT for EU) so an order is
 * re-derivable/auditable even after an address correction — the capability the legacy
 * cbcheckout_order_tax_class_rates provided. `line_id` NULL = an order-level charge (e.g. shipping).
 * The quote-side twin (ConfigboxModelQuoteTaxRate) is identical against cbx_quote / cbx_quote_line.
  * @method ConfigboxRecordOrderTaxRate|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordOrderTaxRate[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteOrderTaxRate getDataFromRequest()
 */
class ConfigboxModelOrderTaxRate extends KenedoModel {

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
		return 'order-tax-rate';
	}

	function getTableName() {
		return '#__cbx_order_tax_rate';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {
		return ConfigboxModelOrderTaxRate::taxRateProps('order_id', 'ConfigboxModelSalesOrder', 'order_number', 'ConfigboxModelOrderLine');
	}

	/**
	 * The property block shared by the quote/order tax-rate models; the parent doc/line models differ.
	 * @param string $docCol            the parent-document FK column (order_id / quote_id)
	 * @param string $docModelClass     the parent-document model class
	 * @param string $docDisplayCol     the document column to show (order_number / quote_number)
	 * @param string $lineModelClass    the line model class (for the optional line_id join)
	 * @return array[]
	 */
	public static function taxRateProps($docCol, $docModelClass, $docDisplayCol, $lineModelClass) {

		$propDefs = array();

		$propDefs['id'] = array(
			'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
			'positionList' => 10, 'canSortBy' => true, 'positionForm' => 10000,
		);

		$propDefs[$docCol] = array(
			'name' => $docCol, 'label' => KText::_('COMMERCE2_TAXRATE_LABEL_DOCUMENT'),
			'type' => 'join', 'propNameKey' => 'id', 'propNameDisplay' => $docDisplayCol,
			'modelClass' => $docModelClass, 'modelMethod' => 'getRecords',
			'required' => 1,
			'positionList' => 20, 'positionForm' => 20000,
			'apiTitle' => ($docCol === 'quote_id') ? 'Quote' : 'Order',
			'apiDescription' => ($docCol === 'quote_id')
				? 'The quote this tax rate belongs to - one row per rate the quote charges, frozen when the quote was priced.'
				: 'The order (a `sales-order` id) this tax rate belongs to - one row per rate the order charges, frozen when it was placed.',
		);

		$propDefs['line_id'] = array(
			'name' => 'line_id', 'nullable' => true, 'label' => KText::_('COMMERCE2_TAXRATE_LABEL_LINE'),
			'type' => 'join', 'propNameKey' => 'id', 'propNameDisplay' => 'id',
			'modelClass' => $lineModelClass, 'modelMethod' => 'getRecords',
			'required' => 0,
			'positionForm' => 30000,
			'apiTitle'=>'Line',
			'apiDescription'=>'The line this rate applies to. Empty when it applies to the document as a whole.',
		);

		$propDefs['jurisdiction'] = array('name' => 'jurisdiction', 'label' => KText::_('COMMERCE2_TAXRATE_LABEL_JURISDICTION'), 'type' => 'string', 'required' => 0, 'positionList' => 30, 'positionForm' => 40000, 'apiTitle' => 'Jurisdiction', 'apiDescription' => 'Taxing authority the rate belongs to, e.g. a country or state.',);
		$propDefs['tax_name'] = array('name' => 'tax_name', 'label' => KText::_('COMMERCE2_TAXRATE_LABEL_NAME'), 'type' => 'string', 'required' => 0, 'positionList' => 40, 'positionForm' => 40100, 'apiTitle' => 'Tax name', 'apiDescription' => 'Name of the tax as it appears on the document, e.g. `VAT`.',);
		$propDefs['rate'] = array('name' => 'rate', 'dataType' => 'decimal(7,4)', 'label' => KText::_('COMMERCE2_TAXRATE_LABEL_RATE'), 'type' => 'number', 'default' => 0, 'required' => 0, 'positionList' => 50, 'positionForm' => 40200, 'apiTitle' => 'Rate', 'apiDescription' => 'The rate in percent, e.g. 20.0000 for 20 %.',);
		$propDefs['taxable_amount'] = ConfigboxCommerceHelper::money('taxable_amount', 'COMMERCE2_LINE_LABEL_TAXABLE_AMOUNT', 0, 40300, 'Taxable amount', 'Amount the rate was applied to. Stored as a decimal, in the document\'s currency.');
		$propDefs['tax_amount'] = ConfigboxCommerceHelper::money('tax_amount', 'COMMERCE2_LINE_LABEL_TAX_AMOUNT', 60, 40400, 'Tax amount', 'Amount charged at this rate. Stored as a decimal, in the document\'s currency.');

		return $propDefs;
	}

	/**
	 * What the record belongs to (its line, its quote or order) changed with it.
	 * @param int  $id
	 * @param bool $wasInsert
	 * @return bool
	 */
	function afterStore($id, $wasInsert) {
		ConfigboxCommerceTouch::child('#__cbx_order_tax_rate', $id);
		return true;
	}

	/**
	 * Deleting it changes what it belonged to (its line, its quote or order).
	 * @param int|int[] $ids
	 * @return bool
	 */
	function delete($ids) {
		$touch = ConfigboxCommerceTouch::beforeChildDelete('#__cbx_order_tax_rate', $ids);
		$deleted = parent::delete($ids);
		if ($deleted) {
			$touch();
		}
		return $deleted;
	}

}
