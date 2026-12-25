<?php
defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyBuyertypeinfo - the line under "Buys as" on the Commerce customer form: who set the buyer type last and
 * when ("Last chosen by the customer at checkout on Dec 21, 2026 10:42", ConfigboxBuyerType). Form chrome only: it
 * stores nothing and appears on no record. Reads the record's buyer_type_source and buyer_type_changed_at.
 * Template: properties/tmpl/buyertypeinfo.php (a store overrides it in its customization folder like any property's).
 */
class KenedoPropertyBuyertypeinfo extends KenedoProperty {

	function getDataFromRequest(&$data) {
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	/** Assembles no value. */
	public function getUnwritableReason() {
		return 'is a line of explanation on the back office form, not a value';
	}

	/**
	 * Form chrome only - contributes no select and never appears on a record.
	 * @return string
	 */
	public function getStorageKind() {
		return 'layout';
	}

	/**
	 * @return string The sentence, '' when the buyer type was never set
	 */
	public function getInfoText() {

		$source = isset($this->data->buyer_type_source) ? (string) $this->data->buyer_type_source : '';
		$at = isset($this->data->buyer_type_changed_at) ? (string) $this->data->buyer_type_changed_at : '';

		if ($source === '' || $at === '' || strpos($at, '0000') === 0) {
			return '';
		}

		$when = KenedoTimeHelper::getFormatted($at, '');
		$texts = array(
			'checkout'      => KText::_('BUYER_TYPE_INFO_CHECKOUT', 'Last chosen by the customer at checkout on %s.'),
			'quote_request' => KText::_('BUYER_TYPE_INFO_QUOTE_REQUEST', 'Last chosen by the customer in a quote request on %s.'),
			'account'       => KText::_('BUYER_TYPE_INFO_ACCOUNT', 'Last changed by the customer in their account on %s.'),
			'staff'         => KText::_('BUYER_TYPE_INFO_STAFF', 'Last set by staff on %s.'),
		);

		return sprintf(isset($texts[$source]) ? $texts[$source] : KText::_('BUYER_TYPE_INFO_OTHER', 'Last set on %s.'), $when);
	}

}
