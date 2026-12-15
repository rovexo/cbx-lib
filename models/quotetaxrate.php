<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxModelQuoteTaxRate — a frozen per-jurisdiction tax rate row applied to a quote (cbx_quote_tax_rate).
 *
 * Identical shape to cbx_order_tax_rate (reused from ConfigboxModelOrderTaxRate::taxRateProps()); only the
 * parent document/line models differ (cbx_quote / cbx_quote_line).
  * @method ConfigboxRecordQuoteTaxRate|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordQuoteTaxRate[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteQuoteTaxRate getDataFromRequest()
 */
class ConfigboxModelQuoteTaxRate extends KenedoModel {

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
		return 'quote-tax-rate';
	}

	function getTableName() {
		return '#__cbx_quote_tax_rate';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {
		return ConfigboxModelOrderTaxRate::taxRateProps('quote_id', 'ConfigboxModelQuote', 'quote_number', 'ConfigboxModelQuoteLine');
	}

	/**
	 * What the record belongs to (its line, its quote or order) changed with it.
	 * @param int  $id
	 * @param bool $wasInsert
	 * @return bool
	 */
	function afterStore($id, $wasInsert) {
		ConfigboxCommerceTouch::child('#__cbx_quote_tax_rate', $id);
		return true;
	}

	/**
	 * Deleting it changes what it belonged to (its line, its quote or order).
	 * @param int|int[] $ids
	 * @return bool
	 */
	function delete($ids) {
		$touch = ConfigboxCommerceTouch::beforeChildDelete('#__cbx_quote_tax_rate', $ids);
		$deleted = parent::delete($ids);
		if ($deleted) {
			$touch();
		}
		return $deleted;
	}

}
